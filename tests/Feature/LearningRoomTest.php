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

    public function test_section_availability_is_optional_and_applies_to_participant_access(): void
    {
        $admin = User::factory()->create(['role' => 'superadmin']);
        $learner = User::factory()->create(['role' => 'participant']);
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
        $this->post($store, ['type' => 'label', 'title' => 'Materi Terjadwal', 'parent_id' => $section->id])
            ->assertSessionHasNoErrors()->assertRedirect($manage);
        $activity = $section->children()->firstOrFail();
        $this->post($store, [
            'type' => 'label', 'title' => 'Materi dengan Batas Akhir', 'parent_id' => $always->id, 'active_until' => '2026-12-10',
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
        $learner = User::factory()->create(['role' => 'participant']);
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

        $this->actingAs($admin)->get($create)->assertOk()->assertSee('value="link"', false);
        $data = ['type' => 'link', 'title' => 'Referensi', 'body' => 'Baca bahan rujukan.'];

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
        LearningActivity::where('type', 'video')->update(['required' => false]);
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
        $learner->update(['institution_municipality_id' => $municipality->id, 'instansi' => 'Dinas Uji']);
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
        $this->assertSame('75%', $rows['Peserta Uji'][6]);
        $this->assertStringEndsWith(' / Video Tambahan', $sheet->getCell('K1')->getValue());
        $this->assertSame('0%', $rows['Peserta Belum Kirim'][6]);
        $this->assertNull($rows['Peserta Belum Kirim'][7]);
        $this->assertMatchesRegularExpression('~^\d{2}/\d{2}/\d{4} \d{2}:\d{2} WIB$~', $rows['Peserta Uji'][7]);
        $gradeRows = collect($grades->toArray(null, true, false))->keyBy(0);
        $this->assertEquals([100, 100, 91, 0], array_slice($gradeRows['Peserta Uji'], 4));
        $this->assertEquals([0, 0, 0, 0], array_slice($gradeRows['Peserta Belum Kirim'], 4));
        $this->assertSame('n', $grades->getCell('G3')->getDataType());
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
        $this->get($createPage)->assertOk()->assertSee('Tambah Bagian atau Aktivitas')->assertSee('learningVideoUrl')->assertDontSee('Wajib untuk penyelesaian kelas')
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
        $this->actingAs($admin)->post($store, ['type' => 'label', 'title' => 'Aktivitas Sesudah Mini Project', 'parent_id' => $section->id])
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
