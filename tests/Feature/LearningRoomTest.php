<?php

namespace Tests\Feature;

use App\Models\LearningActivity;
use App\Models\Training;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class LearningRoomTest extends TestCase
{
    use RefreshDatabase;

    public function test_interactive_video_requires_timed_answers_before_completion(): void
    {
        $admin = User::factory()->create(['role' => 'superadmin']);
        $learner = User::factory()->withCompleteParticipantProfile()->create(['role' => 'participant']);
        $training = Training::create([
            'nama_pelatihan' => 'Kelas Video Interactive', 'bidang' => 'Bidang Video', 'model' => 'standar',
            'metode' => 'daring', 'lokasi' => 'BPSDM', 'angkatan' => 'I', 'jumlah_peserta' => 10,
            'jp' => 2, 'tgl_mulai' => '2026-12-20', 'tgl_selesai' => '2026-12-20',
            'created_by' => $admin->id,
        ]);
        $participant = $training->participants()->create([
            'name' => $learner->name, 'user_id' => $learner->id, 'nip_nik' => $learner->nip,
            'registration_status' => 'approved',
        ]);
        $store = route('learning.store', $training);
        $this->actingAs($admin)->post($store, ['type' => 'section', 'title' => 'Materi Video'])->assertSessionHasNoErrors();
        $section = LearningActivity::where('training_id', $training->id)->sole();
        $question = [
            'minute' => 0, 'second' => 4, 'prompt' => 'Pertanyaan pertama?',
            'options' => ['Satu', 'Dua', 'Tiga', 'Empat'], 'correct' => 2,
        ];
        $fields = [
            'type' => 'interactive_video', 'title' => 'Video dengan Pertanyaan', 'parent_id' => $section->id,
            'video_url' => 'https://youtu.be/M7lc1UVf-VE',
        ];
        $this->post($store, array_replace($fields, ['video_url' => 'https://vimeo.com/123456']))->assertSessionHasErrors('video_url');
        $this->post($store, $fields)->assertSessionHasNoErrors();
        $video = $section->children()->sole();
        $this->assertEmpty($video->quiz['questions'] ?? []);
        $settings = route('learning.video.questions', [$training, $video]);
        $storeQuestion = route('learning.video.questions.store', [$training, $video]);

        $this->get(route('learning.manage', $training))->assertOk()->assertSee('Kelola Pertanyaan')->assertSee($settings);
        $this->get(route('learning.edit', [$training, $video]))->assertOk()->assertDontSee('Pertanyaan dalam Video');
        $this->get($settings)->assertOk()->assertSee('Pakai Posisi Video')->assertSee('https://www.youtube.com/embed/M7lc1UVf-VE');
        $this->put(route('learning.publish', $training), ['published' => true])->assertSessionHasErrors('published');
        $this->post($storeQuestion, array_replace($question, ['options' => ['Satu'], 'correct' => 0]) + ['revision' => $video->revision])
            ->assertSessionHasErrors('options');
        $first = array_replace($question, ['options' => ['Satu', 'Dua'], 'correct' => 1]);
        $this->post($storeQuestion, array_replace($first, ['correct' => 2]) + ['revision' => $video->revision])
            ->assertSessionHasErrors('correct');
        $this->post($storeQuestion, $first + ['revision' => $video->revision])->assertRedirect($settings)->assertSessionHasNoErrors();
        $this->put(route('learning.publish', $training), ['published' => true])->assertSessionHasNoErrors();
        $this->assertTrue((bool) $training->fresh()->learning_published);
        $this->delete(route('learning.video.questions.destroy', [$training, $video, 4]), ['revision' => $video->fresh()->revision])
            ->assertSessionHasErrors('question');
        $this->post($storeQuestion, $question + ['revision' => $video->fresh()->revision])->assertSessionHasErrors('second');
        $second = array_replace($question, ['second' => 8, 'prompt' => 'Pertanyaan kedua?', 'options' => ['A', 'B', 'C', 'D', 'E'], 'correct' => 4]);
        $this->post($storeQuestion, $second + ['revision' => $video->fresh()->revision])->assertRedirect($settings);
        $updateQuestion = route('learning.video.questions.update', [$training, $video, 8]);
        $this->put($updateQuestion, array_replace($second, ['second' => 7]) + ['revision' => $video->fresh()->revision])
            ->assertRedirect($settings)->assertSessionHasNoErrors();
        $this->post($storeQuestion, array_replace($second, ['second' => 9]) + ['revision' => $video->fresh()->revision])
            ->assertRedirect($settings)->assertSessionHasNoErrors();
        $this->delete(route('learning.video.questions.destroy', [$training, $video, 9]), ['revision' => $video->fresh()->revision])
            ->assertRedirect($settings)->assertSessionHasNoErrors();
        $this->assertSame([4, 7], array_column($video->fresh()->quiz['questions'], 'time'));
        $this->get($settings)->assertOk()->assertSee('Pertanyaan kedua?')->assertSee('00:07');

        $preview = route('learning.preview.complete', [$training, $video]);
        $this->postJson($preview.'?mulai=1', ['duration' => 10])->assertOk();
        $this->travel(10)->seconds();
        $this->postJson($preview, ['question_index' => 0, 'answer' => 1])->assertJsonPath('correct', true);
        $this->postJson($preview, ['question_index' => 1, 'answer' => 4])->assertJsonPath('correct', true);
        $this->postJson($preview)->assertJsonPath('completed', true);
        $this->assertFalse($video->progress()->exists());

        $this->put(route('learning.publish', $training), ['published' => true])->assertSessionHasNoErrors();
        $this->actingAs($learner)->get($settings)->assertForbidden();
        $this->get(route('participant.learning.room', $training))->assertOk()
            ->assertSee('data-time="4"', false)->assertSee('Pertanyaan kedua?');
        $start = route('participant.learning.video.start', [$training, $video]);
        $complete = route('participant.learning.complete', [$training, $video]);
        $this->postJson($start, ['duration' => 7])->assertUnprocessable();
        $this->postJson($start, ['duration' => 10])->assertOk();
        $this->postJson($complete, ['question_index' => 0, 'answer' => 2])->assertUnprocessable();
        $this->travel(10)->seconds();
        $this->postJson($complete)->assertUnprocessable();
        $this->postJson($complete, ['question_index' => 1, 'answer' => 2])->assertUnprocessable();
        $this->postJson($complete, ['question_index' => 0, 'answer' => 0])->assertJsonPath('correct', false);
        $this->postJson($complete, ['question_index' => 0, 'answer' => 1])->assertJsonPath('correct', true);
        $this->postJson($complete, ['question_index' => 1, 'answer' => 4])->assertJsonPath('correct', true);
        $this->postJson($complete)->assertJsonPath('completed', true);
        $this->assertSame([1, 4], $video->progress()->sole()->result['video_answers']);
        $this->assertSame(100, app(\App\Services\LearningCompletion::class)->forParticipant($participant)['percent']);
    }

    public function test_learning_attendance_uses_daily_schedule_or_independent_window_and_simulates_without_records(): void
    {
        $admin = User::factory()->create(['role' => 'superadmin', 'bidang' => 'Bidang Absensi']);
        $fieldAdmin = User::factory()->create(['role' => 'admin_bidang', 'bidang' => $admin->bidang]);
        $learner = User::factory()->withCompleteParticipantProfile()->create(['role' => 'participant']);
        $this->travelTo(\Carbon\Carbon::parse('2026-12-20 09:00', 'Asia/Jakarta'));

        foreach (['pelatihan', 'sistapraja', 'my-talenta-jabar'] as $space) {
            $training = Training::create([
                'nama_pelatihan' => 'Absensi '.$space, 'bidang' => $admin->bidang, 'model' => 'standar',
                'metode' => 'daring', 'lokasi' => 'BPSDM', 'angkatan' => 'I', 'jumlah_peserta' => 10,
                'jp' => 6, 'tgl_mulai' => '2026-12-20', 'tgl_selesai' => '2026-12-20',
                'created_by' => $admin->id, 'program_space' => $space,
            ]);
            $participant = $training->participants()->create(['name' => $learner->name, 'user_id' => $learner->id,
                'nip_nik' => '3273000000000100', 'registration_status' => 'approved']);
            $store = route($training->classroomRoute('store'), $training);
            $this->actingAs($admin)->post($store, ['type' => 'section', 'title' => 'Pembukaan'])->assertSessionHasNoErrors();
            $header = LearningActivity::where('training_id', $training->id)->sole();
            $form = ['type' => 'attendance', 'title' => 'Presensi Pagi', 'parent_id' => $header->id,
                'attendance_date' => '2026-12-20', 'attendance_open' => '10:00', 'attendance_close' => '11:00'];
            if (!$training->isPublicProgram()) {
                $this->post($store, $form)->assertSessionHasErrors('attendance_date');
                $schedule = $training->schedules()->create(['date' => '2026-12-20', 'start_time' => '08:00', 'end_time' => '12:00',
                    'activity' => 'Pembelajaran', 'pic' => 'Panitia']);
            }
            $this->get(route($training->classroomRoute('create'), ['training' => $training, 'parent_id' => $header->id]))->assertOk()->assertSee('Jadwal Absensi');
            $this->post($store, $form)->assertSessionHasNoErrors();
            $activity = $header->children()->sole();
            $this->post($store, ['type' => 'link', 'link_url' => 'https://example.com/materi', 'title' => 'Materi Berikutnya', 'parent_id' => $header->id])->assertSessionHasNoErrors();
            $this->put(route($training->classroomRoute('sequence'), $training), ['sequential' => true])->assertSessionHasNoErrors();
            $preview = route($training->classroomRoute('preview'), $training);
            $this->get($preview)->assertOk()->assertSee('Simulasikan Kehadiran');
            $this->post(route($training->classroomRoute('preview.complete'), [$training, $activity]), ['status' => 'izin', 'keterangan' => 'Keperluan keluarga'])->assertRedirect();
            $this->get($preview)->assertOk()->assertSee('Kehadiran tercatat');
            $this->assertFalse($activity->progress()->exists());
            $this->assertFalse($participant->attendances()->exists());
            $this->actingAs($fieldAdmin)->get($preview)->assertOk()->assertSee('Simulasikan Kehadiran');
            $this->post(route($training->classroomRoute('preview.complete'), [$training, $activity]), ['status' => 'sakit', 'keterangan' => 'Sedang pemeriksaan'])->assertRedirect();
            $this->assertFalse($activity->progress()->exists());
            $this->actingAs($admin);
            $this->put(route($training->classroomRoute('publish'), $training), ['published' => 1])->assertSessionHasNoErrors();
            $room = route('participant.learning.room', $training);
            $submit = route('participant.learning.attendance.submit', [$training, $activity]);
            $this->actingAs($learner)->get($room)->assertOk()->assertSee('Belum dibuka')->assertSee('Selesaikan');
            $this->post($submit, ['status' => 'hadir'])->assertForbidden();
            $this->travelTo(\Carbon\Carbon::parse('2026-12-20 10:15', 'Asia/Jakarta'));
            $this->get($room)->assertOk()->assertSee('Isi Absensi')->assertSee('value="izin"', false)->assertSee('value="sakit"', false);
            $this->post($submit, ['status' => 'izin'])->assertSessionHasErrors('keterangan');
            $chosenStatus = match ($space) {'pelatihan' => 'hadir', 'sistapraja' => 'izin', default => 'sakit'};
            $this->post($submit, ['status' => $chosenStatus, 'keterangan' => 'Keperluan peserta'])->assertSessionHasNoErrors()->assertRedirect();
            $this->assertTrue($activity->isChecked($activity->progress()->sole()));
            $this->assertSame($chosenStatus, $activity->progress()->sole()->result['attendance_status']);
            $this->post($submit, ['status' => 'hadir'])->assertRedirect();
            $this->assertSame($chosenStatus, $activity->progress()->sole()->result['attendance_status']);
            $this->assertSame(1, $activity->progress()->count());
            $this->assertSame($training->isPublicProgram() ? 0 : 1, $participant->attendances()->count());
            if (!$training->isPublicProgram()) {
                $this->assertSame('hadir', $schedule->attendances()->sole()->status);
                $this->assertSame('10:00:00', $schedule->refresh()->attendance_open);
                $other = User::factory()->withCompleteParticipantProfile()->create(['role' => 'participant']);
                $otherParticipant = $training->participants()->create(['name' => $other->name, 'user_id' => $other->id,
                    'nip_nik' => '3273000000000101', 'registration_status' => 'approved']);
                $daily = route('public.attendance.store_daily', [$training->id, '2026-12-20']);
                $this->actingAs($other)->post($daily, ['participant_id' => $otherParticipant->id, 'status' => 'izin', 'keterangan' => 'Keperluan keluarga',
                    'local_checkin_time' => '2026-12-20 10:15:00', 'timezone_label' => 'WIB'])->assertRedirect();
                $this->assertTrue($activity->isChecked($activity->progress()->where('participant_id', $otherParticipant->id)->sole()));
                $this->assertSame('izin', $activity->progress()->where('participant_id', $otherParticipant->id)->sole()->result['attendance_status']);
                $this->actingAs($learner);
            }
            $this->get($room)->assertOk()->assertSee('Kehadiran tercatat')->assertDontSee('Isi Absensi');
            $predicate = $chosenStatus === 'hadir' ? 'SANGAT BAIK' : 'KURANG';
            $this->actingAs($admin)->get(route($training->classroomRoute('attendance.report'), [$training, $activity]))->assertOk()->assertSee('10:15')->assertSee($predicate);
            $export = $this->get(route($training->classroomRoute('attendance.export'), [$training, $activity]))->assertDownload();
            $rows = \PhpOffice\PhpSpreadsheet\IOFactory::load($export->baseResponse->getFile()->getPathname())->getActiveSheet()->toArray();
            $row = collect($rows)->first(fn ($row) => $row[1] === $participant->nip_nik);
            $this->assertSame(ucfirst($chosenStatus), $row[3]);
            $this->assertSame($predicate, end($row));
            $late = User::factory()->withCompleteParticipantProfile()->create(['role' => 'participant']);
            $lateParticipant = $training->participants()->create(['name' => $late->name, 'user_id' => $late->id,
                'nip_nik' => '3273000000000102', 'registration_status' => 'approved']);
            $this->travelTo(\Carbon\Carbon::parse('2026-12-20 11:01', 'Asia/Jakarta'));
            $this->actingAs($late)->get($room)->assertOk()->assertSee('Sudah ditutup')->assertDontSee('Isi Absensi');
            $this->post($submit, ['status' => 'hadir'])->assertForbidden();
            $this->assertFalse($activity->progress()->where('participant_id', $lateParticipant->id)->exists());
            $this->actingAs($admin);
            $copy = app(\App\Services\ProgramTrainingCopy::class)->create($training, 'sistapraja', null, $admin->id, null, $admin->bidang);
            $copiedActivity = LearningActivity::where('training_id', $copy->id)->where('type', 'attendance')->sole();
            $this->assertSame('2026-12-20', $copiedActivity->attendance_date->toDateString());
            $this->assertSame('10:00:00', $copiedActivity->attendance_open);
            $this->assertFalse($copiedActivity->progress()->exists());
            if (!$training->isPublicProgram()) {
                $training->schedules()->create(['date' => '2026-12-21', 'start_time' => '08:00', 'end_time' => '12:00',
                    'activity' => 'Pembelajaran Hari Kedua', 'pic' => 'Panitia']);
            } else {
                $this->post($store, array_replace($form, ['title' => 'Presensi Kedua', 'attendance_open' => '11:00', 'attendance_close' => '12:00']))->assertSessionHasNoErrors();
                $second = $header->children()->where('title', 'Presensi Kedua')->sole();
                $this->put(route($training->classroomRoute('sequence'), $training), ['sequential' => false])->assertSessionHasNoErrors();
                $this->actingAs($learner)->post(route('participant.learning.attendance.submit', [$training, $second]), ['status' => 'hadir'])->assertSessionHasNoErrors();
            }
            $service = app(\App\Services\LearningAttendance::class);
            $recap = $service->recapRows($training, collect([$participant]), $service->recapColumns($training))->get($participant->id);
            $this->assertSame(50, $recap['score']);
            $this->assertSame('KURANG', $recap['predicate']);
            $reset = route($training->classroomRoute('attendance.reset'), [$training, $activity, $participant]);
            $this->actingAs($learner)->delete($reset)->assertForbidden();
            $this->assertTrue($activity->progress()->where('participant_id', $participant->id)->exists());
            $foreign = $copy->participants()->create(['name' => 'Peserta Salinan', 'nip_nik' => '3273000000000103', 'registration_status' => 'approved']);
            $this->actingAs($fieldAdmin)->delete(route($training->classroomRoute('attendance.reset'), [$training, $activity, $foreign]))->assertNotFound();
            $reportUrl = route($training->classroomRoute('attendance.report'), [$training, $activity]);
            $this->get($reportUrl)->assertOk()->assertSee($reset)->assertSee('Reset Absensi Peserta');
            $this->from($reportUrl)->delete($reset)->assertRedirect($reportUrl)->assertSessionHas('success');
            $this->assertFalse($activity->progress()->where('participant_id', $participant->id)->exists());
            $this->assertFalse($participant->attendances()->exists());
            if (!$training->isPublicProgram()) {
                $this->assertTrue($activity->progress()->where('participant_id', $otherParticipant->id)->exists());
                $this->assertTrue($otherParticipant->attendances()->exists());
            } else {
                $this->assertTrue($second->progress()->where('participant_id', $participant->id)->exists());
            }
            $this->actingAs($learner)->post($submit, ['status' => 'hadir'])->assertForbidden();
            $this->travelTo(\Carbon\Carbon::parse('2026-12-20 10:30', 'Asia/Jakarta'));
            $this->get($room)->assertOk()->assertSee('Isi Absensi');
            $this->post($submit, ['status' => 'hadir'])->assertSessionHasNoErrors();
            $this->assertSame('hadir', $activity->progress()->where('participant_id', $participant->id)->sole()->result['attendance_status']);
            $this->travelTo(\Carbon\Carbon::parse('2026-12-20 09:00', 'Asia/Jakarta'));
        }
        $this->assertSame('BAIK', \App\Support\AttendanceGrade::predicate(85));
        $this->assertSame('CUKUP', \App\Support\AttendanceGrade::predicate(75));
        $this->assertSame('KURANG', \App\Support\AttendanceGrade::predicate(74));
    }

    public function test_coaching_requires_ordered_reports_and_assigned_coach_approval(): void
    {
        Storage::fake('local');
        $admin = User::factory()->create(['role' => 'superadmin']);
        $coach = User::factory()->create(['role' => 'pengajar', 'user_type' => 'narasumber', 'user_type_status' => 'approved']);
        $otherCoach = User::factory()->create(['role' => 'pengajar', 'user_type' => 'narasumber', 'user_type_status' => 'approved']);
        $coach->pengajar()->create([]);
        $otherCoach->pengajar()->create([]);
        $learner = User::factory()->withCompleteParticipantProfile()->create(['role' => 'participant']);
        $training = Training::create([
            'nama_pelatihan' => 'Coaching Uji', 'bidang' => 'Bidang Uji', 'model' => 'standar',
            'metode' => 'klasikal', 'lokasi' => 'BPSDM', 'angkatan' => 'I', 'jumlah_peserta' => 10,
            'jp' => 6, 'tgl_mulai' => '2026-12-01', 'tgl_selesai' => '2026-12-31', 'created_by' => $admin->id,
        ]);
        $participant = $training->participants()->create([
            'name' => $learner->name, 'user_id' => $learner->id, 'nip_nik' => '3273000000000100', 'registration_status' => 'approved',
        ]);
        $this->travelTo(\Carbon\Carbon::parse('2026-12-19 12:00', 'Asia/Jakarta'));
        $store = route('learning.store', $training);
        $this->actingAs($admin)->post($store, ['type' => 'section', 'title' => 'Pembinaan'])->assertSessionHasNoErrors();
        $header = LearningActivity::where('training_id', $training->id)->sole();
        $this->get(route('learning.create', ['training' => $training, 'parent_id' => $header->id]))->assertOk()->assertSee('Coaching')->assertSee('Jumlah Pertemuan Coaching');
        $this->post($store, [
            'type' => 'coaching', 'title' => 'Coaching Peserta', 'parent_id' => $header->id,
            'coaching_dates' => ['2026-12-18', '2026-12-19'],
            'project_groups' => [['name' => 'Kelompok A', 'grader_user_id' => $coach->id, 'participant_ids' => [$participant->id]]],
        ])->assertSessionHasNoErrors();
        $activity = $header->children()->sole();
        $preview = route('learning.preview', $training);
        $simulate = route('learning.preview.complete', [$training, $activity]);
        $summary = str_repeat('Rangkuman diskusi. ', 10);
        $summary = trim($summary);
        $previewPayload = fn ($meeting) => [
            'coaching_meeting' => $meeting, 'date' => '2026-12-19',
            'summary' => $summary, 'evidence' => UploadedFile::fake()->image('simulasi.jpg'),
        ];
        $this->get($preview)->assertOk()->assertSee($simulate)->assertSee('Pertemuan 1');
        $this->post($simulate, $previewPayload(2))->assertForbidden();
        $this->post($simulate, array_replace($previewPayload(1), ['summary' => str_repeat('a', 149)]))->assertSessionHasErrors('summary');
        $this->post($simulate, $previewPayload(1))->assertRedirect();
        $this->get($preview)->assertOk()->assertSee('Simulasikan Persetujuan');
        $this->post($simulate, ['coaching_meeting' => 1, 'preview_decision' => 'approve'])->assertRedirect();
        $this->post($simulate, $previewPayload(2))->assertRedirect();
        $this->post($simulate, ['coaching_meeting' => 2, 'preview_decision' => 'approve'])->assertRedirect();
        $this->get($preview)->assertOk()->assertSee('100%');
        $this->assertFalse($activity->progress()->exists());
        $this->assertSame([], Storage::disk('local')->allFiles('learning/coaching'));
        $this->post(route('learning.preview.reset', $training))->assertRedirect($preview);
        $this->put(route('learning.publish', $training), ['published' => 1])->assertSessionHasNoErrors();
        $room = route('participant.learning.room', $training);
        $submit = fn ($number) => route('participant.learning.coaching.submit', [$training, $activity, $number]);
        $review = fn ($number) => route('pengajar.coaching.review', [$training, $activity, $participant, $number]);
        $report = fn () => ['date' => '2026-12-19', 'summary' => $summary, 'evidence' => UploadedFile::fake()->image('bukti.jpg')];
        $this->actingAs($learner)->get($room)->assertOk()->assertSee('Pertemuan 1')->assertSee('Pertemuan 2');
        $this->post($submit(2), $report())->assertForbidden();
        $this->post($submit(1), array_replace($report(), ['summary' => str_repeat('a', 149)]))->assertSessionHasErrors('summary');
        $this->post($submit(1), $report())->assertRedirect();
        $this->assertFalse($activity->isChecked($activity->progress()->sole()));
        $this->post($submit(2), $report())->assertForbidden();
        $this->actingAs($otherCoach)->post($review(1), ['decision' => 'approved'])->assertForbidden();
        $this->actingAs($coach)->get(route('pengajar.pkp.index'))->assertOk()->assertSee('Coaching Peserta');
        $this->get(route('pengajar.coaching.report', [$training, $activity]))->assertOk()->assertSee('Rangkuman diskusi');
        $this->post($review(1), ['decision' => 'rejected', 'note' => 'Perbaiki rangkuman'])->assertRedirect();
        $this->actingAs($learner)->post($submit(1), $report())->assertRedirect();
        $this->actingAs($coach)->post($review(1), ['decision' => 'approved'])->assertRedirect();
        $this->actingAs($learner)->post($submit(2), $report())->assertRedirect();
        $this->assertFalse($activity->isChecked($activity->progress()->sole()));
        $this->actingAs($coach)->post($review(2), ['decision' => 'approved'])->assertRedirect();
        $this->assertTrue($activity->isChecked($activity->progress()->sole()));
        $this->actingAs($learner)->get($room)->assertOk()->assertSee('100%');
        $this->actingAs($admin)->get(route('learning.coaching.report', [$training, $activity]))->assertOk()->assertSee('2/2 selesai');
        $export = route('learning.coaching.export', [$training, $activity]);
        $this->actingAs($coach)->get($export)->assertForbidden();
        $response = $this->actingAs($admin)->get($export)->assertDownload();
        $sheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($response->baseResponse->getFile()->getPathname())->getActiveSheet();
        $this->assertSame(['No.', 'Nama Coach', 'Nama Peserta', 'Rangkuman Pertemuan 1', 'Rangkuman Pertemuan 2'], $sheet->toArray()[0]);
        $this->assertSame([$coach->name, $participant->name, $summary, $summary], array_slice($sheet->toArray()[1], 1));

        $this->post($store, [
            'type' => 'coaching', 'title' => 'Coaching Otomatis', 'parent_id' => $header->id,
            'coaching_dates' => ['2026-12-18', '2026-12-19'], 'coaching_requires_approval' => 0,
            'project_groups' => [['name' => 'Kelompok A', 'grader_user_id' => $coach->id, 'participant_ids' => [$participant->id]]],
        ])->assertSessionHasNoErrors();
        $automatic = $header->children()->where('title', 'Coaching Otomatis')->sole();
        $this->assertFalse($automatic->requiresCoachingApproval());
        $autoPreview = route('learning.preview.complete', [$training, $automatic]);
        $this->post($autoPreview, $previewPayload(2))->assertForbidden();
        $this->post($autoPreview, $previewPayload(1))->assertRedirect();
        $this->post($autoPreview, $previewPayload(2))->assertRedirect();
        $this->assertFalse($automatic->progress()->exists());
        $autoSubmit = fn ($number) => route('participant.learning.coaching.submit', [$training, $automatic, $number]);
        $this->actingAs($learner)->post($autoSubmit(2), $report())->assertForbidden();
        $this->post($autoSubmit(1), array_replace($report(), ['summary' => str_repeat('a', 150)]))->assertSessionHasNoErrors();
        $this->assertFalse($automatic->isChecked($automatic->progress()->sole()));
        $this->post($autoSubmit(2), $report())->assertSessionHasNoErrors();
        $this->assertTrue($automatic->isChecked($automatic->progress()->sole()));
        $this->actingAs($coach)->get(route('pengajar.coaching.report', [$training, $automatic]))->assertOk()->assertSee('Selesai otomatis')->assertDontSee('Konfirmasi Benar');

        $settings = [
            'type' => 'coaching', 'title' => 'Coaching Edit', 'parent_id' => $header->id,
            'coaching_dates' => ['2026-12-18', '2026-12-19'], 'coaching_requires_approval' => 1,
            'project_groups' => [['name' => 'Kelompok A', 'grader_user_id' => $coach->id, 'participant_ids' => [$participant->id]]],
        ];
        $this->actingAs($admin)->post($store, $settings)->assertSessionHasNoErrors();
        $edited = $header->children()->where('title', 'Coaching Edit')->sole();
        $this->actingAs($learner)->post(route('participant.learning.coaching.submit', [$training, $edited, 1]), $report())->assertRedirect();
        $this->actingAs($admin)->put(route('learning.update', [$training, $edited]), array_replace($settings, ['coaching_requires_approval' => 0]))->assertSessionHasNoErrors();
        $this->assertSame('approved', $edited->progress()->sole()->result['meetings'][1]['status']);
        $this->actingAs($learner)->post(route('participant.learning.coaching.submit', [$training, $edited, 2]), $report())->assertSessionHasNoErrors();
        $this->assertTrue($edited->isChecked($edited->progress()->sole()));

    }

    public function test_section_availability_is_optional_and_applies_to_participant_access(): void
    {
        $admin = User::factory()->create(['role' => 'superadmin']);
        $learner = User::factory()->withCompleteParticipantProfile()->create(['role' => 'participant']);
        $training = Training::create([
            'nama_pelatihan' => 'Kelas Terjadwal', 'bidang' => $admin->bidang, 'model' => 'standar',
            'metode' => 'klasikal', 'lokasi' => 'BPSDM', 'angkatan' => 'I', 'jumlah_peserta' => 10,
            'jp' => 6, 'tgl_mulai' => '2026-12-07', 'tgl_selesai' => '2026-12-10', 'created_by' => $admin->id,
        ]);
        $participant = $training->participants()->create([
            'name' => 'Peserta Uji', 'user_id' => $learner->id, 'nip_nik' => '199712122024211007',
            'registration_status' => 'approved',
        ]);
        $create = route('learning.create', $training);
        $store = route('learning.store', $training);
        $manage = route('learning.manage', $training);
        $room = route('participant.learning.room', $training);
        $dates = ['active_from' => '2026-12-08', 'active_until' => '2026-12-09'];
        $sectionForm = ['type' => 'section', 'title' => 'Bagian Terjadwal'];

        $this->actingAs($admin)->get($create)->assertOk()->assertSee('Masa aktif bagian');
        $this->from($create)->post($store, $sectionForm + ['active_from' => '2026-12-10', 'active_until' => '2026-12-09'])
            ->assertSessionHasErrors('active_until');
        $this->post($store, $sectionForm + $dates)->assertSessionHasNoErrors()->assertRedirect($manage);
        $section = LearningActivity::where('title', 'Bagian Terjadwal')->firstOrFail();
        $edit = route('learning.edit', [$training, $section]);
        $update = route('learning.update', [$training, $section]);
        $this->get($edit)->assertOk()->assertSee('value="2026-12-08"', false)->assertSee('value="2026-12-09"', false);
        $this->post($store, ['type' => 'section', 'title' => 'Bagian Selalu Aktif'])->assertRedirect($manage);
        $always = LearningActivity::where('title', 'Bagian Selalu Aktif')->firstOrFail();
        $this->assertNull($always->active_from);
        $this->assertNull($always->active_until);

        $quickAdd = route('learning.create', ['training' => $training, 'parent_id' => $section->id]);
        $this->get($manage)->assertOk()->assertSee('href="'.$quickAdd.'"', false)
            ->assertSee('Tambah aktivitas ke Bagian Terjadwal');
        $this->get($quickAdd)->assertOk()->assertSee('Pilih jenis aktivitas')
            ->assertSee('type="hidden" name="parent_id" value="'.$section->id.'"', false)
            ->assertDontSee('value="section"', false)
            ->assertDontSee('id="learningParent"', false);
        $this->from($quickAdd)->post($store, ['type' => 'label', 'parent_id' => $section->id])
            ->assertRedirect($quickAdd)->assertSessionHasErrors('title');
        $this->post($store, ['type' => 'link', 'link_url' => 'https://example.com/materi', 'title' => 'Materi Terjadwal', 'parent_id' => $section->id])
            ->assertSessionHasNoErrors()->assertRedirect($manage);
        $activity = $section->children()->firstOrFail();
        $this->post($store, [
            'type' => 'link', 'link_url' => 'https://example.com/materi', 'title' => 'Materi dengan Batas Akhir', 'parent_id' => $always->id, 'active_until' => '2026-12-10',
        ])->assertSessionHasNoErrors()->assertRedirect($manage);
        $alwaysActivity = $always->children()->firstOrFail();
        $this->get(route('learning.edit', [$training, $alwaysActivity]))->assertOk()
            ->assertSee('aria-describedby="learningActiveHelp">', false)->assertSee('value="2026-12-10"', false);
        $this->put(route('learning.sequence', $training), ['sequential' => true])->assertSessionHasNoErrors();
        $this->put(route('learning.publish', $training), ['published' => true])->assertSessionHasNoErrors();
        $mark = route('participant.learning.manual', [$training, $activity]);

        $this->travelTo(\Carbon\Carbon::parse('2026-12-07 16:59:59', 'UTC'));
        $this->actingAs($learner)->get($room)->assertOk()->assertDontSee('Materi Terjadwal')->assertSee('Materi dengan Batas Akhir');
        $this->post($mark)->assertForbidden();
        $this->post(route('participant.learning.manual', [$training, $alwaysActivity]))->assertRedirect();
        $this->assertTrue($alwaysActivity->progress()->where('participant_id', $participant->id)->exists());

        $this->travelTo(\Carbon\Carbon::parse('2026-12-07 17:00:00', 'UTC'));
        $this->get($room)->assertOk()->assertSee('Materi Terjadwal');
        $this->travelTo(\Carbon\Carbon::parse('2026-12-09 16:59:59', 'UTC'));
        $this->post($mark)->assertRedirect();
        $this->travelTo(\Carbon\Carbon::parse('2026-12-09 17:00:00', 'UTC'));
        $this->get($room)->assertOk()->assertDontSee('Materi Terjadwal');
        $this->post($mark)->assertForbidden();
        $this->assertTrue($activity->progress()->where('participant_id', $participant->id)->exists());

        $this->actingAs($admin)->put($update, $sectionForm + ['active_from' => null, 'active_until' => '2026-12-10'])
            ->assertSessionHasNoErrors()->assertRedirect($manage);
        $this->assertNull($section->fresh()->active_from);
        $this->assertSame('2026-12-10', $section->fresh()->active_until->toDateString());
        $this->actingAs($learner)->get($room)->assertOk()->assertSee('Materi Terjadwal');
        $this->travelTo(\Carbon\Carbon::parse('2026-12-10 17:00:00', 'UTC'));
        $this->get($room)->assertOk()->assertSee('Bagian Selalu Aktif')->assertDontSee('Materi dengan Batas Akhir');
        $this->post(route('participant.learning.manual', [$training, $alwaysActivity]))->assertForbidden();
    }

    public function test_managers_can_add_and_edit_a_link_activity_for_participants(): void
    {
        $admin = User::factory()->create(['role' => 'superadmin']);
        $learner = User::factory()->withCompleteParticipantProfile()->create(['role' => 'participant']);
        $training = Training::create([
            'nama_pelatihan' => 'Kelas Link', 'bidang' => $admin->bidang, 'model' => 'standar',
            'metode' => 'klasikal', 'lokasi' => 'BPSDM', 'angkatan' => 'I', 'jumlah_peserta' => 10,
            'jp' => 6, 'tgl_mulai' => '2026-12-02', 'tgl_selesai' => '2026-12-03', 'created_by' => $admin->id,
        ]);
        $participant = $training->participants()->create([
            'name' => 'Peserta Uji', 'user_id' => $learner->id, 'nip_nik' => '199712122024211007',
            'registration_status' => 'approved',
        ]);
        $create = route('learning.create', $training);
        $manage = route('learning.manage', $training);
        $store = route('learning.store', $training);
        $room = route('participant.learning.room', $training);

        $this->actingAs($admin)->get($manage)->assertOk()->assertSee('Buat Header Pertama');
        $this->get($create)->assertOk()->assertSee('Tambah Header')->assertDontSee('value="link"', false);
        $data = ['type' => 'link', 'title' => 'Referensi', 'body' => 'Baca bahan rujukan.'];
        $this->from($create)->post($store, $data + ['link_url' => 'https://example.org/materi'])
            ->assertSessionHasErrors('type');
        $this->post($store, ['type' => 'section', 'title' => 'Tautan'])->assertSessionHasNoErrors();
        $this->get($create)->assertOk()->assertSee('value="link"', false);

        $this->from($create)->post($store, $data)->assertSessionHasErrors('link_url');
        $this->from($create)->post($store, $data + ['link_url' => 'ftp://example.org/materi'])
            ->assertSessionHasErrors('link_url');
        $this->post($store, $data + ['link_url' => 'https://example.org/materi'])
            ->assertSessionHasNoErrors()->assertRedirect($manage);

        $link = LearningActivity::where('type', 'link')->firstOrFail();
        $this->assertDatabaseHas('learning_activities', ['id' => $link->parent_id, 'type' => 'section', 'title' => 'Tautan']);
        $this->get(route('learning.edit', [$training, $link]))->assertOk()
            ->assertSeeInOrder(['Nama Link', 'https://example.org/materi', 'Deskripsi atau Instruksi', 'Masa aktif bagian']);
        $this->put(route('learning.update', [$training, $link]), $data + [
            'link_url' => 'https://example.org/referensi',
            'active_from' => '2026-12-08',
            'active_until' => '2026-12-09',
        ])->assertSessionHasNoErrors()->assertRedirect($manage);
        $this->assertSame($link->parent_id, $link->fresh()->parent_id);
        $this->put(route('learning.publish', $training), ['published' => true])->assertSessionHasNoErrors();

        $mark = route('participant.learning.manual', [$training, $link]);
        $this->travelTo(\Carbon\Carbon::parse('2026-12-07 12:00', 'Asia/Jakarta'));
        $this->actingAs($learner)->get($room)->assertOk()->assertDontSee('Buka Link');
        $this->post($mark)->assertForbidden();
        $this->travelTo(\Carbon\Carbon::parse('2026-12-09 12:00', 'Asia/Jakarta'));
        $this->actingAs($learner)->get($room)->assertOk()
            ->assertSee('Buka Link')->assertSee('href="https://example.org/referensi" target="_blank" rel="noopener noreferrer"', false);
        $this->post($mark)->assertRedirect();
        $this->assertTrue($link->isChecked($link->progress()->where('participant_id', $participant->id)->firstOrFail()));
    }

    public function test_a_published_room_tracks_materials_quiz_and_assignment(): void
    {
        Storage::fake('local');
        $admin = User::factory()->create(['role' => 'superadmin']);
        $learner = User::factory()->withCompleteParticipantProfile()->create(['role' => 'participant', 'must_complete_profile' => false]);
        $teacherRole = ['role' => 'pengajar', 'user_type' => 'narasumber', 'user_type_status' => 'approved'];
        $teacher = User::factory()->create($teacherRole + ['name' => 'Pengajar Penilai']);
        $otherTeacher = User::factory()->create($teacherRole);
        $teacher->pengajar()->create([]);
        $otherTeacher->pengajar()->create([]);

        $training = Training::create([
            'nama_pelatihan' => 'Kelas Integral', 'bidang' => 'Bidang Uji', 'model' => 'standar',
            'metode' => 'klasikal', 'lokasi' => 'BPSDM', 'angkatan' => 'I', 'jumlah_peserta' => 10,
            'jp' => 6, 'tgl_mulai' => '2026-12-02', 'tgl_selesai' => '2026-12-03', 'created_by' => $admin->id,
        ]);
        $participant = $training->participants()->create([
            'name' => 'Peserta Uji', 'user_id' => $learner->id, 'nip_nik' => '199712122024211007', 'registration_status' => 'approved',
        ]);
        $manage = route('learning.manage', $training);
        $room = route('participant.learning.room', $training);
        $store = route('learning.store', $training);
        $this->actingAs($learner)->get($room)->assertForbidden();
        $this->get($manage)->assertForbidden();
        $this->actingAs($admin)->get($manage)->assertOk()
            ->assertSee('Sebelum menerbitkan kelas, pastikan seluruh materi')
            ->assertSee('Terbitkan kelas?');
        $this->post($store, ['type' => 'section', 'title' => 'Materi Dasar', 'position' => 1])->assertRedirect($manage);
        $section = LearningActivity::where('type', 'section')->firstOrFail();
        $fields = ['parent_id' => $section->id, 'required' => 1, 'position' => 1];
        $this->post($store, $fields + ['title' => 'Modul PDF', 'type' => 'file',
            'attachment' => UploadedFile::fake()->create('modul.pdf', 10, 'application/pdf')])->assertRedirect($manage);
        $this->post($store, $fields + ['title' => 'Kuis Dasar', 'type' => 'quiz'])->assertRedirect($manage);
        $this->get(route('learning.create', $training))->assertSee('Pengajar Penilai');
        $this->post($store, $fields + [
            'title' => 'Tugas Dasar', 'type' => 'assignment', 'grader_user_id' => $teacher->id,
        ])->assertRedirect($manage);
        $videoBytes = "\x00\x00\x00\x18ftypmp42\x00\x00\x00\x00mp42isom"
            .pack('Na4Na4NNNNN', 36, 'moov', 28, 'mvhd', 0, 0, 0, 1000, 10000);
        $this->post($store, array_replace($fields, ['required' => 0]) + [
            'title' => 'Video Tambahan', 'type' => 'video',
            'attachment' => UploadedFile::fake()->createWithContent('kelas.mp4', $videoBytes),
        ])->assertRedirect($manage);
        $material = LearningActivity::where('type', 'file')->firstOrFail();
        $quiz = LearningActivity::where('type', 'quiz')->firstOrFail();
        $assignment = LearningActivity::where('type', 'assignment')->firstOrFail();
        // Older classes could configure these tracked activities as manual.
        LearningActivity::whereIn('type', ['file', 'video', 'quiz', 'assignment'])
            ->update(['completion_mode' => 'manual']);
        LearningActivity::where('type', 'video')->update(['required' => false]);
        $settings = route('learning.quiz.settings', [$training, $quiz]);
        $this->get($settings)->assertOk()->assertSee('Impor Soal Excel')->assertSee('Tambah Soal');
        $this->get(route('learning.quiz.template', [$training, $quiz]))->assertDownload('template-soal-ruang-belajar.xlsx');
        $this->post(route('learning.quiz.questions.store', [$training, $quiz]), [
            'type' => 'boolean', 'prompt' => 'Pertanyaan kelas', 'correct' => 0, 'group' => 'Dasar',
        ])->assertRedirect($settings);
        $preview = route('learning.preview', $training);
        $previewQuiz = route('learning.preview.quiz', [$training, $quiz]);
        $this->get($manage)->assertOk()->assertSee($preview);
        $this->get($preview)->assertOk()->assertSee('Pratinjau Peserta')->assertSee($previewQuiz);
        $this->get($previewQuiz)->assertOk()->assertSee('Pertanyaan kelas')->assertSee('Hasil simulasi berlaku sementara dalam sesi ini.');
        $this->post($previewQuiz)->assertStatus(405);
        $this->get(route('learning.preview.material', [$training, $material]))->assertDownload('modul.pdf');
        $this->put(route('learning.sequence', $training), ['sequential' => 1])->assertSessionHasNoErrors();
        $this->get($preview)->assertOk()->assertSee('Terkunci')->assertDontSee($previewQuiz);
        $this->put(route('learning.sequence', $training), ['sequential' => 0])->assertSessionHasNoErrors();
        $quiz->update(['prerequisite_activity_id' => $material->id]);
        $this->get($preview)->assertOk()->assertSee('Terkunci')->assertDontSee($previewQuiz);
        $simulateQuiz = route('learning.preview.complete', [$training, $quiz]);
        $this->post($simulateQuiz)->assertForbidden();
        $this->post(route('learning.preview.complete', [$training, $material]))->assertDownload('modul.pdf');
        $quiz->refresh();
        $this->post($simulateQuiz, [
            'revision' => $quiz->revision, 'answers' => [$quiz->quiz['questions'][0]['id'] => 0],
        ])->assertRedirect($previewQuiz);
        $this->get($previewQuiz)->assertOk()->assertSee('100,00');
        $this->assertFalse($material->progress()->exists());
        $this->assertFalse($quiz->progress()->exists());
        $this->post(route('learning.preview.complete', [$training, $assignment]), [
            'submission' => UploadedFile::fake()->create('latihan.pdf', 10, 'application/pdf'),
        ])->assertRedirect();
        $previewVideo = LearningActivity::where('type', 'video')->sole();
        $finishPreviewVideo = route('learning.preview.complete', [$training, $previewVideo]);
        $this->postJson($finishPreviewVideo)->assertUnprocessable();
        $this->postJson($finishPreviewVideo.'?mulai=1')->assertOk();
        $this->postJson($finishPreviewVideo)->assertOk();
        $this->assertFalse($assignment->progress()->exists());
        $this->assertFalse($previewVideo->progress()->exists());

        $this->post(route('learning.preview.reset', $training))->assertRedirect($preview);
        $this->get($preview)->assertOk()->assertSee('0 dari 4 aktivitas selesai');
        $this->actingAs($learner)->get($preview)->assertForbidden();
        $this->post($simulateQuiz)->assertForbidden();
        $this->actingAs($admin);
        $this->put(route('learning.publish', $training), ['published' => 1])->assertSessionHasNoErrors();
        $this->put(route('learning.sequence', $training), ['sequential' => 1])->assertSessionHasNoErrors();
        $quiz->refresh();
        $this->actingAs($learner)->get(route('participant.training.show', $training))->assertOk()->assertSee($room);
        $this->get($room)->assertOk()->assertSee('0 dari 4 aktivitas selesai')->assertSee('Terkunci');
        $this->get(route('participant.learning.quiz', [$training, $quiz]))->assertForbidden();
        $response = $this->post(route('participant.learning.material.download', [$training, $material]))->assertDownload('modul.pdf');
        $response->streamedContent();
        $this->get($room)->assertOk()->assertSee('1 dari 4 aktivitas selesai');
        $this->get(route('participant.learning.quiz', [$training, $quiz]))->assertOk()
            ->assertSee('Pertanyaan kelas')->assertSee('Nomor Soal')->assertDontSee('"correct"', false);
        $this->post(route('participant.learning.quiz.submit', [$training, $quiz]), [
            'revision' => $quiz->revision, 'answers' => [$quiz->quiz['questions'][0]['id'] => 0],
        ])->assertRedirect();
        $this->get(route('participant.learning.quiz', [$training, $quiz]))->assertOk()->assertSee('100,00');
        $this->get($room)->assertSee('Yakin ingin mengumpulkan tugas ini?');
        $this->post(route('participant.learning.assignment', [$training, $assignment]), [
            'submission' => UploadedFile::fake()->create('jawaban.pdf', 10, 'application/pdf'),
        ])->assertRedirect();
        $this->get($room)->assertOk()->assertSee('3 dari 4 aktivitas selesai')->assertSee('75%')
            ->assertSee('Putar Video');
        $this->get(route('participant.training.show', $training))->assertOk()
            ->assertSee('3 dari 4 aktivitas selesai')->assertSee('aria-valuenow="75"', false);
        $this->assertDatabaseMissing('evaluation_results_l2', ['participant_id' => $participant->id]);
        $submission = $assignment->progress()->sole();
        $this->actingAs($admin)->get(route('learning.submissions.download', [$training, $assignment, $submission]))->assertDownload('jawaban.pdf');

        $assignmentResults = route('learning.submissions', [$training, $assignment]);
        $grade = route('learning.submissions.grade', [$training, $assignment, $submission]);
        $gradeInput = ['score' => '87.50', 'submission_version' => hash('sha256', $submission->path)];
        $this->get($assignmentResults)->assertOk()->assertSee('Belum dinilai')->assertSee('Simpan Nilai');
        $this->from($assignmentResults)->put($grade, array_replace($gradeInput, ['score' => 101]))
            ->assertRedirect($assignmentResults)->assertSessionHasErrors('score');
        $this->from($assignmentResults)->put($grade, $gradeInput)->assertRedirect($assignmentResults)->assertSessionHasNoErrors();
        $this->assertEquals(87.5, $submission->fresh()->result['score']);
        $this->assertEquals($submission->updated_at, $submission->fresh()->updated_at);
        $this->actingAs($learner)->get($room)->assertSee('Nilai tugas 87,50 / 100');
        $this->put($grade, $gradeInput)->assertForbidden();
        $assignmentUpload = route('participant.learning.assignment', [$training, $assignment]);
        $resetReview = route('learning.submissions.reset', [$training, $assignment, $submission]);
        $resetInput = ['submission_version' => hash('sha256', $submission->path)];
        $replacement = fn () => [
            'submission' => UploadedFile::fake()->createWithContent('jawaban-baru.pdf', "%PDF-1.4\n%%EOF"),
        ];
        $this->post($assignmentUpload, $replacement())->assertForbidden();
        $this->put($resetReview, $resetInput)->assertForbidden();
        $this->get($room)->assertDontSee('Ajukan Reset Pengumpulan')->assertSee('Nilai tugas 87,50');
        $this->actingAs($admin)->get($assignmentResults)->assertSee('Reset Pengumpulan');
        $this->put($resetReview, $resetInput)->assertRedirect();
        Storage::disk('local')->assertMissing($submission->path);
        $this->assertFalse((bool) $submission->fresh()->automatic_checked);
        $assignment->update(['due_at' => now()->subMinute()]);
        $this->actingAs($learner)->get($room)->assertSee('Pengelola membuka unggahan ulang');
        $this->post($assignmentUpload, $replacement())->assertRedirect();
        $this->post($assignmentUpload, $replacement())->assertForbidden();
        $assignment->update(['due_at' => null]);
        $this->get($room)->assertSee('Menunggu penilaian')->assertDontSee('Nilai tugas 87,50');
        $this->actingAs($admin)->from($assignmentResults)->put($resetReview, $resetInput)
            ->assertRedirect($assignmentResults)->assertSessionHasErrors('submission_version');
        $this->actingAs($admin)->from($assignmentResults)->put($grade, $gradeInput)
            ->assertRedirect($assignmentResults)->assertSessionHasErrors('score');
        $this->assertNull($submission->fresh()->result);

        $training->participants()->create(['name' => 'Peserta Belum Kirim', 'nip_nik' => '3204010101900001', 'registration_status' => 'approved']);
        $teacherList = route('pengajar.assessments.index');
        $teacherPage = route('pengajar.assessments.show', [$training, $assignment]);
        $teacherPreview = route('pengajar.assessments.preview', [$training, $assignment, $submission]);
        $teacherGrade = route('pengajar.assessments.grade', [$training, $assignment, $submission]);
        $gradeCurrent = ['score' => 91, 'submission_version' => hash('sha256', $submission->fresh()->path)];
        $this->actingAs($otherTeacher)->get($teacherList)->assertOk()->assertDontSee('Tugas Dasar');
        $this->get($teacherPage)->assertForbidden();
        $this->get($teacherPreview)->assertForbidden();
        $this->put($teacherGrade, $gradeCurrent)->assertForbidden();
        $this->actingAs($teacher)->get(route('pengajar.index'))->assertOk()->assertSee($teacherList);
        $this->get($teacherList)->assertOk()->assertSee('Kelas Integral')->assertSee('Tugas Dasar')->assertSee($teacherPage);
        $this->get($teacherPage)->assertOk()->assertSee('Peserta Uji')->assertSee('Peserta Belum Kirim')
            ->assertSee('Belum mengirim tugas')->assertSee($teacherGrade)
            ->assertViewHas('uploadedCount', 1)->assertViewHas('notUploadedCount', 1)
            ->assertSee('1 tugas perlu dinilai.');
        $this->get($teacherPage)->assertSee('Lihat Berkas')->assertSee($teacherPreview);
        $this->get($teacherPreview)->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('Content-Disposition', 'inline; filename=jawaban; filename*=utf-8\'\'jawaban-baru.pdf');
        $this->from($teacherPage)->put($teacherGrade, $gradeCurrent)->assertRedirect($teacherPage)->assertSessionHasNoErrors();
        $this->get($teacherPage.'?page=2')->assertOk()->assertViewHas('uploadedCount', 1)->assertViewHas('notUploadedCount', 1)
            ->assertSee('Semua tugas yang sudah diunggah telah dinilai.')->assertDontSee('tugas perlu dinilai.');

        $this->actingAs($learner)->get($room)->assertSee('Nilai tugas 91,00 / 100');
        $this->actingAs($admin);

        $municipality = \App\Models\InstitutionMunicipality::firstOrFail();
        $institution = \App\Models\Institution::firstOrCreate(['name' => 'Dinas Uji']);
        $branch = \App\Models\InstitutionUnit::create(['institution_id' => $institution->id, 'name' => 'KCD I']);
        $school = \App\Models\InstitutionUnit::create(['institution_id' => $institution->id, 'parent_id' => $branch->id, 'name' => 'SMAN Uji']);
        $learner->update(['institution_municipality_id' => $municipality->id, 'instansi' => 'Dinas Uji',
            'institution_id' => $institution->id, 'institution_unit_id' => $school->id]);
        $group = route('learning.progress.export', [$training, 'kabupaten-kota']);
        $this->actingAs($learner)->get($group)->assertForbidden();
        $file = $this->actingAs($admin)->get($group)->assertDownload('progres-ruang-belajar-'.$training->id.'-kabupaten-kota.xlsx');
        \PhpOffice\PhpSpreadsheet\Cell\Cell::setValueBinder(new \PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder);
        $workbook = \PhpOffice\PhpSpreadsheet\IOFactory::load($file->baseResponse->getFile()->getPathname());
        $this->assertSame(['Penyelesaian', 'Nilai'], $workbook->getSheetNames());
        $sheet = $workbook->getSheetByName('Penyelesaian');
        $grades = $workbook->getSheetByName('Nilai');
        $this->assertSame('Kabupaten/Kota Instansi', $sheet->getCell('C1')->getValue());
        $rows = collect($sheet->toArray())->keyBy(0);
        $this->assertSame($municipality->name, $rows['Peserta Uji'][2]);
        $this->assertSame('199712122024211007', $rows['Peserta Uji'][1]);
        $this->assertSame('Unit Kerja / Cabang', $sheet->getCell('E1')->getValue());
        $this->assertSame('Subunit Kerja', $sheet->getCell('F1')->getValue());
        $this->assertSame('KCD I', $rows['Peserta Uji'][4]);
        $this->assertSame('SMAN Uji', $rows['Peserta Uji'][5]);
        $this->assertNull($rows['Peserta Belum Kirim'][4]);
        $this->assertNull($rows['Peserta Belum Kirim'][5]);
        $this->assertSame('75%', $rows['Peserta Uji'][8]);
        $this->assertStringEndsWith(' / Video Tambahan', $sheet->getCell('M1')->getValue());
        $this->assertSame('0%', $rows['Peserta Belum Kirim'][8]);
        $this->assertNull($rows['Peserta Belum Kirim'][9]);
        $this->assertMatchesRegularExpression('~^\d{2}/\d{2}/\d{4} \d{2}:\d{2} WIB$~', $rows['Peserta Uji'][9]);
        $gradeRows = collect($grades->toArray(null, true, false))->keyBy(0);
        $this->assertEquals([100, 100, 91, 0], array_slice($gradeRows['Peserta Uji'], 6));
        $this->assertEquals([0, 0, 0, 0], array_slice($gradeRows['Peserta Belum Kirim'], 6));
        $this->assertSame('n', $grades->getCell('I3')->getDataType());
        $this->assertNotNull($submission->fresh()->automatic_completed_at);
        $byWorkplace = $this->get(route('learning.progress.export', [$training, 'perangkat-daerah']))
            ->assertDownload('progres-ruang-belajar-'.$training->id.'-perangkat-daerah.xlsx');
        $workplaceSheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($byWorkplace->baseResponse->getFile()->getPathname())->getActiveSheet();
        $this->assertSame('Perangkat Daerah / Instansi', $workplaceSheet->getCell('C1')->getValue());
        $this->get($manage)->assertOk()->assertSee('Dinas Uji')->assertSee($municipality->name);
        foreach (['perangkat-daerah' => 'Dinas Uji', 'kabupaten-kota' => $municipality->name] as $groupType => $groupName) {
            $filtered = $this->get(route('learning.progress.export', [
                $training, $groupType, 'selected_group' => $groupName,
            ]))->assertDownload();
            $filteredSheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($filtered->baseResponse->getFile()->getPathname())->getActiveSheet();
            $this->assertSame(2, $filteredSheet->getHighestDataRow());
            $this->assertSame('Peserta Uji', $filteredSheet->getCell('A2')->getValue());
            $this->assertSame($groupName, $filteredSheet->getCell('C2')->getValue());
            $this->assertSame('KCD I', $filteredSheet->getCell('E2')->getValue());
            $this->assertSame('SMAN Uji', $filteredSheet->getCell('F2')->getValue());
        }




        $quizUrl = route('participant.learning.quiz', [$training, $quiz]);
        $updateQuiz = route('learning.quiz.update', [$training, $quiz]);
        $policy = ['attempt_limit' => 2, 'unlimited_attempts' => 0, 'grade_method' => 'average'];
        $this->put($updateQuiz, $policy)->assertRedirect($settings);
        $quiz->refresh();
        $this->actingAs($learner)->get($quizUrl)->assertSee('Coba Lagi');
        $this->get($quizUrl.'?ulang=1')->assertSee('Percobaan ke-2.');
        $submit = route('participant.learning.quiz.submit', [$training, $quiz]);
        $answer = ['attempt_number' => 2, 'revision' => $quiz->revision, 'answers' => [$quiz->quiz['questions'][0]['id'] => 1]];
        $this->post($submit, $answer)->assertRedirect();
        $this->post($submit, $answer)->assertRedirect();
        $this->post($submit, array_replace($answer, ['attempt_number' => 3]))->assertForbidden();
        $this->get($quizUrl)->assertSee('50,00')->assertDontSee('Coba Lagi');
        $this->assertEquals([100, 0], $quiz->progress()->sole()->quizScores());
        $this->actingAs($admin)->put($updateQuiz, array_replace($policy, ['unlimited_attempts' => 1, 'grade_method' => 'latest']))
            ->assertRedirect($settings);
        $this->actingAs($learner)->get($quizUrl)->assertSee('Tanpa batas')->assertSee('0,00')->assertSee('Coba Lagi');
        $this->actingAs($admin)->put($updateQuiz, array_replace($policy, ['grade_method' => 'highest']))->assertRedirect($settings);
        $this->get(route('learning.submissions', [$training, $quiz]))->assertOk()->assertSee('100,00')->assertSee('2 percobaan');

        $recapUrl = route('evall2.index', $training);
        $recapSave = route('evall2.technical-recap.save', $training);
        $participant->evaluationL2()->create(['pretest' => 70, 'postest' => 80]);
        $participant->participation_score = 90;
        $participant->save();
        $this->get($recapUrl)->assertOk()->assertSee('Rekap Nilai Level 2 Teknis')->assertDontSee('Pengaturan Soal');
        $this->get(route('evall2.quiz.manage', $training))->assertRedirect($recapUrl);
        $this->get(route('evall2.technical-recap', $training))->assertRedirect($recapUrl);
        $this->get($recapUrl)->assertOk()->assertSee('Kuis Dasar')->assertSee('Tugas Dasar')->assertDontSee('91,90');
        $bobots = ['posttest' => 20, 'participation' => 5, 'activity_'.$quiz->id => 35, 'activity_'.$assignment->id => 40];
        $this->from($recapUrl)->put($recapSave, ['weights' => array_replace($bobots, ['posttest' => 25]), 'pass_score' => 85])
            ->assertSessionHasErrors('weights');
        $this->put($recapSave, ['weights' => $bobots, 'pass_score' => 85])->assertRedirect($recapUrl)->assertSessionHasNoErrors();
        $this->get($recapUrl)->assertOk()->assertSee('91,90')->assertSee('Sangat Memuaskan')->assertSee('Nilai belum lengkap');
        $recapSettings = route('evall2.technical-recap.settings', $training);
        $this->get($recapUrl)->assertOk()->assertDontSee('Simpan Pengaturan')->assertDontSee('name="pass_score"', false);
        $this->get($manage)->assertSee($recapSettings);
        $this->get($recapSettings)->assertOk()->assertSee('Standar Kelulusan')->assertSee('Simpan Pengaturan');
        $quizUpdate = route('learning.update', [$training, $quiz]);
        $quizFields = ['type' => 'quiz', 'title' => $quiz->title, 'parent_id' => $section->id];
        $this->get(route('learning.edit', [$training, $quiz]))->assertSee('Jenis Kuis')->assertSee('Kuis Biasa');
        $this->put($quizUpdate, $quizFields + ['quiz_phase' => 'posttest'])->assertRedirect($manage)->assertSessionHasNoErrors();
        $this->get($recapUrl)->assertOk()
            ->assertViewHas('rows', fn ($rows) => (float) $rows->firstWhere('participant.id', $participant->id)['scores']['posttest'] === 100.0)
            ->assertViewHas('components', fn ($columns) => !isset($columns['activity_'.$quiz->id]));
        $dashboardUrl = route('evall12.dashboard', $training);
        $this->get($dashboardUrl)->assertOk()->assertViewHas('preAverage', 70.0)
            ->assertViewHas('postAverage', 100.0)->assertViewHas('gainAverage', 30.0);
        $this->actingAs($learner)->get(route('participant.training.show', [$training, 'tab' => 'evaluasi']))
            ->assertOk()->assertSee($room.'#aktivitas-'.$quiz->id);
        $this->actingAs($admin)->put($quizUpdate, $quizFields + ['quiz_phase' => 'pretest'])->assertRedirect($manage);
        $this->get($recapUrl)->assertOk()
            ->assertViewHas('rows', fn ($rows) => (float) $rows->firstWhere('participant.id', $participant->id)['pretest'] === 100.0);
        $this->put($quizUpdate, $quizFields + ['quiz_phase' => ''])->assertRedirect($manage);

        $training->update(['program_evaluasi' => 'PKP']);
        $this->get(route('evall2.technical-recap', $training))->assertNotFound();
        $this->get($recapUrl)->assertRedirect(route('evall2.pkp.index', $training));
        $this->get(route('evall2.pkp.index', $training))->assertOk()->assertSee('Rekapitulasi Nilai');
        $training->update(['program_evaluasi' => 'Teknis']);


        $this->post($store, ['type' => 'section', 'title' => 'Bagian Lanjutan'])->assertRedirect($manage);
        $nextSection = LearningActivity::where('title', 'Bagian Lanjutan')->firstOrFail();
        $version = $this->get($manage)->assertOk()->assertSee('Simpan Susunan')->assertDontSee('learningPosition')->viewData('layoutVersion');
        $payload = ['version' => $version, 'sections' => [
            ['id' => $nextSection->id, 'activities' => [$quiz->id]],
            ['id' => $section->id, 'activities' => [$material->id, $assignment->id, LearningActivity::where('type', 'video')->value('id')]],
        ]];
        $reorder = route('learning.reorder', $training);
        $this->putJson($reorder, $payload)->assertUnprocessable()->assertJsonValidationErrors('prerequisite_activity_id');
        $quiz->update(['prerequisite_activity_id' => null]);
        $this->putJson($reorder, $payload)->assertOk()->assertJsonStructure(['version']);
        $this->assertEquals($nextSection->id, $quiz->fresh()->parent_id);
        $this->assertEquals(0, $nextSection->fresh()->position);
        $this->putJson($reorder, $payload)->assertConflict();
        $this->actingAs($learner)->get($room)->assertSeeInOrder(['Bagian Lanjutan', 'Kuis Dasar', 'Materi Dasar']);
        $this->get($room)->assertDontSee('Buka di YouTube')->assertDontSee('data-video-speed', false);
        $video = LearningActivity::where('type', 'video')->firstOrFail();
        $this->get($room)->assertSee('<video preload', false)->assertDontSee('<video controls', false);
        $this->get(route('participant.learning.material', [$training, $video]), ['Range' => 'bytes=0-3'])
            ->assertStatus(206)->assertHeader('Content-Type', 'video/mp4');
        $completion = route('participant.learning.complete', [$training, $video]);
        $this->postJson($completion)->assertUnprocessable();
        $this->postJson(route('participant.learning.video.start', [$training, $video]))->assertOk();
        $this->postJson($completion)->assertUnprocessable();
        $this->travel(11)->seconds();
        $this->postJson($completion)->assertOk()->assertJson(['completed' => true]);
        $this->assertSame(1, $video->progress()->where('participant_id', $participant->id)->count());

        $this->actingAs($admin)->post($store, [
            'type' => 'label', 'title' => 'Baca Instruksi', 'parent_id' => $section->id,
        ])->assertRedirect($manage);
        $instructions = LearningActivity::where('title', 'Baca Instruksi')->sole();
        $this->post($store, [
            'type' => 'video', 'title' => 'Video YouTube', 'parent_id' => $section->id,
            'video_url' => 'https://youtu.be/M7lc1UVf-VE', 'completion_mode' => 'auto',
        ])->assertRedirect($manage);
        $embed = LearningActivity::where('title', 'Video YouTube')->sole();
        $this->post($store, [
            'type' => 'link', 'link_url' => 'https://example.com/materi', 'title' => 'Setelah Video', 'parent_id' => $section->id, 'completion_mode' => 'manual',
        ])->assertRedirect($manage);
        $next = LearningActivity::where('title', 'Setelah Video')->sole();
        $embedAnchor = 'href="#aktivitas-'.$embed->id.'"';
        $startEmbed = route('participant.learning.video.start', [$training, $embed]);
        $finishEmbed = route('participant.learning.complete', [$training, $embed]);

        $embed->update(['prerequisite_activity_id' => $instructions->id]);
        $roomResponse = $this->actingAs($learner)->get($room)->assertOk()
            ->assertSee('Baca Instruksi')->assertDontSee('Tandai Baca Instruksi selesai');
        $this->assertFalse($roomResponse->viewData('countedActivities')->contains('id', $instructions->id));
        $this->post(route('participant.learning.manual', [$training, $next]))->assertForbidden();
        $this->post(route('participant.learning.manual', [$training, $instructions]))->assertForbidden();
        $this->assertFalse($instructions->progress()->exists());

        $this->get($room)->assertOk()->assertSee($embedAnchor, false)
            ->assertSee('data-learning-embed="youtube"', false)->assertSee('https://www.youtube.com/embed/M7lc1UVf-VE')
            ->assertSee('Belum selesai (otomatis)')->assertDontSee('Tandai Setelah Video selesai');
        $this->postJson($startEmbed, ['duration' => 10])->assertOk();
        $this->postJson($finishEmbed)->assertUnprocessable();
        $this->travel(11)->seconds();
        $this->postJson($finishEmbed)->assertOk();
        $this->get($room)->assertOk()->assertSee('Selesai (otomatis)')->assertSee('Tandai Setelah Video selesai');

        $createPage = route('learning.create', $training);
        $editPage = route('learning.edit', [$training, $embed]);
        $deleteNext = route('learning.delete', [$training, $next]);
        $this->actingAs($admin)->get($manage)->assertOk()
            ->assertSee($createPage)->assertSee($editPage)->assertSee($deleteNext)
            ->assertDontSee('learningVideoUrl');
        $this->get($createPage)->assertOk()->assertSee('Tambah Bagian atau Aktivitas')->assertSee('learningVideoUrl')->assertDontSee('Wajib untuk penyelesaian kelas')
            ->assertSee('data-learning-types="file"  hidden', false)->assertDontSee('MP4 dapat diunggah')
            ->assertDontSee('value="announcement"', false)->assertDontSee('value="image"', false)
            ->assertSee('learningLabelPhoto')->assertSee('Isi Label');
        $this->post($store, [
            'type' => 'label', 'title' => 'Label Berfoto', 'parent_id' => $section->id,
            'label_body' => '<p><strong>Isi label</strong><script>hapus()</script></p>',
            'label_body_format' => 'html',
            'attachment' => \Illuminate\Http\UploadedFile::fake()->image('foto.png'),
        ])->assertRedirect($manage)->assertSessionHasNoErrors();
        $label = LearningActivity::where('title', 'Label Berfoto')->sole();
        $this->assertSame('<p><strong>Isi label</strong></p>', $label->body);
        $this->assertTrue($label->body_is_html);
        $this->get(route($training->classroomRoute('preview.material'), [$training, $label]))
            ->assertOk()->assertHeader('Content-Type', 'image/png');
        $export = $this->get(route('learning.progress.export', [$training, 'perangkat-daerah']))->assertDownload();
        $workbook = \PhpOffice\PhpSpreadsheet\IOFactory::load($export->baseResponse->getFile()->getPathname());
        foreach ($workbook->getAllSheets() as $sheet) {
            $this->assertStringNotContainsString('Label Berfoto', implode(' ', $sheet->toArray()[0]));
        }
        $this->delete(route('learning.delete', [$training, $label]))->assertRedirect($manage);
        $this->get($editPage)->assertOk()->assertSee('Edit Bagian atau Aktivitas')->assertSee('Video YouTube')
            ->assertDontSee('learningAttachment');
        $this->get(route('learning.edit', [$training, $material]))->assertOk()->assertSee('learningAttachment');
        $this->get(route('learning.edit', [$training, $assignment]))->assertOk()->assertDontSee('learningAttachment');
        $updateVideo = route('learning.update', [$training, $embed]);
        $videoFields = ['type' => 'video', 'parent_id' => $section->id, 'title' => 'Video YouTube'];
        $canonicalUrl = 'https://www.youtube.com/embed/M7lc1UVf-VE';
        foreach ([
            'https://www.youtube.com/watch?v=M7lc1UVf-VE&t=10',
            'www.youtube.com/shorts/M7lc1UVf-VE?si=example',
            '//www.youtube-nocookie.com/embed/M7lc1UVf-VE',
        ] as $link) {
            $this->from($editPage)->put($updateVideo, $videoFields + ['video_url' => $link])
                ->assertRedirect($manage)->assertSessionHasNoErrors();
            $this->assertSame($canonicalUrl, $embed->fresh()->video_url);
        }
        $this->from($editPage)->put($updateVideo, $videoFields + ['video_url' => 'https://example.com/watch?v=M7lc1UVf-VE'])
            ->assertRedirect($editPage)->assertSessionHasErrors('video_url');
        $this->get($editPage)->assertOk()->assertSee('Gunakan tautan video YouTube atau Vimeo yang valid.');
        $deleteAssignment = route('learning.delete', [$training, $assignment]);
        $gradedSubmission = $submission->fresh();
        Storage::disk('local')->assertExists($gradedSubmission->path);
        $this->actingAs($learner)->delete($deleteAssignment)->assertForbidden();
        $this->actingAs($admin)->from($manage)->delete(route('learning.delete', [$training, $section]))
            ->assertRedirect($manage)->assertSessionHasErrors('activity');

        $this->from($manage)->delete($deleteAssignment)->assertRedirect($manage)->assertSessionHasNoErrors();
        $this->assertModelMissing($assignment);
        $this->assertModelMissing($gradedSubmission);
        Storage::disk('local')->assertMissing($gradedSubmission->path);
        $this->assertTrue((bool) $training->fresh()->learning_published);

        $this->from($manage)->delete(route('learning.delete', [$training, $material]))
            ->assertRedirect($manage)->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('learning_progress', ['learning_activity_id' => $material->id]);
        Storage::disk('local')->assertMissing($material->path);

        $this->from($manage)->delete($deleteNext)->assertRedirect($manage)->assertSessionHasNoErrors();
        $this->assertModelMissing($next);

        $waiting = $training->participants()->where('name', 'Peserta Belum Kirim')->sole();
        $projectRoster = [
            ['name' => 'Kelompok A', 'grader_user_id' => $teacher->id, 'participant_ids' => [$participant->id]],
            ['name' => 'Kelompok B', 'grader_user_id' => $otherTeacher->id, 'participant_ids' => [$waiting->id]],
        ];
        $projectFields = ['type' => 'mini_project', 'title' => 'Presentasi Mini Project', 'parent_id' => $section->id];
        $duplicate = $projectRoster;
        $duplicate[1]['participant_ids'] = [$participant->id];
        $this->from($createPage)->post($store, $projectFields + ['project_groups' => $duplicate])
            ->assertRedirect($createPage)->assertSessionHasErrors();
        $this->post($store, $projectFields + ['project_groups' => $projectRoster])
            ->assertRedirect($manage)->assertSessionHasNoErrors();
        $project = LearningActivity::where('type', 'mini_project')->sole();
        $projectPage = route('pengajar.assessments.show', [$training, $project]);
        $projectForm = route('pengajar.assessments.project.edit', [$training, $project, $participant]);
        $projectSave = route('pengajar.assessments.project.update', [$training, $project, $participant]);
        $reportUrl = route('pengajar.assessments.project.report', [$training, $project, $participant]);
        $uploadReport = route('participant.learning.assignment', [$training, $project]);
        $this->actingAs($teacher)->get($projectForm)->assertOk()->assertSee('Peserta belum mengunggah laporan');
        $this->actingAs($admin)->post($store, ['type' => 'link', 'link_url' => 'https://example.com/materi', 'title' => 'Aktivitas Sesudah Mini Project', 'parent_id' => $section->id])
            ->assertRedirect($manage);
        $followingActivity = LearningActivity::where('title', 'Aktivitas Sesudah Mini Project')->sole();
        $projectUpdate = route('learning.update', [$training, $project]);
        $this->put($projectUpdate, $projectFields + ['project_groups' => [$projectRoster[1]]])->assertRedirect($manage);
        $this->actingAs($learner)->get($room)->assertOk()->assertSee('Opsional')->assertSee('Kirim Laporan')
            ->assertSee('Yakin ingin mengumpulkan laporan ini?')
            ->assertSee('Tandai Aktivitas Sesudah Mini Project selesai');
        $this->post(route('participant.learning.manual', [$training, $followingActivity]))->assertRedirect();
        $beforeProject = $this->get($room)->assertOk()->viewData();
        $total = $beforeProject['countedActivities']->count();
        $this->assertTrue($beforeProject['countedActivities']->contains('id', $project->id));
        $this->assertSame($total - 1, $beforeProject['finishedCount']);
        $this->post($uploadReport, [
            'submission' => UploadedFile::fake()->createWithContent('laporan.pdf', "%PDF-1.4\n%%EOF"),
        ])->assertRedirect()->assertSessionHasNoErrors();
        $report = $project->progress()->sole();
        $this->assertTrue((bool) $report->automatic_checked);
        $this->assertNotNull($report->automatic_completed_at);
        $legacyReport = clone $report;
        $legacyReport->automatic_checked = false;
        $legacyReport->automatic_completed_at = null;
        $this->assertTrue($project->isChecked($legacyReport));
        $this->get($room)->assertOk()->assertSee('laporan.pdf')->assertSee('Laporan diterima. Menunggu pembagian kelompok')
            ->assertSee($total.' dari '.$total.' aktivitas selesai')->assertSee('100%');
        $adminPdf = route('learning.submissions.project.report', [$training, $project, $participant]);
        $adminResults = route('learning.submissions', [$training, $project]);
        $this->get($adminPdf)->assertForbidden();
        $this->actingAs($admin)->get($adminResults)->assertOk()->assertSee('Laporan Tanpa Kelompok')
            ->assertSee('laporan.pdf')->assertSee('Lihat PDF')->assertSee($adminPdf);
        $this->get($adminPdf)->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->put($projectUpdate, $projectFields + ['project_groups' => $projectRoster])->assertRedirect($manage);
        $this->get($adminResults)->assertOk()->assertSee($adminPdf)->assertDontSee('Laporan Tanpa Kelompok');
        $this->actingAs($learner)->get($room)->assertSee('Menunggu penilaian narasumber.');
        $this->actingAs($admin);

        $assessment = [
            'project_title' => 'Pemeriksaan Mutu Pekerjaan',
            'report_version' => hash('sha256', $report->path),
            'field_study' => 80,
            'mastery' => 90,
            'evaluated_at' => '2026-12-03T09:00',
            'recommendation' => 'achieved',
            'scores' => [...array_fill(0, 9, 80), ...array_fill(0, 5, 90), ...array_fill(0, 4, 100)],
        ];
        $this->get(route('learning.submissions', [$training, $project]))->assertOk()->assertSee('Kelompok A')->assertSee('Kelompok B');
        $this->actingAs($otherTeacher)->get($projectForm)->assertForbidden();
        $this->put($projectSave, $assessment)->assertForbidden();
        $this->get($reportUrl)->assertForbidden();
        $this->actingAs($teacher)->get(route('pengajar.assessments.index'))->assertOk()->assertSee('Presentasi Mini Project');
        $this->get($projectPage)->assertOk()->assertSee('Kelompok A')->assertDontSee('Kelompok B');
        $this->get($projectForm)->assertOk()->assertSee('Ketepatan jawaban teknis')->assertSee('scores[17]', false)
            ->assertSee('laporan.pdf')->assertSee('name="field_study"', false)->assertSee('name="mastery"', false)->assertSee('src="'.$reportUrl.'"', false);
        $this->get($reportUrl)->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $invalidAssessment = $assessment;
        $invalidAssessment['scores'][17] = 101;
        $this->from($projectForm)->put($projectSave, $invalidAssessment)->assertSessionHasErrors('scores.17');
        $this->from($projectForm)->put($projectSave, $assessment)->assertRedirect($projectPage)->assertSessionHasNoErrors();
        $this->get($projectPage)->assertOk()->assertSee('86,00');
        $this->assertEquals(86, $project->progress()->sole()->result['score']);
        $this->assertEquals(80, $report->fresh()->summary_scores['field_study']);
        $this->assertEquals(90, $report->fresh()->summary_scores['mastery']);
        $this->actingAs($admin)->get($recapUrl)->assertOk()->assertSee('Kuis Dasar')->assertSee('Nilai Mini Project')
            ->assertSee('Presentasi Studi Lapang')->assertSee('Penguasaan Materi')
            ->assertViewHas('rows', function ($rows) use ($participant, $project) {
                $scores = $rows->firstWhere('participant.id', $participant->id)['scores'];
                return $scores['field_study_'.$project->id] == 80
                    && $scores['mastery_'.$project->id] == 90 && $scores['activity_'.$project->id] == 86;
            });
        $training->forceFill(['technical_l2_recap' => null])->save();
        $this->get($recapUrl)->assertOk()->assertSee('25%')->assertSee('10%')->assertSee('40%')
            ->assertViewHas('rows', function ($rows) use ($participant) {
                $row = $rows->firstWhere('participant.id', $participant->id);
                return $row['final'] === 83.9 && $row['passed'] === null;
            });
        $this->get($dashboardUrl)->assertOk()->assertSee('Komponen Nilai Level 2 Teknis')
            ->assertSee('Presentasi Studi Lapang')->assertSee('Penguasaan Materi')->assertSee('Nilai Mini Project')
            ->assertViewHas('technicalLevel2', function ($summary) {
                $components = $summary['components']->keyBy('label');
                return $summary['final_average'] === 83.9
                    && $summary['final_count'] === 1
                    && $components['Presentasi Studi Lapang']['average'] === 80.0
                    && $components['Penguasaan Materi']['average'] === 90.0
                    && $components['Nilai Mini Project']['average'] === 86.0;
            });

        $this->actingAs($admin)->get(route('learning.submissions', [$training, $project]))->assertOk()
            ->assertSee('Hasil per Kelompok')->assertSee('Nilai Mini Project')
            ->assertDontSee('Kesimpulan dan Rekapitulasi Nilai')->assertDontSee('Predikat')
            ->assertDontSee('<th scope="col">Aksi</th>', false);

        $this->actingAs($learner)->get($room)->assertOk()->assertSee('Kelompok A')->assertSee('Nilai Mini Project 86,00 / 100');
        $this->post($uploadReport, [
            'submission' => UploadedFile::fake()->createWithContent('laporan-revisi.pdf', "%PDF-1.4\n%%EOF"),
        ])->assertForbidden();
        $this->actingAs($admin)->get($adminResults)->assertSee('Reset Pengumpulan');
        $this->put(route('learning.submissions.reset', [$training, $project, $report]), [
            'submission_version' => hash('sha256', $report->path),
        ])->assertRedirect();
        $this->assertNull($report->fresh()->summary_scores);
        $this->assertNull($report->fresh()->automatic_completed_at);
        $this->actingAs($learner);
        $this->post($uploadReport, [
            'submission' => UploadedFile::fake()->createWithContent('laporan-revisi.pdf', "%PDF-1.4\n%%EOF"),
        ])->assertRedirect();
        $this->assertNull($report->fresh()->result);
        $this->assertTrue((bool) $report->fresh()->automatic_checked);
        $this->assertNotNull($report->fresh()->automatic_completed_at);
        $this->actingAs($teacher)->from($projectForm)->put($projectSave, $assessment)->assertSessionHasErrors('report_version');


    }
}
