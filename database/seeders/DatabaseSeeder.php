<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Role;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // User::factory(10)->create();

        $admin = User::factory()->create([
            'name' => 'Ayoub Derdouri',
            'email' => 'derdouri.ayoub20@gmail.com',
            'email_verified_at' => now(),
            'password' => bcrypt('password'),
            'is_active' => true,
        ]);

        Role::findOrCreate(User::ROLE_ADMIN);
        Role::findOrCreate(User::ROLE_CREATOR);

        $admin->syncRoles(User::ROLE_ADMIN);
    }
}
