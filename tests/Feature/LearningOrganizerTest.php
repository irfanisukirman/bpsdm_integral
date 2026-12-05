<?php

namespace Tests\Feature;

use App\Models\LearningOrganizer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class LearningOrganizerTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_manage_organizers_and_their_logos(): void
    {
        Storage::fake('public');
        $admin = User::factory()->create(['role' => 'admin_bidang', 'bidang' => 'Bidang Uji']);
        $list = route('learning-organizers.index');
        $store = route('learning-organizers.store');

        $this->actingAs(User::factory()->create(['role' => 'participant']))->get($list)->assertForbidden();
        $this->actingAs($admin)->get($list)->assertOk()->assertSeeInOrder([
            'Pembelajaran Mandiri dan Micro Teaching', 'Kelola Penyelenggara', 'Sistapraja',
        ]);
        $data = [
            'name' => 'Lembaga Uji', 'type' => 'internal', 'platform' => 'sistapraja',
            'description' => 'Penyelenggara kelas mandiri.',
        ];
        $this->post($store, array_replace($data, ['platform' => 'lainnya']))->assertSessionHasErrors('platform');
        $this->post($store, $data + ['logo' => UploadedFile::fake()->image('logo.png')])
            ->assertSessionHasNoErrors()->assertRedirect($list);
        $organizer = LearningOrganizer::sole();
        $oldLogo = $organizer->logo_path;
        Storage::disk('public')->assertExists($oldLogo);
        $this->get($list)->assertOk()->assertSee($organizer->name)->assertSee($organizer->description);
        $this->get(route('learning-organizers.edit', $organizer))->assertOk()->assertSee('Edit Penyelenggara');

        $update = route('learning-organizers.update', $organizer);
        $newData = array_replace($data, ['type' => 'external', 'platform' => 'my-talenta-jabar']);
        $this->put($update, $newData)->assertSessionHasNoErrors()->assertRedirect($list);
        $this->assertSame($oldLogo, $organizer->fresh()->logo_path);
        $this->put($update, $newData + ['logo' => UploadedFile::fake()->image('baru.png')])
            ->assertSessionHasNoErrors()->assertRedirect($list);
        $organizer->refresh();
        $this->assertSame('my-talenta-jabar', $organizer->platform);
        $this->assertSame('external', $organizer->type);
        Storage::disk('public')->assertMissing($oldLogo);
        Storage::disk('public')->assertExists($organizer->logo_path);

        $delete = route('learning-organizers.destroy', $organizer);
        $this->delete($delete)->assertRedirect($list);
        $this->assertModelMissing($organizer);
        Storage::disk('public')->assertMissing($organizer->logo_path);
    }
}
