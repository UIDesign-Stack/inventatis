<div class="item-row border rounded p-3 mb-3" data-row>
    <div class="d-flex justify-content-between align-items-center mb-2">
        <strong class="item-row-title">Barang</strong>
        <button type="button" class="btn btn-sm btn-outline-danger" data-remove>Hapus</button>
    </div>

    <div class="row g-3">
        <div class="col-md-6">
            <label class="form-label">Nama barang <span class="text-danger">*</span></label>
            <input type="text" name="items[{{ $i }}][name]"
                   value="{{ $row['name'] ?? '' }}"
                   class="form-control @error("items.$i.name") is-invalid @enderror" required>
            @error("items.$i.name")
                <div class="invalid-feedback">{{ $message }}</div>
            @enderror
        </div>

        <div class="col-md-2 col-4">
            <label class="form-label">Jumlah <span class="text-danger">*</span></label>
            <input type="number" min="0" name="items[{{ $i }}][stock]"
                   value="{{ $row['stock'] ?? 0 }}"
                   class="form-control @error("items.$i.stock") is-invalid @enderror" required>
            @error("items.$i.stock")
                <div class="invalid-feedback">{{ $message }}</div>
            @enderror
        </div>

        <div class="col-md-2 col-4">
            <label class="form-label">Satuan <span class="text-danger">*</span></label>
            <input type="text" name="items[{{ $i }}][unit]"
                   value="{{ $row['unit'] ?? 'pcs' }}"
                   class="form-control @error("items.$i.unit") is-invalid @enderror" required>
            @error("items.$i.unit")
                <div class="invalid-feedback">{{ $message }}</div>
            @enderror
        </div>

        <div class="col-md-2 col-4">
            <label class="form-label">Kondisi <span class="text-danger">*</span></label>
            <select name="items[{{ $i }}][condition]"
                    class="form-select @error("items.$i.condition") is-invalid @enderror" required>
                @foreach ($conditions as $condition)
                    <option value="{{ $condition }}" @selected(($row['condition'] ?? 'baik') === $condition)>
                        {{ ucfirst($condition) }}
                    </option>
                @endforeach
            </select>
            @error("items.$i.condition")
                <div class="invalid-feedback">{{ $message }}</div>
            @enderror
        </div>

        <div class="col-12">
            <label class="form-label">Keterangan</label>
            <input type="text" name="items[{{ $i }}][description]"
                   value="{{ $row['description'] ?? '' }}"
                   class="form-control @error("items.$i.description") is-invalid @enderror">
            @error("items.$i.description")
                <div class="invalid-feedback">{{ $message }}</div>
            @enderror
        </div>
    </div>
</div>
