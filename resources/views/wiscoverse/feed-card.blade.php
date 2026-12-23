<div class="card wis-post mb-3"><div class="card-body">
                    <div class="d-flex align-items-start gap-3">@include('wiscoverse.feed-avatar',['author'=>$post->author])<div class="flex-grow-1"><strong>{{ $post->author?->name }}</strong><div class="small text-muted">{{ $post->author?->instansi }} · <time datetime="{{ $post->created_at->toDateString() }}">{{ $post->created_at->locale('id')->translatedFormat('d F Y') }}</time></div></div>
                    @if(auth()->id() === $post->user_id || auth()->user()->role==='superadmin')<form action="{{ route('wiscoverse.feed.destroy',$post) }}" method="post" onsubmit="return confirm('Hapus postingan?')">@csrf @method('delete') @if($detail ?? false)<input type="hidden" name="reader_return" value="{{ in_array(request('from'),['home','saved'],true) ? request('from') : 'feed' }}">@endif <button class="btn btn-sm btn-outline-danger" title="Hapus postingan"><i class="bx bx-trash"></i></button></form>@endif</div>
                    @if($post->title)<h4 class="wis-post-title mt-3">{{ $post->title }}</h4>@endif
                    @if($post->photo)<img class="wis-feed-img wis-article-thumbnail mt-3 mb-3" loading="lazy" src="{{ route('wiscoverse.feed.photo',$post) }}" alt="{{ $post->title ?: 'Foto postingan' }}">@endif
                    @if($post->body_html)
                        <div class="wis-article-content mt-3 mb-3">{!! $post->body_html !!}</div>
                    @else
                        <p class="wis-text mt-3">{{ $post->body }}</p>
                    @endif

                    @if($post->knowledge && $post->knowledge->status==='published' && $post->knowledge->visibility==='public')<a class="d-block border rounded p-3 mb-3" href="{{ route('wiscoverse.show',$post->knowledge) }}"><i class="bx bx-book-open me-2"></i>{{ $post->knowledge->title }}</a>@endif
                    <div class="d-flex flex-wrap gap-2 border-top pt-3">
                        <form method="post" action="{{ route('wiscoverse.feed.react',[$post,'like']) }}">@csrf<button class="btn btn-sm {{ $post->liked?'btn-success':'btn-outline-success' }}"><i class="bx {{ $post->liked?'bxs-heart':'bx-heart' }}"></i> {{ $post->likes_count }} Suka</button></form>
                        <form method="post" action="{{ route('wiscoverse.feed.react',[$post,'save']) }}">@csrf<button class="btn btn-sm btn-outline-success"><i class="bx {{ $post->saved?'bxs-bookmark':'bx-bookmark' }}"></i> {{ $post->saved?'Tersimpan':'Simpan' }}</button></form>
                        <button class="btn btn-sm btn-outline-secondary" data-bs-toggle="collapse" data-bs-target="#comments-{{ $post->id }}"><i class="bx bx-comment"></i> {{ $post->comments->count() }} Komentar</button>
                    </div>
                    <div class="collapse {{ ($detail ?? false) ? 'show' : '' }} mt-3" id="comments-{{ $post->id }}">
                        @foreach($post->comments as $comment)<div class="wis-comment d-flex justify-content-between gap-2 mb-2"><div><strong>{{ $comment->author?->name }}</strong><div class="wis-text">{{ $comment->body }}</div><small class="text-muted">{{ $comment->created_at->diffForHumans() }}</small></div>@if(auth()->id()===$comment->user_id || auth()->user()->role==='superadmin')<form method="post" action="{{ route('wiscoverse.feed.comment.destroy',$comment) }}">@csrf @method('delete')<button class="btn btn-sm text-danger" title="Hapus komentar"><i class="bx bx-trash"></i></button></form>@endif</div>@endforeach
                        <form action="{{ route('wiscoverse.feed.comment',$post) }}" method="post" class="d-flex gap-2">@csrf<input class="form-control" name="body" placeholder="Tulis komentar..." required maxlength="3000"><button class="btn btn-success">Kirim</button></form>
                    </div>
                </div></div>