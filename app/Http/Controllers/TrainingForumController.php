<?php
namespace App\Http\Controllers;

use App\Models\Training;
use App\Models\TrainingForumRead;
use App\Models\TrainingMessage;
use App\Services\NotificationCenter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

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
        $query = TrainingMessage::with('user:id,name,role')->where('training_id', $training->id);
        $messages = $afterId
            ? $query->where('id', '>', $afterId)->orderBy('id')->limit(100)->get()
            : $query->latest('id')->limit(100)->get()->sortBy('id')->values();
        if ($messages->isNotEmpty()) $this->markRead($training, $messages->max('id'));
        return response()->json($messages->map(fn ($message) => $this->payload($message, $training)));
    }

    public function store(Request $request, Training $training)
    {
        $this->authorizeAccess($training);
        $data = $request->validate(['message' => 'required|string|max:2000']);
        $message = DB::transaction(function () use ($training, $data) {
            $locked = Training::lockForUpdate()->findOrFail($training->id);
            $this->authorizeAccess($locked);
            return TrainingMessage::create([
                'training_id' => $training->id,
                'user_id' => Auth::id(),
                'message' => trim($data['message']),
            ])->load('user:id,name,role');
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
            'time' => $message->created_at->timezone('Asia/Jakarta')->format('d M Y, H:i'),
            'mine' => (int) $message->user_id === (int) Auth::id(),
            'can_delete' => (int) $message->user_id === (int) Auth::id() || $this->canModerate($training),
        ];
    }
}
