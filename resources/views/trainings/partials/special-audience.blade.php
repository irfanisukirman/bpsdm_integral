<div class="mb-3">
    <label for="special_audience" class="form-label fw-bold">Sasaran Peserta</label>
    <select id="special_audience" name="special_audience" class="form-select @error('special_audience') is-invalid @enderror" required>
        <option value="" disabled @selected(!old('special_audience', $training?->special_audience))>Pilih sasaran peserta</option>
        @foreach(\App\Models\Training::SPECIAL_AUDIENCES as $value => $label)
            <option value="{{ $value }}" @selected(old('special_audience', $training?->special_audience) === $value)>{{ $label }}</option>
        @endforeach
    </select>
    <div class="form-text">ASN tampil di Sistapraja dan Masyarakat tampil di MyTalenta Jabar pada kategori Blended Learning.</div>
    @error('special_audience')<div class="invalid-feedback">{{ $message }}</div>@enderror
</div>
