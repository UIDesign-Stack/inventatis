@extends('layouts.app')

@section('content')
@php
    $borrower = $loan->creator->name ?? '-';
    $isOwner = $loan->created_by === auth()->id();
    $isReturnRequested = $loan->status === \App\Models\Loan::STATUS_RETURN_REQUESTED;

    $itemCount = $loan->items->count();
    $totalQty = $loan->items->sum('quantity');
    $firstName = $loan->items->first()?->item?->name ?? '-';
    $itemsLabel = $itemCount > 1 ? $firstName.' + '.($itemCount - 1).' barang lain' : $firstName;

    // Tendik (pemilik) bisa memilih barang yang dikembalikan jika masih ada yang belum diajukan
    $canRequestReturn = $isOwner
        && auth()->user()->can('loan.return')
        && ($loan->isApproved() || $loan->isHandedOver())
        && $loan->items->contains(fn ($li) => $li->isReturnable());

    // Tampilkan kolom status pengembalian setelah barang diserahkan
    $showReturnCol = in_array($loan->status, ['approved', 'handed_over', 'return_requested', 'returned'], true);

    $requestedItems = $loan->items->filter(fn ($li) => $li->isReturnRequested());
@endphp

<div class="container inv-form-wrap">

    <a href="{{ route('loans.index') }}" class="inv-back">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m15 18-6-6 6-6"/></svg>
        Data peminjaman
    </a>

    <div class="inv-page-head">
        <div>
            <h1 class="h3 font-display fw-bold mb-1">Detail peminjaman</h1>
            <p class="inv-page-sub mb-0">{{ $itemsLabel }} &middot; {{ $borrower }}</p>
        </div>
    </div>

    @if (session('success'))
        <div class="alert inv-alert inv-alert--success" role="status">{{ session('success') }}</div>
    @endif

    @if (session('error'))
        <div class="alert inv-alert inv-alert--danger" role="alert">{{ session('error') }}</div>
    @endif

    @if ($errors->any())
        <div class="alert inv-alert inv-alert--danger" role="alert">
            @foreach ($errors->all() as $error)
                <div>{{ $error }}</div>
            @endforeach
        </div>
    @endif

    {{-- Ringkasan --}}
    <div class="row g-3 mb-3">
        <div class="col-sm-4">
            <div class="inv-stat">
                <div class="inv-stat-label">Status</div>
                <div class="mt-2">
                    @switch($loan->status)
                        @case('pending')
                            <span class="inv-pill inv-pill--warn">Pending</span>
                            @break
                        @case('approved')
                            <span class="inv-pill inv-pill--brand">Disetujui</span>
                            @break
                        @case('rejected')
                            <span class="inv-pill inv-pill--bad">Ditolak</span>
                            @break
                        @case('handed_over')
                            <span class="inv-pill inv-pill--ok">Dipinjam</span>
                            @break
                        @case('return_requested')
                            <span class="inv-pill inv-pill--warn">Menunggu pengembalian</span>
                            @break
                        @case('returned')
                            <span class="inv-pill inv-pill--muted">Dikembalikan</span>
                            @break
                        @case('cancelled')
                            <span class="inv-pill inv-pill--muted">Dibatalkan</span>
                            @break
                        @default
                            <span class="text-muted">-</span>
                    @endswitch
                </div>
            </div>
        </div>

        <div class="col-sm-4">
            <div class="inv-stat">
                <div class="inv-stat-label">Jumlah barang</div>
                <div class="inv-stat-value font-display fw-bold">
                    {{ $itemCount }}
                    <span class="fs-6 fw-medium text-muted">jenis &middot; {{ $totalQty }} unit</span>
                </div>
            </div>
        </div>

        <div class="col-sm-4">
            <div class="inv-stat">
                <div class="inv-stat-label">Tanggal pinjam</div>
                <div class="inv-stat-value font-display fw-bold" style="font-size: 1.5rem;">
                    @php($loanDate = $loan->decided_at ?? $loan->loan_date)
                    {{ $loanDate ? \Carbon\Carbon::parse($loanDate)->format('d/m/Y') : '-' }}
                </div>
            </div>
        </div>
    </div>

    {{-- ===================== DAFTAR BARANG ===================== --}}
    <div class="card inv-panel mb-3">
        <div class="card-header">Barang yang dipinjam</div>
        <div class="table-responsive">
            <table class="table align-middle mb-0 inv-table">
                <thead>
                    <tr>
                        @if ($canRequestReturn)
                            <th style="width: 40px;">
                                <input type="checkbox" class="form-check-input" id="check-all" aria-label="Pilih semua">
                            </th>
                        @endif
                        <th>Barang</th>
                        <th>Kategori</th>
                        <th>Jumlah</th>
                        @if ($loan->isPending())
                            <th>Stok saat ini</th>
                        @endif
                        @if ($showReturnCol)
                            <th>Pengembalian</th>
                        @endif
                    </tr>
                </thead>
                <tbody>
                    @forelse ($loan->items as $li)
                        <tr>
                            @if ($canRequestReturn)
                                <td>
                                    @if ($li->isReturnable())
                                        <input type="checkbox" class="form-check-input item-check"
                                               name="item_ids[]" value="{{ $li->id }}"
                                               form="return-form"
                                               @checked(in_array($li->id, (array) old('item_ids', [])))
                                               aria-label="Kembalikan {{ $li->item->name ?? '' }}">
                                    @endif
                                </td>
                            @endif
                            <td>
                                <div class="fw-semibold">{{ $li->item->name ?? '-' }}</div>
                                <div class="inv-code">{{ $li->item->code ?? '' }}</div>
                            </td>
                            <td>{{ $li->item->category->name ?? '-' }}</td>
                            <td class="inv-num text-nowrap">{{ $li->quantity }} {{ $li->item->unit ?? '' }}</td>
                            @if ($loan->isPending())
                                <td class="inv-num text-nowrap">
                                    @if ($li->item)
                                        <span class="inv-pill {{ $li->item->stock < $li->quantity ? 'inv-pill--bad' : 'inv-pill--ok' }}">
                                            {{ $li->item->stock }} {{ $li->item->unit }}
                                        </span>
                                    @else
                                        -
                                    @endif
                                </td>
                            @endif
                            @if ($showReturnCol)
                                <td class="text-nowrap">
                                    @if ($li->isReturned())
                                        <span class="inv-pill inv-pill--muted">Sudah kembali</span>
                                        <div class="small text-muted">{{ $li->returned_at?->format('d/m/Y H:i') }}</div>
                                    @elseif ($li->isReturnRequested())
                                        <span class="inv-pill inv-pill--warn">Menunggu persetujuan</span>
                                    @else
                                        <span class="inv-pill inv-pill--ok">Dipinjam</span>
                                    @endif
                                </td>
                            @endif
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="text-center text-muted py-4">Tidak ada barang.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{-- ===================== AKSI ===================== --}}

    {{-- Sarpras: keputusan peminjaman --}}
    @can('loan.approve')
        @if ($loan->isPending())
            <div class="card inv-panel mb-3">
                <section class="inv-form-section">
                    <h2 class="inv-form-title">Keputusan peminjaman</h2>
                    <p class="text-muted small mb-3">
                        Jika disetujui, semua barang di atas dicatat langsung diserahkan ke peminjam,
                        nomor surat dibuat otomatis, dan stok masing-masing barang dikurangi sesuai jumlahnya.
                        Jika stok salah satu barang tidak cukup, persetujuan dibatalkan seluruhnya.
                    </p>

                    <form method="POST" action="{{ route('loans.decide', $loan) }}">
                        @csrf
                        @method('PATCH')

                        <div class="mb-3">
                            <div class="form-check">
                                <input class="form-check-input" type="radio" name="decision"
                                       id="decision-approved" value="approved"
                                       @checked(old('decision') === 'approved') required>
                                <label class="form-check-label" for="decision-approved">Setujui (ACC)</label>
                            </div>
                            <div class="form-check">
                                <input class="form-check-input" type="radio" name="decision"
                                       id="decision-rejected" value="rejected"
                                       @checked(old('decision') === 'rejected')>
                                <label class="form-check-label" for="decision-rejected">Tolak</label>
                            </div>
                            <div class="form-check">
                                <input class="form-check-input" type="radio" name="decision"
                                       id="decision-pending" value="pending"
                                       @checked(old('decision') === 'pending')>
                                <label class="form-check-label" for="decision-pending">Tunda (pending) dengan catatan</label>
                            </div>
                        </div>

                        <div class="mb-3">
                            <label for="status_note" class="form-label">
                                Alasan <span class="text-muted">(wajib jika ditolak atau di-pending)</span>
                            </label>
                            <textarea id="status_note" name="status_note" rows="3" maxlength="500"
                                      class="form-control @error('status_note') is-invalid @enderror">{{ old('status_note') }}</textarea>
                            @error('status_note')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>

                        <button type="submit" class="btn btn-primary">Simpan keputusan</button>
                    </form>
                </section>
            </div>
        @endif
    @endcan

    {{-- Tendik (pemilik): ajukan pengembalian barang terpilih --}}
    @if ($canRequestReturn)
        <div class="card inv-panel mb-3">
            <section class="inv-form-section">
                <h2 class="inv-form-title">Ajukan pengembalian</h2>
                <p class="text-muted small mb-3">
                    Centang barang yang ingin dikembalikan pada tabel di atas. Barang yang tidak dicentang
                    tetap berstatus dipinjam dan bisa diajukan nanti. Stok baru bertambah setelah sarpras menyetujui.
                </p>

                <form id="return-form" method="POST" action="{{ route('loans.return', $loan) }}"
                      onsubmit="return confirm('Ajukan pengembalian barang yang dicentang?')">
                    @csrf
                    @method('PATCH')

                    <div class="mb-3">
                        <label for="return_note" class="form-label">
                            Catatan kondisi barang <span class="text-muted">(opsional)</span>
                        </label>
                        <textarea id="return_note" name="return_note" rows="2" maxlength="500"
                                  class="form-control">{{ old('return_note') }}</textarea>
                    </div>

                    <button type="submit" class="btn btn-primary">Ajukan pengembalian</button>
                </form>
            </section>
        </div>
    @endif

    @if ($isOwner && $isReturnRequested)
        <div class="alert inv-alert" role="status">
            Pengajuan pengembalian sudah terkirim dan menunggu persetujuan sarpras.
        </div>
    @endif

    {{-- Sarpras: keputusan pengembalian --}}
    @can('return.approve')
        @if ($isReturnRequested)
            <div class="card inv-panel mb-3">
                <section class="inv-form-section">
                    <h2 class="inv-form-title">Keputusan pengembalian</h2>
                    <p class="text-muted small mb-2">
                        {{ $borrower }} mengajukan pengembalian barang berikut:
                    </p>
                    <ul class="small mb-3">
                        @foreach ($requestedItems as $li)
                            <li>{{ $li->item->name ?? '-' }} ({{ $li->quantity }} {{ $li->item->unit ?? '' }})</li>
                        @endforeach
                    </ul>
                    <p class="text-muted small mb-3">
                        Jika disetujui, stok barang tersebut bertambah. Barang lain yang belum diajukan tetap dipinjam.
                        Jika ditolak, barang tersebut kembali berstatus dipinjam.
                    </p>

                    @if (filled($loan->return_note))
                        <p class="small mb-3">
                            <span class="text-muted">Catatan kondisi dari peminjam:</span><br>
                            {!! nl2br(e($loan->return_note)) !!}
                        </p>
                    @endif

                    <form method="POST" action="{{ route('loans.return.decide', $loan) }}">
                        @csrf
                        @method('PATCH')

                        <div class="mb-3">
                            <div class="form-check">
                                <input class="form-check-input" type="radio" name="decision"
                                       id="return-approved" value="approved"
                                       @checked(old('decision') === 'approved') required>
                                <label class="form-check-label" for="return-approved">Setujui pengembalian</label>
                            </div>
                            <div class="form-check">
                                <input class="form-check-input" type="radio" name="decision"
                                       id="return-rejected" value="rejected"
                                       @checked(old('decision') === 'rejected')>
                                <label class="form-check-label" for="return-rejected">Tolak pengembalian</label>
                            </div>
                        </div>

                        <div class="mb-3">
                            <label for="return_decision_note" class="form-label">
                                Catatan <span class="text-muted">(wajib jika ditolak)</span>
                            </label>
                            <textarea id="return_decision_note" name="return_decision_note" rows="3" maxlength="500"
                                      class="form-control @error('return_decision_note') is-invalid @enderror">{{ old('return_decision_note') }}</textarea>
                            @error('return_decision_note')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>

                        <button type="submit" class="btn btn-primary">Simpan keputusan</button>
                    </form>
                </section>
            </div>
        @endif
    @endcan

    {{-- ===================== RINCIAN ===================== --}}
    <div class="card inv-panel mb-3">
        <section class="inv-form-section">
            <h2 class="inv-form-title">Informasi peminjaman</h2>

            <dl class="row mb-0 gy-3">
                <dt class="col-sm-4 fw-normal text-muted">Peminjam</dt>
                <dd class="col-sm-8 mb-0">{{ $loan->creator->name ?? '-' }}</dd>

                <dt class="col-sm-4 fw-normal text-muted">Tanggal pengajuan</dt>
                <dd class="col-sm-8 mb-0 inv-num">
                    {{ $loan->loan_date ? \Carbon\Carbon::parse($loan->loan_date)->format('d/m/Y') : '-' }}
                </dd>

                <dt class="col-sm-4 fw-normal text-muted">No. surat serah terima</dt>
                <dd class="col-sm-8 mb-0 inv-num">{{ $loan->handover_letter_number ?? '-' }}</dd>

                <dt class="col-sm-4 fw-normal text-muted">Catatan keputusan peminjaman</dt>
                <dd class="col-sm-8 mb-0">
                    @if (filled($loan->status_note))
                        {!! nl2br(e($loan->status_note)) !!}
                    @else
                        <span class="text-muted">-</span>
                    @endif
                </dd>

                <dt class="col-sm-4 fw-normal text-muted">Catatan pengembalian</dt>
                <dd class="col-sm-8 mb-0">
                    @if (filled($loan->return_note))
                        {!! nl2br(e($loan->return_note)) !!}
                    @else
                        <span class="text-muted">-</span>
                    @endif
                </dd>

                <dt class="col-sm-4 fw-normal text-muted">Catatan keputusan pengembalian</dt>
                <dd class="col-sm-8 mb-0">
                    @if (filled($loan->return_decision_note))
                        {!! nl2br(e($loan->return_decision_note)) !!}
                    @else
                        <span class="text-muted">-</span>
                    @endif
                </dd>
            </dl>
        </section>

        <section class="inv-form-section">
            <h2 class="inv-form-title">Riwayat proses</h2>

            <dl class="row mb-0 gy-3">
                <dt class="col-sm-4 fw-normal text-muted">Diajukan oleh</dt>
                <dd class="col-sm-8 mb-0">{{ $loan->creator->name ?? '-' }}</dd>

                <dt class="col-sm-4 fw-normal text-muted">Diputuskan oleh</dt>
                <dd class="col-sm-8 mb-0">{{ $loan->decider->name ?? '-' }}</dd>

                <dt class="col-sm-4 fw-normal text-muted">Waktu keputusan</dt>
                <dd class="col-sm-8 mb-0 inv-num">{{ $loan->decided_at?->format('d/m/Y H:i') ?? '-' }}</dd>

                <dt class="col-sm-4 fw-normal text-muted">Diserahkan oleh (sarpras)</dt>
                <dd class="col-sm-8 mb-0">{{ $loan->sarpras->name ?? '-' }}</dd>

                <dt class="col-sm-4 fw-normal text-muted">Waktu diserahkan</dt>
                <dd class="col-sm-8 mb-0 inv-num">{{ $loan->handed_over_at?->format('d/m/Y H:i') ?? '-' }}</dd>

                <dt class="col-sm-4 fw-normal text-muted">Pengembalian diajukan</dt>
                <dd class="col-sm-8 mb-0 inv-num">{{ $loan->return_requested_at?->format('d/m/Y H:i') ?? '-' }}</dd>

                <dt class="col-sm-4 fw-normal text-muted">Semua barang kembali (disetujui oleh)</dt>
                <dd class="col-sm-8 mb-0">{{ $loan->returner->name ?? '-' }}</dd>

                <dt class="col-sm-4 fw-normal text-muted">Waktu semua barang kembali</dt>
                <dd class="col-sm-8 mb-0 inv-num">{{ $loan->returned_at?->format('d/m/Y H:i') ?? '-' }}</dd>
            </dl>
        </section>
    </div>

    @can('loan.create')
        @if ($isOwner && in_array($loan->status, ['pending', 'rejected', 'cancelled'], true))
            <form method="POST" action="{{ route('loans.destroy', $loan) }}"
                  onsubmit="return confirm('Hapus data peminjaman ini?')" class="mb-4">
                @csrf
                @method('DELETE')
                <button type="submit" class="btn btn-outline-danger">Hapus data peminjaman</button>
            </form>
        @endif
    @endcan
</div>

@if ($canRequestReturn)
    <script>
        document.getElementById('check-all')?.addEventListener('change', function () {
            document.querySelectorAll('.item-check').forEach(c => c.checked = this.checked);
        });
    </script>
@endif
@endsection
