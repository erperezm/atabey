<?php

namespace App\Import;

use App\Expenses\ExpenseStatus;
use App\Expenses\ExpenseWriter;
use App\Http\Requests\Catalog\ProductRequest;
use App\Http\Requests\Expenses\ExpenseRequest;
use App\Http\Requests\Parties\SupplierRequest;
use App\Http\Requests\Purchasing\PurchaseRequest;
use App\Http\Requests\Stock\StockShipmentRequest;
use App\Http\Requests\Stock\StockTransferRequest;
use App\Models\Batch;
use App\Models\Category;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\Location;
use App\Models\Packaging;
use App\Models\Product;
use App\Models\Project;
use App\Models\Purchase;
use App\Models\StockTransfer;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use App\Purchasing\PurchaseStatus;
use App\Purchasing\PurchaseWriter;
use App\Stock\TransferStatus;
use App\Stock\TransferWriter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Imports the planilla of purchases, receptions, transfers and expenses (ATB-5.10) into a project: first the
 * suppliers and products it lists, then each purchase with its lines and expenses, which is
 * confirmed when it has a reception date so the goods enter the stock. Everything goes through
 * the same rules and writers as the app. It is all or nothing: one problem anywhere and nothing is
 * saved, and a simulation runs the whole thing and then undoes it, so the report is what a real
 * import would do. Warehouses and locations must already exist in the project.
 */
final class PlanillaImporter
{
    private const SUPPLIERS = 'Proveedores';

    private const PRODUCTS = 'Productos';

    private const PURCHASES = 'Compras';

    private const LINES = 'Líneas de compra';

    private const EXPENSES = 'Gastos de compra';

    private const TRANSFERS = 'Traslados';

    private const GENERAL_EXPENSES = 'Gastos generales';

    public function __construct(
        private readonly XlsxReader $reader,
        private readonly RequestValidator $validator,
        private readonly PurchaseWriter $writer,
        private readonly TransferWriter $transfers,
        private readonly ExpenseWriter $expenseWriter,
    ) {}

    public function run(Project $project, ?User $user, string $path, bool $simulate): ImportReport
    {
        $report = new ImportReport($simulate);
        $sheets = $this->reader->read($path);

        DB::beginTransaction();
        try {
            $this->suppliers($sheets[self::SUPPLIERS] ?? [], $user, $report);
            $this->products($sheets[self::PRODUCTS] ?? [], $user, $report);
            $this->purchases($sheets, $project, $user, $report);
            $this->transfers($sheets[self::TRANSFERS] ?? [], $user, $report);
            $this->generalExpenses($sheets[self::GENERAL_EXPENSES] ?? [], $project, $user, $report);
        } catch (Throwable $e) {
            DB::rollBack();
            throw $e;
        }

        // Nothing stays unless it was for real and clean.
        if ($simulate || $report->failed()) {
            DB::rollBack();
        } else {
            DB::commit();
        }

        return $report;
    }

    /** @param  list<XlsxRow>  $rows */
    private function suppliers(array $rows, ?User $user, ImportReport $report): void
    {
        foreach ($rows as $row) {
            $name = trim($row->get('Proveedor (nombre o razón social)') ?? '');
            if ($name === '') {
                continue;
            }
            if ($this->supplier($name) !== null) {
                $report->existing('suppliers');

                continue;
            }
            $type = match (Str::lower(Str::ascii($row->get('Tipo de documento') ?? ''))) {
                'rnc' => 'rnc',
                'cedula' => 'cedula',
                default => null,
            };
            if ($type === null) {
                $report->problem(self::SUPPLIERS, $row->number, __('import.supplier_without_tax_id', ['name' => $name]));

                continue;
            }
            $result = $this->validator->validate(SupplierRequest::class, [
                'document_type' => $type,
                'document_number' => $row->get('RNC / Cédula') ?? '',
                'name' => $name,
                'contact_name' => $row->get('Contacto'),
                'phone' => $row->get('Teléfono'),
                'email' => $row->get('Correo'),
                'currency' => $this->currency($row->get('Moneda usual')) ?? 'DOP',
                'credit_days' => (int) ($row->get('Días de crédito') ?? 0),
            ], $user);
            if ($this->reject($result['errors'], self::SUPPLIERS, $row, $report)) {
                continue;
            }
            Supplier::query()->create($result['data']);
            $report->created('suppliers');
        }
    }

