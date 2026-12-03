<?php

namespace App\Http\Controllers;

use App\Models\Item;
use App\Models\Loan;
use Illuminate\Http\Request;
use Illuminate\View\View;

class HomeController extends Controller
{
    /** Stok dianggap menipis jika sama dengan atau di bawah angka ini */
    private const LOW_STOCK = 5;

    public function __construct()
    {
        $this->middleware('auth');
    }

    public function index(Request $request): View
    {
        $user = $request->user();

        $monthStart = now()->startOfMonth();
        $monthEnd = now()->endOfMonth();

        $inventory = null;
        $loans = null;

        $canManageItems = $user->can('item.manage');

        // Sarpras (loan.approve) hanya boleh melihat daftar barang di dashboard,
        // tanpa akses ke halaman kelola barang.
        $canSeeItems = $canManageItems || $user->can('loan.approve');

        // Operator: ringkasan stok lengkap. Sarpras: hanya daftar barang masuk terbaru.
        if ($canSeeItems) {
            $inventory = [
                'stats' => $canManageItems ? [
                    [
                        'label' => 'Jenis barang',
                        'value' => Item::count(),
                        'note' => 'Record barang tercatat',
                    ],
                    [
                        'label' => 'Stok tersedia',
                        'value' => (int) Item::sum('stock'),
                        'note' => 'Total stok di gudang saat ini',
                    ],
                    [
                        'label' => 'Barang masuk bulan ini',
                        'value' => Item::whereBetween('received_date', [$monthStart->toDateString(), $monthEnd->toDateString()])->count(),
                        'note' => 'Record barang masuk',
                    ],
                    [
                        'label' => 'Stok menipis',
                        'value' => Item::where('stock', '<=', self::LOW_STOCK)->count(),
                        'note' => 'Stok '.self::LOW_STOCK.' atau kurang',
                    ],
                    [
                        'label' => 'Rusak / perbaikan',
                        'value' => Item::whereIn('condition', ['rusak', 'perbaikan'])->count(),
                        'note' => 'Barang perlu perhatian',
                    ],
                ] : [],
                'latest' => Item::with('category')
                    ->orderByDesc('received_date')
                    ->orderByDesc('id')
                    ->limit(5)
                    ->get(),
                'low' => $canManageItems
                    ? Item::where('stock', '<=', self::LOW_STOCK)
                        ->orderBy('stock')
                        ->orderBy('name')
                        ->limit(5)
                        ->get()
                    : collect(),
                'threshold' => self::LOW_STOCK,
            ];
        }

        // Ringkasan peminjaman.
        // Sarpras (pemutus) melihat semua data; tendik hanya peminjamannya sendiri.
        if ($user->can('loan.view')) {
            $isManager = $user->canAny(['loan.approve', 'return.approve']);

            // Peminjaman yang barangnya masih ada di tangan peminjam (termasuk yang sedang diajukan kembali)
            $borrowedStatuses = [
                Loan::STATUS_APPROVED,
                Loan::STATUS_HANDED_OVER,
                Loan::STATUS_RETURN_REQUESTED,
            ];

            $scope = fn () => Loan::query()
                ->when(! $isManager, fn ($q) => $q->where('created_by', $user->id));

            $loans = [
                'stats' => [
                    [
                        'label' => 'Menunggu keputusan',
                        'value' => $scope()->where('status', Loan::STATUS_PENDING)->count(),
                        'note' => 'Pengajuan berstatus pending',
                    ],
                    [
                        'label' => 'Sedang dipinjam',
                        'value' => $scope()->whereIn('status', $borrowedStatuses)->count(),
                        'note' => 'Belum dikembalikan',
                    ],
                    [
                        'label' => 'Menunggu pengembalian',
                        'value' => $scope()->where('status', Loan::STATUS_RETURN_REQUESTED)->count(),
                        'note' => $isManager ? 'Pengajuan pengembalian perlu diputuskan' : 'Menunggu persetujuan sarpras',
                    ],
                    $isManager
                        ? [
                            'label' => 'Barang keluar bulan ini',
                            'value' => (int) $scope()->whereBetween('handed_over_at', [$monthStart, $monthEnd])->sum('quantity'),
                            'note' => 'Jumlah unit diserahkan',
                        ]
                        : [
                            'label' => 'Dikembalikan bulan ini',
                            'value' => $scope()->whereBetween('returned_at', [$monthStart, $monthEnd])->count(),
                            'note' => 'Transaksi pengembalian',
                        ],
                ],
                'pending' => $scope()->with(['creator', 'item'])
                    ->where('status', Loan::STATUS_PENDING)
                    ->orderBy('loan_date')
                    ->orderBy('id')
                    ->limit(5)
                    ->get(),
                'borrowed' => $scope()->with(['creator', 'item'])
                    ->whereIn('status', $borrowedStatuses)
                    ->orderBy('handed_over_at')
                    ->orderBy('id')
                    ->limit(5)
                    ->get(),
            ];
        }

        return view('home', compact('inventory', 'loans'));
    }
}
