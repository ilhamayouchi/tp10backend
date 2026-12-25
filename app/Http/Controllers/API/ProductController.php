<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreProductRequest;
use App\Http\Requests\UpdateProductRequest;
use App\Http\Resources\ProductResource;
use App\Models\Product;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class ProductController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $rules = [
            'q' => 'sometimes|nullable|string|max:255',
            'name' => 'sometimes|string|max:255',
            'category_id' => 'sometimes|integer|exists:categories,id',
            'price_min' => 'sometimes|numeric|min:0',
            'price_max' => ['sometimes', 'numeric', 'min:0'],
            'sort' => 'sometimes|in:id,name,price,stock,created_at',
            'direction' => 'sometimes|in:asc,desc',
            'per_page' => 'sometimes|integer|min:1|max:100',
            'page' => 'sometimes|integer|min:1|max:2147483647',
        ];
        if ($request->filled('price_min')) {
            $rules['price_max'][] = 'gte:price_min';
        }
        $data = $request->validate($rules);

        $query = Product::with('category')->search($data['q'] ?? null);
        if (isset($data['name'])) {
            $query->where('name', 'like', '%'.$data['name'].'%');
        }
        if (isset($data['category_id'])) {
            $query->where('category_id', $data['category_id']);
        }
        if (isset($data['price_min'])) {
            $query->where('price', '>=', $data['price_min']);
        }
        if (isset($data['price_max'])) {
            $query->where('price', '<=', $data['price_max']);
        }

        $sort = $data['sort'] ?? 'name';
        $query->orderBy($sort, $data['direction'] ?? 'asc');
        if ($sort !== 'id') {
            $query->orderBy('id', 'asc');
        }

        return ProductResource::collection($query->paginate($data['per_page'] ?? 15)->withQueryString());
    }

    public function store(StoreProductRequest $request): JsonResponse
    {
        $product = Product::create($request->validated())->refresh()->load('category');
        return (new ProductResource($product))->response()->setStatusCode(201);
    }

    public function show(Product $product): ProductResource
    {
        return new ProductResource($product->load('category'));
    }

    public function update(UpdateProductRequest $request, Product $product): ProductResource
    {
        $product->update($request->validated());
        return new ProductResource($product->refresh()->load('category'));
    }

    public function destroy(Product $product): Response|JsonResponse
    {
        if ($product->orderItems()->exists()) {
            return response()->json(['message' => 'Produit présent dans une commande.'], 409);
        }
        try {
            $product->delete();
        } catch (QueryException $e) {
            if (($e->errorInfo[0] ?? '') === '23000') {
                return response()->json(['message' => 'Produit présent dans une commande.'], 409);
            }
            throw $e;
        }
        return response()->noContent();
    }
}
