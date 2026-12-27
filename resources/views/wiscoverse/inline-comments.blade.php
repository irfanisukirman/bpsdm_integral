@forelse($comments as $comment)
    @include('wiscoverse.comment-item', ['reply' => false])
    <div class="ms-3 ps-2 border-start mb-2">
        @foreach($comment->replies as $replyComment)
            @include('wiscoverse.comment-item', ['comment' => $replyComment, 'reply' => true])
        @endforeach
        <form method="post" action="{{ route('wiscoverse.feed.comment', $comment->post_id) }}" id="reply-comment-{{ $comment->id }}" data-comment-create hidden>
            @csrf
            <input type="hidden" name="parent_id" value="{{ $comment->id }}">
            <textarea name="body" class="form-control mb-2" rows="2" aria-label="Balas komentar" placeholder="Tulis balasan..." required maxlength="3000"></textarea>
            <button type="submit" class="btn btn-sm btn-success">Kirim Balasan</button>
        </form>
    </div>
@empty
    <p class="small text-muted mb-2">Belum ada komentar.</p>
@endforelse
@if($comments->hasPages())
    <nav class="d-flex flex-wrap gap-2 mb-2" aria-label="Halaman komentar">
        @if($comments->previousPageUrl())
            <button type="button" class="btn btn-sm btn-outline-secondary" data-comment-page="{{ $comments->previousPageUrl() }}">Komentar lebih baru</button>
        @endif
        @if($comments->nextPageUrl())
            <button type="button" class="btn btn-sm btn-outline-secondary" data-comment-page="{{ $comments->nextPageUrl() }}">Komentar lebih lama</button>
        @endif
    </nav>
@endif
