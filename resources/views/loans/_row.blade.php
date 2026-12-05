<div class="loan-row border rounded p-3 mb-3" data-row>
    <div class="d-flex justify-content-between align-items-center mb-2">
        <strong class="loan-row-title">Barang</strong>
        <button type="button" class="btn btn-sm btn-outline-danger" data-remove>Hapus</button>
    </div>

    <div class="row g-3">
        <div class="col-md-8">
            <label class="form-label">Barang <span class="text-danger">*</span></label>
            <select name="items[{{ $i }}][item_id]"
                    class="form-select @error("items.$i.item_id") is-invalid @enderror" required>
                <option value="">Pilih barang</option>
                @foreach ($grouped as $categoryName => $group)
                    <optgroup label="{{ $categoryName }}">
                        @foreach ($group as $item)
                            <option value="{{ $item->id }}"
                                    @selected((string) ($row['item_id'] ?? '') === (string) $item->id)
                                    @disabled($item->stock < 1)>
                                {{ $item->name }} ({{ $item->code }}) &mdash; stok {{ $item->stock }} {{ $item->unit }}
                            </option>
                        @endforeach
                    </optgroup>
                @endforeach
            </select>
            @error("items.$i.item_id")
                <div class="invalid-feedback">{{ $message }}</div>
            @enderror
        </div>

        <div class="col-md-4">
            <label class="form-label">Jumlah <span class="text-danger">*</span></label>
            <input type="number" min="1" name="items[{{ $i }}][quantity]"
                   value="{{ $row['quantity'] ?? 1 }}"
                   class="form-control @error("items.$i.quantity") is-invalid @enderror" required>
            @error("items.$i.quantity")
                <div class="invalid-feedback">{{ $message }}</div>
            @enderror
        </div>
    </div>
</div>
