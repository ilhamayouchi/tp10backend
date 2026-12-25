<?php

namespace App\Services;

use App\Models\Client;
use App\Models\Order;
use App\Models\Product;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OrderService
{
    public function create(array $data): Order
    {
        return DB::transaction(function () use ($data): Order {
            $client = Client::query()->lockForUpdate()->find($data['client_id']);
            if (!$client) {
                throw ValidationException::withMessages(['client_id' => 'Client introuvable.']);
            }

            // Verrouiller les produits dans un ordre déterministe (MySQL).
            $ids = array_column($data['items'], 'product_id');
            $products = Product::query()->whereIn('id', $ids)
                ->orderBy('id')->lockForUpdate()->get()->keyBy('id');

            $order = Order::create([
                'client_id' => $client->id,
                'total_amount' => '0.00',
                'status' => 'pending',
            ]);

            $total = 0;
            foreach ($data['items'] as $index => $item) {
                $product = $products->get((int) $item['product_id']);
                if (!$product) {
                    throw ValidationException::withMessages(["items.$index.product_id" => 'Produit introuvable.']);
                }

                $quantity = (int) $item['quantity'];
                if ($product->stock < $quantity) {
                    throw ValidationException::withMessages(["items.$index.quantity" => 'Stock insuffisant.']);
                }

                $subtotal = Money::toCents($product->price) * $quantity;
                if ($subtotal > Money::MAX_ORDER_CENTS - $total) {
                    throw ValidationException::withMessages(['items' => 'Le montant total dépasse la limite autorisée.']);
                }

                $order->items()->create([
                    'product_id' => $product->id,
                    'quantity' => $quantity,
                    // Le prix courant de la base, jamais le prix fourni par le client HTTP.
                    'unit_price' => $product->price,
                ]);
                $product->decrement('stock', $quantity);
                $total += $subtotal;
            }

            $order->update(['total_amount' => Money::fromCents($total)]);

            return $order->load(['client', 'items.product.category']);
        }, 3);
    }
}
