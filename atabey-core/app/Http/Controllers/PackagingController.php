<?php

namespace App\Http\Controllers;

use App\Http\Requests\Catalog\PackagingRequest;
use App\Models\Packaging;
use App\Models\Product;
use App\Models\Project;
use App\Models\PurchaseLine;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

/**
 * The packagings of a product, such as box or pallet (ATB-3.6). Everyone who may see products
 * reads them (they come with the product); whoever may edit the product changes them.
 */
class PackagingController extends Controller
{
    public function store(PackagingRequest $request, Project $project, Product $product): JsonResponse
    {
        $packaging = $product->packagings()->create($request->validated())->refresh();

        return response()->json(self::present($packaging), 201);
    }

    public function update(PackagingRequest $request, Project $project, Product $product, Packaging $packaging): JsonResponse
    {
        $this->belongsTo($product, $packaging)->update($request->validated());

        return response()->json(self::present($packaging->refresh()));
    }

    public function destroy(Project $project, Product $product, Packaging $packaging): Response|JsonResponse
    {
        $this->belongsTo($product, $packaging);
        // A packaging used by a purchase is kept, so the document still says how the goods came.
        if (PurchaseLine::query()->where('packaging_id', $packaging->id)->exists()) {
            return response()->json(['message' => __('catalog.packaging_in_use')], 409);
        }
        $packaging->delete();

        return response()->noContent();
    }

    /**
     * @return array{id: int, name: string, factor: string, sale_price: string|null}
     */
    public static function present(Packaging $packaging): array
    {
        return [
            'id' => $packaging->id,
            'name' => $packaging->name,
            'factor' => $packaging->factor,
            'sale_price' => $packaging->sale_price,
        ];
    }

    /** A packaging is reached through its own product only. */
    private function belongsTo(Product $product, Packaging $packaging): Packaging
    {
        abort_unless($packaging->product_id === $product->id, 404);

        return $packaging;
    }
}
