<?php

namespace App\Http\Controllers;

use App\Models\{WiscoversePost, WiscoverseComment, WiscoverseKnowledge, WiscoverseFeedNotification};
use Illuminate\Http\Request;
use App\Support\WiscoverseFeedContent;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class WiscoverseFeedController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        $filters = $request->validate(['author'=>'nullable|integer|min:1','q'=>'nullable|string|max:200']);
        $search = trim($filters['q'] ?? '');
        $authorId = $filters['author'] ?? null;
        $posts = WiscoversePost::select(['id','user_id','title','body','created_at','photo','inline_images','view_count'])
            ->with('author:id,name,instansi,profile_photo,avatar')->withCount(['likes','comments'])
            ->withExists([
                'likes as liked'=>fn ($query) => $query->where('users.id',$user->id),
                'saves as saved'=>fn ($query) => $query->where('users.id',$user->id),
            ])
            ->when($authorId, fn ($query) => $query->where('user_id',$authorId))
            ->when($search !== '', fn ($query) => $query->where(fn ($match) => $match
                ->where('title','like','%'.$search.'%')->orWhere('body','like','%'.$search.'%')
                ->orWhereHas('author',fn ($author) => $author->where('name','like','%'.$search.'%'))))
            ->latest()->orderByDesc('id')->paginate(10,['*'],'feed_page')->withQueryString();
        $popularPosts = WiscoversePost::select(['id','user_id','title','body','view_count','created_at'])
            ->with('author:id,name,instansi,profile_photo,avatar')->withCount('likes')
            ->orderByDesc('view_count')->orderByDesc('likes_count')->latest()->orderByDesc('id')->limit(4)->get();
        $contributors = WiscoversePost::select('user_id')->selectRaw('COUNT(*) AS total')
            ->groupBy('user_id')->with('author:id,name,instansi,profile_photo,avatar')
            ->orderByDesc('total')->orderBy('user_id')->limit(5)->get();
        $latestKnowledge = WiscoverseKnowledge::publishedFor($user)->select(['id','title','thumbnail_path','user_id','view_count','published_at'])
            ->orderByDesc('published_at')->orderByDesc('id')->limit(4)->get();
        $myPosts = WiscoversePost::where('user_id',$user->id)->count();
        $myKnowledge = WiscoverseKnowledge::publishedFor($user)->where(fn ($q) => $q->where('user_id',$user->id)
            ->orWhereHas('authors',fn ($authors) => $authors->where('users.id',$user->id)))->count();
        $mySaved = WiscoversePost::whereHas('saves',fn ($q) => $q->where('users.id',$user->id))->count();

        return view('wiscoverse.feed-timeline',compact('posts','popularPosts','contributors','latestKnowledge','myPosts','myKnowledge','mySaved','authorId','search') + ['tab'=>'feed','viewer'=>$user]);
    }
    public function create()
    {
        return view('wiscoverse.feed-create', ['tab'=>'feed']);
    }
    public function store(Request $request)
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'body' => ['required', 'string', 'max:60000'],
            'body_format' => ['nullable', 'in:html,plain'],
            'photo' => ['nullable', 'image', 'mimes:jpeg,png,webp', 'max:5120'],
            'knowledge_id' => ['nullable', Rule::exists(WiscoverseKnowledge::class, 'id')],
            'responsibility' => ['required', 'accepted'],
            'inline_images' => ['nullable','array','max:5'],
            'inline_images.*' => ['required','image','mimes:jpeg,png,webp','max:5120'],
        ], [
            'title.required' => 'Judul wajib diisi.',
            'body.required' => 'Deskripsi wajib diisi.',
            'responsibility.required' => 'Centang pernyataan tanggung jawab sebelum menyimpan.',
            'responsibility.accepted' => 'Centang pernyataan tanggung jawab sebelum menyimpan.',
        ]);
        $body = $data['body'];
        $formatted = ($data['body_format'] ?? 'plain') === 'html';
        $uploads = $data['inline_images'] ?? [];
        foreach (array_keys($uploads) as $key) {
            if (!is_string($key) || !Str::isUuid($key)) {
                throw ValidationException::withMessages(['inline_images'=>'Identitas foto tidak valid.']);
            }
        }
        $html = WiscoverseFeedContent::html($body, $formatted, array_fill_keys(array_keys($uploads), '#'));
        $usedKeys = WiscoverseFeedContent::imageKeys($html);
        $text = WiscoverseFeedContent::text($html);
        if (($text === '' && !$usedKeys) || mb_strlen($text) > 10000) {
            throw ValidationException::withMessages(['body' => 'Deskripsi harus berisi tulisan atau foto dengan maksimal 10.000 karakter.']);
        }
        $data['body'] = $text;
        $data['responsibility_accepted_at'] = now();
        unset($data['responsibility'], $data['body_format'], $data['inline_images']);
        if (!empty($data['knowledge_id'])) abort_unless(WiscoverseKnowledge::publishedFor($request->user())->where('visibility','public')->whereKey($data['knowledge_id'])->exists(),403);

        $paths = [];
        try {
            $data['photo'] = $request->file('photo')?->store('wiscoverse/feed','local');
            if ($request->hasFile('photo')) {
                if (!$data['photo']) throw ValidationException::withMessages(['photo' => 'Thumbnail gagal diunggah.']);
                $paths[] = $data['photo'];
            }
            $images = [];
            foreach ($usedKeys as $key) {
                $path = $uploads[$key]->store('wiscoverse/feed/inline','local');
                if (!$path) throw ValidationException::withMessages(['inline_images' => 'Foto gagal diunggah. Silakan coba lagi.']);
                $images[$key] = $path;
                $paths[] = $path;
            }
            DB::transaction(function () use ($data,$images,$body,$formatted,$request) {
                $post = WiscoversePost::create($data + ['user_id'=>$request->user()->id,'inline_images'=>$images]);
                $imageSources = collect($images)->mapWithKeys(fn ($path,$key) => [
                    $key => route('wiscoverse.feed.inline-image', [$post,$key], false),
                ])->all();
                $post->update(['body_html'=>WiscoverseFeedContent::html($body, $formatted, $imageSources)]);
            });
        } catch (\Throwable $e) {
            Storage::disk('local')->delete($paths);
            throw $e;
        }

        $url = route('wiscoverse.index',['tab'=>'feed']);
        if ($request->expectsJson()) {
            $request->session()->flash('success','Postingan diterbitkan.');
            return response()->json(['redirect'=>$url],201);
        }
        return redirect($url)->with('success','Postingan diterbitkan.');
    }

    public function show(Request $request, WiscoversePost $post)
    {
        $user = $request->user();
        $post->increment('view_count');
        WiscoverseFeedNotification::unreadFor($user)->where('post_id',$post->id)->update(['read_at'=>now()]);
        $post->load(['author:id,name,instansi,profile_photo,avatar', 'knowledge']);
        $post->loadCount(['likes', 'comments']);
        $post->loadExists([
            'likes as liked' => fn ($query) => $query->where('users.id', $user->id),
            'saves as saved' => fn ($query) => $query->where('users.id', $user->id),
        ]);
        $otherPosts = WiscoversePost::select(['id','user_id','title','body','created_at'])->whereKeyNot($post->id)->where('user_id','!=',$post->user_id)
            ->with('author:id,name,instansi,profile_photo,avatar')->latest()->limit(8)->get();
        $comments = $this->commentPage($post, $user->id, 1);
        return view('wiscoverse.feed-show', compact('post','otherPosts','comments'));
    }
    public function inlineImage(WiscoversePost $post, string $imageKey)
    {
        $path = $post->inline_images[$imageKey] ?? null;
        $disk = Storage::disk('local');
        abort_unless($path && $disk->exists($path),404);
        $mime = $disk->mimeType($path);
        abort_unless(in_array($mime,['image/jpeg','image/png','image/webp'],true),404);
        return response()->file($disk->path($path),[
            'Content-Type'=>$mime,'Cache-Control'=>'private, no-store','X-Content-Type-Options'=>'nosniff',
        ]);
    }
    public function photo(WiscoversePost $post)
    {
        abort_unless($post->photo && Storage::disk('local')->exists($post->photo),404);
        return Storage::disk('local')->response($post->photo);
    }

    public function react(Request $request, WiscoversePost $post, string $reaction)
    {
        abort_unless(in_array($reaction,['like','save']),404);
        $user = $request->user();
        $result = DB::transaction(function () use ($post,$reaction,$user) {
            $post = WiscoversePost::lockForUpdate()->findOrFail($post->id);
            $relation = $reaction === 'like' ? $post->likes() : $post->saves();
            $result = $relation->toggle($user->id);
            if ($reaction === 'like' && $post->user_id !== $user->id) {
                if (!empty($result['attached'])) {
                    WiscoverseFeedNotification::create([
                        'post_id'=>$post->id,'recipient_id'=>$post->user_id,'actor_id'=>$user->id,'type'=>'like',
                    ]);
                } else {
                    WiscoverseFeedNotification::where('post_id',$post->id)->where('actor_id',$user->id)->where('type','like')->delete();
                }
            }
            return $result;
        });
        if ($request->expectsJson()) {
            return response()->json([
                'active'=>!empty($result['attached']),
                'count'=>$reaction === 'like' ? $post->likes()->count() : WiscoversePost::whereHas('saves',fn ($q) => $q->where('users.id',$request->user()->id))->count(),
            ]);
        }
        return back();
    }

    public function comments(Request $request, WiscoversePost $post)
    {
        $comments = $this->commentPage($post, $request->user()->id);
        return response()->json([
            'html' => view('wiscoverse.inline-comments', compact('comments'))->render(),
            'count' => $post->comments()->count(),
        ])->header('Cache-Control', 'private, no-store');
    }

    private function commentPage(WiscoversePost $post, int $viewerId, ?int $page = null)
    {
        $liked = fn ($query) => $query->where('users.id', $viewerId);
        return $post->comments()->whereNull('parent_id')
            ->with(['author:id,name', 'replies' => fn ($query) => $query
                ->with('author:id,name')->withCount('likes')->withExists(['likes as liked' => $liked])->orderBy('id')])
            ->withCount('likes')->withExists(['likes as liked' => $liked])
            ->latest()->orderByDesc('id')->simplePaginate(15, ['*'], 'comments_page', $page)->withPath(route('wiscoverse.feed.comments', $post));

    }

    public function comment(Request $request, WiscoversePost $post)
    {
        $data = $request->validate(['body' => 'required|string|max:3000', 'parent_id' => 'nullable|integer|min:1']);
        $user = $request->user();
        DB::transaction(function () use ($post, $data, $user) {
            $parent = isset($data['parent_id'])
                ? $post->comments()->whereNull('parent_id')->lockForUpdate()->findOrFail($data['parent_id'])
                : null;
            $comment = $post->comments()->create([
                'body' => $data['body'], 'parent_id' => $parent?->id, 'user_id' => $user->id,
            ]);
            $recipients = collect([$post->user_id, $parent?->user_id])->filter()->unique()->diff([$user->id]);
            foreach ($recipients as $recipient) {
                WiscoverseFeedNotification::create([
                    'post_id' => $post->id, 'recipient_id' => $recipient, 'actor_id' => $user->id,
                    'type' => 'comment', 'comment_id' => $comment->id,
                ]);
            }
        });

        return $request->expectsJson() ? response()->noContent() : back();
    }

    public function likeComment(Request $request, WiscoverseComment $comment)
    {
        $active = DB::transaction(function () use ($request, $comment) {
            $locked = WiscoverseComment::whereKey($comment->id)->lockForUpdate()->firstOrFail();

            return $locked->likes()->toggle($request->user()->id)['attached'] !== [];
        });

        return $request->expectsJson()
            ? response()->json(['active' => $active, 'count' => $comment->likes()->count()])
            : back();
    }

    public function deleteComment(Request $request, WiscoverseComment $comment)
    {
        abort_unless($request->user()->role === 'superadmin' || $comment->user_id === $request->user()->id,403);
        $comment->delete();
        return $request->expectsJson() ? response()->noContent() : back();
    }

    public function destroy(Request $request, WiscoversePost $post)
    {
        abort_unless($request->user()->role === 'superadmin' || $post->user_id === $request->user()->id,403);
        $post->delete();
        Storage::disk('local')->delete(array_filter([$post->photo,...array_values($post->inline_images ?? [])]));
        return match ($request->input('reader_return')) {
            'home' => redirect()->route('wiscoverse.index'),
            'feed', 'saved' => redirect()->route('wiscoverse.index',['tab'=>$request->input('reader_return')]),
            default => back(),
        };
    }
}
