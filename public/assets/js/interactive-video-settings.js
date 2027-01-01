(() => {
    const frame = document.getElementById('videoQuestionPlayer');
    const form = document.getElementById('videoQuestionForm');
    const usePosition = document.getElementById('useVideoPosition');
    const position = document.getElementById('videoQuestionPosition');
    const status = document.getElementById('videoQuestionPlayerStatus');
    const seekButtons = document.querySelectorAll('[data-video-seek]');
    let readyPlayer;

    function setTime(time) {
        form.elements.minute.value = Math.floor(time / 60);
        form.elements.second.value = time % 60;
        form.elements.second.setCustomValidity('');
    }

    if (form) {
        const title = document.getElementById('videoQuestionFormTitle');
        const minute = form.elements.minute;
        const second = form.elements.second;
        const answers = document.getElementById('videoAnswerOptions');
        const answerTemplate = document.getElementById('videoAnswerTemplate');
        const addAnswer = document.getElementById('addVideoAnswer');
        const maxAnswers = Number(addAnswer.dataset.maxOptions);
        const correctAnswer = form.elements.correct;

        function refreshAnswers(selected) {
            const rows = [...answers.children];
            correctAnswer.replaceChildren(new Option('Pilih jawaban benar', ''));
            rows.forEach((row, index) => {
                const letter = String.fromCharCode(65 + index);
                const input = row.querySelector('input');
                const label = row.querySelector('label');
                const remove = row.querySelector('[data-remove-video-option]');
                input.id = 'video-answer-' + index;
                label.htmlFor = input.id;
                label.textContent = letter;
                remove.disabled = rows.length <= 2;
                remove.setAttribute('aria-label', 'Hapus pilihan ' + letter);
                correctAnswer.add(new Option('Pilihan ' + letter, String(index)));
            });
            correctAnswer.value = selected;
            addAnswer.disabled = rows.length >= maxAnswers;
        }

        function appendAnswer(value = '') {
            const row = answerTemplate.content.firstElementChild.cloneNode(true);
            row.querySelector('input').value = value;
            answers.append(row);
        }

        function replaceAnswers(options, selected = '') {
            answers.replaceChildren();
            options.forEach(appendAnswer);
            refreshAnswers(selected);
        }

        addAnswer.addEventListener('click', () => {
            if (answers.children.length >= maxAnswers) return;
            const selected = correctAnswer.value;
            appendAnswer();
            refreshAnswers(selected);
            answers.lastElementChild.querySelector('input').focus();
        });

        answers.addEventListener('click', event => {
            const remove = event.target.closest('[data-remove-video-option]');
            if (!remove || answers.children.length <= 2) return;
            const rows = [...answers.children];
            const row = remove.closest('[data-video-option]');
            const index = rows.indexOf(row);
            const selectedRow = rows[correctAnswer.value];
            const focusRow = rows[index + 1] ?? rows[index - 1];
            row.remove();
            const newIndex = [...answers.children].indexOf(selectedRow);
            refreshAnswers(newIndex === -1 ? '' : String(newIndex));
            focusRow.querySelector('input').focus();
        });
        document.getElementById('newVideoQuestion').addEventListener('click', () => {
            form.reset();
            form.action = form.dataset.createUrl;
            form.elements._method.disabled = true;
            form.elements.editing_time.value = '';
            form.elements.prompt.value = '';
            replaceAnswers(['', '']);
            setTime(Math.floor(readyPlayer?.getCurrentTime() || 0));
            title.textContent = 'Tambah Pertanyaan';
            form.elements.prompt.focus();
        });

        document.querySelectorAll('[data-edit-video-question]').forEach(button => {
            button.addEventListener('click', () => {
                const question = JSON.parse(button.dataset.question);
                form.action = button.dataset.url;
                form.elements._method.disabled = false;
                form.elements.editing_time.value = question.time;
                setTime(question.time);
                form.elements.prompt.value = question.prompt;
                replaceAnswers(question.options, String(question.correct));
                title.textContent = 'Edit Pertanyaan';
                readyPlayer?.seekTo(question.time, true);
                form.elements.prompt.focus();
            });
        });

        const clearError = () => second.setCustomValidity('');
        minute.addEventListener('input', clearError);
        second.addEventListener('input', clearError);
        form.addEventListener('submit', event => {
            const duration = readyPlayer?.getDuration();
            const time = 60 * Number(minute.value) + Number(second.value);
            if (duration && time >= duration) {
                event.preventDefault();
                second.setCustomValidity('Waktu pertanyaan harus sebelum video berakhir.');
                second.reportValidity();
            }
        });
    }

    const showError = () => { status.textContent = 'Pratinjau YouTube tidak tersedia. Periksa izin embed atau isi waktu secara manual.'; };
    const start = () => {
        new window.YT.Player(frame, {
            events: {
                onReady: ({target}) => {
                    readyPlayer = target;
                    seekButtons.forEach(button => {
                        button.disabled = false;
                        button.addEventListener('click', () => {
                            target.seekTo(Number(button.dataset.videoSeek), true);
                        });
                    });
                    if (usePosition) {
                        usePosition.disabled = false;
                        usePosition.addEventListener('click', () => {
                            const time = Math.floor(target.getCurrentTime() || 0);
                            setTime(time);
                            form.elements.minute.focus();
                            status.textContent = 'Posisi video sudah dimasukkan ke formulir.';
                        });
                    }
                    window.setInterval(() => {
                        const time = Math.floor(target.getCurrentTime() || 0);
                        const minutes = String(Math.floor(time / 60)).padStart(2, '0');
                        const seconds = String(time % 60).padStart(2, '0');
                        position.textContent = `${minutes}:${seconds}`;
                    }, 250);
                },
                onError: showError,
            },
        });
    };

    if (window.YT?.Player) {
        start();
    } else {
        const previous = window.onYouTubeIframeAPIReady;
        window.onYouTubeIframeAPIReady = () => {
            previous?.();
            start();
        };
        const script = document.createElement('script');
        script.src = 'https://www.youtube.com/iframe_api';
        script.onerror = showError;
        document.head.append(script);
    }
})();
