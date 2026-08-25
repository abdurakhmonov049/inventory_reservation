<?php

namespace App\Http\Controllers;

use App\Models\Reservation;
use App\Models\ReservationItem;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class ReservationController extends Controller
{
    /**
     * CREATE RESERVATION
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'warehouse_id' => ['required', 'integer', 'exists:warehouses,id'],

            'items' => ['required', 'array', 'min:1'],

            'items.*.product_id' => [
                'required',
                'integer',
                'exists:products,id'
            ],

            'items.*.quantity' => [
                'required',
                'integer',
                'min:1'
            ],
        ]);

        $idempotencyKey = $request->header('Idempotency-Key');

        if (!$idempotencyKey) {
            return response()->json([
                'message' => 'Idempotency-Key header is required'
            ], 400);
        }

        $reservation = DB::transaction(function () use (
            $validated,
            $idempotencyKey
        ) {

            // Idempotency check
            $existing = Reservation::where(
                'idempotency_key',
                $idempotencyKey
            )->first();

            if ($existing) {
                return $existing->load('items');
            }

            // Create reservation
            $reservation = Reservation::create([
                'warehouse_id' => $validated['warehouse_id'],
                'status' => 'active',
                'expires_at' => now()->addMinutes(15),
                'idempotency_key' => $idempotencyKey,
            ]);

            foreach ($validated['items'] as $item) {

                // Lock stock row
                $stock = DB::table('stocks')
                    ->where('warehouse_id', $validated['warehouse_id'])
                    ->where('product_id', $item['product_id'])
                    ->lockForUpdate()
                    ->first();

                if (!$stock) {
                    throw new \Exception(
                        'Stock not found for product ID ' .
                        $item['product_id']
                    );
                }

                // Calculate active reserved quantity
                $reservedQuantity = DB::table('reservation_items')
                    ->join(
                        'reservations',
                        'reservations.id',
                        '=',
                        'reservation_items.reservation_id'
                    )
                    ->where(
                        'reservation_items.product_id',
                        $item['product_id']
                    )
                    ->where(
                        'reservations.warehouse_id',
                        $validated['warehouse_id']
                    )
                    ->where(
                        'reservations.status',
                        'active'
                    )
                    ->where(
                        'reservations.expires_at',
                        '>',
                        now()
                    )
                    ->sum('reservation_items.quantity');

                $available = $stock->quantity - $reservedQuantity;

                if ($available < $item['quantity']) {
                    throw new \Exception(
                        'Not enough stock for product ID ' .
                        $item['product_id']
                    );
                }

                ReservationItem::create([
                    'reservation_id' => $reservation->id,
                    'product_id' => $item['product_id'],
                    'quantity' => $item['quantity'],
                ]);
            }

            return $reservation->load('items');
        });

        return response()->json([
            'message' => 'Reservation created successfully',
            'reservation' => $reservation
        ], 201);
    }


    /**
     * GET RESERVATION
     */
    public function show(int $reservation): JsonResponse
    {
        $reservation = Reservation::with('items')
            ->find($reservation);

        if (!$reservation) {
            return response()->json([
                'message' => 'Reservation not found'
            ], 404);
        }

        // Lazy expiration
        if (
            $reservation->status === 'active' &&
            $reservation->expires_at <= now()
        ) {
            $reservation->update([
                'status' => 'expired'
            ]);

            $reservation->refresh();
        }

        return response()->json([
            'reservation' => $reservation
        ]);
    }


    /**
     * CONFIRM RESERVATION
     */
    public function confirm(int $reservation): JsonResponse
    {
        return DB::transaction(function () use ($reservation) {

            $reservation = Reservation::where(
                'id',
                $reservation
            )
                ->lockForUpdate()
                ->first();

            if (!$reservation) {
                return response()->json([
                    'message' => 'Reservation not found'
                ], 404);
            }

            // Already confirmed
            if ($reservation->status === 'confirmed') {
                return response()->json([
                    'message' => 'Reservation already confirmed',
                    'reservation' => $reservation->load('items')
                ]);
            }

            // Expired
            if (
                $reservation->status === 'active' &&
                $reservation->expires_at <= now()
            ) {
                $reservation->update([
                    'status' => 'expired'
                ]);

                return response()->json([
                    'message' => 'Reservation has expired'
                ], 409);
            }

            // Invalid state
            if ($reservation->status !== 'active') {
                return response()->json([
                    'message' => 'Reservation cannot be confirmed',
                    'status' => $reservation->status
                ], 409);
            }

            // Confirm
            $reservation->update([
                'status' => 'confirmed'
            ]);

            return response()->json([
                'message' => 'Reservation confirmed successfully',
                'reservation' => $reservation
                    ->fresh()
                    ->load('items')
            ]);
        });
    }


    /**
     * CANCEL RESERVATION
     */
    public function cancel(int $reservation): JsonResponse
    {
        return DB::transaction(function () use ($reservation) {

            $reservation = Reservation::where(
                'id',
                $reservation
            )
                ->lockForUpdate()
                ->first();

            if (!$reservation) {
                return response()->json([
                    'message' => 'Reservation not found'
                ], 404);
            }

            // Already cancelled
            if ($reservation->status === 'cancelled') {
                return response()->json([
                    'message' => 'Reservation already cancelled',
                    'reservation' => $reservation->load('items')
                ]);
            }

            // Confirmed cannot be cancelled
            if ($reservation->status === 'confirmed') {
                return response()->json([
                    'message' => 'Confirmed reservation cannot be cancelled'
                ], 409);
            }

            // Expired
            if (
                $reservation->status === 'active' &&
                $reservation->expires_at <= now()
            ) {
                $reservation->update([
                    'status' => 'expired'
                ]);

                return response()->json([
                    'message' => 'Reservation has expired'
                ], 409);
            }

            // Cancel
            $reservation->update([
                'status' => 'cancelled'
            ]);

            return response()->json([
                'message' => 'Reservation cancelled successfully',
                'reservation' => $reservation
                    ->fresh()
                    ->load('items')
            ]);
        });
    }
}
