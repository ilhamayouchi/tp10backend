<?php

namespace Database\Factories;

use App\Models\Order;
use App\Models\Client;
use Illuminate\Database\Eloquent\Factories\Factory;

class OrderFactory extends Factory
{
    protected $model = Order::class;

    public function definition(): array
    {
        return [
            'client_id' => Client::factory(),
            'total_amount' => '0.00',
            'status' => 'pending',
        ];
    }

    public function configure(): static
    {
        return $this->afterCreating(fn (Order $order) => $order->recalculateTotal());
    }

}