    /** @param  list<XlsxRow>  $rows */
    private function products(array $rows, ?User $user, ImportReport $report): void
    {
        foreach ($rows as $row) {
            $code = trim($row->get('Código') ?? '');
            if ($code === '') {
                continue;
            }
            if (Product::query()->where('code', $code)->exists()) {
                $report->existing('products');

                continue;
            }
            $result = $this->validator->validate(ProductRequest::class, [
                'code' => $code,
                'name' => $row->get('Nombre') ?? '',
                'category_id' => $this->category($row->get('Categoría'))?->id,
                'unit_id' => $this->unit($row->get('Unidad base'))?->id,
                'weight_per_unit' => $row->get('Peso por unidad base (kg)'),
                'itbis_applies' => $this->yes($row->get('Aplica ITBIS')),
                'tracks_expiry' => $this->yes($row->get('Controla vencimiento')),
                'min_stock' => $row->get('Stock mínimo (unidad base)') ?? '0',
            ], $user);
            if ($this->reject($result['errors'], self::PRODUCTS, $row, $report)) {
                continue;
            }
            Product::query()->create($result['data']);
            $report->created('products');
        }
    }

    /** @param  array<string, list<XlsxRow>>  $sheets */
    private function purchases(array $sheets, Project $project, ?User $user, ImportReport $report): void
    {
        $lines = $this->byPurchase($sheets[self::LINES] ?? []);
        $expenses = $this->byPurchase($sheets[self::EXPENSES] ?? []);

        foreach ($sheets[self::PURCHASES] ?? [] as $row) {
            $id = trim($row->get('ID compra') ?? '');
            if ($id === '') {
                continue;
            }
            $supplier = $this->supplier(trim($row->get('Proveedor') ?? ''));
            $invoice = $row->get('No. factura proveedor');
            // Running the same file twice does not buy everything twice.
            if ($supplier !== null && $invoice !== null && Purchase::query()
                ->where('supplier_id', $supplier->id)->where('supplier_invoice', $invoice)
                ->where('status', '!=', PurchaseStatus::Voided->value)->exists()) {
                $report->existing('purchases');

                continue;
            }
            $payload = $this->purchasePayload($row, $supplier, $lines[$id] ?? [], $expenses[$id] ?? [], $report);
            if ($payload === null) {
                continue;
            }
            $result = $this->validator->validate(PurchaseRequest::class, $payload, $user);
            if ($this->reject($result['errors'], self::PURCHASES, $row, $report)) {
                continue;
            }
            $this->save($result['data'], $row, $project, $user, $report);
        }
    }

    /**
     * Moves the stock between places: inside a warehouse in one step, between warehouses as goods
     * sent and received at the destination place. Nothing is moved twice when the same file is
     * imported again.
     *
     * @param  list<XlsxRow>  $rows
     */
    private function transfers(array $rows, ?User $user, ImportReport $report): void
    {
        foreach ($rows as $row) {
            $product = Product::query()->where('code', trim($row->get('Código producto') ?? ''))->first();
            $batch = $product === null ? null : Batch::query()->where('product_id', $product->id)
                ->where('batch_number', trim($row->get('Lote') ?? ''))->first();
            $from = $this->location($row->get('Almacén origen'), $row->get('Localización origen'));
            $to = $this->location($row->get('Almacén destino'), $row->get('Localización destino'));
            if ($batch === null) {
                $report->problem(self::TRANSFERS, $row->number, __('import.unknown_batch', ['code' => $row->get('Código producto') ?? '', 'batch' => $row->get('Lote') ?? '']));
            }
            if ($from === null || $to === null) {
                $report->problem(self::TRANSFERS, $row->number, __('import.unknown_transfer_place'));
            }
            if ($batch === null || $from === null || $to === null) {
                continue;
            }
            $quantity = $row->get('Cantidad en unidad base') ?? '0';
            $note = $row->get('Notas');
            if (StockTransfer::query()->where('batch_id', $batch->id)->where('from_location_id', $from->id)
                ->where('quantity', $quantity)->where('note', $note)->where('status', '!=', TransferStatus::Voided->value)->exists()) {
                $report->existing('transfers');

                continue;
            }
            $this->transfer($row, $batch, $from, $to, $quantity, $note, $user, $report);
        }
    }

