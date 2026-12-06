<?php

namespace App\Http\Controllers;

use App\Models\Asset;
use App\Models\AssetBooking;
use App\Models\AgendaSchedule;
use App\Models\EvaluationResultL1;
use App\Models\File;
use App\Models\Folder;
use App\Models\LearningActivity;
use App\Models\LevelOneRecapImport;
use App\Models\MonitoringResult;
use App\Models\Participant;
use App\Models\Schedule;
use App\Models\Training;
use App\Models\TrainingActivityReport;
use App\Models\User;
use App\Services\DocumentAccessService;
use App\Services\ActivityReportLevelTwo;
use App\Services\EvaluationL34DashboardService;
use App\Services\LevelOneEvaluationScores;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class InternalAiAssistantController extends Controller
{
    public function index(Request $request)
    {
        $user = Auth::user();
        abort_unless(in_array($user->role, ['superadmin', 'admin_bidang', 'admin_aset'], true), 403);
        $question = trim($request->validate(['q' => 'nullable|string|max:300'])['q'] ?? '');
        $result = $question === '' ? null : $this->answer($question, $user);
        return view('ai-assistant.index', compact('question', 'result'));
    }

    private function answer(string $question, $user): array
    {
        $q = mb_strtolower($question);
        $date = $this->searchDate($q);
        $teacher = preg_match('/\b(pengajar|narasumber|widyaiswara|wi|mengajar)\b/u', $q);
        $terms = $this->terms($q);
        preg_match('/\b(?:level\s*|l\s*)([1-4])\b/u', $q, $levelMatch);
        $assetOnly = $user->role === 'admin_aset';

        if (preg_match('/\b(user|pengguna|akun)\b/u', $q)) {
            return $this->accounts($user, $terms);
        }

        return match (true) {
            preg_match('/\b(aset|ruangan|amphitheater)\b/u', $q) === 1 => $this->assets($date, $terms),
            preg_match('/\b(dokumen|berkas|folder|arsip)\b/u', $q) === 1 => $this->documents($user, $terms),
            $teacher && (str_contains($q, '32 jp') || str_contains($q, 'beban mengajar')) => $assetOnly ? $this->noData() : $this->teachers($user),
            (bool) $teacher => $this->result('pengajar', 'Jadwal pengajar', $assetOnly ? [] : $this->schedules($user, $terms, $date ?: ($terms === [] ? today('Asia/Jakarta') : null), true), ''),
            preg_match('/\b(jadwal|agenda|kegiatan)\b/u', $q) === 1
                => $this->agenda($user, $terms, $date, $q),
            str_contains($q, 'ruang belajar'), preg_match('/\b(materi|kuis|penugasan)\b/u', $q) === 1
                => $this->result('ruang-belajar', 'Aktivitas Ruang Belajar', $assetOnly ? [] : $this->learning($user, $terms), ''),
            str_contains($q, 'lebih dari satu'), str_contains($q, 'berulang') => $assetOnly ? $this->noData() : $this->repeatedParticipants($user),
            preg_match('/\b(kehadiran|absensi|presensi)\b/u', $q) === 1
                => $assetOnly ? $this->noData() : $this->attendance($user, $terms, $date),
            preg_match('/\b(peserta|alumni)\b/u', $q) === 1
                => $assetOnly ? $this->noData() : $this->participants($user, $terms, (bool) preg_match('/\b(berapa|jumlah|total)\b/u', $q)),
            str_contains($q, 'monitoring'), str_contains($q, 'tindak lanjut') => $assetOnly ? $this->noData() : $this->monitoring($user, $terms),
            str_contains($q, 'laporan'), str_contains($q, 'belum lengkap') => $assetOnly ? $this->noData() : $this->reports($user, $terms, str_contains($q, 'belum')),
            str_contains($q, 'evaluasi'), str_contains($q, 'nilai'), str_contains($q, 'terendah')
                => $assetOnly ? $this->noData() : $this->evaluations($user, $this->terms(preg_replace('/\b(?:level\s*|l\s*)[1-4]\b/u', '', $q)), (int) ($levelMatch[1] ?? 1)),
            preg_match('/\bpelatihan\b/u', $q) === 1 => $assetOnly ? $this->noData() : $this->trainings($user, $terms, $date, $q),
            $date !== null => $this->agenda($user, $terms, $date, $q),
            $terms !== [] => $this->globalSearch($user, $terms),
            default => $this->noData(),
        };
    }

    private function searchDate(string $question): ?Carbon
    {
        $today = today('Asia/Jakarta');
        return match (true) {
            str_contains($question, 'hari ini') => $today,
            str_contains($question, 'besok') => $today->addDay(),
            str_contains($question, 'kemarin') => $today->subDay(),
            default => null,
        };
    }

    private function terms(string $question): array
    {
        preg_match_all('/[\pL\pN]+/u', $question, $words);

        return array_slice(array_values(array_diff($words[0], explode(' ',
            'apa apakah siapa bagaimana kapan dimana di mana yang ada untuk dari pada dengan dan atau tolong tampilkan carikan cari semua daftar saya ini hari besok kemarin jadwal agenda kegiatan pengajar narasumber widyaiswara wi mengajar pelatihan pengguna user akun nama laporan evaluasi nilai terendah belum lengkap monitoring tindak lanjut ruang belajar materi penugasan kuis peserta alumni aset ruangan dokumen berkas folder arsip berapa jumlah total kehadiran absensi presensi sedang berlangsung mendatang berjalan selesai'))), 0, 10);
    }

    private function matching(Builder $query, array $terms, array $fields): Builder
    {
        foreach ($terms as $term) {
            $query->where(function (Builder $match) use ($term, $fields) {
                foreach ($fields as $field) {
                    $match->orWhereRaw('LOWER('.$field.') LIKE ?', ['%'.$term.'%']);
                }
            });
        }

        return $query;
    }

    private function accounts(User $user, array $terms): array
    {
        if ($terms === []) {
            return $this->noData();
        }
        $query = User::query()->when($user->role !== 'superadmin', function (Builder $query) use ($user) {
            $query->where(fn (Builder $scope) => $scope->whereKey($user->id)
                ->when(filled($user->bidang), fn (Builder $scope) => $scope->orWhere('bidang', $user->bidang)));
        });
        $items = $this->matching($query, $terms, ['name'])->orderBy('name')->distinct()->limit(12)->pluck('name')
            ->map(fn ($name) => $this->item($name, '', '', null))->all();

        return $this->result('pengguna', 'Nama pengguna', $items, '');
    }

    private function noData(): array
    {
        return $this->result('pencarian', 'Data tidak tersedia', [], '');
    }

    private function item(string $title, string $subtitle, string $metric, ?string $url, string $tone = 'primary'): array
    {
        return compact('title', 'subtitle', 'metric', 'url', 'tone');
    }

    private function trainingQuery($user): Builder
    {
        return Training::query()->when($user->role === 'admin_bidang', fn ($query) => $query->where('bidang', $user->bidang));
    }

    private function schedules(User $user, array $terms, ?Carbon $date, bool $teachers = false): array
    {
        $query = Schedule::whereIn('training_id', $this->trainingQuery($user)->select('id'))
            ->with(['training:id,nama_pelatihan', 'pengajar:id,name'])
            ->where('schedule_type', '!=', 'break')
            ->when($date, fn (Builder $query) => $query->whereDate('date', $date))
            ->when($teachers, fn (Builder $query) => $query->whereNotNull('pengajar_id'));
        foreach ($terms as $term) {
            $query->where(fn (Builder $match) => $this->matching($match, [$term], ['activity'])
                ->orWhereHas('training', fn (Builder $training) => $this->matching($training, [$term], ['nama_pelatihan']))
                ->orWhereHas('pengajar', fn (Builder $teacher) => $this->matching($teacher, [$term], ['name'])));
        }

        return $query->orderBy('date')->orderBy('start_time')->limit(12)->get()->map(function (Schedule $row) use ($teachers) {
            $time = Carbon::parse($row->date)->locale('id')->translatedFormat('d M Y').' · '
                .substr($row->start_time, 0, 5).'–'.substr($row->end_time, 0, 5).' WIB';
            $name = $row->pengajar?->name;

            return $this->item($teachers && $name ? $name : $row->activity, $row->training->nama_pelatihan.' · '.$time,
                $teachers ? $row->activity : ($name ?? 'Jadwal pelatihan'), route('trainings.schedules', $row->training_id));
        })->all();
    }

    private function agenda(User $user, array $terms, ?Carbon $date, string $question): array
    {
        $date ??= $terms === [] ? today('Asia/Jakarta') : null;
        $query = AgendaSchedule::query()->with('agenda:id,name,bidang')
            ->whereHas('agenda', fn (Builder $agenda) => $this->matching($agenda, $terms, ['name', 'bidang', 'agenda_type'])
                ->when($user->role === 'admin_bidang', fn (Builder $scope) => $scope->where('bidang', $user->bidang)))
            ->when($date, fn (Builder $query) => $query->where('starts_at', '<=', $date->copy()->endOfDay())
                ->where('ends_at', '>=', $date->copy()->startOfDay()));
        $items = $query->orderBy('starts_at')->limit(12)->get()->map(fn (AgendaSchedule $row) => $this->item(
            $row->agenda->name, $row->starts_at->locale('id')->translatedFormat('d M Y · H:i').' WIB',
            'Agenda · '.$row->agenda->bidang, route('agendas.index')
        ))->all();
        if ($user->role !== 'admin_aset' && !str_contains($question, 'agenda pimpinan')) {
            if (str_contains($question, 'pelatihan')) {
                $items = [];
            }
            $items = array_merge($this->schedules($user, $terms, $date), $items);
        }

        return $this->result('jadwal', $date ? 'Jadwal '.$date->locale('id')->translatedFormat('d F Y') : 'Jadwal dan agenda', $items, '');
    }

    private function documents(User $user, array $terms): array
    {
        $access = app(DocumentAccessService::class);
        $items = $this->matching(Folder::query(), $terms, ['name'])->orderBy('id')->cursor()
            ->filter(fn (Folder $folder) => $access->canView($user, $folder))->take(6)
            ->map(fn (Folder $folder) => $this->item($folder->name, $folder->bidang, 'Folder dokumen', route('documents.index', ['folder' => $folder->id])))->values()->all();
        $files = $this->matching(File::with('folder'), $terms, ['display_name'])->lazyById()
            ->filter(fn (File $file) => $file->folder && $access->canView($user, $file->folder))->take(6)
            ->map(fn (File $file) => $this->item($file->display_name, $file->folder->name, 'Berkas', route('documents.index', ['folder' => $file->folder_id])))->values()->all();

        return $this->result('dokumen', 'Dokumen dan berkas', array_merge($items, $files), '');
    }

    private function learning(User $user, array $terms): array
    {
        $trainings = $this->trainingQuery($user)->get(['id', 'nama_pelatihan', 'program_space'])->keyBy('id');
        return $this->matching(LearningActivity::whereIn('training_id', $trainings->keys()), $terms, ['title'])
            ->orderByDesc('id')->limit(12)->get(['id', 'training_id', 'title', 'type'])
            ->map(function (LearningActivity $activity) use ($trainings) {
                $training = $trainings[$activity->training_id];

                return $this->item($activity->title, $training->nama_pelatihan, LearningActivity::TYPES[$activity->type] ?? 'Bagian',
                    route($training->classroomRoute('manage'), $training));
            })->all();
    }

    private function participants(User $user, array $terms, bool $count = false): array
    {
        if ($count) {
            $items = $this->matching($this->trainingQuery($user), $terms, ['nama_pelatihan', 'bidang'])
                ->withCount(['participants as approved_count' => fn (Builder $query) => $query->where('registration_status', 'approved')])
                ->orderByDesc('tgl_mulai')->limit(12)->get()
                ->map(fn (Training $training) => $this->item($training->nama_pelatihan, $training->bidang,
                    $training->approved_count.' peserta disetujui', route('trainings.participants', $training->id)))->all();

            return $this->result('peserta', 'Jumlah peserta per pelatihan', $items, '');
        }
        if ($terms === []) {
            return $this->noData();
        }
        $query = Participant::whereIn('training_id', $this->trainingQuery($user)->select('id'))->where('registration_status', 'approved');
        $items = $this->matching($query, $terms, ['name'])->orderBy('name')->distinct()->limit(12)->pluck('name')
            ->map(fn ($name) => $this->item($name, '', '', null))->all();

        return $this->result('peserta', 'Nama peserta', $items, '');
    }

    private function attendance(User $user, array $terms, ?Carbon $date): array
    {
        $trainings = $this->matching($this->trainingQuery($user), $terms, ['nama_pelatihan', 'bidang']);
        $schedules = Schedule::whereIn('training_id', $trainings->select('id'))->where('schedule_type', '!=', 'break')
            ->when($date, fn (Builder $query) => $query->whereDate('date', $date))
            ->with('training:id,nama_pelatihan')
            ->withCount(['attendances as present_count' => fn (Builder $query) => $query->where('status', 'hadir')])
            ->orderByDesc('date')->orderBy('start_time')->limit(12)->get();
        $items = $schedules->map(fn (Schedule $session) => $this->item($session->activity,
            $session->training->nama_pelatihan.' · '.Carbon::parse($session->date)->locale('id')->translatedFormat('d M Y'),
            $session->present_count.' kehadiran tercatat', route('trainings.schedules', $session->training_id)))->all();

        return $this->result('kehadiran', 'Kehadiran per sesi', $items, '');
    }

    private function monitoring(User $user, array $terms): array
    {
        $trainings = $this->matching($this->trainingQuery($user), $terms, ['nama_pelatihan', 'bidang'])->select('id');
        $items = MonitoringResult::whereIn('training_id', $trainings)->whereNotNull('training_id')
            ->with('training:id,nama_pelatihan')->orderByDesc('monitoring_date')->limit(12)
            ->get(['id', 'training_id', 'category', 'monitoring_date'])
            ->map(fn (MonitoringResult $row) => $this->item($row->training->nama_pelatihan,
                $row->monitoring_date?->toDateString() ?? '', $row->category ?? 'Monitoring', route('monitoring.dashboard')))->all();

        return $this->result('monitoring', 'Catatan monitoring pelatihan', $items, '');
    }

    private function globalSearch(User $user, array $terms): array
    {
        $items = array_merge($this->accounts($user, $terms)['items'], $this->documents($user, $terms)['items'],
            $this->agenda($user, $terms, null, '')['items'], $this->assetMatches($terms));
        if ($user->role !== 'admin_aset') {
            $items = array_merge($items, $this->trainings($user, $terms)['items'], $this->learning($user, $terms),
                $this->participants($user, $terms)['items']);
        }

        return $this->result('pencarian', 'Hasil pencarian Integral', $items, '');
    }

    private function trainings($user, array $terms, ?Carbon $date = null, string $question = ''): array
    {
        $today = today('Asia/Jakarta');
        $query = $this->matching($this->trainingQuery($user), $terms, ['nama_pelatihan', 'program_evaluasi', 'bidang', 'metode', 'lokasi']);
        $date ??= preg_match('/\b(berjalan|berlangsung)\b/u', $question) ? $today : null;
        if ($date) {
            $query->whereDate('tgl_mulai', '<=', $date)->whereDate('tgl_selesai', '>=', $date);
        } elseif (str_contains($question, 'mendatang')) {
            $query->whereDate('tgl_mulai', '>', $today);
        } elseif (str_contains($question, 'selesai')) {
            $query->whereDate('tgl_selesai', '<', $today);
        }
        $items = $query
            ->withCount(['participants', 'schedules'])->orderByDesc('tgl_mulai')->limit(12)->get()
            ->map(fn ($training) => ['title' => $training->nama_pelatihan, 'subtitle' => $training->bidang.' · '.Carbon::parse($training->tgl_mulai)->translatedFormat('d M Y').'–'.Carbon::parse($training->tgl_selesai)->translatedFormat('d M Y'),
                'metric' => $training->participants_count.' peserta · '.$training->schedules_count.' sesi', 'url' => route('trainings.manage', $training),
                'tone' => Carbon::parse($training->tgl_mulai)->lte($today) && Carbon::parse($training->tgl_selesai)->gte($today) ? 'success' : 'primary'])->all();
        return $this->result('pelatihan', 'Ditemukan '.count($items).' pelatihan terbaru sesuai cakupan akses Anda.', $items, 'Urutan berdasarkan tanggal mulai terbaru.');
    }

    private function teachers($user): array
    {
        $ids = $this->trainingQuery($user)->pluck('id');
        $groups = Schedule::with(['pengajar:id,name'])->whereIn('training_id', $ids)->whereNotNull('pengajar_id')
            ->whereYear('date', now('Asia/Jakarta')->year)->get()->groupBy('pengajar_id');
        $items = $groups->map(function ($rows) {
            $teacher = $rows->first()->pengajar; $jp = $rows->where('duration_unit', 'JP')->sum('jp'); $oj = $rows->where('duration_unit', 'OJ')->sum('jp'); $total = $jp + $oj;
            return ['title' => $teacher?->name ?: 'Pengajar tidak ditemukan', 'subtitle' => '',
                'metric' => $total.' unit · '.$jp.' JP · '.$oj.' OJ', 'url' => route('teacher-monitoring.index', ['year' => now()->year]), 'tone' => $total >= 32 ? 'danger' : 'primary', '_sort' => $total];
        })->sortByDesc('_sort')->take(12)->map(fn ($item) => collect($item)->except('_sort')->all())->values()->all();
        return $this->result('pengajar', 'Beban mengajar tahun '.now()->year.' ditampilkan dari yang tertinggi.', $items, 'Ambang perhatian ≥32 unit JP/OJ ditandai merah.');
    }

    private function assetMatches(array $terms): array
    {
        return $this->matching(Asset::where('is_active', true), $terms, ['name', 'location'])->orderBy('name')->limit(12)->get()
            ->map(fn (Asset $asset) => $this->item($asset->name, $asset->location ?? '', 'Aset aktif', route('assets.monitoring')))->all();
    }

    private function assets(?Carbon $date, array $terms): array
    {
        if (!$date) {
            return $this->result('aset', 'Daftar aset', $this->assetMatches($terms), '');
        }
        $bookings = AssetBooking::with('asset')->whereHas('asset', fn (Builder $asset) => $this->matching($asset, $terms, ['name', 'location']))
            ->where('starts_at', '<=', $date->copy()->endOfDay())->where('ends_at', '>=', $date->copy()->startOfDay())->orderBy('starts_at')->limit(12)->get();
        $items = $bookings->take(12)->map(fn ($booking) => ['title' => $booking->asset?->name ?: 'Aset tidak ditemukan',
            'subtitle' => $booking->starts_at->format('H:i').'–'.$booking->ends_at->format('H:i').' WIB · '.$booking->asset?->location,
            'metric' => 'Terjadwal', 'url' => route('assets.monitoring', ['date' => $date->toDateString()]), 'tone' => 'warning'])->all();
        return $this->result('aset', 'Jadwal aset untuk '.$date->translatedFormat('d F Y').'.', $items, 'Ketersediaan akhir tetap mengikuti persetujuan pengelola aset.');
    }

    private function reports($user, array $terms, bool $incomplete = false): array
    {
        $trainings = $this->matching($this->trainingQuery($user), $terms, ['nama_pelatihan', 'bidang'])->orderByDesc('tgl_mulai')->limit(30)->get();
        $reports = TrainingActivityReport::whereIn('training_id', $trainings->pluck('id'))->get()->keyBy('training_id');
        $items = $trainings->when($incomplete, fn ($rows) => $rows->reject(fn ($row) => $reports->get($row->id)?->status === 'final'))
            ->take(12)->map(fn ($training) => [
            'title' => $training->nama_pelatihan, 'subtitle' => $training->bidang, 'metric' => match ($reports->get($training->id)?->status) {
                'final' => 'Laporan final', null => 'Laporan belum disusun', default => 'Laporan draf',
            },
            'url' => route('training-activity-report.index', $training), 'tone' => 'warning'])->values()->all();
        return $this->result('laporan', 'Status laporan pelatihan', $items, '');
    }

    private function evaluations($user, array $terms, int $level): array
    {
        $trainings = $this->matching($this->trainingQuery($user), $terms, ['nama_pelatihan', 'bidang'])->orderByDesc('tgl_mulai')->limit(30)->get();
        if ($level > 1) {
            $items = $trainings->take(12)->map(function (Training $training) use ($level) {
                if ($level === 2) {
                    $recap = app(ActivityReportLevelTwo::class)->build($training, $training->participants()->where('registration_status', 'approved')->get());
                    $score = $recap['final'] ?? $recap['post'];
                    $label = $recap['final'] !== null ? 'Rata-rata nilai akhir' : 'Rata-rata posttest';
                } else {
                    $recap = app(EvaluationL34DashboardService::class)->build($training);
                    $score = $recap['l'.$level.'Average'];
                    $label = 'Rata-rata Level '.$level;
                }
                if ($score === null) {
                    return null;
                }

                return $this->item($training->nama_pelatihan, $training->bidang, $label.' '.number_format($score, 1, ',', '.').'/100',
                    route($level > 2 ? 'evall34.dashboard' : 'evall12.dashboard', $training->id));
            })->filter()->values()->all();

            return $this->result('evaluasi', 'Hasil Evaluasi Level '.$level, $items, '');
        }
        $l1 = EvaluationResultL1::with('question')->whereIn('training_id', $trainings->pluck('id'))->whereNotNull('score')->get()->groupBy('training_id');
        $imports = LevelOneRecapImport::whereIn('training_id', $trainings->pluck('id'))->get()->groupBy('training_id');
        $scoring = app(LevelOneEvaluationScores::class);
        $items = $trainings->map(function ($training) use ($l1, $imports, $scoring) {
            $score = $scoring->calculate($l1->get($training->id, collect()), $imports->get($training->id, collect()))['average'];
            if ($score === null) {
                return null;
            }
            return [
            'title' => $training->nama_pelatihan, 'subtitle' => $training->bidang, 'metric' => 'Rerata L1 '.number_format($score, 1, ',', '.'),
            'url' => route('evall12.dashboard', $training->id), 'tone' => $score < 80 ? 'danger' : 'success', '_score' => $score];
        })->filter()->sortBy('_score')->take(12)->map(fn ($item) => collect($item)->except('_score')->all())->values()->all();
        return $this->result('evaluasi', 'Hasil Evaluasi Level 1', $items, 'Buka dashboard sumber untuk analisis Level 1–4 yang lebih lengkap.');
    }

    private function repeatedParticipants($user): array
    {
        $ids = $this->trainingQuery($user)->whereYear('tgl_mulai', now()->year)->pluck('id');
        $items = Participant::whereIn('training_id', $ids)->whereNotNull('nip_nik')->get()->groupBy('nip_nik')->filter(fn ($rows) => $rows->pluck('training_id')->unique()->count() > 1)
            ->sortByDesc(fn ($rows) => $rows->pluck('training_id')->unique()->count())->take(12)->map(function ($rows) {
                $person = $rows->first(); $count = $rows->pluck('training_id')->unique()->count(); return ['title' => $person->name, 'subtitle' => '',
                    'metric' => $count.' pelatihan tahun '.now()->year, 'url' => null, 'tone' => 'warning'];
            })->values()->all();
        return $this->result('alumni', count($items).' peserta pada hasil teratas mengikuti lebih dari satu pelatihan tahun berjalan.', $items, 'Informasi ini untuk pemerataan, bukan larangan mengikuti pelatihan.');
    }

    private function result(string $intent, string $answer, array $items, string $caveat): array
    {
        if ($items === []) {
            $answer = 'Data tidak tersedia';
            $caveat = '';
        }
        return compact('intent', 'answer', 'items', 'caveat') + ['generated_at' => now('Asia/Jakarta')];
    }
}
