<div class="modal fade" id="quizQuestionModal" tabindex="-1" aria-labelledby="quizQuestionTitle" aria-hidden="true" data-editable="{{ (int) $editable }}">
            <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
                <form method="POST" class="modal-content">
                    @csrf
                    <input type="hidden" name="_method" value="PUT" disabled>
                    <input type="hidden" name="question_form">
                    <div class="modal-header">
                        <h5 class="modal-title" id="quizQuestionTitle">Soal Kuis</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                    </div>
                    <div class="modal-body">
                        @if(old('question_form') && $errors->any())
                            <p class="alert alert-danger" data-question-error hidden>{{ $errors->first() }}</p>
                        @endif
                        <fieldset @disabled(!$editable)>
                            @include('evaluasi.partials.l2-quiz-question-fields')
                        </fieldset>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">{{ $editable ? 'Batal' : 'Tutup' }}</button>
                        @if($editable)<button type="submit" class="btn btn-primary">Simpan Soal</button>@endif
                    </div>
                </form>
            </div>
        </div>
@push('js')
<script>
(() => {
    const modal = document.getElementById('quizQuestionModal');
    if (!modal) return;
    const form = modal.querySelector('form');
    const title = modal.querySelector('.modal-title');
    const optionGroup = modal.querySelector('[data-question-options]');
    const options = [...optionGroup.querySelectorAll('input')];
    const types = [...form.querySelectorAll('[name="type"]')];
    const keys = [...modal.querySelectorAll('[data-key-option]')];
    const editable = modal.dataset.editable === '1';
    const retry = {{ \Illuminate\Support\Js::from(old('question_form')) }};
    const oldQuestion = {{ \Illuminate\Support\Js::from(\Illuminate\Support\Arr::only(request()->session()->getOldInput(), ['prompt', 'group', 'type', 'options', 'correct'])) }};

    function setKeyChoices(type, selected) {
        const multiple = type === 'multiple';
        optionGroup.hidden = !multiple;
        options.forEach(input => { input.disabled = !multiple; });
        const labels = multiple ? ['Pilihan A', 'Pilihan B', 'Pilihan C', 'Pilihan D'] : ['Benar', 'Salah'];
        keys.forEach((wrap, index) => {
            const input = wrap.querySelector('input');
            wrap.hidden = index >= labels.length;
            input.disabled = wrap.hidden;
            input.checked = !wrap.hidden && String(selected ?? '') === input.value;
            wrap.querySelector('label').textContent = labels[index] ?? '';
        });
    }

    types.forEach(input => input.addEventListener('change', () => setKeyChoices(input.value, null)));
    modal.addEventListener('show.bs.modal', event => {
        const button = event.relatedTarget;
        if (!button) return;
        const id = button.dataset.questionId;
        const question = id === retry ? oldQuestion : JSON.parse(button.dataset.question ?? '{}');
        title.textContent = id === 'new' ? 'Tambah Soal' : (editable ? 'Edit Soal' : 'Lihat Soal');
        form.action = button.dataset.questionAction;
        form.elements.namedItem('_method').disabled = id === 'new';
        form.elements.namedItem('question_form').value = id;
        form.elements.namedItem('prompt').value = question.prompt ?? '';
        form.elements.namedItem('group').value = question.group ?? '';
        const type = question.type === 'boolean' ? 'boolean' : 'multiple';
        types.forEach(input => { input.checked = input.value === type; });
        options.forEach((input, index) => { input.value = type === 'multiple' ? (question.options?.[index] ?? '') : ''; });
        setKeyChoices(type, question.correct);
        const error = modal.querySelector('[data-question-error]');
        if (error) error.hidden = id !== retry;
    });
    if (editable) {
        modal.addEventListener('shown.bs.modal', () => form.elements.namedItem('prompt').focus());
        const retryButton = [...document.querySelectorAll('[data-question-id]')].find(button => button.dataset.questionId === retry);
        if (retryButton) bootstrap.Modal.getOrCreateInstance(modal).show(retryButton);
    }
})();
</script>
@endpush
