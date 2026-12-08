<?php

namespace App\Http\Controllers;

use App\Http\Requests\Catalog\CategoryRequest;
use App\Models\Category;
use App\Models\Product;
use App\Models\Project;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

/**
 * Product categories of a project (ATB-3.1). Every member reads them; operators create and
 * rename; only the project admin deletes (permissions `categories.*`, see routes/api.php).
 */
class CategoryController extends Controller
{
    /** All categories, in alphabetical order. */
    public function index(Project $project): JsonResponse
    {
        return response()->json(
            Category::query()->orderBy('name')->get()->map(fn (Category $category): array => $this->present($category))->all(),
        );
    }

    public function store(CategoryRequest $request, Project $project): JsonResponse
    {
        $category = Category::query()->create($request->validated());

        return response()->json($this->present($category), 201);
    }

    public function update(CategoryRequest $request, Project $project, Category $category): JsonResponse
    {
        $category->update($request->validated());

        return response()->json($this->present($category));
    }

    /** A category with products is kept: deleted products still count, because they keep their row. */
    public function destroy(Project $project, Category $category): Response|JsonResponse
    {
        if (Product::withTrashed()->where('category_id', $category->id)->exists()) {
            return response()->json(['message' => __('catalog.category_in_use')], 409);
        }

        $category->delete();

        return response()->noContent();
    }

    /**
     * @return array{id: int, name: string}
     */
    private function present(Category $category): array
    {
        return ['id' => $category->id, 'name' => $category->name];
    }
}
