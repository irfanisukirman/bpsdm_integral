<?php

namespace App\Http\Controllers;

use App\Models\{LearningActivity, Training, User, WiscoverseCategory, WiscoverseKnowledge, WiscoversePost, WiscoverseComment};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB, Storage};
use Illuminate\Validation\{Rule, ValidationException};

class WiscoverseController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        $tab = $request->query('tab', 'home');
        abort_unless(in_array($tab, ['home','repository','mine','review','saved','feed','settings','manage']), 404);
        if ($tab === 'home') return $this->home($request);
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
            ->when($request->query('sort') === 'popular', fn ($q) => $q->orderByDesc('favorites_count'))->latest()->paginate(12)->withQueryString();
        $categories = WiscoverseCategory::orderBy('name')->get();
        $posts = in_array($tab, ['feed','saved']) ? WiscoversePost::with(['author:id,name,instansi','comments.author:id,name','knowledge'])
            ->withCount('likes')->withExists(['likes as liked' => fn ($q) => $q->where('users.id', $user->id), 'saves as saved' => fn ($q) => $q->where('users.id', $user->id)])
            ->when($tab === 'saved', fn ($q) => $q->whereHas('saves', fn ($s) => $s->where('users.id', $user->id)))
            ->latest()->paginate(10, ['*'], 'feed_page')->withQueryString() : null;
        $shareable = $tab === 'feed' ? WiscoverseKnowledge::publishedFor($user)->where('visibility','public')->orderBy('title')->get(['id','title']) : collect();
        return view('wiscoverse.index', compact('tab','entries','categories','posts','shareable','search'));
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
            ->selectRaw("id, 'knowledge' as content_type, COALESCE(published_at, created_at) as published");
        $feed = WiscoversePost::query()
            ->when($search !== '', fn ($query) => $query->where(fn ($matches) => $matches
                ->where('title', 'like', '%'.$search.'%')->orWhere('body', 'like', '%'.$search.'%')))
            ->selectRaw("id, 'feed' as content_type, created_at as published");

        $results = DB::query()->fromSub($knowledge->unionAll($feed), 'catalog')
            ->orderByDesc('published')->orderBy('content_type')->orderByDesc('id')
            ->paginate(12)->withQueryString();
        $knowledgeEntries = WiscoverseKnowledge::publishedFor($user)
            ->whereIn('id', $results->getCollection()->where('content_type', 'knowledge')->pluck('id'))
            ->with(['creator:id,name,instansi', 'category'])->withCount('favorites')->get()->keyBy('id');
        $feedEntries = WiscoversePost::whereIn('id', $results->getCollection()->where('content_type', 'feed')->pluck('id'))
            ->with('author:id,name,instansi')->withCount('likes')->get()->keyBy('id');
        $results->setCollection($results->getCollection()->map(fn ($result) => [
            'kind' => $result->content_type,
            'entry' => ($result->content_type === 'knowledge' ? $knowledgeEntries : $feedEntries)->get($result->id),
        ])->filter(fn ($result) => $result['entry'])->values());

        return view('wiscoverse.home', ['tab' => 'home', 'results' => $results, 'search' => $search]);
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
            'title'=>'required|string|max:255', 'summary'=>'required|string|max:15000', 'knowledge_date'=>'required|date',
            'category_id'=>['nullable',Rule::exists(WiscoverseCategory::class,'id')], 'keywords'=>'nullable|string|max:255',
            'visibility'=>['required',Rule::in(array_keys(WiscoverseKnowledge::VISIBILITIES))],
            'authors'=>'nullable|array|max:100', 'authors.*'=>'integer|distinct|exists:users,id',
            'audience'=>'required_if:visibility,individual|nullable|array|max:500', 'audience.*'=>'integer|distinct|exists:users,id',
            'text'=>'nullable|string|max:100000', 'article'=>'nullable|url:http,https|max:2048', 'video'=>'nullable|url:http,https|max:2048',
            'pp_number'=>'nullable|required_with:pp_year,pp_subject|string|max:100', 'pp_year'=>'nullable|required_with:pp_number|integer|min:1800|max:2100',
            'pp_subject'=>'nullable|required_with:pp_number|string|max:500', 'pp_reference'=>'nullable|string|max:5000', 'pp_derivative'=>'nullable|string|max:5000',
            'documents'=>'nullable|array|max:10', 'documents.*'=>'file|mimes:pdf,doc,docx,xls,xlsx,ppt,pptx,txt,jpg,jpeg,png,webp|max:20480',
            'video_file'=>'nullable|file|mimes:mp4,webm|max:20480',
            'innovation'=>'nullable|file|mimes:pdf,doc,docx,xls,xlsx,ppt,pptx,jpg,jpeg,png|max:20480',
            'innovation_proof'=>'nullable|file|mimes:pdf,doc,docx,jpg,jpeg,png,mp4|max:20480',
            'materials'=>'nullable|array|max:30', 'materials.*'=>'integer|distinct',
            'remove_files'=>'nullable|array', 'remove_files.*'=>'integer',
        ]);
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
        try {
            foreach (['documents','innovation','innovation_proof','video_file'] as $kind) {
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
            DB::transaction(function () use (&$knowledge,$user,$data,$key,$contents) {
                if ($knowledge) {
                    $knowledge = WiscoverseKnowledge::lockForUpdate()->findOrFail($knowledge->id);
                    abort_unless($knowledge->canEdit($user) && $knowledge->status !== 'pending', 403);
                    $this->record($knowledge,$user,'Sebelum perubahan');
                } else {
                    $knowledge = new WiscoverseKnowledge(['user_id'=>$user->id]);
                }
                $knowledge->fill(collect($data)->only(['title','summary','knowledge_date','category_id','keywords','visibility'])->all() + [
                    'institution_key'=>$key,'contents'=>$contents,'status'=>'draft','reviewer_id'=>null,'review_note'=>null,'published_at'=>null,
                ])->save();
                $knowledge->authors()->sync(array_unique([$knowledge->user_id,...($data['authors'] ?? [])]));
                $knowledge->audience()->sync($data['visibility'] === 'individual' ? $data['audience'] : []);
                $this->record($knowledge,$user,'Simpan draft');
            });
        } catch (\Throwable $e) {
            $disk->delete($newPaths);
            throw $e;
        }
        return redirect()->route('wiscoverse.show',$knowledge)->with('success','Pengetahuan disimpan sebagai draft.');
    }

    private function record(WiscoverseKnowledge $knowledge, User $user, string $action): void
    {
        $knowledge->revisions()->create(['user_id'=>$user->id,'action'=>$action,'snapshot'=>$knowledge->getAttributes() + ['authors'=>$knowledge->authors()->pluck('users.id')->all(),'audience'=>$knowledge->audience()->pluck('users.id')->all()]]);
    }

    public function show(Request $request, WiscoverseKnowledge $knowledge)
    {
        abort_unless($knowledge->canView($request->user()),403);
        $fromHome = $request->query('from') === 'home';
        if ($knowledge->status === 'published' && ($fromHome || $request->user()->id !== $knowledge->user_id)) {
            $knowledge->increment('view_count');
        }
        $knowledge->load(['creator','category','authors','reviewer']);
        $reviewers = $knowledge->canEdit($request->user()) ? User::withRoles(['admin_kms','superadmin'])->with('roleAssignments')->orderBy('name')->get()->filter(fn ($u) => $u->hasAssignedRole('superadmin') || ($knowledge->institution_key && WiscoverseKnowledge::reviewerInstitutionKey($u) === $knowledge->institution_key)) : collect();
        if ($revision = $knowledge->revisions()->latest('id')->first()) {
            \App\Models\NotificationRead::firstOrCreate(['user_id'=>$request->user()->id,'notification_key'=>'wiscoverse-'.$revision->id],['read_at'=>now()]);
        }
        return view('wiscoverse.show', compact('knowledge','reviewers','fromHome'));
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

    public function download(Request $request, WiscoverseKnowledge $knowledge, int $file)
    {
        abort_unless($knowledge->canView($request->user()),403);
        $attachment = $knowledge->contents['files'][$file] ?? null;
        abort_unless($attachment && Storage::disk('local')->exists($attachment['path']),404);
        return Storage::disk('local')->download($attachment['path'],$attachment['name']);
    }

    public function preview(Request $request, WiscoverseKnowledge $knowledge, int $file)
    {
        abort_unless($knowledge->canView($request->user()),403);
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
            $paths = collect($knowledge->contents['files'] ?? [])->pluck('path');
            foreach ($knowledge->revisions as $revision) {
                $contents = json_decode($revision->snapshot['contents'] ?? '{}', true);
                $paths = $paths->merge(collect($contents['files'] ?? [])->pluck('path'));
            }
            $knowledge->delete();
            return $paths->unique()->all();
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
