<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\InstitutionMunicipality;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProfileIdentityFieldsTest extends TestCase
{
    use RefreshDatabase;

    private function payload(array $overrides=[]): array
    {
        $institution=\App\Models\Institution::firstOrCreate(['name'=>'BPSDM Jawa Barat'],['is_active'=>true]);
        $status=\App\Models\EmploymentStatus::where('code',$overrides['status_kepegawaian']??'PNS')->firstOrFail();
        return array_merge([
            'institution_id'=>$institution->id,'employment_status_id'=>$status->id,
            'name'=>'Budi Profil','user_type'=>'peserta','nip'=>'199001012020011001','nik'=>'3201010101900001',
            'whatsapp'=>'628123456789','gender'=>'Laki-Laki','birth_place'=>'Bandung',
            'birth_date'=>'1990-01-01','jabatan'=>'Analis SDM','golongan'=>'III/a',
            'instansi'=>'BPSDM Jawa Barat','status_kepegawaian'=>'PNS','provinsi'=>'JAWA BARAT',
            'kota'=>'KOTA BANDUNG','kecamatan'=>'COBLONG','kelurahan'=>'DAGO',
            'address'=>'Jl. Ir. H. Juanda No. 1, Bandung','latitude'=>'-6.8914800','longitude'=>'107.6106600',
        ],$overrides);
    }

    public function test_saved_profile_categories_are_visible_to_users_and_admins(): void
    {
        $asn = User::factory()->withCompleteParticipantProfile()->create(['role' => 'participant', 'profile_category' => 'asn']);
        $public = User::factory()->withCompleteParticipantProfile()->create(['role' => 'participant', 'profile_category' => 'public']);
        $legacy = User::factory()->create(['role' => 'participant', 'profile_category' => null]);
        $admin = User::factory()->create(['role' => 'superadmin']);

        $this->actingAs($asn)->get(route('profile.edit'))->assertOk()
            ->assertSeeText('Kategori pengguna')->assertSeeText('ASN')->assertDontSeeText('Masyarakat (Non-ASN)')->assertDontSeeText('Simpan Kategori');
        $this->actingAs($public)->get(route('profile.edit'))->assertOk()->assertSeeText('Masyarakat (Non-ASN)');
        $this->actingAs($legacy)->get(route('profile.edit'))->assertRedirect(route('participant.profile.complete'));
        $this->actingAs($admin)->get(route('users.index'))->assertOk()
            ->assertViewHas('profileCategoryCounts', fn ($counts) => (int) $counts['asn'] === 1 && (int) $counts['public'] === 1 && $counts->count() === 2)
            ->assertSee('Ringkasan kategori profil')->assertSeeText('Kategori pengguna')->assertSeeText('Masyarakat (Non-ASN)')->assertSeeText('Belum dipilih');
    }

    public function test_incomplete_participant_must_finish_profile_before_accessing_learning(): void
    {
        $user = User::factory()->create([
            'role' => 'participant', 'must_complete_profile' => false, 'must_change_password' => false,
        ]);
        $profileUrl = route('participant.profile.complete');
        $this->actingAs($user);

        foreach ([
            route('participant.sistapraja'),
            route('participant.my-talenta-jabar'),
            route('participant.training.show', 1),
            route('wiscoverse.index'),
            route('profile.edit'),
        ] as $url) {
            $this->get($url)->assertRedirect($profileUrl);
        }
        $this->getJson(route('wiscoverse.index'))->assertForbidden()
            ->assertJsonPath('profile_url', $profileUrl)->assertJsonPath('missing_profile_fields.nik', 'NIK (16 digit)');
        $this->get($profileUrl)->assertOk()
            ->assertSee('Data profil yang masih perlu dilengkapi')
            ->assertSee('Kategori pengguna (ASN atau Masyarakat)')
            ->assertSee('Alamat lengkap tempat tinggal');

        $this->post(route('participant.profile.store'), $this->payload([
            'profile_category' => 'public', 'profile_residence' => 'west_java',
        ]))->assertSessionHasNoErrors()->assertRedirect(route('participant.dashboard'));

        $this->get(route('participant.my-talenta-jabar'))->assertOk();
        $this->get(route('wiscoverse.index'))->assertOk();

        $user->update(['address' => null]);
        $this->getJson(route('wiscoverse.index'))->assertForbidden()
            ->assertJsonCount(1, 'missing_profile_fields')
            ->assertJsonPath('missing_profile_fields.address', 'Alamat lengkap tempat tinggal');
    }

    public function test_public_participant_can_complete_and_update_profile_without_employment_fields(): void
    {
        $user = User::factory()->create(['role' => 'participant']);
        $payload = $this->payload([
            'profile_category' => 'public',
            'profile_residence' => 'outside_west_java',
        ]);

        $this->actingAs($user)->post(route('participant.profile.store'), $payload)
            ->assertSessionHasErrors('profile_residence');

        $payload = array_replace($payload, [
            'provinsi' => 'JAWA TENGAH',
            'kota' => 'KOTA SEMARANG',
            'kecamatan' => 'BANYUMANIK',
            'kelurahan' => 'SRONDOL WETAN',
            'address' => 'Jl. Contoh, Semarang',
        ]);
        foreach (['nip', 'employment_status_id', 'jabatan', 'golongan', 'institution_id'] as $field) {
            unset($payload[$field]);
        }

        $this->post(route('participant.profile.store'), $payload)
            ->assertSessionHasNoErrors()->assertRedirect(route('participant.dashboard'));

        $user->refresh();
        $this->assertSame('public', $user->profile_category);
        $this->assertSame($payload['nik'], $user->nip_nik);
        $this->assertSame('JAWA TENGAH', $user->provinsi);
        $this->assertNull($user->nip);
        $this->assertNull($user->institution_id);
        $this->assertNull($user->employment_status_id);

        $this->get(route('profile.edit'))->assertOk()
            ->assertDontSee('name="nip"', false)
            ->assertDontSee('name="employment_status_id"', false);
        $this->put(route('profile.update'), $payload)
            ->assertSessionHasNoErrors();
        $this->assertSame($payload['nik'], $user->fresh()->nip_nik);
    }

    public function test_complete_profile_saves_identity_and_address_fields(): void
    {
        $user = User::factory()->create([
            'role' => 'participant',
            'nip_nik' => null,
            'address' => 'Alamat lama',
            'latitude' => -6.9,
            'longitude' => 107.6,
        ]);

        $this->actingAs($user)->get(route('participant.profile.complete'))
            ->assertOk()->assertSee('name="birth_place"',false)->assertSee('name="birth_date"',false)
            ->assertSee('name="golongan"',false)
            ->assertSee('<textarea id="profileAddress" name="address" class="form-control"', false)
            ->assertSee('Alamat lama</textarea>', false)
            ->assertDontSee('name="latitude"', false)
            ->assertDontSee('name="longitude"', false)
            ->assertDontSee('leaflet', false)
            ->assertDontSee('name="user_type"',false)->assertSee('data-go-step="3"',false)
            ->assertSee('id="provinsi" name="provinsi"', false)
            ->assertSee('id="kabupaten" name="kota"', false)
            ->assertSee('id="kecamatan" name="kecamatan"', false)
            ->assertSee('id="kelurahan" name="kelurahan"', false)
            ->assertDontSee('name="password"', false)
            ->assertDontSee('id="profileStepper"', false);

        $address = "Jl. Ir. H. Juanda No. 1, Bandung\nRT 01/RW 02";
        $payload = $this->payload(['address' => $address, 'profile_category' => 'asn', 'profile_residence' => 'west_java']);
        unset($payload['latitude'], $payload['longitude']);

        $this->from(route('participant.profile.complete'))
            ->post(route('participant.profile.store'), array_replace($payload, ['address' => '']))
            ->assertRedirect(route('participant.profile.complete'))
            ->assertSessionHasErrors('address');
        $this->post(route('participant.profile.store'), $payload)
            ->assertSessionHasNoErrors()->assertRedirect(route('participant.dashboard'));

        $user->refresh();
        $this->assertSame('199001012020011001', $user->nip);
        $this->assertSame('3201010101900001', $user->nik);
        $this->assertSame($user->nip, $user->nip_nik);
        $this->assertSame('province', $user->institution_scope);
        $this->assertSame('Bandung',$user->birth_place);
        $this->assertSame('1990-01-01',$user->birth_date->format('Y-m-d'));
        $this->assertSame('III/a',$user->golongan);
        $this->assertSame($address, $user->address);
        $this->assertSame(-6.9, $user->latitude);
        $this->assertSame(107.6, $user->longitude);
    }

    public function test_profile_requires_nested_institution_units_when_available(): void
    {
        $user = User::factory()->create(['role' => 'participant']);
        $payload = $this->payload();
        $root = \App\Models\Institution::findOrFail($payload['institution_id']);
        $branch = \App\Models\InstitutionUnit::create(['institution_id' => $root->id, 'name' => 'KCD I']);
        $school = \App\Models\InstitutionUnit::create(['institution_id' => $root->id, 'parent_id' => $branch->id, 'name' => 'SMAN 1 Surade']);
        $foreign = \App\Models\Institution::create(['name' => 'Instansi Lain Uji']);
        $foreignUnit = \App\Models\InstitutionUnit::create(['institution_id' => $foreign->id, 'name' => 'Unit Lain']);
        $this->actingAs($user)->get(route('participant.profile.complete'))->assertOk()->assertSee('SMAN 1 Surade');
        $this->post(route('participant.profile.store'), $payload)->assertSessionHasErrors('institution_unit_id');
        $this->post(route('participant.profile.store'), $payload + ['institution_unit_id' => $branch->id])->assertSessionHasErrors('institution_unit_id');
        $this->post(route('participant.profile.store'), $payload + ['institution_unit_id' => $foreignUnit->id])
            ->assertSessionHasErrors('institution_unit_id');
        $this->post(route('participant.profile.store'), $payload + ['institution_unit_id' => $school->id])
            ->assertSessionHasNoErrors();
        $this->assertEquals($school->id, $user->fresh()->institution_unit_id);
        $this->assertEquals($root->id, $user->fresh()->institution_id);
        $this->assertSame($root->name, $user->fresh()->instansi);
        $this->get(route('profile.edit'))->assertOk()->assertSee('SMAN 1 Surade');
        $this->put(route('profile.update'), $payload + ['institution_unit_id' => $branch->id])->assertSessionHasErrors('institution_unit_id');
        $this->put(route('profile.update'), $payload + ['institution_unit_id' => null])->assertSessionHasErrors('institution_unit_id');
        $this->assertEquals($school->id, $user->fresh()->institution_unit_id);
        $unitWithoutChild = \App\Models\InstitutionUnit::create(['institution_id' => $root->id, 'name' => 'KCD II']);
        $this->put(route('profile.update'), $payload + ['institution_unit_id' => $unitWithoutChild->id])->assertSessionHasNoErrors();
        $this->assertEquals($unitWithoutChild->id, $user->fresh()->institution_unit_id);
        $other = \App\Models\Institution::create(['name' => 'Instansi Tanpa Unit']);
        $this->put(route('profile.update'), array_replace($payload, ['institution_id' => $other->id, 'institution_unit_id' => null]))->assertSessionHasNoErrors();
        $this->assertNull($user->fresh()->institution_unit_id);
    }

    public function test_master_imports_nested_units_and_prevents_circular_structure(): void
    {
        $admin = User::factory()->create(['role' => 'superadmin']);
        $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
        $spreadsheet->getActiveSheet()->fromArray([
            ['Nama Perangkat Daerah', 'Unit Kerja', 'Subunit Kerja', 'Urutan', 'Status Aktif'],
            ['Dinas Pendidikan Uji', 'KCD I', 'SMAN 1 Surade', 1, 'Ya'],
            ['Dinas Pendidikan Uji', 'KCD I', 'MAN Surade', 2, 'Ya'],
            ['Sekretariat Daerah Uji', 'Biro Organisasi', '', 1, 'Ya'],
        ]);
        ob_start();
        (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet))->save('php://output');
        $content = ob_get_clean();
        $import = route('workforce-masters.institutions.import');
        $this->actingAs($admin)->get(route('workforce-masters.institutions.template'))->assertDownload('template-import-perangkat-daerah.xlsx');
        for ($attempt = 0; $attempt < 2; $attempt++) {
            $this->post($import, ['file' => \Illuminate\Http\UploadedFile::fake()->createWithContent('instansi.xlsx', $content)])
                ->assertSessionHasNoErrors()->assertSessionHas('success');
        }
        $root = \App\Models\Institution::where('name', 'Dinas Pendidikan Uji')->sole();
        $branch = \App\Models\InstitutionUnit::where('institution_id', $root->id)->whereNull('parent_id')->sole();
        $this->assertSame('KCD I', $branch->name);
        $this->assertSame(2, $branch->children()->count());
        $school = $branch->children()->where('name', 'SMAN 1 Surade')->sole();
        $unitsUrl = route('workforce-masters.units.index', $root);
        $this->get(route('workforce-masters.index', ['tab' => 'instansi']))
            ->assertOk()->assertSee($unitsUrl)->assertDontSee('SMAN 1 Surade');
        $this->get(route('workforce-masters.index', ['tab' => 'instansi', 'institution' => $root->id]))
            ->assertRedirect($unitsUrl);
        $this->get($unitsUrl)->assertOk()->assertSee('SMAN 1 Surade')
            ->assertSee(route('workforce-masters.units.subunit.store', $branch))
            ->assertDontSee('name="parent_id"', false)->assertDontSee('name="sort_order"', false);
        $this->put(route('workforce-masters.units.update', $branch), ['name' => 'KCD I', 'parent_id' => $school->id, 'is_active' => 1])
            ->assertSessionHasErrors('parent_id');
        $this->post(route('workforce-masters.units.store', $root), ['name' => 'KCD II', 'parent_id' => $branch->id])
            ->assertSessionHasErrors('parent_id');
        $this->post(route('workforce-masters.units.store', $root), ['name' => 'KCD II', 'sort_order' => 99])
            ->assertSessionHasNoErrors()->assertRedirect($unitsUrl);
        $other = \App\Models\InstitutionUnit::where('institution_id', $root->id)->where('name', 'KCD II')->sole();
        $this->assertEquals($branch->sort_order + 1, $other->sort_order);
        $this->post(route('workforce-masters.units.subunit.store', $branch), ['name' => 'SMAN 2 Surade'])
            ->assertSessionHasNoErrors()->assertRedirect(route('workforce-masters.units.index', ['institution' => $root, 'open' => $branch->id]));
        $this->assertSame(3, $branch->children()->count());
        $this->assertEquals(3, $branch->children()->where('name', 'SMAN 2 Surade')->sole()->sort_order);
        $this->assertEquals(2, \App\Models\InstitutionUnit::where('institution_id', $root->id)->whereNull('parent_id')->count());
        $this->delete(route('workforce-masters.units.destroy', $branch))->assertSessionHas('error');
        $this->assertDatabaseHas('institution_units', ['id' => $branch->id]);
    }

    public function test_profile_saves_manual_institutions_and_clears_unrelated_master_ids(): void
    {
        $user = User::factory()->create(['role' => 'participant']);
        $municipality = InstitutionMunicipality::where('name', 'Kabupaten Bandung')->firstOrFail();
        $payload = $this->payload([
            'institution_scope' => 'municipality',
            'institution_municipality_id' => $municipality->id,
            'institution_name' => 'Dinas Pendidikan Kabupaten Bandung',
        ]);

        $this->actingAs($user)->get(route('participant.profile.complete'))
            ->assertOk()->assertSee('Pemerintah Kabupaten/Kota Jawa Barat')->assertSee($municipality->name);
        $this->post(route('participant.profile.store'), array_replace($payload, ['institution_name' => '']))
            ->assertSessionHasErrors('institution_name');
        $this->post(route('participant.profile.store'), $payload)
            ->assertSessionHasNoErrors()->assertRedirect(route('participant.dashboard'));

        $user->refresh();
        $this->assertSame('municipality', $user->institution_scope);
        $this->assertEquals($municipality->id, $user->institution_municipality_id);
        $this->assertSame('Dinas Pendidikan Kabupaten Bandung', $user->instansi);
        $this->assertNull($user->institution_id);
        $this->assertSame('KOTA BANDUNG', $user->kota);

        $this->put(route('profile.update'), array_replace($payload, [
            'institution_scope' => 'outside_province',
            'institution_external_option_id' => \App\Models\InstitutionExternalOption::where('kind', 'outside_province')->where('name', 'Jawa Tengah')->sole()->id,
            'institution_name' => 'Universitas Contoh',
        ]))->assertSessionHasNoErrors()->assertSessionHas('profile_saved');
        $user->refresh();
        $this->assertSame('outside_province', $user->institution_scope);
        $this->assertSame('Universitas Contoh', $user->instansi);
        $this->assertNull($user->institution_municipality_id);
    }

    public function test_profile_supports_ministry_and_outside_province_institution_scopes(): void
    {
        $user = User::factory()->create(['role' => 'participant', 'institution_scope' => 'other', 'instansi' => 'Instansi Lama']);
        $ministry = \App\Models\InstitutionExternalOption::where('kind', 'ministry')->where('name', 'Kementerian Kesehatan')->sole();
        $province = \App\Models\InstitutionExternalOption::where('kind', 'outside_province')->where('name', 'Jawa Tengah')->sole();
        $payload = $this->payload();
        $this->actingAs($user)->get(route('participant.profile.complete'))->assertOk()
            ->assertSee('Lingkup Kementerian')->assertSee('Luar Jawa Barat')->assertSee('Instansi Lama')
            ->assertDontSee('Instansi/Lembaga Lainnya');
        $this->post(route('participant.profile.store'), array_replace($payload, ['institution_scope' => 'other']))
            ->assertSessionHasErrors('institution_scope');
        $this->post(route('participant.profile.store'), array_replace($payload, [
            'institution_scope' => 'ministry', 'institution_external_option_id' => $province->id,
        ]))->assertSessionHasErrors('institution_external_option_id');
        $this->post(route('participant.profile.store'), array_replace($payload, [
            'institution_scope' => 'ministry', 'institution_external_option_id' => $ministry->id,
        ]))->assertSessionHasNoErrors();
        $this->assertSame($ministry->name, $user->fresh()->instansi);
        $this->assertNull($user->fresh()->institution_id);
        $this->assertEquals($ministry->id, $user->fresh()->institution_external_option_id);
        $this->get(route('profile.edit'))->assertOk()->assertSee('Nama Kementerian')->assertSee('Kementerian Kesehatan');
        $this->put(route('profile.update'), array_replace($payload, [
            'institution_scope' => 'outside_province', 'institution_external_option_id' => $province->id, 'institution_name' => '',
        ]))->assertSessionHasErrors('institution_name');
        $this->put(route('profile.update'), array_replace($payload, [
            'institution_scope' => 'outside_province', 'institution_external_option_id' => $province->id, 'institution_name' => 'Dinas Pendidikan Jawa Tengah',
        ]))->assertSessionHasNoErrors();
        $this->assertEquals($province->id, $user->fresh()->institution_external_option_id);
        $this->assertSame('Dinas Pendidikan Jawa Tengah', $user->fresh()->instansi);
        $this->assertSame('JAWA BARAT', $user->fresh()->provinsi);
        $this->put(route('profile.update'), $payload)->assertSessionHasNoErrors();
        $this->assertNull($user->fresh()->institution_external_option_id);
    }

    public function test_superadmin_manages_ministry_and_outside_province_options(): void
    {
        $admin = User::factory()->create(['role' => 'superadmin']);
        $url = route('workforce-masters.index', ['tab' => 'instansi', 'scope' => 'kementerian']);
        $this->actingAs($admin)->get($url)->assertOk()->assertSee('Kementerian Kesehatan')->assertDontSee('Daftar Perangkat Daerah/Instansi');
        $this->post(route('workforce-masters.external.store', 'ministry'), ['name' => 'Kementerian Uji'])->assertRedirect($url);
        $option = \App\Models\InstitutionExternalOption::where('name', 'Kementerian Uji')->sole();
        $user = User::factory()->withCompleteParticipantProfile()->create(['role' => 'participant', 'institution_scope' => 'ministry', 'institution_external_option_id' => $option->id, 'instansi' => $option->name]);
        $this->put(route('workforce-masters.external.update', $option), ['name' => 'Kementerian Uji Baru', 'is_active' => 1])->assertRedirect($url);
        $this->assertSame('Kementerian Uji Baru', $user->fresh()->instansi);
        $this->delete(route('workforce-masters.external.destroy', $option))->assertSessionHas('error');
        $this->get(route('workforce-masters.index', ['tab' => 'instansi', 'scope' => 'luar-jabar']))->assertOk()->assertSee('Jawa Tengah');
        $this->post(route('workforce-masters.external.store', 'outside_province'), ['name' => 'Jawa Barat'])->assertSessionHasErrors('name');
        $this->actingAs($user)->post(route('workforce-masters.external.store', 'ministry'), ['name'=>'Tidak diizinkan'])->assertForbidden();
    }

    public function test_superadmin_manages_municipalities_and_inactive_options_are_rejected(): void
    {
        $admin = User::factory()->create(['role' => 'superadmin']);
        $this->actingAs($admin)->get(route('workforce-masters.index'))->assertOk()->assertSee('Kabupaten/Kota Jawa Barat');
        $this->post(route('workforce-masters.municipalities.store'), ['name' => 'Kota Uji'])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('workforce-masters.index', ['tab' => 'kabupaten-kota']));
        $municipality = InstitutionMunicipality::where('name', 'Kota Uji')->firstOrFail();
        $this->put(route('workforce-masters.municipalities.update', $municipality), [
            'name' => 'Kota Uji Baru',
            'is_active' => false,
        ])->assertSessionHasNoErrors()->assertRedirect(route('workforce-masters.index', ['tab' => 'kabupaten-kota']));
        $this->assertFalse($municipality->fresh()->is_active);

        $participant = User::factory()->create(['role' => 'participant']);
        $this->actingAs($participant)->post(route('participant.profile.store'), $this->payload([
            'institution_scope' => 'municipality',
            'institution_municipality_id' => $municipality->id,
            'institution_name' => 'Instansi Uji',
        ]))->assertSessionHasErrors('institution_municipality_id');
    }

    public function test_workforce_master_saves_institution_and_status_on_their_respective_tabs(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'superadmin']));

        $institutions = route('workforce-masters.index', ['tab' => 'instansi']);
        $this->get($institutions)->assertOk()->assertSee('Daftar Perangkat Daerah/Instansi')
            ->assertDontSee('Kabupaten/Kota Jawa Barat');
        $this->post(route('workforce-masters.institutions.store'), ['name' => 'Instansi Uji'])
            ->assertSessionHasNoErrors()->assertRedirect($institutions);

        $statuses = route('workforce-masters.index', ['tab' => 'status-kepegawaian']);
        $this->get($statuses)->assertOk()->assertSee('Tambah Status Kepegawaian')
            ->assertDontSee('Daftar Perangkat Daerah/Instansi');
        $this->post(route('workforce-masters.statuses.store'), ['name' => 'Status Uji', 'code' => 'UJI'])
            ->assertSessionHasNoErrors()->assertRedirect($statuses);
    }

    public function test_public_registration_ignores_requested_role_and_defaults_to_participant(): void
    {
        foreach ([null, 'narasumber', 'mitra', 'superadmin'] as $requestedType) {
            $user = User::factory()->create(['role' => 'participant', 'user_type' => null]);
            $payload = $this->payload(['nip' => str_pad((string)$user->id, 18, '1', STR_PAD_LEFT), 'nik' => str_pad((string)$user->id, 16, '2', STR_PAD_LEFT)]);
            unset($payload['user_type']);
            if ($requestedType !== null) $payload['user_type'] = $requestedType;
            $this->actingAs($user)->post(route('participant.profile.store'), $payload)
                ->assertSessionHasNoErrors()->assertRedirect(route('participant.dashboard'));
            $this->assertSame('participant', $user->fresh()->role);
            $this->assertSame('peserta', $user->fresh()->user_type);
            $this->assertSame('approved', $user->fresh()->user_type_status);
        }
    }

    public function test_completion_requires_both_identifiers_with_valid_lengths_and_unique_values(): void
    {
        $user = User::factory()->create(['role' => 'participant']);
        $this->actingAs($user);
        foreach ([['nip'=>''], ['nik'=>''], ['nip'=>'123'], ['nik'=>'123'], ['nip'=>'abcdefghijklmnopqr']] as $invalid) {
            $this->post(route('participant.profile.store'), $this->payload($invalid))
                ->assertSessionHasErrors(array_keys($invalid));
        }
        User::factory()->create(['nip'=>'199001012020011001', 'nik'=>'3201010101900001']);
        $this->post(route('participant.profile.store'), $this->payload())->assertSessionHasErrors(['nip', 'nik']);
        $this->assertNull($user->fresh()->nip);
        $this->assertNull($user->fresh()->nik);
    }

    public function test_imported_participant_can_search_village_while_completing_profile(): void
    {
        \Illuminate\Support\Facades\Cache::flush();
        \Illuminate\Support\Facades\Http::fake(['https://nominatim.openstreetmap.org/search*' => \Illuminate\Support\Facades\Http::response([
            ['name'=>'Desa Ciburial','display_name'=>'Ciburial, Bandung, Jawa Barat','lat'=>'-6.86','lon'=>'107.63','type'=>'village',
                'boundingbox'=>['-6.87', '-6.85', '107.62', '107.64']],
        ])]);
        $user = User::factory()->create(['role'=>'participant','must_complete_profile'=>true,'must_change_password'=>true]);
        $this->actingAs($user)->getJson(route('profile.address-search', ['q'=>'Desa Ciburial']))
            ->assertOk()->assertJsonPath('data.0.name', 'Desa Ciburial')
            ->assertJsonPath('data.0.boundingbox', ['-6.87', '-6.85', '107.62', '107.64']);
    }

    public function test_profile_page_renders_for_participant_and_admin(): void
    {
        foreach (['participant', 'superadmin'] as $role) {
            $factory = User::factory();
            $user = ($role === 'participant' ? $factory->withCompleteParticipantProfile() : $factory)->create(['role' => $role]);
            $response = $this->actingAs($user)->get(route('profile.edit'))->assertOk();
            if ($role === 'participant') {
                $response->assertSee('name="nip"', false)->assertSee('name="nik"', false)->assertDontSee('name="nip_nik"', false);
                $this->assertMatchesRegularExpression('/container-p-y"\s+data-profile-mode="view"/', $response->getContent());
                $response->assertSee('Edit Profil')
                    ->assertSee('id="profileFields" disabled', false)->assertSee('id="profilePasswordFields" disabled', false);
            } else {
                $this->assertDoesNotMatchRegularExpression('/container-p-y"\s+data-profile-mode=/', $response->getContent());
                $response->assertDontSee('id="profileFields" disabled', false);
            }
        }
    }

    public function test_participant_profile_update_saves_both_identifiers_and_keeps_them_required(): void
    {
        $user = User::factory()->withCompleteParticipantProfile()->create(['role' => 'participant', 'latitude' => -6.9, 'longitude' => 107.6]);
        $address = "Jl. Ir. H. Juanda No. 1, Bandung\nRT 01/RW 02";
        $payload = $this->payload(['address' => $address]);
        unset($payload['latitude'], $payload['longitude']);

        $this->actingAs($user)->put(route('profile.update'), array_replace($payload, ['nik' => '', 'address' => '']))
            ->assertSessionHasErrors(['nik', 'address']);
        $this->get(route('profile.edit'))->assertOk()->assertSee('data-profile-mode="edit"', false)
            ->assertDontSee('id="profileFields" disabled', false)
            ->assertSee('<textarea id="profileAddress" name="address" class="form-control"', false)
            ->assertDontSee('id="searchAddressButton"', false)
            ->assertDontSee('id="profileEditLocationMap"', false)
            ->assertDontSee('name="latitude"', false)
            ->assertDontSee('name="longitude"', false);
        $this->from(route('profile.edit'))->put(route('profile.update'), $payload)
            ->assertSessionHasNoErrors()->assertSessionHas('profile_saved')->assertRedirect(route('profile.edit'));
        $this->get(route('profile.edit'))->assertOk()->assertSee('data-profile-mode="view"', false)
            ->assertSee('id="profileSavedModal"', false)->assertSee('Berhasil disimpan');
        $this->assertSame('199001012020011001', $user->fresh()->nip);
        $this->assertSame('3201010101900001', $user->fresh()->nik);
        $this->assertSame($user->fresh()->nip, $user->fresh()->nip_nik);
        $user->refresh();
        $this->assertSame($address, $user->address);
        $this->assertSame(-6.9, $user->latitude);
        $this->assertSame(107.6, $user->longitude);
    }

    public function test_profile_photo_is_replaced_on_save(): void
    {
        $disk = \Illuminate\Support\Facades\Storage::fake('public');
        $previous = 'avatars/foto-lama.jpg';
        $disk->put($previous, 'foto lama');
        $user = User::factory()->withCompleteParticipantProfile()->create(['role' => 'participant', 'profile_photo' => $previous]);

        $this->actingAs($user)->get(route('profile.edit'))->assertOk()
            ->assertSee('id="profilePhotoCropModal"', false);
        $disk->assertExists($previous);
        $this->put(route('profile.update'), $this->payload([
            'profile_photo' => \Illuminate\Http\UploadedFile::fake()->image('foto-profil.jpg', 512, 512),
        ]))->assertSessionHasNoErrors()->assertSessionHas('profile_saved');

        $disk->assertExists($user->fresh()->profile_photo);
        $disk->assertMissing($previous);
    }

    public function test_backfill_copies_only_unambiguous_legacy_identifiers(): void
    {
        $nip = User::factory()->create(['nip_nik'=>'198001012020011001']);
        $nik = User::factory()->create(['nip_nik'=>'3201010101800001']);
        $unknown = User::factory()->create(['nip_nik'=>'legacy-123']);
        $duplicate = User::factory()->create(['nip_nik'=>'198501012020011001']);
        User::factory()->create(['nip_nik'=>'198501012020011001']);
        $migration = require database_path('migrations/2026_11_17_151000_backfill_separate_profile_identifiers.php');
        $migration->up();
        $migration->up();
        $this->assertSame($nip->nip_nik, $nip->fresh()->nip);
        $this->assertNull($nip->fresh()->nik);
        $this->assertSame($nik->nip_nik, $nik->fresh()->nik);
        $this->assertNull($unknown->fresh()->nip);
        $this->assertNull($duplicate->fresh()->nip);
    }

    public function test_general_profile_update_saves_new_fields(): void
    {
        $user=User::factory()->create(['role'=>'superadmin','nip_nik'=>'OLD']);

        $this->actingAs($user)->put(route('profile.update'),$this->payload(['nip_nik'=>'199001012020011001','user_type'=>null,'golongan'=>'XIV','status_kepegawaian'=>'PPPK-PW']))
            ->assertRedirect()->assertSessionHas('success');

        $user->refresh();
        $this->assertSame('Bandung',$user->birth_place);
        $this->assertSame('XIV',$user->golongan);
        $this->assertSame('PPPK-PW',$user->status_kepegawaian);
        $this->assertSame('Jl. Ir. H. Juanda No. 1, Bandung',$user->address);
        $this->assertEqualsWithDelta(-6.89148,$user->latitude,0.000001);
    }

    public function test_authenticated_user_can_search_address_through_backend_proxy(): void
    {
        \Illuminate\Support\Facades\Cache::flush();
        \Illuminate\Support\Facades\Http::fake([
            'https://nominatim.openstreetmap.org/search*'=>\Illuminate\Support\Facades\Http::response([[
                    'name'=>'Jalan Ir. H. Juanda',
                    'display_name'=>'Jalan Ir. H. Juanda, Dago, Coblong, Kota Bandung, Jawa Barat',
                    'lat'=>'-6.89148',
                    'lon'=>'107.61066',
                    'type'=>'residential',
                ]],200),
        ]);
        $user=User::factory()->create(['role'=>'participant']);

        $this->actingAs($user)->getJson(route('profile.address-search',['q'=>'Jalan Ir. H. Juanda']))
            ->assertOk()
            ->assertJsonPath('data.0.display_name','Jalan Ir. H. Juanda, Dago, Coblong, Kota Bandung, Jawa Barat')
            ->assertJsonPath('data.0.lat',-6.89148);

        \Illuminate\Support\Facades\Http::assertSent(fn($request)=>
            str_starts_with($request->url(),'https://nominatim.openstreetmap.org/search')
            && $request['countrycodes']==='id'
            && filled($request->header('User-Agent')[0]??null)
        );
    }
}
