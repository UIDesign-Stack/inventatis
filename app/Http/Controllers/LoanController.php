<?php

namespace App\Http\Controllers;

use App\Models\Item;
use App\Models\Loan;
use App\Models\LoanItem;
use App\Models\User;
use App\Services\HandoverLetterNumber;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use RuntimeException;

class LoanController extends Controller
{
    public const STATUSES = [
        Loan::STATUS_PENDING => 'Pending',
        Loan::STATUS_APPROVED => 'Disetujui',
        Loan::STATUS_REJECTED => 'Ditolak',
        Loan::STATUS_HANDED_OVER => 'Dipinjam',
        Loan::STATUS_RETURN_REQUESTED => 'Menunggu persetujuan pengembalian',
        Loan::STATUS_RETURNED => 'Dikembalikan',
        Loan::STATUS_CANCELLED => 'Dibatalkan',
    ];

    public function __construct()
    {
        $this->middleware('permission:loan.view')->only(['index', 'show', 'returns']);
        $this->middleware('permission:loan.create')->only(['create', 'store', 'destroy']);
        $this->middleware('permission:loan.return')->only(['returnLoan']);
        $this->middleware('permission:loan.approve')->only(['decide']);
        $this->middleware('permission:return.approve')->only(['decideReturn']);
        $this->middleware('permission:stock-out.report')->only(['report']);
    }

    private function isManager(Request $request): bool
    {
        return $request->user()->canAny(['loan.approve', 'return.approve']);
    }

    private function scopeVisible($query, Request $request)
    {
        return $this->isManager($request)
            ? $query
            : $query->where('created_by', $request->user()->id);
    }

    private function authorizeLoan(Request $request, Loan $loan): void
    {
        abort_unless(
            $this->isManager($request) || $loan->created_by === $request->user()->id,
            403,
            'Anda tidak berhak mengakses peminjaman ini.'
        );
    }

    private function applySearch($query, ?string $search)
    {
        return $query->when($search, function ($q, $search) {
            $q->where(function ($q) use ($search) {
                $q->whereHas('creator', fn ($c) => $c->where('name', 'like', "%{$search}%"))
                    ->orWhereHas('items.item', fn ($i) => $i->where('name', 'like', "%{$search}%")
                        ->orWhere('code', 'like', "%{$search}%"));
            });
        });
    }

    public function index(Request $request): View
    {
        $loans = $this->applySearch(
            $this->scopeVisible(
                Loan::query()
                    ->with(['creator', 'items.item.category'])
                    ->when($request->status, fn ($q, $status) => $q->where('status', $status)),
                $request
            ),
            $request->search
        )
            ->latest('loan_date')
            ->latest('id')
            ->paginate(10)
            ->withQueryString();

        $statuses = self::STATUSES;

        return view('loans.index', compact('loans', 'statuses'));
    }

    public function create(): View
    {
        return view('loans.create', [
            'items' => Item::with('category')->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'loan_date'        => ['required', 'date'],
            'items'            => ['required', 'array', 'min:1'],
            'items.*.item_id'  => ['required', 'distinct', 'exists:items,id'],
            'items.*.quantity' => ['required', 'integer', 'min:1'],
        ], [
            'items.*.item_id.distinct' => 'Barang yang sama tidak boleh dipilih dua kali.',
            'items.*.item_id.required' => 'Pilih barang.',
        ]);

        $rows = array_values($validated['items']);
        $stocks = Item::whereIn('id', collect($rows)->pluck('item_id'))->get()->keyBy('id');
        $errors = [];

        foreach ($rows as $i => $row) {
            $item = $stocks[$row['item_id']];

            if ($item->stock < 1) {
                $errors["items.$i.item_id"] = "Stok {$item->name} habis.";
            } elseif ($row['quantity'] > $item->stock) {
                $errors["items.$i.quantity"] = "Jumlah {$item->name} melebihi stok (tersisa {$item->stock} {$item->unit}).";
            }
        }

        if ($errors) {
            return back()->withInput()->withErrors($errors);
        }

        $loan = DB::transaction(function () use ($validated, $rows, $request) {
            $loan = Loan::create([
                'loan_date'  => $validated['loan_date'],
                'created_by' => $request->user()->id,
                'status'     => Loan::STATUS_PENDING,
            ]);

            $loan->items()->createMany(
                collect($rows)->map(fn ($r) => [
                    'item_id'  => $r['item_id'],
                    'quantity' => $r['quantity'],
                ])->all()
            );

            return $loan;
        });

        return redirect()
            ->route('loans.show', $loan)
            ->with('success', 'Pengajuan peminjaman berhasil dicatat.');
    }

