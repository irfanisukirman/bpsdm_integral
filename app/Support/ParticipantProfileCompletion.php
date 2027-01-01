<?php

namespace App\Support;

use App\Models\InstitutionUnit;
use App\Models\User;

final class ParticipantProfileCompletion
{
    public static function missing(User $user): array
    {
        $missing = [];
        if ($user->must_change_password) {
            $missing['password'] = 'Kata sandi baru';
        }
        if (!$user->profileCategoryLabel()) {
            $missing['profile_category'] = 'Kategori pengguna (ASN atau Masyarakat)';
        }
        if (!preg_match('/^[0-9]{16}$/D', (string) $user->nik)) {
            $missing['nik'] = 'NIK (16 digit)';
        }

        $required = [
            'whatsapp' => 'Nomor WhatsApp',
            'gender' => 'Jenis kelamin',
            'birth_place' => 'Tempat lahir',
            'birth_date' => 'Tanggal lahir',
            'provinsi' => 'Provinsi tempat tinggal',
            'kota' => 'Kabupaten/kota tempat tinggal',
            'kecamatan' => 'Kecamatan tempat tinggal',
            'kelurahan' => 'Desa/kelurahan tempat tinggal',
            'address' => 'Alamat lengkap tempat tinggal',
        ];

        if ($user->profile_category === 'asn') {
            if (!preg_match('/^[0-9]{18}$/D', (string) $user->nip)) {
                $missing['nip'] = 'NIP (18 digit)';
            }
            $required += ['jabatan' => 'Jabatan saat ini', 'employment_status_id' => 'Status kepegawaian'];
            $required += match ($user->institution_scope) {
                'province' => ['institution_id' => 'Instansi provinsi'],
                'municipality' => ['institution_municipality_id' => 'Kabupaten/kota instansi', 'instansi' => 'Nama instansi'],
                'ministry' => ['institution_external_option_id' => 'Nama kementerian'],
                'outside_province' => ['institution_external_option_id' => 'Provinsi instansi', 'instansi' => 'Nama instansi'],
                default => [],
            };
            if (!isset(ProfileInstitution::SCOPES[$user->institution_scope])) {
                $missing['institution_scope'] = 'Lingkup instansi';
            }
        }

        foreach ($required as $field => $label) {
            if (blank($user->{$field})) {
                $missing[$field] = $label;
            }
        }

        if ($user->profile_category === 'asn' && $user->institution_scope === 'province' && $user->institution_id) {
            $units = InstitutionUnit::where('institution_id', $user->institution_id);
            $unitMissing = $user->institution_unit_id
                ? !$units->whereKey($user->institution_unit_id)
                    ->whereDoesntHave('children', fn ($query) => $query->where('is_active', true))->exists()
                : $units->whereNull('parent_id')->where('is_active', true)->exists();
            if ($unitMissing) {
                $missing['institution_unit_id'] = 'Unit kerja atau subunit kerja';
            }
        }

        if ($user->must_complete_profile && $missing === []) {
            $missing['profile_confirmation'] = 'Konfirmasi dan simpan data profil';
        }

        return $missing;
    }
}
