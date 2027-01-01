<?php

namespace App\Services;

use App\Exports\ParticipantUserRecapExport;
use App\Models\LearningOrganizer;
use App\Models\Institution;
use App\Models\InstitutionMunicipality;
use App\Models\InstitutionExternalOption;
use App\Models\InstitutionUnit;
use App\Models\Participant;
use App\Models\TrainingMessage;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as UserCollection;
use Illuminate\Http\Request;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Support\Collection;

class ParticipantUserRecap
{
    public const EXPORT_BATCH_SIZE = 1000;

    private const GROUP_COLUMNS = [
        'instansi' => 'institution_id',
        'kabupaten-kota' => 'institution_municipality_id',
        'kementerian' => 'institution_external_option_id',
        'luar-jabar' => 'institution_external_option_id',
    ];

    public function data(Request $request, ?LearningOrganizer $organizer = null): array
    {
        [$scope, $groupId, $search, $unitId] = $this->filters($request, $organizer);
        $groups = $this->groups($scope, $groupId, $organizer);
        $units = $scope !== 'instansi' ? collect() : InstitutionUnit::whereIn('institution_id', $groups->pluck('id'))->orderBy('sort_order')->orderBy('name')->get()->keyBy('id');
        $participants = $this->query($scope, $groupId, $search, $organizer, $unitId)->paginate(15)->withQueryString();
        $participants->setCollection($this->rows($participants->getCollection(), $scope, $groups->pluck('name', 'id')));

        $byMunicipality = $scope === 'kabupaten-kota';

        $scopeTotals = [];
        $groupTotals = collect();
        if (!$organizer) {
            foreach (self::GROUP_COLUMNS as $recapScope => $column) {
                if ($recapScope !== $scope || $groupId || $unitId) {
                    $scopeTotals[$recapScope] = $this->query($recapScope, 0, $search, null)->reorder()->count();
                }
                if ($recapScope !== $scope) {
                    continue;
                }

                $counts = $this->query($scope, $groupId, $search, null, $unitId)
                    ->reorder()->select($column)->selectRaw('COUNT(*) as participant_count')
                    ->groupBy($column)->pluck('participant_count', $column);
                $scopeTotals[$scope] ??= $counts->sum();
                $groupTotals = $groups->filter(fn ($group) => $counts->has($group->id))
                    ->map(fn ($group) => ['id' => $group->id, 'name' => $group->name, 'count' => (int) $counts[$group->id]]);
            }
        }

        return compact('scope', 'byMunicipality', 'groups', 'groupId', 'search', 'participants', 'units', 'unitId', 'scopeTotals', 'groupTotals');
    }

    public function filters(Request $request, ?LearningOrganizer $organizer = null): array
    {
        $search = $request->query('search');
        $scope = $organizer
            ? ($organizer->directoryScope() === 'municipality' ? 'kabupaten-kota' : 'instansi')
            : $request->query('group');
        $scope = in_array($scope, ['kabupaten-kota', 'kementerian', 'luar-jabar'], true) ? $scope : 'instansi';

        return [
            $scope,
            $organizer ? (int) ($organizer->institution_municipality_id ?? $organizer->institution_id) : $request->integer('group_id'),
            is_string($search) ? trim(mb_substr($search, 0, 100)) : '',
            $scope === 'instansi' ? $request->integer('unit_id') : 0,
        ];
    }

    public function exportBatch(string $scope, int $groupId, string $search, int $afterId, ?LearningOrganizer $organizer = null, int $unitId = 0): array
    {
        $users = $this->query($scope, $groupId, $search, $organizer, $unitId)
            ->where('id', '>', $afterId)
            ->reorder('id')
            ->limit(self::EXPORT_BATCH_SIZE)
            ->get();

        return [
            $users->isEmpty() ? collect() : $this->rows($users, $scope, $this->groups($scope, $groupId, $organizer)->pluck('name', 'id')),
            $users->last()?->id ?? $afterId,
        ];
    }