    public function show(Request $request, Loan $loan): View
    {
        $this->authorizeLoan($request, $loan);

        $loan->load(['creator', 'items.item.category', 'decider', 'sarpras', 'returner']);

        $statuses = self::STATUSES;

        return view('loans.show', compact('loan', 'statuses'));
    }

    public function decide(Request $request, Loan $loan, HandoverLetterNumber $numbers): RedirectResponse
    {
        $validated = $request->validate([
            'decision' => ['required', Rule::in([
                Loan::STATUS_APPROVED,
                Loan::STATUS_REJECTED,
                Loan::STATUS_PENDING,
            ])],
            'status_note' => ['nullable', 'string', 'max:500', 'required_if:decision,rejected,pending'],
        ], [
            'status_note.required_if' => 'Alasan wajib diisi jika peminjaman ditolak atau di-pending.',
        ]);

        try {
            DB::transaction(function () use ($loan, $validated, $request, $numbers) {
                $loan = Loan::lockForUpdate()->findOrFail($loan->id);

                if ($loan->status !== Loan::STATUS_PENDING) {
                    throw new RuntimeException('Keputusan hanya bisa diberikan pada peminjaman yang berstatus pending.');
                }

                $data = [
                    'status' => $validated['decision'],
                    'status_note' => $validated['status_note'] ?? null,
                    'decided_by' => $request->user()->id,
                    'decided_at' => now(),
                ];

                if ($validated['decision'] === Loan::STATUS_APPROVED) {
                    $loanItems = $loan->items()->get();

                    $stocks = Item::whereIn('id', $loanItems->pluck('item_id'))
                        ->orderBy('id')
                        ->lockForUpdate()
                        ->get()
                        ->keyBy('id');

                    $short = [];
                    foreach ($loanItems as $li) {
                        $item = $stocks[$li->item_id];
                        if ($item->stock < $li->quantity) {
                            $short[] = "{$item->name} (butuh {$li->quantity}, tersisa {$item->stock} {$item->unit})";
                        }
                    }

                    if ($short) {
                        throw new RuntimeException(
                            'Stok tidak cukup: '.implode('; ', $short).'. Tolak atau pending peminjaman ini.'
                        );
                    }

                    foreach ($loanItems as $li) {
                        $stocks[$li->item_id]->decrement('stock', $li->quantity);
                    }

                    $data['handover_letter_number'] = $numbers->generate(now());
                    $data['sarpras_id'] = $request->user()->id;
                    $data['handed_over_at'] = now();
                }

                $loan->update($data);
            });
        } catch (RuntimeException $e) {
            return redirect()
                ->route('loans.show', $loan)
                ->with('error', $e->getMessage());
        }

        $loan->refresh();

        $message = match ($validated['decision']) {
            Loan::STATUS_APPROVED => "Peminjaman disetujui. Barang dicatat telah diserahkan dengan nomor surat {$loan->handover_letter_number} dan stok telah dikurangi.",
            Loan::STATUS_REJECTED => 'Peminjaman ditolak.',
            default => 'Peminjaman tetap pending.',
        };

        return redirect()->route('loans.show', $loan)->with('success', $message);
    }

    /**
     * Tendik: pengajuan miliknya yang masih punya barang belum dikembalikan.
     * Sarpras: pengajuan yang menunggu keputusan pengembalian.
     */
    public function returns(Request $request): View
    {
        $statuses = $this->isManager($request)
            ? [Loan::STATUS_RETURN_REQUESTED]
            : [Loan::STATUS_APPROVED, Loan::STATUS_HANDED_OVER];

        $loans = $this->applySearch(
            $this->scopeVisible(
                Loan::query()
                    ->with(['creator', 'items.item.category'])
                    ->whereIn('status', $statuses),
                $request
            ),
            $request->search
        )
            ->orderBy('loan_date')
            ->orderBy('id')
            ->paginate(10)
            ->withQueryString();

        return view('loans.returns', compact('loans'));
    }

