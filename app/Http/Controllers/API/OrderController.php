<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreOrderRequest;
use App\Http\Resources\OrderResource;
use App\Models\Order;
use App\Services\OrderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class OrderController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        $user = request()->user();
        return OrderResource::collection(
            Order::with(['client', 'items.product.category'])
                ->when(!$user->hasRole('ADMIN'), fn ($query) => $query->where('client_id', $user->client_id))
                ->orderByDesc('id')->paginate(10)
        );
    }

    public function store(StoreOrderRequest $request, OrderService $service): JsonResponse
    {
        $order = $service->create($request->validated());

        return (new OrderResource($order))
            ->additional(['message' => 'Order created successfully'])
            ->response()->setStatusCode(201);
    }

    public function update(\Illuminate\Http\Request $request, Order $order): OrderResource
    {
        $order->update($request->validate(['status' => 'required|in:pending,paid,shipped,cancelled']));
        return $this->show($order);
    }

    public function show(Order $order): OrderResource
    {
        return new OrderResource($order->load(['client', 'items.product.category']));
    }
}
