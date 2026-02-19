<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class UserSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        User::query()->updateOrCreate(
            ['name' => 'dispatcher1'],
            [
                'email' => 'dispatcher1@example.com',
                'role' => 'dispatcher',
                'password' => 'password',
            ]
        );

        User::query()->updateOrCreate(
            ['name' => 'master1'],
            [
                'email' => 'master1@example.com',
                'role' => 'master',
                'password' => 'password',
            ]
        );

        User::query()->updateOrCreate(
            ['name' => 'master2'],
            [
                'email' => 'master2@example.com',
                'role' => 'master',
                'password' => 'password',
            ]
        );
    }
}
