<?php

namespace App\Http\Controllers\Api\V1\Subscriber\Categories;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Subscriber\Categories\StoreCategoryRequest;
use App\Http\Requests\Api\V1\Subscriber\Categories\UpdateCategoryRequest;
use App\Http\Resources\Api\V1\Subscriber\CategoryResource;
use App\Models\Subscriber\Category;
use App\Models\User;
use App\Services\Subscriber\CategoryService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CategoryController extends Controller
{
    public function __construct(private CategoryService $categoryService) {}

    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $categories = $this->categoryService->list($user);

        return ApiResponse::success(
            'Categories retrieved successfully.',
            ['categories' => CategoryResource::collection($categories)->resolve()],
        );
    }

    public function store(StoreCategoryRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $category = $this->categoryService->create($user, $request->validated());

        return ApiResponse::success(
            'Category created successfully.',
            ['category' => (new CategoryResource($category))->resolve()],
            status: 201,
        );
    }

    public function show(Request $request, Category $category): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $category = $this->categoryService->show($user, $category);

        return ApiResponse::success(
            'Category retrieved successfully.',
            ['category' => (new CategoryResource($category))->resolve()],
        );
    }

    public function update(UpdateCategoryRequest $request, Category $category): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $category = $this->categoryService->update($user, $category, $request->validated());

        return ApiResponse::success(
            'Category updated successfully.',
            ['category' => (new CategoryResource($category))->resolve()],
        );
    }

    public function destroy(Request $request, Category $category): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $this->categoryService->delete($user, $category);

        return ApiResponse::success('Category deleted successfully.');
    }
}
