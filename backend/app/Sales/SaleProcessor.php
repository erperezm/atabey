<?php

namespace App\Sales;

use App\Accounting\SalePoster;
use App\Delivery\DeliveryQueue;
use App\Models\Batch;
use App\Models\CustomerReturn;
use App\Models\Location;
use App\Models\Packaging;
use App\Models\Product;
use App\Models\Project;
use App\Models\Sale;
use App\Models\SaleLine;
use App\Models\SaleLineBatch;
use App\Models\User;
use App\Models\Warehouse;
use App\Money\Scale;
use App\Numbering\DocumentNumbering;
use App\Numbering\DocumentType;
use App\Payments\PaymentMethod;
use App\Stock\ExpiredBatchException;
use App\Stock\InsufficientStockException;
use App\Stock\MovementType;
use App\Stock\StockBalance;
use App\Stock\StockLedger;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Processes a sale in one go (ATB-8.1, ATB-8.2): numbers it, prices every line, takes the goods
 * out of stock batch by batch (the one that expires first goes first, unless the seller names the
 * batches), and stores cost and profit as they are that day. Either everything happens or nothing
 * does: a line without enough stock cancels the whole invoice and names that line.
 */
final class SaleProcessor
{
    public function __construct(
        private readonly StockLedger $ledger,
        private readonly DocumentNumbering $numbering,
        private readonly LineAmounts $amounts,
        private readonly SalePayments $payments,
        private readonly SalePoster $books,
        private readonly DeliveryQueue $deliveries,
    ) {}

    /**
     * @param  array<string, mixed>  $data  The validated request
     * @return array{sale: Sale, created: bool} The sale, and whether this call made it (false when the same key was sent before)
     */
    public function process(Project $project, User $seller, Warehouse $warehouse, array $data): array
    {
        $key = (string) $data['idempotency_key'];

        $existing = Sale::query()->where('idempotency_key', $key)->first();
        if ($existing !== null) {
            return ['sale' => $existing, 'created' => false];
        }

        try {
            $sale = DB::transaction(fn (): Sale => $this->create($project, $seller, $warehouse, $data));
        } catch (UniqueConstraintViolationException $e) {
            // Two taps arrived at the same moment and the other one won: return its sale.
            $winner = Sale::query()->where('idempotency_key', $key)->first();
            if ($winner === null) {
                throw $e;
            }

            return ['sale' => $winner, 'created' => false];
        }

        return ['sale' => $sale, 'created' => true];
    }

    /** @param  array<string, mixed>  $data */
    private function create(Project $project, User $seller, Warehouse $warehouse, array $data): Sale
    {
        $sale = new Sale($this->header($data, $warehouse) + [
            'number' => $this->numbering->next($project, DocumentType::Invoice),
            'idempotency_key' => (string) $data['idempotency_key'],
            'seller_id' => $seller->id,
            'subtotal' => '0', 'discount_total' => '0', 'itbis_total' => '0', 'total' => '0', 'cost_total' => '0', 'profit_total' => '0',
        ]);
        $sale->created_by = $seller->id;
        $sale->save();

        $this->fill($sale, $project, $seller, $warehouse, $data);
        $this->payments->sync($project, $sale, $this->method($data), $seller->id);
        $this->books->post($sale, $seller->id);
        // The customer gets the invoice on the channels they prefer, from the queue (ATB-13.8).
        $this->deliveries->enqueue($sale->load('customer'), $seller->id);

        return $sale;
    }

    /**
     * Corrects a processed sale as an admin (ATB-9.5): the goods of the old lines go back to
     * where they came from, and the sale is worked out again from the corrected data, as if it
     * had been typed right the first time. The number, the key and the seller stay; the old
     * values stay in the audit log. A voided sale cannot be corrected.
     *
     * @param  array<string, mixed>  $data  The validated request
     */
    public function correct(Project $project, Sale $sale, User $admin, Warehouse $warehouse, array $data, string $reason): Sale
    {
        return DB::transaction(function () use ($project, $sale, $admin, $warehouse, $data, $reason): Sale {
            $locked = Sale::query()->whereKey($sale->id)->lockForUpdate()->firstOrFail();
            abort_if($locked->isVoided(), 409, __('sales.correct_voided'));
            abort_if(CustomerReturn::query()->where('sale_id', $locked->id)->exists(), 409, __('sales.has_returns'));

            $locked->load('lines.batches.batch', 'lines.batches.location');
            foreach ($locked->lines as $line) {
                foreach ($line->batches as $taken) {
                    $this->ledger->move($taken->batch, $taken->location, MovementType::Reversal, $taken->quantity, $locked, $admin->id, $reason);
                    $taken->delete();
                }
                $line->delete();
            }

            $locked->forceFill($this->header($data, $warehouse))->save();
            $this->fill($locked, $project, $admin, $warehouse, $data);
            $this->payments->sync($project, $locked, $this->method($data), $admin->id);
            $this->books->post($locked, $admin->id);
            $locked->markCorrected($admin->id, $reason);

            return $locked;
        });
    }

