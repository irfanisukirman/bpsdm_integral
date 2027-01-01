<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PppkPwEmploymentStatusTest extends TestCase
{
    use RefreshDatabase;

    public function test_completing_profile_preserves_pppk_pw_status(): void
    {
        $user = User::factory()->create(['role' => 'participant']);
        $status = \App\Models\EmploymentStatus::where('code', 'PPPK-PW')->firstOrFail();
        $this->actingAs($user)->post(route('participant.profile.store'), [
            'profile_category' => 'asn',
            'profile_residence' => 'west_java',
            'nip' => '199001012020011001',
            'nik' => '3273010101900001',
            'whatsapp' => '628123456789',
            'gender' => 'Laki-Laki',
            'employment_status_id' => $status->id,
            'birth_place' => 'Bandung',
            'birth_date' => '1990-01-01',
            'jabatan' => 'Analis',
            'institution_scope' => 'outside_province',
            'institution_external_option_id' => \App\Models\InstitutionExternalOption::where('kind', 'outside_province')->firstOrFail()->id,
            'institution_name' => 'Instansi Contoh',
            'provinsi' => 'JAWA BARAT',
            'kota' => 'KOTA BANDUNG',
            'kecamatan' => 'COBLONG',
            'kelurahan' => 'DAGO',
            'address' => 'Jl. Contoh No. 1, Bandung',
        ])->assertSessionHasNoErrors()->assertRedirect(route('participant.dashboard'));

        $this->assertSame('PPPK-PW', $user->fresh()->status_kepegawaian);
    }

    public function test_internal_pppk_pw_can_report_before_supervisor_assignment(): void
    {
        $institution = \App\Models\Institution::where('is_internal_bpsdm', true)->firstOrFail();
        $status = \App\Models\EmploymentStatus::where('code', 'PPPK-PW')->firstOrFail();
        $user = User::factory()->withCompleteParticipantProfile()->create([
            'role' => 'participant', 'institution_scope' => 'province',
            'employment_status_id' => $status->id,
            'institution_id' => $institution->id,
        ]);

        $this->actingAs($user)->get(route('daily-reports.index'))
            ->assertOk()
            ->assertSee('href="'.route('daily-reports.index').'" class="menu-link"', false)
            ->assertSee('Buat Laporan');
        $this->get(route('daily-reports.create'))->assertOk()->assertSee('Simpan Laporan');
        $this->assertNull($user->dailyReportAssignment()->first());

        $payload = [
            'report_date' => today()->toDateString(),
            'items' => [['start_time' => '08:00', 'end_time' => '09:00', 'activity' => 'Pendataan', 'output' => 'Data']],
        ];
        $this->post(route('daily-reports.store'), $payload)
            ->assertSessionHasNoErrors()->assertRedirect(route('daily-reports.index', ['month' => today()->format('Y-m')]));

        $assignment = $user->dailyReportAssignment()->firstOrFail();
        $this->assertNull($assignment->supervisor_user_id);
        $this->assertSame(1, $assignment->reports()->count());
        $this->get(route('daily-reports.index'))->assertOk()->assertSee('Kasubag belum ditetapkan');
        $this->get(route('daily-reports.monthly-pdf', ['month' => today()->format('Y-m')]))
            ->assertOk()->assertHeader('Content-Type', 'application/pdf');

        $supervisor = User::factory()->create(['role' => 'kasubag_pppk_pw']);
        $admin = User::factory()->create(['role' => 'superadmin']);
        $this->actingAs($admin)->get(route('daily-report-management.index'))->assertOk()->assertSee('Tetapkan Kasubag')->assertDontSee('Tambah Pegawai Pelapor');
        $this->patch(route('daily-report-management.supervisor', $assignment), ['supervisor_user_id' => $supervisor->id])
            ->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame($supervisor->id, $assignment->fresh()->supervisor_user_id);
        $this->assertSame(1, $assignment->reports()->count());

        $month = today()->format('Y-m');
        $monitoring = route('daily-report-management.month', $month);
        $this->actingAs($supervisor)->get(route('daily-report-management.reports'))->assertOk()->assertSee('Laporan Harian PPPK-PW');
        $this->get($monitoring)->assertOk()->assertSee($user->name)->assertSee('Pendataan');

        $otherSupervisor = User::factory()->create(['role' => 'kasubag_pppk_pw']);
        $this->actingAs($otherSupervisor)->get($monitoring)->assertOk()->assertDontSee('Pendataan');
        $this->patch(route('daily-report-management.supervisor', $assignment), ['supervisor_user_id' => $otherSupervisor->id])
            ->assertForbidden();

        $user->update(['institution_id' => \App\Models\Institution::create(['name' => 'Instansi Eksternal'])->id]);
        $this->actingAs($user->fresh())->get(route('daily-reports.index'))->assertForbidden();
        $this->get(route('participant.dashboard'))->assertOk()
            ->assertDontSee('href="'.route('daily-reports.index').'" class="menu-link"', false);
    }

    public function test_daily_reports_accept_any_date_and_mark_saved_dates(): void
    {
        $institution = \App\Models\Institution::where('is_internal_bpsdm', true)->firstOrFail();
        $user = User::factory()->withCompleteParticipantProfile()->create([
            'role' => 'participant', 'institution_scope' => 'province',
            'employment_status_id' => \App\Models\EmploymentStatus::where('code', 'PPPK-PW')->sole()->id,
            'status_kepegawaian' => 'PPPK-PW',
            'institution_id' => $institution->id,
        ]);
        $past = today()->subMonths(2);
        $future = today()->addMonths(2);
        $this->actingAs($user);

        foreach ([$past, $future] as $date) {
            $this->post(route('daily-reports.store'), [
                'report_date' => $date->toDateString(),
                'items' => [['start_time' => '08:00', 'end_time' => '09:00', 'activity' => 'Pendataan lintas bulan', 'output' => 'Data']],
            ])->assertSessionHasNoErrors()->assertRedirect(route('daily-reports.index', ['month' => $date->format('Y-m')]));
        }

        $this->get(route('daily-reports.create'))->assertOk()
            ->assertViewHas('reportedDates', fn ($dates) => in_array($past->toDateString(), $dates, true)
                && in_array($future->toDateString(), $dates, true));
        $this->assertSame(2, $user->dailyReportAssignment()->firstOrFail()->reports()->count());

        $admin = User::factory()->create(['role' => 'superadmin']);
        $this->actingAs($admin)->get(route('daily-report-management.month', $past->format('Y-m')))
            ->assertOk()->assertSee('Pendataan lintas bulan');
    }

    public function test_superadmin_can_assign_a_supervisor_to_selected_or_all_internal_employees(): void
    {
        $institution = \App\Models\Institution::where('is_internal_bpsdm', true)->firstOrFail();
        $employees = User::factory()->withCompleteParticipantProfile()->count(3)->create([
            'role' => 'participant', 'institution_scope' => 'province',
            'employment_status_id' => \App\Models\EmploymentStatus::where('code', 'PPPK-PW')->sole()->id,
            'status_kepegawaian' => 'PPPK-PW',
            'institution_id' => $institution->id,
        ]);
        [$first, $second, $third] = $employees->all();
        $external = User::factory()->create(['status_kepegawaian' => 'PPPK-PW', 'institution_id' => null]);
        $supervisor = User::factory()->create(['role' => 'kasubag_pppk_pw']);
        $newSupervisor = User::factory()->create([
            'role' => 'kasubag_pppk_pw',
            'status_kepegawaian' => 'PPPK-PW',
            'institution_id' => $institution->id,
        ]);
        $admin = User::factory()->create(['role' => 'superadmin']);
        $route = route('daily-report-management.assign-supervisor');
        $payload = ['employee_ids' => [$first->id, $second->id], 'supervisor_user_id' => $supervisor->id];

        $this->actingAs($first)->post($route, $payload)->assertForbidden();
        $this->actingAs($admin)->get(route('daily-report-management.index'))
            ->assertOk()->assertSee('Semua PPPK-PW internal')->assertSee($first->name)->assertDontSee($external->name);
        $this->post($route, $payload)->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame($supervisor->id, $first->dailyReportAssignment()->firstOrFail()->supervisor_user_id);
        $this->assertSame($supervisor->id, $second->dailyReportAssignment()->firstOrFail()->supervisor_user_id);
        $this->assertNull($third->dailyReportAssignment()->first());

        $this->post($route, ['employee_ids' => [$third->id, $external->id], 'supervisor_user_id' => $supervisor->id])
            ->assertSessionHasErrors('employee_ids');
        $this->assertNull($third->dailyReportAssignment()->first());

        $this->post($route, ['all_employees' => '1', 'supervisor_user_id' => $newSupervisor->id])
            ->assertSessionHasNoErrors()->assertRedirect();
        foreach ($employees as $employee) {
            $assignment = $employee->dailyReportAssignment()->sole();
            $this->assertSame($newSupervisor->id, $assignment->supervisor_user_id);
            $this->assertSame($admin->id, $assignment->created_by);
        }
        $this->assertNull($external->dailyReportAssignment()->first());
        $this->assertNull($newSupervisor->dailyReportAssignment()->first());
    }

    public function test_internal_non_pppk_pw_cannot_access_daily_reports(): void
    {
        $institution = \App\Models\Institution::where('is_internal_bpsdm', true)->firstOrFail();
        $user = User::factory()->withCompleteParticipantProfile()->create([
            'role' => 'participant', 'institution_scope' => 'province',
            'status_kepegawaian' => 'PNS',
            'institution_id' => $institution->id,
        ]);

        $this->actingAs($user)->get(route('daily-reports.index'))->assertForbidden();
    }

    public function test_scope_filters_users_and_participants_by_pppk_pw(): void
    {
        User::factory()->create(['status_kepegawaian' => 'PPPK-PW']);
        User::factory()->create(['status_kepegawaian' => 'PNS']);

        $this->assertSame(1, User::pppkPw()->count());

        $training = \App\Models\Training::create([
            'bidang' => 'Bidang A', 'nama_pelatihan' => 'Pelatihan Uji Coba',
            'model' => 'standar', 'metode' => 'klasikal', 'lokasi' => 'Bandung',
            'angkatan' => '1', 'jumlah_peserta' => 10, 'jp' => 8,
            'tgl_mulai' => '2026-01-01', 'tgl_selesai' => '2026-01-02',
        ]);
        $training->participants()->create(['nip_nik' => '1001', 'name' => 'Satu', 'status_kepegawaian' => 'PPPK-PW']);
        $training->participants()->create(['nip_nik' => '1002', 'name' => 'Dua', 'status_kepegawaian' => 'PPPK']);

        $this->assertSame(1, \App\Models\Participant::pppkPw()->count());
    }
}
