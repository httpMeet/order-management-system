<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OrderCreationTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected User $customer1;

    protected User $customer2;

    protected Product $keyboard;

    protected Product $mouse;

    protected Product $inactiveBag;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::create([
            'name' => 'Admin',
            'email' => 'admin@example.com',
            'password' => bcrypt('password'),
            'role' => 'admin',
        ]);

        $this->customer1 = User::create([
            'name' => 'Customer One',
            'email' => 'customer1@example.com',
            'password' => bcrypt('password'),
            'role' => 'customer',
        ]);

        $this->customer2 = User::create([
            'name' => 'Customer Two',
            'email' => 'customer2@example.com',
            'password' => bcrypt('password'),
            'role' => 'customer',
        ]);

        $this->keyboard = Product::create([
            'name' => 'Keyboard',
            'price' => 800.00,
            'available_quantity' => 5,
            'is_active' => true,
        ]);

        $this->mouse = Product::create([
            'name' => 'Mouse',
            'price' => 500.00,
            'available_quantity' => 10,
            'is_active' => true,
        ]);

        $this->inactiveBag = Product::create([
            'name' => 'Old Bag',
            'price' => 200.00,
            'available_quantity' => 10,
            'is_active' => false,
        ]);
    }

    public function test_customer_can_create_order(): void
    {
        $response = $this->actingAs($this->customer1)->postJson('/orders', [
            'items' => [
                ['product_id' => $this->keyboard->id, 'quantity' => 2],
                ['product_id' => $this->mouse->id, 'quantity' => 1],
            ],
        ]);

        $response->assertStatus(201)
            ->assertJsonPath('order.status', 'pending')
            ->assertJsonPath('order.total_amount', '2100.00');

        $this->assertDatabaseHas('orders', [
            'user_id' => $this->customer1->id,
            'total_amount' => 2100.00,
            'status' => 'pending',
        ]);

        $this->assertDatabaseHas('order_items', [
            'product_id' => $this->keyboard->id,
            'product_name' => 'Keyboard',
            'unit_price' => 800.00,
            'quantity' => 2,
            'subtotal' => 1600.00,
        ]);

        $this->assertDatabaseHas('order_items', [
            'product_id' => $this->mouse->id,
            'product_name' => 'Mouse',
            'unit_price' => 500.00,
            'quantity' => 1,
            'subtotal' => 500.00,
        ]);
    }

    public function test_admin_cannot_create_customer_order(): void
    {
        $response = $this->actingAs($this->admin)->postJson('/orders', [
            'items' => [
                ['product_id' => $this->keyboard->id, 'quantity' => 1],
            ],
        ]);

        $response->assertStatus(403);
    }

    public function test_unauthenticated_user_cannot_create_order(): void
    {
        $response = $this->postJson('/orders', [
            'items' => [
                ['product_id' => $this->keyboard->id, 'quantity' => 1],
            ],
        ]);

        $response->assertStatus(401);
    }

    public function test_validation_rejects_empty_or_invalid_items(): void
    {
        // Empty items
        $this->actingAs($this->customer1)->postJson('/orders', [
            'items' => [],
        ])->assertStatus(422)->assertJsonValidationErrors(['items']);

        // Missing product_id
        $this->actingAs($this->customer1)->postJson('/orders', [
            'items' => [['quantity' => 1]],
        ])->assertStatus(422)->assertJsonValidationErrors(['items.0.product_id']);

        // Missing quantity
        $this->actingAs($this->customer1)->postJson('/orders', [
            'items' => [['product_id' => $this->keyboard->id]],
        ])->assertStatus(422)->assertJsonValidationErrors(['items.0.quantity']);

        // Quantity 0
        $this->actingAs($this->customer1)->postJson('/orders', [
            'items' => [['product_id' => $this->keyboard->id, 'quantity' => 0]],
        ])->assertStatus(422)->assertJsonValidationErrors(['items.0.quantity']);

        // Nonexistent product
        $this->actingAs($this->customer1)->postJson('/orders', [
            'items' => [['product_id' => 99999, 'quantity' => 1]],
        ])->assertStatus(422)->assertJsonValidationErrors(['items.0.product_id']);
    }

    public function test_customer_cannot_order_inactive_product(): void
    {
        $response = $this->actingAs($this->customer1)->postJson('/orders', [
            'items' => [
                ['product_id' => $this->keyboard->id, 'quantity' => 1],
                ['product_id' => $this->inactiveBag->id, 'quantity' => 1],
            ],
        ]);

        $response->assertStatus(422);
        $this->assertDatabaseCount('orders', 0);
        $this->assertDatabaseCount('order_items', 0);
    }

    public function test_customer_cannot_order_more_than_available_quantity(): void
    {
        $response = $this->actingAs($this->customer1)->postJson('/orders', [
            'items' => [
                ['product_id' => $this->keyboard->id, 'quantity' => 10], // available: 5
            ],
        ]);

        $response->assertStatus(422);
        $this->assertDatabaseCount('orders', 0);
    }

    public function test_duplicate_product_ids_are_combined_and_validated(): void
    {
        // 3 + 3 = 6 > available quantity of 5
        $responseExceeded = $this->actingAs($this->customer1)->postJson('/orders', [
            'items' => [
                ['product_id' => $this->keyboard->id, 'quantity' => 3],
                ['product_id' => $this->keyboard->id, 'quantity' => 3],
            ],
        ]);
        $responseExceeded->assertStatus(422);

        // 2 + 2 = 4 <= available quantity of 5 -> valid
        $responseValid = $this->actingAs($this->customer1)->postJson('/orders', [
            'items' => [
                ['product_id' => $this->keyboard->id, 'quantity' => 2],
                ['product_id' => $this->keyboard->id, 'quantity' => 2],
            ],
        ]);
        $responseValid->assertStatus(201);
        $this->assertDatabaseHas('order_items', [
            'product_id' => $this->keyboard->id,
            'quantity' => 4,
            'subtotal' => 3200.00,
        ]);
    }

    public function test_server_calculates_prices_and_ignores_client_supplied_totals(): void
    {
        $response = $this->actingAs($this->customer1)->postJson('/orders', [
            'items' => [
                [
                    'product_id' => $this->keyboard->id,
                    'quantity' => 2,
                    'unit_price' => 1.00, // Attempt price manipulation
                    'subtotal' => 2.00,
                ],
            ],
            'total_amount' => 2.00, // Attempt total manipulation
            'status' => 'confirmed', // Attempt status manipulation
        ]);

        $response->assertStatus(201)
            ->assertJsonPath('order.status', 'pending')
            ->assertJsonPath('order.total_amount', '1600.00');

        $this->assertDatabaseHas('orders', [
            'total_amount' => 1600.00,
            'status' => 'pending',
        ]);
    }

    public function test_order_item_snapshots_product_name_and_unit_price(): void
    {
        $this->actingAs($this->customer1)->postJson('/orders', [
            'items' => [
                ['product_id' => $this->keyboard->id, 'quantity' => 1],
            ],
        ]);

        // Admin updates product name and price later
        $this->actingAs($this->admin)->putJson("/products/{$this->keyboard->id}", [
            'name' => 'RGB Mechanical Keyboard',
            'price' => 1200.00,
        ]);

        // Verify historical order item snapshot remains unchanged
        $this->assertDatabaseHas('order_items', [
            'product_id' => $this->keyboard->id,
            'product_name' => 'Keyboard',
            'unit_price' => 800.00,
            'subtotal' => 800.00,
        ]);
    }

    public function test_product_quantity_is_not_deducted_upon_order_creation(): void
    {
        $this->actingAs($this->customer1)->postJson('/orders', [
            'items' => [
                ['product_id' => $this->keyboard->id, 'quantity' => 3],
            ],
        ])->assertStatus(201);

        // Quantity should still be 5
        $this->assertDatabaseHas('products', [
            'id' => $this->keyboard->id,
            'available_quantity' => 5,
        ]);
    }

    public function test_customer_can_list_their_own_orders_only(): void
    {
        // Order for customer 1
        $order1 = Order::create([
            'user_id' => $this->customer1->id,
            'total_amount' => 800.00,
            'status' => OrderStatus::PENDING,
        ]);

        // Order for customer 2
        $order2 = Order::create([
            'user_id' => $this->customer2->id,
            'total_amount' => 500.00,
            'status' => OrderStatus::PENDING,
        ]);

        // Customer 1 list
        $response1 = $this->actingAs($this->customer1)->getJson('/orders');
        $response1->assertStatus(200)
            ->assertJsonCount(1, 'orders')
            ->assertJsonPath('orders.0.id', $order1->id);

        // Customer 2 list
        $response2 = $this->actingAs($this->customer2)->getJson('/orders');
        $response2->assertStatus(200)
            ->assertJsonCount(1, 'orders')
            ->assertJsonPath('orders.0.id', $order2->id);

        // Admin can list all orders
        $adminResponse = $this->actingAs($this->admin)->getJson('/orders');
        $adminResponse->assertStatus(200)
            ->assertJsonCount(2, 'orders');
    }

    public function test_unauthenticated_user_cannot_list_orders(): void
    {
        $this->getJson('/orders')->assertStatus(401);
    }

    public function test_customer_can_view_own_order_details_but_not_others(): void
    {
        $order1 = Order::create([
            'user_id' => $this->customer1->id,
            'total_amount' => 800.00,
            'status' => OrderStatus::PENDING,
        ]);

        // Customer 1 views own order -> 200
        $this->actingAs($this->customer1)->getJson("/orders/{$order1->id}")
            ->assertStatus(200)
            ->assertJsonPath('order.id', $order1->id);

        // Customer 2 views Customer 1 order -> 403 (IDOR Protection)
        $this->actingAs($this->customer2)->getJson("/orders/{$order1->id}")
            ->assertStatus(403);
    }

    public function test_invalid_order_creates_no_records(): void
    {
        $this->assertDatabaseCount('orders', 0);
        $this->assertDatabaseCount('order_items', 0);

        // Request containing valid item + inactive item -> rejected
        $this->actingAs($this->customer1)->postJson('/orders', [
            'items' => [
                ['product_id' => $this->keyboard->id, 'quantity' => 1],
                ['product_id' => $this->inactiveBag->id, 'quantity' => 1],
            ],
        ])->assertStatus(422);

        // Database remains empty
        $this->assertDatabaseCount('orders', 0);
        $this->assertDatabaseCount('order_items', 0);
    }
}
