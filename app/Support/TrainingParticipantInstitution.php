<?php

namespace App\Support;

use App\Models\Institution;
use App\Models\InstitutionExternalOption;
use App\Models\InstitutionMunicipality;
use App\Models\InstitutionUnit;
use App\Models\Participant;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class TrainingParticipantInstitution
{
    public const RELATIONS = ['user.institution', 'user.institutionMunicipality', 'user.institutionExternalOption'];

    public const HEADINGS = ['Instansi', 'Lingkup Instansi', 'Kabupaten/Kota Instansi', 'Provinsi Instansi', 'Unit Kerja', 'Subunit Kerja'];

    public static function units(Collection $participants): Collection
    {
        $roots = $participants->pluck('user')->filter(fn ($user) => $user?->institution_unit_id)->pluck('institution_id')->filter()->unique();

        return InstitutionUnit::whereIn('institution_id', $roots)->get()->keyBy('id');
    }

    public static function details(Participant $participant, Collection $units): array
    {
        $user = $participant->user;
        $scope = $user?->institution_scope ?? ($user?->institution_id ? 'province' : null);
        $external = $user?->institutionExternalOption;
        $unit = $units->get($user?->institution_unit_id);
        $path = $unit && (int) $unit->institution_id === (int) $user?->institution_id ? $unit->pathNames($units) : [];

        return [
            'name' => ($scope === 'ministry' ? $external?->name : $user?->institution?->name) ?: ($user?->instansi ?: $participant->instansi),
            'scope' => ProfileInstitution::SCOPES[$scope] ?? null,
            'municipality' => $scope === 'municipality' ? $user?->institutionMunicipality?->name : null,
            'province' => $scope === 'outside_province' ? $external?->name : null,
            'unit' => $path[0] ?? null,
            'subunit' => count($path) > 1 ? implode(' / ', array_slice($path, 1)) : null,
        ];
    }

    public static function fromImport(Collection|array $row, string $name, ?User $user): array
    {
        $scope = trim((string) ($row['lingkup_instansi'] ?? ''));
        $municipality = trim((string) ($row['kabupatenkota_instansi'] ?? $row['kabupaten_kota_instansi'] ?? ''));
        $province = trim((string) ($row['provinsi_instansi'] ?? ''));
        $unitName = trim((string) ($row['unit_kerja'] ?? ''));
        $subunit = trim((string) ($row['subunit_kerja'] ?? ''));

        if ($scope === '') {
            if ($municipality !== '' || $province !== '' || $unitName !== '' || $subunit !== '') {
                throw ValidationException::withMessages(['lingkup_instansi' => 'Isi Lingkup Instansi untuk menggunakan informasi instansi bertingkat.']);
            }
            return ['instansi' => $name];
        }

        $scopeKey = collect(ProfileInstitution::SCOPES)->search(fn ($label, $key) => in_array(mb_strtolower($scope), [$key, mb_strtolower($label)], true));
        if ($scopeKey === false) {
            throw ValidationException::withMessages(['lingkup_instansi' => 'Lingkup Instansi tidak dikenal. Gunakan pilihan pada petunjuk template.']);
        }

        $data = ['institution_scope' => $scopeKey, 'institution_name' => $name];
        if ($scopeKey === 'province') {
            $root = Institution::whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->first();
            $data['institution_id'] = $root?->id;
            if (!$root) throw ValidationException::withMessages(['instansi' => 'Instansi provinsi tidak ditemukan di Master Kepegawaian.']);
            if ($unitName !== '' || $subunit !== '') {
                $units = InstitutionUnit::where('institution_id', $root->id)->get()->keyBy('id');
                $path = $unitName.($subunit !== '' ? ' / '.$subunit : '');
                $unit = $units->first(fn ($item) => mb_strtolower($item->path($units)) === mb_strtolower($path));
                if (!$unit) throw ValidationException::withMessages(['unit_kerja' => 'Unit atau subunit tidak ditemukan di bawah instansi tersebut.']);
                $data['institution_unit_id'] = $unit->id;
            }
        } elseif ($scopeKey === 'municipality') {
            $data['institution_municipality_id'] = InstitutionMunicipality::whereRaw('LOWER(name) = ?', [mb_strtolower($municipality)])->value('id');
        } else {
            $data['institution_external_option_id'] = InstitutionExternalOption::where('kind', $scopeKey)
                ->whereRaw('LOWER(name) = ?', [mb_strtolower($scopeKey === 'ministry' ? $name : $province)])->value('id');
        }

        $request = Request::create('/', 'POST', $data + ['institution_unit_id' => null]);
        $validated = Validator::make($request->all(), ProfileInstitution::rules($request, $user ?? new User()), [
            'institution_id.exists' => 'Instansi provinsi tidak aktif.',
            'institution_unit_id.required' => 'Isi Unit Kerja yang tersedia pada instansi ini.',
            'institution_municipality_id.required' => 'Isi Kabupaten/Kota Instansi sesuai Master Kepegawaian.',
            'institution_municipality_id.exists' => 'Kabupaten/Kota Instansi tidak aktif.',
            'institution_external_option_id.required' => 'Isi nama Kementerian atau Provinsi Instansi sesuai Master Kepegawaian.',
            'institution_external_option_id.exists' => 'Kementerian atau provinsi yang dipilih tidak aktif.',
        ])->validate();

        return ProfileInstitution::attributes($validated);
    }
}
