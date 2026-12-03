<fieldset class="border rounded p-3 mb-2">
    <legend class="float-none w-auto px-1 fs-6 mb-2">Kelompok</legend>
    <label class="d-block mb-2">
        <span class="form-label">Nama Kelompok</span>
        <input class="form-control" name="project_groups[{{ $index }}][name]" value="{{ $group['name'] ?? '' }}" maxlength="255" required>
    </label>
    <label class="d-block mb-2">
        <span class="form-label">Narasumber Penilai</span>
        <select class="form-select" name="project_groups[{{ $index }}][grader_user_id]" required>
            <option value="">Pilih narasumber</option>
            @foreach($graders as $grader)
                <option value="{{ $grader->id }}" @selected((string) ($group['grader_user_id'] ?? '') === (string) $grader->id)>{{ $grader->name }}</option>
            @endforeach
        </select>
    </label>
    <label class="d-block mb-2">
        <span class="form-label">Anggota Kelompok</span>
        <select multiple size="6" class="form-select" name="project_groups[{{ $index }}][participant_ids][]" required>
            @foreach($projectParticipants as $participant)
                <option value="{{ $participant->id }}" @selected(in_array($participant->id, (array) ($group['participant_ids'] ?? [])))>
                    {{ $participant->name }}{{ $participant->nip_nik ? ' - '.$participant->nip_nik : '' }}
                </option>
            @endforeach
        </select>
    </label>
    <p class="small text-muted mb-2">Gunakan Ctrl atau Command untuk memilih beberapa peserta sekaligus.</p>
    <button type="button" class="btn btn-sm btn-outline-danger" data-remove-project-group>Hapus Kelompok</button>
</fieldset>
