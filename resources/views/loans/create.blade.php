@extends('layouts.app')

@section('content')
@php
    $rows = old('items', [['item_id' => '', 'quantity' => 1]]);
    $grouped = $items->groupBy(fn ($item) => $item->category->name ?? 'Tanpa kategori');
@endphp

<div class="container inv-form-wrap">

    <a href="{{ route('loans.index') }}" class="inv-back">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m15 18-6-6 6-6"/></svg>
        Data peminjaman
    </a>

    <div class="mb-4">
        <h1 class="h3 font-display fw-bold mb-1">Ajukan peminjaman</h1>
        <p class="inv-page-sub mb-0">Pilih satu atau beberapa barang, dari kategori yang sama maupun berbeda. Pengajuan akan diproses oleh sarpras.</p>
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
            </div>
        </section>

        <section class="inv-form-section">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h2 class="inv-form-title mb-0">Barang yang dipinjam</h2>
                <button type="button" class="btn btn-sm btn-outline-primary" id="add-row">+ Tambah barang</button>
            </div>

            @error('items')
                <div class="alert alert-danger py-2">{{ $message }}</div>
            @enderror

            <div id="loan-rows">
                @foreach ($rows as $i => $row)
                    @include('loans._row', ['i' => $i, 'row' => $row, 'grouped' => $grouped])
                @endforeach
            </div>
            <div class="form-text">Barang dengan stok habis tidak bisa dipilih. Barang yang sama tidak boleh dipilih dua kali.</div>
        </section>

        <div class="inv-form-foot">
            <a href="{{ route('loans.index') }}" class="btn btn-outline-primary">Batal</a>
            <button type="submit" class="btn btn-primary">Ajukan peminjaman</button>
        </div>
    </form>
</div>

<template id="row-template">
    @include('loans._row', ['i' => '__INDEX__', 'row' => [], 'grouped' => $grouped])
</template>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const container = document.getElementById('loan-rows');
    const template  = document.getElementById('row-template').innerHTML;
    let nextIndex   = {{ count($rows) ? max(array_keys($rows)) + 1 : 0 }};

    function refresh() {
        const rows = container.querySelectorAll('[data-row]');
        rows.forEach((row, n) => {
            row.querySelector('.loan-row-title').textContent = 'Barang #' + (n + 1);
            row.querySelector('[data-remove]').disabled = rows.length === 1;
        });
    }

    document.getElementById('add-row').addEventListener('click', () => {
        container.insertAdjacentHTML('beforeend', template.replaceAll('__INDEX__', nextIndex++));
        refresh();
        container.lastElementChild.querySelector('select').focus();
    });

    container.addEventListener('click', (e) => {
        const btn = e.target.closest('[data-remove]');
        if (!btn || container.querySelectorAll('[data-row]').length === 1) return;
        btn.closest('[data-row]').remove();
        refresh();
    });

    refresh();
});
</script>
@endsection