    /**
     * Tendik mengajukan pengembalian untuk barang yang dipilih saja.
     * Stok belum bertambah sampai sarpras menyetujui.
     */
    public function returnLoan(Request $request, Loan $loan): RedirectResponse
    {
        $validated = $request->validate([
            'item_ids'    => ['required', 'array', 'min:1'],
            'item_ids.*'  => ['integer'],
            'return_note' => ['nullable', 'string', 'max:500'],
        ], [
            'item_ids.required' => 'Pilih minimal satu barang yang dikembalikan.',
            'item_ids.min'      => 'Pilih minimal satu barang yang dikembalikan.',
        ]);

        $ids = array_values(array_unique($validated['item_ids']));

        try {
            DB::transaction(function () use ($loan, $validated, $ids, $request) {
                $loan = Loan::lockForUpdate()->findOrFail($loan->id);

                if ($loan->created_by !== $request->user()->id) {
                    throw new RuntimeException('Anda hanya bisa mengembalikan peminjaman milik sendiri.');
                }

                if (! in_array($loan->status, [Loan::STATUS_APPROVED, Loan::STATUS_HANDED_OVER], true)) {
                    throw new RuntimeException('Hanya peminjaman yang disetujui atau sedang dipinjam yang bisa dikembalikan.');
                }

                // hanya barang milik pengajuan ini yang belum pernah diajukan kembali
                $items = $loan->items()
                    ->whereIn('id', $ids)
                    ->whereNull('return_status')
                    ->lockForUpdate()
                    ->get();

                if ($items->count() !== count($ids)) {
                    throw new RuntimeException('Ada barang yang tidak valid atau sudah diajukan/dikembalikan.');
                }

                foreach ($items as $li) {
                    $li->update([
                        'return_status' => LoanItem::RETURN_REQUESTED,
                        'return_requested_at' => now(),
                    ]);
                }

                $loan->update([
                    'status' => Loan::STATUS_RETURN_REQUESTED,
                    'return_requested_at' => now(),
                    'return_note' => $validated['return_note'] ?? null,
                ]);
            });
        } catch (RuntimeException $e) {
            return redirect()
                ->route('loans.show', $loan)
                ->with('error', $e->getMessage());
        }

        return redirect()
            ->route('loans.show', $loan)
            ->with('success', 'Pengajuan pengembalian '.count($ids).' barang terkirim. Menunggu persetujuan sarpras.');
    }

    /**
     * Sarpras memutuskan pengembalian untuk barang yang berstatus "requested".
     * Disetujui: stok barang itu bertambah. Ditolak: barang kembali berstatus dipinjam.
     * Jika semua barang sudah kembali, status pengajuan menjadi returned; jika belum, handed_over.
     */
    public function decideReturn(Request $request, Loan $loan): RedirectResponse
    {
        $validated = $request->validate([
            'decision' => ['required', Rule::in(['approved', 'rejected'])],
            'return_decision_note' => ['nullable', 'string', 'max:500', 'required_if:decision,rejected'],
        ], [
            'return_decision_note.required_if' => 'Alasan wajib diisi jika pengembalian ditolak.',
        ]);

        $allReturned = false;

        try {
            DB::transaction(function () use ($loan, $validated, $request, &$allReturned) {
                $loan = Loan::lockForUpdate()->findOrFail($loan->id);

                if ($loan->status !== Loan::STATUS_RETURN_REQUESTED) {
                    throw new RuntimeException('Keputusan hanya bisa diberikan pada pengajuan pengembalian yang menunggu.');
                }

                $requested = $loan->items()
                    ->where('return_status', LoanItem::RETURN_REQUESTED)
                    ->get();

                if ($requested->isEmpty()) {
                    throw new RuntimeException('Tidak ada barang yang menunggu keputusan pengembalian.');
                }

                if ($validated['decision'] === 'approved') {
                    $stocks = Item::whereIn('id', $requested->pluck('item_id'))
                        ->orderBy('id')
                        ->lockForUpdate()
                        ->get()
                        ->keyBy('id');

                    foreach ($requested as $li) {
                        $stocks[$li->item_id]->increment('stock', $li->quantity);

                        $li->update([
                            'return_status' => LoanItem::RETURN_RETURNED,
                            'returned_at' => now(),
                        ]);
                    }

                    $allReturned = $loan->items()->count() === $loan->items()
                        ->where('return_status', LoanItem::RETURN_RETURNED)
                        ->count();

                    if ($allReturned) {
                        $loan->update([
                            'status' => Loan::STATUS_RETURNED,
                            'returned_at' => now(),
                            'returned_by' => $request->user()->id,
                            'return_decision_note' => $validated['return_decision_note'] ?? null,
                        ]);
                    } else {
                        $loan->update([
                            'status' => Loan::STATUS_HANDED_OVER,
                            'return_requested_at' => null,
                            'return_decision_note' => $validated['return_decision_note'] ?? null,
                        ]);
                    }
                } else {
                    foreach ($requested as $li) {
                        $li->update([
                            'return_status' => null,
                            'return_requested_at' => null,
                        ]);
                    }

                    $loan->update([
                        'status' => Loan::STATUS_HANDED_OVER,
                        'return_requested_at' => null,
                        'return_decision_note' => $validated['return_decision_note'],
                    ]);
                }
            });
        } catch (RuntimeException $e) {
            return redirect()
                ->route('loans.show', $loan)
                ->with('error', $e->getMessage());
        }

        $message = $validated['decision'] === 'approved'
            ? ($allReturned
                ? 'Pengembalian disetujui. Semua barang sudah kembali dan stok telah ditambahkan.'
                : 'Pengembalian disetujui dan stok barang tersebut telah ditambahkan. Sebagian barang masih dipinjam.')
            : 'Pengembalian ditolak. Barang tersebut kembali berstatus dipinjam.';

        return redirect()->route('loans.returns')->with('success', $message);
    }

