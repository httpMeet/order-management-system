<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthAndAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected User $customer1;

    protected User $customer2;

    protected Order $customer1Order;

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

        $this->customer1Order = Order::create([
            'user_id' => $this->customer1->id,
            'total_amount' => 1300.00,
            'status' => OrderStatus::PENDING,
        ]);
    }

    public function test_valid_admin_credentials_authenticate(): void
    {
        $response = $this->postJson('/login', [
            'email' => 'admin@example.com',
            'password' => 'password',
        ]);

        $response->assertStatus(200)
            ->assertJson([
                'message' => 'Authenticated successfully.',
                'user' => [
                    'email' => 'admin@example.com',
                    'role' => 'admin',
                ],
            ]);

        $this->assertAuthenticatedAs($this->admin);
    }

    public function test_valid_customer_credentials_authenticate(): void
    {
        $response = $this->postJson('/login', [
            'email' => 'customer1@example.com',
            'password' => 'password',
        ]);

        $response->assertStatus(200)
            ->assertJson([
                'message' => 'Authenticated successfully.',
                'user' => [
                    'email' => 'customer1@example.com',
                    'role' => 'customer',
                ],
            ]);

        $this->assertAuthenticatedAs($this->customer1);
    }

    public function test_invalid_credentials_are_rejected(): void
    {
        $response = $this->postJson('/login', [
            'email' => 'customer1@example.com',
            'password' => 'wrong-password',
        ]);

        $response->assertStatus(401)
            ->assertJson([
                'message' => 'Invalid credentials.',
            ]);

        $this->assertGuest();
    }

    public function test_unauthenticated_users_cannot_access_protected_routes(): void
    {
        $response = $this->getJson('/me');

        $response->assertStatus(401);
    }

    public function test_admin_recognized_as_admin_and_can_access_admin_route(): void
    {
        $response = $this->actingAs($this->admin)->getJson('/admin/test');

        $response->assertStatus(200)
            ->assertJson(['message' => 'Welcome Admin']);
    }

    public function test_customer_cannot_access_admin_protected_route(): void
    {
        $response = $this->actingAs($this->customer1)->getJson('/admin/test');

        $response->assertStatus(403);
    }

    public function test_customer1_can_view_own_order(): void
    {
        $response = $this->actingAs($this->customer1)->getJson("/orders/{$this->customer1Order->id}");

        $response->assertStatus(200)
            ->assertJsonPath('order.id', $this->customer1Order->id);
    }

    public function test_customer2_cannot_view_customer1_order_idor_prevention(): void
    {
        $response = $this->actingAs($this->customer2)->getJson("/orders/{$this->customer1Order->id}");

        $response->assertStatus(403);
    }

    public function test_admin_can_view_customer1_order(): void
    {
        $response = $this->actingAs($this->admin)->getJson("/orders/{$this->customer1Order->id}");

        $response->assertStatus(200)
            ->assertJsonPath('order.id', $this->customer1Order->id);
    }

    public function test_customer_cannot_modify_order_status(): void
    {
        $response = $this->actingAs($this->customer1)->patchJson("/orders/{$this->customer1Order->id}/status", [
            'status' => 'confirmed',
        ]);

        $response->assertStatus(403);
    }

    public function test_admin_authorized_to_modify_order_status(): void
    {
        $response = $this->actingAs($this->admin)->patchJson("/orders/{$this->customer1Order->id}/status", [
            'status' => 'confirmed',
        ]);

        $response->assertStatus(200)
            ->assertJsonPath('order.status', 'confirmed');
    }

    public function test_user_can_logout(): void
    {
        $this->actingAs($this->customer1);

        $response = $this->postJson('/logout');

        $response->assertStatus(200)
            ->assertJson(['message' => 'Logged out successfully.']);

        $this->assertGuest();
    }
}
