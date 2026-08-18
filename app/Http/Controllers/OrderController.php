<?php

namespace App\Http\Controllers;

use App\Enums\OrderStatus;
use App\Http\Requests\StoreOrderRequest;
use App\Models\Order;
use App\Models\OrderStatusHistory;
use App\Models\Product;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class OrderController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        if ($user->isAdmin()) {
            $orders = Order::with('items')->latest()->get();
        } elseif ($user->isCustomer()) {
            $orders = $user->orders()->with('items')->latest()->get();
        } else {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        return response()->json([
            'orders' => $orders,
        ]);
    }

    public function show(Request $request, Order $order): JsonResponse
    {
        Gate::authorize('view', $order);

        return response()->json([
            'order' => $order->load('items'),
        ]);
    }

    public function store(StoreOrderRequest $request): JsonResponse
    {
        $rawItems = $request->validated()['items'];

        // Combine duplicate product IDs before calculating totals
        $combinedItems = [];
        foreach ($rawItems as $item) {
            $productId = (int) $item['product_id'];
            $qty = (int) $item['quantity'];

            if (! isset($combinedItems[$productId])) {
                $combinedItems[$productId] = 0;
            }
            $combinedItems[$productId] += $qty;
        }

        $productIds = array_keys($combinedItems);
        $products = Product::whereIn('id', $productIds)->get()->keyBy('id');

        $itemsToCreate = [];
        $totalAmount = 0.00;

        foreach ($combinedItems as $productId => $requestedQty) {
            $product = $products->get($productId);

            if (! $product || ! $product->is_active) {
                return response()->json([
                    'message' => 'Order rejected. Product is inactive or unavailable.',
                ], 422);
            }

            if ($requestedQty > $product->available_quantity) {
                return response()->json([
                    'message' => 'Order rejected. Requested quantity exceeds available stock.',
                ], 422);
            }

            $unitPrice = (float) $product->price;
            $subtotal = round($unitPrice * $requestedQty, 2);
            $totalAmount += $subtotal;

            $itemsToCreate[] = [
                'product_id' => $product->id,
                'product_name' => $product->name,
                'unit_price' => $unitPrice,
                'quantity' => $requestedQty,
                'subtotal' => $subtotal,
            ];
        }

        $order = DB::transaction(function () use ($request, $totalAmount, $itemsToCreate) {
            $order = Order::create([
                'user_id' => $request->user()->id,
                'total_amount' => round($totalAmount, 2),
                'status' => OrderStatus::PENDING,
            ]);

            foreach ($itemsToCreate as $itemData) {
                $order->items()->create($itemData);
            }

            return $order;
        });

        return response()->json([
            'message' => 'Order created successfully.',
            'order' => $order->load('items'),
        ], 201);
    }

    public function updateStatus(Request $request, Order $order): JsonResponse
    {
        Gate::authorize('update', $order);

        $request->validate([
            'status' => ['required', 'string', Rule::enum(OrderStatus::class)],
        ]);

        $targetStatus = OrderStatus::from($request->input('status'));

        if (! $order->status->canTransitionTo($targetStatus)) {
            return response()->json([
                'message' => 'Invalid order status transition.',
            ], 422);
        }

        try {
            DB::transaction(function () use ($request, $order, $targetStatus) {
                $order->refresh();

                $oldStatus = $order->status;

                if (! $oldStatus->canTransitionTo($targetStatus)) {
                    throw new \Exception('INVALID_TRANSITION');
                }

                // PENDING -> CONFIRMED (Deduct stock with row locking)
                if ($oldStatus === OrderStatus::PENDING && $targetStatus === OrderStatus::CONFIRMED) {
                    $items = $order->items;
                    $productIds = $items->pluck('product_id')->unique();

                    $products = Product::whereIn('id', $productIds)
                        ->lockForUpdate()
                        ->get()
                        ->keyBy('id');

                    foreach ($items as $item) {
                        $product = $products->get($item->product_id);
                        if (! $product || $product->available_quantity < $item->quantity) {
                            throw new \Exception('INSUFFICIENT_STOCK');
                        }
                    }

                    foreach ($items as $item) {
                        $product = $products->get($item->product_id);
                        $product->decrement('available_quantity', $item->quantity);
                    }
                }

                // CONFIRMED -> CANCELLED (Restore stock with row locking)
                if ($oldStatus === OrderStatus::CONFIRMED && $targetStatus === OrderStatus::CANCELLED) {
                    $items = $order->items;
                    $productIds = $items->pluck('product_id')->unique();

                    $products = Product::whereIn('id', $productIds)
                        ->lockForUpdate()
                        ->get()
                        ->keyBy('id');

                    foreach ($items as $item) {
                        $product = $products->get($item->product_id);
                        if ($product) {
                            $product->increment('available_quantity', $item->quantity);
                        }
                    }
                }

                // Update order status
                $order->update(['status' => $targetStatus]);

                // Create OrderStatusHistory record
                OrderStatusHistory::create([
                    'order_id' => $order->id,
                    'user_id' => $request->user()->id,
                    'field' => 'status',
                    'old_value' => $oldStatus->value,
                    'new_value' => $targetStatus->value,
                    'created_at' => now(),
                ]);
            });
        } catch (\Exception $e) {
            if ($e->getMessage() === 'INSUFFICIENT_STOCK') {
                return response()->json([
                    'message' => 'Insufficient stock for one or more products.',
                ], 422);
            }

            if ($e->getMessage() === 'INVALID_TRANSITION') {
                return response()->json([
                    'message' => 'Invalid order status transition.',
                ], 422);
            }

            throw $e;
        }

        return response()->json([
            'message' => "Order status updated to {$targetStatus->value} successfully.",
            'order' => $order->fresh(['items', 'statusHistories']),
        ]);
    }
}
