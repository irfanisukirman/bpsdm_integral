<?php

namespace Tests\Feature;

use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class TicketingNotificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_shows_active_hotline_notifications_within_each_admin_scope(): void
    {
        $admin = User::factory()->create(['role' => 'admin_bidang']);
        $superadmin = User::factory()->create(['role' => 'superadmin']);
        $tickets = [
            ['status' => 'BARU', 'bidang' => $admin->bidang],
            ['status' => 'MENUNGGU_PENGGUNA', 'bidang' => 'Bidang Lain', 'sla_resolve_hours' => 1],
            ['status' => 'RESOLVED', 'bidang' => $admin->bidang, 'sla_resolve_hours' => 1],
            ['status' => 'CLOSED', 'bidang' => $admin->bidang, 'sla_resolve_hours' => 1],
        ];

        foreach ($tickets as $index => $ticket) {
            Ticket::query()->forceCreate($ticket + [
                'ticket_number' => 'HOTLINE-TEST-'.$index,
                'tracking_token' => Str::random(64),
                'user_type' => 'PNS',
                'submitter_name' => 'Peserta Uji',
                'nip_nik' => '199001012025011001',
                'email' => 'peserta@example.test',
                'service' => 'Pelatihan',
                'category' => 'Akun',
                'message' => 'Pesan pengujian',
                'created_at' => now()->subDays(2),
            ]);
        }

        $this->actingAs($admin)->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Tiket Hotline menunggu penanganan')
            ->assertSee('1 tiket baru')
            ->assertDontSee('menunggu pengguna')
            ->assertDontSee('melewati SLA');

        $this->actingAs($superadmin)->get(route('dashboard'))
            ->assertOk()
            ->assertSeeInOrder([
                'Dashboard Admin',
                'Asisten AI',
                'Kotak Masuk Pengaduan',
                'Menu Utama',
                'Daftar Pelatihan',
                'Monitoring Pengajar',
                'Jadwal Pengajar',
                'Monitoring Jadwal Harian',
                'Hasil Evaluasi Pasca Level 3 & 4',
                'Kelola Alumni',
                'Pelaporan',
            ])
            ->assertSee('1 tiket baru · 1 menunggu pengguna · 1 melewati SLA');
    }
}
