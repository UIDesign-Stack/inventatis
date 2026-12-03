<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RolePermissionSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $permissions = [
            // master data
            'category.manage',
            'supplier.manage',
            'item.manage',

            // barang masuk
            'stock-in.create',
            'stock-in.report',

            // peminjaman
            'loan.view',       // melihat daftar dan detail peminjaman
            'loan.create',     // tendik: mengajukan peminjaman
            'loan.approve',    // sarpras: menyetujui / menolak / menunda peminjaman

            // pengembalian
            'loan.return',     // tendik: mengajukan pengembalian barang
            'return.approve',  // sarpras: menyetujui / menolak pengembalian

            // barang keluar
            'stock-out.report',

            // manajemen user
            'user.view',
            'user.create',
            'user.update',
            'user.delete',
        ];

        foreach ($permissions as $permission) {
            Permission::firstOrCreate(['name' => $permission]);
        }

        // loan.handover sudah tidak dipakai (ACC = serah terima), hapus dari database
        Permission::where('name', 'loan.handover')->delete();

        // item.view sempat ditambahkan lalu dibatalkan, hapus jika sudah terlanjur ada
        Permission::where('name', 'item.view')->delete();

        // menu guru digabung ke menu User, permission teacher.manage tidak dipakai lagi
        Permission::where('name', 'teacher.manage')->delete();

        // Operator: stok masuk dari suplier, master data, dan manajemen user
        $operator = Role::firstOrCreate(['name' => 'operator']);
        $operator->syncPermissions([
            'category.manage',
            'supplier.manage',
            'item.manage',
            'stock-in.create',
            'stock-in.report',
            'user.view',
            'user.create',
            'user.update',
            'user.delete',
        ]);

        // Sarpras: hanya melihat serta menyetujui / menolak peminjaman dan pengembalian
        // (daftar barang di dashboard dibaca HomeController lewat loan.approve)
        $sarpras = Role::firstOrCreate(['name' => 'sarpras']);
        $sarpras->syncPermissions([
            'loan.view',
            'loan.approve',
            'return.approve',
            'stock-out.report', // laporan barang keluar (hapus baris ini jika sarpras tidak perlu laporan)
        ]);

        // Tendik: mengajukan peminjaman dan pengembalian
        $tendik = Role::firstOrCreate(['name' => 'tendik']);
        $tendik->syncPermissions([
            'loan.view',
            'loan.create',
            'loan.return',
        ]);

        // akun contoh (hapus/ganti sesuai kebutuhan)
        // nilai jabatan harus huruf kecil, sesuai kunci User::JABATAN ('guru' / 'tendik')
        $accounts = [
            ['operator@example.com', 'Operator', 'guru',   $operator],
            ['sarpras@example.com',  'Sarpras',  'guru',   $sarpras],
            ['tendik@example.com',   'Tendik',   'tendik', $tendik],
        ];

        foreach ($accounts as [$email, $name, $jabatan, $role]) {
            $user = User::firstOrCreate(
                ['email' => $email],
                ['name' => $name, 'password' => bcrypt('password'), 'jabatan' => $jabatan]
            );

            // akun yang sudah ada sebelumnya: isi jabatan jika masih kosong
            if (blank($user->jabatan)) {
                $user->update(['jabatan' => $jabatan]);
            }

            $user->assignRole($role);
        }
    }
}
