<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Client;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Support\Money;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EcommerceApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $admin = \App\Models\User::create(['name'=>'Admin', 'email'=>'admin@example.test', 'password'=>bcrypt('TestOnly!')]);
        $admin->roles()->attach(\App\Models\Role::whereName('ADMIN')->firstOrFail());
        \Laravel\Sanctum\Sanctum::actingAs($admin, ['*']);
    }

    private function category(array $data = []): Category
    {
        return Category::create(array_replace(['name' => 'Informatique'], $data));
    }

    private function product(Category $category, array $data = []): Product
    {
        return Product::create(array_replace([
            'category_id' => $category->id,
            'name' => 'Lenovo',
            'price' => '99.90',
            'stock' => 10,
            'description' => 'Ordinateur',
        ], $data));
    }

    private function client(array $data = []): Client
    {
        return Client::create(array_replace([
            'first_name' => 'Amal', 'last_name' => 'Test', 'email' => 'amal@example.test',
        ], $data));
    }

    private function order(Client $client, Product $product, int $quantity = 2): Order
    {
        $response = $this->postJson('/api/orders', [
            'client_id' => $client->id,
            'items' => [['product_id' => $product->id, 'quantity' => $quantity]],
        ])->assertCreated();

        return Order::findOrFail($response->json('data.id'));
    }

    public function test_category_crud_and_unique_name(): void
    {
        $response = $this->postJson('/api/categories', ['name' => 'Audio', 'description' => 'Son'])
            ->assertCreated()->assertJsonPath('data.name', 'Audio');
        $id = $response->json('data.id');

        $this->postJson('/api/categories', ['name' => 'Audio'])->assertUnprocessable()
            ->assertJsonValidationErrors('name');
        $this->getJson('/api/categories')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/categories/'.$id)->assertOk()->assertJsonPath('data.id', $id);
        $this->patchJson('/api/categories/'.$id, ['name' => 'Audio', 'description' => 'Son et vidéo'])
            ->assertOk()->assertJsonPath('data.description', 'Son et vidéo');
        $this->deleteJson('/api/categories/'.$id)->assertNoContent();
        $this->getJson('/api/categories/'.$id)->assertNotFound();
    }

    public function test_category_show_loads_products_and_cascade(): void
    {
        $category = $this->category();
        $product = $this->product($category);

        $this->getJson('/api/categories/'.$category->id)->assertOk()
            ->assertJsonPath('data.products.0.id', $product->id);
        $this->deleteJson('/api/categories/'.$category->id)->assertNoContent();
        $this->assertDatabaseMissing('products', ['id' => $product->id]);
    }

    public function test_product_crud_with_category(): void
    {
        $category = $this->category();
        $response = $this->postJson('/api/products', [
            'category_id' => $category->id, 'name' => 'Souris', 'price' => 55.50,
            'stock' => 12, 'description' => 'USB',
        ])->assertCreated()->assertJsonPath('data.category.name', 'Informatique')
            ->assertJsonPath('data.price', '55.50');
        $id = $response->json('data.id');
        $this->getJson('/api/products/'.$id)->assertOk()->assertJsonPath('data.id', $id);
        $this->patchJson('/api/products/'.$id, ['stock' => 20])
            ->assertOk()->assertJsonPath('data.stock', 20)->assertJsonPath('data.name', 'Souris');
        $this->putJson('/api/products/'.$id, [
            'category_id' => $category->id, 'name' => 'Souris USB', 'price' => 60, 'stock' => 22,
        ])->assertOk()->assertJsonPath('data.name', 'Souris USB');
        $this->deleteJson('/api/products/'.$id)->assertNoContent();
        $this->assertDatabaseMissing('products', ['id' => $id]);
    }

    public function test_invalid_product_fields_return_422(): void
    {
        $this->postJson('/api/products', [
            'category_id' => 999, 'name' => '', 'price' => -1, 'stock' => -3,
        ])->assertUnprocessable()->assertJsonValidationErrors(['category_id', 'name', 'price', 'stock']);
    }

    public function test_search_scope_groups_or_and_preserves_category_filter(): void
    {
        $a = $this->category();
        $b = $this->category(['name' => 'Accessoires']);
        $wanted = $this->product($a, ['name' => 'PC', 'description' => 'Lenovo i7']);
        $this->product($b, ['name' => 'Clavier', 'description' => 'Lenovo']);
        $this->product($a, ['name' => 'HP', 'description' => 'Portable']);

        $this->getJson('/api/products?q=Lenovo&category_id='.$a->id)
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $wanted->id);
    }

    public function test_product_filters_pagination_and_safe_sort(): void
    {
        $category = $this->category();
        foreach ([100, 200, 300, 400] as $i => $price) {
            $this->product($category, ['name' => 'Produit '.$i, 'price' => $price]);
        }
        $r = $this->getJson('/api/products?price_min=100&price_max=300&sort=price&direction=desc&per_page=2')
            ->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('data.0.price', '300.00')
            ->assertJsonPath('meta.total', 3)->assertJsonPath('meta.per_page', 2);
        $this->assertStringContainsString('price_min=100', $r->json('links.next'));
        $this->getJson('/api/products?price_max=200')->assertOk()->assertJsonPath('meta.total', 2);
        $this->getJson('/api/products?sort=bad_column&per_page=999')
            ->assertUnprocessable()->assertJsonValidationErrors(['sort', 'per_page']);
    }

    public function test_default_pagination_is_fifteen(): void
    {
        $category = $this->category();
        foreach (range(1, 16) as $i) {
            $this->product($category, ['name' => 'P'.$i]);
        }
        $this->getJson('/api/products')->assertOk()->assertJsonCount(15, 'data')->assertJsonPath('meta.total', 16);
        $this->getJson('/api/products?page=2')->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_client_crud_validation_and_email_unique(): void
    {
        $payload = ['first_name' => 'Amal', 'last_name' => 'Test', 'email' => 'amal@example.test'];
        $r = $this->postJson('/api/clients', $payload)->assertCreated();
        $id = $r->json('data.id');
        $this->postJson('/api/clients', $payload)->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->getJson('/api/clients')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/clients/'.$id)->assertOk()->assertJsonCount(0, 'data.orders');
        $this->patchJson('/api/clients/'.$id, ['email' => $payload['email'], 'phone' => '0600000000'])
            ->assertOk()->assertJsonPath('data.phone', '0600000000');
        $this->deleteJson('/api/clients/'.$id)->assertNoContent();
        $this->getJson('/api/clients/'.$id)->assertNotFound();
    }

    public function test_order_creation_calculates_total_and_consumes_stock(): void
    {
        $category = $this->category();
        $a = $this->product($category, ['price' => '12.30', 'stock' => 10]);
        $b = $this->product($category, ['name' => 'B', 'price' => '0.10', 'stock' => 4]);
        $client = $this->client();

        $r = $this->postJson('/api/orders', [
            'client_id' => $client->id, 'total_amount' => 1,
            'items' => [['product_id' => $a->id, 'quantity' => 2], ['product_id' => $b->id, 'quantity' => 3]],
        ])->assertCreated()->assertJsonPath('message', 'Order created successfully')
            ->assertJsonPath('data.status', 'pending')->assertJsonPath('data.total_amount', '24.90')
            ->assertJsonPath('data.items.0.unit_price', '12.30')->assertJsonPath('data.items.0.subtotal', '24.60')
            ->assertJsonCount(2, 'data.items')->assertJsonPath('data.client.id', $client->id);

        $this->assertDatabaseHas('orders', ['id' => $r->json('data.id'), 'client_id' => $client->id]);
        $this->assertDatabaseCount('order_items', 2);
        $this->assertEquals(8, $a->fresh()->stock);
        $this->assertEquals(1, $b->fresh()->stock);
    }

    public function test_transaction_rolls_back_all_writes_on_second_line_stock_failure(): void
    {
        $category = $this->category();
        $a = $this->product($category, ['stock' => 10]);
        $b = $this->product($category, ['name' => 'B', 'stock' => 1]);
        $client = $this->client();

        $this->postJson('/api/orders', [
            'client_id' => $client->id,
            'items' => [['product_id' => $a->id, 'quantity' => 2], ['product_id' => $b->id, 'quantity' => 3]],
        ])->assertUnprocessable()->assertJsonValidationErrors('items.1.quantity');

        $this->assertDatabaseCount('orders', 0);
        $this->assertDatabaseCount('order_items', 0);
        $this->assertEquals(10, $a->fresh()->stock);
        $this->assertEquals(1, $b->fresh()->stock);
    }

    public function test_order_form_request_rejects_invalid_and_duplicate_items(): void
    {
        $category = $this->category();
        $product = $this->product($category);
        $client = $this->client();

        $this->postJson('/api/orders', ['client_id' => 999, 'items' => []])
            ->assertUnprocessable()->assertJsonValidationErrors(['client_id', 'items']);
        $this->postJson('/api/orders', [
            'client_id' => $client->id, 'items' => [['product_id' => 9999, 'quantity' => 0]],
        ])->assertUnprocessable()->assertJsonValidationErrors(['items.0.product_id', 'items.0.quantity']);
        $this->postJson('/api/orders', [
            'client_id' => $client->id, 'items' => [
                ['product_id' => $product->id, 'quantity' => 1],
                ['product_id' => $product->id, 'quantity' => 2],
            ],
        ])->assertUnprocessable()->assertJsonValidationErrors('items.0.product_id');
        $this->assertDatabaseCount('orders', 0);
    }

    public function test_order_price_snapshot_does_not_change_when_product_price_changes(): void
    {
        $category = $this->category();
        $product = $this->product($category, ['price' => '10.20']);
        $client = $this->client();
        $order = $this->order($client, $product);
        $product->update(['price' => '20.00']);

        $this->getJson('/api/orders/'.$order->id)->assertOk()
            ->assertJsonPath('data.total_amount', '20.40')->assertJsonPath('data.items.0.unit_price', '10.20')
            ->assertJsonPath('data.items.0.product.price', '20.00');
    }

    public function test_order_total_limit_is_validated_and_rolled_back(): void
    {
        $category = $this->category();
        $product = $this->product($category, ['price' => '999999.99', 'stock' => 1000]);
        $client = $this->client();
        $this->postJson('/api/orders', ['client_id' => $client->id, 'items' => [
            ['product_id' => $product->id, 'quantity' => 200],
        ]])->assertUnprocessable()->assertJsonValidationErrors('items');

        $this->assertDatabaseCount('orders', 0);
        $this->assertEquals(1000, $product->fresh()->stock);
    }

    public function test_order_relations_many_to_many_and_latest_order(): void
    {
        $category = $this->category();
        $product = $this->product($category);
        $client = $this->client();
        $first = $this->order($client, $product, 1);
        $second = $this->order($client, $product, 2);

        $this->assertTrue($first->client->is($client));
        $this->assertTrue($first->items->first()->product->is($product));
        $this->assertTrue($first->products->first()->is($product));
        $this->assertEquals(1, $first->products->first()->pivot->quantity);
        $this->assertCount(2, $product->orders);
        $this->assertTrue($client->latestOrder->is($second));
        $this->getJson('/api/clients/'.$client->id)->assertOk()->assertJsonCount(2, 'data.orders')
            ->assertJsonPath('data.latest_order.id', $second->id);
        $this->getJson('/api/orders')->assertOk()->assertJsonPath('data.0.id', $second->id);
    }

    public function test_restrict_product_and_category_while_order_exists(): void
    {
        $category = $this->category();
        $product = $this->product($category);
        $client = $this->client();
        $this->order($client, $product);

        $this->deleteJson('/api/products/'.$product->id)->assertStatus(409);
        $this->deleteJson('/api/categories/'.$category->id)->assertStatus(409);
        $this->assertDatabaseHas('products', ['id' => $product->id]);
    }

    public function test_delete_client_cascades_orders_and_order_items(): void
    {
        $category = $this->category();
        $product = $this->product($category);
        $client = $this->client();
        $order = $this->order($client, $product);

        $this->deleteJson('/api/clients/'.$client->id)->assertNoContent();
        $this->assertDatabaseMissing('orders', ['id' => $order->id]);
        $this->assertDatabaseCount('order_items', 0);
        $this->assertDatabaseHas('products', ['id' => $product->id]);
    }

    public function test_order_factory_has_items_and_correct_total(): void
    {
        $order = Order::factory()->has(OrderItem::factory()->count(3), 'items')->create()->refresh();

        $this->assertInstanceOf(Client::class, $order->client);
        $this->assertCount(3, $order->items);
        $cents = $order->items->sum(fn ($item) => Money::toCents($item->unit_price) * $item->quantity);
        $this->assertSame(Money::fromCents($cents), $order->total_amount);
    }

    public function test_missing_api_model_returns_json_even_without_accept_header(): void
    {
        $this->get('/api/orders/99999')->assertNotFound()->assertJsonStructure(['message']);
    }
}
