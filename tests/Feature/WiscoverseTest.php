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
        $author = User::factory()->withCompleteParticipantProfile()->create(['role'=>'participant','institution_id'=>$institution->id,'profile_category'=>'asn']);
        $reviewer = User::factory()->withCompleteParticipantProfile()->create(['role'=>'participant','institution_id'=>$institution->id,'profile_category'=>'asn']);
        $reviewer->roleAssignments()->create(['role'=>'admin_kms','kms_institution_key'=>'institution:'.$institution->id]);
        $outsider = User::factory()->withCompleteParticipantProfile()->create(['role'=>'participant','profile_category'=>'public']);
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
        $this->actingAs($author)->post(route('wiscoverse.feed.store'),['title'=>'Judul pengetahuan','body'=>'Isi lengkap dari pembuat feed','responsibility'=>'1'])->assertSessionHasNoErrors();
        $post = WiscoversePost::firstOrFail();
        $this->actingAs($outsider)->get(route('wiscoverse.index',['tab'=>'feed']))->assertOk()->assertSee('Judul pengetahuan')->assertSee('Isi lengkap dari pembuat feed');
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
        $reader = User::factory()->withCompleteParticipantProfile()->create(['role'=>'participant','profile_category'=>'public']);
        $outsider = User::factory()->withCompleteParticipantProfile()->create(['role'=>'participant','profile_category'=>'asn']);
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
        $user = User::factory()->withCompleteParticipantProfile()->create(['role'=>'participant']);
        $this->actingAs($user)->get(route('wiscoverse.feed.create'))
            ->assertOk()->assertDontSee('Thumbnail detail (opsional)')->assertDontSee('Tautan pengetahuan (opsional)')->assertSee('Saya bertanggung jawab terhadap tulisan yang saya buat.');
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
        $this->get(route('wiscoverse.index',['tab'=>'feed']))->assertOk()->assertSee('Artikel Wiscoverse')->assertDontSee('<strong>Tebal</strong>',false);
        $this->get(route('wiscoverse.feed.show',[$post,'from'=>'feed']))->assertOk()->assertSee('<strong>Tebal</strong>',false)->assertSee('Kembali ke Feed');
        $this->post(route('wiscoverse.feed.store'),['title'=>'Kosong','body'=>'<p><br></p>','body_format'=>'html','responsibility'=>'1'])
            ->assertSessionHasErrors('body');
        $this->assertDatabaseCount('wiscoverse_posts',1);
        $legacy = WiscoversePost::create(['user_id'=>$user->id,'body'=>'Postingan lama <script>']);
        $this->get(route('wiscoverse.index',['tab'=>'feed']))->assertOk()->assertSee('Postingan lama <script>');
    }

    public function test_home_catalog_combines_visible_knowledge_and_feed_with_reader_and_search(): void
    {
        $author = User::factory()->withCompleteParticipantProfile()->create(['role'=>'participant','profile_category'=>'asn']);
        $visitor = User::factory()->withCompleteParticipantProfile()->create(['role'=>'participant','profile_category'=>'public']);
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
            ->assertDontSee('Draft rahasia')->assertDontSee('Buat Postingan Pengetahuan')->assertDontSee('Ekspor Progres')
            ->assertSee('<span>Pengetahuan</span><span class="wis-tab-count">1</span>',false)
            ->assertSee('<span>Feed</span><span class="wis-tab-count">1</span>',false);
        $this->get(route('wiscoverse.index',['q'=>'Artikel']))->assertOk()->assertSee('Artikel publik')->assertDontSee('Pedoman publik');
        $this->get(route('wiscoverse.show',[$published,'from'=>'home','q'=>'Pedoman','page'=>1]))
            ->assertOk()->assertSee('Tulisan lengkap')->assertSee('Kembali ke Beranda')
            ->assertSee(route('wiscoverse.index',['q'=>'Pedoman','page'=>1]));
        $this->assertSame(1,(int) $published->fresh()->view_count);
        $this->get(route('wiscoverse.feed.show',[$post,'from'=>'home','q'=>'Artikel','page'=>1]))
            ->assertOk()->assertSee('Isi artikel feed')->assertSee('Kembali ke Pengetahuan');
        $this->assertSame(1,(int) $post->fresh()->view_count);
    }

    public function test_public_landing_only_exposes_published_public_knowledge_and_attachments(): void
    {
        Storage::fake('local');
        $author = User::factory()->create(['role'=>'superadmin']);
        $photo = UploadedFile::fake()->image('cover.png');
        $path = $photo->store('wiscoverse/files','local');
        $base = [
            'user_id'=>$author->id,'summary'=>'Rangkuman pengetahuan','knowledge_date'=>today(),
            'published_at'=>now(),'status'=>'published','contents'=>[
                'text'=>'Isi pengetahuan yang dapat dibaca',
                'files'=>[['path'=>$path,'name'=>'cover.png','kind'=>'documents']],
            ],
        ];
        $public = WiscoverseKnowledge::create($base + ['title'=>'Panduan terbuka','visibility'=>'public']);
        $restricted = collect(['asn','institution','individual'])->map(fn ($visibility) => WiscoverseKnowledge::create($base + [
            'title'=>'Rahasia '.$visibility,'visibility'=>$visibility,
        ]));
        $restricted->push(WiscoverseKnowledge::create(array_replace($base,['title'=>'Draft publik','visibility'=>'public','status'=>'draft'])));
        $restricted->push(WiscoverseKnowledge::create(array_replace($base,['title'=>'Menunggu review publik','visibility'=>'public','status'=>'pending'])));
        WiscoversePost::create(['user_id'=>$author->id,'title'=>'Feed internal','body'=>'Tidak punya visibilitas publik']);
        $this->get(route('landing'))->assertOk()->assertSee('Daftar Pengetahuan')->assertSee('Panduan terbuka')
            ->assertSee('wiscoverse-knowledge-default.jpg')
            ->assertDontSee('Feed internal')->assertDontSee('Draft publik')->assertDontSee('Rahasia asn')
            ->assertDontSee('Rahasia institution')->assertDontSee('Rahasia individual')->assertDontSee('Menunggu review publik');
        $this->get(route('landing',['pengetahuan_q'=>'Rahasia']))->assertOk()->assertSee('Pengetahuan tidak ditemukan')->assertDontSee('Rahasia asn');
        $this->get(route('public.wiscoverse.index'))->assertOk()->assertSee($public->title)
            ->assertSee('Populer')->assertSee('Terbaru')->assertDontSee('id="layout-menu"', false);
        $this->get(route('public.wiscoverse.show',$public))->assertOk()->assertSee('Isi pengetahuan yang dapat dibaca')->assertSee('Kembali ke Pengetahuan');
        $this->get(route('public.wiscoverse.preview',[$public,0]))->assertOk();
        $this->get(route('public.wiscoverse.download',[$public,0]))->assertOk()->assertDownload('cover.png');
        foreach ($restricted as $entry) {
            $this->get(route('public.wiscoverse.show',$entry))->assertNotFound();
            $this->get(route('public.wiscoverse.preview',[$entry,0]))->assertNotFound();
            $this->get(route('public.wiscoverse.download',[$entry,0]))->assertNotFound();
        }
        $public->update(['visibility'=>'asn']);
        $this->actingAs($author)->get(route('public.wiscoverse.show',$public))->assertNotFound();
        $this->get(route('public.wiscoverse.preview',[$public,0]))->assertNotFound();
    }

    public function test_wiscoverse_header_has_two_tabs_and_role_scoped_management_menu(): void
    {
        $participant = User::factory()->withCompleteParticipantProfile()->create(['role'=>'participant']);
        $superadmin = User::factory()->create(['role'=>'superadmin']);
        $response = $this->actingAs($participant)->get(route('wiscoverse.index'))->assertOk()
            ->assertSee('Buat Pengetahuan')->assertSee('Koleksi Tersimpan')->assertSee('Pengetahuan Saya')
            ->assertDontSee('Pengaturan Kategori')->assertDontSee('Persetujuan Pengetahuan');
        $this->assertSame(2,substr_count($response->getContent(),'class="wis-tab '));
        $response->assertSee('class="wis-tab nav-link active" href="'.route('wiscoverse.index').'"',false);
        $feed = $this->get(route('wiscoverse.index',['tab'=>'feed']))->assertOk();
        $this->assertSame(2,substr_count($feed->getContent(),'class="wis-tab '));
        $feed->assertSee('class="wis-tab nav-link active" href="'.route('wiscoverse.index',['tab'=>'feed']).'"',false);
        $admin = $this->actingAs($superadmin)->get(route('wiscoverse.index',['tab'=>'repository']))
            ->assertOk()->assertSee('Kelola Pengetahuan')->assertSee('Pengaturan Kategori')->assertSee('Persetujuan Pengetahuan');
        $this->assertSame(2,substr_count($admin->getContent(),'class="wis-tab '));
    }

    public function test_knowledge_thumbnail_is_optional_and_respects_public_visibility(): void
    {
        Storage::fake('local');
        $admin = User::factory()->create(['role'=>'superadmin']);
        $payload = ['title'=>'Thumbnail KMS','summary'=>'Rangkuman','knowledge_date'=>today()->format('Y-m-d'),'visibility'=>'public','text'=>'Isi'];
        $this->actingAs($admin)->get(route('wiscoverse.create'))->assertOk()->assertSee('Thumbnail Pengetahuan (opsional)')->assertSee('wiscoverse-knowledge-default.jpg');
        $this->post(route('wiscoverse.store'),$payload + ['thumbnail'=>UploadedFile::fake()->image('thumbnail.png')])->assertSessionHasNoErrors();
        $entry = WiscoverseKnowledge::firstOrFail();
        $path = $entry->thumbnail_path;
        Storage::disk('local')->assertExists($path);
        $this->get(route('wiscoverse.thumbnail',$entry))->assertOk();
        $this->get(route('public.wiscoverse.thumbnail',$entry))->assertNotFound();
        $this->post(route('wiscoverse.submit',$entry),['reviewer_id'=>$admin->id])->assertSessionHasNoErrors();
        $this->post(route('wiscoverse.review',$entry),['status'=>'published'])->assertSessionHasNoErrors();
        $this->get(route('public.wiscoverse.thumbnail',$entry))->assertOk();
        $this->get(route('landing'))->assertSee(route('public.wiscoverse.thumbnail',$entry));
        $this->patch(route('wiscoverse.update',$entry),$payload + ['remove_thumbnail'=>'1'])->assertSessionHasNoErrors();
        $this->assertNull($entry->fresh()->thumbnail_path);
        $this->assertStringContainsString('wiscoverse-knowledge-default.jpg',$entry->fresh()->thumbnailUrl());
        $this->delete(route('wiscoverse.destroy',$entry))->assertRedirect();
        Storage::disk('local')->assertMissing($path);
    }

    public function test_feed_list_links_to_full_article_and_other_authors(): void
    {
        $author = User::factory()->withCompleteParticipantProfile()->create(['role'=>'participant','name'=>'Pembuat Feed A']);
        $other = User::factory()->withCompleteParticipantProfile()->create(['role'=>'participant','name'=>'Pembuat Feed B']);
        $post = WiscoversePost::create(['user_id'=>$author->id,'title'=>'Artikel A','body'=>'Deskripsi panjang A']);
        $related = WiscoversePost::create(['user_id'=>$other->id,'title'=>'Artikel B','body'=>'Deskripsi panjang B']);
        $this->actingAs($author)->get(route('wiscoverse.index',['tab'=>'feed']))->assertOk()
            ->assertSee('Pembuat Feed A')->assertSee('Artikel A')->assertSee('Artikel B')->assertSee('Deskripsi panjang A')
            ->assertSee(route('wiscoverse.feed.create'))->assertSee('Buat Feed')->assertDontSee('Buat Pengetahuan');
        $commentsUrl = route('wiscoverse.feed.comments', $post);
        $this->get(route('wiscoverse.index', ['tab' => 'feed', 'feed_page' => 1]))
            ->assertOk()->assertSee('data-feed-comments="'.$commentsUrl.'"', false);
        $this->actingAs($other)->postJson(route('wiscoverse.feed.comment', $post), ['body' => 'Komentar di feed <b>uji</b>'])
            ->assertNoContent();
        $comments = $this->getJson($commentsUrl)->assertOk()->assertJsonPath('count', 1)->json('html');
        $this->assertStringContainsString('Komentar di feed &lt;b&gt;uji&lt;/b&gt;', $comments);
        $comment = $post->comments()->sole();
        $like = route('wiscoverse.feed.comment.like', $comment);
        $this->postJson($like)->assertOk()->assertJson(['active' => true, 'count' => 1]);
        $this->postJson($like)->assertOk()->assertJson(['active' => false, 'count' => 0]);
        $this->postJson(route('wiscoverse.feed.comment', $related), ['body' => 'Salah postingan', 'parent_id' => $comment->id])
            ->assertNotFound();
        $this->actingAs($author)->postJson(route('wiscoverse.feed.comment', $post), ['body' => 'Balasan langsung', 'parent_id' => $comment->id])
            ->assertNoContent();
        $this->assertSame('Balasan langsung', $comment->replies()->sole()->body);
        $result = $this->getJson($commentsUrl)->assertJsonPath('count', 2);
        $this->assertStringContainsString('Balasan langsung', $result->json('html'));
        $this->deleteJson(route('wiscoverse.feed.comment.destroy', $comment->replies()->sole()))->assertNoContent();
        $this->actingAs($author)->deleteJson(route('wiscoverse.feed.comment.destroy', $comment))->assertForbidden();
        $this->actingAs($other)->deleteJson(route('wiscoverse.feed.comment.destroy', $comment))->assertNoContent();
        $this->getJson($commentsUrl)->assertJsonPath('count', 0);
        $this->get(route('wiscoverse.feed.show',[$post,'from'=>'feed']))->assertOk()
            ->assertSee('Deskripsi panjang A')->assertSee('Pembuat Feed B')->assertSee('Artikel B')
            ->assertSee(route('wiscoverse.index',['tab'=>'feed','post'=>$related->id]));
    }

    public function test_feed_supports_inline_photos_tables_and_safe_links(): void
    {
        Storage::fake('local');
        $author = User::factory()->withCompleteParticipantProfile()->create(['role'=>'participant']);
        $reader = User::factory()->withCompleteParticipantProfile()->create(['role'=>'participant']);
        $key = (string) \Illuminate\Support\Str::uuid();
        $this->actingAs($author)->get(route('wiscoverse.feed.create'))->assertOk()
            ->assertSee('Sisipkan foto')->assertSee('Sisipkan tabel')->assertSee('Sisipkan tautan');
        $body = '<p>Ulasan</p><img data-inline-image="'.$key.'" src="javascript:bad()" alt="Contoh" onerror="bad()">'
            .'<table onclick="bad()"><thead><tr><th>Nama</th></tr></thead><tbody><tr><td colspan="2">Data</td></tr></tbody></table>'
            .'<a href="https://example.org/contoh">Referensi</a><a href="javascript:bad()">Tolak</a><img src="https://example.org/external.png">';
        $this->post(route('wiscoverse.feed.store'),[
            'title'=>'Feed tabel dan foto',
            'body'=>$body,'body_format'=>'html','responsibility'=>'1',
            'inline_images'=>[$key=>UploadedFile::fake()->image('contoh.png')],
        ],['Accept'=>'application/json'])->assertCreated()->assertJsonPath('redirect',route('wiscoverse.index',['tab'=>'feed']));
        $post = WiscoversePost::firstOrFail();
        $path = $post->inline_images[$key];
        $imageUrl = route('wiscoverse.feed.inline-image',[$post,$key],false);
        Storage::disk('local')->assertExists($path);
        $this->assertStringContainsString('src="'.$imageUrl.'"',$post->body_html);
        $this->assertStringContainsString('<table>',$post->body_html);
        $this->assertStringContainsString('<td colspan="2">Data</td>',$post->body_html);
        $this->assertStringContainsString('href="https://example.org/contoh"',$post->body_html);
        $this->assertStringNotContainsString('javascript:', $post->body_html);
        $this->assertStringNotContainsString('onerror', $post->body_html);
        $this->assertStringNotContainsString('external.png', $post->body_html);
        $this->actingAs($reader)->get(route('wiscoverse.feed.show',$post))->assertOk()
            ->assertSee($imageUrl)->assertSee('<table>', false)->assertSee('Referensi');
        $this->get(route('wiscoverse.feed.inline-image',[$post,$key]))->assertOk();
        $this->actingAs($author)->delete(route('wiscoverse.feed.destroy',$post))->assertRedirect();
        Storage::disk('local')->assertMissing($path);
        $this->get(route('wiscoverse.feed.inline-image',[$post,$key]))->assertNotFound();
    }

    public function test_home_separates_feed_popular_and_latest_and_opens_feed_tab(): void
    {
        $author = User::factory()->withCompleteParticipantProfile()->create(['role'=>'participant','profile_category'=>'asn']);
        $base = ['user_id'=>$author->id,'summary'=>'Rangkuman','knowledge_date'=>today(),'visibility'=>'public','status'=>'published','contents'=>['text'=>'Isi']];
        $mostRead = WiscoverseKnowledge::create($base + ['title'=>'Paling banyak dibaca','view_count'=>80,'published_at'=>now()->subDays(2)]);
        $latest = WiscoverseKnowledge::create($base + ['title'=>'Paling baru','view_count'=>3,'published_at'=>now()]);
        $post = WiscoversePost::create(['user_id'=>$author->id,'title'=>'Feed pilihan','body'=>'Isi lengkap feed pilihan']);
        $response = $this->actingAs($author)->get(route('wiscoverse.index'))->assertOk()
            ->assertSee('Feed Pengetahuan')->assertSee('Populer')->assertSee('Terbaru')
            ->assertSee('Feed pilihan')->assertDontSee('Isi lengkap feed pilihan')
            ->assertSee(route('wiscoverse.index',['tab'=>'feed','post'=>$post->id]));
        $this->assertSame($mostRead->id,$response->viewData('popular')->first()->id);
        $this->assertSame($latest->id,$response->viewData('latest')->first()->id);
        $this->get(route('wiscoverse.index',['tab'=>'feed','post'=>$post->id]))->assertOk()
            ->assertSee('Isi lengkap feed pilihan')->assertSee('Kembali ke Feed')
            ->assertSee('class="wis-tab nav-link active" href="'.route('wiscoverse.index',['tab'=>'feed']).'"',false);
    }

    public function test_knowledge_summary_uses_rich_editor_and_keeps_images_scoped(): void
    {
        Storage::fake('local');
        $admin = User::factory()->create(['role'=>'superadmin']);
        $other = User::factory()->withCompleteParticipantProfile()->create(['role'=>'participant']);
        $key = (string) \Illuminate\Support\Str::uuid();
        $this->actingAs($admin)->get(route('wiscoverse.create'))->assertOk()->assertSee('Rangkuman')
            ->assertSee('Sisipkan foto')->assertSee('Sisipkan tabel')->assertSee('Sisipkan tautan');
        $payload = [
            'title'=>'Rangkuman kaya format','knowledge_date'=>today()->format('Y-m-d'),'visibility'=>'public','text'=>'Materi lengkap',
            'summary_format'=>'html',
            'summary'=>'<p><strong>Tebal</strong></p><table><tr><td>Data</td></tr></table><a href="https://example.org">Referensi</a><img data-inline-image="'.$key.'" src="javascript:bad()" onerror="bad()">',
        ];
        $this->post(route('wiscoverse.store'),$payload + ['inline_images'=>[$key=>UploadedFile::fake()->image('summary.png')]],['Accept'=>'application/json'])->assertOk();
        $entry = WiscoverseKnowledge::firstOrFail();
        $path = $entry->summary_images[$key];
        Storage::disk('local')->assertExists($path);
        $this->assertStringContainsString('<strong>Tebal</strong>',$entry->summary_html);
        $this->assertStringContainsString('<table>',$entry->summary_html);
        $this->assertStringNotContainsString('javascript:',$entry->summary_html);
        $this->assertStringNotContainsString('onerror',$entry->summary_html);
        $this->assertStringContainsString('Tebal',$entry->summary);
        $this->get(route('wiscoverse.summary-image',[$entry,$key]))->assertOk();
        $this->actingAs($other)->get(route('wiscoverse.summary-image',[$entry,$key]))->assertForbidden();
        $this->get(route('public.wiscoverse.summary-image',[$entry,$key]))->assertNotFound();
        $this->actingAs($admin)->get(route('wiscoverse.edit',$entry))->assertOk()->assertSee('<strong>Tebal</strong>',false);
        $this->patch(route('wiscoverse.update',$entry),$payload)->assertSessionHasNoErrors();
        $this->assertSame($path,$entry->fresh()->summary_images[$key]);
        $this->post(route('wiscoverse.submit',$entry),['reviewer_id'=>$admin->id])->assertSessionHasNoErrors();
        $this->post(route('wiscoverse.review',$entry),['status'=>'published'])->assertSessionHasNoErrors();
        $this->get(route('public.wiscoverse.show',$entry))->assertOk()
            ->assertSee('<strong>Tebal</strong>',false)->assertSee(route('public.wiscoverse.summary-image',[$entry,$key],false));
        $this->get(route('public.wiscoverse.summary-image',[$entry,$key]))->assertOk();
        $this->patch(route('wiscoverse.update',$entry),array_replace($payload,['summary'=>'Rangkuman baru tanpa foto','summary_format'=>'plain']))->assertSessionHasNoErrors();
        $this->assertEmpty($entry->fresh()->summary_images);
        $this->delete(route('wiscoverse.destroy',$entry))->assertRedirect();
        Storage::disk('local')->assertMissing($path);
    }

    public function test_social_timeline_shows_contributions_media_and_live_reactions(): void
    {
        Storage::fake('local');
        $viewer = User::factory()->withCompleteParticipantProfile()->create(['role'=>'participant','name'=>'Pembaca Sosial']);
        $author = User::factory()->withCompleteParticipantProfile()->create(['role'=>'participant','name'=>'Kontributor Sosial']);
        $key = (string) \Illuminate\Support\Str::uuid();
        $path = UploadedFile::fake()->image('foto.png')->store('wiscoverse/feed/inline','local');
        $post = WiscoversePost::create(['user_id'=>$author->id,'title'=>'Feed sosial','body'=>str_repeat('Cuplikan feed. ',60),'inline_images'=>[$key=>$path]]);
        $this->actingAs($viewer)->get(route('wiscoverse.index',['tab'=>'feed']))->assertOk()
            ->assertSee('Pembaca Sosial')->assertSee('Kontributor Aktif')->assertSee('Feed Populer')
            ->assertSee('Feed sosial')->assertSee('Baca Selengkapnya')->assertSee('Bagikan')
            ->assertSee(route('wiscoverse.feed.inline-image',[$post,$key]))
            ->assertDontSee($post->body);
        $this->postJson(route('wiscoverse.feed.react',[$post,'like']))->assertOk()->assertJson(['active'=>true,'count'=>1]);
        $this->postJson(route('wiscoverse.feed.react',[$post,'save']))->assertOk()->assertJson(['active'=>true,'count'=>1]);
        $this->postJson(route('wiscoverse.feed.react',[$post,'like']))->assertOk()->assertJson(['active'=>false,'count'=>0]);
        $this->get(route('wiscoverse.index',['tab'=>'feed','author'=>$author->id]))->assertOk()->assertSee('Feed sosial');
    }

    public function test_feed_popular_prioritizes_views_while_timeline_prioritizes_recency(): void
    {
        $user = User::factory()->withCompleteParticipantProfile()->create(['role'=>'participant']);
        $popular = WiscoversePost::create(['user_id'=>$user->id,'title'=>'Paling banyak dibaca','body'=>'Isi','view_count'=>100,'created_at'=>now()->subDay()]);
        $newest = WiscoversePost::create(['user_id'=>$user->id,'title'=>'Paling baru','body'=>'Isi','view_count'=>5]);
        $newest->likes()->attach($user->id);
        $response = $this->actingAs($user)->get(route('wiscoverse.index',['tab'=>'feed']))->assertOk();
        $this->assertSame($popular->id,$response->viewData('popularPosts')->first()->id);
        $this->assertSame($newest->id,$response->viewData('posts')->first()->id);
    }

    public function test_feed_notifications_are_delivered_to_the_author_and_read_when_opened(): void
    {
        $owner = User::factory()->withCompleteParticipantProfile()->create(['role'=>'participant','name'=>'Pemilik Feed Uji']);
        $actor = User::factory()->withCompleteParticipantProfile()->create(['role'=>'participant','name'=>'Pembaca Feed Uji']);
        $other = User::factory()->withCompleteParticipantProfile()->create(['role'=>'participant','name'=>'Pengguna Lain']);
        $post = WiscoversePost::create(['user_id'=>$owner->id,'title'=>'Feed notifikasi','body'=>'Isi feed']);
        $poll = route('notifications.wiscoverse-feed');
        $this->actingAs($actor)->postJson(route('wiscoverse.feed.react',[$post,'like']))->assertOk();
        $this->post(route('wiscoverse.feed.comment',$post),['body'=>'Komentar pertama'])->assertRedirect();
        $this->getJson($poll)->assertOk()->assertJsonPath('count',0);
        $this->actingAs($other)->getJson($poll)->assertOk()->assertJsonPath('count',0);
        $this->actingAs($owner)->getJson($poll)->assertOk()->assertJsonPath('count',2)
            ->assertJsonFragment(['title'=>'Feed Anda disukai'])->assertJsonFragment(['title'=>'Komentar baru pada feed']);
        $this->get(route('notifications.index'))->assertOk()->assertSee('Feed Anda disukai')->assertSee('Komentar baru pada feed');
        $this->get(route('wiscoverse.index',['tab'=>'feed','post'=>$post->id]))->assertOk()->assertSee('Komentar pertama');
        $this->getJson($poll)->assertOk()->assertJsonPath('count',0);

        $this->actingAs($actor)->postJson(route('wiscoverse.feed.react',[$post,'like']))->assertOk();
        $this->postJson(route('wiscoverse.feed.react',[$post,'like']))->assertOk();
        $this->post(route('wiscoverse.feed.comment',$post),['body'=>'Komentar kedua'])->assertRedirect();
        $this->post(route('wiscoverse.feed.comment',$post),['body'=>'Komentar ketiga'])->assertRedirect();
        $this->actingAs($owner)->getJson($poll)->assertOk()->assertJsonPath('count',2);
        $this->actingAs($actor)->postJson(route('wiscoverse.feed.react',[$post,'like']))->assertOk();
        $comment = $post->comments()->where('body','Komentar kedua')->firstOrFail();
        $this->delete(route('wiscoverse.feed.comment.destroy',$comment))->assertRedirect();
        $this->actingAs($owner)->getJson($poll)->assertOk()->assertJsonPath('count',1);
        $this->postJson(route('wiscoverse.feed.react',[$post,'like']))->assertOk();
        $this->post(route('wiscoverse.feed.comment',$post),['body'=>'Komentar diri sendiri'])->assertRedirect();
        $this->getJson($poll)->assertOk()->assertJsonPath('count',1);
        $this->delete(route('wiscoverse.feed.destroy',$post))->assertRedirect();
        $this->getJson($poll)->assertOk()->assertJsonPath('count',0);
    }

    public function test_video_knowledge_only_accepts_youtube_links(): void
    {
        Storage::fake('local');
        $user = User::factory()->withCompleteParticipantProfile()->create(['role'=>'participant']);
        $this->actingAs($user)->get(route('wiscoverse.create'))->assertOk()
            ->assertSee('Tautan YouTube')->assertDontSee('name="video_file"',false);
        $payload = ['title'=>'Video KMS','summary'=>'Rangkuman','knowledge_date'=>today()->format('Y-m-d'),'visibility'=>'public'];
        $this->post(route('wiscoverse.store'),$payload + ['video'=>'https://example.org/video.mp4'])->assertSessionHasErrors('video');
        $this->post(route('wiscoverse.store'),$payload + ['video_file'=>UploadedFile::fake()->create('video.mp4',20,'video/mp4')])->assertSessionHasErrors('video_file');
        $this->post(route('wiscoverse.store'),$payload + ['video'=>'https://www.youtube.com/watch?v=abcdefghijk'])->assertSessionHasNoErrors();
        $entry = WiscoverseKnowledge::firstOrFail();
        $this->assertSame('https://www.youtube-nocookie.com/embed/abcdefghijk',$entry->youtubeEmbedUrl());
        $this->get(route('wiscoverse.show',$entry))->assertOk()->assertSee('https://www.youtube-nocookie.com/embed/abcdefghijk');
    }

    public function test_keyword_hashtags_and_related_content_follow_knowledge_visibility(): void
    {
        $owner = User::factory()->withCompleteParticipantProfile()->create(['role'=>'participant','profile_category'=>'asn']);
        $visitor = User::factory()->withCompleteParticipantProfile()->create(['role'=>'participant','profile_category'=>'public']);
        $category = \App\Models\WiscoverseCategory::create(['name'=>'Kategori Terkait']);
        $different = \App\Models\WiscoverseCategory::create(['name'=>'Kategori Lain']);
        $base = ['user_id'=>$owner->id,'summary'=>'Isi rangkuman','knowledge_date'=>today(),'contents'=>['text'=>'Isi'],'status'=>'published','published_at'=>now(),'category_id'=>$category->id,'visibility'=>'public'];
        $entry = WiscoverseKnowledge::create($base + ['title'=>'Pengetahuan Utama','keywords'=>'#ASN, #Digital']);
        $related = WiscoverseKnowledge::create($base + ['title'=>'Pengetahuan Satu Kategori']);
        WiscoverseKnowledge::create(array_replace($base,['title'=>'Pengetahuan Kategori Berbeda','category_id'=>$different->id]));
        WiscoverseKnowledge::create(array_replace($base,['title'=>'Pengetahuan ASN Terbatas','visibility'=>'asn']));
        WiscoverseKnowledge::create(array_replace($base,['title'=>'Pengetahuan Draft','status'=>'draft']));
        $this->actingAs($visitor)->get(route('wiscoverse.show',[$entry,'from'=>'home','page'=>1]))->assertOk()
            ->assertSee('Related Content')->assertSee($related->title)->assertDontSee('Pengetahuan Kategori Berbeda')
            ->assertDontSee('Pengetahuan ASN Terbatas')->assertDontSee('Pengetahuan Draft')->assertSee('#ASN');
        $this->actingAs($owner)->get(route('wiscoverse.create'))->assertOk()->assertSee('Tekan Enter untuk menambahkan tagar.');
        $this->post(route('wiscoverse.store'),['title'=>'Tagar baru','summary'=>'Rangkuman','knowledge_date'=>today()->format('Y-m-d'),'visibility'=>'public','text'=>'Isi','keywords'=>'ASN, #asn, Pemerintah Digital'])->assertSessionHasNoErrors();
        $created = WiscoverseKnowledge::where('title','Tagar baru')->firstOrFail();
        $this->assertSame('#ASN, #Pemerintah_Digital',$created->keywords);
    }

    public function test_pdf_documents_open_directly_and_non_pdf_uploads_are_rejected(): void
    {
        Storage::fake('local');
        $user = User::factory()->withCompleteParticipantProfile()->create(['role'=>'participant']);
        $data = ['title'=>'Dokumen PDF','summary'=>'Rangkuman','knowledge_date'=>today()->format('Y-m-d'),'visibility'=>'public'];
        $this->actingAs($user)->get(route('wiscoverse.create'))->assertOk()->assertSee('Unggah dokumen PDF');
        $this->post(route('wiscoverse.store'),$data + ['documents'=>[UploadedFile::fake()->image('bukan-pdf.png')]])->assertSessionHasErrors('documents.0');
        $this->post(route('wiscoverse.store'),$data + ['innovation'=>UploadedFile::fake()->image('inovasi.png')])->assertSessionHasErrors('innovation');
        $this->post(route('wiscoverse.store'),$data + ['documents'=>[UploadedFile::fake()->createWithContent('materi.pdf',"%PDF-1.4\n%%EOF\n")]])->assertSessionHasNoErrors();
        $entry = WiscoverseKnowledge::firstOrFail();
        $preview = route('wiscoverse.preview',[$entry,0]);
        $this->get(route('wiscoverse.show',$entry))->assertOk()
            ->assertSee('class="wis-pdf-reader"',false)->assertSee($preview.'#view=FitH')->assertDontSee('Baca PDF');
        $this->get($preview)->assertOk();
    }
}
