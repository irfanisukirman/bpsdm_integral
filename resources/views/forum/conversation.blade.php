<div class="forum-conversation" data-forum-conversation
    data-messages-url="{{ route('training.forum.messages', $training) }}"
    data-store-url="{{ route('training.forum.store', $training) }}"
    data-members-url="{{ route('training.forum.members', $training) }}"
    data-delete-url="{{ route('training.forum.destroy', [$training, '__MESSAGE__']) }}">
    <div class="forum-message-list" data-forum-messages role="log" aria-label="Percakapan forum" aria-live="polite">
        <div class="text-center text-muted py-5" data-forum-loading><span class="spinner-border spinner-border-sm me-2"></span>Memuat percakapan...</div>
    </div>
    <div class="forum-composer">
        <form data-forum-form class="d-flex align-items-end gap-2">
            <div class="flex-grow-1 forum-mention-input" style="min-width:0">
                <label for="forumInput" class="form-label small fw-semibold">Tulis pesan</label>
                <textarea id="forumInput" data-forum-input class="form-control" rows="2" maxlength="2000" placeholder="Tulis pesan atau ketik @ untuk menyebut anggota…" aria-autocomplete="list" aria-controls="forumMentionOptions" aria-expanded="false" required></textarea>
                <div class="forum-mention-options shadow-sm" id="forumMentionOptions" data-forum-mentions role="listbox" aria-label="Anggota forum" hidden></div>
                <small class="text-muted d-none d-sm-block">Ketik @ untuk mention. Enter untuk mengirim, Shift+Enter untuk baris baru.</small>
            </div>
            <button data-forum-send class="btn btn-primary flex-shrink-0" type="submit"><i class="bx bx-send me-1" aria-hidden="true"></i>Kirim</button>
        </form>
        <div data-forum-error class="alert alert-danger py-2 mt-2 mb-0" role="alert" hidden></div>
    </div>
</div>
@once
    @push('css')
        <link rel="stylesheet" href="{{ asset('assets/css/training-forum.css') }}?v=3">
    @endpush
    @push('js')
        <script src="{{ asset('assets/js/training-forum.js') }}?v=2" defer></script>
    @endpush
@endonce
