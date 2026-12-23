<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use App\Models\Concerns\UsesWiscoverseDatabase;

class WiscoverseKnowledge extends Model
{
    use UsesWiscoverseDatabase;

    protected $table = 'wiscoverse_knowledge';
    protected $guarded = ['id'];
    protected $casts = ['contents' => 'array', 'knowledge_date' => 'date', 'published_at' => 'datetime', 'summary_images' => 'array'];
    public const VISIBILITIES = ['individual' => 'Individu tertentu', 'institution' => 'Internal Perangkat Daerah (ASN)', 'asn' => 'Seluruh ASN', 'public' => 'ASN dan Masyarakat'];
    public const STATUSES = ['draft' => 'Draft', 'pending' => 'Menunggu persetujuan', 'revision' => 'Perlu perbaikan', 'rejected' => 'Ditolak', 'published' => 'Terbit'];

    public static function institutionKey(User $user): ?string
    {
        if ($user->institution_id) {
            return 'institution:'.$user->institution_id;
        }
        if (filled($user->instansi) && $user->institution_municipality_id) {
            return 'municipality:'.$user->institution_municipality_id.':'.hash('sha256', mb_strtolower(trim($user->instansi)));
        }
        return null;
    }

    public static function reviewerInstitutionKey(User $user): ?string
    {
        return $user->roleAssignments->firstWhere('role','admin_kms')?->kms_institution_key;
    }

    public static function isReviewer(User $user): bool
    {
        return $user->role === 'superadmin' || (self::reviewerInstitutionKey($user) !== null);
    }

    public function scopeReviewableBy(Builder $query, User $user): Builder
    {
        if ($user->role === 'superadmin') return $query;
        if (!self::isReviewer($user)) return $query->whereRaw('1 = 0');
        return $query->where('reviewer_id', $user->id)->where('institution_key', self::reviewerInstitutionKey($user));
    }

    public function scopePubliclyPublished(Builder $query): Builder
    {
        return $query->where('status', 'published')->where('visibility', 'public');
    }

    public function isPubliclyPublished(): bool
    {
        return $this->status === 'published' && $this->visibility === 'public';
    }
    public function scopePublishedFor(Builder $query, User $user): Builder
    {
        return $query->where('status', 'published')->where(function ($access) use ($user) {
            if ($user->role === 'superadmin') {
                $access->whereRaw('1 = 1');
                return;
            }
            $access->where('user_id', $user->id)
                ->orWhereHas('authors', fn ($q) => $q->where('users.id', $user->id))
                ->orWhere('visibility', 'public')
                ->orWhere(fn ($q) => $q->where('visibility', 'individual')->whereHas('audience', fn ($a) => $a->where('users.id', $user->id)));
            if ($user->profile_category === 'asn') {
                $access->orWhere('visibility', 'asn');
                if ($key = self::institutionKey($user)) {
                    $access->orWhere(fn ($q) => $q->where('visibility', 'institution')->where('institution_key', $key));
                }
            }
        });
    }

    public function canView(User $user): bool
    {
        return $this->canEdit($user)
            || self::query()->whereKey($this->id)->reviewableBy($user)->exists()
            || self::query()->whereKey($this->id)->publishedFor($user)->exists();
    }

    public function canEdit(User $user): bool
    {
        return $user->role === 'superadmin' || $this->user_id === $user->id;
    }

    public static function keywordTags(?string $keywords): array
    {
        $parts = preg_split('/[,;\r\n]+|\s+(?=#)/u', (string) $keywords, -1, PREG_SPLIT_NO_EMPTY);
        $tags = [];
        foreach ($parts as $part) {
            $word = trim(preg_replace('/[^\pL\pN_]+/u', '_', trim($part)), '_');
            if ($word !== '') {
                $tags[mb_strtolower($word)] ??= '#'.$word;
            }
        }

        return array_values($tags);
    }
    public function summaryImageSources(bool $publicPortal = false): array
    {
        return collect($this->summary_images ?? [])->mapWithKeys(fn ($path,$key) => [
            $key => route($publicPortal ? 'public.wiscoverse.summary-image' : 'wiscoverse.summary-image', [$this,$key], false),
        ])->all();
    }

