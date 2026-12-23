<?php

namespace App\Services;

use App\Models\Attendance;
use App\Models\ComplaintTicket;
use App\Models\EvaluationFormL1;
use App\Models\ElectronicSignatureAction;
use App\Models\EvaluationResultL1;
use App\Models\EvaluationResultL34;
use App\Models\FolderUserPermission;
use App\Models\MonitoringResult;
use App\Models\NotificationRead;
use App\Models\Participant;
use App\Models\PartnerSubmission;
use App\Models\Schedule;
use App\Models\Training;
use App\Models\TrainingForumRead;
use App\Models\TrainingMessage;
use App\Models\User;
use App\Models\AssetBooking;
use App\Models\AssetLoanRequest;
use App\Models\AssetPublicReservation;
use App\Models\AgendaSchedule;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;

class NotificationCenter
{
    public function unreadCountForTraining(User $user, Training $training): int
    {
        if (!$training->forum_enabled) return 0;
        $lastReadId = (int) TrainingForumRead::where('training_id', $training->id)
            ->where('user_id', $user->id)
            ->value('last_read_message_id');

        return TrainingMessage::where('training_id', $training->id)
            ->where('user_id', '!=', $user->id)
            ->where('id', '>', $lastReadId)
            ->count();
    }

    public function forUser(User $user): Collection
    {
        $items = collect();

        if ($user->role === 'participant') {
            $items = $items->merge($this->participantItems($user));
        }
        if ($user->role === 'mitra') {
            $items = $items->merge($this->partnerItems($user));
        }

        if ($user->canAccessNarasumberPortal()) {
            $items = $items->merge($this->teacherItems($user));
        }

        if (in_array($user->role, ['superadmin', 'admin_bidang'], true)) {
            $items = $items->merge($this->adminItems($user));
            $items = $items->merge($this->adminPartnerItems($user));
        }
        if (in_array($user->role, ['superadmin', 'admin_aset', 'admin_bidang'], true)) {
            $items = $items->merge($this->assetLoanItems($user));
            $items = $items->merge($this->assetAgendaItems($user));
            if (in_array($user->role, ['superadmin', 'admin_aset'], true)) { $items = $items->merge($this->assetRentalItems($user)); }
        }

        $items = $items->merge($this->electronicSignatureItems($user));
        $items = $items->merge($this->forumItems($user));
        $items = $items->merge($this->folderShareItems($user));
        $items = $items->merge($this->complaintItems($user));

        $wiscoverse = \App\Models\WiscoverseKnowledge::query()
            ->where(fn ($q) => $q->where(fn ($own) => $own->where('user_id',$user->id)->whereIn('status',['published','revision','rejected']))
                ->orWhere(fn ($pending) => $pending->where('status','pending')->reviewableBy($user)))
            ->with('latestRevision')->latest()->limit(40)->get();
        $read = NotificationRead::where('user_id',$user->id)->where('notification_key','like','wiscoverse-%')->pluck('notification_key')->flip();
        foreach ($wiscoverse as $knowledge) {
            $revision = $knowledge->latestRevision;
            if (!$revision || $read->has('wiscoverse-'.$revision->id)) continue;
            $items->push($this->item('wiscoverse-'.$revision->id, 'Wiscoverse · '.\App\Models\WiscoverseKnowledge::STATUSES[$knowledge->status],
                $knowledge->title, $knowledge->status === 'pending' ? 'warning' : 'info', 'bx-book-open',
                route('wiscoverse.show',$knowledge), 'Buka pengetahuan'));
        }
        $items = $items->merge($this->wiscoverseFeedItems($user));
        $weight = ['danger' => 1, 'warning' => 2, 'info' => 3, 'success' => 4];

        return $items->sortBy(fn ($item) => sprintf(
            '%d-%s-%s',
            $weight[$item['level']] ?? 9,
            $item['due_at'] ?? '9999-12-31 23:59:59',
            $item['title']
        ))->values();
    }

    public function wiscoverseFeedSummary(User $user): array
    {
        $groups = \App\Models\WiscoverseFeedNotification::unreadFor($user)
            ->selectRaw('post_id,type,MAX(id) AS latest_id,COUNT(*) AS unread_count')
            ->groupBy('post_id','type');
        $count = \Illuminate\Support\Facades\DB::query()->fromSub(clone $groups,'feed_notification_groups')->count();
        $latest = $groups->orderByDesc('latest_id')->limit(6)->get();

        return ['count'=>$count,'items'=>$this->feedNotificationItems($latest)];
    }

