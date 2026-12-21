<?php
namespace App\Http\Controllers;

use App\Models\Training;
use App\Models\TrainingForumRead;
use App\Models\TrainingMessage;
use App\Models\User;
use App\Services\NotificationCenter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class TrainingForumController extends Controller
{
    public function index(Training $training)
    {
        $this->authorizeAccess($training);
        $this->markRead($training);
        $user = Auth::user();
        $backUrl = match ($user->role) {
            'participant' => $training->learning_published ? route('participant.learning.room', $training) : route('participant.training.show', $training),
            'pengajar' => route('pengajar.schedule'),
            'superadmin', 'admin_bidang', 'penyelenggara_pelatihan' => route($training->classroomRoute('manage'), $training),
            default => route('dashboard'),
        };
        return view('forum.index', compact('training', 'backUrl'));
    }

    public function unread(Training $training, NotificationCenter $notifications)
    {
        $this->authorizeAccess($training);
        return response()->json(['unread' => $notifications->unreadCountForTraining(Auth::user(), $training)]);
    }

    public function messages(Request $request, Training $training)
    {
        $this->authorizeAccess($training);
        $afterId = max(0, $request->integer('after_id'));
        $query = TrainingMessage::with(['user:id,name,role', 'mentions:training_message_id,user_id,name'])->where('training_id', $training->id);
        $messages = $afterId
            ? $query->where('id', '>', $afterId)->orderBy('id')->limit(100)->get()
            : $query->latest('id')->limit(100)->get()->sortBy('id')->values();
        if ($messages->isNotEmpty()) $this->markRead($training, $messages->max('id'));
        return response()->json($messages->map(fn ($message) => $this->payload($message, $training)));
    }

    public function members(Request $request, Training $training)
    {
        $this->authorizeAccess($training);
        $data = $request->validate(['q' => 'nullable|string|max:100']);
        $search = trim($data['q'] ?? '');
        $members = $this->forumMembers($training)->whereKeyNot(Auth::id())
            ->when($search !== '', fn ($query) => $query->where('users.name', 'like', '%'.$search.'%'))
            ->orderBy('users.name')->orderBy('users.id')->limit(15)->get(['users.id', 'users.name']);

        return response()->json($members->map(fn ($member) => ['id' => $member->id, 'name' => $member->name]));
    }

    private function forumMembers(Training $training)
    {
        $participants = $training->participants()->where(fn ($query) => $query->where('registration_status', 'approved')->orWhereNull('registration_status'));
        $legacyIds = (clone $participants)->whereNull('user_id')->whereNotNull('nip_nik')->where('nip_nik', '!=', '')->select('nip_nik');
        return User::query()->where(function ($query) use ($training, $participants, $legacyIds) {
            $query->whereIn('users.id', (clone $participants)->whereNotNull('user_id')->select('user_id'))
                ->orWhereIn('users.nip_nik', clone $legacyIds)
                ->orWhere(fn ($legacy) => $legacy->where(fn ($identity) => $identity->whereNull('users.nip_nik')->orWhere('users.nip_nik', ''))
                    ->whereIn('users.username', clone $legacyIds))
                ->orWhereIn('users.id', $training->schedules()->whereNotNull('pengajar_id')->select('pengajar_id'))
                ->orWhere(fn ($admin) => $admin->withRoles(['superadmin'])->where(fn ($involved) => $involved
                    ->where('users.id', $training->created_by)
                    ->orWhereIn('users.id', $training->messages()->select('user_id'))
                    ->orWhereIn('users.id', TrainingForumRead::where('training_id', $training->id)->select('user_id'))));
            if ($training->learning_organizer_id && $training->isPublicProgram()) {
                $query->orWhere(fn ($manager) => $manager->withRoles(['penyelenggara_pelatihan'])->where('learning_organizer_id', $training->learning_organizer_id));
            } elseif (filled($training->bidang)) {
                $query->orWhere(fn ($manager) => $manager->withRoleInBidang('admin_bidang', $training->bidang));
            }
        });
    }

    public function store(Request $request, Training $training)
    {
        $this->authorizeAccess($training);
        $data = $request->validate([
            'message' => 'required|string|max:2000',
            'mentions' => ['sometimes', 'array', 'max:20'],
            'mentions.*' => ['required', 'integer', 'distinct', Rule::notIn([Auth::id()])],
        ]);
        $message = DB::transaction(function () use ($training, $data) {
            $locked = Training::lockForUpdate()->findOrFail($training->id);
            $this->authorizeAccess($locked);
            $ids = $data['mentions'] ?? [];
            $mentions = $ids ? $this->forumMembers($locked)->whereKey($ids)->whereKeyNot(Auth::id())->get(['users.id', 'users.name']) : collect();
            if ($mentions->count() !== count($ids) || $mentions->contains(fn ($member) => !str_contains($data['message'], '@'.$member->name))) {
                throw ValidationException::withMessages(['mentions' => 'Pilih anggota forum yang akan disebut. Anda tidak dapat menyebut akun sendiri.']);
            }
            $message = TrainingMessage::create([
                'training_id' => $training->id,
                'user_id' => Auth::id(),
                'message' => trim($data['message']),
            ]);
            if ($mentions->isNotEmpty()) {
                $message->mentions()->createMany($mentions->map(fn ($member) => ['user_id' => $member->id, 'name' => $member->name])->all());
            }
            return $message->load(['user:id,name,role', 'mentions:training_message_id,user_id,name']);
        });
        $this->markRead($training, $message->id);
        return response()->json($this->payload($message, $training), 201);
    }

    public function destroy(Training $training, TrainingMessage $message)
    {
        $this->authorizeAccess($training);
        abort_unless((int) $message->training_id === (int) $training->id, 404);
        abort_unless((int) $message->user_id === (int) Auth::id() || $this->canModerate($training), 403);
        $message->delete();
        return response()->json(['message' => 'Pesan dihapus.']);
    }

    private function authorizeAccess(Training $training): void
    {
        abort_unless(Training::whereKey($training->id)->forumAccessibleTo(Auth::user())->exists(), 403, 'Forum pelatihan tidak tersedia.');
    }

    private function canModerate(Training $training): bool
    {
        return Auth::user()->canManageTraining($training);
    }

    private function markRead(Training $training, ?int $messageId = null): void
    {
        $messageId ??= (int) TrainingMessage::where('training_id', $training->id)->max('id');
        if (!$messageId) return;
        TrainingForumRead::insertOrIgnore([
            'training_id' => $training->id, 'user_id' => Auth::id(), 'last_read_message_id' => $messageId,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        TrainingForumRead::where('training_id', $training->id)->where('user_id', Auth::id())
            ->where(fn ($query) => $query->whereNull('last_read_message_id')->orWhere('last_read_message_id', '<', $messageId))
            ->update(['last_read_message_id' => $messageId, 'updated_at' => now()]);
    }

    private function payload(TrainingMessage $message, Training $training): array
    {
        return [
            'id' => $message->id,
            'name' => $message->user->name,
            'role' => str_replace('_', ' ', $message->user->role),
            'message' => $message->message,
            'mentions' => $message->mentions->map(fn ($mention) => ['user_id' => $mention->user_id, 'name' => $mention->name])->values(),
            'time' => $message->created_at->timezone('Asia/Jakarta')->format('d M Y, H:i'),
            'mine' => (int) $message->user_id === (int) Auth::id(),
            'can_delete' => (int) $message->user_id === (int) Auth::id() || $this->canModerate($training),
        ];
    }
}
