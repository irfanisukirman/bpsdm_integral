@php
    $postUrl = route('wiscoverse.index',['tab'=>'feed','post'=>$post->id,'feed_page'=>$posts->currentPage(),'author'=>$authorId,'q'=>$search ?: null]);
    $preview = \Illuminate\Support\Str::limit(\Illuminate\Support\Str::squish($post->body ?? ''),320);
    $media = [];
    if ($post->photo) $media[] = route('wiscoverse.feed.photo',$post);
    foreach(array_keys($post->inline_images ?? []) as $key) {
        $media[] = route('wiscoverse.feed.inline-image',[$post,$key]);
    }
    $mediaCount = count($media);
@endphp
<article class="card wis-social-post" id="feed-{{ $post->id }}">
    <div class="wis-social-post-header">
        @include('wiscoverse.feed-avatar',['author'=>$post->author])
        <div class="flex-grow-1 min-w-0">
            <a href="{{ route('wiscoverse.index',['tab'=>'feed','author'=>$post->user_id]) }}" class="wis-social-author-name">{{ $post->author?->name ?? 'Pengguna Integral' }}</a>
            @if($post->author?->instansi)<div class="small text-muted text-break">{{ $post->author->instansi }}</div>@endif
            <time class="small text-muted" datetime="{{ $post->created_at->toDateString() }}">{{ $post->created_at->locale('id')->translatedFormat('d F Y') }}</time>
        </div>
        @if(auth()->id() === $post->user_id || auth()->user()->role==='superadmin')
            <div class="dropdown">
                <button type="button" class="wis-social-more" title="Opsi postingan" aria-label="Opsi postingan" data-bs-toggle="dropdown"><i class="bx bx-dots-horizontal-rounded"></i></button>
                <div class="dropdown-menu dropdown-menu-end">
                    <form method="post" action="{{ route('wiscoverse.feed.destroy',$post) }}" onsubmit="return confirm('Hapus postingan ini?')">@csrf @method('delete')<button class="dropdown-item text-danger"><i class="bx bx-trash me-2"></i>Hapus postingan</button></form>
                </div>
            </div>
        @endif
    </div>
    <div class="wis-social-post-content">
        <a class="wis-social-post-title" href="{{ $postUrl }}">{{ $post->title ?: \Illuminate\Support\Str::limit($post->body,100) }}</a>
        @if($preview !== '' && $post->title)<p class="wis-social-post-preview">{{ $preview }}</p>@endif
        <a class="wis-social-read-more" href="{{ $postUrl }}">Baca Selengkapnya <i class="bx bx-chevron-right"></i></a>
    </div>
    @if($mediaCount)
        <a href="{{ $postUrl }}" class="wis-social-media {{ $mediaCount===1?'is-single':'' }}" aria-label="Lihat foto pada feed">
            @foreach(array_slice($media,0,3) as $index=>$url)
                <div class="wis-social-media-item"><img src="{{ $url }}" alt="Foto postingan {{ $index+1 }}" loading="lazy">@if($index===2 && $mediaCount>3)<span class="wis-social-media-more">+{{ $mediaCount-3 }}</span>@endif</div>
            @endforeach
        </a>
    @endif
    <div class="wis-social-metrics">
        <span><i class="bx bxs-heart wis-social-heart"></i> <span data-like-count>{{ number_format($post->likes_count,0,',','.') }}</span> suka</span>
        <span><span data-comment-count>{{ number_format($post->comments_count,0,',','.') }}</span> komentar <span class="mx-1">·</span> <i class="bx bx-show"></i> {{ number_format($post->view_count,0,',','.') }}</span>
    </div>
    <div class="wis-social-actions">
        <form method="post" action="{{ route('wiscoverse.feed.react',[$post,'like']) }}" data-feed-reaction="like">@csrf
            <button type="submit" class="wis-social-action {{ $post->liked?'is-active':'' }}" aria-pressed="{{ $post->liked?'true':'false' }}"><i class="bx {{ $post->liked?'bxs-heart':'bx-heart' }}"></i><span>{{ $post->liked?'Disukai':'Suka' }}</span></button>
        </form>
        <button type="button" class="wis-social-action" data-bs-toggle="collapse" data-bs-target="#timeline-comments-{{ $post->id }}" aria-expanded="false" aria-controls="timeline-comments-{{ $post->id }}"><i class="bx bx-comment"></i><span>Komentar</span></button>
        <form method="post" action="{{ route('wiscoverse.feed.react',[$post,'save']) }}" data-feed-reaction="save">@csrf
            <button type="submit" class="wis-social-action {{ $post->saved?'is-active':'' }}" aria-pressed="{{ $post->saved?'true':'false' }}"><i class="bx {{ $post->saved?'bxs-bookmark':'bx-bookmark' }}"></i><span>{{ $post->saved?'Tersimpan':'Simpan' }}</span></button>
        </form>
        <button type="button" class="wis-social-action" data-feed-share="{{ route('wiscoverse.index',['tab'=>'feed','post'=>$post->id]) }}" data-share-title="{{ $post->title ?: 'Feed Wiscoverse' }}"><i class="bx bx-share-alt"></i><span>Bagikan</span></button>
    </div>
    @include('wiscoverse.comment-panel', ['panelId' => 'timeline-comments-'.$post->id])
</article>