    private function transfer(XlsxRow $row, Batch $batch, Location $from, Location $to, string $quantity, ?string $note, ?User $user, ImportReport $report): void
    {
        $sameWarehouse = $from->warehouse_id === $to->warehouse_id;
        $result = $this->validator->validate($sameWarehouse ? StockTransferRequest::class : StockShipmentRequest::class, array_filter([
            'batch_id' => $batch->id, 'from_location_id' => $from->id, 'quantity' => $quantity, 'note' => $note,
            'to_location_id' => $sameWarehouse ? $to->id : null,
            'to_warehouse_id' => $sameWarehouse ? null : $to->warehouse_id,
        ], fn ($value) => $value !== null), $user);
        if ($this->reject($result['errors'], self::TRANSFERS, $row, $report)) {
            return;
        }
        try {
            if ($sameWarehouse) {
                $this->transfers->move($batch, $from, $to, $quantity, $note, $user?->id);
            } else {
                $transfer = $this->transfers->ship($batch, $from, $to->warehouse_id, $quantity, $note, $user?->id);
                $this->transfers->land($transfer, TransferStatus::Received, $to, $user?->id);
            }
            $report->created('transfers');
        } catch (Throwable $e) {
            $report->problem(self::TRANSFERS, $row->number, $e->getMessage());
        }
    }

    /**
     * The general expenses, each confirmed. The amount is what was paid (the total); the ITBIS is not
     * kept apart yet. Importing the same file again does not repeat an expense.
     *
     * @param  list<XlsxRow>  $rows
     */
    private function generalExpenses(array $rows, Project $project, ?User $user, ImportReport $report): void
    {
        foreach ($rows as $row) {
            $category = ExpenseCategory::query()->whereRaw('lower(name) = ?', [Str::lower(trim($row->get('Categoría') ?? ''))])->first();
            if ($category === null) {
                $report->problem(self::GENERAL_EXPENSES, $row->number, __('import.unknown_expense_category', ['name' => $row->get('Categoría') ?? '']));

                continue;
            }
            $credit = Str::lower(Str::ascii($row->get('Contado o crédito') ?? '')) === 'credito';
            $result = $this->validator->validate(ExpenseRequest::class, array_filter([
                'expense_date' => $row->get('Fecha'),
                'expense_category_id' => $category->id,
                'description' => $row->get('Descripción') ?? '',
                'amount' => $row->get('Total'),
                'currency' => $this->currency($row->get('Moneda')) ?? 'DOP',
                'supplier_id' => $this->supplier(trim($row->get('Proveedor') ?? ''))?->id,
                'receipt_number' => $row->get('NCF / e-CF'),
                'type_606' => $this->type606($row->get('Tipo de gasto (606)')),
                'payment_terms' => $credit ? 'credit' : 'cash',
            ], fn ($value) => $value !== null), $user);
            if ($this->reject($result['errors'], self::GENERAL_EXPENSES, $row, $report)) {
                continue;
            }
            $data = $result['data'];
            if (Expense::query()->whereDate('expense_date', $data['expense_date'])->where('description', $data['description'])
                ->where('amount', $data['amount'])->where('status', '!=', ExpenseStatus::Voided->value)->exists()) {
                $report->existing('expenses');

                continue;
            }
            $this->saveExpense($data, $row, $project, $user, $report);
        }
    }

    /** @param  array<string, mixed>  $data */
    private function saveExpense(array $data, XlsxRow $row, Project $project, ?User $user, ImportReport $report): void
    {
        try {
            $expense = new Expense($this->expenseWriter->values($data));
            $expense->created_by = $user?->id;
            $expense->save();
            $this->expenseWriter->confirm($expense->refresh(), $project, $user?->id);
            $report->created('expenses');
        } catch (Throwable $e) {
            $report->problem(self::GENERAL_EXPENSES, $row->number, $e->getMessage());
        }
    }

    /** The 606 type is typed like "02 Trabajos, suministros y servicios": its code is the two first digits. */
    private function type606(?string $label): ?string
    {
        return preg_match('/^\s*(\d{2})\b/', $label ?? '', $m) === 1 ? $m[1] : null;
    }

