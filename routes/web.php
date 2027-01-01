<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\UserController;
use App\Http\Controllers\TrainingController;
use App\Http\Controllers\AttendanceController;
use App\Http\Controllers\ComplaintController;
use App\Http\Controllers\EvaluationLevel1Controller;
use App\Http\Controllers\EvaluationLevel2Controller;
use App\Http\Controllers\EvaluationLevel12ReportController;
use App\Http\Controllers\EvaluationLevel34Controller;
use App\Http\Controllers\MonitoringController;
use App\Http\Controllers\MonitoringIndicatorController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\InternalAiAssistantController;
use App\Http\Controllers\LoginHelpSettingController;
use App\Http\Controllers\InternshipController;
use App\Http\Controllers\PublicInternshipController;
use App\Http\Controllers\InternshipDashboardController;
use App\Http\Controllers\QuestionController;
use App\Http\Controllers\FollowUpController; 
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\PostEvalControlController;
use Illuminate\Support\Facades\Auth;
use App\Http\Controllers\DocumentController;
use App\Http\Controllers\ParticipantController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\SearchController;
use App\Http\Controllers\AlumniController;
use App\Http\Controllers\PengajarSetupController; // <-- TAMBAHAN CONTROLLER PENGAJAR
use App\Http\Controllers\PengajarController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\TrainingForumController;
use App\Http\Controllers\AssetController;
use App\Http\Controllers\AssetLoanRequestController;
use App\Http\Controllers\AssetRentalController;
use App\Http\Controllers\ElectronicSignatureController;
use App\Http\Controllers\CertificationController;
use App\Http\Controllers\CooperationRecordController;
use App\Http\Controllers\FinanceController;
use App\Http\Controllers\TrainingCertificateController;
use App\Http\Controllers\TrainingActivityReportController;
use App\Http\Controllers\TrainingIdentityCardController;
use App\Http\Controllers\PublicCertificationBiodataController;
use App\Http\Controllers\PublicCertificationSpeakerController;
use App\Http\Controllers\PublicCertificationCertificateController;
use App\Http\Controllers\AgendaController;
use App\Http\Controllers\PublicDailyScheduleController;
use App\Http\Controllers\PartnerSubmissionController;
use App\Http\Controllers\ActivityAttendanceController;
use App\Http\Controllers\PublicActivityAttendanceController;
use App\Http\Controllers\GuestBookController;
use App\Http\Controllers\QualityManagementController;
use App\Http\Controllers\WorkforceMasterController;
use App\Http\Controllers\DailyReportController;
use App\Http\Controllers\DailyReportManagementController;
use App\Http\Controllers\PublicGuestBookController;
use App\Http\Controllers\HotlineController;

/*
|--------------------------------------------------------------------------
| PUBLIC ROUTES (Akses Tanpa Login - Untuk Peserta, Narasumber, Atasan)
|--------------------------------------------------------------------------
*/

/*
|--------------------------------------------------------------------------
| 1. PUBLIC ROUTES (Tanpa Login)
|--------------------------------------------------------------------------
*/
// HOTLINE (Widget & Tracking)
Route::get('hotline/availability', [HotlineController::class, 'availability'])->name('hotline.availability');
Route::post('hotline', [HotlineController::class, 
'store'])->middleware('throttle:10,1')->name('hotline.store');
Route::get('hotline/success/{ticket_number}', [HotlineController::class, 'success'])->name('hotline.success');
Route::get('hotline/tracking/{token}', [HotlineController::class, 'tracking'])->where('token', '[a-f0-9]{64}')->name('hotline.tracking');
Route::get('hotline/tracking/{token}/messages', [HotlineController::class, 'messages'])->where('token', '[a-f0-9]{64}')->middleware('throttle:60,1')->name('hotline.tracking.messages');
Route::post('hotline/tracking/{token}', [HotlineController::class, 'replyTracking'])->where('token', '[a-f0-9]{64}')->middleware('throttle:10,1')->name('hotline.tracking.reply');

// LANDING PAGE (Satu-satunya rute untuk '/')
Route::get('penyelenggara/{slug}', [\App\Http\Controllers\LearningOrganizerController::class, 'portal'])
    ->where('slug', '[a-z0-9-]+')->name('organizer.portal');
Route::get('/', [App\Http\Controllers\LandingController::class, 'index'])->name('landing');
Route::get('/katalog/{platform}', [App\Http\Controllers\LandingController::class, 'catalog'])
    ->whereIn('platform', ['sistapraja', 'mytalenta-jabar'])->name('public.training.catalog');
Route::get('/pelatihan/{training}/ringkasan', [App\Http\Controllers\TrainingOverviewController::class, 'show'])->whereNumber('training')->name('public.training.overview');
Route::prefix('pengetahuan')->name('public.wiscoverse.')->controller(\App\Http\Controllers\WiscoverseController::class)->group(function () {
    Route::get('/', 'publicCatalog')->name('index');
    Route::get('{knowledge}', 'publicShow')->whereNumber('knowledge')->name('show');
    Route::get('{knowledge}/thumbnail', 'thumbnail')->whereNumber('knowledge')->name('thumbnail');
    Route::get('{knowledge}/rangkuman/gambar/{imageKey}', 'summaryImage')->whereNumber('knowledge')->whereUuid('imageKey')->name('summary-image');
    Route::get('{knowledge}/file/{file}', 'download')->whereNumber(['knowledge','file'])->name('download');
    Route::get('{knowledge}/preview/{file}', 'preview')->whereNumber(['knowledge','file'])->name('preview');
});
Route::get('kuis-akhir/{quiz:public_token}', [EvaluationLevel2Controller::class, 'publicQuiz'])
    ->whereUuid('quiz')->name('public.final-quiz.show');
Route::post('kuis-akhir/{quiz:public_token}/verifikasi', [EvaluationLevel2Controller::class, 'verifyPublicQuiz'])
    ->whereUuid('quiz')->middleware('throttle:20,1,final-quiz-verify')->name('public.final-quiz.verify');
Route::post('kuis-akhir/{quiz:public_token}/konfirmasi', [EvaluationLevel2Controller::class, 'confirmPublicParticipant'])
    ->whereUuid('quiz')->name('public.final-quiz.confirm');
Route::post('kuis-akhir/{quiz:public_token}/jawaban', [EvaluationLevel2Controller::class, 'submitPublicQuiz'])
    ->whereUuid('quiz')->middleware('throttle:60,1,final-quiz-submit')->name('public.final-quiz.submit');
Route::prefix('bantuan-pengaduan')->name('complaints.guest.')->controller(ComplaintController::class)->group(function () {
    Route::get('/', 'guestCreate')->name('create');
    Route::post('/', 'guestStore')->middleware('throttle:5,1,complaint-guest-send')->name('store');
    Route::get('lacak', 'track')->name('track');
    Route::get('ketersediaan', 'availability')->middleware('throttle:30,1,complaint-guest-presence')->name('availability');
    Route::post('lacak', 'lookup')->middleware('throttle:10,1,complaint-guest-lookup')->name('lookup');
    Route::get('tiket/{token}', 'guestShow')->where('token', '[a-f0-9]{48}')->middleware('throttle:30,1,complaint-guest-view')->name('show');
    Route::get('tiket/{token}/pembaruan', 'guestUpdates')->where('token', '[a-f0-9]{48}')->middleware('throttle:30,1,complaint-guest-poll')->name('updates');
    Route::post('tiket/{token}', 'guestReply')->where('token', '[a-f0-9]{48}')->middleware('throttle:10,1,complaint-guest-reply')->name('reply');
    Route::get('tiket/{token}/lampiran/{message}', 'guestDownload')->where('token', '[a-f0-9]{48}')->whereNumber('message')->middleware('throttle:60,1,complaint-guest-file')->name('attachment');
});
Route::get('jadwalharian/{token?}', [PublicDailyScheduleController::class, 'index'])->where('token', '[a-f0-9]{64}')->name('public.daily-schedule');
Route::get('reservasi-fasilitas', [AssetRentalController::class, 'catalog'])->name('public.asset-rentals.index');
Route::post('reservasi-fasilitas/lacak', [AssetRentalController::class, 'lookup'])->middleware('throttle:10,1')->name('public.asset-rentals.lookup');
Route::get('reservasi-fasilitas/{asset}', [AssetRentalController::class, 'show'])->name('public.asset-rentals.show');
Route::post('reservasi-fasilitas/{asset}', [AssetRentalController::class, 'store'])->middleware('throttle:5,1')->name('public.asset-rentals.store');
Route::get('reservasi/status/{token}/kwitansi', [AssetRentalController::class, 'receipt'])->name('public.asset-rentals.receipt');
Route::get('reservasi/status/{token}', [AssetRentalController::class, 'status'])->name('public.asset-rentals.status');
Route::post('reservasi/status/{token}/pembayaran', [AssetRentalController::class, 'uploadPayment'])->middleware('throttle:5,1')->name('public.asset-rentals.payment');

Route::get('buku-tamu/publik/{token}', [PublicGuestBookController::class, 'show'])->name('guest-book.public.show');
Route::post('buku-tamu/publik/{token}', [PublicGuestBookController::class, 'store'])->middleware('throttle:10,1')->name('guest-book.public.store');
Route::get('buku-tamu/publik/{token}/selesai/{code}', [PublicGuestBookController::class, 'success'])->name('guest-book.public.success');
Route::get('presensi-kegiatan/publik/{token}', [PublicActivityAttendanceController::class, 'show'])->middleware('throttle:60,1')->name('activity-attendance.public.show');
Route::post('presensi-kegiatan/publik/{token}', [PublicActivityAttendanceController::class, 'store'])->middleware('throttle:10,1')->name('activity-attendance.public.store');
Route::get('presensi-kegiatan/publik/{token}/selesai/{responseToken}', [PublicActivityAttendanceController::class, 'success'])->middleware('throttle:30,1')->name('activity-attendance.public.success');
// Search Global (Hanya hasil, aksi di dalam auth)
Route::get('/search', [SearchController::class, 'index'])->name('global.search');

// Google Auth
Route::get('auth/google', [App\Http\Controllers\Auth\LoginController::class, 'redirectToGoogle'])->name('auth.google');
Route::get('auth/google/callback', [App\Http\Controllers\Auth\LoginController::class, 'handleGoogleCallback'])->name('auth.google.callback');

// Document Share
Route::get('share/folder/{token}/file/{file}/excel', [DocumentController::class, 'previewSharedExcel'])->name('documents.public.excel');
Route::get('share/folder/{token}/file/{file}/preview', [DocumentController::class, 'previewSharedFile'])->name('documents.public.file');
Route::get('share/folder/{token}/file/{file}/download', [DocumentController::class, 'downloadSharedFile'])->name('documents.public.download');
Route::get('share/folder/{token}', [DocumentController::class, 'share'])->name('documents.public');
Route::post('share/folder/{token}/upload', [DocumentController::class, 'uploadSharedFiles'])
    ->middleware('throttle:12,1')->name('documents.public.upload');
// Tambahan Document Action (Download/View File)
Route::get('/documents/file/{id}/view', [DocumentController::class, 'viewFile'])->name('documents.file.view');
Route::get('/documents/file/{id}/download', [DocumentController::class, 'downloadFile'])->name('documents.file.download');

// Absensi Publik
Route::get('absen/{schedule_id}', [AttendanceController::class, 'publicShow'])->name('public.attendance.show');
Route::get('absen/harian/{training_id}/{date}', [AttendanceController::class, 'publicShowDaily'])->name('public.attendance.daily');
Route::post('absen/harian/{training_id}/{date}', [AttendanceController::class, 'publicStoreDaily'])->name('public.attendance.store_daily');

// Evaluasi Level 1 Publik
Route::get('evaluasi-l1/form/{training_id}', [EvaluationLevel1Controller::class, 'publicForm'])->name('public.evall1.form');
Route::post('evaluasi-l1/store/{training_id}', [EvaluationLevel1Controller::class, 'publicStore'])->name('public.evall1.store');

