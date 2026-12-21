<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Institution;
use App\Models\WiscoverseKnowledge;
use App\Models\WiscoversePost;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class WiscoverseTest extends TestCase
{
    use RefreshDatabase;

    public function test_knowledge_approval_visibility_and_feed_moderation(): void
    {
        Storage::fake('local');
        $institution = Institution::create(['name'=>'Instansi KMS']);
        $author = User::factory()->create(['role'=>'participant','institution_id'=>$institution->id,'profile_category'=>'asn']);
        $reviewer = User::factory()->create(['role'=>'participant','institution_id'=>$institution->id,'profile_category'=>'asn']);
        $reviewer->roleAssignments()->create(['role'=>'admin_kms','kms_institution_key'=>'institution:'.$institution->id]);
        $outsider = User::factory()->create(['role'=>'participant','profile_category'=>'public']);
        $superadmin = User::factory()->create(['role'=>'superadmin']);
        $this->actingAs($author)->get(route('wiscoverse.index'))->assertOk();
        $this->get(route('wiscoverse.create'))->assertOk();
        $this->post(route('wiscoverse.store'),[
            'title'=>'Pengetahuan internal','summary'=>'Rangkuman contoh','knowledge_date'=>'2026-12-21','visibility'=>'institution','text'=>'Isi pengetahuan',
            'documents'=>[UploadedFile::fake()->create('materi.pdf',10,'application/pdf')],
        ])->assertSessionHasNoErrors()->assertRedirect();
        $entry = WiscoverseKnowledge::firstOrFail();
        $this->get(route('wiscoverse.show',$entry))->assertOk();
        $this->actingAs($outsider)->get(route('wiscoverse.show',$entry))->assertForbidden();
        $this->actingAs($author)->post(route('wiscoverse.submit',$entry),['reviewer_id'=>$reviewer->id])->assertSessionHasNoErrors();
        $this->actingAs($outsider)->post(route('wiscoverse.review',$entry),['status'=>'published'])->assertForbidden();
        $this->actingAs($reviewer)->get(route('wiscoverse.index',['tab'=>'review']))->assertOk()->assertSee('Pengetahuan internal');
        $this->post(route('wiscoverse.review',$entry),['status'=>'published'])->assertSessionHasNoErrors();
        $this->assertSame('published',$entry->fresh()->status);
        $this->actingAs($outsider)->get(route('wiscoverse.download',[$entry,0]))->assertForbidden();
        $this->actingAs($reviewer)->get(route('wiscoverse.download',[$entry,0]))->assertOk();
        $this->actingAs($author)->post(route('wiscoverse.feed.store'),['title'=>'Judul pengetahuan','body'=>'Berbagi pengetahuan','responsibility'=>'1'])->assertSessionHasNoErrors();
        $post = WiscoversePost::firstOrFail();
        $this->actingAs($outsider)->get(route('wiscoverse.index',['tab'=>'feed']))->assertOk()->assertSee('Berbagi pengetahuan');
        $this->post(route('wiscoverse.feed.react',[$post,'like']))->assertRedirect();
        $this->post(route('wiscoverse.feed.comment',$post),['body'=>'Komentar publik'])->assertRedirect();
        $comment = $post->comments()->firstOrFail();
        $this->actingAs($author)->delete(route('wiscoverse.feed.comment.destroy',$comment))->assertForbidden();
        $this->actingAs($superadmin)->delete(route('wiscoverse.feed.comment.destroy',$comment))->assertRedirect();
        $this->assertDatabaseMissing('wiscoverse_comments',['id'=>$comment->id]);
    }

    public function test_individual_access_and_material_copy_are_scoped(): void
    {
        Storage::fake('local');
        $admin = User::factory()->create(['role'=>'superadmin']);
        $reader = User::factory()->create(['role'=>'participant','profile_category'=>'public']);
        $outsider = User::factory()->create(['role'=>'participant','profile_category'=>'asn']);
        $training = \App\Models\Training::create([
            'nama_pelatihan'=>'Kelas KMS','program_space'=>'pelatihan','bidang'=>'Bidang KMS','model'=>'standar',
            'metode'=>'daring','lokasi'=>'Daring','angkatan'=>'I','jumlah_peserta'=>10,'jp'=>4,
            'tgl_mulai'=>'2026-12-20','tgl_selesai'=>'2026-12-21',
        ]);
        Storage::disk('local')->put('learning/contoh.txt','Materi asli');
        $activity = new \App\Models\LearningActivity(['title'=>'Materi KMS','type'=>'file','path'=>'learning/contoh.txt','filename'=>'contoh.txt','body'=>'Isi dari kelas']);
        $activity->training_id = $training->id;
        $activity->save();
        $payload = [
            'title'=>'Pengetahuan terbatas','summary'=>'Rangkuman untuk individu','knowledge_date'=>'2026-12-21',
            'visibility'=>'individual','audience'=>[$reader->id],'authors'=>[$admin->id],
            'materials'=>[$activity->id],'article'=>'https://example.org/artikel','video'=>'https://youtu.be/abcdefghijk',
            'pp_number'=>'10','pp_year'=>'2026','pp_subject'=>'Pengetahuan',
            'innovation'=>UploadedFile::fake()->create('inovasi.pdf',10,'application/pdf'),
            'innovation_proof'=>UploadedFile::fake()->create('bukti.pdf',10,'application/pdf'),
        ];
        $this->actingAs($outsider)->post(route('wiscoverse.store'),$payload)->assertSessionHasErrors('materials');
        $this->actingAs($admin)->post(route('wiscoverse.store'),$payload)->assertSessionHasNoErrors();
        $entry = WiscoverseKnowledge::firstOrFail();
        $this->assertSame('Isi dari kelas',$entry->contents['materials'][0]['text']);
        $this->assertSame('https://www.youtube-nocookie.com/embed/abcdefghijk',$entry->youtubeEmbedUrl());
        $this->post(route('wiscoverse.submit',$entry),['reviewer_id'=>$admin->id])->assertSessionHasNoErrors();
        $this->post(route('wiscoverse.review',$entry),['status'=>'published'])->assertSessionHasNoErrors();
        $this->actingAs($reader)->get(route('wiscoverse.show',$entry))->assertOk()->assertSee('Materi KMS')->assertSee('PP Nomor 10');
        $this->actingAs($outsider)->get(route('wiscoverse.show',$entry))->assertForbidden();
        $this->get(route('wiscoverse.index',['tab'=>'repository']))->assertDontSee('Pengetahuan terbatas');
        $this->actingAs($admin)->get(route('wiscoverse.index',['tab'=>'manage']))->assertOk()->assertSee('Pengetahuan terbatas');
        $this->get(route('ai-assistant.index',['q'=>'wiscoverse terbatas']))->assertOk()->assertSee('Pengetahuan terbatas');
        $this->delete(route('wiscoverse.destroy',$entry))->assertRedirect();
        $this->assertDatabaseMissing('wiscoverse_knowledge',['id'=>$entry->id]);
        Storage::disk('local')->assertExists('learning/contoh.txt');
    }

    public function test_feed_article_requires_responsibility_and_keeps_safe_formatting(): void
    {
        Storage::fake('local');
        $user = User::factory()->create(['role'=>'participant']);
        $this->actingAs($user)->get(route('wiscoverse.index',['tab'=>'feed']))
            ->assertOk()->assertSee('Thumbnail detail (opsional)')->assertSee('Saya bertanggung jawab terhadap tulisan yang saya buat.');
        $data = [
            'title'=>'Artikel Wiscoverse',
            'body'=>'<h2>Judul</h2><p style="text-align:center;background:url(javascript:alert(1))"><strong>Tebal</strong> <em>Miring</em></p><ul><li>Daftar</li></ul><script>alert(1)</script><img src=x onerror=alert(2)><a href="javascript:alert(3)">Link</a>',
            'body_format'=>'html',
        ];
        $this->post(route('wiscoverse.feed.store'),$data)->assertSessionHasErrors('responsibility');
        $this->assertDatabaseCount('wiscoverse_posts',0);
        $this->post(route('wiscoverse.feed.store'),$data + ['responsibility'=>'1','photo'=>UploadedFile::fake()->image('thumbnail.png')])->assertSessionHasNoErrors()->assertRedirect();
        $post = WiscoversePost::firstOrFail();
        $this->assertSame('Artikel Wiscoverse',$post->title);
        $this->assertNotNull($post->responsibility_accepted_at);
        Storage::disk('local')->assertExists($post->photo);
        $this->get(route('wiscoverse.feed.photo',$post))->assertOk();
        $this->assertStringContainsString('<strong>Tebal</strong>',$post->body_html);
        $this->assertStringContainsString('style="text-align:center"',$post->body_html);
        $this->assertStringNotContainsString('javascript:', $post->body_html);
        $this->assertStringNotContainsString('onerror', $post->body_html);
        $this->assertStringNotContainsString('<script', $post->body_html);
        $this->assertStringNotContainsString('alert(1)', $post->body);
        $this->get(route('wiscoverse.index',['tab'=>'feed']))->assertOk()
            ->assertSee('Artikel Wiscoverse')->assertSee('<strong>Tebal</strong>',false);
        $this->post(route('wiscoverse.feed.store'),['title'=>'Kosong','body'=>'<p><br></p>','body_format'=>'html','responsibility'=>'1'])
            ->assertSessionHasErrors('body');
        $this->assertDatabaseCount('wiscoverse_posts',1);
        $legacy = WiscoversePost::create(['user_id'=>$user->id,'body'=>'Postingan lama <script>']);
        $this->get(route('wiscoverse.index',['tab'=>'feed']))->assertOk()->assertSee('Postingan lama <script>');
    }

    public function test_home_catalog_combines_visible_knowledge_and_feed_with_reader_and_search(): void
    {
        $author = User::factory()->create(['role'=>'participant','profile_category'=>'asn']);
        $visitor = User::factory()->create(['role'=>'participant','profile_category'=>'public']);
        $base = [
            'user_id'=>$author->id,'summary'=>'Rangkuman katalog','knowledge_date'=>today(),
            'status'=>'published','published_at'=>now(),'contents'=>['text'=>'Tulisan lengkap'],
        ];
        $published = WiscoverseKnowledge::create($base + ['title'=>'Pedoman publik','visibility'=>'public']);
        WiscoverseKnowledge::create($base + ['title'=>'Pedoman khusus ASN','visibility'=>'asn']);
        WiscoverseKnowledge::create(array_replace($base,['title'=>'Draft rahasia','visibility'=>'public','status'=>'draft']));
        $post = WiscoversePost::create(['user_id'=>$author->id,'title'=>'Artikel publik','body'=>'Isi artikel feed']);
        $this->actingAs($visitor)->get(route('wiscoverse.index'))
            ->assertOk()->assertSee('Pedoman publik')->assertSee('Artikel publik')->assertDontSee('Pedoman khusus ASN')
            ->assertDontSee('Draft rahasia')->assertDontSee('Buat Postingan Pengetahuan')->assertDontSee('Ekspor Progres');
        $this->get(route('wiscoverse.index',['q'=>'Artikel']))->assertOk()->assertSee('Artikel publik')->assertDontSee('Pedoman publik');
        $this->get(route('wiscoverse.show',[$published,'from'=>'home','q'=>'Pedoman','page'=>1]))
            ->assertOk()->assertSee('Tulisan lengkap')->assertSee('Kembali ke Beranda')
            ->assertSee(route('wiscoverse.index',['q'=>'Pedoman','page'=>1]));
        $this->assertSame(1,(int) $published->fresh()->view_count);
        $this->get(route('wiscoverse.feed.show',[$post,'from'=>'home','q'=>'Artikel','page'=>1]))
            ->assertOk()->assertSee('Isi artikel feed')->assertSee('Kembali ke Beranda');
        $this->assertSame(1,(int) $post->fresh()->view_count);
    }
}
