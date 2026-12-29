<?php

namespace App\Http\Controllers;

use App\Models\{LearningActivity, Training, User, WiscoverseCategory, WiscoverseKnowledge, WiscoversePost, WiscoverseComment};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB, Storage};
use Illuminate\Validation\{Rule, ValidationException};
use App\Support\WiscoverseFeedContent;
use Illuminate\Support\Str;

class WiscoverseController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        $tab = $request->query('tab', 'home');
        abort_unless(in_array($tab, ['home','repository','mine','review','saved','feed','settings','manage']), 404);
        if ($tab === 'home') return $this->home($request);
        if ($tab === 'feed' && $request->filled('post')) {
            $data = $request->validate(['post'=>'required|integer|min:1']);
            return app(WiscoverseFeedController::class)->show($request, WiscoversePost::findOrFail($data['post']));
        }
        if ($tab === 'feed') return app(WiscoverseFeedController::class)->index($request);
        $query = WiscoverseKnowledge::publishedFor($user);
        if ($tab === 'mine') $query = WiscoverseKnowledge::where('user_id', $user->id);
        if ($tab === 'review') {
            abort_unless(WiscoverseKnowledge::isReviewer($user), 403);
            $query = WiscoverseKnowledge::query()->reviewableBy($user)->where('status', 'pending');
        }
        if (in_array($tab,['settings','manage'])) abort_unless($user->role === 'superadmin', 403);
        if ($tab === 'manage') $query = WiscoverseKnowledge::query()->when($request->filled('status'), fn ($q) => $q->where('status',$request->query('status')));
        if ($tab === 'saved') $query->whereHas('favorites', fn ($q) => $q->where('users.id', $user->id));
        $search = trim((string) $request->query('q', ''));
        $query->when($search !== '', fn ($q) => $q->where(fn ($m) => $m->where('title', 'like', '%'.$search.'%')->orWhere('summary', 'like', '%'.$search.'%')->orWhere('keywords', 'like', '%'.$search.'%')))
            ->when($request->filled('category'), fn ($q) => $q->where('category_id', $request->query('category')))
            ->when($request->filled('institution'), fn ($q) => $q->whereHas('creator', fn ($u) => $u->where('instansi','like','%'.$request->query('institution').'%')));
        $entries = $query->with(['creator:id,name,instansi','category'])->withCount('favorites')
            ->when($request->query('sort') === 'popular', fn ($q) => $q->orderByDesc('view_count')->orderByDesc('favorites_count'))
            ->when(in_array($tab,['repository','saved'],true), fn ($q) => $q->orderByDesc('published_at'))
            ->latest()->orderByDesc('id')->paginate(12)->withQueryString();
        $categories = WiscoverseCategory::orderBy('name')->get();
        $posts = ($tab === 'saved') ? WiscoversePost::select(['id','user_id','title','body','created_at'])->with('author:id,name,instansi,profile_photo,avatar')
            ->when($tab === 'saved', fn ($q) => $q->whereHas('saves', fn ($s) => $s->where('users.id', $user->id)))
            ->latest()->paginate(10, ['*'], 'feed_page')->withQueryString() : null;
        return view('wiscoverse.index', compact('tab','entries','categories','posts','search'));
    }

    private function home(Request $request)
    {
        $user = $request->user();
        $search = trim($request->validate(['q' => 'nullable|string|max:200'])['q'] ?? '');
        $knowledge = WiscoverseKnowledge::publishedFor($user)
            ->when($search !== '', fn ($query) => $query->where(fn ($matches) => $matches
                ->where('title', 'like', '%'.$search.'%')
                ->orWhere('summary', 'like', '%'.$search.'%')
                ->orWhere('keywords', 'like', '%'.$search.'%')))
            ->with(['creator:id,name,instansi', 'category'])->withCount('favorites');

        $popular = $search === '' ? (clone $knowledge)->orderByDesc('view_count')
            ->orderByDesc('favorites_count')->orderByDesc('published_at')->orderByDesc('id')->limit(4)->get() : collect();
        $latest = $knowledge->orderByDesc('published_at')->orderByDesc('created_at')
            ->orderByDesc('id')->paginate(12)->withQueryString();
        $sidebarPosts = WiscoversePost::select(['id','user_id','title','body','created_at'])
            ->when($search !== '', fn ($query) => $query->where(fn ($matches) => $matches
                ->where('title', 'like', '%'.$search.'%')->orWhere('body', 'like', '%'.$search.'%')))
            ->with('author:id,name,instansi,profile_photo,avatar')->latest()->orderByDesc('id')->limit(12)->get();

        return view('wiscoverse.home', compact('popular','latest','sidebarPosts','search') + ['tab'=>'home']);
    }
    public function form(Request $request, ?WiscoverseKnowledge $knowledge = null)
    {
        $user = $request->user();
        if ($knowledge) abort_unless($knowledge->canEdit($user) && $knowledge->status !== 'pending', 403);
        $categories = WiscoverseCategory::orderBy('name')->get();
        $people = User::whereIn('id',array_unique([auth()->id(),...($knowledge?->authors->pluck('id')->all() ?? []),...($knowledge?->audience->pluck('id')->all() ?? []),...array_map('intval',(array) old('authors',[])),...array_map('intval',(array) old('audience',[]))]))->orderBy('name')->get(['id','name','instansi']);
        $materials = $this->materials($user);
        return view('wiscoverse.form', compact('knowledge','categories','people','materials'));
    }

    public function people(Request $request)
    {
        $term = trim($request->validate(['q'=>'required|string|min:2|max:100'])['q']);
        return User::where('name','like','%'.$term.'%')->orderBy('name')->limit(30)->get(['id','name','instansi']);
    }
    private function materials(User $user)
    {
        $trainings = Training::query();
        if ($user->role === 'admin_bidang') $trainings->whereNull('learning_organizer_id')->where('bidang', $user->bidang);
        elseif ($user->role === 'penyelenggara_pelatihan' && $user->learning_organizer_id) $trainings->where('learning_organizer_id', $user->learning_organizer_id);
        elseif ($user->role !== 'superadmin') return collect();
        $titles = $trainings->pluck('nama_pelatihan','id');
        return LearningActivity::whereIn('training_id', $titles->keys())->whereIn('type', ['file','video','label','announcement','image','link'])
            ->get()->map(function ($activity) use ($titles) {
                $activity->training_title = $titles[$activity->training_id];
                return $activity;
            });
    }

    public function save(Request $request, ?WiscoverseKnowledge $knowledge = null)
    {
        $user = $request->user();
        if ($knowledge) abort_unless($knowledge->canEdit($user) && $knowledge->status !== 'pending', 403);
        $data = $request->validate([
            'title'=>'required|string|max:255', 'summary'=>'required|string|max:90000','summary_format'=>'nullable|in:html,plain','inline_images'=>'nullable|array|max:5','inline_images.*'=>'required|image|mimes:jpeg,png,webp|max:5120', 'knowledge_date'=>'required|date',
            'category_id'=>['nullable',Rule::exists(WiscoverseCategory::class,'id')], 'keywords'=>'nullable|string|max:255',
            'visibility'=>['required',Rule::in(array_keys(WiscoverseKnowledge::VISIBILITIES))],
            'authors'=>'nullable|array|max:100', 'authors.*'=>'integer|distinct|exists:users,id',
            'audience'=>'required_if:visibility,individual|nullable|array|max:500', 'audience.*'=>'integer|distinct|exists:users,id',
            'text'=>'nullable|string|max:100000', 'article'=>'nullable|url:http,https|max:2048', 'video'=>'nullable|url:http,https|max:2048',
            'pp_number'=>'nullable|required_with:pp_year,pp_subject|string|max:100', 'pp_year'=>'nullable|required_with:pp_number|integer|min:1800|max:2100',
            'pp_subject'=>'nullable|required_with:pp_number|string|max:500', 'pp_reference'=>'nullable|string|max:5000', 'pp_derivative'=>'nullable|string|max:5000',
            'documents'=>'nullable|array|max:10', 'documents.*'=>'file|mimes:pdf|max:20480',
            'video_file'=>'prohibited',
            'innovation'=>'nullable|file|mimes:pdf|max:20480',
            'innovation_proof'=>'nullable|file|mimes:pdf|max:20480',
            'materials'=>'nullable|array|max:30', 'materials.*'=>'integer|distinct',
            'remove_files'=>'nullable|array', 'remove_files.*'=>'integer',
            'thumbnail'=>['nullable','image','mimes:jpg,jpeg,png,webp','max:5120'],
            'remove_thumbnail'=>['nullable','boolean'],
        ]);
        if (filled($data['video'] ?? null) && !WiscoverseKnowledge::youtubeEmbedUrlFor($data['video'])
            && ($knowledge?->contents['video'] ?? null) !== $data['video']) {
            throw ValidationException::withMessages(['video'=>'Masukkan tautan video YouTube yang valid (youtube.com atau youtu.be).']);
        }
        $keywords = implode(', ', WiscoverseKnowledge::keywordTags($data['keywords'] ?? null));
        if (mb_strlen($keywords) > 255) {
            throw ValidationException::withMessages(['keywords'=>'Jumlah karakter semua tagar maksimal 255.']);
        }
        $data['keywords'] = $keywords !== '' ? $keywords : null;
        $summary = $data['summary'];
        $formatted = ($data['summary_format'] ?? 'plain') === 'html';
        $summaryUploads = $data['inline_images'] ?? [];
        $previousImages = $knowledge?->summary_images ?? [];
        foreach (array_keys($summaryUploads) as $imageKey) {
            if (!is_string($imageKey) || !Str::isUuid($imageKey)) {
                throw ValidationException::withMessages(['inline_images'=>'Identitas foto tidak valid.']);
            }
        }
        $availableImages = array_unique([...array_keys($previousImages),...array_keys($summaryUploads)]);
        $summaryHtml = WiscoverseFeedContent::html($summary,$formatted,array_fill_keys($availableImages,'#'));
        $summaryKeys = WiscoverseFeedContent::imageKeys($summaryHtml);
        $data['summary'] = WiscoverseFeedContent::text($summaryHtml);
        if (($data['summary'] === '' && !$summaryKeys) || mb_strlen($data['summary']) > 15000 || count($summaryKeys) > 5) {
            throw ValidationException::withMessages(['summary'=>'Isi rangkuman dengan maksimal 15.000 karakter dan 5 foto.']);
        }
        $key = $knowledge?->institution_key ?? WiscoverseKnowledge::institutionKey($user);
        if ($data['visibility'] === 'institution' && !$key) throw ValidationException::withMessages(['visibility'=>'Lengkapi instansi di profil terlebih dahulu.']);
        $contents = collect(['text','article','video','pp_number','pp_year','pp_subject','pp_reference','pp_derivative'])->mapWithKeys(fn ($field) => [$field => $data[$field] ?? null])->all();
        $oldFiles = $knowledge?->contents['files'] ?? [];
        $files = array_values(array_filter($oldFiles, fn ($file,$index) => !in_array($index, $data['remove_files'] ?? []), ARRAY_FILTER_USE_BOTH));
        $selected = collect($data['materials'] ?? []);
        $available = $this->materials($user)->keyBy('id');
        if ($selected->contains(fn ($id) => !$available->has($id))) throw ValidationException::withMessages(['materials'=>'Materi hanya dapat dipublikasikan oleh pengelola pelatihan terkait.']);
        $newPaths = [];
        $disk = Storage::disk('local');
        $thumbnail = !empty($data['remove_thumbnail']) ? null : $knowledge?->thumbnail_path;
        try {
            $summaryImages = [];
            foreach ($summaryKeys as $imageKey) {
                if (isset($summaryUploads[$imageKey])) {
                    $path = $summaryUploads[$imageKey]->store('wiscoverse/summary','local');
                    if (!$path) throw ValidationException::withMessages(['inline_images'=>'Foto rangkuman gagal diunggah.']);
                    $newPaths[] = $path;
                    $summaryImages[$imageKey] = $path;
                } else {
                    $summaryImages[$imageKey] = $previousImages[$imageKey];
                }
            }
            if ($request->hasFile('thumbnail')) {
                $thumbnail = $request->file('thumbnail')->store('wiscoverse/thumbnails','local');
                if (!$thumbnail) throw new \RuntimeException('Thumbnail gagal diunggah.');
                $newPaths[] = $thumbnail;
            }
            foreach (['documents','innovation','innovation_proof'] as $kind) {
                $uploads = $request->file($kind);
                foreach (is_array($uploads) ? $uploads : array_filter([$uploads]) as $upload) {
                    $path = $upload->store('wiscoverse/files','local');
                    if (!$path) throw new \RuntimeException('Unggahan gagal.');
                    $newPaths[] = $path;
                    if ($kind !== 'documents') $files = array_values(array_filter($files, fn ($f) => $f['kind'] !== $kind));
                    $files[] = ['path'=>$path,'name'=>$upload->getClientOriginalName(),'kind'=>$kind];
                }
            }
            $contents['materials'] = $knowledge?->contents['materials'] ?? [];
            foreach ($selected as $id) {
                $activity = $available[$id];
                $material = ['title'=>$activity->title,'training'=>$activity->training_title,'text'=>strip_tags((string) $activity->body),'url'=>$activity->video_url ?: $activity->link_url];
                if ($activity->path && $disk->exists($activity->path)) {
                    $path = 'wiscoverse/files/'.\Illuminate\Support\Str::uuid().'.'.pathinfo($activity->path, PATHINFO_EXTENSION);
                    if (!$disk->copy($activity->path,$path)) throw new \RuntimeException('Materi gagal disalin.');
                    $newPaths[] = $path;
                    $files[] = ['path'=>$path,'name'=>$activity->filename ?: $activity->title,'kind'=>'material'];
                }
                $contents['materials'][] = $material;
            }
            $kinds = collect($files)->pluck('kind');
            if ($kinds->contains('innovation') !== $kinds->contains('innovation_proof')) {
                throw ValidationException::withMessages(['innovation'=>'Lengkapi File Inovasi dan File Bukti Inovasi.']);
            }
            if (!array_filter($contents) && !$files) throw ValidationException::withMessages(['text'=>'Tambahkan minimal satu jenis konten pengetahuan.']);
            $contents['files'] = $files;
            DB::transaction(function () use (&$knowledge,$user,$data,$key,$contents,$thumbnail,$summaryImages,$summary,$formatted) {
                if ($knowledge) {
                    $knowledge = WiscoverseKnowledge::lockForUpdate()->findOrFail($knowledge->id);
                    abort_unless($knowledge->canEdit($user) && $knowledge->status !== 'pending', 403);
                    $this->record($knowledge,$user,'Sebelum perubahan');
                } else {
                    $knowledge = new WiscoverseKnowledge(['user_id'=>$user->id]);
                }
                $knowledge->fill(collect($data)->only(['title','summary','knowledge_date','category_id','keywords','visibility'])->all() + [
                    'institution_key'=>$key,'contents'=>$contents,'thumbnail_path'=>$thumbnail,'summary_images'=>$summaryImages,'status'=>'draft','reviewer_id'=>null,'review_note'=>null,'published_at'=>null,
                ])->save();
                $knowledge->update(['summary_html'=>WiscoverseFeedContent::html($summary,$formatted,$knowledge->summaryImageSources())]);
                $knowledge->authors()->sync(array_unique([$knowledge->user_id,...($data['authors'] ?? [])]));
                $knowledge->audience()->sync($data['visibility'] === 'individual' ? $data['audience'] : []);
                $this->record($knowledge,$user,'Simpan draft');
            });
        } catch (\Throwable $e) {
            $disk->delete($newPaths);
            throw $e;
        }
        $url = route('wiscoverse.show',$knowledge);
        if ($request->expectsJson()) {
            $request->session()->flash('success','Pengetahuan disimpan sebagai draft.');
            return response()->json(['redirect'=>$url]);
        }
        return redirect($url)->with('success','Pengetahuan disimpan sebagai draft.');
    }

    private function record(WiscoverseKnowledge $knowledge, User $user, string $action): void
    {
        $knowledge->revisions()->create(['user_id'=>$user->id,'action'=>$action,'snapshot'=>$knowledge->getAttributes() + ['authors'=>$knowledge->authors()->pluck('users.id')->all(),'audience'=>$knowledge->audience()->pluck('users.id')->all()]]);
    }

    public function show(Request $request, WiscoverseKnowledge $knowledge)
    {
        abort_unless($knowledge->canView($request->user()),403);
        $fromHome = in_array($request->query('from'), ['home','feed'], true);
        if ($knowledge->status === 'published' && ($fromHome || $request->user()->id !== $knowledge->user_id)) {
            $knowledge->increment('view_count');
        }
        $knowledge->load(['creator','category','authors','reviewer']);
        $reviewers = $knowledge->canEdit($request->user()) ? User::withRoles(['admin_kms','superadmin'])->with('roleAssignments')->orderBy('name')->get()->filter(fn ($u) => $u->hasAssignedRole('superadmin') || ($knowledge->institution_key && WiscoverseKnowledge::reviewerInstitutionKey($u) === $knowledge->institution_key)) : collect();
        if ($revision = $knowledge->revisions()->latest('id')->first()) {
            \App\Models\NotificationRead::firstOrCreate(['user_id'=>$request->user()->id,'notification_key'=>'wiscoverse-'.$revision->id],['read_at'=>now()]);
        }
        $relatedContent = $fromHome && $knowledge->category_id
            ? WiscoverseKnowledge::publishedFor($request->user())->where('category_id',$knowledge->category_id)
                ->whereKeyNot($knowledge->id)->orderByDesc('published_at')->orderByDesc('id')->limit(5)->get()
            : collect();
        return view('wiscoverse.show', compact('knowledge','reviewers','fromHome','relatedContent'));
    }

    public function submit(Request $request, WiscoverseKnowledge $knowledge)
    {
        $user = $request->user();
        $data = $request->validate(['reviewer_id'=>'required|exists:users,id']);
        $reviewer = User::findOrFail($data['reviewer_id']);
        DB::transaction(function () use ($user,$knowledge,$reviewer) {
            $knowledge = WiscoverseKnowledge::lockForUpdate()->findOrFail($knowledge->id);
            abort_unless($knowledge->canEdit($user) && in_array($knowledge->status,['draft','revision','rejected']),403);
            abort_unless($reviewer->hasAssignedRole('superadmin') || ($reviewer->hasAssignedRole('admin_kms') && $knowledge->institution_key && WiscoverseKnowledge::reviewerInstitutionKey($reviewer) === $knowledge->institution_key),422,'Admin KMS tidak sesuai instansi.');
            $knowledge->update(['reviewer_id'=>$reviewer->id,'status'=>'pending','review_note'=>null]);
            $this->record($knowledge,$user,'Dikirim untuk persetujuan');
        });
        return back()->with('success','Pengetahuan dikirim kepada admin.');
    }

    public function review(Request $request, WiscoverseKnowledge $knowledge)
    {
        $user = $request->user();
        $data = $request->validate(['status'=>'required|in:published,revision,rejected','review_note'=>'required_unless:status,published|nullable|string|max:5000']);
        DB::transaction(function () use ($knowledge,$user,$data) {
            $knowledge = WiscoverseKnowledge::lockForUpdate()->findOrFail($knowledge->id);
            abort_unless($knowledge->status === 'pending' && WiscoverseKnowledge::whereKey($knowledge->id)->reviewableBy($user)->exists(),403);
            $knowledge->update($data + ['published_at'=>$data['status']==='published' ? now() : null]);
            $this->record($knowledge,$user,WiscoverseKnowledge::STATUSES[$data['status']]);
        });
        return back()->with('success','Hasil persetujuan disimpan.');
    }

    public function publicCatalog(Request $request)
    {
        $search = $request->query('pengetahuan_q');
        $knowledgeSearch = is_string($search) ? mb_substr(trim($search), 0, 200) : '';
        $query = WiscoverseKnowledge::publiclyPublished()
            ->with(['creator:id,name,instansi', 'category'])->withCount('favorites');
        $popularKnowledge = $knowledgeSearch === '' ? (clone $query)
            ->orderByDesc('view_count')->orderByDesc('published_at')->orderByDesc('id')->limit(4)->get() : collect();
        $publicKnowledge = $query->when($knowledgeSearch !== '', fn ($query) => $query->where(fn ($match) => $match
            ->where('title', 'like', '%'.$knowledgeSearch.'%')->orWhere('summary', 'like', '%'.$knowledgeSearch.'%')
            ->orWhere('keywords', 'like', '%'.$knowledgeSearch.'%')))
            ->orderByDesc('published_at')->orderByDesc('id')->paginate(12, ['*'], 'pengetahuan')
            ->appends(['pengetahuan_q' => $knowledgeSearch ?: null]);

        return view('wiscoverse.public-library', compact('publicKnowledge', 'popularKnowledge', 'knowledgeSearch'));
    }

    public function publicShow(WiscoverseKnowledge $knowledge)
    {
        abort_unless($knowledge->isPubliclyPublished(), 404);
        $knowledge->increment('view_count');
        $knowledge->load(['creator:id,name,instansi','category','authors:id,name']);
        return response()->view('wiscoverse.public-show', compact('knowledge'))
            ->header('Cache-Control', 'private, no-store');
    }

    private function authorizeAttachment(Request $request, WiscoverseKnowledge $knowledge): void
    {
        if ($request->routeIs('public.wiscoverse.*')) {
            abort_unless($knowledge->isPubliclyPublished(), 404);
            return;
        }

        abort_unless($knowledge->canView($request->user()), 403);
    }
    public function summaryImage(Request $request, WiscoverseKnowledge $knowledge, string $imageKey)
    {
        $this->authorizeAttachment($request,$knowledge);
        $path = $knowledge->summary_images[$imageKey] ?? null;
        $disk = Storage::disk('local');
        abort_unless($path && $disk->exists($path),404);
        $mime = $disk->mimeType($path);
        abort_unless(in_array($mime,['image/jpeg','image/png','image/webp'],true),404);
        return response()->file($disk->path($path),[
            'Content-Type'=>$mime,'Cache-Control'=>'private, no-store','X-Content-Type-Options'=>'nosniff',
        ]);
    }
    public function thumbnail(Request $request, WiscoverseKnowledge $knowledge)
    {
        $this->authorizeAttachment($request, $knowledge);
        $disk = Storage::disk('local');
        abort_unless($knowledge->thumbnail_path && $disk->exists($knowledge->thumbnail_path), 404);
        $mime = $disk->mimeType($knowledge->thumbnail_path);
        abort_unless(in_array($mime, ['image/jpeg','image/png','image/webp'], true), 404);
        return response()->file($disk->path($knowledge->thumbnail_path), [
            'Content-Type'=>$mime, 'X-Content-Type-Options'=>'nosniff','Cache-Control'=>'private, no-store',
        ]);
    }
    public function download(Request $request, WiscoverseKnowledge $knowledge, int $file)
    {
        $this->authorizeAttachment($request, $knowledge);
        $attachment = $knowledge->contents['files'][$file] ?? null;
        abort_unless($attachment && Storage::disk('local')->exists($attachment['path']),404);
        return Storage::disk('local')->download($attachment['path'],$attachment['name'], ['Cache-Control'=>'private, no-store','X-Content-Type-Options'=>'nosniff']);
    }

    public function preview(Request $request, WiscoverseKnowledge $knowledge, int $file)
    {
        $this->authorizeAttachment($request, $knowledge);
        $attachment = $knowledge->contents['files'][$file] ?? null;
        $disk = Storage::disk('local');
        abort_unless($attachment && $disk->exists($attachment['path']),404);
        $mime = $disk->mimeType($attachment['path']);
        abort_unless(in_array($mime,['image/jpeg','image/png','image/webp','video/mp4','video/webm','application/pdf']),404);
        return response()->file($disk->path($attachment['path']),['Content-Type'=>$mime,'X-Content-Type-Options'=>'nosniff','Cache-Control'=>'private, no-store']);
    }
    public function destroy(Request $request, WiscoverseKnowledge $knowledge)
    {
        abort_unless($knowledge->canEdit($request->user()),403);
        $paths = DB::transaction(function () use ($knowledge) {
            $knowledge = WiscoverseKnowledge::lockForUpdate()->findOrFail($knowledge->id);
            $paths = collect($knowledge->contents['files'] ?? [])->pluck('path')->push($knowledge->thumbnail_path)->merge(array_values($knowledge->summary_images ?? []));
            foreach ($knowledge->revisions as $revision) {
                $contents = json_decode($revision->snapshot['contents'] ?? '{}', true);
                $images = $revision->snapshot['summary_images'] ?? null;
                $images = is_string($images) ? json_decode($images,true) : $images;
                $paths = $paths->merge(collect($contents['files'] ?? [])->pluck('path'))->push($revision->snapshot['thumbnail_path'] ?? null)->merge(array_values($images ?? []));
            }
            $knowledge->delete();
            return $paths->filter()->unique()->all();
        });
        Storage::disk('local')->delete($paths);
        return redirect()->route('wiscoverse.index',['tab'=>'mine'])->with('success','Pengetahuan dihapus.');
    }

    public function favorite(Request $request, WiscoverseKnowledge $knowledge)
    {
        abort_unless(WiscoverseKnowledge::publishedFor($request->user())->whereKey($knowledge->id)->exists(),403);
        $knowledge->favorites()->toggle($request->user()->id);
        return back();
    }

    public function category(Request $request, ?WiscoverseCategory $category = null)
    {
        abort_unless($request->user()->role === 'superadmin',403);
        if ($request->isMethod('delete')) {
            $category->delete();
        } else {
            $data = $request->validate(['name'=>['required','string','max:100',Rule::unique(WiscoverseCategory::class,'name')->ignore($category?->id)]]);
            ($category ?? new WiscoverseCategory())->fill($data)->save();
        }
        return back()->with('success','Kategori diperbarui.');
    }
}
