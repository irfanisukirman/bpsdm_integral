<div class="collapse {{ isset($comments) ? 'show mt-3' : '' }}" id="{{ $panelId }}"
     data-feed-comments="{{ route('wiscoverse.feed.comments', $post) }}" @if(isset($comments)) data-comments-loaded @endif>
    <div class="border-top p-3">
        <p class="small text-muted mb-2" data-comment-status role="status" hidden></p>
        <div data-comment-list>@isset($comments) @include('wiscoverse.inline-comments') @endisset</div>
        <form method="post" action="{{ route('wiscoverse.feed.comment', $post) }}" class="d-flex align-items-end gap-2 mt-2" data-comment-create>
            @csrf
            <textarea name="body" class="form-control" rows="2" aria-label="Tulis komentar" placeholder="Tulis komentar..." required maxlength="3000"></textarea>
            <button class="btn btn-success" type="submit">Kirim</button>
        </form>
    </div>
</div>