    public function download(Request $request, ?LearningOrganizer $organizer = null)
    {
        [$scope, $groupId, $search, $unitId] = $this->filters($request, $organizer);
        $filterKey = [$scope, $groupId, $search];
        if ($organizer) {
            $filterKey[] = $organizer->id;
        }
        if ($unitId) $filterKey['unit'] = $unitId;
        $key = 'participant-recap-export:'.$request->user()->id.':'.hash('sha256', serialize($filterKey));

        try {
            return Cache::lock($key.':lock', 180)->block(5, function () use ($organizer, $scope, $groupId, $search, $key, $unitId) {
                $progress = Cache::get($key, ['last_id' => 0, 'batch' => 0]);
                [$participants, $lastId] = $this->exportBatch($scope, $groupId, $search, $progress['last_id'], $organizer, $unitId);
                if ($participants->isEmpty()) {
                    return back()->with('recap_export_status', 'Tidak ada peserta tersisa untuk diekspor dengan filter ini.');
                }

                $batch = $progress['batch'] + 1;
                $download = Excel::download(
                    new ParticipantUserRecapExport($participants, $scope),
                    "rekap-peserta-{$scope}-batch-{$batch}.xlsx",
                );
                if (! Cache::forever($key, ['last_id' => $lastId, 'batch' => $batch])) {
                    return back()->with('recap_export_status', 'Progres ekspor gagal disimpan. Silakan coba lagi.');
                }

                return $download;
            });
        } catch (LockTimeoutException) {
            return back()->with('recap_export_status', 'Ekspor sebelumnya masih diproses. Silakan coba lagi sebentar.');
        }
    }

    public function downloadParticipant(User $user)
    {
        abort_unless($user->user_type === 'peserta' || $user->hasAssignedRole('participant'), 404);

        [$query] = $this->enrollments(new UserCollection([$user]));
        $enrollments = $query->where('registration_status', 'approved')
            ->with([
                'training:id,nama_pelatihan,tgl_mulai,learning_organizer_id',
                'training.learningOrganizer:id,name',
            ])->get()->filter(fn (Participant $row) => $row->training);
        $progress = app(LearningCompletion::class)->byParticipant($enrollments);
        $trainings = $enrollments->groupBy('training_id')->map(fn ($rows) => [
            'training' => $rows->first()->training,
            'progress' => $rows->max(fn ($row) => $progress->get($row->id)['percent']),
        ])->sortByDesc(fn ($row) => $row['training']->tgl_mulai)->values();

        return Excel::download(new \App\Exports\ParticipantAccessExport($user, $trainings), "riwayat-peserta-{$user->id}.xlsx");
    }

    private function groups(string $scope, int $groupId, ?LearningOrganizer $organizer): Collection
    {
        $query = match ($scope) {
            'kabupaten-kota' => InstitutionMunicipality::query(),
            'kementerian' => InstitutionExternalOption::where('kind', 'ministry'),
            'luar-jabar' => InstitutionExternalOption::where('kind', 'outside_province'),
            default => Institution::query(),
        };

        return $query->when($organizer, fn ($query) => $query->whereKey($groupId))->orderBy('name')->get(['id', 'name', 'is_active']);
    }

    private function query(string $scope, int $groupId, string $search, ?LearningOrganizer $organizer, int $unitId = 0): Builder
    {
        $groupColumn = self::GROUP_COLUMNS[$scope];
        $institutionScope = match ($scope) {
            'kabupaten-kota' => 'municipality',
            'kementerian' => 'ministry',
            'luar-jabar' => 'outside_province',
            default => 'province',
        };

        $query = $organizer?->participantDirectory() ?? User::query()
            ->where(fn ($query) => $query->where('role', 'participant')->orWhere('user_type', 'peserta'))
            ->whereNotNull($groupColumn)
            ->when($scope !== 'instansi', fn ($query) => $query->where('institution_scope', $institutionScope),
                fn ($query) => $query->where(fn ($scope) => $scope->where('institution_scope', 'province')->orWhereNull('institution_scope')))
            ->when($groupId !== 0, fn ($query) => $query->where($groupColumn, $groupId));

        if ($unitId) {
            $unit = InstitutionUnit::find($unitId);
            $ids = $unit ? $unit->subtreeIds(InstitutionUnit::where('institution_id', $unit->institution_id)->get()) : [];
            $query->whereIn('institution_unit_id', $ids);
        }

        return $query->select('id', 'name', 'nip', 'nik', 'nip_nik', 'last_accessed_at', 'institution_id', 'institution_unit_id', 'institution_municipality_id', 'institution_external_option_id', 'instansi')
            ->when($search !== '', fn ($query) => $query->where(fn ($fields) => $fields
                ->where('name', 'like', "%{$search}%")
                ->orWhere('nip', 'like', "%{$search}%")
                ->orWhere('nik', 'like', "%{$search}%")
                ->orWhere('nip_nik', 'like', "%{$search}%")
                ->orWhere('instansi', 'like', "%{$search}%")))
            ->orderBy('name')->orderBy('id');
    }

