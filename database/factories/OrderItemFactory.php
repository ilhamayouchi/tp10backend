<?php

namespace Database\Factories;

use App\Models\OrderItem;
use App\Models\Order;
use App\Models\Product;
use Illuminate\Database\Eloquent\Factories\Factory;

class OrderItemFactory extends Factory
{
    protected $model = OrderItem::class;

    public function definition(): array
    {
        return [
            'order_id' => Order::factory(),
            'product_id' => Product::factory(),
            'quantity' => fake()->numberBetween(1, 5),
            'unit_price' => fn (array $attributes) => Product::findOrFail($attributes['product_id'])->price,
        ];
    }

    public function configure(): static
    {
        return $this->afterCreating(fn (OrderItem $item) => $item->order->recalculateTotal());
    }

}
