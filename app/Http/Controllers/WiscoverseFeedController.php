<?php

namespace App\Http\Controllers;

use App\Models\{WiscoversePost, WiscoverseComment, WiscoverseKnowledge};
use Illuminate\Http\Request;
use App\Support\WiscoverseFeedContent;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\Storage;

class WiscoverseFeedController extends Controller
{
    public function store(Request $request)
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'body' => ['required', 'string', 'max:60000'],
            'body_format' => ['nullable', 'in:html,plain'],
            'photo' => ['nullable', 'image', 'mimes:jpeg,png,webp', 'max:5120'],
            'knowledge_id' => ['nullable', Rule::exists(WiscoverseKnowledge::class, 'id')],
            'responsibility' => ['required', 'accepted'],
        ], [
            'title.required' => 'Judul wajib diisi.',
            'body.required' => 'Deskripsi wajib diisi.',
            'responsibility.required' => 'Centang pernyataan tanggung jawab sebelum menyimpan.',
            'responsibility.accepted' => 'Centang pernyataan tanggung jawab sebelum menyimpan.',
        ]);
        $html = WiscoverseFeedContent::html($data['body'], ($data['body_format'] ?? 'plain') === 'html');
        $text = WiscoverseFeedContent::text($html);
        if ($text === '' || mb_strlen($text) > 10000) {
            throw ValidationException::withMessages(['body' => 'Deskripsi harus berisi tulisan dengan maksimal 10.000 karakter.']);
        }
        $data['body'] = $text;
        $data['body_html'] = $html;
        $data['responsibility_accepted_at'] = now();
        unset($data['responsibility'], $data['body_format']);
        if (!empty($data['knowledge_id'])) abort_unless(WiscoverseKnowledge::publishedFor($request->user())->where('visibility','public')->whereKey($data['knowledge_id'])->exists(),403);
        $data['photo'] = $request->file('photo')?->store('wiscoverse/feed','local');
        if ($request->hasFile('photo') && !$data['photo']) {
            throw ValidationException::withMessages(['photo' => 'Thumbnail gagal diunggah. Silakan coba lagi.']);
        }
        try {
            WiscoversePost::create($data + ['user_id'=>$request->user()->id]);
        } catch (\Throwable $e) {
            if ($data['photo']) Storage::disk('local')->delete($data['photo']);
            throw $e;
        }
        return redirect()->route('wiscoverse.index',['tab'=>'feed'])->with('success','Postingan diterbitkan.');
    }

    public function show(Request $request, WiscoversePost $post)
    {
        $user = $request->user();
        $post->increment('view_count');
        $post->load(['author:id,name,instansi', 'comments.author:id,name', 'knowledge']);
        $post->loadCount('likes');
        $post->loadExists([
            'likes as liked' => fn ($query) => $query->where('users.id', $user->id),
            'saves as saved' => fn ($query) => $query->where('users.id', $user->id),
        ]);
        return view('wiscoverse.feed-show', compact('post'));
    }
    public function photo(WiscoversePost $post)
    {
        abort_unless($post->photo && Storage::disk('local')->exists($post->photo),404);
        return Storage::disk('local')->response($post->photo);
    }

    public function react(Request $request, WiscoversePost $post, string $reaction)
    {
        abort_unless(in_array($reaction,['like','save']),404);
        ($reaction === 'like' ? $post->likes() : $post->saves())->toggle($request->user()->id);
        return back();
    }

    public function comment(Request $request, WiscoversePost $post)
    {
        $data = $request->validate(['body'=>'required|string|max:3000']);
        $post->comments()->create($data + ['user_id'=>$request->user()->id]);
        return back();
    }

    public function deleteComment(Request $request, WiscoverseComment $comment)
    {
        abort_unless($request->user()->role === 'superadmin' || $comment->user_id === $request->user()->id,403);
        $comment->delete();
        return back();
    }

    public function destroy(Request $request, WiscoversePost $post)
    {
        abort_unless($request->user()->role === 'superadmin' || $post->user_id === $request->user()->id,403);
        $post->delete();
        if ($post->photo) Storage::disk('local')->delete($post->photo);
        return $request->input('reader_return') === 'home' ? redirect()->route('wiscoverse.index') : back();
    }
}