// Evaluasi Level 3 & 4 Publik
Route::get('evaluasi-dampak/gateway/{training_id}', [EvaluationLevel34Controller::class, 'publicGateway'])->name('public.l34.gateway');
Route::get('evaluasi-dampak/form/{training_id}/{role}', [EvaluationLevel34Controller::class, 'publicForm'])->name('public.l34.form');
Route::post('evaluasi-dampak/store/{training_id}/{role}', [EvaluationLevel34Controller::class, 'publicStore'])->name('public.l34.store');

/*
|--------------------------------------------------------------------------
| 2. AUTHENTICATION SYSTEM
|--------------------------------------------------------------------------
*/
Route::get('magang/daftar/{token}', [PublicInternshipController::class, 'register'])->name('internships.public.register');
Route::post('magang/daftar/{token}', [PublicInternshipController::class, 'store'])->middleware('throttle:10,1')->name('internships.public.store');

Auth::routes();
// Pencarian alamat untuk form pendaftaran publik (belum login).
Route::get('pendaftaran/pencarian-alamat', [ProfileController::class, 'searchAddress'])->middleware('throttle:10,1')->name('register.address-search');
Route::get('sertifikasi/biodata/{token}', [PublicCertificationBiodataController::class, 'index'])->name('certifications.public');
Route::post('sertifikasi/biodata/{token}', [PublicCertificationBiodataController::class, 'verify'])->name('certifications.public.verify');
Route::get('sertifikasi/biodata/{token}/{participantToken}', [PublicCertificationBiodataController::class, 'form'])->name('certifications.public.form');
Route::post('sertifikasi/biodata/{token}/{participantToken}', [PublicCertificationBiodataController::class, 'submit'])->name('certifications.public.submit');
Route::get('sertifikasi/narasumber/{token}', [PublicCertificationSpeakerController::class, 'form'])->middleware('throttle:30,1')->name('certifications.speakers.public');
Route::post('sertifikasi/narasumber/{token}', [PublicCertificationSpeakerController::class, 'submit'])->middleware('throttle:10,1')->name('certifications.speakers.public.submit');
Route::get('verifikasi-sertifikat-program/{token}', [TrainingCertificateController::class, 'verifyProgramCertificate'])
    ->whereUuid('token')->middleware('throttle:30,1')->name('program-certificates.verify');
Route::get('sertifikasi/sertifikat/{token}', [PublicCertificationCertificateController::class, 'index'])->middleware('throttle:30,1')->name('certifications.certificates.public');
Route::post('sertifikasi/sertifikat/{token}', [PublicCertificationCertificateController::class, 'verify'])->middleware('throttle:20,1')->name('certifications.certificates.public.verify');
Route::get('sertifikasi/sertifikat/{token}/{participantToken}', [PublicCertificationCertificateController::class, 'form'])->middleware('throttle:30,1')->name('certifications.certificates.public.form');
Route::post('sertifikasi/sertifikat/{token}/{participantToken}', [PublicCertificationCertificateController::class, 'submit'])->middleware('throttle:10,1')->name('certifications.certificates.public.submit');

Route::get('/logout', function() {
    Auth::logout();
    request()->session()->invalidate();
    request()->session()->regenerateToken();
    return redirect('/')->with('success', 'Anda telah berhasil keluar.');
});

Route::get('verifikasi-tte/{token}/unduh', [ElectronicSignatureController::class, 'verifyDownload'])
    ->middleware('throttle:30,1')->name('electronic-signatures.verify.download');
Route::get('verifikasi-tte/{token}', [ElectronicSignatureController::class, 'verify'])
    ->middleware('throttle:30,1')->name('electronic-signatures.verify');