    /**
     * How a cash sale was paid; unset keeps what the sale had, or cash for a new one.
     *
     * @param  array<string, mixed>  $data
     */
    private function method(array $data): ?PaymentMethod
    {
        return isset($data['payment_method']) ? PaymentMethod::from((string) $data['payment_method']) : null;
    }

    /**
     * The header fields a sale takes from a request.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function header(array $data, Warehouse $warehouse): array
    {
        return [
            'customer_id' => $data['customer_id'] ?? null,
            'warehouse_id' => $warehouse->id,
            'sold_on' => $data['sold_on'] ?? Carbon::today()->toDateString(),
            'payment_type' => (string) $data['payment_type'],
            'note' => $data['note'] ?? null,
        ];
    }

    /**
     * What the sale would come to, line by line and in total, without touching stock or saving
     * anything. The touch screen shows it while the seller builds the invoice (ATB-13.5).
     *
     * @param  array<string, mixed>  $data  The validated lines
     * @return array{lines: list<array<string, string>>, subtotal: string, discount_total: string, itbis_total: string, total: string}
     */
    public function preview(Project $project, array $data): array
    {
        /** @var list<array<string, mixed>> $lines */
        $lines = array_values($data['lines']);
        $products = Product::query()->whereIn('id', array_column($lines, 'product_id'))->get()->keyBy('id');
        $packagings = Packaging::query()->whereIn('id', array_filter(array_column($lines, 'packaging_id')))->get()->keyBy('id');

        $sums = ['subtotal' => BigDecimal::zero(), 'discount' => BigDecimal::zero(), 'itbis' => BigDecimal::zero(), 'total' => BigDecimal::zero()];
        $priced = [];
        foreach ($lines as $index => $input) {
            $product = $products->get($input['product_id']);
            $packaging = isset($input['packaging_id']) ? $packagings->get($input['packaging_id']) : null;
            if ($product === null || ($packaging !== null && $packaging->product_id !== $product->id)) {
                $this->fail($index, 'product_id', __('sales.packaging_mismatch'));
            }

            $price = $this->price($input, $product, $packaging, $index);
            $money = $this->amounts->of($price, (string) $input['quantity'], (string) ($input['discount_percent'] ?? '0'), $project->prices_include_itbis, (string) $project->itbis_rate, $product->itbis_applies);
            $priced[] = ['unit_price' => $price] + $money;

            $sums['subtotal'] = $sums['subtotal']->plus($money['net']);
            $sums['discount'] = $sums['discount']->plus($money['discount']);
            $sums['itbis'] = $sums['itbis']->plus($money['itbis']);
            $sums['total'] = $sums['total']->plus($money['total']);
        }

        return [
            'lines' => $priced,
            'subtotal' => (string) $sums['subtotal'], 'discount_total' => (string) $sums['discount'],
            'itbis_total' => (string) $sums['itbis'], 'total' => (string) $sums['total'],
        ];
    }

