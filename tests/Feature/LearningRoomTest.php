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

    public function test_a_published_room_tracks_materials_quiz_and_assignment(): void
    {
        Storage::fake('local');
        $admin = User::factory()->create(['role' => 'superadmin']);
        $learner = User::factory()->create(['role' => 'participant', 'must_complete_profile' => false]);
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
        $settings = route('learning.quiz.settings', [$training, $quiz]);
        $this->get($settings)->assertOk()->assertSee('Impor Soal Excel')->assertSee('Tambah Soal');
        $this->get(route('learning.quiz.template', [$training, $quiz]))->assertDownload('template-soal-ruang-belajar.xlsx');
        $this->post(route('learning.quiz.questions.store', [$training, $quiz]), [
            'type' => 'boolean', 'prompt' => 'Pertanyaan kelas', 'correct' => 0, 'group' => 'Dasar',
        ])->assertRedirect($settings);
        $this->put(route('learning.publish', $training), ['published' => 1])->assertSessionHasNoErrors();
        $this->put(route('learning.sequence', $training), ['sequential' => 1])->assertSessionHasNoErrors();
        $quiz->refresh();
        $this->actingAs($learner)->get(route('participant.training.show', $training))->assertOk()->assertSee($room);
        $this->get($room)->assertOk()->assertSee('0 dari 3 aktivitas wajib selesai')->assertSee('Terkunci');
        $this->get(route('participant.learning.quiz', [$training, $quiz]))->assertForbidden();
        $response = $this->post(route('participant.learning.material.download', [$training, $material]))->assertDownload('modul.pdf');
        $response->streamedContent();
        $this->get($room)->assertOk()->assertSee('1 dari 3 aktivitas wajib selesai');
        $this->get(route('participant.learning.quiz', [$training, $quiz]))->assertOk()
            ->assertSee('Pertanyaan kelas')->assertSee('Nomor Soal')->assertDontSee('"correct"', false);
        $this->post(route('participant.learning.quiz.submit', [$training, $quiz]), [
            'revision' => $quiz->revision, 'answers' => [$quiz->quiz['questions'][0]['id'] => 0],
        ])->assertRedirect();
        $this->get(route('participant.learning.quiz', [$training, $quiz]))->assertOk()->assertSee('100,00');
        $this->post(route('participant.learning.assignment', [$training, $assignment]), [
            'submission' => UploadedFile::fake()->create('jawaban.pdf', 10, 'application/pdf'),
        ])->assertRedirect();
        $this->get($room)->assertOk()->assertSee('3 dari 3 aktivitas wajib selesai')->assertSee('100%')
            ->assertSee('Putar Video');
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
        $this->post(route('participant.learning.assignment', [$training, $assignment]), [
            'submission' => UploadedFile::fake()->createWithContent('jawaban-baru.pdf', "%PDF-1.4\n%%EOF"),
        ])->assertRedirect();
        $this->get($room)->assertSee('Menunggu penilaian')->assertDontSee('Nilai tugas 87,50');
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

        $this->post($store, ['type' => 'section', 'title' => 'Bagian Lanjutan'])->assertRedirect($manage);
        $nextSection = LearningActivity::where('title', 'Bagian Lanjutan')->firstOrFail();
        $version = $this->get($manage)->assertOk()->assertSee('Simpan Susunan')->assertDontSee('learningPosition')->viewData('layoutVersion');
        $payload = ['version' => $version, 'sections' => [
            ['id' => $nextSection->id, 'activities' => [$quiz->id]],
            ['id' => $section->id, 'activities' => [$material->id, $assignment->id, LearningActivity::where('type', 'video')->value('id')]],
        ]];
        $reorder = route('learning.reorder', $training);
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
            'type' => 'label', 'title' => 'Baca Instruksi', 'parent_id' => $section->id, 'completion_mode' => 'manual',
        ])->assertRedirect($manage);
        $instructions = LearningActivity::where('title', 'Baca Instruksi')->sole();
        $this->post($store, [
            'type' => 'video', 'title' => 'Video YouTube', 'parent_id' => $section->id,
            'video_url' => 'https://youtu.be/M7lc1UVf-VE', 'completion_mode' => 'auto',
        ])->assertRedirect($manage);
        $embed = LearningActivity::where('title', 'Video YouTube')->sole();
        $this->post($store, [
            'type' => 'label', 'title' => 'Setelah Video', 'parent_id' => $section->id, 'completion_mode' => 'manual',
        ])->assertRedirect($manage);
        $next = LearningActivity::where('title', 'Setelah Video')->sole();
        $embedAnchor = 'href="#aktivitas-'.$embed->id.'"';
        $startEmbed = route('participant.learning.video.start', [$training, $embed]);
        $finishEmbed = route('participant.learning.complete', [$training, $embed]);

        $this->actingAs($learner)->get($room)->assertOk()
            ->assertSee('Tandai Baca Instruksi selesai')->assertDontSee($embedAnchor, false)->assertDontSee('data-learning-embed');
        $this->postJson($startEmbed, ['duration' => 10])->assertForbidden();
        $this->post(route('participant.learning.manual', [$training, $next]))->assertForbidden();
        $this->post(route('participant.learning.manual', [$training, $instructions]))->assertRedirect();
        $this->assertFalse((bool) $instructions->progress()->sole()->automatic_checked);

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
        $this->get($createPage)->assertOk()->assertSee('Tambah Bagian atau Aktivitas')->assertSee('learningVideoUrl')
            ->assertSee('data-learning-types="file image"  hidden', false)->assertDontSee('MP4 dapat diunggah');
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
    }
}
