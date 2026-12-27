<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Validation\Rule;

final class UserRoles
{
    public const LABELS = [
        'superadmin' => 'Superadmin',
        'admin_bidang' => 'Admin Bidang',
        'admin_aset' => 'Admin Pengelola Aset',
        'pengelola_magang' => 'Pengelola Magang/PKL',
        'resepsionis' => 'Pengelola Buku Tamu',
        'pengelola_keuangan' => 'Pengelola Keuangan',
        'manajemen_mutu' => 'Manajemen Mutu',
        'tim_monitoring' => 'Tim Monitoring',
        'kasubag_pppk_pw' => 'Pengelola PPPK-PW',
        'evaluator' => 'Evaluator Pasca',
        'penandatangan' => 'Penandatangan',
        'penyelenggara_pelatihan' => 'Penyelenggara Pelatihan',
        'admin_kms' => 'Admin KMS',
        'sertifikasi' => 'Sertifikasi',
        'kerjasama' => 'Kerjasama',
        'participant' => 'Peserta',
        'pengajar' => 'Narasumber/Pengajar',
        'mitra' => 'Mitra',
        'intern' => 'Peserta Magang/PKL',
    ];

    public const ADMINISTRATIVE = ['superadmin', 'admin_bidang', 'admin_aset', 'pengelola_magang', 'resepsionis', 'pengelola_keuangan', 'manajemen_mutu', 'tim_monitoring', 'kasubag_pppk_pw', 'evaluator', 'penandatangan', 'admin_kms', 'sertifikasi', 'kerjasama'];

    public const GLOBAL_MONITORING = ['superadmin', 'tim_monitoring'];
    public const MONITORING = [...self::GLOBAL_MONITORING, 'admin_bidang'];

    public const SCOPED = ['admin_bidang', 'pengelola_keuangan'];

    public static function canManageCertification(User $user): bool
    {
        return $user->role === 'sertifikasi' || self::managesCertificationField($user);
    }

    public static function canManageCooperation(User $user): bool
    {
        return $user->role === 'kerjasama' || self::managesCertificationField($user);
    }

    private static function managesCertificationField(User $user): bool
    {
        return $user->role === 'superadmin'
            || ($user->role === 'admin_bidang'
                && $user->bidang === \App\Models\Bidang::resolve('Bidang Sertifikasi Kompetensi & Pengelolaan Kelembagaan'));
    }

    public static function existsRule(string $role)
    {
        $users = $role === 'pengajar' ? User::eligibleTeachers() : User::withRoles([$role]);

        return Rule::exists('users', 'id')->whereIn('id', $users->select('users.id'));
    }

    public static function tteSignerRule()
    {
        return Rule::exists('users', 'id')
            ->whereIn('id', User::withRoles(['penandatangan'])->withTteNik()->select('users.id'));
    }

    public static function home(string $role): string
    {
        return match ($role) {
            'admin_kms' => 'wiscoverse.index',
            'sertifikasi' => 'certifications.index',
            'kerjasama' => 'cooperations.index',
            'participant' => 'participant.dashboard',
            'pengajar' => 'pengajar.index',
            'intern' => 'internships.dashboard',
            'mitra' => 'mitra.dashboard',
            'admin_aset' => 'assets.dashboard',
            'pengelola_magang' => 'internships.index',
            'resepsionis' => 'guest-book.index',
            'pengelola_keuangan' => 'finance.index',
            'manajemen_mutu' => 'quality-management.index',
            'tim_monitoring' => 'monitoring.dashboard',
            'kasubag_pppk_pw' => 'daily-report-management.reports',
            'evaluator' => 'post-evaluation.index',
            'penandatangan' => 'electronic-signatures.index',
            'penyelenggara_pelatihan' => 'organizer.dashboard',
            default => 'dashboard',
        };
    }
}
