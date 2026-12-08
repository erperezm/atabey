<?php

namespace App\Http\Controllers;

use App\Http\Requests\Catalog\ProductRequest;
use App\Models\Product;
use App\Models\Project;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

/**
 * Products of a project (ATB-3.3). Every member reads them; operators create and edit (and
 * deactivate); only the project admin deletes (permissions `products.*`, see routes/api.php).
 */
class ProductController extends Controller
{
    /** All products, by code. Search, filters and paging come with ATB-3.4. */
    public function index(Project $project): JsonResponse
    {
        $products = Product::query()->with(['category', 'unit'])->orderBy('code')->get();

        return response()->json($products->map(fn (Product $product): array => $this->present($product))->all());
    }

    public function show(Project $project, Product $product): JsonResponse
    {
        return response()->json($this->present($product->load(['category', 'unit'])));
    }

    public function store(ProductRequest $request, Project $project): JsonResponse
    {
        // Refreshed so the answer shows the values as the database keeps them (decimals, defaults).
        $product = Product::query()->create($request->validated())->refresh();

        return response()->json($this->present($product->load(['category', 'unit'])), 201);
    }

    public function update(ProductRequest $request, Project $project, Product $product): JsonResponse
    {
        $product->update($request->validated());
        $product->refresh();

        return response()->json($this->present($product->load(['category', 'unit'])));
    }

    /** Soft delete: the product disappears from every list but its code stays taken. */
    public function destroy(Project $project, Product $product): Response
    {
        $product->delete();

        return response()->noContent();
    }

    /**
     * @return array<string, mixed>
     */
    private function present(Product $product): array
    {
        return [
            'id' => $product->id,
            'code' => $product->code,
            'name' => $product->name,
            'category' => ['id' => $product->category->id, 'name' => $product->category->name],
            'unit' => ['id' => $product->unit->id, 'name' => $product->unit->name, 'symbol' => $product->unit->symbol],
            'weight_per_unit' => $product->weight_per_unit,
            'itbis_applies' => $product->itbis_applies,
            'tracks_expiry' => $product->tracks_expiry,
            'min_stock' => $product->min_stock,
            'profit_percent' => $product->profit_percent,
            'active' => $product->active,
        ];
    }
}