    public function destroy(Request $request, Loan $loan): RedirectResponse
    {
        abort_unless($loan->created_by === $request->user()->id, 403, 'Anda hanya bisa menghapus pengajuan milik sendiri.');

        $deletable = [Loan::STATUS_PENDING, Loan::STATUS_REJECTED, Loan::STATUS_CANCELLED];

        if (! in_array($loan->status, $deletable, true)) {
            return redirect()
                ->route('loans.index')
                ->with('error', 'Peminjaman yang sudah disetujui, dipinjam, atau dikembalikan tidak bisa dihapus.');
        }

        $loan->delete();

        return redirect()
            ->route('loans.index')
            ->with('success', 'Data peminjaman berhasil dihapus.');
    }

    public function report(Request $request): View
    {
        $validated = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'borrower_id' => ['nullable', 'exists:users,id'],
            'status' => ['nullable', Rule::in([...array_keys(self::STATUSES), 'decided'])],
        ]);

        $status = $validated['status'] ?? null;

        $loans = Loan::query()
            ->with(['creator', 'items.item.category', 'decider', 'sarpras'])
            ->when(
                $validated['from'] ?? null,
                fn ($q, $from) => $q->whereRaw('DATE(COALESCE(decided_at, loan_date)) >= ?', [$from])
            )
            ->when(
                $validated['to'] ?? null,
                fn ($q, $to) => $q->whereRaw('DATE(COALESCE(decided_at, loan_date)) <= ?', [$to])
            )
            ->when(
                $validated['borrower_id'] ?? null,
                fn ($q, $id) => $q->where('created_by', $id)
            )
            ->when($status, function ($q, $status) {
                if ($status === 'decided') {
                    return $q->whereIn('status', [Loan::STATUS_APPROVED, Loan::STATUS_REJECTED]);
                }

                return $q->where('status', $status);
            })
            ->orderByDesc('loan_date')
            ->orderByDesc('id')
            ->get();

        $summary = $loans->countBy('status');

        $totalQuantity = $loans
            ->whereIn('status', [
                Loan::STATUS_APPROVED,
                Loan::STATUS_HANDED_OVER,
                Loan::STATUS_RETURN_REQUESTED,
                Loan::STATUS_RETURNED,
            ])
            ->sum(fn ($loan) => $loan->items->sum('quantity'));

        $borrowers = User::whereIn('id', Loan::query()->select('created_by'))
            ->orderBy('name')
            ->get();
        $statuses = self::STATUSES;

        return view('loans.report', compact('loans', 'summary', 'totalQuantity', 'borrowers', 'statuses'));
    }
}
