<a class="wis-feed-teaser" href="{{ route('wiscoverse.index',['tab'=>'feed','post'=>$post->id,'from'=>($sourceTab ?? 'feed') === 'saved' ? 'saved' : null,'feed_page'=>$sourcePage ?? null]) }}">
    <div class="d-flex align-items-center gap-3">
        @include('wiscoverse.feed-avatar',['author'=>$post->author])
        <div class="min-w-0 flex-grow-1">
            <strong class="wis-feed-author">{{ $post->author?->name ?? 'Pengguna Integral' }}</strong>
            <h6 class="wis-feed-teaser-title">{{ $post->title ?: \Illuminate\Support\Str::limit($post->body,100) }}</h6>
            <time class="small text-muted d-inline-flex align-items-center gap-1 mt-1" datetime="{{ $post->created_at->toDateString() }}"><i class="bx bx-calendar" aria-hidden="true"></i>{{ $post->created_at->locale('id')->translatedFormat('d F Y') }}</time>
        </div>
        <i class="bx bx-chevron-right wis-feed-teaser-arrow" aria-hidden="true"></i>
    </div>
</a>