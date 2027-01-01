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
    const questionPanel = activity.querySelector('[data-video-questions]');
    const questions = [...(questionPanel?.querySelectorAll('[data-video-question]') ?? [])];
    let questionIndex = 0;
    let activeQuestion = null;

    function show(message) {
        status.textContent = message;
        status.hidden = !message;
    }

    async function post(url, fields = {}) {
        const body = new FormData(form);
        Object.entries(fields).forEach(([key, value]) => body.set(key, value));
        const response = await fetch(url, {method: 'POST', headers: {Accept: 'application/json'}, body});
        const data = await response.json();
        if (!response.ok) throw new Error(data.message);
        return data;
    }

    function onPlay(duration) {
        playing = true;
        button.textContent = 'Jeda';
        show('');
        if (form && !started) {
            started = Promise.resolve(duration)
                .then(seconds => post(form.dataset.start, {duration: seconds}))
                .then(() => true, error => {
                    show(error.message || 'Progres belum dapat dicatat. Jeda lalu lanjutkan video untuk mencoba lagi.');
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
            questionIndex = 0;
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
            let checkpointTimer;

            function showCheckpoint(player, position, ended = false) {
                const next = questions[questionIndex];
                if (activeQuestion || !next) return false;
                const checkpoint = Number(next.dataset.time);
                if (position < checkpoint) return false;

                activeQuestion = next;
                player.pauseVideo();
                if (ended || position > checkpoint + 1) player.seekTo(checkpoint, true);
                button.disabled = true;
                questionPanel.hidden = false;
                frame.inert = true;
                next.hidden = false;
                next.querySelector('[data-video-answer-feedback]').hidden = true;
                next.querySelectorAll('[data-video-answer]').forEach(answer => { delete answer.dataset.result; });
                next.querySelector('.learning-video-question-content').scrollTop = 0;
                next.querySelector('[data-video-question-title]').focus({preventScroll: true});
                return true;
            }

            const player = new YT.Player(frame, {
                events: {
                    onReady: () => {
                        button.disabled = false;
                        button.onclick = () => playing ? player.pauseVideo() : player.playVideo();
                    },
                    onStateChange: ({data}) => {
                        clearInterval(checkpointTimer);
                        if (data === YT.PlayerState.PLAYING) {
                            if (activeQuestion) {
                                player.pauseVideo();
                                return;
                            }
                            onPlay(player.getDuration());
                            if (questions.length) {
                                checkpointTimer = setInterval(() => {
                                    showCheckpoint(player, player.getCurrentTime());
                                }, 200);
                            }
                        }
                        if (data === YT.PlayerState.PAUSED) onPause();
                        if (data === YT.PlayerState.ENDED && !activeQuestion
                            && !showCheckpoint(player, player.getDuration(), true)) onEnd();
                    },
                    onPlaybackRateChange: ({data}) => {
                        if (data !== 1) player.setPlaybackRate(1);
                    },
                    onError,
                },
            });
            questionPanel?.addEventListener('click', async event => {
                const question = event.target.closest('[data-video-question]');
                if (!question || question !== activeQuestion) return;

                const choices = question.querySelectorAll('[data-video-answer]');
                const feedback = question.querySelector('[data-video-answer-feedback]');
                const feedbackText = feedback.querySelector('[data-video-feedback-text]');
                const retry = feedback.querySelector('[data-video-retry]');
                const continueButton = feedback.querySelector('[data-video-continue]');

                if (event.target.closest('[data-video-retry]') && feedback.dataset.result === 'wrong') {
                    feedback.hidden = true;
                    choices.forEach(choice => {
                        delete choice.dataset.result;
                        choice.disabled = false;
                    });
                    choices[0]?.focus();
                    return;
                }
                if (event.target.closest('[data-video-continue]') && feedback.dataset.result === 'correct') {
                    question.hidden = true;
                    questionPanel.hidden = true;
                    frame.inert = false;
                    questionIndex++;
                    activeQuestion = null;
                    button.disabled = false;
                    button.focus({preventScroll: true});
                    player.playVideo();
                    return;
                }

                const answer = event.target.closest('[data-video-answer]');
                if (!answer || answer.disabled) return;

                function showFeedback(state, message) {
                    feedback.dataset.result = state;
                    feedbackText.textContent = message;
                    retry.hidden = state !== 'wrong';
                    continueButton.hidden = state !== 'correct';
                    feedback.hidden = false;
                    const action = state === 'wrong' ? retry : continueButton;
                    if (!action.hidden) action.focus({preventScroll: true});
                }

                choices.forEach(choice => { choice.disabled = true; });
                try {
                    if (!await started) throw new Error('Sesi video belum tercatat. Mulai ulang video.');
                    const result = await post(form.action, {
                        question_index: questionIndex,
                        answer: answer.dataset.videoAnswer,
                    });
                    if (!result.correct) {
                        answer.dataset.result = 'wrong';
                        showFeedback('wrong', 'Belum tepat. Coba lagi.');
                    } else {
                        answer.dataset.result = 'correct';
                        showFeedback('correct', 'Jawaban benar.');
                    }
                } catch (error) {
                    showFeedback('error', error.message || 'Jawaban gagal disimpan. Coba lagi.');
                    if (!started) {
                        question.hidden = true;
                        questionPanel.hidden = true;
                        frame.inert = false;
                        questionIndex = 0;
                        activeQuestion = null;
                        player.seekTo(0, true);
                        button.disabled = false;
                        show(error.message);
                    }
                    choices.forEach(choice => { choice.disabled = false; });
                    if (activeQuestion === question) answer.focus({preventScroll: true});
                }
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
