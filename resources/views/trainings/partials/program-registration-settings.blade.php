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
        <input type="password" class="form-control" id="registrationPassword" name="password" maxlength="72" autocomplete="new-password">
        @if($training?->registration_password_hash)
            <div class="form-text">Kosongkan untuk memakai kata sandi yang tersimpan.</div>
            <label class="form-check mt-2"><input class="form-check-input" type="checkbox" name="remove_password" value="1"> Hapus kata sandi tersimpan</label>
        @endif
    </div>
</div>
<script>
    document.getElementById('registrationMode').addEventListener('change', function () {
        document.getElementById('registrationPasswordSettings').hidden = this.value !== 'public';
    });
</script>