    public function wiscoverseFeedItems(User $user): Collection
    {
        $groups = \App\Models\WiscoverseFeedNotification::unreadFor($user)
            ->selectRaw('post_id,type,MAX(id) AS latest_id,COUNT(*) AS unread_count')
            ->groupBy('post_id','type')->orderByDesc('latest_id')->get();

        return $this->feedNotificationItems($groups);
    }

    private function feedNotificationItems(Collection $groups): Collection
    {
        $events = \App\Models\WiscoverseFeedNotification::whereKey($groups->pluck('latest_id')->all())
            ->with(['actor:id,name','post:id,title,body'])->get()->keyBy('id');

        return $groups->map(function ($group) use ($events) {
            $event = $events->get($group->latest_id);
            if (!$event || !$event->post) return null;
            $like = $event->type === 'like';
            $name = $event->actor?->name ?? 'Pengguna Integral';
            $title = $event->post->title ?: \Illuminate\Support\Str::limit($event->post->body,70);
            $others = $group->unread_count > 1 ? ' dan '.($group->unread_count-1).' interaksi lainnya' : '';
            $url = route('wiscoverse.index',['tab'=>'feed','post'=>$event->post_id]);
            if (!$like) $url .= '#comments-'.$event->post_id;
            return $this->item('wiscoverse-feed-'.$event->id,
                $like ? 'Feed Anda disukai' : 'Komentar baru pada feed',
                $name.$others.($like ? ' menyukai feed ' : ' mengomentari feed ').$title.'.',
                'success',$like ? 'bx-heart' : 'bx-comment',$url,'Buka feed');
        })->filter()->values();
    }
    public function unreadComplaintReplies(User $user): Collection
    {
        $read = NotificationRead::where('user_id', $user->id)
            ->where('notification_key', 'like', 'complaint-reply-%')->pluck('notification_key')->flip();

        return ComplaintTicket::where('user_id', $user->id)->whereHas('latestStaffMessage')
            ->with('latestStaffMessage')->get()->toBase()
            ->reject(fn ($ticket) => $read->has('complaint-reply-'.$ticket->latestStaffMessage->id))
            ->sortByDesc(fn ($ticket) => $ticket->latestStaffMessage->id)->values();
    }

    private function complaintItems(User $user): Collection
    {
        $items = collect();

        if (in_array($user->role, ComplaintTicket::STAFF_ROLES, true)) {
            $waiting = $this->waitingComplaints($user);
            if ($waiting > 0) {
                $items->push($this->item(
                    'complaint-waiting',
                    'Pengaduan menunggu',
                    $waiting.' tiket pengaduan atau chat baru.',
                    'warning', 'bx-message-rounded-dots', route('complaints.inbox', ['read' => 1]),
                    'Buka kotak masuk'
                ) + ['waiting' => $waiting]);
            }
            $assigned = ComplaintTicket::where('assigned_to', $user->id)->where('status', '!=', 'resolved')
                ->whereIntegerNotInRaw('id', $this->readComplaintIds($user, 'complaint-assigned-'))
                ->with('categoryDefinition')
                ->get()->toBase()->map(fn ($ticket) => $this->item(
                    'complaint-assigned-'.$ticket->id,
                    'Pengaduan diteruskan kepada Anda',
                    $ticket->reference().' · '.$ticket->categoryLabel(),
                    'info', 'bx-message-rounded-dots', route('complaints.show', $ticket),
                    'Buka pengaduan', $ticket->updated_at->format('Y-m-d H:i:s')
                ));
            $items = $items->merge($assigned);
        }

        return $items;
    }

    public function waitingComplaints(User $user): int
    {
        return $this->unreadWaitingComplaints($user)->count();
    }

    public function unreadStaffChatIds(User $user): array
    {
        return $this->unreadStaffChats($user)->pluck('id')->all();
    }

