<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\Pengajar;
use App\Support\ProfileInstitution;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class ProfileController extends Controller
{
    /**
     * Menampilkan halaman edit profil
     */
    public function edit()
    {
        $user = Auth::user();
        if ($user->role === 'pengajar') {
            $user->load('pengajar');
        }
        $employmentStatuses = \App\Models\EmploymentStatus::where('is_active', true)->orderBy('sort_order')->get();
        $institutions = \App\Models\Institution::where('is_active', true)->orderBy('sort_order')->orderBy('name')->get();
        $isEvaluationTeamMember = \Illuminate\Support\Facades\DB::table('post_evaluation_team_user')
            ->where('user_id', $user->id)->exists();

        $municipalities = ProfileInstitution::municipalities($user);

        return view('profile.edit', compact('user', 'employmentStatuses', 'institutions', 'municipalities', 'isEvaluationTeamMember'));
    }

    public function chooseCategory(Request $request)
    {
        $user = $request->user();
        abort_unless($user->primaryRole() === 'participant', 403);

        $data = $request->validate([
            'profile_category' => ['required', Rule::in(array_keys(User::PROFILE_CATEGORIES))],
        ], [
            'profile_category.required' => 'Pilih ASN atau Masyarakat (Non-ASN).',
            'profile_category.in' => 'Pilih ASN atau Masyarakat (Non-ASN).',
        ]);

        $saved = User::whereKey($user->id)->whereNull('profile_category')
            ->update(['profile_category' => $data['profile_category']]);

        return to_route('profile.edit')->with($saved ? 'success' : 'error',
            $saved ? 'Kategori pengguna berhasil disimpan.' : 'Kategori pengguna sudah tersimpan.');
    }

    /**
     * Memproses update data profil (Umum & Pengajar beserta upload berkas)
     */
    public function update(Request $request)
    {
        $user = Auth::user();
        $isParticipant = $user->primaryRole() === 'participant';
        $isPublicParticipant = $isParticipant && $user->profile_category === 'public';

        if (!$isParticipant && !$request->has('institution_unit_id') && $request->integer('institution_id') === (int) $user->institution_id) {
            $request->merge(['institution_unit_id' => $user->institution_unit_id]);
        }

        // 1. Aturan validasi dasar (Ditambahkan field wilayah & kepegawaian)
        $rules = [
            'name'               => 'required|string|max:255',
            'whatsapp'           => 'required|numeric',
            'profile_photo'      => 'nullable|image|mimes:jpeg,png,jpg,webp|max:5120',
            'gender'             => 'required',
            'birth_place'        => 'required|string|max:255',
            'birth_date'         => 'required|date|before_or_equal:today',
            'employment_status_id' => 'required|exists:employment_statuses,id',
            'nip_nik'            => 'required|string|max:50',
            'jabatan'            => 'required|string|max:255',
            'golongan'           => 'nullable|in:I/a,II/a,II/b,II/c,II/d,III/a,III/b,III/c,III/d,IV/a,IV/b,IV/c,V,VI,VII,VIII,IX,X,XI,XII,XIII,XIV',
            'institution_id'     => 'required|exists:institutions,id',
            'institution_unit_id' => ProfileInstitution::unitRules($request, $user),
            'provinsi'           => 'required|string',
            'kota'               => 'required|string',
            'kecamatan'          => 'required|string',
            'kelurahan'          => 'required|string',
            'address'            => 'required|string|max:1000',
            'latitude'           => 'nullable|required_with:longitude|numeric|between:-90,90',
            'longitude'          => 'nullable|required_with:latitude|numeric|between:-180,180',
        ];

        if (!$isPublicParticipant) {
            $rules = array_replace($rules, ProfileInstitution::rules($request, $user));
        }
        if ($isParticipant) {
            unset($rules['nip_nik']);
            if ($isPublicParticipant) {
                unset($rules['employment_status_id'], $rules['institution_id'], $rules['institution_unit_id'], $rules['jabatan'], $rules['golongan']);
            } else {
                $rules['nip'] = ['required', 'digits:18', \Illuminate\Validation\Rule::unique('users', 'nip')->ignore($user->id), \Illuminate\Validation\Rule::unique('users', 'nip_nik')->ignore($user->id)];
            }
            $rules['nik'] = ['required', 'digits:16', \Illuminate\Validation\Rule::unique('users', 'nik')->ignore($user->id), \Illuminate\Validation\Rule::unique('users', 'nip_nik')->ignore($user->id)];
        }

        // Tambahan validasi khusus jika role adalah Pengajar
        if ($user->role === 'pengajar' && $request->has('pangkat_golongan')) {
            $rules = array_merge($rules, [
                'pangkat_golongan'   => 'required|string|max:100',
                'npwp'               => 'nullable|string|max:50',
                'nomor_rekening'     => 'required|numeric',
                'nama_bank'          => 'required|string|max:100',
                'nama_rekening'      => 'required|string|max:255',
                'file_cv'            => 'nullable|file|mimes:pdf|max:5120',
                'file_sertifikat'    => 'nullable|file|mimes:pdf|max:5120',
                'file_surat_tugas'   => 'nullable|file|mimes:pdf|max:5120',
            ]);
        }

        $validated = $request->validate($rules, [
            'institution_unit_id.required' => 'Pilih unit kerja yang tersedia pada instansi Anda.',
            'profile_photo.image'    => 'Foto profil harus berupa gambar.',
            'profile_photo.mimes'    => 'Foto profil harus berformat JPG, PNG, atau WebP.',
            'profile_photo.max'      => 'Ukuran foto profil maksimal 5 MB.',
            'file_cv.mimes'          => 'Berkas CV harus berformat PDF.',
            'file_sertifikat.mimes'  => 'Berkas Sertifikat harus berformat PDF.',
            'file_surat_tugas.mimes' => 'Berkas Surat Tugas harus berformat PDF.',
        ]);

        // 3. Simpan Data Profil Umum ke tabel Users
        $user->name               = $request->name;
        $user->whatsapp           = $request->whatsapp;
        if ($isParticipant) {
            $user->nip = $validated['nip'] ?? null;
            $user->nik = $request->nik;
            $user->nip_nik = $isPublicParticipant ? $validated['nik'] : $validated['nip'];
        } else {
            $user->nip_nik = $request->nip_nik;
        }
        $user->gender             = $request->gender;
        $user->birth_place        = $request->birth_place;
        $user->birth_date         = $request->birth_date;
        if (! $isPublicParticipant) {
            $user->jabatan = $request->jabatan;
            $user->golongan = $request->golongan;
            $employmentStatus = \App\Models\EmploymentStatus::where('is_active', true)->findOrFail($request->employment_status_id);
            $user->fill(ProfileInstitution::attributes($validated));
            $user->employment_status_id = $employmentStatus->id;
            $user->status_kepegawaian = $employmentStatus->name;
        }

        // BAGIAN PENTING: Simpan Data Wilayah
        $user->provinsi           = $request->provinsi;
        $user->kota               = $request->kota;
        $user->kecamatan          = $request->kecamatan;
        $user->kelurahan          = $request->kelurahan;
        $user->address            = $validated['address'];
        if (isset($validated['latitude'], $validated['longitude'])) {
            $user->latitude = $validated['latitude'];
            $user->longitude = $validated['longitude'];
        }

        // 4. Update Data Khusus Pengajar & Berkas Dokumen (Jika ada)
        if ($user->role === 'pengajar' && $request->has('pangkat_golongan')) {
            $pengajar = $user->pengajar ?? new \App\Models\Pengajar(['user_id' => $user->id]);

            if ($request->hasFile('file_cv')) {
                if ($pengajar->cv_path) Storage::disk('public')->delete($pengajar->cv_path);
                $pengajar->cv_path = $request->file('file_cv')->store('pengajar/cv', 'public');
            }

            if ($request->hasFile('file_sertifikat')) {
                if ($pengajar->sertifikat_path) Storage::disk('public')->delete($pengajar->sertifikat_path);
                $pengajar->sertifikat_path = $request->file('file_sertifikat')->store('pengajar/sertifikat', 'public');
            }

            if ($request->hasFile('file_surat_tugas')) {
                if ($pengajar->surat_tugas_path) Storage::disk('public')->delete($pengajar->surat_tugas_path);
                $pengajar->surat_tugas_path = $request->file('file_surat_tugas')->store('pengajar/surat_tugas', 'public');
            }

            $pengajar->pangkat_golongan   = $request->pangkat_golongan;
            $pengajar->instansi           = $user->instansi;
            $pengajar->npwp               = $request->npwp;
            $pengajar->nama_bank          = $request->nama_bank;
            $pengajar->nomor_rekening     = $request->nomor_rekening;
            $pengajar->nama_rekening      = $request->nama_rekening;
            $pengajar->save();
        }

        $previousPhoto = $user->profile_photo;
        $newPhoto = null;
        if ($request->hasFile('profile_photo')) {
            $newPhoto = $request->file('profile_photo')->store('avatars', 'public');
            if ($newPhoto === false) {
                return back()->withInput()->withErrors(['profile_photo' => 'Foto profil gagal disimpan. Silakan coba lagi.']);
            }
            $user->profile_photo = $newPhoto;
        }

        try {
            $user->save();
        } catch (\Throwable $exception) {
            if ($newPhoto) Storage::disk('public')->delete($newPhoto);
            throw $exception;
        }
        if ($newPhoto && $previousPhoto) {
            Storage::disk('public')->delete($previousPhoto);
        }

        // 5. Otomatis Update tabel Participants (Sinkronisasi NIP)
        \App\Models\Participant::where('user_id', $user->id)->update([
            'nip_nik'            => $user->nip_nik,
            'name'               => $user->name,
            'gender'             => $user->gender,
            'jabatan'            => $user->jabatan,
            'instansi'           => $user->instansi,
            'provinsi'           => $user->provinsi,
            'kabupaten_kota'     => $user->kota,
            'kecamatan'          => $user->kecamatan,
            'kelurahan'          => $user->kelurahan,
            'status_kepegawaian' => $user->status_kepegawaian,
        ]);

        $flash = $user->primaryRole() === 'participant' ? 'profile_saved' : 'success';

        return redirect()->back()->with($flash, 'Profil dan data wilayah berhasil diperbarui.');
    }


    public function searchAddress(Request $request)
    {
        $data=$request->validate(['q'=>'required|string|min:3|max:200']);
        $query=preg_replace('/\s+/u',' ',trim($data['q']));
        $cacheKey='profile-geocode-v2:'.sha1(mb_strtolower($query));

        try {
            $results=\Illuminate\Support\Facades\Cache::remember($cacheKey,now()->addDay(),function()use($query){
                return \Illuminate\Support\Facades\Cache::lock('nominatim-profile-geocode',10)->block(5,function()use($query){
                    $last=(float)\Illuminate\Support\Facades\Cache::get('nominatim-profile-geocode-last',0);
                    $wait=1-(microtime(true)-$last);
                    if($wait>0)usleep((int)ceil($wait*1000000));

                    try {
                        $response=\Illuminate\Support\Facades\Http::acceptJson()
                            ->withHeaders([
                                'User-Agent'=>config('services.nominatim.user_agent'),
                                'Accept-Language'=>'id',
                            ])
                            ->timeout(10)
                            ->get(rtrim(config('services.nominatim.base_url'),'/').'/search',[
                                'q'=>$query,
                                'format'=>'jsonv2',
                                'limit'=>5,
                                'countrycodes'=>'id',
                                'addressdetails'=>1,
                            ]);
                    } finally {
                        \Illuminate\Support\Facades\Cache::put('nominatim-profile-geocode-last',microtime(true),now()->addMinutes(10));
                    }

                    $response->throw();

                    return collect($response->json())->map(fn($item)=>[
                        'name'=>(string)($item['name']??str($item['display_name']??'')->before(',')),
                        'display_name'=>(string)($item['display_name']??''),
                        'lat'=>(float)($item['lat']??0),
                        'lon'=>(float)($item['lon']??0),
                        'type'=>(string)($item['type']??'location'),
                        'boundingbox'=>$item['boundingbox']??null,
                    ])->filter(fn($item)=>$item['display_name']!==''&&$item['lat']>=-90&&$item['lat']<=90&&$item['lon']>=-180&&$item['lon']<=180)->values()->all();
                });
            });
        } catch (\Throwable $exception) {
            report($exception);
            return response()->json(['message'=>'Pencarian alamat sedang tidak tersedia. Silakan tentukan titik secara manual pada peta.'],503);
        }

        return response()->json(['data'=>$results]);
    }

    /**
     * Memproses penggantian password akun
     */
    public function updatePassword(Request $request)
    {
        $request->validate([
            'new_password' => 'required|min:6|confirmed',
        ], [
            'new_password.required'  => 'Password baru wajib diisi.',
            'new_password.min'       => 'Password minimal 6 karakter.',
            'new_password.confirmed' => 'Konfirmasi password tidak cocok.'
        ]);

        $user = Auth::user();
        $user->password = Hash::make($request->new_password);
        $user->save();

        $flash = $user->primaryRole() === 'participant' ? 'profile_saved' : 'success';

        return redirect()->back()->with($flash, 'Password berhasil diperbarui.');
    }
}
