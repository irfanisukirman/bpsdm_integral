@if($annualRecap)
    @php
        $bars = [
            'sistapraja' => ['Sistapraja', 'success'],
            'mytalenta' => ['MyTalenta Jabar', 'warning'],
            'khusus' => ['Pelatihan Khusus', 'primary'],
            'jct' => ['Jabar Corpu Talent (JCT)', 'info'],
            'lainnya' => ['Sertifikat lainnya (Magang/PKL)', 'secondary'],
            'dokumen' => ['Dokumen lain selesai TTE', 'dark'],
        ];
        $barMax = max(1, collect($annualRecap)->only(array_keys($bars))->max());
    @endphp
    <section class="card border-0 shadow-sm mb-4" aria-labelledby="annualCertificateHeading">
        <div class="card-header border-bottom d-flex flex-wrap justify-content-between align-items-center gap-3">
            <div>
                <h5 id="annualCertificateHeading" class="fw-bold mb-1">Rekap Penerbitan Sertifikat {{ $certificateYear }}</h5>
                <p class="small text-muted mb-0">Sertifikat yang sudah dikirim ke peserta atau berhasil dikirim ke JCT.</p>
            </div>
            <form method="GET" action="{{ route('electronic-signatures.index') }}" class="d-flex align-items-end gap-2">
                <div>
                    <label for="annualCertificateYear" class="form-label mb-1">Tahun</label>
                    <input class="form-control form-control-sm" id="annualCertificateYear" name="certificate_year" type="number"
                           min="2000" max="{{ $currentYear }}" value="{{ $certificateYear }}" required>
                </div>
                <button type="submit" class="btn btn-sm btn-outline-success">Tampilkan</button>
            </form>
        </div>
        <div class="card-body">
            <div class="row g-2 mb-4">
                <div class="col-sm-6">
                    <div class="bg-label-success rounded p-3 h-100">
                        <div class="fw-semibold">Total Sertifikat Terbit</div>
                        <div class="fs-3 fw-bold">{{ number_format($annualRecap['total'], 0, ',', '.') }}</div>
                    </div>
                </div>
                <div class="col-sm-6">
                    <div class="border rounded p-3 h-100">
                        <div class="fw-semibold">Subtotal Integral</div>
                        <div class="fs-3 fw-bold">{{ number_format($annualRecap['integral'], 0, ',', '.') }}</div>
                        <small class="text-muted">Sistapraja, MyTalenta Jabar, dan Pelatihan Khusus</small>
                    </div>
                </div>
            </div>
            @foreach($bars as $key => [$label, $tone])
                <div class="mb-3">
                    <div class="d-flex justify-content-between align-items-center gap-2 mb-1">
                        <span>{{ $label }}</span>
                        <strong class="text-nowrap">{{ number_format($annualRecap[$key], 0, ',', '.') }}</strong>
                    </div>
                    <div class="progress" style="height:.6rem" aria-hidden="true">
                        <div class="progress-bar bg-{{ $tone }}" style="width:{{ round(100 * $annualRecap[$key] / $barMax, 2) }}%"></div>
                    </div>
                </div>
            @endforeach
        </div>
    </section>
@endif