    public function markWaitingComplaintsRead(User $user): void
    {
        $this->unreadWaitingComplaints($user)->select('id')->chunkById(150, function ($tickets) use ($user) {
            $now = now();
            NotificationRead::insertOrIgnore($tickets->map(fn ($ticket) => [
                'user_id' => $user->id,
                'notification_key' => 'complaint-waiting-'.$ticket->id,
                'read_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ])->all());
        });
    }

    public function markStaffComplaintRead(User $user, ComplaintTicket $ticket): void
    {
        $keys = ['complaint-waiting-'.$ticket->id];
        if ((int) $ticket->assigned_to === (int) $user->id) {
            $keys[] = 'complaint-assigned-'.$ticket->id;
        }

        foreach ($keys as $key) {
            NotificationRead::firstOrCreate(['user_id' => $user->id, 'notification_key' => $key], ['read_at' => now()]);
        }
    }

    public function markStaffChatRead(User $user, int $messageId): void
    {
        NotificationRead::firstOrCreate([
            'user_id' => $user->id,
            'notification_key' => 'complaint-chat-message-'.$messageId,
        ], ['read_at' => now()]);
    }

    private function unreadStaffChats(User $user): Collection
    {
        $read = array_fill_keys($this->readComplaintIds($user, 'complaint-chat-message-'), true);

        return ComplaintTicket::staffInbox($user)->whereNotNull('chat_name')->where('status', '!=', 'resolved')
            ->whereHas('messages', fn ($query) => $query->where('from_staff', false), '>=', 2)
            ->with('latestCustomerMessage')->get()->toBase()
            ->reject(fn ($ticket) => isset($read[$ticket->latestCustomerMessage->id]));
    }

    private function unreadWaitingComplaints(User $user): Builder
    {
        return ComplaintTicket::staffInbox($user)->where('status', 'received')
            ->whereIntegerNotInRaw('id', $this->readComplaintIds($user, 'complaint-waiting-'));
    }

    private function readComplaintIds(User $user, string $prefix): array
    {
        return NotificationRead::where('user_id', $user->id)->where('notification_key', 'like', $prefix.'%')
            ->pluck('notification_key')->map(fn ($key) => (int) substr($key, strlen($prefix)))->all();
    }

    private function electronicSignatureItems(User $user): Collection
    {
        $actions = ElectronicSignatureAction::with(['document.request'])
            ->where('status', 'pending')
            ->whereHas('actor', fn ($query) => $query->where('user_id', $user->id))
            ->latest('updated_at')->get();

        return $actions
            ->filter(fn ($action) => $action->document?->request)
            ->groupBy(fn ($action) => $action->document->electronic_signature_request_id)
            ->map(function (Collection $requestActions) {
                $latestAction = $requestActions->sortByDesc('updated_at')->first();
                $signatureRequest = $latestAction->document->request;
                $documentCount = $requestActions->pluck('electronic_signature_document_id')->unique()->count();

                return $this->item(
                    'electronic-signature-request-'.$signatureRequest->id,
                    'Kegiatan menunggu tanda tangan Anda',
                    $signatureRequest->title.' · '.$documentCount.' dokumen siap ditandatangani.',
                    'warning', 'bx-pen', route('electronic-signatures.show', $signatureRequest),
                    'Buka kegiatan', $latestAction->updated_at?->format('Y-m-d H:i:s')
                );
            })->values();
    }

    private function partnerItems(User $user): Collection
    {
        return PartnerSubmission::where('user_id', $user->id)
            ->whereIn('status', ['revision_requested', 'waiting_approval', 'final'])
            ->latest('updated_at')->get()->map(function ($submission) {
                $level = $submission->status === 'revision_requested' ? 'warning' : ($submission->status === 'final' ? 'success' : 'info');
                $title = match ($submission->status) {
                    'revision_requested' => 'Pengajuan Mitra perlu direvisi',
                    'final' => 'Pengajuan Mitra telah final',
                    default => 'Pengajuan menunggu persetujuan final',
                };
                return $this->item('partner-submission-'.$submission->id.'-'.$submission->status, $title, $submission->title.' · '.$submission->status_label.'.', $level, 'bx-link', route('mitra.submissions.show', $submission), 'Buka pengajuan', $submission->updated_at?->format('Y-m-d H:i:s'));
            })->values();
    }

    private function adminPartnerItems(User $user): Collection
    {
        $items = PartnerSubmission::whereIn('status', ['submitted', 'revision_submitted', 'waiting_approval'])
            ->when($user->role !== 'superadmin', fn ($query) => $query->where('target_bidang', $user->bidang))
            ->latest('updated_at')->get();
        if ($items->isEmpty()) return collect();
        return collect([$this->item('partner-admin-'.$user->id, 'Pengajuan Mitra menunggu tindakan', $items->count().' pengajuan perlu diperiksa atau disetujui.', 'warning', 'bx-link', route('mitra.admin.index'), 'Periksa pengajuan', $items->first()->updated_at?->format('Y-m-d H:i:s'))]);
    }
    private function folderShareItems(User $user): Collection
    {
        return FolderUserPermission::with(['folder','sharer'])->where('user_id',$user->id)->whereNull('seen_at')->latest()->get()->filter(fn($permission)=>$permission->folder)->map(function($permission){$role=$permission->permission==='contributor'?'Kontributor':'Pelihat';return $this->item('shared-folder-'.$permission->id,'Folder dibagikan kepada Anda',($permission->sharer?->name?:'Administrator').' membagikan folder '.$permission->folder->name.' sebagai '.$role.'.','info','bx-folder-open',route('documents.index',['folder'=>$permission->folder_id,'bidang'=>$permission->folder->bidang]),'Buka folder',$permission->created_at?->format('Y-m-d H:i:s'));})->values();
    }
    private function participantItems(User $user): Collection
    {
        $items = collect();
        $participants = Participant::with(['training.schedules', 'certificate'])
            ->whereHas('training', fn ($query) => $query->visibleInCatalog())
            ->where(function ($query) {
                $query->where('registration_status', 'approved')
                    ->orWhereNull('registration_status');
            })
            ->where(function ($query) use ($user) {
                $query->where('user_id', $user->id)
                    ->orWhere('nip_nik', $user->nip_nik ?: $user->username);
            })->get();

        $certificateEligiblePrograms = app(LearningCompletion::class)->byParticipant($participants->filter(
            fn ($participant) => $participant->training?->isPublicProgram() && $participant->certificate?->sent_at
        ))->filter(fn ($progress) => $progress['learning_complete'])->keys()->flip();

        foreach ($participants as $participant) {
            $training = $participant->training;
            if (!$training) {
                continue;
            }

            $detailUrl = route('participant.training.show', $training->id);
            $certificate = $participant->certificate;
            if ($certificate?->final_file_path && $certificate->sent_at && !$certificate->downloaded_at
                && (!$training->isPublicProgram() || $certificateEligiblePrograms->has($participant->id))) {
                $items->push($this->item(
                    'certificate-issued-'.$certificate->id.'-'.$certificate->sent_at?->timestamp,
                    'Sertifikat pelatihan telah terbit',
                    $training->nama_pelatihan.' - sertifikat Anda sudah tersedia dan dapat diunduh.',
                    'success',
                    'bx-medal',
                    route('participant-certificates.download', $certificate),
                    'Download sertifikat',
                    $certificate->sent_at?->format('Y-m-d H:i:s')
                ));
            }
            $missingDocuments = collect([
                'Biodata' => $participant->biodata_file_id,
                'Surat tugas' => $participant->surat_tugas_file_id,
                'Pas foto' => $participant->pas_foto_file_id,
            ])->filter(fn ($value) => blank($value))->keys();

            if (!$training->isPublicProgram() && $missingDocuments->isNotEmpty()) {
                $items->push($this->item(
                    'participant-docs-'.$participant->id,
                    'Dokumen peserta belum lengkap',
                    $training->nama_pelatihan.' — '.implode(', ', $missingDocuments->all()).' belum diunggah.',
                    'warning',
                    'bx-folder-open',
                    $detailUrl.'?tab=kelengkapan',
                    'Lengkapi dokumen'
                ));
            }

            $today = now('Asia/Jakarta')->toDateString();
            $todaySchedules = $training->schedules->where('date', $today);
            if ($todaySchedules->isNotEmpty()) {
                $hasAttended = Attendance::where('participant_id', $participant->id)
                    ->whereIn('schedule_id', $todaySchedules->pluck('id'))
                    ->exists();

                if (!$hasAttended) {
                    $setup = $todaySchedules->sortBy('start_time')->first();
                    $items->push($this->item(
                        'attendance-'.$participant->id.'-'.$today,
                        'Presensi hari ini belum diisi',
                        $training->nama_pelatihan.' — presensi tanggal '.Carbon::parse($today)->translatedFormat('d F Y').'.',
                        'danger',
                        'bx-fingerprint',
                        route('public.attendance.daily', [
                            'training_id' => $training->id,
                            'date' => $today,
                            'participant_id' => $participant->id,
                        ]),
                        'Isi presensi',
                        $today.' '.($setup->attendance_close ?: $setup->end_time ?: '23:59:59')
                    ));
                }
            }

            $forms = EvaluationFormL1::with(['training','schedule.pengajar'])->where('training_id', $training->id)->get()->filter(fn ($form) => $form->isOpen());
            $missingL1 = $forms->filter(function ($form) use ($participant) {
                return !EvaluationResultL1::where('training_id', $participant->training_id)
                    ->where('participant_id', $participant->id)
                    ->where('schedule_id', $form->schedule_id)
                    ->exists();
            });

            if ($missingL1->isNotEmpty()) {
                $items->push($this->item(
                    'evaluation-l1-'.$participant->id,
                    'Evaluasi Level 1 belum lengkap',
                    $training->nama_pelatihan.' — '.$missingL1->count().' formulir masih perlu diisi.',
                    'warning',
                    'bx-edit-alt',
                    $detailUrl.'?tab=evaluasi',
                    'Isi evaluasi'
                ));
            }

            $hasL34 = EvaluationResultL34::where('training_id', $training->id)
                ->where('participant_id', $participant->id)
                ->where('evaluator_role', 'mandiri')
                ->exists();
            $postEvaluationAt = $training->tgl_sebar_l34?->copy()->startOfDay();
            $postEvaluationIsDue = $training->isL34Open();
            if ($postEvaluationIsDue && !$hasL34) {
                $items->push($this->item(
                    'evaluation-l34-'.$participant->id,
                    'Evaluasi pascapelatihan belum diisi',
                    $training->nama_pelatihan.' — evaluasi mandiri Level 3 & 4 menunggu jawaban Anda.',
                    'info',
                    'bx-line-chart',
                    route('public.l34.gateway', $training->id),
                    'Isi evaluasi',
                    $postEvaluationAt->format('Y-m-d 00:00:00')
                ));
            }
        }

        return $items;
    }

    private function teacherItems(User $user): Collection
    {
        $items = collect();
        $schedules = Schedule::with(['training', 'pengajarDocuments'])
            ->where('pengajar_id', $user->id)
            ->orderBy('date')
            ->get();

        if ($schedules->isEmpty()) {
            return $items;
        }

        $profile = $user->pengajar;
        $profileFieldsComplete = $profile && collect([
            $profile->npwp, $profile->nomor_rekening, $profile->nama_bank, $profile->nama_rekening,
        ])->every(fn ($value) => filled($value));
        $profileFilesComplete = $profile && collect([
            $profile->cv_path, $profile->sertifikat_path, $profile->surat_tugas_path,
        ])->every(fn ($path) => filled($path) && Storage::disk('public')->exists($path));

        if (!$profileFieldsComplete || !$profileFilesComplete) {
            $training = $schedules->first()->training;
            $items->push($this->item(
                'teacher-profile-'.$user->id,
                'Administrasi pengajar belum lengkap',
                'Lengkapi rekening, NPWP, CV, sertifikat TOT, dan surat tugas pengajar.',
                'warning',
                'bx-id-card',
                route('pengajar.manage', $training),
                'Lengkapi sekarang'
            ));
        }

        foreach ($schedules->groupBy('training_id') as $trainingSchedules) {
            $incomplete = $trainingSchedules->filter(fn ($schedule) =>
                !$schedule->pengajarDocuments || !$schedule->pengajarDocuments->isComplete()
            );
            if ($incomplete->isEmpty()) {
                continue;
            }

            $training = $trainingSchedules->first()->training;
            $items->push($this->item(
                'teacher-sessions-'.$user->id.'-'.$training->id,
                'Dokumen sesi mengajar belum lengkap',
                $training->nama_pelatihan.' — '.$incomplete->count().' sesi belum memiliki bahan ajar, RBPMP/RP, atau bukti mengajar.',
                'warning',
                'bx-book-content',
                route('pengajar.manage', $training),
                'Kelola dokumen',
                optional($incomplete->sortBy('date')->first())->date
            ));
        }

        return $items;
    }

    private function adminItems(User $user): Collection
    {
        $items = collect();
        $trainingScope = Training::query()
            ->when($user->role !== 'superadmin', fn ($query) => $query->where('bidang', $user->bidang));
        $trainingIds = (clone $trainingScope)->pluck('id');

        $pending = Participant::with('training')
            ->whereIn('training_id', $trainingIds)
            ->where('registration_status', 'pending')
            ->get()
            ->groupBy('training_id');
        foreach ($pending as $participants) {
            $training = $participants->first()->training;
            $items->push($this->item(
                'pending-participants-'.$training->id,
                'Pendaftaran peserta menunggu persetujuan',
                $training->nama_pelatihan.' — '.$participants->count().' peserta perlu diperiksa.',
                'warning',
                'bx-user-check',
                route('trainings.participants', $training->id),
                'Periksa peserta'
            ));
        }

        $followUps = MonitoringResult::with('training')
            ->where('answer', 'tidak')
            ->where('workflow_status', '!=', 'verified')
            ->where(function ($query) use ($user, $trainingIds) {
                if ($user->role === 'superadmin') {
                    $query->whereIn('training_id', $trainingIds);
                } else {
                    $query->where('follow_up_target', $user->bidang)
                        ->orWhereIn('training_id', $trainingIds);
                }
            })->get();

        if ($followUps->isNotEmpty()) {
            $overdue = $followUps->filter(fn ($result) => $result->due_date && $result->due_date->isPast())->count();
            $items->push($this->item(
                'monitoring-follow-up-'.$user->id,
                'Rekomendasi monitoring perlu ditindaklanjuti',
                $followUps->count().' rekomendasi aktif'.($overdue ? ', '.$overdue.' melewati tenggat.' : '.'),
                $overdue ? 'danger' : 'warning',
                'bx-task-x',
                route('followup.index'),
                'Buka rekomendasi',
                optional($followUps->sortBy('due_date')->first())->due_date?->format('Y-m-d')
            ));
        }

        $today = now('Asia/Jakarta')->toDateString();
        $todayTrainings = (clone $trainingScope)->with([
            'schedules' => fn ($query) => $query->where('date', $today),
            'participants' => fn ($query) => $query->where('registration_status', 'approved'),
        ])->whereHas('schedules', fn ($query) => $query->where('date', $today))->get();

        foreach ($todayTrainings as $training) {
            $scheduleIds = $training->schedules->pluck('id');
            $attendedCount = Attendance::whereIn('schedule_id', $scheduleIds)
                ->distinct('participant_id')->count('participant_id');
            $missingCount = max(0, $training->participants->count() - $attendedCount);
            if ($missingCount > 0) {
                $items->push($this->item(
                    'admin-attendance-'.$training->id.'-'.$today,
                    'Presensi peserta belum lengkap',
                    $training->nama_pelatihan.' — '.$missingCount.' peserta belum tercatat hadir hari ini.',
                    'info',
                    'bx-calendar-exclamation',
                    route('attendance.index', $training->id),
                    'Pantau presensi'
                ));
            }
        }

        return $items;
    }

    private function item(
        string $id,
        string $title,
        string $message,
        string $level,
        string $icon,
        string $url,
        string $action,
        ?string $dueAt = null
    ): array {
        return [
            'id' => $id,
            'title' => $title,
            'message' => $message,
            'level' => $level,
            'icon' => $icon,
            'url' => $url,
            'action' => $action,
            'due_at' => $dueAt,
            'menu' => $this->menuFor($id),
        ];
    }

    public function menuCounts(Collection $items): Collection
    {
        return $items->pluck('menu')->filter()->countBy();
    }

    private function menuFor(string $id): ?string
    {
        return match (true) {
            str_starts_with($id, 'wiscoverse-feed-') => 'wiscoverse_feed',
            str_starts_with($id, 'wiscoverse-') => 'wiscoverse',
            str_starts_with($id, 'electronic-signature-') => 'electronic_signatures',
            str_starts_with($id, 'asset-rentals-') => 'asset_rentals',
            str_starts_with($id, 'asset-loans-pending-') => 'asset_loans',
            str_starts_with($id, 'asset-usage-upcoming-') => 'asset_monitoring',
            str_starts_with($id, 'agenda-upcoming-') => 'agendas',
            str_starts_with($id, 'partner-') => 'partners',
            str_starts_with($id, 'monitoring-follow-up-') => 'followup',
            str_starts_with($id, 'shared-folder-') => 'documents',
            str_starts_with($id, 'pending-participants-'), str_starts_with($id, 'admin-attendance-'), str_starts_with($id, 'forum-') => 'trainings',
            str_starts_with($id, 'participant-docs-'), str_starts_with($id, 'attendance-'), str_starts_with($id, 'evaluation-'), str_starts_with($id, 'certificate-issued-') => 'participant_trainings',
            str_starts_with($id, 'teacher-') => 'teacher_portal',
            str_starts_with($id, 'ticketing-') => 'ticketing',
            default => null,
        };
    }
    private function forumItems(User $user): Collection
    {
        $unreadTrainings = TrainingMessage::query()
            ->whereIn('training_messages.training_id', Training::forumAccessibleTo($user)->select('id'))
            ->leftJoin('training_forum_reads as reads', fn ($join) => $join->on('reads.training_id', '=', 'training_messages.training_id')->where('reads.user_id', $user->id))
            ->leftJoin('training_message_mentions as mentions', fn ($join) => $join->on('mentions.training_message_id', '=', 'training_messages.id')->where('mentions.user_id', $user->id))
            ->where('training_messages.user_id', '!=', $user->id)
            ->whereRaw('training_messages.id > COALESCE(reads.last_read_message_id, 0)')
            ->selectRaw('training_messages.training_id, COUNT(*) as unread_count, COUNT(mentions.id) as mention_count')
            ->groupBy('training_messages.training_id')->with('training:id,nama_pelatihan')->get();

        return $unreadTrainings->map(function ($row) {
            $training = $row->training;
            $unread = $row->unread_count;

            return $this->item(
                'forum-'.$training->id,
                $row->mention_count ? 'Anda disebut di forum pelatihan' : 'Pesan baru di forum pelatihan',
                $training->nama_pelatihan.' — '.$unread.' pesan belum dibaca.'.($row->mention_count ? ' '.$row->mention_count.' menyebut Anda.' : ''),
                'info',
                'bx-conversation',
                route('training.forum.index', $training),
                'Buka forum'
            );
        })->values();
    }

    private function assetAgendaItems(User $user): Collection
    {
        $items = collect();
        $until = now('Asia/Jakarta')->addDay();

        if (in_array($user->role, ['superadmin', 'admin_aset'], true)) {
            $bookings = AssetBooking::with('asset')
                ->whereBetween('starts_at', [now('Asia/Jakarta'), $until])
                ->orderBy('starts_at')->get();
            if ($bookings->isNotEmpty()) {
                $first = $bookings->first();
                $notificationKey = 'asset-usage-upcoming-'.$user->id.'-'.$first->starts_at->toDateString();
                $alreadyRead = NotificationRead::where('user_id', $user->id)
                    ->where('notification_key', $notificationKey)->exists();
                if (! $alreadyRead) $items->push($this->item(
                    $notificationKey,
                    'Pemakaian aset akan dimulai',
                    $bookings->count().' reservasi dalam 24 jam. Terdekat: '.$first->asset->name.' pukul '.$first->starts_at->format('H:i').'.',
                    'info', 'bx-calendar-check', route('assets.monitoring', ['date' => $first->starts_at->toDateString()]), 'Lihat timeline',
                    $first->starts_at->format('Y-m-d H:i:s')
                ));
            }
        }

        if ($user->role === 'admin_bidang') {
            $schedules = AgendaSchedule::with('agenda')
                ->whereHas('agenda', fn ($query) => $query->where('bidang', $user->bidang))
                ->whereBetween('starts_at', [now('Asia/Jakarta'), $until])
                ->orderBy('starts_at')->get();
            if ($schedules->isNotEmpty()) {
                $first = $schedules->first();
                $items->push($this->item(
                    'agenda-upcoming-'.$user->id,
                    'Agenda bidang akan dimulai',
                    $schedules->count().' jadwal dalam 24 jam. Terdekat: '.$first->agenda->name.' pukul '.$first->starts_at->format('H:i').'.',
                    'info', 'bx-calendar-event', route('agendas.index'), 'Buka agenda',
                    $first->starts_at->format('Y-m-d H:i:s')
                ));
            }
        }
        return $items;
    }

    private function assetLoanItems(User $user): Collection
    {
        $items = collect();
        if (in_array($user->role, ['superadmin', 'admin_aset'], true)) {
            $pending = AssetLoanRequest::where('status', 'pending')->latest('updated_at')->get();
            if ($pending->isNotEmpty()) {
                $items->push($this->item(
                    'asset-loans-pending-'.$user->id,
                    'Peminjaman aset menunggu persetujuan',
                    $pending->count().' pengajuan pelatihan/nonpelatihan perlu diperiksa. Notifikasi akan hilang setelah seluruh pengajuan ditindaklanjuti.',
                    'warning',
                    'bx-check-shield',
                    route('asset-loans.index', ['status' => 'pending']),
                    'Periksa pengajuan',
                    $pending->first()?->updated_at?->format('Y-m-d H:i:s')
                ));
            }
        }

        $loanQuery = AssetLoanRequest::with('requestable')->latest('updated_at');
        if ($user->role === 'superadmin') {
            $loanQuery->whereIn('status', ['approved', 'revision', 'rejected'])
                ->where('updated_at', '>=', now('Asia/Jakarta')->subDays(14));
        } else {
            $loanQuery->where('submitted_by', $user->id);
        }
        $loans = $loanQuery->get();
        $loans->loadMorph('requestable', [
            Schedule::class => ['training'],
            AgendaSchedule::class => ['agenda'],
        ]);

        $readKeys = NotificationRead::where('user_id', $user->id)->where('notification_key', 'like', 'asset-loan-%')->pluck('notification_key');
        $decisionItems = $loans->filter(function ($loan) use ($user) {
            $source = $loan->requestable;
            if (!$source) return false;
            if ($loan->status !== 'approved') return true;

            $end = $source instanceof Schedule
                ? Carbon::parse($source->date.' '.$source->end_time)
                : $source?->ends_at;
            return $end && $end->isFuture();
        })->reject(fn ($loan) => $loan->status !== 'pending' && $readKeys->contains('asset-loan-'.$loan->id.'-'.$loan->status))
        ->map(function ($loan) use ($user) {
            $source = $loan->requestable;
            $isTraining = $source instanceof Schedule;
            $activity = $isTraining ? ($source?->activity ?: 'Sesi pelatihan') : ($source?->title ?: $source?->agenda?->name ?: 'Agenda');
            $field = $isTraining ? ($source?->training?->bidang ?: '-') : ($source?->agenda?->bidang ?: '-');
            $sourceUrl = $isTraining ? route('trainings.schedules', $source->training_id) : route('agendas.edit', $source->agenda_id);
            $url = $loan->status === 'pending'
                ? $sourceUrl
                : route('notifications.asset-loan.open', ['loan' => $loan->id, 'status' => $loan->status]);
            [$title, $message, $level, $action] = match ($loan->status) {
                'pending' => ['Peminjaman aset sedang diperiksa', $activity.' - pengajuan sudah diterima dan menunggu keputusan pengelola aset.', 'info', 'Lihat pengajuan'],
                'approved' => ['Peminjaman aset disetujui', $field.' / '.$activity.' - aset telah disetujui dan resmi terjadwal.', 'success', 'Lihat jadwal'],
                'revision' => ['Peminjaman aset perlu diperbaiki', $field.' / '.$activity.' - '.$loan->review_note, 'warning', $user->role === 'superadmin' ? 'Lihat keputusan' : 'Perbaiki pengajuan'],
                'rejected' => ['Peminjaman aset ditolak', $field.' / '.$activity.' - '.$loan->review_note, 'danger', 'Tinjau pengajuan'],
                default => ['Status peminjaman aset diperbarui', $activity, 'info', 'Lihat pengajuan'],
            };

            $item = $this->item(
                'asset-loan-'.$loan->id.'-'.$loan->status,
                $title,
                $message,
                $level,
                'bx-cube',
                $url,
                $action,
                $loan->updated_at?->format('Y-m-d H:i:s')
            );
            $item['menu'] = $user->role === 'superadmin' ? 'asset_loans' : ($isTraining ? 'trainings' : 'agendas');
            return $item;
        })->values();

        return $items->merge($decisionItems);
    }
    private function assetRentalItems(User $user): Collection
    {
        $pendingQuery = AssetPublicReservation::where('status', 'pending_review');
        $paymentQuery = AssetPublicReservation::where('status', 'payment_uploaded');
        $pending = (clone $pendingQuery)->count();
        $payments = (clone $paymentQuery)->count();
        $latestPending = (clone $pendingQuery)->latest('created_at')->first(['created_at']);
        $latestPayment = (clone $paymentQuery)->latest('payment_uploaded_at')->first(['payment_uploaded_at']);
        $pendingKey = $latestPending ? 'asset-rentals-pending-'.$latestPending->created_at->format('YmdHis') : null;
        $paymentKey = $latestPayment ? 'asset-rentals-payment-'.$latestPayment->payment_uploaded_at?->format('YmdHis') : null;
        $readKeys = NotificationRead::where('user_id', $user->id)->where('notification_key', 'like', 'asset-rentals-%')->pluck('notification_key');
        $items = collect();
        if ($pending && $pendingKey && !$readKeys->contains($pendingKey)) {
            $items->push($this->item($pendingKey, 'Reservasi fasilitas baru', $pending.' pengajuan publik menunggu pemeriksaan jadwal.', 'warning', 'bx-calendar-plus', route('asset-rentals.admin.index', ['status' => 'pending_review']), 'Periksa reservasi'));
        }
        if ($payments && $paymentKey && !$readKeys->contains($paymentKey)) {
            $items->push($this->item($paymentKey, 'Bukti pembayaran reservasi', $payments.' bukti pembayaran menunggu verifikasi.', 'info', 'bx-receipt', route('asset-rentals.admin.index', ['status' => 'payment_uploaded']), 'Verifikasi pembayaran'));
        }
        return $items;
    }
}
