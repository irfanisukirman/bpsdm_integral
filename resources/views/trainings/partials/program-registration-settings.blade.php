@php
    $mode = old('registration_mode', $training?->registration_mode ?? 'private');
@endphp
<div class="mb-3">
    <label class="form-label fw-bold" for="registrationMode">Model Pendaftaran</label>
    <select class="form-select" id="registrationMode" name="registration_mode">
        @foreach(\App\Models\Training::REGISTRATION_MODES as $key => $label)
            <option value="{{ $key }}" @selected($mode === $key)>{{ $label }}</option>
        @endforeach
    </select>
    <div class="form-text">Private ditambahkan admin. Publik langsung terdaftar. Approval menunggu persetujuan admin.</div>
    <div class="mt-3" id="registrationPasswordSettings" @if($mode !== 'public') hidden @endif>
        <label class="form-label" for="registrationPassword">Kata sandi pendaftaran (opsional)</label>
        <div class="input-group">
            <input type="password" class="form-control" id="registrationPassword" name="password" maxlength="72" autocomplete="new-password"
                placeholder="{{ $training?->registration_password_hash ? '••••••••' : 'Belum ada sandi tersimpan' }}">
            <button type="button" id="toggleRegistrationPassword" class="btn btn-outline-secondary"
                @if($training?->registration_password_hash && $training->getRawOriginal('registration_password_encrypted'))
                    data-url="{{ route('trainings.registration-password', $training, false) }}"
                @endif
                aria-label="Tampilkan kata sandi" aria-controls="registrationPassword" aria-pressed="false"><i class="bx bx-show" aria-hidden="true"></i></button>
        </div>
        <p class="form-text mb-0" id="registrationPasswordMessage" role="status"></p>
    </div>
</div>
<script>
    document.getElementById('registrationMode').addEventListener('change', function () {
        document.getElementById('registrationPasswordSettings').hidden = this.value !== 'public';
    });
    (() => {
        const toggle = document.getElementById('toggleRegistrationPassword');
        const field = document.getElementById('registrationPassword');
        const message = document.getElementById('registrationPasswordMessage');
        let edited = false;
        field.addEventListener('input', () => { edited = true; });

        toggle.addEventListener('click', async () => {
            const show = field.type === 'password';
            field.type = show ? 'text' : 'password';
            toggle.setAttribute('aria-label', show ? 'Sembunyikan kata sandi' : 'Tampilkan kata sandi');
            toggle.setAttribute('aria-pressed', String(show));
            toggle.querySelector('i').className = show ? 'bx bx-hide' : 'bx bx-show';
            if (!show || field.value || edited || !toggle.dataset.url) return;

            try {
                const response = await fetch(toggle.dataset.url, { headers: { Accept: 'application/json' }, cache: 'no-store' });
                const data = await response.json();
                if (!response.ok || typeof data.password !== 'string') throw new Error(data.message);
                if (!edited && !field.value && field.type === 'text') {
                    field.value = data.password;
                }
            } catch (error) {
                message.textContent = error.message || 'Kata sandi tersimpan belum dapat ditampilkan.';
            }
        });
    })();
</script>
