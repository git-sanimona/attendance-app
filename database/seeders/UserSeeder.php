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
        // 一般ユーザーを作成
        User::factory()->create([
            'name' => 'ユーザー１',
            'email' => 'user1@example.com',
        ]);
        User::factory()->create([
            'name' => 'ユーザー２',
            'email' => 'user2@example.com',
        ]);
        // 管理者ユーザーを作成
        User::factory()->admin()->create([
            'name' => 'ユーザー３',
            'email' => 'user3@example.com',
        ]);
    }
}
