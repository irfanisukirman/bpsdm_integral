<?php

namespace Tests\Feature;

use App\Models\LearningActivity;
use App\Models\Training;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PkpLevel2Test extends TestCase
{
    use RefreshDatabase;

    public function test_pkp_scores_are_scoped_and_meeting_overrides_are_audited(): void
    {
        $admin = User::factory()->create(['role' => 'admin_bidang', 'bidang' => 'Bidang PKP']);
        $coach = User::factory()->create(['role' => 'pengajar', 'user_type' => 'narasumber', 'user_type_status' => 'approved']);
        $coach->pengajar()->create([]);
        $training = Training::create([
            'nama_pelatihan' => 'PKP Uji', 'program_evaluasi' => 'PKP', 'bidang' => $admin->bidang,
            'model' => 'standar', 'metode' => 'klasikal', 'lokasi' => 'BPSDM', 'angkatan' => 'I',
            'jumlah_peserta' => 3, 'jp' => 10, 'tgl_mulai' => '2026-12-01', 'tgl_selesai' => '2026-12-03',
            'created_by' => $admin->id,
        ]);
        $participants = collect(range(1, 3))->map(fn ($number) => $training->participants()->create([
            'name' => 'Peserta '.$number, 'nip_nik' => '12345678901234567'.$number, 'registration_status' => 'approved',
        ]));
        [$first, $second, $third] = $participants->all();
        $page = route('evall2.pkp.index', $training);
        $this->actingAs($admin)->get(route('evall2.index', $training))->assertRedirect($page);
        $assessmentPage = route('trainings.execution-notes.index', [$training, 'tab' => 'penilaian-pkp']);
        $this->get($page)->assertOk()->assertSee('Belum Lengkap')->assertDontSee('Kelola Peserta')->assertSee($assessmentPage);
        $this->get($assessmentPage)->assertOk()->assertSee('Catatan dan Penilaian')->assertSee('Kelola Peserta')
            ->assertSee('Coach dan NDH')->assertSee('Koreksi Akademik')->assertSee('Sikap Perilaku');

        $sections = config('pkp-level2');
        $parent = new LearningActivity(['type' => 'section', 'title' => 'Akademik']);
        $parent->training()->associate($training);
        $parent->save();
        $mapping = [];
        foreach ($sections['academic']['fields'] as $key => [$title, $weight, $type]) {
            $activity = new LearningActivity(['type' => $type, 'title' => $title, 'parent_id' => $parent->id]);
            $activity->training()->associate($training);
            $activity->save();
            $mapping[$key] = $activity->id;
            foreach ($participants as $participant) {
                $activity->progress()->create(['participant_id' => $participant->id, 'result' => ['score' => 80]]);
            }
        }
        $this->get(route('evall2.pkp.academic', $training))->assertOk()->assertSee('Kuis Smart Governance');
        $this->put(route('evall2.pkp.academic.save', $training), ['mapping' => $mapping])->assertRedirect($page)->assertSessionHasNoErrors();
        $this->put(route('evall2.pkp.assignment.save', [$training, $first]), ['ndh' => '01', 'coach_user_id' => $coach->id])
            ->assertRedirect($assessmentPage)->assertSessionHasNoErrors();

        $coachHome = route('pengajar.pkp.index');
        $this->actingAs($coach)->get($coachHome)->assertOk()->assertSee($first->name)->assertDontSee($second->name);
        $this->get(route('pengajar.pkp.scores', [$training, $first, 'implementation']))->assertForbidden();
        $this->get(route('pengajar.pkp.scores', [$training, $second, 'field']))->assertForbidden();
        $coachForm = route('pengajar.pkp.scores', [$training, $first, 'field']);
        $coachSave = route('pengajar.pkp.scores.save', [$training, $first, 'field']);
        $field = ['field_group' => 80, 'field_individual' => 80];
        $this->get($coachForm)->assertOk()->assertSee('Kirim Penilaian');
        $this->put($coachSave, ['intent' => 'draft', 'scores' => $field])->assertRedirect($coachHome);
        $this->get($coachHome)->assertOk()->assertSee('Draf');
        $this->put($coachSave, ['intent' => 'submit', 'scores' => $field])->assertRedirect($coachHome)->assertSessionHasNoErrors();

        $this->actingAs($admin);
        foreach ($participants as $index => $participant) {
            foreach ($sections as $key => $section) {
                if ($key === 'academic' || ($key === 'field' && $participant->is($first))) continue;
                $scores = array_fill_keys(array_keys($section['fields']), 80);
                $this->put(route('evall2.pkp.scores.save', [$training, $participant, $key]), [
                    'intent' => 'submit', 'scores' => $scores, 'sociometry_rank' => [2, 1, 3][$index],
                ])->assertRedirect($assessmentPage)->assertSessionHasNoErrors();
            }
        }
        $this->get($page)->assertOk()->assertViewHas('rows', function ($rows) use ($first, $second) {
            return $rows[$second->id]['rank'] === 1 && $rows[$first->id]['rank'] === 2
                && $rows[$first->id]['totals']['academic'] === 12.0 && $rows[$first->id]['final'] === 80.0;
        });

        $correction = route('evall2.pkp.academic.correction.save', [$training, $third]);
        $this->put($correction, ['component' => 'essay', 'score' => 90, 'reason' => 'Koreksi rapat'])
            ->assertRedirect($assessmentPage)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('pkp_level2_changes', ['action' => 'Koreksi Akademik', 'reason' => 'Koreksi rapat']);
        $finalize = route('evall2.pkp.finalize', $training);
        $this->post($finalize, ['top' => [$first->id, $second->id, $third->id], 'reason' => 'Keputusan rapat'])
            ->assertRedirect($page.'#hasil-rapat')->assertSessionHasNoErrors();
        $this->get($page)->assertOk()->assertViewHas('rows', function ($rows) use ($first, $third) {
            return $rows[$first->id]['final_rank'] === 1 && $rows[$third->id]['rank'] === 1
                && $rows[$third->id]['final'] === 80.4 && $rows[$third->id]['final_rank'] === 3;
        });
        $this->assertDatabaseHas('pkp_level2_changes', ['action' => 'Penetapan Hasil Rapat', 'reason' => 'Keputusan rapat']);
        $report = $this->get(route('training-activity-report.index', $training))->assertOk()->viewData('data');
        $this->assertSame(3, $report['values']['jumlah_nilai_akhir_l2']);
        $this->assertSame(3, collect($report['assessment_rows'])->firstWhere('assessment_name', $third->name)['assessment_rank']);
        $dashboard = route('evall12.dashboard', $training);
        $this->get($dashboard)->assertOk()->assertSee('Komponen Nilai Level 2 PKP')->assertSee('Peringkat Final')
            ->assertDontSee('id="learningChart"', false)
            ->assertViewHas('pkpLevel2', fn ($summary) => $summary['finalized']
                && $summary['complete'] === 3 && $summary['leaders']->first()['id'] === $first->id);
        foreach (['PKA', 'PKN', 'LATSAR'] as $program) {
            $training->update(['program_evaluasi' => $program]);
            $first->evaluationL2()->updateOrCreate([], ['pretest' => 70, 'postest' => 85]);
            $this->get($dashboard)->assertOk()->assertSee('Buka Nilai Level 2 '.$program)
                ->assertViewHas('preAverage', 70.0)->assertViewHas('postAverage', 85.0)
                ->assertDontSee('Komponen Nilai Level 2 PKP');
        }
        $training->update(['program_evaluasi' => 'PKP']);

        $this->put($correction, ['component' => 'essay', 'score' => 99, 'reason' => 'Percobaan perubahan'])
            ->assertSessionHasErrors('meeting');
        $this->post(route('evall2.pkp.reopen', $training), ['reason' => 'Peninjauan ulang'])->assertRedirect($page);
        $this->assertDatabaseHas('pkp_level2_changes', ['action' => 'Buka Kembali Hasil Rapat', 'reason' => 'Peninjauan ulang']);
    }
}