Route::middleware(['auth'])->group(function () {
    Route::prefix('wiscoverse')->name('wiscoverse.')->controller(\App\Http\Controllers\WiscoverseController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('buat', 'form')->name('create');
        Route::get('pengguna', 'people')->middleware('throttle:60,1')->name('people');
        Route::post('/', 'save')->name('store');
        Route::post('kategori', 'category')->name('category.store');
        Route::patch('kategori/{category}', 'category')->name('category.update');
        Route::delete('kategori/{category}', 'category')->name('category.destroy');
        Route::get('{knowledge}/edit', 'form')->whereNumber('knowledge')->name('edit');
        Route::get('{knowledge}', 'show')->whereNumber('knowledge')->name('show');
        Route::patch('{knowledge}', 'save')->whereNumber('knowledge')->name('update');
        Route::delete('{knowledge}', 'destroy')->whereNumber('knowledge')->name('destroy');
        Route::post('{knowledge}/kirim', 'submit')->whereNumber('knowledge')->name('submit');
        Route::post('{knowledge}/review', 'review')->whereNumber('knowledge')->name('review');
        Route::post('{knowledge}/simpan', 'favorite')->whereNumber('knowledge')->name('favorite');
        Route::get('{knowledge}/thumbnail', 'thumbnail')->whereNumber('knowledge')->name('thumbnail');
        Route::get('{knowledge}/rangkuman/gambar/{imageKey}', 'summaryImage')->whereNumber('knowledge')->whereUuid('imageKey')->name('summary-image');
        Route::get('{knowledge}/file/{file}', 'download')->whereNumber(['knowledge','file'])->name('download');
        Route::get('{knowledge}/preview/{file}', 'preview')->whereNumber(['knowledge','file'])->name('preview');
    });
    Route::prefix('wiscoverse/feed')->name('wiscoverse.feed.')->controller(\App\Http\Controllers\WiscoverseFeedController::class)->group(function () {
        Route::get('buat', 'create')->name('create');
        Route::post('/', 'store')->middleware('throttle:15,1')->name('store');
        Route::get('{post}/foto', 'photo')->name('photo');
        Route::get('{post}/gambar/{imageKey}', 'inlineImage')->whereNumber('post')->whereUuid('imageKey')->name('inline-image');
        Route::get('{post}', 'show')->whereNumber('post')->name('show');
        Route::post('{post}/reaksi/{reaction}', 'react')->middleware('throttle:60,1')->name('react');
        Route::get('{post}/komentar', 'comments')->whereNumber('post')->middleware('throttle:60,1')->name('comments');
        Route::post('{post}/komentar', 'comment')->middleware('throttle:30,1')->name('comment');
        Route::post('komentar/{comment}/suka', 'likeComment')->whereNumber('comment')->middleware('throttle:60,1')->name('comment.like');
        Route::delete('komentar/{comment}', 'deleteComment')->name('comment.destroy');
        Route::delete('{post}', 'destroy')->name('destroy');
    });
    Route::prefix('pengaduan')->name('complaints.')->controller(ComplaintController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('buat', 'create')->name('create');
        Route::post('/', 'store')->middleware('throttle:10,1,complaint-send')->name('store');
        Route::get('ketersediaan', 'availability')->middleware('throttle:30,1,complaint-presence')->name('availability');
        Route::get('balasan-baru', 'unreadReplies')->middleware('throttle:30,1,complaint-unread')->name('unread-replies');
        Route::post('kehadiran-admin', 'heartbeat')->middleware('throttle:30,1,complaint-heartbeat')->name('heartbeat');
        Route::get('masuk', 'index')->name('inbox');
        Route::get('masuk/ekspor', 'export')->name('export');
        Route::resource('masuk/kategori', \App\Http\Controllers\ComplaintCategoryController::class)
            ->only(['index', 'store', 'update', 'destroy'])->names('categories')->parameters(['kategori' => 'category']);
        Route::get('{ticket}', 'show')->whereNumber('ticket')->name('show');
        Route::get('{ticket}/pembaruan', 'updates')->whereNumber('ticket')->middleware('throttle:30,1,complaint-poll')->name('updates');
        Route::post('{ticket}/balas', 'reply')->whereNumber('ticket')->middleware('throttle:30,1,complaint-reply')->name('reply');
        Route::patch('{ticket}/teruskan', 'forward')->whereNumber('ticket')->name('forward');
        Route::patch('{ticket}/selesai', 'resolve')->whereNumber('ticket')->name('resolve');
        Route::delete('{ticket}', 'destroy')->whereNumber('ticket')->name('destroy');
        Route::get('{ticket}/lampiran/{message}', 'download')->whereNumber(['ticket', 'message'])->name('attachment');
    });
    Route::post('akses-peran', [\App\Http\Controllers\UserRoleController::class, 'switch'])->name('roles.switch');
    Route::get('laporan-harian', [DailyReportController::class, 'index'])->name('daily-reports.index');
    Route::get('laporan-harian/buat', [DailyReportController::class, 'edit'])->name('daily-reports.create');
    Route::get('laporan-harian/pdf-bulanan', [DailyReportController::class, 'monthlyPdf'])->name('daily-reports.monthly-pdf');
    Route::get('laporan-harian/{report}/edit', [DailyReportController::class, 'edit'])->name('daily-reports.edit');
    Route::post('laporan-harian', [DailyReportController::class, 'store'])->name('daily-reports.store');
    Route::get('laporan-harian/{report}', [DailyReportController::class, 'show'])->name('daily-reports.show');
    Route::get('monitoring-laporan-harian', [DailyReportManagementController::class, 'reports'])->name('daily-report-management.reports');
    Route::get('monitoring-laporan-harian/{month}/zip', [DailyReportManagementController::class, 'monthlyZip'])->where('month', '\\d{4}-\\d{2}')->name('daily-report-management.monthly-zip');
    Route::get('monitoring-laporan-harian/{month}', [DailyReportManagementController::class, 'month'])->where('month', '\\d{4}-\\d{2}')->name('daily-report-management.month');
    Route::get('kelola-pppk-pw', [DailyReportManagementController::class, 'index'])->name('daily-report-management.index');
    Route::post('kelola-pppk-pw/kasubag', [DailyReportManagementController::class, 'assignSupervisor'])->name('daily-report-management.assign-supervisor');
    Route::patch('kelola-pppk-pw/{assignment}/kasubag', [DailyReportManagementController::class, 'updateSupervisor'])->name('daily-report-management.supervisor');
    Route::get('kelola-pppk-pw/template', [DailyReportManagementController::class, 'template'])->name('daily-report-management.template');
    Route::post('kelola-pppk-pw/import', [DailyReportManagementController::class, 'import'])->name('daily-report-management.import');
    Route::get('pengaturan/master-kepegawaian', [WorkforceMasterController::class, 'index'])->name('workforce-masters.index');
    Route::post('pengaturan/kabupaten-kota', [WorkforceMasterController::class, 'storeMunicipality'])->name('workforce-masters.municipalities.store');
    Route::put('pengaturan/kabupaten-kota/{municipality}', [WorkforceMasterController::class, 'updateMunicipality'])->name('workforce-masters.municipalities.update');
    Route::post('pengaturan/instansi', [WorkforceMasterController::class, 'storeInstitution'])->name('workforce-masters.institutions.store');
    Route::get('pengaturan/instansi-template', [WorkforceMasterController::class, 'institutionTemplate'])->name('workforce-masters.institutions.template');
    Route::post('pengaturan/instansi-import', [WorkforceMasterController::class, 'importInstitutions'])->name('workforce-masters.institutions.import');
    Route::put('pengaturan/instansi/{institution}', [WorkforceMasterController::class, 'updateInstitution'])->name('workforce-masters.institutions.update');
    Route::delete('pengaturan/instansi/{institution}', [WorkforceMasterController::class, 'destroyInstitution'])->name('workforce-masters.institutions.destroy');
    Route::get('pengaturan/instansi/{institution}/unit', [WorkforceMasterController::class, 'indexUnits'])->name('workforce-masters.units.index');
    Route::post('pengaturan/unit-instansi/{parent}/subunit', [WorkforceMasterController::class, 'storeSubunit'])->name('workforce-masters.units.subunit.store');
    Route::post('pengaturan/instansi/{institution}/unit', [WorkforceMasterController::class, 'storeUnit'])->name('workforce-masters.units.store');
    Route::put('pengaturan/unit-instansi/{unit}', [WorkforceMasterController::class, 'updateUnit'])->name('workforce-masters.units.update');
    Route::delete('pengaturan/unit-instansi/{unit}', [WorkforceMasterController::class, 'destroyUnit'])->name('workforce-masters.units.destroy');
    Route::post('pengaturan/instansi-eksternal/{kind}', [WorkforceMasterController::class, 'storeExternalOption'])->name('workforce-masters.external.store');
    Route::put('pengaturan/instansi-eksternal/{option}', [WorkforceMasterController::class, 'updateExternalOption'])->name('workforce-masters.external.update');
    Route::delete('pengaturan/instansi-eksternal/{option}', [WorkforceMasterController::class, 'destroyExternalOption'])->name('workforce-masters.external.destroy');
    Route::post('pengaturan/status-kepegawaian', [WorkforceMasterController::class, 'storeStatus'])->name('workforce-masters.statuses.store');
    Route::put('pengaturan/status-kepegawaian/{status}', [WorkforceMasterController::class, 'updateStatus'])->name('workforce-masters.statuses.update');
    Route::delete('pengaturan/status-kepegawaian/{status}', [WorkforceMasterController::class, 'destroyStatus'])->name('workforce-masters.statuses.destroy');
    Route::get('tanda-tangan-elektronik', [ElectronicSignatureController::class, 'index'])->name('electronic-signatures.index');
    Route::get('tanda-tangan-elektronik/akun', [ElectronicSignatureController::class, 'accounts'])->name('electronic-signatures.accounts');
    Route::get('tanda-tangan-elektronik/akun/pilihan-user', [ElectronicSignatureController::class, 'accountCandidates'])->name('electronic-signatures.accounts.candidates');
    Route::post('tanda-tangan-elektronik/akun/dari-user', [ElectronicSignatureController::class, 'attachAccount'])->name('electronic-signatures.accounts.attach');
    Route::post('tanda-tangan-elektronik/akun', [ElectronicSignatureController::class, 'storeAccount'])->name('electronic-signatures.accounts.store');
    Route::patch('tanda-tangan-elektronik/akun/{user}/nik', [ElectronicSignatureController::class, 'updateAccountNik'])->name('electronic-signatures.accounts.nik');
    Route::put('tanda-tangan-elektronik/akun/{user}/password', [ElectronicSignatureController::class, 'updateAccountPassword'])->name('electronic-signatures.accounts.password');
    Route::delete('tanda-tangan-elektronik/akun/{user}', [ElectronicSignatureController::class, 'destroyAccount'])->name('electronic-signatures.accounts.destroy');
    Route::get('tanda-tangan-elektronik/integral', fn (\Illuminate\Http\Request $request) => app(ElectronicSignatureController::class)->category($request, 'training_certificates'))->name('electronic-signatures.integral');
    Route::get('tanda-tangan-elektronik/jct', fn (\Illuminate\Http\Request $request) => app(ElectronicSignatureController::class)->category($request, 'jct_certificates'))->name('electronic-signatures.jct');
    Route::get('tanda-tangan-elektronik/dokumen-lain', fn (\Illuminate\Http\Request $request) => app(ElectronicSignatureController::class)->category($request, 'other_documents'))->name('electronic-signatures.documents');
    Route::get('tanda-tangan-elektronik/integral/create', [ElectronicSignatureController::class, 'createIntegral'])->name('electronic-signatures.integral.create');
    Route::post('tanda-tangan-elektronik/integral', [ElectronicSignatureController::class, 'storeIntegral'])->name('electronic-signatures.integral.store');
    Route::get('tanda-tangan-elektronik/jct/create', [ElectronicSignatureController::class, 'createJct'])->name('electronic-signatures.jct.create');
    Route::post('tanda-tangan-elektronik/jct', [ElectronicSignatureController::class, 'storeJct'])->name('electronic-signatures.jct.store');
    Route::post('tanda-tangan-elektronik/jct/download-info', [ElectronicSignatureController::class, 'jctDownloadInfo'])->name('electronic-signatures.jct.download-info');
    Route::post('tanda-tangan-elektronik/jct/download', [ElectronicSignatureController::class, 'jctDownloadSingle'])->name('electronic-signatures.jct.download');
    Route::get('tanda-tangan-elektronik/dokumen-lain/create', [ElectronicSignatureController::class, 'createDocuments'])->name('electronic-signatures.documents.create');
    Route::post('tanda-tangan-elektronik/dokumen-lain', [ElectronicSignatureController::class, 'storeDocuments'])->name('electronic-signatures.documents.store');
    Route::get('tanda-tangan-elektronik/create', [ElectronicSignatureController::class, 'create'])->name('electronic-signatures.create');
    Route::post('tanda-tangan-elektronik', [ElectronicSignatureController::class, 'store'])->name('electronic-signatures.store');
    Route::get('tanda-tangan-elektronik/{electronicSignature}/download-zip', [ElectronicSignatureController::class, 'downloadZip'])->name('electronic-signatures.download-zip');
    Route::post('tanda-tangan-elektronik/documents/{document}/retry-jct', [ElectronicSignatureController::class, 'retryJctSync'])->middleware('throttle:10,1')->name('electronic-signatures.jct.retry');
    Route::get('tanda-tangan-elektronik/{electronicSignature}', [ElectronicSignatureController::class, 'show'])->name('electronic-signatures.show');
    Route::delete('tanda-tangan-elektronik/{electronicSignature}', [ElectronicSignatureController::class, 'destroyRequest'])->name('electronic-signatures.destroy');
    Route::post('tanda-tangan-elektronik/actions/{action}/sign', [ElectronicSignatureController::class, 'sign'])->middleware('throttle:5,1')->name('electronic-signatures.sign');
    Route::get('tanda-tangan-elektronik/documents/{document}/download', [ElectronicSignatureController::class, 'download'])->name('electronic-signatures.download');
    Route::get('certifications/template', [CertificationController::class, 'template'])->name('certifications.template');
    Route::get('certifications/export', [CertificationController::class, 'export'])->name('certifications.export');
    Route::post('certifications/types', [CertificationController::class, 'storeType'])->name('certifications.types.store');
    Route::delete('certifications/types/{type}', [CertificationController::class, 'destroyType'])->name('certifications.types.destroy');
    Route::get('certifications', [CertificationController::class, 'index'])->name('certifications.index');
    Route::post('certifications', [CertificationController::class, 'storeEvent'])->name('certifications.store');
    Route::put('certifications/{event}', [CertificationController::class, 'updateEvent'])->name('certifications.update');
    Route::delete('certifications/{event}', [CertificationController::class, 'destroyEvent'])->name('certifications.destroy');
    Route::get('certifications/{event}', [CertificationController::class, 'show'])->name('certifications.show');
    Route::post('certifications/{event}/participants/import', [CertificationController::class, 'import'])->name('certifications.import');
    Route::put('certifications/{event}/participants/pass-all', [CertificationController::class, 'passAllParticipants'])->name('certifications.participants.pass-all');
    Route::delete('certifications/{event}/participants', [CertificationController::class, 'destroyAllParticipants'])->name('certifications.participants.destroy-all');
    Route::delete('certification-participants/{participant}', [CertificationController::class, 'destroyParticipant'])->name('certifications.participants.destroy');
    Route::post('certifications/{event}/minutes', [CertificationController::class, 'uploadMinutes'])->name('certifications.minutes');
    Route::put('certification-participants/{participant}/result', [CertificationController::class, 'updateResult'])->name('certifications.participants.result');
    Route::get('certifications/{event}/dokumen/{file}', [CertificationController::class, 'downloadDocument'])->name('certifications.documents.download');
    Route::get('kerja-sama', [CooperationRecordController::class, 'index'])->name('cooperations.index');
    Route::get('kerja-sama-export', [CooperationRecordController::class, 'export'])->name('cooperations.export');
    Route::post('kerja-sama', [CooperationRecordController::class, 'store'])->name('cooperations.store');
    Route::put('kerja-sama/{cooperation}', [CooperationRecordController::class, 'update'])->name('cooperations.update');
    Route::get('kerja-sama/{cooperation}/download', [CooperationRecordController::class, 'download'])->name('cooperations.download');
    Route::delete('kerja-sama/{cooperation}', [CooperationRecordController::class, 'destroy'])->name('cooperations.destroy');
    Route::get('manajemen-mutu', [QualityManagementController::class, 'index'])->name('quality-management.index');
    Route::get('manajemen-mutu/{training}', [QualityManagementController::class, 'show'])->name('quality-management.show');
    Route::post('manajemen-mutu/{training}/dokumen/{key}', [QualityManagementController::class, 'upload'])->name('quality-management.upload');
    Route::patch('manajemen-mutu/{training}/dokumen/{key}/status', [QualityManagementController::class, 'updateRequirement'])->name('quality-management.requirement');
    Route::get('manajemen-mutu/{training}/dokumen/{record}/lihat', [QualityManagementController::class, 'view'])->name('quality-management.view');
    Route::get('manajemen-mutu/{training}/dokumen/{record}/unduh', [QualityManagementController::class, 'download'])->name('quality-management.download');
    Route::get('keuangan', [FinanceController::class, 'index'])->name('finance.index');
    Route::get('keuangan/export', [FinanceController::class, 'export'])->name('finance.export');
    Route::post('keuangan/anggaran', [FinanceController::class, 'storeBudget'])->name('finance.budget.store');
    Route::put('keuangan/anggaran/{budget}', [FinanceController::class, 'updateBudget'])->name('finance.budget.update');
    Route::delete('keuangan/anggaran/{budget}', [FinanceController::class, 'destroyBudget'])->name('finance.budget.destroy');
    Route::post('keuangan/transaksi', [FinanceController::class, 'storeTransaction'])->name('finance.transactions.store');
    Route::post('keuangan/gu', [FinanceController::class, 'storeGu'])->name('finance.gu.store');
    Route::delete('keuangan/gu/{gu}', [FinanceController::class, 'destroyGu'])->name('finance.gu.destroy');
    Route::post('keuangan/pengajar/{schedule}', [FinanceController::class, 'storeTeacherPayment'])->name('finance.teacher.store');
    Route::delete('keuangan/transaksi/{transaction}', [FinanceController::class, 'destroyTransaction'])->name('finance.transactions.destroy');
    Route::post('keuangan/realisasi-langsung', [FinanceController::class, 'storeDirectRealization'])->name('finance.realize.direct');
    Route::put('keuangan/transaksi/{transaction}/realisasi', [FinanceController::class, 'realizeTransaction'])->name('finance.realize');
    Route::put('keuangan/transaksi/{transaction}/status', [FinanceController::class, 'updateStatus'])->name('finance.status');
    Route::get('keuangan/transaksi/{transaction}/bukti', [FinanceController::class, 'downloadEvidence'])->name('finance.evidence');
    Route::get('assets/dashboard', [AssetController::class, 'dashboard'])->name('assets.dashboard');
    Route::get('assets/reservasi', [AssetRentalController::class, 'adminIndex'])->name('asset-rentals.admin.index');
    Route::put('assets/reservasi/pengaturan', [AssetRentalController::class, 'updateSettings'])->name('asset-rentals.settings.update');
    Route::put('assets/reservasi/{reservation}', [AssetRentalController::class, 'review'])->name('asset-rentals.admin.review');
    Route::delete('assets/reservasi/{reservation}', [AssetRentalController::class, 'destroy'])->name('asset-rentals.admin.destroy');
    Route::get('assets/reservasi/{reservation}/bukti', [AssetRentalController::class, 'paymentProof'])->name('asset-rentals.admin.payment-proof');
    Route::get('assets/monitoring', [AssetController::class, 'monitoring'])->name('assets.monitoring');
    Route::get('assets/persetujuan', [AssetLoanRequestController::class, 'index'])->name('asset-loans.index');
    Route::get('assets/persetujuan/{loan}/surat', [AssetLoanRequestController::class, 'document'])->name('asset-loans.document');
    Route::put('assets/persetujuan/{loan}', [AssetLoanRequestController::class, 'review'])->name('asset-loans.review');
    Route::get('monitoring/jadwal-harian', [AssetController::class, 'dailySchedule'])->name('daily-schedule.index');
    // Jangan gunakan URI tepat /assets karena bertabrakan dengan folder public/assets.
    Route::get('assets/kelola', [AssetController::class, 'index'])->name('assets.index');
    Route::post('assets/kelola', [AssetController::class, 'store'])->name('assets.store');
    Route::put('assets/{asset}', [AssetController::class, 'update'])->name('assets.update');
    Route::delete('assets/{asset}', [AssetController::class, 'destroy'])->name('assets.destroy');
    Route::get('buku-tamu', [GuestBookController::class, 'index'])->name('guest-book.index');
    Route::post('buku-tamu/lokasi', [GuestBookController::class, 'storeLocation'])->name('guest-book.locations.store');
    Route::put('buku-tamu/lokasi/{location}/status', [GuestBookController::class, 'toggleLocation'])->name('guest-book.locations.toggle');
    Route::get('buku-tamu/lokasi/{location}/qr', [GuestBookController::class, 'qr'])->name('guest-book.qr');
    Route::put('buku-tamu/kunjungan/{visit}/bidang', [GuestBookController::class, 'updateTargetBidang'])->name('guest-book.target-bidang');
    Route::put('buku-tamu/kunjungan/{visit}/keluar', [GuestBookController::class, 'checkout'])->name('guest-book.checkout');
    Route::get('buku-tamu/export/excel', [GuestBookController::class, 'exportExcel'])->name('guest-book.export.excel');
    Route::get('buku-tamu/export/pdf', [GuestBookController::class, 'exportPdf'])->name('guest-book.export.pdf');
    Route::get('buku-tamu/pengaturan/akun', [GuestBookController::class, 'accounts'])->name('guest-book.accounts');
    Route::post('buku-tamu/pengaturan/akun', [GuestBookController::class, 'storeAccount'])->name('guest-book.accounts.store');
    Route::put('buku-tamu/pengaturan/akun/{user}/password', [GuestBookController::class, 'resetAccount'])->name('guest-book.accounts.reset');    Route::get('presensi-kegiatan', [ActivityAttendanceController::class, 'index'])->name('activity-attendance.index');
    Route::get('presensi-kegiatan/create', [ActivityAttendanceController::class, 'create'])->name('activity-attendance.create');
    Route::post('presensi-kegiatan', [ActivityAttendanceController::class, 'store'])->name('activity-attendance.store');
    Route::post('presensi-kegiatan/{activityAttendance}/duplicate', [ActivityAttendanceController::class, 'duplicate'])->name('activity-attendance.duplicate');
    Route::get('presensi-kegiatan/{activityAttendance}/qr-code', [ActivityAttendanceController::class, 'qrCode'])->name('activity-attendance.qr');
    Route::get('presensi-kegiatan/{activityAttendance}/export-excel', [ActivityAttendanceController::class, 'exportExcel'])->name('activity-attendance.export.excel');
    Route::get('presensi-kegiatan/{activityAttendance}/export-pdf', [ActivityAttendanceController::class, 'exportPdf'])->name('activity-attendance.export.pdf');
    Route::get('presensi-kegiatan/{activityAttendance}/attachments', [ActivityAttendanceController::class, 'downloadAttachments'])->name('activity-attendance.attachments');
    Route::get('presensi-kegiatan/{activityAttendance}/edit', [ActivityAttendanceController::class, 'edit'])->name('activity-attendance.edit');
    Route::put('presensi-kegiatan/{activityAttendance}', [ActivityAttendanceController::class, 'update'])->name('activity-attendance.update');
    Route::delete('presensi-kegiatan/{activityAttendance}', [ActivityAttendanceController::class, 'destroy'])->name('activity-attendance.destroy');
    Route::post('presensi-kegiatan/{activityAttendance}/questions', [ActivityAttendanceController::class, 'storeQuestion'])->name('activity-attendance.questions.store');
    Route::post('presensi-kegiatan/{activityAttendance}/questions/reorder', [ActivityAttendanceController::class, 'reorderQuestions'])->name('activity-attendance.questions.reorder');
    Route::put('presensi-kegiatan/questions/{question}', [ActivityAttendanceController::class, 'updateQuestion'])->name('activity-attendance.questions.update');
    Route::delete('presensi-kegiatan/questions/{question}', [ActivityAttendanceController::class, 'destroyQuestion'])->name('activity-attendance.questions.destroy');
    Route::get('presensi-kegiatan/{activityAttendance}/responses', [ActivityAttendanceController::class, 'responses'])->name('activity-attendance.responses');
    Route::get('presensi-kegiatan/responses/{response}', [ActivityAttendanceController::class, 'response'])->name('activity-attendance.responses.show');
    Route::get('presensi-kegiatan/answers/{answer}/download', [ActivityAttendanceController::class, 'download'])->name('activity-attendance.answers.download');
    Route::get('agendas', [AgendaController::class, 'index'])->name('agendas.index');
    Route::get('agendas/create', [AgendaController::class, 'create'])->name('agendas.create');
    Route::get('agendas-availability', [AgendaController::class, 'availability'])->name('agendas.availability');
    Route::post('agendas', [AgendaController::class, 'store'])->name('agendas.store');
    Route::get('agendas/{agenda}/edit', [AgendaController::class, 'edit'])->name('agendas.edit');
    Route::put('agendas/{agenda}', [AgendaController::class, 'update'])->name('agendas.update');
    Route::delete('agendas/{agenda}', [AgendaController::class, 'destroy'])->name('agendas.destroy');
    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::get('/notifications/wiscoverse-feed', [NotificationController::class, 'wiscoverseFeedUpdates'])->middleware('throttle:30,1')->name('notifications.wiscoverse-feed');
    Route::get('/notifications/asset-loans/{loan}/{status}', [NotificationController::class, 'openAssetLoan'])->where('status', 'approved|revision|rejected')->name('notifications.asset-loan.open');
    Route::get('/trainings/{training}/forum', [TrainingForumController::class, 'index'])->name('training.forum.index');
    Route::get('/trainings/{training}/forum/messages', [TrainingForumController::class, 'messages'])->name('training.forum.messages');
    Route::get('/trainings/{training}/forum/unread', [TrainingForumController::class, 'unread'])->middleware('throttle:60,1')->name('training.forum.unread');
    Route::get('/trainings/{training}/forum/members', [TrainingForumController::class, 'members'])->middleware('throttle:60,1')->name('training.forum.members');
    Route::post('/trainings/{training}/forum/messages', [TrainingForumController::class, 'store'])->name('training.forum.store');
    Route::delete('/trainings/{training}/forum/messages/{message}', [TrainingForumController::class, 'destroy'])->name('training.forum.destroy');
    
    // --- DASHBOARD ---
    // Portal Mitra dan pengelolaan pengajuan
    Route::get('mitra', [PartnerSubmissionController::class, 'index'])->name('mitra.dashboard');
    Route::get('mitra/pengajuan/create/{type}', [PartnerSubmissionController::class, 'create'])->name('mitra.submissions.create');
    Route::post('mitra/pengajuan', [PartnerSubmissionController::class, 'store'])->name('mitra.submissions.store');
    Route::get('mitra/pengajuan/{submission}', [PartnerSubmissionController::class, 'show'])->name('mitra.submissions.show');
    Route::put('mitra/pengajuan/{submission}', [PartnerSubmissionController::class, 'update'])->name('mitra.submissions.update');
    Route::put('mitra/pengajuan/{submission}/submit', [PartnerSubmissionController::class, 'submit'])->name('mitra.submissions.submit');
    Route::get('mitra/pengajuan/{submission}/comments', [PartnerSubmissionController::class, 'comments'])->name('mitra.submissions.comments');
    Route::post('mitra/pengajuan/{submission}/comments', [PartnerSubmissionController::class, 'comment'])->name('mitra.submissions.comment');
    Route::post('mitra/pengajuan/{submission}/documents', [PartnerSubmissionController::class, 'upload'])->name('mitra.submissions.upload');
    Route::get('mitra/dokumen/{document}/download', [PartnerSubmissionController::class, 'download'])->name('mitra.documents.download');
    Route::get('pengajuan-mitra', [PartnerSubmissionController::class, 'adminIndex'])->name('mitra.admin.index');
    Route::put('pengajuan-mitra/{submission}/finalize', [PartnerSubmissionController::class, 'finalize'])->name('mitra.admin.finalize');
    Route::put('pengajuan-mitra/{submission}/reopen', [PartnerSubmissionController::class, 'reopen'])->name('mitra.admin.reopen');
    Route::delete('pengajuan-mitra/{submission}', [PartnerSubmissionController::class, 'destroy'])->name('mitra.admin.destroy');
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('magang/dashboard', [InternshipDashboardController::class, 'index'])->name('internships.dashboard');
    Route::post('magang/presensi/masuk', [InternshipDashboardController::class, 'checkIn'])->name('internships.attendance.check-in');
    Route::post('magang/presensi/pulang', [InternshipDashboardController::class, 'checkOut'])->name('internships.attendance.check-out');
    Route::post('magang/presensi/ketidakhadiran', [InternshipDashboardController::class, 'absence'])->name('internships.attendance.absence');
    Route::get('magang/sertifikat', [InternshipDashboardController::class, 'downloadCertificate'])->name('internships.certificate.download');
    Route::get('presensi-magang', [InternshipController::class, 'index'])->name('internships.index');
    Route::get('presensi-magang/pengelola/akun', [InternshipController::class, 'managerAccounts'])->name('internships.managers.index');
    Route::post('presensi-magang/pengelola/akun', [InternshipController::class, 'storeManagerAccount'])->name('internships.managers.store');
    Route::put('presensi-magang/pengelola/akun/{user}/password', [InternshipController::class, 'resetManagerPassword'])->name('internships.managers.password');
    Route::delete('presensi-magang/pengelola/akun/{user}', [InternshipController::class, 'destroyManagerAccount'])->name('internships.managers.destroy');
    Route::post('presensi-magang', [InternshipController::class, 'store'])->name('internships.store');
    Route::get('presensi-magang/{program}', [InternshipController::class, 'show'])->name('internships.show');
    Route::get('presensi-magang/{program}/rekap/export', [InternshipController::class, 'exportProgramRecap'])->name('internships.recap.export');
    Route::put('presensi-magang/{program}', [InternshipController::class, 'update'])->name('internships.update');
    Route::put('presensi-magang/peserta/{participant}/approve', [InternshipController::class, 'approve'])->name('internships.participants.approve');
    Route::put('presensi-magang/peserta/{participant}/reject', [InternshipController::class, 'reject'])->name('internships.participants.reject');
    Route::put('presensi-magang/peserta/{participant}', [InternshipController::class, 'updateParticipant'])->name('internships.participants.update');
    Route::put('presensi-magang/peserta/{participant}/password', [InternshipController::class, 'resetParticipantPassword'])->name('internships.participants.password');
    Route::put('presensi-magang/peserta/{participant}/predikat', [InternshipController::class, 'updateParticipantGrade'])->name('internships.participants.grade');
    Route::put('presensi-magang/{program}/sertifikat', [InternshipController::class, 'updateCertificateSettings'])->name('internships.certificates.settings');
    Route::post('presensi-magang/{program}/sertifikat/generate', [InternshipController::class, 'generateCertificates'])->name('internships.certificates.generate');
    Route::post('presensi-magang/{program}/sertifikat/kirim', [InternshipController::class, 'sendReadyCertificates'])->name('internships.certificates.send-ready');
    Route::get('presensi-magang/template-sertifikat/unduh', [InternshipController::class, 'downloadCertificateTemplate'])->name('internships.certificates.template');
    Route::get('presensi-magang/peserta/{participant}/presensi', [InternshipController::class, 'participantAttendance'])->name('internships.participants.attendance');
    Route::post('presensi-magang/peserta/{participant}/absenkan', [InternshipController::class, 'adminMarkPresent'])->name('internships.participants.mark-present');
    Route::get('presensi-magang/peserta/{participant}/presensi/export', [InternshipController::class, 'exportParticipantAttendance'])->name('internships.participants.attendance.export');
    Route::get('presensi-magang/ketidakhadiran/{attendance}/bukti', [InternshipController::class, 'downloadEvidence'])->name('internships.absences.evidence');
    Route::get('/asisten-ai', [InternalAiAssistantController::class, 'index'])->name('ai-assistant.index');
     
    // --- 02. KELOLA USER (Khusus Superadmin) ---
    Route::middleware(['can:superadmin-only'])->group(function () {
        Route::put('users/{user}/roles', [\App\Http\Controllers\UserRoleController::class, 'update'])->name('users.roles.update');
        Route::post('users/rekap-peserta/export', [UserController::class, 'exportParticipantRecap'])->name('users.recap.export');
        Route::get('users/{user}/rekap-peserta/export', [UserController::class, 'exportIndividualParticipantRecap'])->name('users.recap.individual-export');
        Route::resource('users', UserController::class);
        Route::put('users/{user}/reset-password', [UserController::class, 'resetPassword'])->name('users.reset-password');
        Route::put('users/{user}/approve-type', [UserController::class, 'approveUserType'])->name('users.approve-type');
        Route::get('pengaturan/bidang', [\App\Http\Controllers\BidangSettingController::class, 'index'])->name('settings.bidang.index');
        Route::post('pengaturan/bidang', [\App\Http\Controllers\BidangSettingController::class, 'store'])->name('settings.bidang.store');
        Route::put('pengaturan/bidang/{bidang}', [\App\Http\Controllers\BidangSettingController::class, 'update'])->name('settings.bidang.update');
        Route::delete('pengaturan/bidang/{bidang}', [\App\Http\Controllers\BidangSettingController::class, 'destroy'])->name('settings.bidang.destroy');
        Route::get('pengaturan/bantuan-login', [LoginHelpSettingController::class, 'edit'])->name('settings.login-help.edit');
        Route::put('pengaturan/bantuan-login', [LoginHelpSettingController::class, 'update'])->name('settings.login-help.update');
    });

    // --- PENGATURAN PROFIL UMUM ---
    Route::get('profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::get('profile/address-search', [ProfileController::class, 'searchAddress'])->middleware('throttle:10,1')->name('profile.address-search');
    Route::patch('profile/category', [ProfileController::class, 'chooseCategory'])->name('profile.category');
    Route::put('profile/update', [ProfileController::class, 'update'])->name('profile.update');
    Route::put('profile/password', [ProfileController::class, 'updatePassword'])->name('profile.password');

    // =========================================================================
    // --- SETUP PROFIL PENGAJAR (Wajib saat pertama kali Pengajar login) ---
    // =========================================================================
    Route::get('/pengajar/setup-profil', [PengajarSetupController::class, 'index'])->name('pengajar.setup');
    Route::post('/pengajar/setup-profil', [PengajarSetupController::class, 'store'])->name('pengajar.setup.store');

    // --- SETUP PROFIL PESERTA ---
    Route::get('/complete-profile', [ParticipantController::class, 'completeProfile'])->name('participant.profile.complete');
    Route::post('/complete-profile', [ParticipantController::class, 'storeProfile'])->name('participant.profile.store');

    // Rute Menu Jadwal Mengajar (Hanya untuk Pengajar)
    Route::get('/pengajar/jadwal-mengajar', [\App\Http\Controllers\TrainingController::class, 'pengajarSchedules'])->name('pengajar.schedule');
    Route::get('/pengajar', [PengajarController::class, 'index'])->name('pengajar.index');
    Route::controller(\App\Http\Controllers\LearningRoomController::class)
        ->prefix('pengajar/penilaian')->name('pengajar.assessments.')->group(function () {
            Route::get('/', 'teacherAssessments')->name('index');
            Route::get('/{training}/{activity}', 'teacherAssignment')->name('show');
            Route::get('/{training}/{activity}/mini-project/{participant}', 'projectEvaluation')->name('project.edit');
            Route::get('/{training}/{activity}/mini-project/{participant}/laporan', 'previewProjectReport')->name('project.report');
            Route::put('/{training}/{activity}/mini-project/{participant}', 'saveProjectEvaluation')->name('project.update');
            Route::get('/{training}/{activity}/{submission}/berkas', 'previewSubmission')->whereNumber('submission')->name('preview');
            Route::put('/{training}/{activity}/{submission}/nilai', 'gradeAssignment')->whereNumber('submission')->name('grade');
        });
    Route::controller(\App\Http\Controllers\LearningRoomController::class)->prefix('pengajar/coaching')->name('pengajar.coaching.')->group(function () {
        Route::get('/{training}/{activity}', 'coachingReport')->name('report');
        Route::post('/{training}/{activity}/{participant}/{meeting}', 'reviewCoaching')->whereNumber('meeting')->name('review');
        Route::get('/{training}/{activity}/{participant}/{meeting}/bukti', 'coachingEvidence')->whereNumber('meeting')->name('evidence');
    });
    Route::controller(\App\Http\Controllers\PkpLevel2Controller::class)->prefix('pengajar/penilaian-pkp')->name('pengajar.pkp.')->group(function () {
        Route::get('/', 'coachIndex')->name('index');
        Route::get('/{training}/{participant}/{section}', 'scores')->name('scores');
        Route::put('/{training}/{participant}/{section}', 'saveScores')->name('scores.save');
    });
    Route::get('/pengajar/biodata', [PengajarController::class, 'biodata'])->name('pengajar.biodata');
    Route::put('/pengajar/biodata', [PengajarController::class, 'saveBiodata'])->name('pengajar.biodata.save');
    Route::get('/pengajar/pelatihan/{training}', [PengajarController::class, 'manage'])->name('pengajar.manage');
    Route::put('/pengajar/profil', [PengajarController::class, 'updateProfile'])->name('pengajar.profile.update');
    Route::post('/pengajar/pelatihan/{training}/kelengkapan', [PengajarController::class, 'uploadRequirements'])->name('pengajar.requirements.upload');
    Route::post('/pengajar/sesi/{schedule}/dokumen', [PengajarController::class, 'uploadSession'])->name('pengajar.session.upload');

    // --- 03 & 04. KELOLA PELATIHAN ---
    Route::get('trainings/export-summary', [TrainingController::class, 'exportAnnualSummary'])->name('trainings.export-summary');
    Route::get('sistapraja', [TrainingController::class, 'index'])->defaults('program_space', 'sistapraja')->name('sistapraja.index');
    Route::get('my-talenta-jabar', [TrainingController::class, 'index'])->defaults('program_space', 'my-talenta-jabar')->name('my-talenta-jabar.index');
    Route::get('penyelenggara/kelola/dashboard', [\App\Http\Controllers\LearningOrganizerController::class, 'dashboard'])->name('organizer.dashboard');
    Route::get('penyelenggara/kelola/ringkasan', [\App\Http\Controllers\LearningOrganizerController::class, 'exportSummary'])->name('organizer.summary');
    Route::get('penyelenggara/kelola/user', [\App\Http\Controllers\LearningOrganizerController::class, 'participants'])->name('organizer.participants');
    Route::post('penyelenggara/kelola/user/rekap/ekspor', [\App\Http\Controllers\LearningOrganizerController::class, 'exportParticipantRecap'])->name('organizer.participants.recap.export');
    Route::put('penyelenggara/kelola/user/{participant}', [\App\Http\Controllers\LearningOrganizerController::class, 'updateParticipant'])
        ->whereNumber('participant')->name('organizer.participants.update');
    Route::get('kelola-penyelenggara/{organizer}/akun', [\App\Http\Controllers\LearningOrganizerController::class, 'accounts'])->name('learning-organizers.accounts');
    Route::post('kelola-penyelenggara/{organizer}/akun', [\App\Http\Controllers\LearningOrganizerController::class, 'assignAccount'])->name('learning-organizers.accounts.store');
    Route::delete('kelola-penyelenggara/{organizer}/akun/{user}', [\App\Http\Controllers\LearningOrganizerController::class, 'removeAccount'])->name('learning-organizers.accounts.destroy');
    Route::resource('kelola-penyelenggara', \App\Http\Controllers\LearningOrganizerController::class)
        ->parameters(['kelola-penyelenggara' => 'organizer'])
        ->names('learning-organizers')
        ->only(['index', 'store', 'edit', 'update', 'destroy']);
    Route::post('trainings/{training}/duplikat-program', [TrainingController::class, 'duplicateProgram'])->name('trainings.program-duplicate');
    Route::resource('trainings', TrainingController::class);
    Route::get('monitoring-pengajar', [TrainingController::class, 'teacherMonitoring'])->name('teacher-monitoring.index');
    Route::get('monitoring-pengajar/export', [TrainingController::class, 'exportTeacherMonitoring'])->name('teacher-monitoring.export');
    Route::get('trainings/{training}/certificates', [TrainingCertificateController::class, 'index'])->name('training-certificates.index');
    Route::get('trainings/{training}/activity-report', [TrainingActivityReportController::class, 'index'])->name('training-activity-report.index');
    Route::put('trainings/{training}/activity-report', [TrainingActivityReportController::class, 'update'])->name('training-activity-report.update');
    Route::post('trainings/{training}/activity-report/ai-draft', [TrainingActivityReportController::class, 'generateAiDraft'])->name('training-activity-report.ai-draft');
    Route::post('trainings/{training}/activity-report/template', [TrainingActivityReportController::class, 'uploadTemplate'])->name('training-activity-report.template.upload');
    Route::delete('trainings/{training}/activity-report/template', [TrainingActivityReportController::class, 'resetTemplate'])->name('training-activity-report.template.reset');
    Route::get('trainings/{training}/activity-report/template', [TrainingActivityReportController::class, 'downloadTemplate'])->name('training-activity-report.template.download');
    Route::post('trainings/{training}/activity-report/photos', [TrainingActivityReportController::class, 'storePhotos'])->name('training-activity-report.photos.store');
    Route::put('activity-report/photos/{documentation}', [TrainingActivityReportController::class, 'updatePhoto'])->name('training-activity-report.photos.update');
    Route::delete('activity-report/photos/{documentation}', [TrainingActivityReportController::class, 'destroyPhoto'])->name('training-activity-report.photos.destroy');
    Route::get('activity-report/photos/{documentation}', [TrainingActivityReportController::class, 'viewPhoto'])->name('training-activity-report.photos.view');
    Route::post('trainings/{training}/activity-report/generate', [TrainingActivityReportController::class, 'generate'])->name('training-activity-report.generate');
    Route::get('activity-report/versions/{version}/{format}', [TrainingActivityReportController::class, 'downloadVersion'])->name('training-activity-report.versions.download');
    Route::post('trainings/{training}/certificates/setting', [TrainingCertificateController::class, 'storeSetting'])->name('training-certificates.setting');
    Route::get('trainings/{training}/certificates/template', [TrainingCertificateController::class, 'sampleTemplate'])->name('training-certificates.template');
    Route::get('trainings/{training}/certificates/preview', [TrainingCertificateController::class, 'preview'])->name('training-certificates.preview');
    Route::post('trainings/{training}/certificates/generate', [TrainingCertificateController::class, 'generate'])->name('training-certificates.generate');
    Route::post('trainings/{training}/certificates/send-ready', [TrainingCertificateController::class, 'sendReady'])->name('training-certificates.send-ready');
    Route::post('participant-certificates/{certificate}/send', [TrainingCertificateController::class, 'send'])->name('training-certificates.send');
    Route::get('participant-certificates/{certificate}/download', [TrainingCertificateController::class, 'downloadFinal'])->name('participant-certificates.download');
    Route::get('jadwal-pengajar', [TrainingController::class, 'teacherSchedulesGlobal'])->name('teacher-schedules.index');
    Route::get('jadwal-pengajar/export', [TrainingController::class, 'exportTeacherSchedulesGlobal'])->name('teacher-schedules.export');

    // Kelola Dokumen & Folder
    Route::get('documents', [DocumentController::class, 'index'])->name('documents.index');
    Route::get('trainings/{training}/documents', [DocumentController::class, 'trainingFolder'])->name('documents.training');
    Route::post('documents/folder', [DocumentController::class, 'createFolder'])->name('documents.folder.create');
    Route::get('documents/archives', [DocumentController::class, 'archives'])->name('documents.archives');
    Route::put('documents/folder/{folder}/archive', [DocumentController::class, 'archiveFolder'])->name('documents.folder.archive');
    Route::put('documents/folder/{folder}/restore', [DocumentController::class, 'restoreFolder'])->name('documents.folder.restore');
    Route::post('documents/upload', [DocumentController::class, 'uploadFiles'])->name('documents.upload');
    Route::put('documents/folder/{id}/privacy', [DocumentController::class, 'togglePrivacy'])->name('documents.folder.privacy');
    Route::get('documents/share-users/search', [DocumentController::class, 'searchShareUsers'])->name('documents.share-users.search');
    Route::get('documents/folder/{folder}/sharing', [DocumentController::class, 'sharing'])->name('documents.folder.sharing');
    Route::put('documents/folder/{folder}/sharing/link', [DocumentController::class, 'updateShareLink'])->name('documents.folder.sharing.link');
    Route::post('documents/folder/{folder}/sharing', [DocumentController::class, 'shareWithUser'])->name('documents.folder.sharing.store');
    Route::delete('documents/folder/{folder}/sharing/{user}', [DocumentController::class, 'revokeShare'])->name('documents.folder.sharing.destroy');
    Route::get('documents/file/{file}/versions', [DocumentController::class, 'fileVersions'])->name('documents.file.versions');
    Route::get('documents/file-versions/{version}/download', [DocumentController::class, 'downloadVersion'])->name('documents.file-versions.download');
    Route::post('documents/file-versions/{version}/restore', [DocumentController::class, 'restoreVersion'])->name('documents.file-versions.restore');
    Route::delete('documents/file/{id}', [DocumentController::class, 'destroyFile'])->name('documents.file.destroy');
    Route::delete('documents/folder/{id}', [DocumentController::class, 'destroyFolder'])->name('documents.folder.destroy');

    Route::middleware(\App\Http\Middleware\EnsureSuperadmin::class)->group(function () {
    // Kelola Pertanyaan
    Route::get('questions/export', [QuestionController::class, 'exportAll'])->name('questions.export');
    Route::get('questions/download-template', [QuestionController::class, 'downloadTemplate'])->name('questions.template');
    Route::post('questions/import', [QuestionController::class, 'import'])->name('questions.import');
    Route::delete('questions/delete-bundle', [QuestionController::class, 'destroyBundle'])->name('questions.destroy-bundle');
    Route::delete('questions/delete-selected', [QuestionController::class, 'destroySelected'])->name('questions.destroy-selected');
    Route::post('questions/duplicate-bundle', [QuestionController::class, 'duplicateBundle'])->name('questions.duplicate-bundle');
    Route::post('questions/{question}/duplicate', [QuestionController::class, 'duplicateQuestion'])->name('questions.duplicate');
    Route::resource('questions', QuestionController::class);
    Route::get('questions', [QuestionController::class, 'index'])->name('questions.index');
    Route::post('questions', [QuestionController::class, 'store'])->name('questions.store');
    Route::delete('questions/{question}', [QuestionController::class, 'destroy'])->name('questions.destroy');
    Route::put('questions/{question}', [QuestionController::class, 'update'])->name('questions.update');
    
    });

    // Sub-Modul: Import Peserta & Kelola Jadwal
    Route::get('trainings/{id}/export-participants-data', [TrainingController::class, 'exportParticipants'])->name('participants.export_data');
    Route::get('trainings/{id}/export-invitation-l34', [EvaluationLevel34Controller::class, 'exportInvitation'])->name('evall34.export_invitation');
    Route::get('trainings/{id}/export-l34', [EvaluationLevel34Controller::class, 'exportExcel'])->name('evall34.export');
    Route::get('trainings/{id}/export-evaluation', [TrainingController::class, 'exportEvaluation'])->name('trainings.export_evaluation');
    Route::get('trainings/{id}/export-word-l12', [EvaluationLevel12ReportController::class, 'exportWord'])->name('evall12.export_word');
    Route::get('trainings/{id}/evaluasi-l12/dashboard', [EvaluationLevel12ReportController::class, 'dashboard'])->name('evall12.dashboard');
    Route::post('trainings/{id}/evaluasi-l12/dashboard/ai', [EvaluationLevel12ReportController::class, 'generateAiAnalysis'])->name('evall12.dashboard.ai');
    Route::get('trainings/{id}/participants', [TrainingController::class, 'showParticipants'])->name('trainings.participants');
    Route::get('trainings/{id}/manage', [TrainingController::class, 'manage'])->name('trainings.manage');
    Route::get('trainings/{training}/detail-program', [TrainingController::class, 'programDetails'])->name('trainings.program-details');
    Route::get('trainings/{training}/sandi-pendaftaran', [TrainingController::class, 'registrationPassword'])
        ->middleware('throttle:15,1')->name('trainings.registration-password');
    $classroomRoutes = ['learning.' => 'trainings/{training}/ruang-belajar'];
    foreach (array_keys(\App\Models\Training::PROGRAM_SPACES) as $space) {
        $classroomRoutes[$space.'.kelas.'] = $space.'/kelas/{training}';
    }
    foreach ($classroomRoutes as $routePrefix => $urlPrefix) {
        Route::controller(\App\Http\Controllers\LearningRoomController::class)
            ->prefix($urlPrefix)->name($routePrefix)->group(function () {
                Route::get('/', 'manage')->name('manage');
                Route::get('/pratinjau', 'preview')->name('preview');
                Route::post('/pratinjau/reset', 'resetPreview')->name('preview.reset');
                Route::post('/pratinjau/aktivitas/{activity}/selesai', 'completePreview')->name('preview.complete');
                Route::get('/pratinjau/aktivitas/{activity}/berkas', 'previewMaterial')->name('preview.material');
                Route::get('/pratinjau/kuis/{activity}', 'previewQuiz')->name('preview.quiz');
                Route::get('/export-progres/{group}', 'exportProgress')
                    ->whereIn('group', ['perangkat-daerah', 'kabupaten-kota'])->name('progress.export');
                Route::put('/publikasi', 'publish')->name('publish');
                Route::put('/urutan', 'saveSequence')->name('sequence');
                Route::put('/forum', 'saveForumSetting')->name('forum.update');
                Route::put('/susunan', 'reorder')->name('reorder');
                Route::get('/aktivitas/tambah', 'activityEditor')->name('create');
                Route::get('/aktivitas/{activity}/edit', 'activityEditor')->name('edit');
                Route::post('/aktivitas', 'saveActivity')->name('store');
                Route::put('/aktivitas/{activity}', 'saveActivity')->name('update');
                Route::delete('/aktivitas/{activity}', 'deleteActivity')->name('delete');
                Route::get('/aktivitas/{activity}/hasil', 'submissions')->name('submissions');
                Route::get('/coaching/{activity}', 'coachingReport')->name('coaching.report');
                Route::get('/absensi/{activity}', 'attendanceReport')->name('attendance.report');
                Route::get('/absensi/{activity}/export', 'exportAttendance')->name('attendance.export');
                Route::delete('/absensi/{activity}/peserta/{participant}', 'resetAttendance')->name('attendance.reset');
                Route::get('/coaching/{activity}/export', 'exportCoaching')->name('coaching.export');
                Route::get('/coaching/{activity}/{participant}/{meeting}/bukti', 'coachingEvidence')->whereNumber('meeting')->name('coaching.evidence');
                Route::put('/aktivitas/{activity}/hasil/{submission}/reset', 'resetSubmission')->whereNumber('submission')->name('submissions.reset');
                Route::get('/aktivitas/{activity}/hasil/mini-project/{participant}/laporan', 'previewProjectReport')->name('submissions.project.report');
                Route::get('/aktivitas/{activity}/hasil/{submission}', 'downloadSubmission')->whereNumber('submission')->name('submissions.download');
                Route::put('/aktivitas/{activity}/hasil/{submission}/nilai', 'gradeAssignment')->whereNumber('submission')->name('submissions.grade');
                Route::get('/video-interactive/{activity}/pertanyaan', 'videoQuestions')->name('video.questions');
                Route::post('/video-interactive/{activity}/pertanyaan', 'saveVideoQuestion')->name('video.questions.store');
                Route::put('/video-interactive/{activity}/pertanyaan/{time}', 'saveVideoQuestion')->whereNumber('time')->name('video.questions.update');
                Route::delete('/video-interactive/{activity}/pertanyaan/{time}', 'deleteVideoQuestion')->whereNumber('time')->name('video.questions.destroy');
                Route::get('/kuis/{activity}', 'quizSettings')->name('quiz.settings');
                Route::put('/kuis/{activity}', 'saveQuizSettings')->name('quiz.update');
                Route::get('/kuis/{activity}/template', 'template')->name('quiz.template');
                Route::post('/kuis/{activity}/impor', 'import')->name('quiz.import');
                Route::post('/kuis/{activity}/soal', 'saveQuestion')->name('quiz.questions.store');
                Route::put('/kuis/{activity}/soal/{question}', 'saveQuestion')->whereUuid('question')->name('quiz.questions.update');
                Route::delete('/kuis/{activity}/soal/{question}', 'deleteQuestion')->whereUuid('question')->name('quiz.questions.destroy');
            });
    }
    Route::get('trainings/{training}/narasumber', [PengajarController::class, 'trainingSpeakers'])->name('trainings.speakers.index');
    Route::post('trainings/{training}/narasumber/{teacher}/kelengkapan', [PengajarController::class, 'uploadTrainingSpeakerRequirements'])->name('trainings.speakers.upload');
    Route::post('trainings/{training}/narasumber/{teacher}/sesi/{schedule}', [PengajarController::class, 'uploadTrainingSpeakerSession'])->name('trainings.speakers.session.upload');
    Route::get('trainings/{training}/narasumber/{teacher}/kelengkapan', [PengajarController::class, 'downloadTrainingSpeaker'])->name('trainings.speakers.download');
    Route::get('trainings/{training}/narasumber/{teacher}/berkas/{fileKey}', [PengajarController::class, 'downloadTrainingSpeakerFile'])
        ->where('fileKey', '[a-f0-9]{64}')->name('trainings.speakers.file');
    Route::get('trainings/{training}/identity-card', [TrainingIdentityCardController::class, 'settings'])->name('training-id-cards.settings');
    Route::put('trainings/{training}/identity-card', [TrainingIdentityCardController::class, 'updateSettings'])->name('training-id-cards.settings.update');
    Route::get('trainings/{id}/execution-notes', [TrainingController::class, 'executionNotes'])->name('trainings.execution-notes.index');
    Route::put('trainings/{id}/execution-notes/keaktifan/{participantId}', [TrainingController::class, 'saveParticipationScore'])
        ->whereNumber('participantId')->name('trainings.execution-notes.participation');
    Route::post('trainings/{id}/execution-notes', [TrainingController::class, 'storeExecutionNote'])->name('trainings.execution-notes.store');
    Route::put('trainings/{id}/execution-notes/{noteId}', [TrainingController::class, 'updateExecutionNote'])->name('trainings.execution-notes.update');
    Route::delete('trainings/{id}/execution-notes/{noteId}', [TrainingController::class, 'deleteExecutionNote'])->name('trainings.execution-notes.destroy');
    Route::post('trainings/{id}/organizer-documents', [TrainingController::class, 'uploadOrganizerDocument'])->name('trainings.organizer-documents.store');
    Route::post('trainings/{id}/participants/import', [TrainingController::class, 'importParticipants'])->name('participants.import');
    Route::get('trainings/{id}/participants/import-result', [TrainingController::class, 'downloadParticipantImportResult'])->name('participants.import-result');
    Route::put('participants/{id}', [TrainingController::class, 'updateParticipant'])->name('participants.update');
    Route::delete('participants/{id}', [TrainingController::class, 'destroyParticipant'])->name('participants.destroy');
    Route::post('trainings/{id}/participants/manual', [TrainingController::class, 'storeParticipant'])->name('participants.store');
    
    Route::get('trainings/{id}/schedules', [TrainingController::class, 'showSchedules'])->name('trainings.schedules');
    Route::post('trainings/{id}/schedules', [TrainingController::class, 'storeSchedule'])->name('schedules.store');
    Route::put('trainings/{id}/set-lms', [TrainingController::class, 'setLmsLink'])->name('trainings.set_lms');
    Route::put('schedules/{id}', [TrainingController::class, 'updateSchedule'])->name('schedules.update');
    Route::delete('schedules/{id}', [TrainingController::class, 'destroySchedule'])->name('schedules.destroy');
    
    Route::put('participants/{id}/approve', [TrainingController::class, 'approveParticipant'])->name('participants.approve');
    Route::put('trainings/{id}/participants/approve-bulk', [TrainingController::class, 'approveParticipantsBulk'])->name('participants.approve-bulk');
    Route::put('participants/{id}/reject', [TrainingController::class, 'rejectParticipant'])->name('participants.reject');
    Route::get('trainings/{id}/new-code', [TrainingController::class, 'generateNewCode'])->name('trainings.new_code');
    
    Route::get('trainings/{id}/export-word-l34', [EvaluationLevel34Controller::class, 'exportWord'])->name('evall34.export_word');
    Route::post('trainings/{id}/evaluasi-l34/report-signatories', [EvaluationLevel34Controller::class, 'saveReportSignatories'])->name('evall34.report-signatories');
    Route::get('trainings/{id}/schedules/pdf', [TrainingController::class, 'downloadSchedulePdf'])->name('schedules.pdf');
    Route::get('trainings/{id}/evaluasi-l1/progres', [EvaluationLevel1Controller::class, 'showProgres'])->name('evall1.progres');
    Route::controller(\App\Http\Controllers\LevelOneRecapImportController::class)
        ->prefix('trainings/{training}/evaluasi-l1/rekap-lama')->name('evall1.recap-import.')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/pratinjau', 'preview')->name('preview');
            Route::post('/{token}', 'store')->whereUuid('token')->name('store');
            Route::get('/{import}/download', 'download')->whereNumber('import')->name('download');
        });
    Route::put('trainings/{training}/jadwal-evaluasi/{level}', [TrainingController::class, 'updateEvaluationOpeningDate'])
        ->whereIn('level', ['1', '34'])->name('trainings.evaluation-opening-date');
    Route::get('trainings/{id}/evaluasi-l1/rangkuman-penyelenggara', [EvaluationLevel1Controller::class, 'organizerTextSummary'])->name('evall1.organizer-summary');
    Route::put('trainings/{id}/evaluasi-l1/rangkuman-penyelenggara', [EvaluationLevel1Controller::class, 'storeOrganizerTextSummary'])->name('evall1.organizer-summary.store');
    Route::post('trainings/{id}/evaluasi-l1/rangkuman-penyelenggara/ai', [EvaluationLevel1Controller::class, 'generateOrganizerTextSummary'])->name('evall1.organizer-summary.ai');
    Route::get('trainings/{id}/evaluasi-l1/rangkuman-penyelenggara/laporan-tindak-lanjut', [EvaluationLevel1Controller::class, 'downloadOrganizerFollowUp'])->name('evall1.organizer-summary.follow-up');
    Route::delete('trainings/{id}/evaluasi-l1/destroy', [EvaluationLevel1Controller::class, 'destroyForm'])->name('evall1.destroy');
    Route::post('trainings/{id}/evaluasi-l1/create-form', [EvaluationLevel1Controller::class, 'storeForm'])->name('evall1.storeForm');
    Route::delete('evaluasi-l1/form/{id}', [EvaluationLevel1Controller::class, 'destroyForm'])->name('evall1.destroyForm');
    
    Route::get('evaluasi-l1/export/{form_id}', [EvaluationLevel1Controller::class, 'exportExcel'])->name('evall1.export');
    
    // Rute Admin Kehadiran Harian
    Route::get('attendance/detail/{id}/{date}', [AttendanceController::class, 'showDetailDaily'])->name('attendance.detail.daily');
    Route::get('attendance/pdf-harian/{id}/{date}', [AttendanceController::class, 'downloadPdfDaily'])->name('attendance.pdf.daily');
    
    // --- 07. KEHADIRAN (Monitoring Admin) ---
    Route::get('attendance/excel-all/{id}', [AttendanceController::class, 'downloadExcelAll'])->name('attendance.excel.all');
    Route::get('attendance/pdf-all/{id}', [AttendanceController::class, 'downloadPdfAll'])->name('attendance.pdf.all');
    Route::get('attendance', [AttendanceController::class, 'indexAll'])->name('attendance.all');
    Route::get('trainings/{id}/attendance', [AttendanceController::class, 'index'])->name('attendance.index');
    Route::get('attendance/detail/{schedule_id}', [AttendanceController::class, 'showDetail'])->name('attendance.detail');
    Route::get('attendance/pdf/{schedule_id}', [AttendanceController::class, 'downloadPdf'])->name('attendance.pdf');
    Route::put('attendance/set-time/{schedule_id}', [AttendanceController::class, 'setTime'])->name('attendance.set-time');
    Route::put('attendance/set-time-date/{training_id}', [AttendanceController::class, 'setTimeByDate'])->name('attendance.set-time-date');
    Route::middleware(\App\Http\Middleware\EnsureSuperadmin::class)->group(function () {
    Route::get('monitoring-indicators', [MonitoringIndicatorController::class, 'index'])->name('indicators.index');
    Route::get('monitoring-indicators/export', [MonitoringIndicatorController::class, 'export'])->name('indicators.export');
    Route::post('monitoring-indicators', [MonitoringIndicatorController::class, 'store'])->name('indicators.store');
    Route::put('monitoring-indicators/{id}', [MonitoringIndicatorController::class, 'update'])->name('indicators.update');
    Route::delete('monitoring-indicators/{id}', [MonitoringIndicatorController::class, 'destroy'])->name('indicators.destroy');
    Route::post('monitoring-indicators/import', [MonitoringIndicatorController::class, 'import'])->name('indicators.import');
    Route::get('monitoring-indicators/template', [MonitoringIndicatorController::class, 'downloadTemplate'])->name('indicators.template');
    });
    Route::post('monitoring/{id}/store-final', [MonitoringController::class, 'storeFinalSummary'])->name('monitoring.store_final');
    
    // --- 10. MONITORING PENYELENGGARAAN ---
    Route::get('monitoring', [MonitoringController::class, 'index'])->name('monitoring.index');
    Route::get('monitoring/dashboard', [MonitoringController::class, 'dashboard'])->name('monitoring.dashboard');
    Route::get('monitoring/laporan', [MonitoringController::class, 'index'])->name('monitoring.downloads');
    Route::get('monitoring/laporan/{id}', [MonitoringController::class, 'downloadOptions'])->whereNumber('id')->name('monitoring.download-options');
    Route::get('monitoring/{id}/fill', [MonitoringController::class, 'create'])->name('monitoring.fill');
    Route::post('monitoring/{id}/store', [MonitoringController::class, 'store'])->name('monitoring.store');
    
    // Export Monitoring
    Route::get('monitoring/{id}/laporan/pengaturan', [MonitoringController::class, 'reportSettings'])->name('monitoring.report-settings');
    Route::post('monitoring/{id}/laporan/pengaturan', [MonitoringController::class, 'saveReportSettings'])->name('monitoring.report-settings.save');
    Route::get('monitoring/{id}/export-laporan', [MonitoringController::class, 'exportLaporan'])->name('monitoring.export.laporan');
    Route::get('monitoring/{id}/export-tindak-lanjut', [MonitoringController::class, 'exportTindakLanjut'])->name('monitoring.export.tindaklanjut');
    Route::get('monitoring/{id}/export-rekap', [MonitoringController::class, 'exportCeklis'])->name('monitoring.export.rekap');
    Route::get('participants/download-template', [TrainingController::class, 'downloadTemplate'])->name('participants.template');
    Route::get('follow-up', [FollowUpController::class, 'index'])->name('followup.index');
    Route::put('follow-up/{id}/start', [FollowUpController::class, 'start'])->name('followup.start');
    Route::put('follow-up/{id}/resolve', [FollowUpController::class, 'resolve'])->name('followup.resolve');
    Route::put('follow-up/{id}/verify', [FollowUpController::class, 'verify'])->name('followup.verify');

    // Export & Import Jadwal Pelatihan
    Route::get('schedules/download-template', [\App\Http\Controllers\TrainingController::class, 'downloadScheduleTemplate'])->name('schedules.template');
    Route::post('trainings/{id}/schedules/import', [\App\Http\Controllers\TrainingController::class, 'importSchedules'])->name('schedules.import');

    // RUTE RIWAYAT PELATIHAN PENGAJAR
    Route::get('/pengajar/riwayat-pelatihan', [\App\Http\Controllers\TrainingController::class, 'pengajarHistory'])->name('pengajar.history');

    
    // --- EVALUASI KIRKPATRICK (Admin View) ---

    // Level 1: Reaction
    Route::get('control-l34', [PostEvalControlController::class, 'index'])->name('control_l34.index');
    Route::get('evaluasi/l1', [EvaluationLevel1Controller::class, 'indexAll'])->name('evaluasi.l1'); // List Pelatihan L1
    Route::get('trainings/{id}/evaluasi-l1', [EvaluationLevel1Controller::class, 'index'])->name('evall1.index'); // Detail L1
    Route::get('evaluasi-l34/download-template', [EvaluationLevel34Controller::class, 'downloadTemplate'])->name('evall34.template');
    
    // Level 2: Learning
    Route::get('evaluasi/l2', [EvaluationLevel2Controller::class, 'indexAll'])->name('evaluasi.l2'); // List Pelatihan L2
    Route::controller(\App\Http\Controllers\PkpLevel2Controller::class)->prefix('trainings/{training}/evaluasi-l2/pkp')->name('evall2.pkp.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/akademik', 'academic')->name('academic');
        Route::put('/akademik', 'saveAcademic')->name('academic.save');
        Route::get('/peserta/{participant}/koreksi-akademik', 'academicCorrection')->name('academic.correction');
        Route::put('/peserta/{participant}/koreksi-akademik', 'saveAcademicCorrection')->name('academic.correction.save');
        Route::get('/peserta/{participant}/coach', 'assignment')->name('assignment');
        Route::put('/peserta/{participant}/coach', 'saveAssignment')->name('assignment.save');
        Route::get('/peserta/{participant}/nilai/{section}', 'scores')->name('scores');
        Route::put('/peserta/{participant}/nilai/{section}', 'saveScores')->name('scores.save');
        Route::post('/hasil-rapat', 'finalize')->name('finalize');
        Route::post('/hasil-rapat/buka-kembali', 'reopen')->name('reopen');
    });

    Route::controller(EvaluationLevel2Controller::class)->prefix('trainings/{training}/evaluasi-l2')->name('evall2.')->group(function () {
        Route::get('/rekap-teknis', 'redirectTechnicalRecap')->name('technical-recap');
        Route::get('/rekap-teknis/pengaturan', 'technicalRecapSettings')->name('technical-recap.settings');
        Route::put('/rekap-teknis', 'saveTechnicalRecap')->name('technical-recap.save');
        Route::get('/', 'index')->name('index');
        Route::put('/nilai/{participant}', 'correctScore')->name('quiz.score');
        foreach (['quiz' => '', 'pretest' => 'pretest'] as $name => $prefix) {
            Route::prefix($prefix)->name($name.'.')->group(function () {
                Route::put('/kuis', 'settings')->name('settings');
                Route::get('/pengaturan-soal', 'questionSettings')->name('manage');
                Route::post('/token/{participant}/lihat', 'showParticipantToken')->name('token.show');
                Route::post('/token/unduh-semua', 'downloadAllParticipantTokens')->name('tokens.download');
                Route::put('/token/{participant}', 'rotateParticipantToken')->name('token.rotate');
                Route::delete('/pengisian/{participant}/{attempt}', 'resetAttempt')->whereNumber('attempt')->name('attempt.reset');
                Route::get('/soal/template', 'questionTemplate')->name('questions.template');
                Route::post('/soal/impor', 'importQuestions')->name('questions.import');
                Route::post('/soal', 'saveQuestion')->name('questions.store');
                Route::put('/soal/{question}', 'saveQuestion')->whereUuid('question')->name('questions.update');
                Route::delete('/soal/{question}', 'deleteQuestion')->whereUuid('question')->name('questions.destroy');
            });
        }
    });

    // Level 3 & 4: Impact (360)
    Route::get('evaluasi/l34', [EvaluationLevel34Controller::class, 'indexAll'])->name('evaluasi.l34'); // List Pelatihan L34
    Route::get('trainings/{id}/evaluasi-l34/dashboard', [EvaluationLevel34Controller::class, 'dashboard'])->name('evall34.dashboard');
    Route::post('trainings/{id}/evaluasi-l34/dashboard/ai', [EvaluationLevel34Controller::class, 'generateAiAnalysis'])->name('evall34.dashboard.ai');
    Route::get('trainings/{id}/evaluasi-l34', [EvaluationLevel34Controller::class, 'index'])->name('evall34.index'); // Detail L34

    // Kelola Alumni
    Route::get('alumni-statistics/export', [AlumniController::class, 'exportExcel'])->name('alumni.export');
    Route::get('alumni', [AlumniController::class, 'index'])->name('alumni.index');
        

    Route::prefix('participant')->group(function () {
        Route::get('/sistapraja', [ParticipantController::class, 'publicTrainings'])->defaults('program_space', 'sistapraja')->name('participant.sistapraja');
        Route::get('/my-talenta-jabar', [ParticipantController::class, 'publicTrainings'])->defaults('program_space', 'my-talenta-jabar')->name('participant.my-talenta-jabar');
        foreach (array_keys(\App\Models\Training::PROGRAM_SPACES) as $space) {
            Route::get('/'.$space.'/kolaborasi', [ParticipantController::class, 'collaborators'])
                ->defaults('program_space', $space)->name('participant.'.$space.'.collaboration');
            Route::get('/'.$space.'/kolaborasi/{organizerSlug}', [ParticipantController::class, 'publicTrainings'])
                ->where('organizerSlug', '[a-z0-9-]+')->defaults('program_space', $space)
                ->name('participant.'.$space.'.collaboration.trainings');
        }
    });

    // --- 3. RUTE KHUSUS PESERTA (Sudah Login & Role Participant) ---
    Route::middleware(['can:isParticipant'])->prefix('participant')->group(function () {
        Route::get('/dashboard', [ParticipantController::class, 'index'])->name('participant.dashboard');
        Route::get('/trainings', [ParticipantController::class, 'availableTrainings'])->name('participant.trainings');
        Route::get('/pendaftaran-khusus/{training}', [ParticipantController::class, 'specialRegistration'])->name('participant.special-registration');
        Route::post('/pendaftaran-khusus/{training}', [ParticipantController::class, 'enrollByCode'])
            ->middleware('throttle:10,1')->name('participant.special-registration.store');
        Route::get('/pendaftaran-program/{token}', [ParticipantController::class, 'programRegistration'])->whereUuid('token')->name('participant.program-registration');
        Route::post('/pendaftaran-program/{token}', [ParticipantController::class, 'registerForProgram'])->whereUuid('token')
            ->middleware('throttle:10,1')->name('participant.program-registration.store');
    
        // Detail pelatihan dan kelengkapan peserta
        Route::get('/training/{id}/detail', [ParticipantController::class, 'showTrainingDetail'])->name('participant.training.show');
        Route::controller(\App\Http\Controllers\LearningRoomController::class)
            ->prefix('training/{training}/ruang-belajar')->name('participant.learning.')->group(function () {
                Route::get('/', 'room')->name('room');
                Route::get('/aktivitas/{activity}/berkas', 'material')->name('material');
                Route::post('/aktivitas/{activity}/berkas', 'downloadMaterial')->name('material.download');
                Route::post('/aktivitas/{activity}/selesai', 'complete')->name('complete');
                Route::post('/aktivitas/{activity}/ceklis', 'markManual')->name('manual');
                Route::post('/aktivitas/{activity}/mulai-video', 'startVideo')->name('video.start');
                Route::post('/aktivitas/{activity}/penugasan', 'assignment')->name('assignment');
                Route::post('/coaching/{activity}/{meeting}', 'submitCoaching')->whereNumber('meeting')->name('coaching.submit');
                Route::post('/absensi/{activity}', 'submitAttendance')->name('attendance.submit');
                Route::get('/coaching/{activity}/{participant}/{meeting}/bukti', 'coachingEvidence')->whereNumber('meeting')->name('coaching.evidence');
                Route::get('/kuis/{activity}', 'quiz')->name('quiz');
                Route::post('/kuis/{activity}', 'submitQuiz')->name('quiz.submit');
            });
        Route::get('/training/{training}/ruang-belajar/aktivitas/{activity}/sertifikat/status', [TrainingCertificateController::class, 'programCertificateStatus'])
            ->middleware('throttle:20,1')->name('participant.learning.certificate.status');
        Route::post('/training/{training}/ruang-belajar/aktivitas/{activity}/sertifikat', [TrainingCertificateController::class, 'requestProgramCertificate'])
            ->middleware('throttle:10,1')->name('participant.learning.certificate');
        Route::get('/training/{training}/kuis-akhir', [EvaluationLevel2Controller::class, 'quiz'])->name('participant.final-quiz.show');
        Route::post('/training/{training}/kuis-akhir', [EvaluationLevel2Controller::class, 'submit'])->name('participant.final-quiz.submit');
        Route::get('/training/{training}/pretest', [EvaluationLevel2Controller::class, 'quiz'])->name('participant.pretest.show');
        Route::post('/training/{training}/pretest', [EvaluationLevel2Controller::class, 'submit'])->name('participant.pretest.submit');
        Route::get('/training/{training}/identity-card', [TrainingIdentityCardController::class, 'editor'])->name('participant.identity-card.edit');
        Route::put('/training/{training}/identity-card/photo', [TrainingIdentityCardController::class, 'updatePhoto'])->name('participant.identity-card.photo');
        Route::get('/training/{training}/identity-card/image/{format}', [TrainingIdentityCardController::class, 'image'])->where('format', 'png|jpg')->name('participant.identity-card.image');
        Route::get('/training/{training}/identity-card/pdf', [TrainingIdentityCardController::class, 'pdf'])->name('participant.identity-card.pdf');
        Route::post('/join-training', [ParticipantController::class, 'enrollByCode'])->name('participant.training.join_by_code');
        Route::post('/training/{id}/detail/upload', [ParticipantController::class, 'uploadRequirement'])
            ->name('participant.training.upload');
        
        // Riwayat
        Route::get('/history', [ParticipantController::class, 'myHistory'])->name('participant.history');
    });

    // --- ADUAN SAYA (Daftar tiket milik pengguna yang login) ---
    Route::get('aduan-saya', [ComplaintController::class, 'index'])->name('complaints.mine');
    Route::get('aduan-saya/hotline-lama', [HotlineController::class, 'myTickets'])->name('hotline.my');

});

