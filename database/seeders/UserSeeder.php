<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class UserSeeder extends Seeder
{
    public function run(): void
    {

        $host = User::create([
            'full_name' => 'Hotel Host',
            'email' => 'host@gmail.com',
            'password' => Hash::make('12345678'),
            'phone' => '0123456789',
            'birthday' => '1990-01-01',
            'role' => 'host',
        ]);

        $receptionist = User::create([
            'full_name' => 'Le Tan Khach San',
            'email' => 'letan@gmail.com',
            'password' => Hash::make('12345678'),
            'phone' => '0911111111',
            'birthday' => '2000-01-01',
            'role' => 'receptionist',
        ]);

        $host->markEmailAsVerified();
        $receptionist->markEmailAsVerified();

        $guests[] = User::create([
            'full_name' => 'Nguyen Van A',
            'email' => 'guest1@gmail.com',
            'password' => Hash::make('12345678'),
            'phone' => '0988888888',
            'birthday' => '2004-05-10',
            'role' => 'guest',
        ]);

        $guests[] = User::create([
            'full_name' => 'Tran Thi B',
            'email' => 'guest2@gmail.com',
            'password' => Hash::make('12345678'),
            'phone' => '0977777777',
            'birthday' => '2003-08-20',
            'role' => 'guest',
        ]);

        // Tài khoản khách mẫu đã xác minh email để đăng nhập đặt phòng ngay.
        foreach ($guests as $guest) {
            $guest->markEmailAsVerified();
        }
    }
}
