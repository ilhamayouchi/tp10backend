<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreCategoryRequest;
use App\Http\Requests\UpdateCategoryRequest;
use App\Http\Resources\CategoryResource;
use App\Models\Category;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class CategoryController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        return CategoryResource::collection(Category::withCount('products')->orderBy('id')->paginate(10));
    }

    public function store(StoreCategoryRequest $request): JsonResponse
    {
        return (new CategoryResource(Category::create($request->validated())->refresh()))
            ->response()->setStatusCode(201);
    }

    public function show(Category $category): CategoryResource
    {
        return new CategoryResource($category->load('products'));
    }

    public function update(UpdateCategoryRequest $request, Category $category): CategoryResource
    {
        $category->update($request->validated());
        return new CategoryResource($category->refresh()->load('products'));
    }

    public function destroy(Category $category): Response|JsonResponse
    {
        if ($category->products()->whereHas('orderItems')->exists()) {
            return response()->json(['message' => 'La catégorie contient un produit présent dans une commande.'], 409);
        }
        try {
            $category->delete();
        } catch (QueryException $e) {
            if (($e->errorInfo[0] ?? '') === '23000') {
                return response()->json(['message' => 'La catégorie contient un produit présent dans une commande.'], 409);
            }
            throw $e;
        }
        return response()->noContent();
    }
}
