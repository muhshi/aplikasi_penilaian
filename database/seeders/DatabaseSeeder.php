<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        if (app()->environment(['local', 'testing'])) {
            User::firstOrCreate(
                ['email' => 'admin@gmail.com'],
                [
                    'name' => 'Viewer Admin',
                    'password' => Hash::make('admin'),
                ]
            );
        }

        // Seed roles & permissions (Filament Shield)
        $this->call(ShieldSeeder::class);
    }
}