Route::get('monitoring/publik/{id}', [MonitoringController::class, 'create'])
    ->whereNumber('id')->middleware('throttle:60,1')->name('monitoring.public.fill');
Route::post('monitoring/publik/{id}', [MonitoringController::class, 'store'])
    ->whereNumber('id')->middleware('throttle:10,1')->name('monitoring.public.store');

// Hasil pasca: survei langsung dari Integral, wawancara dan publikasi agregat.
Route::controller(\App\Http\Controllers\PostEvaluationController::class)->group(function () {
    Route::get('isi-proper/{training:proper_uid}', 'properForm')->whereUuid('training')->name('post-evaluation.proper.public');
    Route::post('isi-proper/{training:proper_uid}/verifikasi', 'verifyProper')->whereUuid('training')->middleware('throttle:30,1')->name('post-evaluation.proper.verify');
    Route::post('isi-proper/{training:proper_uid}', 'submitProper')->whereUuid('training')->middleware('throttle:10,1')->name('post-evaluation.proper.store');
    Route::get('hasil-pasca/{token}', 'publicResult')->name('post-evaluation.public');
    Route::get('hasil-pasca/{token}/ekspose', 'publicResult')->name('post-evaluation.public.expose');
    Route::get('hasil-pasca/{token}/pdf', 'publicResult')->name('post-evaluation.public.pdf');
    Route::middleware('auth')->prefix('hasil-evaluasi-pasca')->name('post-evaluation.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('{training}', 'show')->name('show');
        Route::post('{training}/import/pratinjau', [\App\Http\Controllers\PostEvaluationImportController::class, 'preview'])->middleware('throttle:10,1')->name('import.preview');
        Route::post('{training}/import/{import}', [\App\Http\Controllers\PostEvaluationImportController::class, 'store'])->whereUuid('import')->name('import.store');
        Route::post('{training}/tim', 'team')->name('team');
        Route::post('{training}/evaluator', 'createEvaluator')->name('evaluator.store');
        Route::post('{training}/tim-evaluator', 'addEvaluators')->name('evaluator.add');
        Route::post('{training}/pindah-evaluator', 'moveEvaluator')->name('evaluator.move');
        Route::delete('{training}/tim/{team}', 'deleteTeam')->name('teams.delete');
        Route::post('{training}/pembagian', 'assign')->name('assign');
        Route::post('{training}/pembagian-otomatis', 'autoAssign')->name('assign.auto');
        Route::get('{training}/wawancara/{participant}', 'edit')->name('interview');
        Route::put('{training}/wawancara/{participant}', 'save')->name('interview.save');
        Route::get('{training}/bukti/{evidence}', 'evidence')->name('evidence');
        Route::post('{training}/publikasi', 'publish')->name('publish');
        Route::get('{training}/ekspose/narasi', 'editNarrative')->name('narrative.edit');
        Route::put('{training}/ekspose/narasi', 'saveNarrative')->name('narrative.update');
        Route::post('{training}/ekspose/ai', 'generateExposeAi')->middleware('throttle:3,1')->name('ai.generate');
        Route::get('{training}/ekspose', 'expose')->name('expose');
        Route::get('{training}/laporan', 'expose')->name('pdf');
    });
});