    public function summaryMarkup(bool $publicPortal = false): string
    {
        return \App\Support\WiscoverseFeedContent::html(
            $this->summary_html ?? (string) $this->summary,
            $this->summary_html !== null,
            $this->summaryImageSources($publicPortal)
        );
    }
    public function thumbnailUrl(bool $publicPortal = false): string
    {
        return $this->thumbnail_path
            ? route($publicPortal ? 'public.wiscoverse.thumbnail' : 'wiscoverse.thumbnail', $this)
            : asset('assets/img/illustrations/wiscoverse-knowledge-default.jpg');
    }
    public function catalogPresentation(bool $publicPortal = false): array
    {
        $contents = $this->contents ?? [];
        $files = $contents['files'] ?? [];
        $thumbnail = $this->thumbnailUrl($publicPortal);

        $extensions = collect($files)->map(fn ($file) => strtolower(pathinfo($file['path'], PATHINFO_EXTENSION)));
        [$type, $icon, $tone] = match (true) {
            !empty($contents['pp_number']) => ['Peraturan', 'bx-book-bookmark', 'amber'],
            collect($files)->contains(fn ($file) => $file['kind'] === 'innovation') => ['Inovasi', 'bx-bulb', 'teal'],
            !empty($contents['video']) || $extensions->intersect(['mp4', 'webm'])->isNotEmpty() => ['Video', 'bx-play-circle', 'purple'],
            $extensions->contains('pdf') => ['PDF', 'bxs-file-pdf', 'orange'],
            $extensions->intersect(['doc', 'docx'])->isNotEmpty() => ['Word', 'bxs-file-doc', 'blue'],
            $extensions->intersect(['xls', 'xlsx'])->isNotEmpty() => ['Excel', 'bxs-spreadsheet', 'green'],
            $extensions->intersect(['ppt', 'pptx'])->isNotEmpty() => ['PowerPoint', 'bx-slideshow', 'orange'],
            !empty($contents['materials']) => ['Materi Pelatihan', 'bx-book-open', 'teal'],
            !empty($contents['article']) || !empty($contents['text']) => ['Artikel', 'bx-news', 'slate'],
            default => ['Dokumen', 'bx-file', 'slate'],
        };

        return compact('type', 'icon', 'tone', 'thumbnail');
    }
    public function youtubeEmbedUrl(): ?string
    {
        return self::youtubeEmbedUrlFor($this->contents['video'] ?? null);
    }

    public static function youtubeEmbedUrlFor(?string $url): ?string
    {
        if (!$url || !in_array(strtolower((string) parse_url($url,PHP_URL_SCHEME)),['http','https'],true)) return null;

        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        $path = trim((string) parse_url($url, PHP_URL_PATH), '/');
        $id = null;
        if (in_array($host,['youtube.com','www.youtube.com','m.youtube.com','www.youtube-nocookie.com','youtube-nocookie.com'],true)) {
            if ($path === 'watch') {
                parse_str((string) parse_url($url,PHP_URL_QUERY),$query);
                $id = $query['v'] ?? null;
            } elseif (preg_match('#^(?:embed|shorts|live)/([a-zA-Z0-9_-]+)$#',$path,$matches)) {
                $id = $matches[1];
            }
        } elseif ($host === 'youtu.be') {
            $id = $path;
        }
        return is_string($id) && preg_match('/^[a-zA-Z0-9_-]{11}$/D',$id) ? 'https://www.youtube-nocookie.com/embed/'.$id : null;
    }
    public function creator() { return $this->belongsTo(User::class, 'user_id'); }
    public function reviewer() { return $this->belongsTo(User::class, 'reviewer_id'); }
    public function category() { return $this->belongsTo(WiscoverseCategory::class, 'category_id'); }
    public function authors() { return $this->belongsToMany(User::class, $this->wiscoverseTable('wiscoverse_authors'), 'knowledge_id', 'user_id'); }
    public function audience() { return $this->belongsToMany(User::class, $this->wiscoverseTable('wiscoverse_audience'), 'knowledge_id', 'user_id'); }
    public function favorites() { return $this->belongsToMany(User::class, $this->wiscoverseTable('wiscoverse_favorites'), 'knowledge_id', 'user_id'); }
    public function revisions() { return $this->hasMany(WiscoverseRevision::class, 'knowledge_id'); }
    public function latestRevision() { return $this->hasOne(WiscoverseRevision::class, 'knowledge_id')->latestOfMany(); }
}
