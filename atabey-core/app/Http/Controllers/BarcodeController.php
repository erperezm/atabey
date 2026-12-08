<?php

namespace App\Http\Controllers;

use App\Http\Requests\Catalog\BarcodeRequest;
use App\Models\Barcode;
use App\Models\Product;
use App\Models\Project;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Barcodes of a product and the lookup a scanner uses (ATB-3.7). Assigning and removing need
 * `products.update`; the lookup only `products.view`.
 */
class BarcodeController extends Controller
{
    public function store(BarcodeRequest $request, Project $project, Product $product): JsonResponse
    {
        $barcode = $product->barcodes()->create($request->validated());

        return response()->json(self::present($barcode), 201);
    }

    public function destroy(Project $project, Product $product, Barcode $barcode): Response
    {
        abort_unless($barcode->product_id === $product->id, 404);
        $barcode->delete();

        return response()->noContent();
    }

    /**
     * What a reading identifies: the product and whether it is a packaging or the single unit.
     * A barcode of a deleted product finds nothing.
     */
    public function lookup(Request $request, Project $project): JsonResponse
    {
        // In the query, not the path: Code 128 may hold a slash, which Apache refuses encoded.
        $code = $request->string('code')->trim()->toString();
        abort_if($code === '', 404);

        $barcode = Barcode::query()->where('code', $code)->with(['product.category', 'product.unit', 'packaging'])->first();
        abort_if($barcode === null || $barcode->product === null, 404);

        $product = $barcode->product;

        return response()->json([
            'product' => [
                'id' => $product->id,
                'code' => $product->code,
                'name' => $product->name,
                'unit' => ['id' => $product->unit->id, 'name' => $product->unit->name, 'symbol' => $product->unit->symbol],
            ],
            // Null: the code is the barcode of one base unit.
            'packaging' => $barcode->packaging === null ? null : PackagingController::present($barcode->packaging),
        ]);
    }

    /**
     * @return array{id: int, code: string, packaging_id: int|null}
     */
    public static function present(Barcode $barcode): array
    {
        return ['id' => $barcode->id, 'code' => $barcode->code, 'packaging_id' => $barcode->packaging_id];
    }
}
