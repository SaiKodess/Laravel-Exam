<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class OrderController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth:sanctum');
    }

    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'product_id' => 'required|integer|exists:products,id',
            'quantity' => 'required|integer|min:1',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $product = Product::lockForUpdate()->find($request->input('product_id'));
        $quantity = (int)$request->input('quantity');

        if (!$product) {
            return response()->json(['message' => 'Product not found.'], 404);
        }

        if ($product->inventory < $quantity) {
            return response()->json(['message' => 'Insufficient inventory.'], 400);
        }

        try {
            $order = DB::transaction(function () use ($product, $quantity, $request) {
                // deduct inventory
                $product->inventory -= $quantity;
                $product->save();

                $totalPrice = bcmul($product->price, $quantity, 2);

                $order = Order::create([
                    'user_id' => $request->user()->id,
                    'total_price' => $totalPrice,
                    'status' => 'pending',
                ]);

                OrderItem::create([
                    'order_id' => $order->id,
                    'product_id' => $product->id,
                    'quantity' => $quantity,
                    'price_at_order' => $product->price,
                ]);

                return $order->load('items.product');
            });

            return response()->json(['order' => $order], 201);
        } catch (\Exception $e) {
            return response()->json(['message' => 'Failed to place order.', 'error' => $e->getMessage()], 500);
        }
    }
}
