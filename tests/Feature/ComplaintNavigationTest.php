<?php

namespace Tests\Feature;

use App\Models\ComplaintTicket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ComplaintNavigationTest extends TestCase
{
    use RefreshDatabase;

    public function test_removed_service_management_routes_leave_the_complaint_inbox_available(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'superadmin']));
        $ticket = ComplaintTicket::create(['category' => 'account']);

        $this->get('/ticketing')->assertNotFound();
        $this->get('/ticketing/master/layanan')->assertNotFound();
        $this->get(route('dashboard'))->assertOk()
            ->assertSeeInOrder(['Asisten AI', 'Kotak Masuk Pengaduan', 'Menu Utama'])
            ->assertDontSee('Manajemen Layanan')->assertDontSee('Master Data');
        $this->get(route('complaints.inbox'))->assertOk()->assertSee($ticket->reference());
        $this->postJson(route('complaints.heartbeat'))->assertJsonPath('waiting', 1);
    }

    public function test_inbox_tracks_actual_first_response_and_resolution_against_separate_deadlines(): void
    {
        $this->freezeTime();
        $this->post(route('complaints.guest.store'), ['category' => 'account', 'message' => 'Mohon bantuan.'])
            ->assertSessionHasNoErrors();
        $ticket = ComplaintTicket::sole();
        $this->assertEquals(48, $ticket->sla_respond_hours);
        $this->assertEquals(72, $ticket->sla_resolve_hours);
        $this->travel(49)->hours();
        $this->actingAs(User::factory()->create(['role' => 'superadmin']));
        $this->get(route('complaints.inbox'))->assertOk()->assertSee('Lewat batas')->assertSee('Menunggu');
        $this->post(route('complaints.reply', $ticket), ['status' => 'in_progress'])->assertSessionHasNoErrors();
        $this->assertNull($ticket->fresh()->first_response_at);
        $this->post(route('complaints.reply', $ticket), ['message' => 'Sedang kami periksa.'])->assertSessionHasNoErrors();
        $this->assertNotNull($ticket->fresh()->first_response_at);
        $this->travel(1)->hour();
        $this->patch(route('complaints.resolve', $ticket))->assertRedirect(route('complaints.inbox'));
        $this->assertNotNull($ticket->fresh()->resolved_at);
        $this->get(route('complaints.inbox'))->assertOk()->assertSee('Terlambat')->assertSee('Tepat waktu');
    }

    public function test_aduan_saya_shows_only_complaints_submitted_under_the_current_account(): void
    {
        $owner = User::factory()->create(['role' => 'participant']);
        $other = User::factory()->create(['role' => 'participant']);
        $this->post(route('complaints.guest.store'), ['category' => 'account', 'message' => 'Aduan sebagai tamu.'])->assertRedirect();
        $this->actingAs($other)->post(route('complaints.store'), ['category' => 'account', 'message' => 'Aduan akun lain.'])->assertRedirect();
        $this->actingAs($owner)->post(route('complaints.store'), ['category' => 'account', 'message' => 'Aduan dari akun saya.'])->assertRedirect();
        $this->post(route('complaints.guest.store', ['widget' => 1]), ['category' => 'account', 'message' => 'Aduan dari widget saat login.'])->assertRedirect();

        $tickets = ComplaintTicket::orderBy('id')->get();
        $this->assertSame($owner->id, $tickets[3]->user_id);
        $this->get('/aduan-saya')->assertOk()->assertSee('Aduan Saya')
            ->assertSee($tickets[2]->reference())->assertSee($tickets[3]->reference())
            ->assertDontSee($tickets[0]->reference())->assertDontSee($tickets[1]->reference());
    }
}
