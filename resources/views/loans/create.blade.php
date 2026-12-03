@extends('layouts.app')

@section('content')
<div class="container inv-form-wrap">

    {{-- Header halaman --}}
    <a href="{{ route('loans.index') }}" class="inv-back">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m15 18-6-6 6-6"/></svg>
        Data peminjaman
    </a>

    <div class="mb-4">
        <h1 class="h3 font-display fw-bold mb-1">Ajukan peminjaman</h1>
        <p class="inv-page-sub mb-0">Pilih barang yang ingin dipinjam. Pengajuan akan diproses oleh sarpras.</p>
    </div>

    @if ($errors->any())
        <div class="alert inv-alert inv-alert--danger" role="alert">
            <div class="fw-semibold mb-1">Pengajuan belum bisa disimpan:</div>
            <ul class="mb-0 ps-3">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form action="{{ route('loans.store') }}" method="POST" class="card inv-panel">
        @csrf

        <section class="inv-form-section">
            <h2 class="inv-form-title">Data peminjaman</h2>

            <div class="row g-3">
                {{-- Peminjam: otomatis dari akun yang login, tidak perlu dipilih --}}
                <div class="col-md-6">
                    <label for="borrower" class="form-label">Peminjam</label>
                    <input type="text" id="borrower" class="form-control"
                           value="{{ auth()->user()->name }}" readonly>
                </div>

                <div class="col-md-6">
                    <label for="loan_date" class="form-label">Tanggal pinjam <span class="text-danger">*</span></label>
                    <input type="date" id="loan_date" name="loan_date"
                           value="{{ old('loan_date', now()->toDateString()) }}"
                           class="form-control @error('loan_date') is-invalid @enderror" required>
                    @error('loan_date')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>

                <div class="col-md-8">
                    <label for="item_id" class="form-label">Barang <span class="text-danger">*</span></label>
                    <select id="item_id" name="item_id"
                            class="form-select @error('item_id') is-invalid @enderror" required>
                        <option value="">Pilih barang</option>
                        @foreach ($items as $item)
                            <option value="{{ $item->id }}"
                                    @selected((string) old('item_id') === (string) $item->id)
                                    @disabled($item->stock < 1)>
                                {{ $item->name }} ({{ $item->code }}) &mdash; stok {{ $item->stock }} {{ $item->unit }}
                            </option>
                        @endforeach
                    </select>
                    @error('item_id')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                    <div class="form-text">Barang dengan stok habis tidak bisa dipilih.</div>
                </div>

                <div class="col-md-4">
                    <label for="quantity" class="form-label">Jumlah <span class="text-danger">*</span></label>
                    <input type="number" id="quantity" name="quantity" min="1"
                           value="{{ old('quantity', 1) }}"
                           class="form-control @error('quantity') is-invalid @enderror" required>
                    @error('quantity')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>
            </div>
        </section>

        {{-- Aksi --}}
        <div class="inv-form-foot">
            <a href="{{ route('loans.index') }}" class="btn btn-outline-primary">Batal</a>
            <button type="submit" class="btn btn-primary">Ajukan peminjaman</button>
        </div>
    </form>
</div>
@endsection
