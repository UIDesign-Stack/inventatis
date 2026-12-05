@extends('layouts.app')

@section('content')
@php
    $statusLabels = \App\Http\Controllers\LoanController::STATUSES;

    $isManager = auth()->user()->canAny(['loan.approve', 'return.approve']);
    $canReturn = auth()->user()->can('loan.return');

    $borrowerName = fn ($loan) => $loan->creator->name ?? '-';
@endphp

<div class="container">
    <div class="inv-page-head">
        <div>
            <h1 class="h3 mb-1">Pengembalian Barang</h1>
            <div class="inv-page-sub">
                @if ($isManager)
                    Daftar pengajuan pengembalian dari peminjam yang menunggu keputusan Anda.
                    Stok bertambah kembali otomatis saat pengembalian disetujui.
                @else
                    Centang barang yang ingin dikembalikan, lalu klik Ajukan. Anda bisa mengembalikan
                    sebagian barang saja. Stok baru bertambah setelah disetujui sarpras.
                @endif
            </div>
        </div>
    </div>

    @if (session('success'))
        <div class="alert inv-alert inv-alert--success">{{ session('success') }}</div>
    @endif

    @if (session('error'))
        <div class="alert inv-alert inv-alert--danger">{{ session('error') }}</div>
    @endif

    @if ($errors->any())
        <div class="alert inv-alert inv-alert--danger">
            <ul class="mb-0">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <h2 class="h5 mb-3">{{ $isManager ? 'Menunggu Keputusan Pengembalian' : 'Belum Dikembalikan' }}</h2>

    <div class="card inv-panel">
        <form method="GET" action="{{ route('loans.returns') }}" class="inv-toolbar">
            <div class="inv-search">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
                <input type="text" name="search" value="{{ request('search') }}"
                       class="form-control"
                       placeholder="{{ $isManager ? 'Cari nama peminjam / nama atau kode barang' : 'Cari nama atau kode barang' }}">
            </div>

            <button type="submit" class="btn btn-primary">Cari</button>
            <a href="{{ route('loans.returns') }}" class="btn btn-outline-secondary">Reset</a>
        </form>

        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0 inv-table">
                <thead>
                    <tr>
                        <th>No</th>
                        <th>Peminjam</th>
                        <th>Barang</th>
                        <th>Tgl Pinjam</th>
                        <th>{{ $isManager ? 'Diajukan' : 'Tgl Keluar' }}</th>
                        <th>Status</th>
                        <th>Lama</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($loans as $loan)
                        @php
                            $startAt = \Carbon\Carbon::parse($loan->handed_over_at ?? $loan->decided_at ?? $loan->loan_date);
                            $days = (int) $startAt->copy()->startOfDay()->diffInDays(now()->startOfDay());

                            $canRequest = ! $isManager && $canReturn
                                && in_array($loan->status, ['approved', 'handed_over'], true);
                            $formId = 'return-form-'.$loan->id;
                            $requestedCount = $loan->items->filter(fn ($li) => $li->isReturnRequested())->count();
                        @endphp
                        <tr>
                            <td class="inv-num text-muted">{{ $loans->firstItem() + $loop->index }}</td>
                            <td class="fw-semibold">{{ $borrowerName($loan) }}</td>

                            {{-- Barang: satu baris per barang, dengan checkbox untuk tendik --}}
                            <td>
                                @forelse ($loan->items as $li)
                                    <div class="d-flex align-items-start gap-2 {{ ! $loop->last ? 'mb-2' : '' }}">
                                        @if ($canRequest && $li->isReturnable())
                                            <input type="checkbox" class="form-check-input mt-1"
                                                   name="item_ids[]" value="{{ $li->id }}" form="{{ $formId }}"
                                                   aria-label="Kembalikan {{ $li->item->name ?? '' }}">
                                        @endif
                                        <div>
                                            <div>
                                                {{ $li->item->name ?? '-' }}
                                                <span class="text-muted">&middot; {{ $li->quantity }} {{ $li->item->unit ?? '' }}</span>
                                            </div>
                                            <div class="inv-code">
                                                {{ $li->item->code ?? '' }}
                                                @if ($li->item?->category)
                                                    &middot; {{ $li->item->category->name }}
                                                @endif
                                            </div>
                                            @if ($li->isReturned())
                                                <span class="inv-pill inv-pill--muted">Sudah kembali</span>
                                            @elseif ($li->isReturnRequested())
                                                <span class="inv-pill inv-pill--warn">Diajukan kembali</span>
                                            @endif
                                        </div>
                                    </div>
                                @empty
                                    -
                                @endforelse
                            </td>

                            <td class="inv-num text-nowrap">{{ \Carbon\Carbon::parse($loan->decided_at ?? $loan->loan_date)->format('d/m/Y') }}</td>
                            <td class="inv-num text-nowrap">
                                @if ($isManager)
                                    {{ $loan->return_requested_at?->format('d/m/Y H:i') ?? '-' }}
                                @else
                                    {{ $loan->handed_over_at
                                        ? \Carbon\Carbon::parse($loan->handed_over_at)->format('d/m/Y')
                                        : '-' }}
                                @endif
                            </td>
                            <td>
                                @if ($loan->status === 'return_requested')
                                    <span class="inv-pill inv-pill--warn">{{ $statusLabels['return_requested'] ?? 'Menunggu pengembalian' }}</span>
                                @elseif ($loan->status === 'handed_over')
                                    <span class="inv-pill inv-pill--ok">{{ $statusLabels['handed_over'] ?? 'Dipinjam' }}</span>
                                @else
                                    <span class="inv-pill inv-pill--info">{{ $statusLabels['approved'] ?? 'Disetujui' }}</span>
                                @endif
                            </td>
                            <td class="inv-num text-nowrap">{{ $days }} hari</td>
                            <td>
                                <div class="inv-actions align-items-center">
                                    @if ($isManager)
                                        @can('return.approve')
                                            @if ($loan->status === 'return_requested')
                                                <form action="{{ route('loans.return.decide', $loan) }}" method="POST" class="d-inline"
                                                      onsubmit="return confirm('Setujui pengembalian {{ $requestedCount }} barang dari {{ e($borrowerName($loan)) }}? Stok barang tersebut akan bertambah.')">
                                                    @csrf
                                                    @method('PATCH')
                                                    <input type="hidden" name="decision" value="approved">
                                                    <button type="submit" class="btn btn-sm btn-primary">Setujui</button>
                                                </form>
                                            @endif
                                        @endcan
                                    @elseif ($canRequest)
                                        {{-- Checkbox di kolom Barang terhubung ke form ini lewat atribut form="" --}}
                                        <form id="{{ $formId }}" action="{{ route('loans.return', $loan) }}" method="POST" class="d-inline"
                                              onsubmit="return confirm('Ajukan pengembalian barang yang dicentang?')">
                                            @csrf
                                            @method('PATCH')
                                            <button type="submit" class="btn btn-sm btn-primary">Ajukan</button>
                                        </form>
                                    @endif

                                    <a href="{{ route('loans.show', $loan) }}" class="inv-icon-btn" title="{{ $isManager ? 'Detail / tolak' : 'Detail' }}" aria-label="Detail peminjaman">
                                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/></svg>
                                    </a>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="inv-empty text-muted">
                                {{ $isManager ? 'Tidak ada pengajuan pengembalian yang menunggu keputusan.' : 'Tidak ada peminjaman yang perlu dikembalikan.' }}
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="inv-panel-foot">
            <div class="small text-muted">
                @if ($loans->count())
                    Menampilkan {{ $loans->firstItem() }}–{{ $loans->lastItem() }}@if (method_exists($loans, 'total')) dari {{ number_format($loans->total(), 0, ',', '.') }} data @endif
                @else
                    Tidak ada data
                @endif
            </div>
            {{ $loans->links() }}
        </div>
    </div>
</div>
@endsection
