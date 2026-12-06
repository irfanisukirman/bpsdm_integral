<?php

namespace App\Http\Controllers;

use App\Models\Folder;
use App\Models\File;
use App\Models\FileVersion;
use App\Models\FolderUserPermission;
use App\Models\User;
use App\Helpers\LogHelper;
use App\Support\SpreadsheetPageReadFilter;
use App\Services\DocumentAccessService;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class DocumentController extends Controller
{
    /**
     * Halaman Utama Pengelolaan Dokumen
     */
    public function index(Request $request)
    {
        $user = Auth::user();
        $parentId = $request->query('folder');
        $targetBidang = $request->query('bidang');

        // 1. LOGIKA LANDING PAGE KHUSUS SUPERADMIN
        // Jika Superadmin baru masuk menu (belum pilih bidang & belum masuk folder)
        if ($user->role === 'superadmin' && !$targetBidang && !$parentId) {
            // Ambil daftar bidang unik dari user yang terdaftar
            $listBidang = collect(\App\Models\Bidang::names())->map(fn ($name) => (object) ['bidang' => $name]);

            // Ambil Folder Global (yang dibuat superadmin di halaman depan)
            $globalFolders = Folder::with(['user'])->withCount(['files', 'children'])->where('bidang', 'Semua Bidang')
                ->where('parent_id', null)
                ->where('is_archived', false)
                ->where('document_year', '>=', now()->year)
                ->get();

            $documentStats = [
                'folders' => Folder::count(),
                'files' => File::count(),
                'size' => (int) File::sum('file_size'),
                'public' => Folder::where('is_public', true)->count(),
                'bidang' => $listBidang->count(),
            ];
            return view('documents.index', compact('listBidang', 'globalFolders', 'documentStats'));
        }

        // 2. TENTUKAN RUANG DOKUMEN DAN AKSES PENGGUNA
        $currentBidang = ($user->role === 'superadmin') ? $targetBidang : $user->bidang;
        $access = app(DocumentAccessService::class);
        $currentFolder = $parentId ? Folder::with('parent')->findOrFail($parentId) : null;
        if ($user->role === 'superadmin' && !$currentBidang && $currentFolder) {
            $currentBidang = $currentFolder->bidang;
        }
        if ($currentFolder) abort_unless($access->canView($user, $currentFolder), 403);
        if ($currentFolder) FolderUserPermission::where('folder_id',$currentFolder->id)->where('user_id',$user->id)->whereNull('seen_at')->update(['seen_at'=>now()]);

        $folderQuery = Folder::with(['user', 'permissions'])->withCount(['files', 'children']);
        if ($currentFolder) {$folderQuery->where('parent_id', $currentFolder->id);}
        elseif ($user->role !== 'superadmin') {$folderQuery->where(fn ($location) => $location->whereNull('parent_id')->orWhereHas('permissions', fn ($permission) => $permission->where('user_id', $user->id)));}
        else {$folderQuery->whereNull('parent_id');}
        if (!$currentFolder) {
            $folderQuery->where('is_archived', false)->where('document_year', '>=', now()->year);
            if ($user->role === 'superadmin' && $currentBidang) {
                $folderQuery->where(fn ($scope) => $scope->where('bidang', $currentBidang)->orWhere('bidang', 'Semua Bidang'));
            } elseif ($user->role !== 'superadmin') {
                $folderQuery->where(function ($scope) use ($currentBidang, $user) {
                    $scope->where('bidang', 'Semua Bidang')->orWhere('user_id', $user->id)
                        ->orWhereHas('permissions', fn ($permission) => $permission->where('user_id', $user->id));
                    if ($user->role === 'admin_bidang' && $currentBidang) $scope->orWhere('bidang', $currentBidang);
                });
            }
        }
        $activeYear = $request->integer('year') ?: null;
        if (!$currentFolder && $activeYear) $folderQuery->where('document_year', $activeYear);
        $folders = $folderQuery->orderBy('training_id', 'desc')->orderBy('name')->get();
        $files = $currentFolder ? File::with(['user', 'versions'])->where('folder_id', $currentFolder->id)->latest()->get() : collect();
        $archiveRoot = $currentFolder;
        while ($archiveRoot?->parent) $archiveRoot = $archiveRoot->parent;
        $isArchivedContext = $archiveRoot ? ($archiveRoot->is_archived || ($archiveRoot->document_year && $archiveRoot->document_year < now()->year)) : false;
        $currentPermission = $currentFolder ? $access->permission($user, $currentFolder) : null;
        $canContribute = !$isArchivedContext && ($currentFolder ? $access->canContribute($user, $currentFolder) : in_array($user->role, ['superadmin', 'admin_bidang'], true));
        $canManageCurrent = !$isArchivedContext && ($currentFolder ? $access->canManage($user, $currentFolder) : $user->role === 'superadmin');
        $documentStats = ['folders'=>$folders->count(),'files'=>$files->count(),'size'=>(int)$files->sum('file_size'),'public'=>$folders->where('is_public',true)->count()];
        return view('documents.index', compact('folders','files','currentFolder','currentBidang','documentStats','currentPermission','canContribute','canManageCurrent','isArchivedContext','activeYear'));
    }
    /**
     * Membuat Folder Baru
     */
    public function createFolder(Request $request)
    {
        $data = $request->validate(['name'=>'required|string|max:255','parent_id'=>'nullable|exists:folders,id','bidang'=>'nullable|string|max:255','document_year'=>'nullable|integer|min:2000|max:'.(now()->year + 1)]);
        $user = Auth::user();$parent = !empty($data['parent_id']) ? Folder::findOrFail($data['parent_id']) : null;
        if ($parent) {
            abort_unless(app(DocumentAccessService::class)->canContribute($user, $parent), 403);
            $attributes=['parent_id'=>$parent->id,'bidang'=>$parent->bidang,'is_public'=>$parent->is_public,'share_token'=>$parent->is_public?Str::random(40):null];
        } else {
            abort_unless(in_array($user->role,['superadmin','admin_bidang'],true),403);
            $attributes=['parent_id'=>null,'bidang'=>$user->role==='superadmin'?($data['bidang']?:'Semua Bidang'):$user->bidang,'is_public'=>false,'document_year'=>(int)($data['document_year']??now()->year)];
        }
        $folder=Folder::create($attributes+['name'=>$data['name'],'user_id'=>$parent?$parent->user_id:$user->id]);
        LogHelper::record('Dokumen','Membuat folder: '.$folder->name.' di '.($parent?->name?:'root'));
        return back()->with('success','Folder berhasil dibuat.');
    }

    /**
     * Mengunggah File (Multiple Upload)
     */
    public function uploadFiles(Request $request)
    {
        $request->validate(['folder_id'=>'required|exists:folders,id','attachments'=>'required|array','attachments.*'=>'required|file|max:20480']);
        $folder=Folder::findOrFail($request->folder_id);abort_unless(app(DocumentAccessService::class)->canContribute(Auth::user(),$folder),403);$root=$folder;while($root->parent)$root=$root->parent;abort_if($root->is_archived||($root->document_year&&$root->document_year<now()->year),422,'Folder arsip bersifat baca saja. Dokumen otomatis dari sistem tetap dapat tersimpan.');
        $uploadedCount=0;$versionCount=0;
        foreach($request->file('attachments',[]) as $upload){
            $path=$upload->store('documents','public');$existing=File::where('folder_id',$folder->id)->where('display_name',$upload->getClientOriginalName())->first();
            if($existing){
                DB::transaction(function()use($existing,$upload,$path){$number=((int)$existing->versions()->max('version_number'))+1;$existing->versions()->create(['version_number'=>$number,'storage_disk'=>$existing->storage_disk ?: 'public','file_path'=>$existing->file_path,'file_type'=>$existing->file_type,'file_size'=>$existing->file_size,'uploaded_by'=>$existing->user_id,'notes'=>'Versi disimpan otomatis sebelum pembaruan']);$existing->update(['storage_disk'=>'public','content_hash'=>null,'file_path'=>$path,'file_type'=>$upload->getClientOriginalExtension(),'file_size'=>$upload->getSize(),'user_id'=>Auth::id()]);});$versionCount++;
            }else{File::create(['folder_id'=>$folder->id,'display_name'=>$upload->getClientOriginalName(),'file_path'=>$path,'file_type'=>$upload->getClientOriginalExtension(),'file_size'=>$upload->getSize(),'user_id'=>Auth::id()]);}
            $uploadedCount++;
        }
        LogHelper::record('Dokumen','Mengunggah '.$uploadedCount.' file ke folder '.$folder->name.($versionCount?' ('.$versionCount.' versi baru)':''));
        return back()->with('success',$uploadedCount.' file berhasil diunggah'.($versionCount?' dan '.$versionCount.' riwayat versi disimpan.':'.'));
    }

    /**
     * Mengubah Status Publik/Private Folder
     */
    public function togglePrivacy($id)
    {
        $folder = Folder::findOrFail($id);

        abort_unless(app(DocumentAccessService::class)->canManage(Auth::user(), $folder), 403, 'Hanya pemilik folder atau superadmin yang dapat mengubah privasi.');

        $newStatus = !$folder->is_public;

        $folder->is_public = $newStatus;
        $folder->share_token = $folder->is_public ? Str::random(40) : null;
        $folder->share_permission = 'viewer';
        $folder->save();

        $this->updateChildrenPrivacy($folder->id, $newStatus);

        $pesan = $newStatus ? 'Folder dan seluruh isinya berhasil dibuat Publik.' : 'Folder dan seluruh isinya berhasil dibuat Private.';
        return redirect()->back()->with('success', 'Privasi folder diperbarui.');
    }

    private function updateChildrenPrivacy($parentId, $isPublic)
    {
        // Ambil semua folder turunan langsung dari parentId
        $children = Folder::where('parent_id', $parentId)->get();

        foreach ($children as $child) {
            $child->is_public = $isPublic;
            // Jika public buat token baru (atau pertahankan jika sudah ada), jika private hapus token
            $child->share_token = $isPublic ? ($child->share_token ?? Str::random(40)) : null;
            if (!$isPublic) {
                $child->share_permission = 'viewer';
            }
            $child->save();

            // Panggil kembali fungsi ini untuk mengecek jika ada subfolder di dalam child
            $this->updateChildrenPrivacy($child->id, $isPublic);
        }
    }

    /**
     * Menghapus File
     */
    public function destroyFile($id)
    {
        $file=File::with(['folder','versions'])->findOrFail($id);abort_unless(app(DocumentAccessService::class)->canManage(Auth::user(),$file->folder),403,'Kontributor tidak dapat menghapus file.');
        $paths=$file->versions->map(fn($v)=>['disk'=>$v->storage_disk ?: 'public','path'=>$v->file_path])->push(['disk'=>$file->storage_disk ?: 'public','path'=>$file->file_path]);DB::transaction(fn()=>$file->delete());foreach($paths as $item)Storage::disk($item['disk'])->delete($item['path']);LogHelper::record('Dokumen','Menghapus file beserta riwayat versi: '.$file->display_name);return back()->with('success','File dan seluruh riwayat versinya berhasil dihapus.');
    }
    /**
     * Menghapus Folder (Beserta isinya)
     */
    public function destroyFolder($id)
    {
        $folder = Folder::findOrFail($id);

        abort_unless(app(DocumentAccessService::class)->canManage(Auth::user(), $folder), 403, 'Folder yang dibagikan tidak dapat dihapus oleh kontributor.');

        // Hapus fisik file di dalamnya
        foreach ($folder->files as $file) {
            Storage::disk($file->storage_disk ?: 'public')->delete($file->file_path);
        }

        $folder->delete();
        return redirect()->back()->with('success', 'Folder berhasil dihapus.');
    }

    public function archives(Request $request)
    {
        $user = Auth::user();
        $query = Folder::with(['user', 'archiver'])->withCount(['files', 'children'])->whereNull('parent_id');
        if ($user->role !== 'superadmin') {
            $query->where(function ($scope) use ($user) {
                $scope->where('bidang', 'Semua Bidang')->orWhere('user_id', $user->id)
                    ->orWhereHas('permissions', fn ($permission) => $permission->where('user_id', $user->id));
                if ($user->role === 'admin_bidang' && $user->bidang) $scope->orWhere('bidang', $user->bidang);
            });
        } elseif ($request->filled('bidang')) {
            $query->where('bidang', $request->bidang);
        }
        $query->where(fn ($scope) => $scope->where('is_archived', true)->orWhere('document_year', '<', now()->year));
        $years = (clone $query)->whereNotNull('document_year')->distinct()->orderByDesc('document_year')->pluck('document_year');
        if ($request->filled('year')) $query->where('document_year', (int) $request->year);
        if ($request->filled('q')) $query->where('name', 'like', '%'.$request->q.'%');
        $folders = $query->orderByDesc('document_year')->orderBy('name')->paginate(16)->withQueryString();
        $bidangOptions = $user->role === 'superadmin' ? Folder::whereNull('parent_id')->distinct()->orderBy('bidang')->pluck('bidang') : collect();
        return view('documents.archives', compact('folders', 'years', 'bidangOptions'));
    }

    public function archiveFolder(Folder $folder)
    {
        abort_unless(!$folder->parent_id, 422, 'Hanya folder induk yang dapat diarsipkan.');
        abort_unless(app(DocumentAccessService::class)->canManage(Auth::user(), $folder), 403);
        $folder->update(['is_archived' => true, 'archived_at' => now(), 'archived_by' => Auth::id()]);
        LogHelper::record('Dokumen', 'Mengarsipkan folder induk '.$folder->name.' tahun '.$folder->document_year);
        return back()->with('success', 'Folder '.$folder->name.' berhasil diarsipkan. Seluruh isi tetap tersimpan.');
    }

    public function restoreFolder(Folder $folder)
    {
        abort_unless(!$folder->parent_id, 422, 'Hanya folder induk yang dapat dipulihkan.');
        abort_unless(app(DocumentAccessService::class)->canManage(Auth::user(), $folder), 403);
        abort_if($folder->document_year < now()->year, 422, 'Folder tahun sebelumnya tetap menjadi arsip otomatis dan tidak dapat dipindahkan ke halaman aktif.');
        $folder->update(['is_archived' => false, 'archived_at' => null, 'archived_by' => null]);
        LogHelper::record('Dokumen', 'Mengembalikan folder '.$folder->name.' ke dokumen aktif');
        return redirect()->route('documents.index', ['bidang' => $folder->bidang])->with('success', 'Folder dikembalikan ke dokumen aktif.');
    }
    public function sharing(Folder $folder)
    {
        abort_unless(app(DocumentAccessService::class)->canManage(Auth::user(),$folder),403);$folder->load(['permissions.user','permissions.sharer']);return view('documents.sharing',compact('folder'));
    }

    public function updateShareLink(Request $request, Folder $folder)
    {
        abort_unless(app(DocumentAccessService::class)->canManage($request->user(), $folder), 403);
        $permission = $request->validate(['share_permission' => 'required|in:disabled,viewer,editor'])['share_permission'];

        DB::transaction(function () use ($folder, $permission) {
            $locked = Folder::query()->lockForUpdate()->findOrFail($folder->id);
            if ($permission === 'editor') {
                abort_unless($this->folderIsWritable($locked), 422, 'Folder arsip bersifat baca saja.');
            }
            $locked->is_public = $permission !== 'disabled';
            $locked->share_token = !$locked->is_public ? null
                : ($permission === 'editor' && $locked->share_permission !== 'editor' ? Str::random(40) : ($locked->share_token ?: Str::random(40)));
            $locked->share_permission = $locked->is_public ? $permission : 'viewer';
            $locked->save();
        });
        LogHelper::record('Dokumen', 'Memperbarui akses tautan folder '.$folder->name.' menjadi '.$permission);

        return back()->with('success', 'Akses tautan folder berhasil disimpan.');
    }

    private function folderIsWritable(Folder $folder): bool
    {
        do {
            if ($folder->is_archived || ($folder->document_year && $folder->document_year < now()->year)) {
                return false;
            }
            $folder = $folder->parent;
        } while ($folder);

        return true;
    }

    public function searchShareUsers(Request $request)
    {
        $query=trim((string)$request->query('q'));if(mb_strlen($query)<2)return response()->json([]);
        return response()->json(User::whereKeyNot(Auth::id())->where(function($q)use($query){$q->where('name','like','%'.$query.'%')->orWhere('username','like','%'.$query.'%')->orWhere('nip_nik','like','%'.$query.'%');})->orderBy('name')->limit(15)->get(['id','name','username','nip_nik','role','bidang']));
    }

    public function shareWithUser(Request $request,Folder $folder)
    {
        abort_unless(app(DocumentAccessService::class)->canManage(Auth::user(),$folder),403);$data=$request->validate(['user_id'=>'required|exists:users,id','permission'=>'required|in:viewer,contributor']);abort_if((int)$data['user_id']===(int)$folder->user_id,422,'Pemilik folder tidak perlu ditambahkan sebagai kolaborator.');$target=User::findOrFail($data['user_id']);FolderUserPermission::updateOrCreate(['folder_id'=>$folder->id,'user_id'=>$target->id],['permission'=>$data['permission'],'shared_by'=>Auth::id(),'seen_at'=>null]);LogHelper::record('Dokumen','Membagikan folder '.$folder->name.' kepada '.$target->name.' sebagai '.$data['permission']);return back()->with('success','Akses untuk '.$target->name.' berhasil disimpan.');
    }

    public function revokeShare(Folder $folder,User $user)
    {
        abort_unless(app(DocumentAccessService::class)->canManage(Auth::user(),$folder),403);FolderUserPermission::where('folder_id',$folder->id)->where('user_id',$user->id)->delete();LogHelper::record('Dokumen','Mencabut akses '.$user->name.' dari folder '.$folder->name);return back()->with('success','Akses '.$user->name.' berhasil dicabut.');
    }

    public function fileVersions(File $file)
    {
        $file->load(['folder','versions.uploader','user']);abort_unless(app(DocumentAccessService::class)->canView(Auth::user(),$file->folder),403);$canRestore=app(DocumentAccessService::class)->canContribute(Auth::user(),$file->folder);return view('documents.versions',compact('file','canRestore'));
    }

    public function downloadVersion(FileVersion $version)
    {
        $version->load('file.folder');abort_unless(app(DocumentAccessService::class)->canView(Auth::user(),$version->file->folder),403);abort_unless(Storage::disk($version->storage_disk ?: 'public')->exists($version->file_path),404);return Storage::disk($version->storage_disk ?: 'public')->download($version->file_path,$version->file->display_name.' - versi '.$version->version_number.'.'.$version->file_type);
    }

    public function restoreVersion(FileVersion $version)
    {
        $version->load('file.folder');$file=$version->file;abort_unless(app(DocumentAccessService::class)->canContribute(Auth::user(),$file->folder),403);abort_unless(Storage::disk($version->storage_disk ?: 'public')->exists($version->file_path),404);$extension=$version->file_type?:pathinfo($version->file_path,PATHINFO_EXTENSION);$restoredPath='documents/'.Str::uuid().'.'.$extension;Storage::disk($version->storage_disk ?: 'public')->copy($version->file_path,$restoredPath);
        DB::transaction(function()use($file,$version,$restoredPath){$number=((int)$file->versions()->max('version_number'))+1;$file->versions()->create(['version_number'=>$number,'storage_disk'=>$file->storage_disk ?: 'public','file_path'=>$file->file_path,'file_type'=>$file->file_type,'file_size'=>$file->file_size,'uploaded_by'=>$file->user_id,'notes'=>'Versi aktif sebelum pemulihan versi '.$version->version_number]);$file->update(['storage_disk'=>$version->storage_disk ?: 'public','content_hash'=>null,'file_path'=>$restoredPath,'file_type'=>$version->file_type,'file_size'=>$version->file_size,'user_id'=>Auth::id()]);});LogHelper::record('Dokumen','Memulihkan '.$file->display_name.' ke versi '.$version->version_number);return redirect()->route('documents.file.versions',$file)->with('success','Versi '.$version->version_number.' berhasil dipulihkan sebagai versi aktif.');
    }
    /**
     * Link Publik untuk akses folder bersama
     */
    public function share(Request $request, string $token)
    {
        $link = $this->sharedLink($token);
        $folder = $this->sharedFolder($link, $request->integer('folder') ?: $link->id);
        $folder->load([
            'parent',
            'children' => fn ($query) => $query->where('is_public', true)->orderBy('name')->withCount(['files', 'children']),
            'files' => fn ($query) => $query->orderBy('display_name'),
        ]);

        $files = $folder->files;
        $children = $folder->children;
        $stats = [
            'folders' => $children->count(),
            'files' => $files->count(),
            'size' => (int) $files->sum('file_size'),
        ];

        $canEdit = $link->share_permission === 'editor' && $this->folderIsWritable($folder);

        return response()->view('documents.public_share', compact('folder', 'files', 'children', 'stats', 'link', 'canEdit'))
            ->header('Referrer-Policy', 'no-referrer')->header('Cache-Control', 'private, no-store');
    }

    public function uploadSharedFiles(Request $request, string $token)
    {
        $link = $this->sharedLink($token);
        abort_unless($link->share_permission === 'editor', 403);
        $data = $request->validate([
            'folder_id' => 'required|integer',
            'attachments' => 'required|array|max:10',
            'attachments.*' => 'required|file|max:20480|mimes:pdf,doc,docx,xls,xlsx,ppt,pptx,jpg,jpeg,png,gif,webp,txt,csv|extensions:pdf,doc,docx,xls,xlsx,ppt,pptx,jpg,jpeg,png,gif,webp,txt,csv',
        ]);
        $paths = [];
        try {
            DB::transaction(function () use ($token, $data, &$paths) {
                $link = $this->sharedLink($token, true);
                abort_unless($link->share_permission === 'editor', 403);
                $folder = $this->sharedFolder($link, (int) $data['folder_id'], true);
                abort_unless($this->folderIsWritable($folder), 403);
                foreach ($data['attachments'] as $upload) {
                    $name = Str::limit($upload->getClientOriginalName(), 255, '');
                    $path = $upload->store('documents/shared-link', 'local');
                    abort_unless(is_string($path), 500, 'Berkas tidak dapat disimpan.');
                    $paths[] = $path;
                    $file = $folder->files()->where('display_name', $name)->first();
                    $attributes = ['storage_disk' => 'local', 'file_path' => $path, 'content_hash' => null,
                        'file_type' => strtolower($upload->getClientOriginalExtension()),
                        'file_size' => $upload->getSize()];
                    if ($file) {
                        $file->versions()->create([
                            'version_number' => ((int) $file->versions()->max('version_number')) + 1,
                            'storage_disk' => $file->storage_disk ?: 'public', 'file_path' => $file->file_path,
                            'file_type' => $file->file_type, 'file_size' => $file->file_size,
                            'uploaded_by' => $file->user_id, 'notes' => 'Versi aktif sebelum pembaruan melalui tautan editor.',
                        ]);
                        $file->update($attributes);
                    } else {
                        $folder->files()->create($attributes + ['display_name' => $name, 'user_id' => $folder->user_id]);
                    }
                }
            });
        } catch (\Throwable $exception) {
            Storage::disk('local')->delete($paths);
            throw $exception;
        }

        return redirect()->route('documents.public', ['token' => $token, 'folder' => $data['folder_id']])
            ->with('success', 'Berkas berhasil diunggah.');
    }

    public function previewSharedFile(string $token, File $file)
    {
        $this->authorizeSharedFile($token, $file);
        $extension = strtolower($file->file_type ?: pathinfo($file->display_name, PATHINFO_EXTENSION));

        if (in_array($extension, ['xls', 'xlsx'], true)) {
            return redirect()->route('documents.public.excel', [$token, $file]);
        }

        abort_unless(in_array($extension, ['pdf', 'jpg', 'jpeg', 'png', 'gif', 'webp'], true), 415, 'Format berkas ini belum mendukung pratinjau.');
        $path = Storage::disk($file->storage_disk ?: 'public')->path($file->file_path);
        abort_unless(is_file($path), 404, 'Berkas tidak ditemukan di penyimpanan.');

        return response()->file($path, [
            'Content-Disposition' => 'inline; filename="'.addslashes($file->display_name).'"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store, max-age=0',
        ]);
    }

    public function downloadSharedFile(string $token, File $file)
    {
        $link = $this->sharedLink($token);
        $folder = $this->sharedFolder($link, (int) $file->folder_id);
        abort_unless($link->share_permission === 'editor' && $this->folderIsWritable($folder), 403);
        $disk = Storage::disk($file->storage_disk ?: 'public');
        abort_unless($disk->exists($file->file_path), 404);

        return $disk->download($file->file_path, $file->display_name, [
            'Cache-Control' => 'private, no-store', 'Referrer-Policy' => 'no-referrer', 'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function previewSharedExcel(Request $request, string $token, File $file)
    {
        $folder = $this->authorizeSharedFile($token, $file);
        $extension = strtolower($file->file_type ?: pathinfo($file->display_name, PATHINFO_EXTENSION));
        abort_unless(in_array($extension, ['xls', 'xlsx'], true), 415, 'Berkas ini bukan dokumen Excel.');
        $path = Storage::disk($file->storage_disk ?: 'public')->path($file->file_path);
        abort_unless(is_file($path), 404, 'Berkas tidak ditemukan di penyimpanan.');

        try {
            $reader = IOFactory::createReaderForFile($path);
            $reader->setReadDataOnly(true);
            $worksheets = collect($reader->listWorksheetInfo($path));
            abort_if($worksheets->isEmpty(), 422, 'Dokumen Excel tidak memiliki sheet yang dapat dibaca.');

            $requestedSheet = (string) $request->query('sheet', '');
            $sheetInfo = $worksheets->firstWhere('worksheetName', $requestedSheet) ?: $worksheets->first();
            $sheetName = $sheetInfo['worksheetName'];
            $perPage = 100;
            $totalRows = max(1, (int) $sheetInfo['totalRows']);
            $totalColumns = min(100, max(1, (int) $sheetInfo['totalColumns']));
            $lastColumn = Coordinate::stringFromColumnIndex($totalColumns);
            $dataRows = max(0, $totalRows - 1);
            $lastPage = max(1, (int) ceil($dataRows / $perPage));
            $page = min($lastPage, max(1, (int) $request->query('page', 1)));
            $startRow = 2 + (($page - 1) * $perPage);
            $endRow = min($totalRows, $startRow + $perPage - 1);

            $reader->setLoadSheetsOnly([$sheetName]);
            $reader->setReadFilter(new SpreadsheetPageReadFilter($sheetName, $startRow, $endRow));
            $spreadsheet = $reader->load($path);
            $sheet = $spreadsheet->getSheetByName($sheetName);
            $header = $sheet->rangeToArray("A1:{$lastColumn}1", null, true, true, true)[1] ?? [];
            $rows = $dataRows > 0 && $startRow <= $endRow
                ? array_values($sheet->rangeToArray("A{$startRow}:{$lastColumn}{$endRow}", null, true, true, true))
                : [];
            $spreadsheet->disconnectWorksheets();
        } catch (\Throwable $exception) {
            report($exception);
            abort(422, 'Dokumen Excel tidak dapat dipratinjau. Pastikan file tidak rusak atau diproteksi kata sandi.');
        }

        return response()->view('documents.excel_preview', compact('folder', 'file', 'worksheets', 'sheetName', 'header', 'rows', 'page', 'lastPage', 'totalRows', 'totalColumns', 'token'))
            ->header('Referrer-Policy', 'no-referrer')->header('Cache-Control', 'private, no-store');
    }

    private function authorizeSharedFile(string $token, File $file): Folder
    {
        return $this->sharedFolder($this->sharedLink($token), (int) $file->folder_id);
    }

    private function sharedLink(string $token, bool $lock = false): Folder
    {
        return Folder::where('share_token', $token)->where('is_public', true)
            ->when($lock, fn ($query) => $query->lockForUpdate())->firstOrFail();
    }

    private function sharedFolder(Folder $link, int $id, bool $lock = false): Folder
    {
        $folder = $id === $link->id ? $link : Folder::where('is_public', true)
            ->when($lock, fn ($query) => $query->lockForUpdate())->findOrFail($id);
        for ($ancestor = $folder; $ancestor && $ancestor->is_public; $ancestor = $ancestor->parent) {
            if ($ancestor->id === $link->id) {
                return $folder;
            }
        }

        abort(404);
    }

    public function viewFile($id)
    {
        $file = File::with('folder')->findOrFail($id);
        $this->authorizeFileAccess($file);
        abort_unless(Storage::disk($file->storage_disk ?: 'public')->exists($file->file_path), 404, 'Berkas tidak ditemukan di penyimpanan.');

        return response()->file(Storage::disk($file->storage_disk ?: 'public')->path($file->file_path), [
            'Content-Disposition' => 'inline; filename="' . addslashes($file->display_name) . '"',
        ]);
    }

    public function downloadFile($id)
    {
        $file = File::with('folder')->findOrFail($id);
        $this->authorizeFileAccess($file);
        abort_unless(Storage::disk($file->storage_disk ?: 'public')->exists($file->file_path), 404, 'Berkas tidak ditemukan di penyimpanan.');

        return Storage::disk($file->storage_disk ?: 'public')->download($file->file_path, $file->display_name);
    }

    private function authorizeFileAccess(File $file): void
    {
        $folder=$file->folder;abort_unless($folder,404);if($folder->is_public)return;$user=Auth::user();abort_unless($user&&app(DocumentAccessService::class)->canView($user,$folder),403);
    }
    public function trainingFolder(\App\Models\Training $training)
    {
        $user=Auth::user();
        abort_unless($user && ($user->role==='superadmin'||($user->role==='admin_bidang' && $user->bidang===$training->bidang)),403);
        $archive=app(\App\Services\TrainingDocumentArchiveService::class);
        $archive->sync($training);
        return redirect()->route('documents.index',['folder'=>$archive->root($training)->id]);
    }

    public static function archiveInternal($trainingId, $categoryName, $fileName, $content, $extension)
    {
        return app(\App\Services\TrainingDocumentArchiveService::class)->store(\App\Models\Training::findOrFail($trainingId), $categoryName, $fileName, $content, $extension);
    }
}
