@extends('layouts.master')

@section('title', 'Riwayat Hotline Lama')
@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
    <div>
        <h4 class="fw-bold py-1 mb-1">Riwayat Hotline Lama</h4>
    </div>
    <a href="{{ route('complaints.mine') }}" class="btn btn-outline-secondary">Kembali ke Aduan Saya</a>
</div>

<div class="card shadow-sm border-0">
    <div class="table-responsive">
        <table class="table table-hover mb-0">
            <thead>
                <tr>
                    <th class="ps-3">No. Tiket</th>
                    <th>Tanggal</th>
                    <th>Layanan</th>
                    <th>Kategori</th>
                    <th class="pe-3">Aksi</th>
                </tr>
            </thead>
            <tbody>
                @forelse($tickets as $t)
                <tr>
                    <td class="ps-3 fw-semibold text-primary">{{ $t->ticket_number }}</td>
                    <td class="small">{{ $t->created_at->format('d/m/Y') }}<br><span class="text-muted">{{ $t->created_at->format('H:i') }}</span></td>
                    <td class="small">{{ $t->service_label }}</td>
                    <td class="small">{{ $t->category_label }}</td>
                    <td class="pe-3"><a href="{{ route('hotline.tracking', $t->tracking_token) }}" class="btn btn-sm btn-outline-primary"><i class="bx bx-search me-1"></i>Lacak</a></td>
                </tr>
                @empty
                <tr>
                    <td colspan="5" class="text-center py-5">
                        <i class="bx bx-support fs-1 text-muted"></i>
                        <p class="fw-semibold mt-2 mb-1">Belum ada aduan</p>
                        <small class="text-muted">Belum ada tiket dari layanan Hotline lama.</small>
                    </td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if($tickets->hasPages())
    <div class="card-footer bg-white py-3">{{ $tickets->links() }}</div>
    @endif
</div>
@endsection
