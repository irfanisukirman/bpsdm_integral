<?php

namespace Tests\Feature;

use App\Models\Folder;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DocumentShareLinkTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_link_can_grant_and_revoke_guest_upload_and_replacement(): void
    {
        Storage::fake('local');
        $owner = User::factory()->create(['role' => 'superadmin']);
        $root = Folder::create(['name' => 'Folder bersama', 'bidang' => 'Bidang A', 'user_id' => $owner->id,
            'is_public' => true, 'share_token' => 'viewer-token']);
        $child = $root->children()->create(['name' => 'Subfolder', 'bidang' => 'Bidang A', 'user_id' => $owner->id,
            'is_public' => true, 'share_token' => 'child-token']);
        $other = Folder::create(['name' => 'Folder lain', 'bidang' => 'Bidang A', 'user_id' => $owner->id,
            'is_public' => true, 'share_token' => 'other-token']);
        $settings = route('documents.folder.sharing.link', $root);
        $upload = fn ($token) => route('documents.public.upload', $token);
        $open = fn ($token, $folder) => route('documents.public', ['token' => $token, 'folder' => $folder->id]);
        $payload = fn ($folder, $content) => [
            'folder_id' => $folder->id, 'attachments' => [UploadedFile::fake()->createWithContent('catatan.txt', $content)],
        ];

        $this->get($open('viewer-token', $child))->assertOk()->assertSee('Hanya lihat')->assertDontSee('Unggah Berkas')
            ->assertDontSee('child-token');
        $this->post($upload('viewer-token'), $payload($child, 'Versi pertama'))->assertForbidden();
        $this->actingAs(User::factory()->create(['role' => 'admin_bidang', 'bidang' => 'Bidang A']))
            ->put($settings, ['share_permission' => 'editor'])->assertForbidden();
        $this->actingAs($owner)->put($settings, ['share_permission' => 'editor'])->assertSessionHasNoErrors();
        $token = $root->fresh()->share_token;
        $this->app['auth']->guard()->logout();
        $this->get($open('viewer-token', $root))->assertNotFound();
        $this->get($open($token, $other))->assertNotFound();
        $this->post($upload($token), $payload($other, 'Di luar folder'))->assertNotFound();
        $this->get($open($token, $child))->assertOk()->assertSee('Unggah Berkas');
        $this->post($upload($token), $payload($child, 'Versi pertama'))->assertRedirect($open($token, $child));
        $this->post($upload($token), $payload($child, 'Versi kedua'))->assertRedirect($open($token, $child));
        $file = $child->files()->sole();
        $this->assertSame('Versi kedua', Storage::disk('local')->get($file->file_path));
        $this->assertSame('Versi pertama', Storage::disk('local')->get($file->versions()->sole()->file_path));
        $download = route('documents.public.download', [$token, $file]);
        $this->get($download)->assertDownload('catatan.txt');

        $this->actingAs($owner)->put($settings, ['share_permission' => 'viewer'])->assertSessionHasNoErrors();
        $this->app['auth']->guard()->logout();
        $this->get($open($token, $child))->assertOk()->assertSee('Hanya lihat');
        $this->get($download)->assertForbidden();
        $this->post($upload($token), $payload($child, 'Versi ketiga'))->assertForbidden();
        $this->assertSame(1, $file->versions()->count());
    }
}
