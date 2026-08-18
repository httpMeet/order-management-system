<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OrderProcessingTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected User $customer1;

    protected User $customer2;

    protected Product $product;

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

        $this->product = Product::create([
            'name' => 'Keyboard',
            'price' => 500.00,
            'available_quantity' => 5,
            'is_active' => true,
        ]);
    }

    protected function createPendingOrder(User $customer, int $quantity = 2): Order
    {
        $order = Order::create([
            'user_id' => $customer->id,
            'total_amount' => 500.00 * $quantity,
            'status' => OrderStatus::PENDING,
        ]);

        OrderItem::create([
            'order_id' => $order->id,
            'product_id' => $this->product->id,
            'product_name' => $this->product->name,
            'unit_price' => 500.00,
            'quantity' => $quantity,
            'subtotal' => 500.00 * $quantity,
        ]);

        return $order;
    }

    public function test_admin_can_confirm_pending_order_and_stock_is_deducted(): void
    {
        $order = $this->createPendingOrder($this->customer1, 2);

        $response = $this->actingAs($this->admin)->patchJson("/orders/{$order->id}/status", [
            'status' => 'confirmed',
        ]);

        $response->assertStatus(200);

        $this->assertDatabaseHas('orders', [
            'id' => $order->id,
            'status' => 'confirmed',
        ]);

        // Stock deducted from 5 to 3
        $this->assertDatabaseHas('products', [
            'id' => $this->product->id,
            'available_quantity' => 3,
        ]);

        // Audit history created
        $this->assertDatabaseHas('order_status_histories', [
            'order_id' => $order->id,
            'user_id' => $this->admin->id,
            'field' => 'status',
            'old_value' => 'pending',
            'new_value' => 'confirmed',
        ]);
    }

    public function test_customer_cannot_change_order_status(): void
    {
        $order = $this->createPendingOrder($this->customer1, 2);

        $response = $this->actingAs($this->customer1)->patchJson("/orders/{$order->id}/status", [
            'status' => 'confirmed',
        ]);

        $response->assertStatus(403);

        $this->assertDatabaseHas('orders', [
            'id' => $order->id,
            'status' => 'pending',
        ]);

        $this->assertDatabaseCount('order_status_histories', 0);
    }

    public function test_pending_to_completed_fails(): void
    {
        $order = $this->createPendingOrder($this->customer1, 2);

        $response = $this->actingAs($this->admin)->patchJson("/orders/{$order->id}/status", [
            'status' => 'completed',
        ]);

        $response->assertStatus(422)
            ->assertJson(['message' => 'Invalid order status transition.']);

        $this->assertDatabaseCount('order_status_histories', 0);
    }

    public function test_confirmed_to_completed_works(): void
    {
        $order = $this->createPendingOrder($this->customer1, 2);

        // Confirm first
        $this->actingAs($this->admin)->patchJson("/orders/{$order->id}/status", ['status' => 'confirmed']);

        // Complete
        $response = $this->actingAs($this->admin)->patchJson("/orders/{$order->id}/status", [
            'status' => 'completed',
        ]);

        $response->assertStatus(200);

        $this->assertDatabaseHas('orders', [
            'id' => $order->id,
            'status' => 'completed',
        ]);

        // Audit history created for completed
        $this->assertDatabaseHas('order_status_histories', [
            'order_id' => $order->id,
            'user_id' => $this->admin->id,
            'field' => 'status',
            'old_value' => 'confirmed',
            'new_value' => 'completed',
        ]);
    }

    public function test_confirmed_to_cancelled_restores_stock(): void
    {
        $order = $this->createPendingOrder($this->customer1, 2);

        // Confirm order -> stock becomes 3
        $this->actingAs($this->admin)->patchJson("/orders/{$order->id}/status", ['status' => 'confirmed']);
        $this->assertDatabaseHas('products', ['id' => $this->product->id, 'available_quantity' => 3]);

        // Cancel order -> stock restored back to 5
        $response = $this->actingAs($this->admin)->patchJson("/orders/{$order->id}/status", [
            'status' => 'cancelled',
        ]);

        $response->assertStatus(200);

        $this->assertDatabaseHas('orders', ['id' => $order->id, 'status' => 'cancelled']);
        $this->assertDatabaseHas('products', ['id' => $this->product->id, 'available_quantity' => 5]);

        $this->assertDatabaseHas('order_status_histories', [
            'order_id' => $order->id,
            'user_id' => $this->admin->id,
            'field' => 'status',
            'old_value' => 'confirmed',
            'new_value' => 'cancelled',
        ]);
    }

    public function test_pending_to_cancelled_does_not_change_stock(): void
    {
        $order = $this->createPendingOrder($this->customer1, 2);

        $response = $this->actingAs($this->admin)->patchJson("/orders/{$order->id}/status", [
            'status' => 'cancelled',
        ]);

        $response->assertStatus(200);

        $this->assertDatabaseHas('orders', ['id' => $order->id, 'status' => 'cancelled']);
        // Stock remains 5 because it was never deducted during pending
        $this->assertDatabaseHas('products', ['id' => $this->product->id, 'available_quantity' => 5]);

        $this->assertDatabaseHas('order_status_histories', [
            'order_id' => $order->id,
            'user_id' => $this->admin->id,
            'field' => 'status',
            'old_value' => 'pending',
            'new_value' => 'cancelled',
        ]);
    }

    public function test_completed_to_cancelled_fails(): void
    {
        $order = $this->createPendingOrder($this->customer1, 2);

        $this->actingAs($this->admin)->patchJson("/orders/{$order->id}/status", ['status' => 'confirmed']);
        $this->actingAs($this->admin)->patchJson("/orders/{$order->id}/status", ['status' => 'completed']);

        $response = $this->actingAs($this->admin)->patchJson("/orders/{$order->id}/status", [
            'status' => 'cancelled',
        ]);

        $response->assertStatus(422)
            ->assertJson(['message' => 'Invalid order status transition.']);

        $this->assertDatabaseHas('orders', ['id' => $order->id, 'status' => 'completed']);
    }

    public function test_cancelled_to_confirmed_fails(): void
    {
        $order = $this->createPendingOrder($this->customer1, 2);

        $this->actingAs($this->admin)->patchJson("/orders/{$order->id}/status", ['status' => 'cancelled']);

        $response = $this->actingAs($this->admin)->patchJson("/orders/{$order->id}/status", [
            'status' => 'confirmed',
        ]);

        $response->assertStatus(422)
            ->assertJson(['message' => 'Invalid order status transition.']);

        $this->assertDatabaseHas('orders', ['id' => $order->id, 'status' => 'cancelled']);
    }

    public function test_confirmation_fails_when_current_stock_is_insufficient(): void
    {
        $order = $this->createPendingOrder($this->customer1, 5); // requests 5 units

        // Manually decrease product stock to 2 prior to confirmation
        $this->product->update(['available_quantity' => 2]);

        $response = $this->actingAs($this->admin)->patchJson("/orders/{$order->id}/status", [
            'status' => 'confirmed',
        ]);

        $response->assertStatus(422)
            ->assertJson(['message' => 'Insufficient stock for one or more products.']);

        // Order remains pending, stock remains 2 (does not become negative)
        $this->assertDatabaseHas('orders', ['id' => $order->id, 'status' => 'pending']);
        $this->assertDatabaseHas('products', ['id' => $this->product->id, 'available_quantity' => 2]);
        $this->assertDatabaseCount('order_status_histories', 0);
    }

    public function test_invalid_status_transition_does_not_create_history(): void
    {
        $order = $this->createPendingOrder($this->customer1, 2);

        $this->actingAs($this->admin)->patchJson("/orders/{$order->id}/status", [
            'status' => 'invalid_status_string',
        ])->assertStatus(422);

        $this->assertDatabaseCount('order_status_histories', 0);
    }

    public function test_customer_cannot_view_or_modify_another_customers_order(): void
    {
        $order1 = $this->createPendingOrder($this->customer1, 2);

        // Customer 2 attempt to view -> 403
        $this->actingAs($this->customer2)->getJson("/orders/{$order1->id}")->assertStatus(403);

        // Customer 2 attempt to modify status -> 403
        $this->actingAs($this->customer2)->patchJson("/orders/{$order1->id}/status", [
            'status' => 'confirmed',
        ])->assertStatus(403);
    }
}
