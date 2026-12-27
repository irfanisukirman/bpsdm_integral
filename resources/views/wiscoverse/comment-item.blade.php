<div class="wis-comment d-flex justify-content-between align-items-start gap-2 mb-2">
    <div class="text-break flex-grow-1">
        <strong>{{ $comment->author?->name ?? 'Pengguna Integral' }}</strong>
        <div class="wis-text">{{ $comment->body }}</div>
        <div class="d-flex flex-wrap align-items-center gap-2 mt-1">
            <small class="text-muted">{{ $comment->created_at->diffForHumans() }}</small>
            <form method="post" action="{{ route('wiscoverse.feed.comment.like', $comment) }}" data-comment-like>
                @csrf
                <button class="btn btn-sm {{ $comment->liked ? 'btn-success' : 'btn-outline-success' }}" type="submit" aria-pressed="{{ $comment->liked ? 'true' : 'false' }}">
                    <i class="bx {{ $comment->liked ? 'bxs-heart' : 'bx-heart' }}" aria-hidden="true"></i>
                    Suka <span data-comment-likes>{{ $comment->likes_count }}</span>
                </button>
            </form>
            @if(!$reply)
                <button type="button" class="btn btn-sm btn-outline-secondary" data-comment-reply aria-expanded="false"
                        aria-controls="reply-comment-{{ $comment->id }}"><i class="bx bx-reply" aria-hidden="true"></i> Balas</button>
            @endif
        </div>
    </div>
    @if(auth()->id() === $comment->user_id || auth()->user()->role === 'superadmin')
        <form method="post" action="{{ route('wiscoverse.feed.comment.destroy', $comment) }}" data-comment-delete>
            @csrf
            @method('delete')
            <button class="btn btn-sm text-danger" type="submit" aria-label="Hapus komentar"><i class="bx bx-trash" aria-hidden="true"></i></button>
        </form>
    @endif
</div>