    /**
     * Saves one validated purchase and confirms it when it was received; a failure of the
     * confirmation (an expiry missing, say) is a problem of its row, like any other.
     *
     * @param  array<string, mixed>  $data
     */
    private function save(array $data, XlsxRow $row, Project $project, ?User $user, ImportReport $report): void
    {
        try {
            $purchase = new Purchase($this->writer->header($data, $project));
            $purchase->created_by = $user?->id;
            $purchase->save();
            $this->writer->saveLines($purchase, $data['lines']);
            $this->writer->saveExpenses($purchase, $data['expenses'] ?? []);
            if (($row->get('Fecha de recepción') ?? '') !== '') {
                $this->writer->confirm($purchase->refresh(), $project, $user?->id);
            }
            $report->created('purchases');
        } catch (Throwable $e) {
            $report->problem(self::PURCHASES, $row->number, $e->getMessage());
        }
    }

    /**
     * @param  list<XlsxRow>  $lineRows
     * @param  list<XlsxRow>  $expenseRows
     * @return array<string, mixed>|null Null when something it points to is missing (already reported)
     */
    private function purchasePayload(XlsxRow $row, ?Supplier $supplier, array $lineRows, array $expenseRows, ImportReport $report): ?array
    {
        $ok = true;
        $supplierId = $supplier?->id;
        if ($supplierId === null) {
            $report->problem(self::PURCHASES, $row->number, __('import.unknown_supplier', ['name' => $row->get('Proveedor') ?? '']));
            $ok = false;
        }
        if ($lineRows === []) {
            $report->problem(self::PURCHASES, $row->number, __('import.purchase_without_lines'));
            $ok = false;
        }

        $payloadLines = [];
        foreach ($lineRows as $line) {
            $built = $this->line($line, $report);
            if ($built === null) {
                $ok = false;
            } else {
                $payloadLines[] = $built;
            }
        }
        $payloadExpenses = [];
        foreach ($expenseRows as $expense) {
            $built = $this->expense($expense, $report);
            if ($built === null) {
                $ok = false;
            } else {
                $payloadExpenses[] = $built;
            }
        }
        if (! $ok) {
            return null;
        }

        $currency = $this->currency($row->get('Moneda')) ?? 'DOP';

        return array_filter([
            'purchase_date' => $row->get('Fecha de la factura'),
            'supplier_id' => $supplierId,
            'supplier_invoice' => $row->get('No. factura proveedor'),
            'kind' => Str::lower(Str::ascii($row->get('Tipo (lote o contenedor)') ?? '')) === 'contenedor' ? 'container' : 'batch',
            'payment_terms' => Str::lower(Str::ascii($row->get('Contado o crédito') ?? '')) === 'credito' ? 'credit' : 'cash',
            'origin' => $row->get('Origen (país o puerto)'),
            'proration_method' => $this->proration($row->get('Método de prorrateo')),
            'currency' => $currency,
            'exchange_rate' => $currency === 'DOP' ? null : ($row->get('Tasa usada') ?? $row->get('Tasa (RD$ por US$)')),
            'lines' => $payloadLines,
            'expenses' => $payloadExpenses,
        ], fn ($value) => $value !== null);
    }

    /** @return array<string, mixed>|null */
    private function line(XlsxRow $row, ImportReport $report): ?array
    {
        $product = Product::query()->where('code', trim($row->get('Código producto') ?? ''))->first();
        $location = $this->location($row->get('Almacén'), $row->get('Localización'));
        if ($product === null) {
            $report->problem(self::LINES, $row->number, __('import.unknown_product', ['code' => $row->get('Código producto') ?? '']));
        }
        if ($location === null) {
            $report->problem(self::LINES, $row->number, __('import.unknown_location', ['warehouse' => $row->get('Almacén') ?? '', 'location' => $row->get('Localización') ?? '']));
        }
        if ($product === null || $location === null) {
            return null;
        }

        return [
            'product_id' => $product->id,
            'packaging_id' => $this->packaging($product, $row)?->id,
            'quantity' => $row->get('Cantidad (en la presentación)') ?? '0',
            'unit_cost' => $row->get('Costo unitario por presentación, sin ITBIS (moneda de la compra)') ?? '0',
            'batch_number' => $row->get('Lote'),
            'expiry_date' => $row->get('Fecha de vencimiento'),
            'location_id' => $location->id,
        ];
    }