    /**
     * Prices the lines, takes the goods out of stock and stores the totals, cost and profit.
     *
     * @param  array<string, mixed>  $data
     */
    private function fill(Sale $sale, Project $project, User $seller, Warehouse $warehouse, array $data): void
    {
        /** @var list<array<string, mixed>> $lines */
        $lines = array_values($data['lines']);
        $products = Product::query()->whereIn('id', array_column($lines, 'product_id'))->get()->keyBy('id');
        $packagings = Packaging::query()->whereIn('id', array_filter(array_column($lines, 'packaging_id')))->get()->keyBy('id');

        $pool = new StockPool($this->lockedBalances($warehouse, $products->keys()->all()));

        $sums = ['subtotal' => BigDecimal::zero(), 'discount' => BigDecimal::zero(), 'itbis' => BigDecimal::zero(), 'total' => BigDecimal::zero(), 'cost' => BigDecimal::zero()];

        foreach ($lines as $index => $input) {
            $product = $products->get($input['product_id']);
            $packaging = isset($input['packaging_id']) ? $packagings->get($input['packaging_id']) : null;
            if ($product === null || ($packaging !== null && $packaging->product_id !== $product->id)) {
                $this->fail($index, 'product_id', __('sales.packaging_mismatch'));
            }

            $factor = $packaging === null ? BigDecimal::one() : BigDecimal::of($packaging->factor);
            $baseQuantity = BigDecimal::of((string) $input['quantity'])->multipliedBy($factor)->toScale(Scale::QUANTITY, RoundingMode::HalfUp);
            $price = $this->price($input, $product, $packaging, $index);
            $money = $this->amounts->of($price, (string) $input['quantity'], (string) ($input['discount_percent'] ?? '0'), $project->prices_include_itbis, (string) $project->itbis_rate, $product->itbis_applies);

            $picks = $this->take($pool, $product, $baseQuantity, $input['allocations'] ?? null, $index);

            $cost = BigDecimal::zero();
            foreach ($picks as $pick) {
                $cost = $cost->plus(BigDecimal::of($pick['unit_cost'])->multipliedBy($pick['quantity']));
            }
            $cost = $cost->toScale(Scale::TOTAL, RoundingMode::HalfUp);

            $line = new SaleLine([
                'position' => $index + 1, 'product_id' => $product->id, 'packaging_id' => $packaging?->id,
                'quantity' => (string) $input['quantity'], 'base_quantity' => (string) $baseQuantity,
                'unit_price' => $price, 'discount_percent' => (string) ($input['discount_percent'] ?? '0'),
                'itbis_rate' => $product->itbis_applies ? (string) $project->itbis_rate : '0',
                'discount_amount' => $money['discount'], 'net_amount' => $money['net'], 'itbis_amount' => $money['itbis'],
                'total' => $money['total'], 'cost' => (string) $cost,
            ]);
            $line->sale_id = $sale->id;
            $line->save();

            foreach ($picks as $pick) {
                $this->issue($sale, $line, $pick, $seller, $index);
            }

            $sums['subtotal'] = $sums['subtotal']->plus($money['net']);
            $sums['discount'] = $sums['discount']->plus($money['discount']);
            $sums['itbis'] = $sums['itbis']->plus($money['itbis']);
            $sums['total'] = $sums['total']->plus($money['total']);
            $sums['cost'] = $sums['cost']->plus($cost);
        }

        $sale->forceFill([
            'subtotal' => (string) $sums['subtotal'], 'discount_total' => (string) $sums['discount'],
            'itbis_total' => (string) $sums['itbis'], 'total' => (string) $sums['total'],
            'cost_total' => (string) $sums['cost'], 'profit_total' => (string) $sums['subtotal']->minus($sums['cost']),
        ])->save();

    }

    /**
     * The price of one package (or base unit) as published: the one the seller typed, or the
     * product's (or packaging's) own. The caller already checked who may change a price.
     *
     * @param  array<string, mixed>  $input
     */
    private function price(array $input, Product $product, ?Packaging $packaging, int $index): string
    {
        if (isset($input['unit_price'])) {
            return (string) BigDecimal::of((string) $input['unit_price'])->toScale(Scale::UNIT, RoundingMode::HalfUp);
        }

        $standard = self::standardPrice($product, $packaging);
        if ($standard === null) {
            $this->fail($index, 'unit_price', __('sales.price_missing', ['product' => $product->name]));
        }

        return $standard;
    }

    /** The price the project has set for a product, or its packaging; null when there is none. */
    public static function standardPrice(Product $product, ?Packaging $packaging): ?string
    {
        if ($packaging?->sale_price !== null) {
            return (string) BigDecimal::of($packaging->sale_price)->toScale(Scale::UNIT, RoundingMode::HalfUp);
        }
        if ($product->sale_price === null) {
            return null;
        }
        $factor = $packaging === null ? BigDecimal::one() : BigDecimal::of($packaging->factor);

        return (string) BigDecimal::of($product->sale_price)->multipliedBy($factor)->toScale(Scale::UNIT, RoundingMode::HalfUp);
    }

    /**
     * Locks the balances a sale may take from, always in the same order, so two sales never wait
     * for each other in a circle. Expired batches are left out: they are never sold.
     *
     * @param  list<int>  $productIds
     * @return list<array{balance: StockBalance, batch: Batch, location: Location}>
     */
    private function lockedBalances(Warehouse $warehouse, array $productIds): array
    {
        $batches = Batch::query()->whereIn('product_id', $productIds)->get()->keyBy('id');
        $locations = Location::query()->where('warehouse_id', $warehouse->id)->get()->keyBy('id');

        $balances = StockBalance::query()
            ->whereIn('batch_id', $batches->keys())->whereIn('location_id', $locations->keys())
            ->where('quantity', '>', 0)->orderBy('id')->lockForUpdate()->get();

        $rows = [];
        foreach ($balances as $balance) {
            $rows[] = ['balance' => $balance, 'batch' => $batches[$balance->batch_id], 'location' => $locations[$balance->location_id]];
        }

        return $rows;
    }

