<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreClientRequest;
use App\Http\Requests\UpdateClientRequest;
use App\Http\Resources\ClientResource;
use App\Models\Client;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class ClientController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        return ClientResource::collection(Client::withCount('orders')->orderBy('id')->paginate(10));
    }

    public function store(StoreClientRequest $request): JsonResponse
    {
        return (new ClientResource(Client::create($request->validated())->refresh()))
            ->response()->setStatusCode(201);
    }

    public function show(Client $client): ClientResource
    {
        return new ClientResource($client->load(['orders', 'latestOrder']));
    }

    public function update(UpdateClientRequest $request, Client $client): ClientResource
    {
        $client->update($request->validated());
        return new ClientResource($client->refresh()->load(['orders', 'latestOrder']));
    }

    public function destroy(Client $client): Response
    {
        // Cascade client -> commandes -> lignes, conformément au sujet.
        // Suppression administrative : pas de remise en stock automatique.
        $client->delete();

        return response()->noContent();
    }
}
