<div class="learning-video-overlay" data-video-questions hidden>
    @foreach($activity->quiz['questions'] ?? [] as $question)
        <div class="learning-video-question" data-video-question data-time="{{ $question['time'] }}"
             role="group" aria-labelledby="video-question-{{ $activity->id }}-{{ $loop->iteration }}" hidden>
            <div class="learning-video-question-content">
                <p class="learning-video-question-count">Pertanyaan {{ $loop->iteration }} dari {{ $loop->count }}</p>
                <p class="learning-video-question-title" id="video-question-{{ $activity->id }}-{{ $loop->iteration }}" tabindex="-1" data-video-question-title>{{ $question['prompt'] }}</p>
                <div class="learning-video-answers">
                    @foreach($question['options'] as $answer => $option)
                        <button type="button" class="learning-video-answer" data-video-answer="{{ $answer }}">
                            <span class="learning-video-answer-letter" aria-hidden="true">{{ chr(65 + $answer) }}</span>
                            <span>{{ $option }}</span>
                            <i class="bx bx-x learning-video-answer-wrong" aria-hidden="true"></i>
                            <i class="bx bx-check learning-video-answer-correct" aria-hidden="true"></i>
                        </button>
                    @endforeach
                </div>
            </div>
            <div class="learning-video-question-feedback" data-video-answer-feedback hidden>
                <span class="learning-video-feedback-message" role="status">
                    <i class="bx bx-x learning-video-answer-wrong" aria-hidden="true"></i>
                    <i class="bx bx-check learning-video-answer-correct" aria-hidden="true"></i>
                    <span data-video-feedback-text></span>
                </span>
                <button type="button" class="btn btn-sm btn-outline-danger text-nowrap" data-video-retry hidden>
                    <i class="bx bx-refresh me-1" aria-hidden="true"></i>Ulangi
                </button>
                <button type="button" class="btn btn-sm btn-success text-nowrap" data-video-continue hidden>
                    Lanjutkan <i class="bx bx-right-arrow-alt ms-1" aria-hidden="true"></i>
                </button>
            </div>
        </div>
    @endforeach
</div>
