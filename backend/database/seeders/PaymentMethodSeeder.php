<?php

namespace Database\Seeders;

use App\Models\PaymentMethod;
use Illuminate\Database\Seeder;

class PaymentMethodSeeder extends Seeder
{
    public function run(): void
    {
        $rows = [
            'cash' => ['name' => 'Cash'],
            'bank_transfer' => ['name' => 'Bank transfer'],
            'qr' => ['name' => 'QR payment'],
            'card' => ['name' => 'Card'],
        ];

        foreach ($rows as $code => $attributes) {
            PaymentMethod::firstOrCreate(['code' => $code], $attributes);
        }
    }
}
