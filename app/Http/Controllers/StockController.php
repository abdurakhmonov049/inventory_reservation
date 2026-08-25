<?php

namespace App\Http\Controllers;

use App\Models\Stock;
use App\Models\Warehouse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StockController extends Controller
{
    public function store(Request $request, Warehouse $warehouse): JsonResponse
    {
        $validated = $request->validate([
            'product_id' => ['required', 'integer', 'exists:products,id'],
            'quantity' => ['required', 'integer', 'min:1'],
        ]);

        $stock = Stock::firstOrCreate(
            [
                'warehouse_id' => $warehouse->id,
                'product_id' => $validated['product_id'],
            ],
            [
                'quantity' => 0,
            ]
        );

        $stock->quantity += $validated['quantity'];
        $stock->save();

        return response()->json([
            'message' => 'Stock added successfully',
            'stock' => $stock,
        ], 201);
    }

    public function show(
        Warehouse $warehouse,
        int $product
    ): JsonResponse {
        $stock = Stock::where('warehouse_id', $warehouse->id)
            ->where('product_id', $product)
            ->first();

        if (!$stock) {
            return response()->json([
                'message' => 'Stock not found',
            ], 404);
        }

        return response()->json([
            'warehouse_id' => $warehouse->id,
            'product_id' => $product,
            'physical_stock' => $stock->quantity,
            'available_stock' => $stock->quantity,
        ]);
    }
}
