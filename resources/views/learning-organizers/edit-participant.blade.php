@php($retry = $errors->participantEdit->any() && (int) old('editing_participant') === $user->id)
<div class="modal fade" id="editParticipant{{ $user->id }}" tabindex="-1" aria-labelledby="editParticipantTitle{{ $user->id }}">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
    <form method="POST" action="{{ route('organizer.participants.update', $user->id) }}" class="modal-content">
        @csrf
        @method('PUT')
        <div class="modal-header">
            <h2 id="editParticipantTitle{{ $user->id }}" class="modal-title h5">Edit Data Pengguna</h2>
            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
        </div>
        <div class="modal-body">
        @if($retry)
            <div class="alert alert-danger" role="alert">{{ $errors->participantEdit->first() }}</div>
        @endif
        <div class="mb-3">
            <label for="participant-name-{{ $user->id }}" class="form-label">Nama lengkap</label>
            <input id="participant-name-{{ $user->id }}" name="name" value="{{ ($retry ? old('name', $user->name) : $user->name) }}" class="form-control" maxlength="255" required>
        </div>
        <div class="row">
            <div class="col-md-6 mb-3">
                <label for="participant-username-{{ $user->id }}" class="form-label">Username</label>
                <input id="participant-username-{{ $user->id }}" value="{{ $user->username }}" class="form-control" readonly>
            </div>
            <div class="col-md-6 mb-3">
                <label for="participant-identity-{{ $user->id }}" class="form-label">NIP / NIK</label>
                <input id="participant-identity-{{ $user->id }}" value="{{ $user->nip_nik ?: $user->nip }}" class="form-control" readonly>
            </div>
        </div>
        <div class="mb-3">
            <label for="participant-whatsapp-{{ $user->id }}" class="form-label">Nomor WhatsApp</label>
            <input id="participant-whatsapp-{{ $user->id }}" name="whatsapp" type="tel" value="{{ ($retry ? old('whatsapp', $user->whatsapp) : $user->whatsapp) }}" class="form-control" maxlength="21">
        </div>
        <div class="mb-3">
            <label for="participant-category-{{ $user->id }}" class="form-label">Kategori pengguna</label>
            <select id="participant-category-{{ $user->id }}" name="profile_category" class="form-select" required>
                @foreach(\App\Models\User::PROFILE_CATEGORIES as $value => $label)
                    <option value="{{ $value }}" @selected(($retry ? old('profile_category', $user->profile_category) : $user->profile_category) === $value)>{{ $label }}</option>
                @endforeach
            </select>
            <small class="form-text">Jika diubah menjadi Masyarakat (Non-ASN), pengguna akan keluar dari daftar peserta ASN penyelenggara ini.</small>
        </div>
        </div>
        <div class="modal-footer">
            <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
            <button class="btn btn-primary" type="submit">Simpan Perubahan</button>
        </div>
    </form>
    </div>
</div>
