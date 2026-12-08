<?php

namespace App\Http\Controllers;

use App\Exports\OrganizerParticipantSummary;
use App\Models\Institution;
use App\Models\InstitutionMunicipality;
use App\Models\LearningOrganizer;
use App\Models\Training;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class LearningOrganizerController extends Controller
{
    public function portal(Request $request, string $slug)
    {
        $organizer = LearningOrganizer::where('portal_slug', $slug)->where('portal_active', true)->firstOrFail();
        $space = $request->query('platform');
        $space = is_string($space) && isset(Training::PROGRAM_SPACES[$space]) ? $space : 'sistapraja';
        $search = trim($request->string('q')->toString());
        $today = now('Asia/Jakarta')->toDateString();
        $publicTrainings = $organizer->trainings()->where('program_space', $space)->visibleInCatalog()
            ->when($search !== '', fn ($query) => $query->where('nama_pelatihan', 'like', '%'.$search.'%'))
            ->forPublicCatalog($today)->paginate(9)->withQueryString();

        return view('learning-organizers.portal', compact('organizer', 'space', 'search', 'today', 'publicTrainings'));
    }

    public function dashboard(Request $request)
    {
        $organizer = $this->currentOrganizer($request);
        $enrollments = OrganizerParticipantSummary::enrollments($organizer);
        $stats = [
            'trainings' => $organizer->trainings()->count(),
            'registered' => (clone $enrollments)->distinct()->count('participants.user_id'),
            'attended' => OrganizerParticipantSummary::withActivity($enrollments)->distinct()->count('participants.user_id'),
        ];

        return view('learning-organizers.dashboard', compact('organizer', 'stats'));
    }

    public function exportSummary(Request $request)
    {
        $organizer = $this->currentOrganizer($request);
        abort_unless($organizer->directoryScope(), 422, 'Lingkup peserta belum ditetapkan.');

        return \Maatwebsite\Excel\Facades\Excel::download(
            new OrganizerParticipantSummary($organizer), 'ringkasan-kolaborasi.xlsx'
        );
    }

    private function currentOrganizer(Request $request): LearningOrganizer
    {
        $user = $request->user();
        abort_unless($user->role === 'penyelenggara_pelatihan' && $user->learningOrganizer, 403);

        return $user->learningOrganizer;
    }

    public function participants(Request $request, \App\Services\ParticipantUserRecap $recap)
    {
        $organizer = $this->currentOrganizer($request);
        if ($request->query('tab') === 'rekap-peserta') {
            return view('users.recap', $recap->data($request, $organizer) + ['organizer' => $organizer]);
        }
        $search = trim($request->string('q')->toString());
        $participants = $organizer->participantDirectory()->with('employmentStatus:id,name')
            ->when($search !== '', fn ($query) => $query->where(fn ($match) => $match
                ->where('name', 'like', '%'.$search.'%')->orWhere('nip', 'like', '%'.$search.'%')
                ->orWhere('instansi', 'like', '%'.$search.'%')))
            ->orderBy('name')->orderBy('id')->paginate(20)->withQueryString();

        return view('learning-organizers.participants', compact('organizer', 'participants', 'search'));
    }

    public function exportParticipantRecap(Request $request, \App\Services\ParticipantUserRecap $recap)
    {
        return $recap->download($request, $this->currentOrganizer($request));
    }

    public function updateParticipant(Request $request, int $participant)
    {
        $organizer = $this->currentOrganizer($request);
        $request->merge(['editing_participant' => $participant]);
        $data = $request->validateWithBag('participantEdit', [
            'name' => ['required', 'string', 'max:255'],
            'whatsapp' => ['nullable', 'string', 'regex:/^\+?[0-9]{7,20}$/D'],
            'profile_category' => ['required', Rule::in(array_keys(User::PROFILE_CATEGORIES))],
        ]);

        DB::transaction(function () use ($organizer, $participant, $data) {
            $user = $organizer->participantDirectory()->lockForUpdate()->findOrFail($participant);
            abort_unless($user->primaryRole() === 'participant', 403);
            $user->update($data);
        });

        return to_route('organizer.participants')->with('success', 'Data peserta berhasil diperbarui.');
    }

    public function accounts(Request $request, LearningOrganizer $organizer)
    {
        abort_unless($request->user()->role === 'superadmin', 403);
        $search = trim($request->string('q')->toString());
        $members = $organizer->users()->orderBy('name')->paginate(15)->withQueryString();
        $candidates = $search === '' ? collect() : User::whereNull('learning_organizer_id')
            ->where(fn ($query) => $query->where('name', 'like', '%'.$search.'%')
                ->orWhere('username', 'like', '%'.$search.'%'))
            ->orderBy('name')->limit(20)->get(['id', 'name', 'username']);

        return view('learning-organizers.accounts', compact('organizer', 'members', 'search', 'candidates'));
    }

    public function assignAccount(Request $request, LearningOrganizer $organizer)
    {
        abort_unless($request->user()->role === 'superadmin', 403);
        $data = $request->validate(['user_id' => 'required|integer|exists:users,id']);
        DB::transaction(function () use ($data, $organizer) {
            LearningOrganizer::lockForUpdate()->findOrFail($organizer->id);
            $user = User::lockForUpdate()->findOrFail($data['user_id']);
            if ($user->learning_organizer_id && (int) $user->learning_organizer_id !== (int) $organizer->id) {
                throw ValidationException::withMessages(['user_id' => 'Akun sudah terhubung ke penyelenggara lain.']);
            }
            $user->forceFill(['learning_organizer_id' => $organizer->id])->save();
            $user->roleAssignments()->firstOrCreate(['role' => 'penyelenggara_pelatihan']);
        });

        return back()->with('success', 'Akses Penyelenggara Pelatihan diberikan.');
    }

    public function removeAccount(Request $request, LearningOrganizer $organizer, User $user)
    {
        abort_unless($request->user()->role === 'superadmin', 403);
        DB::transaction(function () use ($organizer, $user) {
            $account = $organizer->users()->lockForUpdate()->findOrFail($user->id);
            $account->roleAssignments()->where('role', 'penyelenggara_pelatihan')->delete();
            $account->forceFill(['learning_organizer_id' => null])->save();
        });

        return back()->with('success', 'Akses Penyelenggara Pelatihan dilepas.');
    }

    public function index(Request $request)
    {
        $this->authorizeManagement($request);

        return $this->organizerPage();
    }

    public function edit(Request $request, LearningOrganizer $organizer)
    {
        $this->authorizeManagement($request, $organizer);

        return $this->organizerPage($organizer);
    }

    public function store(Request $request)
    {
        $this->authorizeManagement($request);
        $this->save($request, new LearningOrganizer);

        return to_route('learning-organizers.index')->with('success', 'Penyelenggara berhasil ditambahkan.');
    }

    public function update(Request $request, LearningOrganizer $organizer)
    {
        $this->authorizeManagement($request, $organizer);
        $this->save($request, $organizer);

        return to_route('learning-organizers.index')->with('success', 'Penyelenggara berhasil diperbarui.');
    }

    public function destroy(Request $request, LearningOrganizer $organizer)
    {
        $this->authorizeManagement($request, $organizer);
        $logo = DB::transaction(function () use ($organizer) {
            $locked = LearningOrganizer::lockForUpdate()->findOrFail($organizer->id);
            if ($locked->trainings()->exists() || $locked->users()->exists()) {
                throw ValidationException::withMessages(['organizer' => 'Nonaktifkan portal jika penyelenggara masih memiliki pelatihan atau akun.']);
            }
            $locked->delete();

            return $locked->logo_path;
        });
        if ($logo) {
            Storage::disk('public')->delete($logo);
        }

        return to_route('learning-organizers.index')->with('success', 'Penyelenggara berhasil dihapus.');
    }

    private function organizerPage(?LearningOrganizer $organizer = null)
    {
        $organizers = LearningOrganizer::with(['institution:id,name', 'institutionMunicipality:id,name'])->withExists(['trainings', 'users'])->orderBy('name')->orderBy('id')->paginate(15);

        $institutions = Institution::where(fn ($query) => $query->where('is_active', true)
            ->orWhere('id', $organizer?->institution_id))->orderBy('name')->get(['id', 'name']);
        $municipalities = InstitutionMunicipality::where(fn ($query) => $query->where('is_active', true)
            ->orWhere('id', $organizer?->institution_municipality_id))->orderBy('name')->get(['id', 'name']);

        return view('learning-organizers.index', compact('organizers', 'organizer', 'institutions', 'municipalities'));
    }

    private function save(Request $request, LearningOrganizer $organizer): void
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'type' => ['required', Rule::in(array_keys(LearningOrganizer::TYPES))],
            'platform' => ['sometimes', Rule::in(array_keys(Training::PROGRAM_SPACES))],
            'logo' => ['nullable', 'image', 'mimes:jpeg,jpg,png,webp', 'max:2048'],
            'description' => ['nullable', 'string', 'max:5000'],
            'brand_color' => ['sometimes', 'regex:/^#[A-Fa-f0-9]{6}$/D'],
            'portal_active' => ['sometimes', 'boolean'],
            'show_collaboration_card' => ['sometimes', 'boolean'],
        ]);
        if ($request->user()->role !== 'superadmin') {
            unset($data['portal_active'], $data['show_collaboration_card']);
        }
        if ($request->user()->role === 'superadmin' && $request->has('participant_scope')) {
            $scope = $request->validate([
                'participant_scope' => ['nullable', Rule::in(['province', 'municipality'])],
                'institution_id' => ['exclude_unless:participant_scope,province', 'required', 'integer',
                    Rule::exists('institutions', 'id')->where(fn ($query) => $query->where('is_active', true)
                        ->orWhere('id', $organizer->institution_id))],
                'institution_municipality_id' => ['exclude_unless:participant_scope,municipality', 'required', 'integer',
                    Rule::exists('institution_municipalities', 'id')->where(fn ($query) => $query->where('is_active', true)
                        ->orWhere('id', $organizer->institution_municipality_id))],
            ], [], ['institution_id' => 'perangkat daerah', 'institution_municipality_id' => 'kabupaten/kota']);
            $data += [
                'institution_id' => $scope['institution_id'] ?? null,
                'institution_municipality_id' => $scope['institution_municipality_id'] ?? null,
            ];
        }
        $newLogo = null;
        if ($request->hasFile('logo')) {
            $newLogo = $request->file('logo')->store('learning-organizers', 'public');
            if (!$newLogo) {
                throw ValidationException::withMessages(['logo' => 'Logo gagal disimpan. Silakan coba kembali.']);
            }
            $data['logo_path'] = $newLogo;
        }
        unset($data['logo']);

        try {
            $oldLogo = DB::transaction(function () use ($organizer, $data) {
                $record = $organizer->exists ? LearningOrganizer::lockForUpdate()->findOrFail($organizer->id) : $organizer;
                $oldLogo = $record->logo_path;
                $record->fill($data);
                $record->platform ??= 'sistapraja';
                $record->portal_slug ??= (Str::slug(Str::limit($record->name, 100, '')) ?: 'mitra').'-'.Str::lower(Str::random(10));
                $record->save();

                return $oldLogo;
            });
        } catch (\Throwable $exception) {
            if ($newLogo) {
                Storage::disk('public')->delete($newLogo);
            }
            throw $exception;
        }
        if ($oldLogo && $newLogo) {
            Storage::disk('public')->delete($oldLogo);
        }
    }

    private function authorizeManagement(Request $request, ?LearningOrganizer $organizer = null): void
    {
        $role = $request->user()->role;
        abort_unless(in_array($role, ['superadmin', 'admin_bidang'], true), 403);
        if ($role === 'admin_bidang' && $organizer) {
            abort_if($organizer->portal_active || $organizer->trainings()->exists() || $organizer->users()->exists(), 403);
        }
    }
}