    /**
     * Decides which batches a line takes from: the ones the seller named (ATB-8.2), or first
     * expiring first out, then the oldest batch, from where it is kept.
     *
     * @param  list<array{batch_id: int, location_id: int, quantity: string|int|float}>|null  $allocations
     * @return list<array{batch: Batch, location: Location, quantity: string, unit_cost: string}>
     */
    private function take(StockPool $pool, Product $product, BigDecimal $needed, ?array $allocations, int $index): array
    {
        $picks = [];

        if ($allocations !== null && $allocations !== []) {
            $sum = BigDecimal::zero();
            foreach ($allocations as $chosen) {
                $quantity = BigDecimal::of((string) $chosen['quantity']);
                $row = $pool->find($product->id, (int) $chosen['batch_id'], (int) $chosen['location_id']);
                if ($row === null) {
                    $this->fail($index, 'allocations', __('sales.allocation_unavailable'));
                }
                if ($row['batch']->isExpired()) {
                    $this->fail($index, 'allocations', (new ExpiredBatchException((string) $row['batch']->expiry_date?->toDateString()))->getMessage());
                }
                if ($pool->available($row)->isLessThan($quantity)) {
                    $this->fail($index, 'allocations', __('sales.allocation_short', ['available' => (string) $pool->available($row)->toScale(Scale::QUANTITY), 'requested' => (string) $quantity->toScale(Scale::QUANTITY)]));
                }
                $pool->take($row, $quantity);
                $picks[] = $this->pick($row, $quantity);
                $sum = $sum->plus($quantity);
            }
            if (! $sum->isEqualTo($needed)) {
                $this->fail($index, 'allocations', __('sales.allocation_total', ['expected' => (string) $needed->toScale(Scale::QUANTITY), 'given' => (string) $sum->toScale(Scale::QUANTITY)]));
            }

            return $picks;
        }

        $left = $needed;
        foreach ($pool->firstExpiringFirst($product->id) as $row) {
            if (! $left->isPositive()) {
                break;
            }
            $quantity = BigDecimal::min($pool->available($row), $left);
            $pool->take($row, $quantity);
            $picks[] = $this->pick($row, $quantity);
            $left = $left->minus($quantity);
        }

        if ($left->isPositive()) {
            $this->fail($index, 'quantity', __('sales.not_enough', [
                'product' => $product->name,
                'available' => (string) $needed->minus($left)->toScale(Scale::QUANTITY),
                'requested' => (string) $needed->toScale(Scale::QUANTITY),
            ]));
        }

        return $picks;
    }

    /**
     * @param  array{balance: StockBalance, batch: Batch, location: Location}  $row
     * @return array{batch: Batch, location: Location, quantity: string, unit_cost: string}
     */
    private function pick(array $row, BigDecimal $quantity): array
    {
        return [
            'batch' => $row['batch'], 'location' => $row['location'],
            'quantity' => (string) $quantity->toScale(Scale::QUANTITY, RoundingMode::HalfUp),
            'unit_cost' => (string) $row['batch']->unit_cost,
        ];
    }

    /**
     * @param  array{batch: Batch, location: Location, quantity: string, unit_cost: string}  $pick
     */
    private function issue(Sale $sale, SaleLine $line, array $pick, User $seller, int $index): void
    {
        try {
            $this->ledger->issue($pick['batch'], $pick['location'], $pick['quantity'], $sale, $seller->id);
        } catch (InsufficientStockException|ExpiredBatchException $e) {
            // The pool holds the locks, so this only happens if the data changed under our feet.
            $this->fail($index, 'quantity', $e->getMessage());
        }

        $detail = new SaleLineBatch([
            'batch_id' => $pick['batch']->id, 'location_id' => $pick['location']->id,
            'quantity' => $pick['quantity'], 'unit_cost' => $pick['unit_cost'],
        ]);
        $detail->sale_line_id = $line->id;
        $detail->save();
    }

    /** @return never */
    private function fail(int $index, string $field, string $message): void
    {
        throw ValidationException::withMessages(["lines.{$index}.{$field}" => $message]);
    }
}
