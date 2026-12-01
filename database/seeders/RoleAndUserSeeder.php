<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use App\Models\User;
use App\Models\Region;
use Spatie\Permission\Models\Role;
use Illuminate\Support\Str;

class RoleAndUserSeeder extends Seeder
{
    public function run(): void
    {
        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();

        Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'super_admin', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'kurir', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'owner', 'guard_name' => 'web']);

        $regionSurabaya = Region::firstOrCreate(
            ['slug' => Str::slug('Surabaya')],
            ['name' => 'Surabaya', 'is_active' => true]
        );
        $regionMalang = Region::firstOrCreate(
            ['slug' => Str::slug('Malang')],
            ['name' => 'Malang', 'is_active' => true]
        );
        $regionDenpasar = Region::firstOrCreate(
            ['slug' => Str::slug('Denpasar')],
            ['name' => 'Denpasar', 'is_active' => true]
        );

        $adminSurabaya = User::firstOrCreate(
            ['email' => 'pandanaslisbyadm@gmail.com'],
            ['name' => 'Admin Surabaya', 'password' => bcrypt('password'), 'region_id' => $regionSurabaya->id]
        );
        $adminSurabaya->syncRoles(['admin']);

        $adminMalang = User::firstOrCreate(
            ['email' => 'pandanaslimalangadm@gmail.com'],
            ['name' => 'Admin Malang', 'password' => bcrypt('password'), 'region_id' => $regionMalang->id]
        );
        $adminMalang->syncRoles(['admin']);
 
        $adminDenpasar = User::firstOrCreate(
            ['email' => 'pandanaslibaliadm@hmail.com'],
            ['name' => 'Admin Denpasar', 'password' => bcrypt('password'), 'region_id' => $regionDenpasar->id]
        );
        $adminDenpasar->syncRoles(['admin']);

        $owner = User::firstOrCreate(
            ['email' => 'owner@kuepandanasi.test'],
            ['name' => 'Owner', 'password' => bcrypt('password'), 'region_id' => null]
        );
        $owner->syncRoles(['owner']);

        $kurirSurabaya = User::firstOrCreate(
            ['email' => 'kurir.surabaya@example.com'],
            ['name' => 'Kurir Surabaya', 'password' => bcrypt('password'), 'region_id' => $regionSurabaya->id]
        );
        $kurirSurabaya->syncRoles(['kurir']);

        $kurirMalang = User::firstOrCreate(
            ['email' => 'kurir.malang@example.com'],
            ['name' => 'Kurir Malang', 'password' => bcrypt('password'), 'region_id' => $regionMalang->id]
        );
        $kurirMalang->syncRoles(['kurir']);

        $kurirDenpasar = User::firstOrCreate(
            ['email' => 'kurir.denpasar@example.com'],
            ['name' => 'Kurir Denpasar', 'password' => bcrypt('password'), 'region_id' => $regionDenpasar->id]
        );
        $kurirDenpasar->syncRoles(['kurir']);
    }
}
