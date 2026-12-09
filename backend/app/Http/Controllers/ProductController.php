<?php

namespace App\Http\Controllers;

use App\Http\Requests\Catalog\ProductListRequest;
use App\Http\Requests\Catalog\ProductPhotoRequest;
use App\Http\Requests\Catalog\ProductRequest;
use App\Media\ImageStore;
use App\Models\Barcode;
use App\Models\Category;
use App\Models\Packaging;
use App\Models\Product;
use App\Models\Project;
use App\Pricing\PriceHistory;
use App\Pricing\ProductPricing;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * Products of a project (ATB-3.3). Every member reads them; operators create and edit (and
 * deactivate); only the project admin deletes (permissions `products.*`, see routes/api.php).
 */
class ProductController extends Controller
{
    public function __construct(private readonly ImageStore $images, private readonly PriceHistory $history) {}

    /**
     * The products of the project, one page at a time. `q` looks in the code and the name,
     * `category_id` and `status` narrow the list, `sort` and `direction` order it and
     * `with_packagings` adds the packagings of each product.
     */
    public function index(ProductListRequest $request, Project $project): JsonResponse
    {
        $search = $request->string('q')->trim()->toString();
        $direction = $request->input('direction') === 'desc' ? 'desc' : 'asc';

        $query = Product::query()->with(['category', 'unit'])
            ->when($search !== '', function ($q) use ($search): void {
                // `%` and `_` typed by the user are plain characters, not wildcards.
                $like = '%'.addcslashes($search, '\\%_').'%';
                $q->where(fn ($inner) => $inner->where('code', 'like', $like)->orWhere('name', 'like', $like)
                    ->orWhereHas('barcodes', fn ($b) => $b->where('code', 'like', $like)));
            })
            ->when($request->boolean('with_packagings'), fn ($q) => $q->with('packagings'))
            ->when($request->filled('category_id'), fn ($q) => $q->where('category_id', $request->integer('category_id')))
            ->when($request->input('status') === 'active', fn ($q) => $q->where('active', true))
            ->when($request->input('status') === 'inactive', fn ($q) => $q->where('active', false));

        if ($request->input('sort') === 'category') {
            $query->orderBy(Category::query()->select('name')->whereColumn('categories.id', 'products.category_id'), $direction);
        } else {
            $query->orderBy($request->input('sort') === 'name' ? 'name' : 'code', $direction);
        }

        /** @var LengthAwarePaginator<int, Product> $page */
        $page = $query->orderBy('id')->paginate($request->integer('per_page', 25));

        return response()->json([
            'data' => $page->getCollection()->map(fn (Product $product): array => $this->present($product))->values(),
            'meta' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
            ],
        ]);
    }

    public function show(Project $project, Product $product): JsonResponse
    {
        return response()->json($this->present($product->load(['category', 'unit', 'packagings', 'barcodes'])));
    }

    public function store(ProductRequest $request, Project $project): JsonResponse
    {
        // Refreshed so the answer shows the values as the database keeps them (decimals, defaults).
        $product = Product::query()->create($request->validated())->refresh();

        return response()->json($this->present($product->load(['category', 'unit', 'packagings', 'barcodes'])), 201);
    }

    public function update(ProductRequest $request, Project $project, Product $product): JsonResponse
    {
        $product->update($request->validated());
        $product->refresh();

        return response()->json($this->present($product->load(['category', 'unit', 'packagings', 'barcodes'])));
    }

    /** The changes of the sale price with date and user (ATB-6.4). Only whoever reads the audit log. */
    public function priceHistory(Project $project, Product $product): JsonResponse
    {
        return response()->json(['data' => $this->history->for($product)]);
    }

    /** The photo, scaled down to 400 px and served from the core with cache headers (ATB-3.5). */
    public function photo(Project $project, Product $product): Response
    {
        $bytes = $product->photo_path === null ? null : $this->images->read($product->photo_path);
        abort_if($bytes === null, 404);

        return response($bytes, 200, [
            'Content-Type' => 'image/jpeg',
            // Private: the picture is behind the sign-in. Each upload has a new version in the
            // address, so it can be kept for a long time.
            'Cache-Control' => 'private, max-age=31536000, immutable',
        ]);
    }

    public function storePhoto(ProductPhotoRequest $request, Project $project, Product $product): JsonResponse
    {
        $file = $request->file('photo');
        assert($file instanceof UploadedFile);

        $previous = $product->photo_path;
        $path = $this->images->store($file, "projects/{$project->id}/products");

        $product->forceFill(['photo_path' => $path])->save();
        $this->images->delete($previous);

        return response()->json($this->present($product->load(['category', 'unit', 'packagings', 'barcodes'])));
    }

    public function destroyPhoto(Project $project, Product $product): Response
    {
        $previous = $product->photo_path;
        $product->forceFill(['photo_path' => null])->save();
        $this->images->delete($previous);

        return response()->noContent();
    }

    /**
     * Costs, suggested price and profit of a product (ATB-6.1 to 6.3). `price` tries a price
     * without saving it. It shows costs, so it needs `cost.view`.
     */
    public function pricing(Request $request, Project $project, Product $product): JsonResponse
    {
        $data = $request->validate(['price' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:99999999999', 'decimal:0,4']]);
        $price = isset($data['price']) ? (string) $data['price'] : null;

        return response()->json(app(ProductPricing::class)->for($product, $project, $price));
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
        $data = [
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
            'sale_price' => $product->sale_price,
            'active' => $product->active,
            // The picture changes with each upload; the name works as a version for the cache.
            'photo' => $product->photo_path === null ? null : pathinfo($product->photo_path, PATHINFO_FILENAME),
        ];

        // Only when loaded: the list does not need them, the form does.
        if ($product->relationLoaded('packagings')) {
            $data['packagings'] = $product->packagings->map(fn (Packaging $p): array => PackagingController::present($p))->all();
        }

        if ($product->relationLoaded('barcodes')) {
            $data['barcodes'] = $product->barcodes->map(fn (Barcode $b): array => BarcodeController::present($b))->all();
        }

        return $data;
    }
}
