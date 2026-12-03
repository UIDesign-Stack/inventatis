<?php

namespace App\Http\Controllers;

use App\Models\Item;
use App\Models\Loan;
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
        // Tendik & sarpras: melihat (tendik hanya miliknya, lihat scopeVisible)
        $this->middleware('permission:loan.view')->only(['index', 'show', 'returns']);

        // Tendik: mengajukan peminjaman, menghapus pengajuan miliknya, mengajukan pengembalian
        $this->middleware('permission:loan.create')->only(['create', 'store', 'destroy']);
        $this->middleware('permission:loan.return')->only(['returnLoan']);

        // Sarpras: memutuskan peminjaman dan pengembalian
        $this->middleware('permission:loan.approve')->only(['decide']);
        $this->middleware('permission:return.approve')->only(['decideReturn']);

        $this->middleware('permission:stock-out.report')->only(['report']);
    }

    /** Sarpras (pemutus) melihat semua data; tendik hanya miliknya sendiri */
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

    /** Pencarian nama peminjam (akun) dan barang */
    private function applySearch($query, ?string $search)
    {
        return $query->when($search, function ($q, $search) {
            $q->where(function ($q) use ($search) {
                $q->whereHas('creator', fn ($c) => $c->where('name', 'like', "%{$search}%"))
                    ->orWhereHas('item', fn ($i) => $i->where('name', 'like', "%{$search}%")
                        ->orWhere('code', 'like', "%{$search}%"));
            });
        });
    }

    public function index(Request $request): View
    {
        $loans = $this->applySearch(
            $this->scopeVisible(
                Loan::query()
                    ->with(['creator', 'item'])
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
            'items' => Item::orderBy('name')->get(),
        ]);
    }

    /** Tendik mengajukan peminjaman; peminjam = akun yang login, status awal pending */
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'item_id'   => ['required', 'exists:items,id'],
            'quantity'  => ['required', 'integer', 'min:1'],
            'loan_date' => ['required', 'date'],
        ]);

        $item = Item::findOrFail($validated['item_id']);

        if ($item->stock < 1) {
            return back()->withInput()->withErrors(['item_id' => 'Stok barang ini habis.']);
        }

        if ($validated['quantity'] > $item->stock) {
            return back()->withInput()->withErrors([
                'quantity' => "Jumlah melebihi stok (tersisa {$item->stock} {$item->unit}).",
            ]);
        }

        $loan = Loan::create($validated + [
            'created_by' => $request->user()->id,
            'status'     => Loan::STATUS_PENDING,
        ]);

        return redirect()
            ->route('loans.show', $loan)
            ->with('success', 'Pengajuan peminjaman berhasil dicatat.');
    }

    public function show(Request $request, Loan $loan): View
    {
        $this->authorizeLoan($request, $loan);

        $loan->load(['creator', 'item', 'decider', 'sarpras', 'returner']);

        $statuses = self::STATUSES;

        return view('loans.show', compact('loan', 'statuses'));
    }

    /**
     * Sarpras memutuskan: approved / rejected / pending.
     * Jika disetujui: stok dikurangi, nomor surat dibuat, dan data serah terima dicatat.
     */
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
                    $item = Item::lockForUpdate()->findOrFail($loan->item_id);

                    if ($item->stock < $loan->quantity) {
                        throw new RuntimeException(
                            "Stok {$item->name} tidak cukup (tersisa {$item->stock} {$item->unit}). Tolak atau pending peminjaman ini."
                        );
                    }

                    $item->decrement('stock', $loan->quantity);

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
     * Tendik: daftar barang miliknya yang bisa diajukan pengembaliannya.
     * Sarpras: daftar pengajuan pengembalian yang menunggu keputusan.
     */
    public function returns(Request $request): View
    {
        $statuses = $this->isManager($request)
            ? [Loan::STATUS_RETURN_REQUESTED]
            : [Loan::STATUS_APPROVED, Loan::STATUS_HANDED_OVER];

        $loans = $this->applySearch(
            $this->scopeVisible(
                Loan::query()
                    ->with(['creator', 'item'])
                    ->whereIn('status', $statuses),
                $request
            ),
            $request->search
        )
            ->orderBy('loan_date')
            ->orderBy('id')
            ->paginate(10)
            ->withQueryString();

        $returnable = $this->scopeVisible(
            Loan::query()
                ->with(['creator', 'item'])
                ->whereIn('status', $statuses),
            $request
        )
            ->orderBy('loan_date')
            ->orderBy('id')
            ->get();

        return view('loans.returns', compact('loans', 'returnable'));
    }

    /** Tendik mengajukan pengembalian. Stok BELUM bertambah sampai sarpras menyetujui. */
    public function returnLoan(Request $request, Loan $loan): RedirectResponse
    {
        $validated = $request->validate([
            'return_note' => ['nullable', 'string', 'max:500'],
        ]);

        try {
            DB::transaction(function () use ($loan, $validated, $request) {
                $loan = Loan::lockForUpdate()->findOrFail($loan->id);

                if ($loan->created_by !== $request->user()->id) {
                    throw new RuntimeException('Anda hanya bisa mengembalikan peminjaman milik sendiri.');
                }

                if (! in_array($loan->status, [Loan::STATUS_APPROVED, Loan::STATUS_HANDED_OVER], true)) {
                    throw new RuntimeException('Hanya peminjaman yang disetujui atau sedang dipinjam yang bisa dikembalikan.');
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
            ->with('success', 'Pengajuan pengembalian terkirim. Menunggu persetujuan sarpras.');
    }

    /**
     * Sarpras memutuskan pengembalian.
     * Disetujui: stok bertambah, status returned. Ditolak: kembali ke status dipinjam.
     */
    public function decideReturn(Request $request, Loan $loan): RedirectResponse
    {
        $validated = $request->validate([
            'decision' => ['required', Rule::in(['approved', 'rejected'])],
            'return_decision_note' => ['nullable', 'string', 'max:500', 'required_if:decision,rejected'],
        ], [
            'return_decision_note.required_if' => 'Alasan wajib diisi jika pengembalian ditolak.',
        ]);

        try {
            DB::transaction(function () use ($loan, $validated, $request) {
                $loan = Loan::lockForUpdate()->findOrFail($loan->id);

                if ($loan->status !== Loan::STATUS_RETURN_REQUESTED) {
                    throw new RuntimeException('Keputusan hanya bisa diberikan pada pengajuan pengembalian yang menunggu.');
                }

                if ($validated['decision'] === 'approved') {
                    Item::lockForUpdate()->findOrFail($loan->item_id)->increment('stock', $loan->quantity);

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
                        'return_decision_note' => $validated['return_decision_note'],
                    ]);
                }
            });
        } catch (RuntimeException $e) {
            return redirect()
                ->route('loans.show', $loan)
                ->with('error', $e->getMessage());
        }

        return redirect()
            ->route('loans.returns')
            ->with('success', $validated['decision'] === 'approved'
                ? 'Pengembalian disetujui dan stok barang telah ditambahkan kembali.'
                : 'Pengembalian ditolak. Peminjaman kembali berstatus dipinjam.');
    }

    /** Tendik hanya boleh menghapus pengajuan miliknya yang belum diproses / ditolak / dibatalkan */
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

    /**
     * Laporan peminjaman (bisa dicetak).
     * status = "decided" menampilkan semua yang disetujui + ditolak.
     */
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
            ->with(['creator', 'item.category', 'decider', 'sarpras'])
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
            ->sum('quantity');

        // Peminjam untuk filter laporan: akun yang pernah mengajukan peminjaman
        $borrowers = User::whereIn('id', Loan::query()->select('created_by'))
            ->orderBy('name')
            ->get();
        $statuses = self::STATUSES;

        return view('loans.report', compact('loans', 'summary', 'totalQuantity', 'borrowers', 'statuses'));
    }
}
