<?php

namespace App\Http\Requests\Purchasing;

use App\Expenses\PaymentTerms;
use App\Models\Location;
use App\Models\Packaging;
use App\Models\Product;
use App\Models\Project;
use App\Models\Purchase;
use App\Money\Currency;
use App\Projects\ProrationMethod;
use App\Purchasing\PurchaseKind;
use App\Rules\ExistsInProject;
use Brick\Math\BigDecimal;
use Closure;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * The data of a purchase (ATB-5.1): its header and all its lines. Used to create a draft and to
 * change it; the lines sent replace the ones the draft had (a line with an `id` is kept).
 */
class PurchaseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // The route's `can:purchases.*` middleware decides who may.
    }

    protected function prepareForValidation(): void
    {
        if (is_array($this->input('expenses'))) {
            $this->merge(['expenses' => array_map(function ($expense) {
                if (is_array($expense) && is_string($expense['description'] ?? null)) {
                    $expense['description'] = trim($expense['description']);
                }

                return $expense;
            }, $this->input('expenses'))]);
        }
        foreach (['supplier_invoice', 'origin'] as $field) {
            if (is_string($this->input($field))) {
                $value = trim($this->input($field));
                $this->merge([$field => $value === '' ? null : $value]);
            }
        }
        if (is_array($this->input('lines'))) {
            $lines = array_map(function ($line) {
                if (is_array($line) && is_string($line['batch_number'] ?? null)) {
                    $line['batch_number'] = trim($line['batch_number']) === '' ? null : trim($line['batch_number']);
                }
                if (is_array($line) && ($line['expiry_date'] ?? null) === '') {
                    $line['expiry_date'] = null;
                }

                return $line;
            }, $this->input('lines'));
            $this->merge(['lines' => $lines]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'purchase_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'supplier_id' => ['required', 'integer', new ExistsInProject('suppliers')],
            'supplier_invoice' => ['nullable', 'string', 'max:40'],
            'kind' => ['required', Rule::enum(PurchaseKind::class)],
            'payment_terms' => ['required', Rule::enum(PaymentTerms::class)],
            'origin' => ['nullable', 'string', 'max:80'],
            // How the expenses are shared among the lines; empty means the project's default (ATB-2.6).
            'proration_method' => ['nullable', Rule::enum(ProrationMethod::class)],
            'currency' => ['required', Rule::enum(Currency::class)],
            // Only an admin may fix the rate of one document; everyone else gets the rate of the day (ATB-5.2).
            'exchange_rate' => [
                Rule::prohibitedIf(fn () => $this->user()?->can('exchange_rate.set') !== true),
                'nullable', 'numeric', 'gt:0', 'max:999999999.999999', 'decimal:0,6',
            ],

            'lines' => ['required', 'array', 'min:1', 'max:200'],
            'lines.*.id' => ['nullable', 'integer'],
            'lines.*.product_id' => ['required', 'integer', new ExistsInProject('products')],
            'lines.*.packaging_id' => ['nullable', 'integer', new ExistsInProject('packagings')],
            // Zero is allowed while a container is still being received (ATB-5.6); confirming needs more than zero.
            'lines.*.quantity' => ['required', 'numeric', 'min:0', 'max:999999999999.999', 'decimal:0,3'],
            // What the supplier's invoice says, to compare with what really arrived.
            'lines.*.expected_quantity' => ['nullable', 'numeric', 'min:0', 'max:999999999999.999', 'decimal:0,3'],
            'lines.*.unit_cost' => ['required', 'numeric', 'min:0', 'max:99999999999.9999', 'decimal:0,4'],
            'lines.*.batch_number' => ['nullable', 'string', 'max:60'],
            'lines.*.expiry_date' => ['nullable', 'date_format:Y-m-d'],
            'lines.*.location_id' => ['required', 'integer', new ExistsInProject('locations')],
            'lines.*.proration_percent' => ['nullable', 'numeric', 'min:0', 'max:100', 'decimal:0,2'],

            // Costs that come with the purchase (ATB-5.3): freight, customs and the like.
            'expenses' => ['nullable', 'array', 'max:50'],
            'expenses.*.id' => ['nullable', 'integer'],
            'expenses.*.expense_category_id' => ['required', 'integer', new ExistsInProject('expense_categories')],
            'expenses.*.description' => ['required', 'string', 'max:255'],
            'expenses.*.supplier_id' => ['nullable', 'integer', new ExistsInProject('suppliers')],
            'expenses.*.currency' => ['required', Rule::enum(Currency::class)],
            'expenses.*.amount' => ['required', 'numeric', 'gt:0', 'max:9999999999999.99', 'decimal:0,2'],
        ];
    }

    /**
     * Rules that need the products, packagings and locations the lines point to.
     *
     * @return list<Closure(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return; // Shape errors first; the checks below assume ids that exist.
            }
            /** @var list<array<string, mixed>> $lines */
            $lines = array_values($this->input('lines'));
            $products = Product::query()->whereIn('id', array_column($lines, 'product_id'))->get()->keyBy('id');
            $packagings = Packaging::query()->whereIn('id', array_filter(array_column($lines, 'packaging_id')))->get()->keyBy('id');
            $locations = Location::query()->with('warehouse')->whereIn('id', array_column($lines, 'location_id'))->get()->keyBy('id');
            $purchase = $this->route('purchase');
            $ownLines = $purchase instanceof Purchase ? $purchase->lines()->pluck('id')->all() : [];
            $ownExpenses = $purchase instanceof Purchase ? $purchase->expenses()->pluck('id')->all() : [];

            foreach ($lines as $i => $line) {
                $product = $products[$line['product_id']];
                if (! $product->active) {
                    $validator->errors()->add("lines.$i.product_id", __('purchases.product_inactive'));
                }
                $packaging = $line['packaging_id'] ?? null;
                if ($packaging !== null && $packagings[$packaging]->product_id !== $product->id) {
                    $validator->errors()->add("lines.$i.packaging_id", __('purchases.packaging_of_other_product'));
                }
                $location = $locations[$line['location_id']];
                if (! $location->active || ! $location->warehouse->active) {
                    $validator->errors()->add("lines.$i.location_id", __('purchases.location_inactive'));
                }
                if (! empty($line['id']) && ! in_array((int) $line['id'], $ownLines, true)) {
                    $validator->errors()->add("lines.$i.id", __('purchases.line_not_of_purchase'));
                }
            }

            $this->checkProration($validator, $lines, $products);

            foreach (array_values($this->input('expenses') ?? []) as $i => $expense) {
                if (! empty($expense['id']) && ! in_array((int) $expense['id'], $ownExpenses, true)) {
                    $validator->errors()->add("expenses.$i.id", __('purchases.expense_not_of_purchase'));
                }
            }
        }];
    }

    /**
     * The method chosen has to be able to share the expenses (ATB-5.4): weights need products with
     * a weight, values need a cost, manual percentages must add up to 100.
     *
     * @param  list<array<string, mixed>>  $lines
     * @param  Collection<int, Product>  $products
     */
    private function checkProration(Validator $validator, array $lines, Collection $products): void
    {
        if (empty($this->input('expenses'))) {
            return;
        }
        $method = ProrationMethod::tryFrom((string) $this->input('proration_method'))
            ?? $this->project()->proration_method ?? ProrationMethod::Quantity;

        switch ($method) {
            case ProrationMethod::Weight:
                foreach ($lines as $i => $line) {
                    if (! BigDecimal::of($products[$line['product_id']]->weight_per_unit ?? '0')->isPositive()) {
                        $validator->errors()->add("lines.$i.product_id", __('purchases.product_without_weight'));
                    }
                }
                break;
            case ProrationMethod::Value:
                $value = BigDecimal::zero();
                foreach ($lines as $line) {
                    $value = $value->plus(BigDecimal::of((string) $line['unit_cost'])->multipliedBy((string) $line['quantity']));
                }
                if (! $value->isPositive()) {
                    $validator->errors()->add('proration_method', __('purchases.nothing_to_prorate_by_value'));
                }
                break;
            case ProrationMethod::Manual:
                $sum = BigDecimal::zero();
                foreach ($lines as $line) {
                    $sum = $sum->plus((string) ($line['proration_percent'] ?? '0'));
                }
                if (! $sum->isEqualTo(100)) {
                    $validator->errors()->add('proration_method', __('purchases.percent_must_be_100'));
                }
                break;
            case ProrationMethod::Quantity:
                break;
        }
    }

    private function project(): ?Project
    {
        $project = $this->route('project');

        return $project instanceof Project ? $project : null;
    }
}
