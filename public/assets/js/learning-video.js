document.querySelectorAll('[data-learning-video]').forEach(video => {
    const activity = video.closest('article');
    const button = activity.querySelector('[data-video-play]');
    const progress = activity.querySelector('[data-video-position]');
    const status = activity.querySelector('[data-video-message]');
    const form = activity.querySelector('[data-video-completion]');
    let started = false;
    let position = 0;

    const show = message => {
        status.textContent = message;
        status.hidden = !message;
    };

    async function post(url) {
        const response = await fetch(url, {
            method: 'POST', headers: {Accept: 'application/json'}, body: new FormData(form),
        });
        if (!response.ok) throw new Error();
        return response.json();
    }

    button.addEventListener('click', async () => {
        if (!video.paused) {
            video.pause();
            return;
        }

        button.disabled = true;
        try {
            if (form && !started) {
                await post(form.dataset.start);
                started = true;
            }
            await video.play();
            show('');
        } catch {
            show('Video gagal diputar. Klik Putar Video untuk mencoba lagi.');
        } finally {
            button.disabled = false;
        }
    });
    video.addEventListener('play', () => { button.textContent = 'Jeda'; });
    video.addEventListener('pause', () => { button.textContent = 'Lanjutkan Video'; });
    video.addEventListener('ratechange', () => {
        if (video.playbackRate !== 1) video.playbackRate = 1;
    });
    video.addEventListener('seeking', () => {
        if (Math.abs(video.currentTime - position) > 0.1) video.currentTime = position;
    });
    video.addEventListener('timeupdate', () => {
        if (video.seeking) return;
        position = video.currentTime;
        if (video.duration > 0) progress.value = position / video.duration;
    });
    video.addEventListener('contextmenu', event => event.preventDefault());
    video.addEventListener('error', () => show('Berkas video tidak dapat diputar. Hubungi pengelola kelas.'));
    video.addEventListener('ended', async () => {
        button.disabled = true;
        button.textContent = 'Video Selesai';
        if (!form) return;

        try {
            await post(form.action);
            history.replaceState(null, '', '#' + activity.id);
            window.location.reload();
        } catch {
            position = 0;
            video.currentTime = 0;
            started = false;
            button.disabled = false;
            button.textContent = 'Putar Video';
            show('Progres belum dapat disimpan. Putar video kembali untuk mencoba lagi.');
        }
    });
});

const embeddedVideos = [...document.querySelectorAll('[data-learning-embed]')];

function loadVideoApi(source) {
    return new Promise((resolve, reject) => {
        const script = document.createElement('script');
        script.src = source;
        script.onload = resolve;
        script.onerror = reject;
        document.head.append(script);
    });
}

const videoApis = {};
if (embeddedVideos.some(frame => frame.dataset.learningEmbed === 'youtube')) {
    videoApis.youtube = window.YT?.Player ? Promise.resolve() : new Promise((resolve, reject) => {
        const previous = window.onYouTubeIframeAPIReady;
        window.onYouTubeIframeAPIReady = () => {
            resolve();
            previous?.();
        };
        loadVideoApi('https://www.youtube.com/iframe_api').catch(reject);
    });
}
if (embeddedVideos.some(frame => frame.dataset.learningEmbed === 'vimeo')) {
    videoApis.vimeo = window.Vimeo?.Player ? Promise.resolve() : loadVideoApi('https://player.vimeo.com/api/player.js');
}

embeddedVideos.forEach(async frame => {
    const activity = frame.closest('article');
    const button = activity.querySelector('[data-embed-play]');
    const form = activity.querySelector('[data-video-completion]');
    const status = activity.querySelector('[data-video-message]');
    const provider = frame.dataset.learningEmbed;
    let started;
    let playing = false;
    let finishPending = false;

    function show(message) {
        status.textContent = message;
        status.hidden = !message;
    }

    async function post(url, duration) {
        const body = new FormData(form);
        if (duration !== undefined) body.set('duration', duration);
        const response = await fetch(url, {method: 'POST', headers: {Accept: 'application/json'}, body});
        if (!response.ok) throw new Error();
    }

    function onPlay(duration) {
        playing = true;
        button.textContent = 'Jeda';
        show('');
        if (form && !started) {
            started = Promise.resolve(duration)
                .then(seconds => post(form.dataset.start, seconds))
                .then(() => true, () => {
                    show('Progres belum dapat dicatat. Jeda lalu lanjutkan video untuk mencoba lagi.');
                    started = undefined;
                    return false;
                });
        }
    }

    function onPause() {
        playing = false;
        button.textContent = 'Lanjutkan Video';
    }

    async function onEnd() {
        if (finishPending) return;
        playing = false;
        button.textContent = 'Putar Ulang';
        if (!form) return;

        finishPending = true;
        button.disabled = true;
        try {
            if (!await started) throw new Error();
            await new Promise(resolve => window.setTimeout(resolve, 1200));
            await post(form.action);
            history.replaceState(null, '', '#' + activity.id);
            window.location.reload();
        } catch {
            started = undefined;
            finishPending = false;
            button.disabled = false;
            show('Progres belum dapat disimpan. Putar ulang video untuk mencoba lagi.');
        }
    }

    function onError() {
        show('Video tidak dapat diputar di ruang belajar. Hubungi pengelola kelas.');
    }

    try {
        await videoApis[provider];
        if (provider === 'youtube') {
            const player = new YT.Player(frame, {
                events: {
                    onReady: () => {
                        button.disabled = false;
                        button.onclick = () => playing ? player.pauseVideo() : player.playVideo();
                    },
                    onStateChange: ({data}) => {
                        if (data === YT.PlayerState.PLAYING) onPlay(player.getDuration());
                        if (data === YT.PlayerState.PAUSED) onPause();
                        if (data === YT.PlayerState.ENDED) onEnd();
                    },
                    onPlaybackRateChange: ({data}) => {
                        if (data !== 1) player.setPlaybackRate(1);
                    },
                    onError,
                },
            });
        } else {
            const player = new Vimeo.Player(frame);
            player.on('playing', ({duration}) => onPlay(duration));
            player.on('pause', onPause);
            player.on('ended', onEnd);
            player.on('error', onError);
            player.on('playbackratechange', ({playbackRate}) => {
                if (playbackRate !== 1) player.setPlaybackRate(1).catch(() => {});
            });
            await player.ready();
            button.disabled = false;
            button.onclick = () => (playing ? player.pause() : player.play()).catch(onError);
        }
    } catch {
        onError();
    }
});
