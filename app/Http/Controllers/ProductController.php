<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreProductRequest;
use App\Http\Requests\UpdateProductRequest;
use App\Models\Product;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class ProductController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $products = $user->isAdmin()
            ? Product::all()
            : Product::where('is_active', true)->get();

        return response()->json([
            'products' => $products,
        ]);
    }

    public function store(StoreProductRequest $request): JsonResponse
    {
        $product = Product::create($request->validated());

        return response()->json([
            'message' => 'Product created successfully.',
            'product' => $product,
        ], 201);
    }

    public function show(Request $request, Product $product): JsonResponse
    {
        $user = $request->user();

        if (! $user->isAdmin() && ! $product->is_active) {
            return response()->json(['message' => 'Product not found.'], 404);
        }

        return response()->json([
            'product' => $product,
        ]);
    }

    public function update(UpdateProductRequest $request, Product $product): JsonResponse
    {
        $product->update($request->validated());

        return response()->json([
            'message' => 'Product updated successfully.',
            'product' => $product->fresh(),
        ]);
    }

    public function deactivate(Request $request, Product $product): JsonResponse
    {
        Gate::authorize('update', $product);

        $product->update(['is_active' => false]);

        return response()->json([
            'message' => 'Product deactivated successfully.',
            'product' => $product->fresh(),
        ]);
    }
}
