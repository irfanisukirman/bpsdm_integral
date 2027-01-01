<?php

namespace Tests\Feature;

use App\Models\LearningOrganizer;
use App\Models\Training;
use App\Models\User;
use App\Services\NotificationCenter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LearningForumTest extends TestCase
{
    use RefreshDatabase;

    public function test_mentions_are_limited_to_forum_members_and_notify_the_recipient(): void
    {
        $sender = User::factory()->withCompleteParticipantProfile()->create(['role' => 'participant', 'name' => 'Pengirim Forum', 'nip_nik' => '3273000000000201']);
        $recipient = User::factory()->withCompleteParticipantProfile()->create(['role' => 'participant', 'name' => 'Peserta Tujuan', 'nip_nik' => '3273000000000202']);
        $other = User::factory()->withCompleteParticipantProfile()->create(['role' => 'participant', 'name' => 'Peserta Lain', 'nip_nik' => '3273000000000203']);
        $outsider = User::factory()->withCompleteParticipantProfile()->create(['role' => 'participant', 'name' => 'Peserta Luar', 'nip_nik' => '3273000000000204']);
        $pending = User::factory()->withCompleteParticipantProfile()->create(['role' => 'participant', 'name' => 'Peserta Pending', 'nip_nik' => '3273000000000205']);
        $admin = User::factory()->create(['role' => 'admin_bidang', 'name' => 'Pengelola Forum', 'bidang' => 'Bidang Forum']);
        $training = Training::create([
            'nama_pelatihan' => 'Uji Mention', 'program_space' => 'sistapraja', 'bidang' => $admin->bidang,
            'model' => 'standar', 'metode' => 'mooc', 'lokasi' => 'Daring', 'angkatan' => 'I', 'jumlah_peserta' => 10,
            'jp' => 4, 'tgl_mulai' => '2026-12-21', 'tgl_selesai' => '2026-12-22',
        ]);
        $training->forceFill(['learning_published' => true])->save();
        foreach ([$sender, $recipient, $other, $pending] as $user) {
            $training->participants()->create(['user_id' => $user->id, 'name' => $user->name, 'nip_nik' => $user->nip_nik,
                'registration_status' => $user->is($pending) ? 'pending' : 'approved']);
        }
        $members = route('training.forum.members', $training);
        $send = route('training.forum.store', $training);
        $messages = route('training.forum.messages', $training);

        $this->actingAs($sender)->getJson($members)->assertOk()->assertJsonFragment(['id' => $recipient->id, 'name' => $recipient->name])
            ->assertJsonFragment(['id' => $admin->id, 'name' => $admin->name])->assertJsonMissing(['id' => $sender->id])
            ->assertJsonMissing(['id' => $outsider->id])->assertJsonMissing(['id' => $pending->id]);
        $this->getJson($members.'?q=Tujuan')->assertOk()->assertExactJson([['id' => $recipient->id, 'name' => $recipient->name]]);
        $this->getJson($members.'?q=Pengirim')->assertOk()->assertExactJson([]);
        $this->postJson($send, ['message' => '@'.$sender->name, 'mentions' => [$sender->id]])->assertUnprocessable()->assertJsonValidationErrors('mentions.0');
        $this->postJson($send, ['message' => '@'.$outsider->name, 'mentions' => [$outsider->id]])->assertUnprocessable()->assertJsonValidationErrors('mentions');
        $this->postJson($send, ['message' => 'Pesan tanpa mention', 'mentions' => [$recipient->id]])->assertUnprocessable();
        $this->assertSame(0, $training->messages()->count());
        $response = $this->postJson($send, ['message' => '@'.$recipient->name.' mohon cek materi.', 'mentions' => [$recipient->id]])
            ->assertCreated()->assertJsonPath('mentions.0.user_id', $recipient->id)->assertJsonPath('mentions.0.name', $recipient->name);
        $this->assertDatabaseHas('training_message_mentions', ['training_message_id' => $response->json('id'), 'user_id' => $recipient->id]);
        $this->assertSame('Anda disebut di forum pelatihan', app(NotificationCenter::class)->forUser($recipient)->firstWhere('id', 'forum-'.$training->id)['title']);
        $this->assertSame('Pesan baru di forum pelatihan', app(NotificationCenter::class)->forUser($other)->firstWhere('id', 'forum-'.$training->id)['title']);
        $this->actingAs($outsider)->getJson($members)->assertForbidden();
        $this->actingAs($recipient)->getJson($messages)->assertOk()->assertJsonPath('0.mentions.0.user_id', $recipient->id);
        $this->assertFalse(app(NotificationCenter::class)->forUser($recipient)->contains('id', 'forum-'.$training->id));
    }

    public function test_class_forum_settings_unread_messages_and_access_follow_each_platform(): void
    {
        $superadmin = User::factory()->create(['role' => 'superadmin']);
        $field = User::factory()->create(['role' => 'admin_bidang', 'bidang' => 'Bidang Forum']);
        $learner = User::factory()->withCompleteParticipantProfile()->create(['role' => 'participant', 'nip_nik' => '3273000000000123']);
        $outsider = User::factory()->withCompleteParticipantProfile()->create(['role' => 'participant']);
        $organizer = LearningOrganizer::create(['name' => 'Mitra Forum', 'type' => 'external', 'platform' => 'my-talenta-jabar', 'portal_slug' => 'mitra-forum', 'portal_active' => true]);
        $owner = User::factory()->withCompleteParticipantProfile()->create(['role' => 'participant']);
        $owner->forceFill(['learning_organizer_id' => $organizer->id])->save();
        $owner->roleAssignments()->create(['role' => 'penyelenggara_pelatihan']);

        foreach (['pelatihan' => $superadmin, 'sistapraja' => $field, 'my-talenta-jabar' => $owner] as $space => $manager) {
            $training = Training::create([
                'nama_pelatihan' => 'Forum '.$space, 'program_space' => $space, 'bidang' => $field->bidang,
                'learning_organizer_id' => $space === 'my-talenta-jabar' ? $organizer->id : null,
                'model' => 'standar', 'metode' => 'daring', 'lokasi' => 'Daring', 'angkatan' => 'I',
                'jumlah_peserta' => 10, 'jp' => 4, 'tgl_mulai' => '2026-12-20', 'tgl_selesai' => '2026-12-21',
            ]);
            $training->forceFill(['learning_published' => true])->save();
            $training->participants()->create(['user_id' => $learner->id, 'name' => $learner->name, 'nip_nik' => $learner->nip_nik, 'registration_status' => 'approved']);
            $setting = route($training->classroomRoute('forum.update'), $training);
            $manage = route($training->classroomRoute('manage'), $training);
            $forum = route('training.forum.index', $training);
            $unread = route('training.forum.unread', $training);
            $send = route('training.forum.store', $training);
            $room = route('participant.learning.room', $training);

            $this->actingAs($learner)->get($room)->assertOk()->assertSee($forum)->assertSee($unread)
                ->assertSee('data-bs-target="#learningForumModal"', false)->assertSee('id="learningForumModal"', false)
                ->assertSee('training-forum.js')->assertSee('data-messages-url="'.route('training.forum.messages', $training).'"', false)
                ->assertSee('aria-label="Tutup forum"', false);
            $this->getJson($unread)->assertOk()->assertJsonPath('unread', 0);
            $this->put($setting, ['forum_enabled' => 0])->assertForbidden();
            $this->actingAs($outsider)->get($forum)->assertForbidden();
            $this->getJson($unread)->assertForbidden();
            if ($space === 'my-talenta-jabar') {
                $this->actingAs($field)->put($setting, ['forum_enabled' => 0])->assertForbidden();
                $this->get($forum)->assertForbidden();
            }
            $this->actingAs($manager);
            if ($space === 'my-talenta-jabar') {
                $this->post(route('roles.switch'), ['role' => 'penyelenggara_pelatihan'])->assertRedirect();
            }
            $this->get($manage)->assertOk()->assertSee($setting)->assertSee('learningForum')->assertSee('id="learningForumModal"', false);
            $this->postJson($send, ['message' => 'Pesan pengelola'])->assertCreated()->assertJsonPath('message', 'Pesan pengelola');

            $this->actingAs($learner)->getJson($unread)->assertOk()->assertJsonPath('unread', 1);
            $this->get($room)->assertOk()->assertSee('1 pesan baru');
            $this->assertTrue(app(NotificationCenter::class)->forUser($learner)->contains('id', 'forum-'.$training->id));
            $this->get($forum)->assertOk()->assertSee($room);
            $this->getJson($unread)->assertOk()->assertJsonPath('unread', 0);
            $this->postJson($send, ['message' => 'Balasan peserta'])->assertCreated();

            $this->actingAs($manager);
            if ($space === 'my-talenta-jabar') {
                $this->post(route('roles.switch'), ['role' => 'penyelenggara_pelatihan'])->assertRedirect();
            }
            $this->getJson($unread)->assertOk()->assertJsonPath('unread', 1);
            $this->postJson($send, ['message' => 'Pesan sebelum forum ditutup'])->assertCreated();
            $this->assertTrue(app(NotificationCenter::class)->forUser($learner)->contains('id', 'forum-'.$training->id));
            $this->from($manage)->put($setting, ['forum_enabled' => 0])->assertRedirect($manage);
            $this->assertFalse($training->refresh()->forum_enabled);
            $this->get($manage)->assertOk()->assertDontSee($forum);
            $this->getJson($unread)->assertForbidden();
            $this->actingAs($learner)->get($room)->assertOk()->assertDontSee($forum)->assertDontSee($unread)->assertDontSee('id="learningForumModal"', false);
            $this->get($forum)->assertForbidden();
            $this->getJson(route('training.forum.messages', $training))->assertForbidden();
            $this->postJson($send, ['message' => 'Tidak boleh dikirim'])->assertForbidden();
            $this->assertFalse(app(NotificationCenter::class)->forUser($learner)->contains('id', 'forum-'.$training->id));
            $this->assertSame(3, $training->messages()->count());

            $this->actingAs($superadmin)->put($setting, ['forum_enabled' => 1])->assertSessionHasNoErrors();
            $this->actingAs($learner)->get($room)->assertOk()->assertSee($forum);
            $this->getJson($unread)->assertOk()->assertJsonPath('unread', 1);
        }
    }
}
