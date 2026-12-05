@extends('layouts.app')

@section('content')

@php
    // Label status mengikuti LoanController::STATUSES supaya filter, tabel, dan controller selalu sama
    $statusLabels = \App\Http\Controllers\LoanController::STATUSES;

    $statusFilter = request('status');
    $statusFilterLabel = $statusFilter === 'decided'
        ? 'Disetujui & Ditolak'
        : ($statusLabels[$statusFilter] ?? 'Semua Status');

    // Total unit hanya dari peminjaman yang disetujui (bukan pending / ditolak / dibatalkan)
    $approvedQty = $loans
        ->whereIn('status', ['approved', 'handed_over', 'return_requested', 'returned'])
        ->sum(fn ($loan) => $loan->items->sum('quantity'));

    // Jumlah transaksi per status
    $statusCounts = $loans->countBy('status');
@endphp

<div class="inv-app">
    <div class="inv-main">
        <div class="container">

            {{-- HEADER HALAMAN --}}
            <div class="inv-page-head no-print">
                <div>
                    <h1 class="h3 fw-bold mb-1">LAPORAN BARANG KELUAR / PEMINJAMAN</h1>
                    <p class="inv-page-sub mb-0">
                        Laporan peminjaman barang. Dapat difilter berdasarkan tanggal, peminjam, dan status.
                    </p>
                </div>

                <button type="button"
                    onclick="window.print()"
                    class="btn btn-primary d-inline-flex align-items-center gap-2">
                    <i class="bi bi-printer"></i>
                    Cetak Laporan
                </button>
            </div>

            {{-- FILTER LAPORAN --}}
            <div class="card mb-4 no-print">
                <div class="card-header d-flex align-items-center gap-2">
                    <i class="bi bi-funnel"></i>
                    Filter Laporan
                </div>

                <div class="card-body">
                    <form action="{{ route('loans.report') }}" method="GET">

                        <div class="row g-3">

                            <div class="col-md-3">
                                <label for="from" class="form-label">
                                    Tanggal Mulai
                                </label>
                                <input type="date"
                                    name="from"
                                    id="from"
                                    value="{{ request('from') }}"
                                    class="form-control @error('from') is-invalid @enderror">
                                @error('from')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>

                            <div class="col-md-3">
                                <label for="to" class="form-label">
                                    Tanggal Selesai
                                </label>
                                <input type="date"
                                    name="to"
                                    id="to"
                                    value="{{ request('to') }}"
                                    class="form-control @error('to') is-invalid @enderror">
                                @error('to')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>

                            <div class="col-md-3">
                                <label for="borrower_id" class="form-label">
                                    Peminjam
                                </label>

                                <select name="borrower_id"
                                    id="borrower_id"
                                    class="form-select">

                                    <option value="">Semua Peminjam</option>

                                    @foreach ($borrowers as $borrower)
                                        <option value="{{ $borrower->id }}"
                                            @selected(request('borrower_id') == $borrower->id)>
                                            {{ $borrower->name }}
                                        </option>
                                    @endforeach

                                </select>
                            </div>

                            <div class="col-md-3">
                                <label for="status" class="form-label">Status Peminjaman</label>

                                <select name="status" id="status" class="form-select">
                                    <option value="">Semua Status</option>

                                    @foreach ($statusLabels as $value => $label)
                                        <option value="{{ $value }}" @selected($statusFilter === $value)>
                                            {{ $label }}
                                        </option>
                                    @endforeach

                                    <option value="decided" @selected($statusFilter === 'decided')>
                                        Disetujui &amp; Ditolak
                                    </option>
                                </select>
                            </div>

                        </div>

                        <div class="d-flex flex-wrap gap-2 mt-4">
                            <button type="submit" class="btn btn-primary">
                                <i class="bi bi-search me-1"></i>
                                Terapkan Filter
                            </button>

                            <a href="{{ route('loans.report') }}"
                                class="btn btn-outline-primary">
                                <i class="bi bi-arrow-counterclockwise me-1"></i>
                                Reset
                            </a>
                        </div>

                    </form>
                </div>
            </div>

            {{-- RINGKASAN --}}
            <div class="row g-3 mb-4 no-print">

                <div class="col-md-6">
                    <div class="inv-stat">
                        <div class="d-flex align-items-center justify-content-between">
                            <div>
                                <div class="inv-stat-label">
                                    Total Transaksi
                                </div>
                                <div class="inv-stat-value">
                                    {{ $loans->count() }}
                                </div>
                                <div class="inv-stat-note">
                                    Jumlah pengajuan sesuai filter
                                </div>
                            </div>

                            <div class="inv-quick-icon">
                                <i class="bi bi-journal-check fs-4"></i>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="col-md-6">
                    <div class="inv-stat">
                        <div class="d-flex align-items-center justify-content-between">
                            <div>
                                <div class="inv-stat-label">
                                    Total Barang Disetujui
                                </div>
                                <div class="inv-stat-value">
                                    {{ number_format($approvedQty, 0, ',', '.') }}
                                </div>
                                <div class="inv-stat-note">
                                    Akumulasi unit barang berstatus disetujui, dipinjam, menunggu pengembalian, dan dikembalikan
                                </div>
                            </div>

                            <div class="inv-quick-icon">
                                <i class="bi bi-box-seam fs-4"></i>
                            </div>
                        </div>
                    </div>
                </div>

            </div>

            {{-- AREA LAPORAN --}}
            <div class="card inv-panel print-area">
                <div class="card-body p-3 p-md-4">

                    {{-- KOP SURAT --}}
                    <div class="report-header">

                        <div class="school-logo">
                            <img src="{{ asset('images/logo_surat.png') }}"
                                alt="Logo Sekolah">
                        </div>

                        <div class="school-info">
                            <h1>PEMERINTAH KABUPATEN BEKASI</h1>
                            <h1>DINAS PENDIDIKAN</h1>
                            <h1>SMPN 6 BABELAN</h1>

                            <p>
                               Jl. Pintu Gerbang Timur Villa Gading Harapan, Rt.04 Rw.02 Kel. Kebalen, Kec. Babelan, Kab Bekasi, 17610
                            </p>

                            <p>
                                email : smpn.6bal@gmail.com
                            </p>
                        </div>

                    </div>

                    <div class="kop-line"></div>

                    {{-- JUDUL LAPORAN --}}
                    <div class="report-title text-center my-4">
                        <h2>LAPORAN BARANG KELUAR / PEMINJAMAN</h2>

                        <p>
                            Periode:

                            {{ request('from')
                                ? \Carbon\Carbon::parse(request('from'))->translatedFormat('d F Y')
                                : 'Semua Tanggal' }}

                            s.d.

                            {{ request('to')
                                ? \Carbon\Carbon::parse(request('to'))->translatedFormat('d F Y')
                                : 'Sekarang' }}
                        </p>

                        <p>Status: {{ $statusFilterLabel }}</p>

                        @if(request('borrower_id'))
                            <p>
                                Peminjam:
                                {{ $borrowers->firstWhere('id', request('borrower_id'))?->name ?? '-' }}
                            </p>
                        @endif
                    </div>

                    {{-- INFORMASI LAPORAN --}}
                    <div class="report-meta">
                        <p>
                            <strong>Tanggal Cetak:</strong>
                            {{ now()->translatedFormat('d F Y') }}
                        </p>

                        <p>
                            <strong>Jumlah Transaksi:</strong>
                            {{ $loans->count() }} transaksi

                            @if($statusCounts->count() > 1)
                                (
                                @foreach ($statusCounts as $status => $count)
                                    {{ $statusLabels[$status] ?? $status }}: {{ $count }}@if (! $loop->last), @endif
                                @endforeach
                                )
                            @endif
                        </p>
                    </div>

                    {{-- TABEL PEMINJAMAN: satu baris per barang, kolom pengajuan digabung (rowspan) --}}
                    <div class="table-responsive report-table-wrap">
                        <table class="report-table">

                            <thead>
                                <tr>
                                    <th width="4%">No</th>
                                    <th width="9%">Kode Barang</th>
                                    <th width="15%">Nama Barang</th>
                                    <th width="9%">Kategori</th>
                                    <th width="12%">Peminjam</th>
                                    <th width="6%">Jumlah</th>
                                    <th width="9%">Tgl Pinjam</th>
                                    <th width="9%">Tgl Kembali</th>
                                    <th width="10%">Status</th>
                                    <th width="9%">Petugas Sarpras</th>
                                    <th width="8%">Keterangan</th>
                                </tr>
                            </thead>

                            <tbody>
                                @forelse ($loans as $loan)
                                    @php
                                        // pengajuan tanpa barang tetap ditampilkan satu baris
                                        $lines = $loan->items->isNotEmpty() ? $loan->items : collect([null]);
                                        $span = $lines->count();
                                    @endphp

                                    @foreach ($lines as $li)
                                        <tr>
                                            @if ($loop->first)
                                                <td class="text-center" rowspan="{{ $span }}" style="vertical-align: top;">
                                                    {{ $loop->parent->iteration }}
                                                </td>
                                            @endif

                                            <td>{{ $li?->item?->code ?? '-' }}</td>
                                            <td>{{ $li?->item?->name ?? '-' }}</td>
                                            <td>{{ $li?->item?->category?->name ?? '-' }}</td>

                                            @if ($loop->first)
                                                <td rowspan="{{ $span }}" style="vertical-align: top;">
                                                    {{ $loan->creator?->name ?? '-' }}
                                                </td>
                                            @endif

                                            <td class="text-center">
                                                {{ $li ? number_format($li->quantity, 0, ',', '.') : '-' }}
                                            </td>

                                            @if ($loop->first)
                                                <td class="text-center" rowspan="{{ $span }}" style="vertical-align: top;">
                                                    {{ \Carbon\Carbon::parse($loan->decided_at ?? $loan->loan_date)->format('d/m/Y') }}
                                                </td>

                                                <td class="text-center" rowspan="{{ $span }}" style="vertical-align: top;">
                                                    {{ $loan->returned_at
                                                        ? \Carbon\Carbon::parse($loan->returned_at)->format('d/m/Y')
                                                        : '-' }}
                                                </td>

                                                <td rowspan="{{ $span }}" style="vertical-align: top;">
                                                    {{ $statusLabels[$loan->status] ?? $loan->status }}

                                                    @if($loan->handed_over_at && $loan->status !== 'returned')
                                                        <br>
                                                        <small>
                                                            Keluar: {{ \Carbon\Carbon::parse($loan->handed_over_at)->format('d/m/Y') }}
                                                        </small>
                                                    @endif
                                                </td>

                                                <td rowspan="{{ $span }}" style="vertical-align: top;">
                                                    {{ $loan->sarpras?->name ?? $loan->decider?->name ?? '-' }}
                                                </td>

                                                <td rowspan="{{ $span }}" style="vertical-align: top;">
                                                    {{ $loan->status_note ?? $loan->return_note ?? '-' }}
                                                </td>
                                            @endif
                                        </tr>
                                    @endforeach

                                @empty
                                    <tr>
                                        <td colspan="11" class="text-center py-4">
                                            <i class="bi bi-inbox fs-3 d-block mb-2"></i>
                                            Tidak ada data peminjaman ditemukan.
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>

                            @if($loans->isNotEmpty())
                                <tfoot>
                                    <tr>
                                        <th colspan="5" class="text-end">
                                            TOTAL BARANG DISETUJUI
                                        </th>

                                        <th class="text-center">
                                            {{ number_format($approvedQty, 0, ',', '.') }}
                                        </th>

                                        <th colspan="5"></th>
                                    </tr>
                                </tfoot>
                            @endif

                        </table>
                    </div>

                    {{-- TANDA TANGAN --}}
                    <div class="signature-section">

                        <div class="signature-box">
                            <p>Mengetahui,</p>
                            <p>Kepala Sekolah</p>

                            <div class="signature-space"></div>

                            <p class="signature-name">
                                Mardianto, S.Pd.
                            </p>

                            <p>NIP. 196704011998031005</p>
                        </div>

                        <div class="signature-box">
                            <p>
                                {{ config('app.school_city', 'Babelan') }},
                                {{ now()->translatedFormat('d F Y') }}
                            </p>

                            <p>Petugas Sarana dan Prasarana</p>

                            <div class="signature-space"></div>

                            <p class="signature-name">
                                {{ auth()->user()->name }}
                            </p>

                            <p>NIP. 198506152024211004</p>
                        </div>

                    </div>

                </div>
            </div>

        </div>
    </div>
</div>

@endsection
