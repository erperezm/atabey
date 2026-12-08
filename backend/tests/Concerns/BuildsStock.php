<?php

namespace Tests\Concerns;

use App\Models\Batch;
use App\Models\Category;
use App\Models\Location;
use App\Models\Product;
use App\Models\Project;
use App\Models\Unit;
use App\Models\Warehouse;
use App\Projects\CurrentProject;
use App\Warehouse\DefaultLocation;

/** Test helpers to put products, batches and places in a project without going through the API. */
trait BuildsStock
{
    private function product(Project $project, string $code = 'FUN-001', string $minStock = '0'): Product
    {
        return app(CurrentProject::class)->runAs($project, function () use ($code, $minStock): Product {
            $category = Category::query()->firstOrCreate(['name' => 'Fungicides']);
            $unit = Unit::query()->firstOrCreate(['name' => 'Bottle'], ['symbol' => 'btl']);

            return Product::query()->create([
                'code' => $code, 'name' => "Product {$code}", 'category_id' => $category->id,
                'unit_id' => $unit->id, 'itbis_applies' => true, 'tracks_expiry' => true,
                'min_stock' => $minStock, 'active' => true,
            ]);
        });
    }

    private function batch(Project $project, Product $product, ?string $expiry = null, string $number = 'L1'): Batch
    {
        return app(CurrentProject::class)->runAs($project, fn () => Batch::query()->create([
            'product_id' => $product->id, 'batch_number' => $number, 'expiry_date' => $expiry, 'unit_cost' => '10.0000',
        ]));
    }

    /** The general location of the project's main warehouse. */
    private function generalLocation(Project $project): Location
    {
        return app(DefaultLocation::class)->ensureFor($project);
    }

    private function warehouseNamed(Project $project, string $name): Warehouse
    {
        return app(CurrentProject::class)->runAs($project, fn () => Warehouse::query()->create(['name' => $name]));
    }
}
