<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('users')->where('role', 'penandatangan')->whereNull('nik')
            ->whereNotNull('nip_nik')->select(['id', 'nip_nik'])->chunkById(250, function ($users) {
                foreach ($users as $user) {
                    $nik = trim($user->nip_nik);
                    if (! preg_match('/^[0-9]{16}$/D', $nik)) {
                        continue;
                    }
                    $duplicate = DB::table('users')->where('id', '!=', $user->id)
                        ->where(fn ($query) => $query->where('nik', $nik)->orWhereRaw('TRIM(nip_nik) = ?', [$nik]))->exists();
                    if (! $duplicate) {
                        DB::table('users')->where('id', $user->id)->whereNull('nik')->update(['nik' => $nik]);
                    }
                }
            });
    }

    public function down(): void
    {
        // Retain NIK values that may have since been verified or corrected.
    }
};