    private function rows(UserCollection $users, string $scope, Collection $groupNames): Collection
    {
        $trainings = $this->activeTrainings($users);
        $units = $scope !== 'instansi' ? collect() : InstitutionUnit::whereIn('institution_id', $users->pluck('institution_id')->filter()->unique())->get()->keyBy('id');

        return $users->map(fn (User $user) => [
            'id' => $user->id,
            'last_accessed_at' => $user->last_accessed_at,
            'name' => $user->name,
            'nip' => $user->nip ?: $this->legacyIdentifier($user, 18),
            'nik' => $user->nik ?: $this->legacyIdentifier($user, 16),
            'institution' => match ($scope) {
                'instansi' => $groupNames[$user->institution_id] ?? $user->instansi,
                'kementerian' => $groupNames[$user->institution_external_option_id] ?? $user->instansi,
                default => $user->instansi,
            },
            'unit' => $units->get($user->institution_unit_id)?->path($units),
            'municipality' => $scope === 'kabupaten-kota' ? ($groupNames[$user->institution_municipality_id] ?? null) : null,
            'province' => $scope === 'luar-jabar' ? ($groupNames[$user->institution_external_option_id] ?? null) : null,
            'trainings' => $trainings[$user->id] ?? collect(),
        ]);

    }

    private function activeTrainings(UserCollection $users): array
    {
        if ($users->isEmpty()) return [];

        [$enrollments, $legacyUsers] = $this->enrollments($users);
        $ids = $users->modelKeys();
        $forum = TrainingMessage::whereIn('user_id', $ids)->distinct()->get(['user_id', 'training_id'])
            ->groupBy('user_id')->map(fn ($messages) => $messages->pluck('training_id')->flip());

        return $enrollments
            ->with('training:id,nama_pelatihan,tgl_mulai')
            ->withExists([
                'attendances as has_presence' => fn ($query) => $query->where('status', 'hadir'),
                'evaluationResultsL1 as has_l1' => fn ($query) => $query->whereColumn('evaluation_results_l1.training_id', 'participants.training_id'),
                'evaluationL2 as has_l2',
                'evaluationResultsL34 as has_self_evaluation' => fn ($query) => $query
                    ->where('evaluator_role', 'mandiri')->whereColumn('evaluation_results_l34.training_id', 'participants.training_id'),
            ])
            ->get()
            ->groupBy(fn (Participant $row) => $row->user_id ?? $legacyUsers[$row->nip_nik])
            ->map(fn ($rows, $userId) => $rows
                ->filter(fn (Participant $row) => $row->training && ($row->has_presence || $row->has_l1 || $row->has_l2
                    || $row->has_self_evaluation || isset($forum[$userId][$row->training_id])))
                ->pluck('training')->unique('id')->sortByDesc('tgl_mulai')->values())
            ->all();
    }

    private function enrollments(UserCollection $users): array
    {
        $ids = $users->modelKeys();
        $identifiers = $users->flatMap(fn (User $user) => array_filter([
            $user->nip ?: $this->legacyIdentifier($user, 18),
            $user->nik ?: $this->legacyIdentifier($user, 16),
        ]))->unique()->values();

        // Only use older enrollment identifiers if they identify one account across the database.
        $owners = [];
        if ($identifiers->isNotEmpty()) {
            User::query()->whereIn('nip', $identifiers)->orWhereIn('nik', $identifiers)->orWhereIn('nip_nik', $identifiers)
                ->get(['id', 'nip', 'nik', 'nip_nik'])->each(function (User $user) use (&$owners, $identifiers) {
                    foreach (array_unique([$user->nip, $user->nik, $user->nip_nik]) as $identifier) {
                        if ($identifiers->containsStrict($identifier)) $owners[$identifier][] = $user->id;
                    }
                });
        }
        $legacyUsers = collect($owners)->filter(fn ($matches) => count($matches) === 1 && in_array($matches[0], $ids, true))
            ->map(fn ($matches) => $matches[0]);

        $query = Participant::query()
            ->select('id', 'user_id', 'nip_nik', 'training_id')
            ->where(fn ($query) => $query->whereIn('user_id', $ids)->orWhere(fn ($old) => $old
                ->whereNull('user_id')->whereIn('nip_nik', $legacyUsers->keys())));

        return [$query, $legacyUsers];
    }

    private function legacyIdentifier(User $user, int $length): ?string
    {
        return preg_match('/^\d{'.$length.'}$/D', (string) $user->nip_nik) ? $user->nip_nik : null;
    }
}
