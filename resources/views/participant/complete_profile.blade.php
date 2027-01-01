@extends('layouts.profile-onboarding')

{{-- Konfigurasi Header & Metadata Form --}}
@section('form_title', 'Lengkapi Profil Pengguna')
@section('module_name', 'Registrasi Pengguna')
@section('page_title', 'Lengkapi Profil Pengguna')
@section('page_description', 'Lengkapi identitas dan alamat tempat tinggal Anda.')
@section('form_action', route('participant.profile.store'))
@section('submit_text', 'Simpan Profil & Lanjutkan')

{{-- KONTEN INPUTAN FORM --}}
@section('onboarding_actions')
    <form method="POST" action="{{ route('logout') }}" class="text-end mt-3">
        @csrf
        <button type="submit" class="btn btn-sm btn-outline-secondary">Keluar dari akun</button>
    </form>
@endsection

@section('form_content')
    @if($missing)
        <div class="alert alert-warning mb-4" role="status">
            <h2 class="h6 mb-2">Data profil yang masih perlu dilengkapi</h2>
            <p class="small mb-2">Lengkapi data ini sebelum mengakses pelatihan dan Wiscoverse.</p>
            <ul class="small mb-0 ps-4">
                @foreach($missing as $label)
                    <li>{{ $label }}</li>
                @endforeach
            </ul>
        </div>
    @endif


    <section class="profile-step" data-step="0" aria-label="Identitas pribadi">
        @if ($user->must_complete_profile || $user->must_change_password)
            <div class="alert alert-warning border-0 shadow-sm mb-4">
                <div class="d-flex gap-3"><i class="bx bx-shield-quarter fs-3"></i>
                    <div><strong>Akun hasil import peserta</strong>
                        <div class="small mt-1">Username login Anda adalah NIP/NIK <strong>{{ $user->nip_nik }}</strong>.
                            Lengkapi seluruh profil dan buat password baru sebelum mengakses pelatihan.</div>
                    </div>
                </div>
            </div>
        @endif

        @if ($user->must_change_password)
            <div class="card shadow-sm border-0 mb-4">
                <div class="card-body p-4">
                    <div class="form-section-title"><i class="bx bx-lock-alt fs-4 me-2"></i>Password Baru</div>
                    <div class="row">
                        <div class="col-md-6 mb-3"><label class="form-label">Password baru <span
                                    class="required-star">*</span></label><input type="password" name="password"
                                class="form-control" minlength="8" required>
                            <div class="form-text">Minimal 8 karakter dan jangan gunakan NIP/NIK sebagai password.</div>
                        </div>
                        <div class="col-md-6 mb-3"><label class="form-label">Konfirmasi password <span
                                    class="required-star">*</span></label><input type="password"
                                name="password_confirmation" class="form-control" minlength="8" required></div>
                    </div>
                </div>
            </div>
        @endif
        <!-- KARTU 1: IDENTITAS & KEPEGAWAIAN -->
        <div class="card shadow-sm border-0 mb-4">
            <div class="card-body p-4">
                <div class="form-section-title">
                    <i class="bx bx-user-pin fs-4 me-2"></i> Identitas pribadi
                </div>

                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label for="profileCategory" class="form-label">Kategori pengguna <span class="required-star">*</span></label>
                        <select id="profileCategory" name="profile_category" class="form-select" required>
                            <option value="">Pilih kategori</option>
                            @foreach(\App\Models\User::PROFILE_CATEGORIES as $value => $label)
                                <option value="{{ $value }}" @selected(old('profile_category', $user->profile_category) === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-6 mb-3">
                        <label for="profileResidence" class="form-label">Domisili saat ini <span class="required-star">*</span></label>
                        @php $residence = old('profile_residence', filled($user->provinsi) ? (strcasecmp(trim($user->provinsi), 'Jawa Barat') === 0 ? 'west_java' : 'outside_west_java') : null); @endphp
                        <select id="profileResidence" name="profile_residence" class="form-select" required>
                            <option value="">Pilih domisili</option>
                            <option value="west_java" @selected($residence === 'west_java')>Jawa Barat</option>
                            <option value="outside_west_java" @selected($residence === 'outside_west_java')>Luar Jawa Barat</option>
                        </select>
                    </div>
                </div>

                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label for="profileNik" class="form-label">NIK <span class="required-star">*</span></label>
                        <input id="profileNik" type="text" name="nik" class="form-control" inputmode="numeric"
                            pattern="[0-9]{16}" minlength="16" maxlength="16"
                            value="{{ old('nik', $user->nik ?? (preg_match('/^[0-9]{16}$/', $user->nip_nik ?? '') ? $user->nip_nik : '')) }}"
                            placeholder="Masukkan 16 digit NIK" required>
                        <div class="form-text">Nomor Induk Kependudukan sesuai KTP, wajib 16 digit.</div>
                    </div>

                    <!-- Nomor WhatsApp -->
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Nomor WhatsApp <span class="required-star">*</span></label>
                        <div class="input-group">
                            <span class="input-group-text"><i class="bx bxl-whatsapp text-success"></i></span>
                            <input type="number" name="whatsapp" class="form-control" placeholder="62812345678"
                                value="{{ old('whatsapp', auth()->user()->whatsapp) }}" required>
                        </div>
                    </div>
                </div>

                <div class="row">
                    <!-- Gender -->
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Gender <span class="required-star">*</span></label>
                        <select name="gender" class="form-select" required>
                            <option value="">-- Pilih Gender --</option>
                            <option value="Laki-Laki"
                                {{ old('gender', auth()->user()->gender) == 'Laki-Laki' ? 'selected' : '' }}>Laki-Laki
                            </option>
                            <option value="Perempuan"
                                {{ old('gender', auth()->user()->gender) == 'Perempuan' ? 'selected' : '' }}>Perempuan
                            </option>
                        </select>
                    </div>

                </div>

                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Tempat Lahir <span class="required-star">*</span></label>
                        <input type="text" name="birth_place" class="form-control"
                            value="{{ old('birth_place', $user->birth_place) }}" placeholder="Contoh: Bandung" required>
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Tanggal Lahir <span class="required-star">*</span></label>
                        <input type="date" name="birth_date" class="form-control"
                            value="{{ old('birth_date', $user->birth_date?->format('Y-m-d')) }}"
                            max="{{ today()->toDateString() }}" required>
                    </div>
                </div>

            </div>
        </div>
    </section>
    <section class="profile-step" data-step="1" data-asn-step aria-label="Kepegawaian" hidden>
        <div class="card shadow-sm border-0 mb-4">
            <div class="card-body p-4">
                <div class="form-section-title"><i class="bx bx-briefcase me-2"></i>Kepegawaian & instansi</div>
                <fieldset class="row">
                    <div class="col-md-6 mb-3">
                        <label for="profileNip" class="form-label">NIP <span class="required-star">*</span></label>
                        <input id="profileNip" type="text" name="nip" class="form-control" inputmode="numeric"
                            pattern="[0-9]{18}" minlength="18" maxlength="18"
                            value="{{ old('nip', $user->nip ?? (preg_match('/^[0-9]{18}$/', $user->nip_nik ?? '') ? $user->nip_nik : '')) }}"
                            placeholder="Masukkan 18 digit NIP" required>
                        <div class="form-text">Nomor Induk Pegawai, wajib 18 digit.</div>
                    </div>
                    <!-- Status Kepegawaian -->
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Status Kepegawaian <span class="required-star">*</span></label>
                        <select name="employment_status_id" class="form-select" required>
                            <option value="">-- Pilih Status --</option>
                            @foreach ($employmentStatuses as $status)
                                <option value="{{ $status->id }}" @selected((string) old('employment_status_id', $user->employment_status_id) === (string) $status->id)>{{ $status->name }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <!-- Jabatan -->
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Jabatan Saat Ini <span class="required-star">*</span></label>
                        <input type="text" name="jabatan" class="form-control"
                            placeholder="Contoh: Analis SDM Aparatur" value="{{ old('jabatan', $user->jabatan) }}"
                            required>
                    </div>

                    <div class="col-md-6 mb-3">
                        <label class="form-label">Golongan</label>
                        @php $selectedGolongan=old('golongan',$user->golongan); @endphp
                        <select name="golongan" class="form-select">
                            <option value="">-- Tidak memiliki golongan --</option>
                            @foreach (['I/a', 'II/a', 'II/b', 'II/c', 'II/d', 'III/a', 'III/b', 'III/c', 'III/d', 'IV/a', 'IV/b', 'IV/c', 'V', 'VI', 'VII', 'VIII', 'IX', 'X', 'XI', 'XII', 'XIII', 'XIV'] as $golongan)
                                <option value="{{ $golongan }}" @selected($selectedGolongan === $golongan)>{{ $golongan }}
                                </option>
                            @endforeach
                        </select>
                        <div class="form-text">Pilih golongan saat ini sesuai data kepegawaian.</div>
                    </div>
                    @include('profile.partials.institution-fields')
                </fieldset>

            </div>
        </div>

    </section>
    <section class="profile-step" data-step="2" aria-label="Wilayah tempat tinggal" hidden>
        <div class="card shadow-sm border-0 mb-4">
            <div class="card-body p-4">
                <div class="form-section-title">
                    <i class="bx bx-map-pin fs-4 me-2"></i> Wilayah tempat tinggal saat ini
                </div>
                <p class="alert alert-info">Pilih provinsi, kabupaten/kota, kecamatan, dan kelurahan/desa sesuai tempat
                    Anda tinggal sehari-hari. Data instansi atau unit kerja diisi pada Langkah 2.</p>

                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label for="provinsi" class="form-label">Provinsi</label>
                        <select id="provinsi" name="provinsi" class="form-select" required>
                            <option value="">-- Pilih Provinsi --</option>
                        </select>
                    </div>
                    <div class="col-md-6 mb-3">
                        <label for="kabupaten" class="form-label">Kabupaten / Kota</label>
                        <select id="kabupaten" name="kota" class="form-select" required disabled>
                            <option value="">Pilih Provinsi Dahulu</option>
                        </select>
                    </div>
                    <div class="col-md-6 mb-3">
                        <label for="kecamatan" class="form-label">Kecamatan</label>
                        <select id="kecamatan" name="kecamatan" class="form-select border-primary" required disabled>
                            <option value="">Pilih Kabupaten Terlebih Dahulu</option>
                        </select>
                    </div>
                    <div class="col-md-6 mb-3">
                        <label for="kelurahan" class="form-label">Kelurahan / Desa</label>
                        <select id="kelurahan" name="kelurahan" class="form-select border-primary" required disabled>
                            <option value="">Pilih Kecamatan Terlebih Dahulu</option>
                        </select>
                    </div>
                </div>
            </div>
        </div>

    </section>
    <section class="profile-step" data-step="3" aria-labelledby="profileAddressHeading" hidden>
        <div class="card shadow-sm border-0 mb-4">
            <div class="card-body p-4">
                <div class="form-section-title" id="profileAddressHeading">
                    <i class="bx bx-home fs-4 me-2" aria-hidden="true"></i> Alamat tempat tinggal
                </div>
                @include('profile.partials.address-field')
            </div>
        </div>
    </section>
@endsection

@push('form_js')
    <script>
        $(document).ready(function() {
            const $provSelect = $('#provinsi');
            const $kabSelect = $('#kabupaten');
            const $kecSelect = $('#kecamatan');
            const $kelSelect = $('#kelurahan');
            const provSelect = $provSelect.get(0);
            const kabSelect = $kabSelect.get(0);
            const savedProvince = @json(old('provinsi', auth()->user()->provinsi));
            const savedRegency = @json(old('kota', auth()->user()->kota));
            const savedDistrict = @json(old('kecamatan', auth()->user()->kecamatan));
            const savedVillage = @json(old('kelurahan', auth()->user()->kelurahan));
            const wilayahBaseUrl = 'https://www.emsifa.com/api-wilayah-indonesia/api';
            const residence = document.getElementById('profileResidence');
            let provinces = [];

            function renderProvinces(selected) {
                provSelect.innerHTML = '<option value="">-- Pilih / Cari Provinsi --</option>';
                provinces.forEach(item => {
                    const isWestJava = String(item.id) === '32';
                    if (residence.value && isWestJava !== (residence.value === 'west_java')) return;

                    const option = new Option(item.name, item.name);
                    option.dataset.id = item.id;
                    provSelect.appendChild(option);
                });
                $provSelect.val(residence.value === 'west_java' ? provinces.find(item => String(item.id) === '32')?.name : selected);
                $provSelect.trigger('change');
            }

            residence.addEventListener('change', () => {
                if (provinces.length) renderProvinces(provSelect.value);
            });

            // Load Provinsi
            $provSelect.html('<option value="">Memuat data provinsi...</option>').prop('disabled', true).trigger(
                'change.select2');
            fetch(`${wilayahBaseUrl}/provinces.json`)
                .then(r => {
                    if (!r.ok) throw new Error('Gagal mengambil data provinsi.');
                    return r.json();
                })
                .then(data => {
                    provinces = data;
                    $provSelect.prop('disabled', false);
                    renderProvinces(savedProvince);
                })
                .catch(error => {
                    console.error(error);
                    $provSelect.html('<option value="">Data provinsi gagal dimuat</option>').prop('disabled',
                        true).trigger('change.select2');
                    $('#wilayahLoadError').remove();
                    $provSelect.closest('.card-body').prepend(
                        '<div id="wilayahLoadError" class="alert alert-danger py-2"><i class="bx bx-error-circle me-1"></i>Data wilayah gagal dimuat. Periksa koneksi internet lalu muat ulang halaman.</div>'
                        );
                });

            // 2. Load Kota saat Provinsi Berubah
            $provSelect.on('change', function() {
                const provId = $(this).find(':selected').attr('data-id');
                const selectedProvince = this.value;
                $kabSelect.html(provId ? '<option value="">Memuat kabupaten/kota...</option>' : '<option value="">Pilih Provinsi Dahulu</option>')
                    .prop('disabled', true).trigger('change');
                if (!provId) return;

                fetch(`${wilayahBaseUrl}/regencies/${provId}.json`)
                    .then(r => {
                        if (!r.ok) throw new Error('Gagal mengambil kabupaten/kota.');
                        return r.json();
                    })
                    .then(data => {
                        if (provSelect.value !== selectedProvince) return;
                        kabSelect.innerHTML = '<option value="">-- Pilih Kota --</option>';
                        data.forEach(item => {
                            let opt = document.createElement('option');
                            opt.value = item.name;
                            opt.dataset.id = item.id;
                            opt.textContent = item.name;
                            opt.selected = savedProvince === selectedProvince && savedRegency === item.name;
                            kabSelect.appendChild(opt);
                        });
                        $kabSelect.prop('disabled', false).trigger('change');
                    })
                    .catch(error => {
                        if (provSelect.value !== selectedProvince) return;
                        console.error(error);
                        $kabSelect.html('<option value="">Kabupaten/kota gagal dimuat</option>').prop(
                            'disabled', true).trigger('change.select2');
                    });
            });

            // 3. Event saat Kabupaten/Kota Dipilih
            $kabSelect.on('change', function() {
                const regencyId = $(this).find(':selected').attr('data-id');
                const isSavedRegency = provSelect.value === savedProvince && this.value === savedRegency;
                const isCurrentRegency = () => $kabSelect.find(':selected').attr('data-id') === regencyId;

                // Reset dropdown kecamatan & kelurahan
                $kecSelect.html('<option value="">Pilih Kabupaten Terlebih Dahulu</option>').prop(
                    'disabled', true).trigger('change.select2');
                $kelSelect.html('<option value="">Pilih Kecamatan Terlebih Dahulu</option>').prop(
                    'disabled', true).trigger('change.select2');

                if (regencyId) {
                    $kecSelect.html('<option value="">Memuat Kecamatan...</option>').trigger(
                        'change.select2');

                    fetch(`${wilayahBaseUrl}/districts/${regencyId}.json`)
                        .then(response => {
                            if (!response.ok) throw new Error('Gagal mengambil kecamatan.');
                            return response.json();
                        })
                        .then(districts => {
                            if (!isCurrentRegency()) return;
                            let options = '<option value="">-- Pilih / Cari Kecamatan --</option>';
                            districts.forEach(item => {
                                options +=
                                    `<option data-id="${item.id}" value="${item.name}" ${isSavedRegency && savedDistrict === item.name ? 'selected' : ''}>${item.name}</option>`;
                            });
                            $kecSelect.html(options).prop('disabled', false).trigger('change.select2');
                            if (savedDistrict) $kecSelect.trigger('change');
                        })
                        .catch(error => {
                            if (!isCurrentRegency()) return;
                            console.error(error);
                            $kecSelect.html('<option value="">Kecamatan gagal dimuat</option>').prop(
                                'disabled', true).trigger('change.select2');
                        });
                }
            });

            // 4. Event saat Kecamatan Dipilih
            $kecSelect.on('change', function() {
                const districtId = $(this).find(':selected').attr('data-id');
                const isSavedDistrict = provSelect.value === savedProvince && kabSelect.value === savedRegency && this.value === savedDistrict;
                const isCurrentDistrict = () => $kecSelect.find(':selected').attr('data-id') === districtId;

                // Reset dropdown kelurahan
                $kelSelect.html('<option value="">Pilih Kecamatan Terlebih Dahulu</option>').prop(
                    'disabled', true).trigger('change.select2');

                if (districtId) {
                    $kelSelect.html('<option value="">Memuat Kelurahan/Desa...</option>').trigger(
                        'change.select2');

                    fetch(`${wilayahBaseUrl}/villages/${districtId}.json`)
                        .then(response => {
                            if (!response.ok) throw new Error('Gagal mengambil kelurahan/desa.');
                            return response.json();
                        })
                        .then(villages => {
                            if (!isCurrentDistrict()) return;
                            let options = '<option value="">-- Pilih / Cari Kelurahan/Desa --</option>';
                            villages.forEach(item => {
                                options +=
                                    `<option value="${item.name}" ${isSavedDistrict && savedVillage === item.name ? 'selected' : ''}>${item.name}</option>`;
                            });
                            $kelSelect.html(options).prop('disabled', false).trigger('change.select2');
                            if (savedVillage) $kelSelect.trigger('change');
                        })
                        .catch(error => {
                            if (!isCurrentDistrict()) return;
                            console.error(error);
                            $kelSelect.html('<option value="">Kelurahan/desa gagal dimuat</option>')
                                .prop('disabled', true).trigger('change.select2');
                        });
                }
            });
        });
    </script>
@endpush
