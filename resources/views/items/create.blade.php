@extends('layouts.app')

@section('content')
@php
    $rows = old('items', [['name' => '', 'stock' => 0, 'unit' => 'pcs', 'condition' => 'baik', 'description' => '']]);
@endphp

<div class="container inv-form-wrap">

    <a href="{{ route('items.index') }}" class="inv-back">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m15 18-6-6 6-6"/></svg>
        Data barang
    </a>

    <div class="mb-4">
        <h1 class="h3 font-display fw-bold mb-1">Barang masuk</h1>
        <p class="inv-page-sub mb-0">Catat beberapa barang dalam satu kategori sekaligus. Kolom bertanda <span class="text-danger">*</span> wajib diisi.</p>
    </div>

    <form action="{{ route('items.store') }}" method="POST" class="card inv-panel">
        @csrf

        {{-- Penerimaan (dipakai bersama semua barang) --}}
        <section class="inv-form-section">
            <h2 class="inv-form-title">Penerimaan</h2>

            <div class="row g-3">
                <div class="col-md-4">
                    <label for="category_id" class="form-label">Kategori <span class="text-danger">*</span></label>
                    <select id="category_id" name="category_id"
                            class="form-select @error('category_id') is-invalid @enderror" required>
                        <option value="">Pilih kategori</option>
                        @foreach ($categories as $category)
                            <option value="{{ $category->id }}" @selected(old('category_id') == $category->id)>
                                {{ $category->name }}
                            </option>
                        @endforeach
                    </select>
                    @error('category_id')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>

                <div class="col-md-4">
                    <label for="supplier_id" class="form-label">Supplier</label>
                    <select id="supplier_id" name="supplier_id"
                            class="form-select @error('supplier_id') is-invalid @enderror">
                        <option value="">Pilih supplier</option>
                        @foreach ($suppliers as $supplier)
                            <option value="{{ $supplier->id }}" @selected(old('supplier_id') == $supplier->id)>
                                {{ $supplier->name }}
                            </option>
                        @endforeach
                    </select>
                    @error('supplier_id')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>

                <div class="col-md-4">
                    <label for="received_date" class="form-label">Tanggal terima <span class="text-danger">*</span></label>
                    <input type="date" id="received_date" name="received_date"
                           value="{{ old('received_date', now()->format('Y-m-d')) }}"
                           class="form-control @error('received_date') is-invalid @enderror" required>
                    @error('received_date')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>
            </div>
        </section>

        {{-- Daftar barang (dinamis) --}}
        <section class="inv-form-section">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h2 class="inv-form-title mb-0">Daftar barang</h2>
                <button type="button" class="btn btn-sm btn-outline-primary" id="add-row">+ Tambah barang</button>
            </div>

            @error('items')
                <div class="alert alert-danger py-2">{{ $message }}</div>
            @enderror

            <div id="item-rows">
                @foreach ($rows as $i => $row)
                    @include('items._row', ['i' => $i, 'row' => $row, 'conditions' => $conditions])
                @endforeach
            </div>
        </section>

        {{-- Aksi --}}
        <div class="inv-form-foot">
            <a href="{{ route('items.index') }}" class="btn btn-outline-primary">Batal</a>
            <button type="submit" class="btn btn-primary">Simpan semua barang</button>
        </div>
    </form>
</div>

{{-- Template baris baru --}}
<template id="row-template">
    @include('items._row', ['i' => '__INDEX__', 'row' => [], 'conditions' => $conditions])
</template>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const container = document.getElementById('item-rows');
    const template  = document.getElementById('row-template').innerHTML;
    let nextIndex   = {{ count($rows) ? max(array_keys($rows)) + 1 : 0 }};

    function refreshTitles() {
        const rows = container.querySelectorAll('[data-row]');
        rows.forEach((row, n) => {
            row.querySelector('.item-row-title').textContent = 'Barang #' + (n + 1);
            row.querySelector('[data-remove]').disabled = rows.length === 1;
        });
    }

    document.getElementById('add-row').addEventListener('click', () => {
        container.insertAdjacentHTML('beforeend', template.replaceAll('__INDEX__', nextIndex++));
        refreshTitles();
        container.lastElementChild.querySelector('input').focus();
    });

    container.addEventListener('click', (e) => {
        const btn = e.target.closest('[data-remove]');
        if (!btn || container.querySelectorAll('[data-row]').length === 1) return;
        btn.closest('[data-row]').remove();
        refreshTitles();
    });

    refreshTitles();
});
</script>
@endsection