    /** @return array<string, mixed>|null */
    private function expense(XlsxRow $row, ImportReport $report): ?array
    {
        $name = trim($row->get('Tipo de gasto') ?? '');
        $category = ExpenseCategory::query()->whereRaw('lower(name) = ?', [Str::lower($name)])->first();
        if ($category === null) {
            $report->problem(self::EXPENSES, $row->number, __('import.unknown_expense_category', ['name' => $name]));

            return null;
        }

        return array_filter([
            'expense_category_id' => $category->id,
            'description' => $row->get('Descripción') ?? $name,
            'supplier_id' => $this->supplier(trim($row->get('Proveedor del gasto') ?? ''))?->id,
            'currency' => $this->currency($row->get('Moneda')) ?? 'DOP',
            'amount' => $row->get('Monto sin ITBIS'),
        ], fn ($value) => $value !== null);
    }

    /**
     * The presentation of a line: the product's own base unit needs none; any other is the product's
     * packaging of that name, made on the way when the product has none yet.
     */
    private function packaging(Product $product, XlsxRow $row): ?Packaging
    {
        $name = trim($row->get('Presentación') ?? '');
        $factor = $row->get('Factor (unidades base por presentación)') ?? '1';
        if ($name === '' || (float) $factor === 1.0) {
            return null;
        }

        $packaging = Packaging::query()->where('product_id', $product->id)->where('name', $name)->first();
        if ($packaging === null) {
            $packaging = new Packaging(['name' => $name, 'factor' => $factor]);
            $packaging->product_id = $product->id;
            $packaging->save();
        }

        return $packaging;
    }

    /**
     * @param  list<XlsxRow>  $rows
     * @return array<string, list<XlsxRow>>
     */
    private function byPurchase(array $rows): array
    {
        $grouped = [];
        foreach ($rows as $row) {
            $id = trim($row->get('ID compra') ?? '');
            if ($id !== '') {
                $grouped[$id][] = $row;
            }
        }

        return $grouped;
    }

    private function supplier(string $name): ?Supplier
    {
        return $name === '' ? null : Supplier::query()->whereRaw('lower(name) = ?', [Str::lower($name)])->first();
    }

    private function category(?string $name): ?Category
    {
        $name = trim($name ?? '');

        return $name === '' ? null : Category::query()->firstOrCreate(['name' => $name]);
    }

    private function unit(?string $name): ?Unit
    {
        $name = trim($name ?? '');

        return $name === '' ? null : Unit::query()->firstOrCreate(['name' => $name], ['symbol' => Str::limit(Str::lower($name), 12, '')]);
    }

    private function location(?string $warehouse, ?string $location): ?Location
    {
        return Location::query()
            ->whereRaw('lower(name) = ?', [Str::lower(trim($location ?? ''))])
            ->whereHas('warehouse', fn ($q) => $q->whereRaw('lower(name) = ?', [Str::lower(trim($warehouse ?? ''))]))
            ->first();
    }

    private function currency(?string $label): ?string
    {
        return match (Str::upper(trim($label ?? ''))) {
            'RD$', 'DOP' => 'DOP',
            'USD', 'US$' => 'USD',
            default => null,
        };
    }

    private function proration(?string $label): ?string
    {
        return match (Str::lower(Str::ascii($label ?? ''))) {
            'cantidad' => 'quantity',
            'valor' => 'value',
            'peso' => 'weight',
            'manual' => 'manual',
            default => null,
        };
    }

    private function yes(?string $label): bool
    {
        return in_array(Str::lower(Str::ascii(trim($label ?? ''))), ['si', 'sí', 'yes', 'true', '1'], true);
    }

    /**
     * Notes the errors of a row; true when there were any.
     *
     * @param  list<string>  $errors
     */
    private function reject(array $errors, string $sheet, XlsxRow $row, ImportReport $report): bool
    {
        foreach ($errors as $error) {
            $report->problem($sheet, $row->number, $error);
        }

        return $errors !== [];
    }
}
