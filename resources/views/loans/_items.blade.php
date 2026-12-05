@foreach ($loan->items as $li)
    <div>
        <span class="fw-semibold">{{ $li->item->name ?? '-' }}</span>
        <span class="small text-muted">
            ({{ $li->item->category->name ?? '-' }}) &middot; {{ $li->quantity }} {{ $li->item->unit ?? '' }}
        </span>
    </div>
@endforeach
