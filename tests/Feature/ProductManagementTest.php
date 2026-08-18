<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductManagementTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected User $customer;

    protected Product $activeProduct;

    protected Product $inactiveProduct;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::create([
            'name' => 'Admin',
            'email' => 'admin@example.com',
            'password' => bcrypt('password'),
            'role' => 'admin',
        ]);

        $this->customer = User::create([
            'name' => 'Customer',
            'email' => 'customer@example.com',
            'password' => bcrypt('password'),
            'role' => 'customer',
        ]);

        $this->activeProduct = Product::create([
            'name' => 'Keyboard',
            'price' => 1500.00,
            'available_quantity' => 20,
            'is_active' => true,
        ]);

        $this->inactiveProduct = Product::create([
            'name' => 'Old Laptop Bag',
            'price' => 500.00,
            'available_quantity' => 10,
            'is_active' => false,
        ]);
    }

    public function test_unauthenticated_user_cannot_access_product_operations(): void
    {
        $this->getJson('/products')->assertStatus(401);
        $this->postJson('/products', [])->assertStatus(401);
        $this->putJson("/products/{$this->activeProduct->id}", [])->assertStatus(401);
        $this->patchJson("/products/{$this->activeProduct->id}/deactivate")->assertStatus(401);
    }

    public function test_admin_can_list_all_products_including_inactive(): void
    {
        $response = $this->actingAs($this->admin)->getJson('/products');

        $response->assertStatus(200)
            ->assertJsonCount(2, 'products')
            ->assertJsonFragment(['name' => 'Keyboard'])
            ->assertJsonFragment(['name' => 'Old Laptop Bag']);
    }

    public function test_customer_can_list_active_products_only(): void
    {
        $response = $this->actingAs($this->customer)->getJson('/products');

        $response->assertStatus(200)
            ->assertJsonCount(1, 'products')
            ->assertJsonFragment(['name' => 'Keyboard'])
            ->assertJsonMissing(['name' => 'Old Laptop Bag']);
    }

    public function test_customer_cannot_create_product(): void
    {
        $response = $this->actingAs($this->customer)->postJson('/products', [
            'name' => 'Mouse',
            'price' => 500,
            'available_quantity' => 10,
            'is_active' => true,
        ]);

        $response->assertStatus(403);
    }

    public function test_customer_cannot_update_product(): void
    {
        $response = $this->actingAs($this->customer)->putJson("/products/{$this->activeProduct->id}", [
            'price' => 2000,
        ]);

        $response->assertStatus(403);
    }

    public function test_customer_cannot_deactivate_product(): void
    {
        $response = $this->actingAs($this->customer)->patchJson("/products/{$this->activeProduct->id}/deactivate");

        $response->assertStatus(403);
    }

    public function test_admin_can_create_valid_product(): void
    {
        $response = $this->actingAs($this->admin)->postJson('/products', [
            'name' => 'Monitor',
            'price' => 12000.00,
            'available_quantity' => 15,
            'is_active' => true,
        ]);

        $response->assertStatus(201)
            ->assertJsonPath('product.name', 'Monitor');

        $this->assertDatabaseHas('products', [
            'name' => 'Monitor',
            'price' => 12000.00,
            'available_quantity' => 15,
            'is_active' => true,
        ]);
    }

    public function test_product_creation_validation_rejects_invalid_inputs(): void
    {
        // Missing name
        $this->actingAs($this->admin)->postJson('/products', [
            'price' => 100,
            'available_quantity' => 5,
        ])->assertStatus(422)->assertJsonValidationErrors(['name']);

        // Negative price
        $this->actingAs($this->admin)->postJson('/products', [
            'name' => 'Invalid Product',
            'price' => -50,
            'available_quantity' => 5,
        ])->assertStatus(422)->assertJsonValidationErrors(['price']);

        // Negative quantity
        $this->actingAs($this->admin)->postJson('/products', [
            'name' => 'Invalid Product',
            'price' => 100,
            'available_quantity' => -5,
        ])->assertStatus(422)->assertJsonValidationErrors(['available_quantity']);
    }

    public function test_admin_can_update_product(): void
    {
        $response = $this->actingAs($this->admin)->putJson("/products/{$this->activeProduct->id}", [
            'name' => 'Mechanical Keyboard',
            'price' => 2500.00,
            'available_quantity' => 15,
        ]);

        $response->assertStatus(200)
            ->assertJsonPath('product.name', 'Mechanical Keyboard')
            ->assertJsonPath('product.price', '2500.00');

        $this->assertDatabaseHas('products', [
            'id' => $this->activeProduct->id,
            'name' => 'Mechanical Keyboard',
            'price' => 2500.00,
            'available_quantity' => 15,
        ]);
    }

    public function test_invalid_product_update_is_rejected(): void
    {
        $response = $this->actingAs($this->admin)->putJson("/products/{$this->activeProduct->id}", [
            'price' => -100,
        ]);

        $response->assertStatus(422)->assertJsonValidationErrors(['price']);
    }

    public function test_admin_can_deactivate_product(): void
    {
        $response = $this->actingAs($this->admin)->patchJson("/products/{$this->activeProduct->id}/deactivate");

        $response->assertStatus(200);

        $this->assertDatabaseHas('products', [
            'id' => $this->activeProduct->id,
            'is_active' => false,
        ]);

        // Customer cannot see deactivated product
        $customerList = $this->actingAs($this->customer)->getJson('/products');
        $customerList->assertStatus(200)
            ->assertJsonMissing(['id' => $this->activeProduct->id]);

        // Admin can still see deactivated product
        $adminList = $this->actingAs($this->admin)->getJson('/products');
        $adminList->assertStatus(200)
            ->assertJsonFragment(['id' => $this->activeProduct->id]);
    }

    public function test_updating_product_does_not_modify_historical_order_items(): void
    {
        $order = Order::create([
            'user_id' => $this->customer->id,
            'total_amount' => 1500.00,
            'status' => OrderStatus::PENDING,
        ]);

        $orderItem = OrderItem::create([
            'order_id' => $order->id,
            'product_id' => $this->activeProduct->id,
            'product_name' => 'Keyboard',
            'unit_price' => 1500.00,
            'quantity' => 1,
            'subtotal' => 1500.00,
        ]);

        // Admin updates product name and price
        $this->actingAs($this->admin)->putJson("/products/{$this->activeProduct->id}", [
            'name' => 'Wireless Keyboard',
            'price' => 3000.00,
        ])->assertStatus(200);

        // Verify historical order item snapshot remains completely unchanged
        $this->assertDatabaseHas('order_items', [
            'id' => $orderItem->id,
            'product_name' => 'Keyboard',
            'unit_price' => 1500.00,
            'subtotal' => 1500.00,
        ]);
    }
}
