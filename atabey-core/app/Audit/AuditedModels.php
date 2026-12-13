<?php

namespace App\Audit;

use App\Models\Account;
use App\Models\AccountingPeriod;
use App\Models\AccountMapping;
use App\Models\Barcode;
use App\Models\Batch;
use App\Models\Category;
use App\Models\Customer;
use App\Models\CustomerPayment;
use App\Models\CustomerPaymentAllocation;
use App\Models\CustomerReturn;
use App\Models\CustomerReturnLine;
use App\Models\DailyRate;
use App\Models\Delivery;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\Location;
use App\Models\Packaging;
use App\Models\Payable;
use App\Models\PermissionGrant;
use App\Models\PrintAgent;
use App\Models\PrintJob;
use App\Models\Product;
use App\Models\Project;
use App\Models\Purchase;
use App\Models\PurchaseExpense;
use App\Models\PurchaseLine;
use App\Models\RecurringExpense;
use App\Models\Sale;
use App\Models\SaleLine;
use App\Models\SaleLineBatch;
use App\Models\Shrinkage;
use App\Models\ShrinkageReason;
use App\Models\StockCount;
use App\Models\StockCountLine;
use App\Models\StockTransfer;
use App\Models\Supplier;
use App\Models\SupplierPayment;
use App\Models\SupplierPaymentAllocation;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Database\Eloquent\Model;

/**
 * Short names for the audited models (ATB-9.4). The audit log stores `project`, not
 * `App\Models\Project`, so the API never shows class names and renaming a class cannot orphan
 * old entries. Every model that uses {@see Audited} must be listed here (a test checks it).
 */
final class AuditedModels
{
    /** @var array<string, class-string<Model>> */
    public const MAP = [
        'project' => Project::class,
        'user' => User::class,
        'daily_rate' => DailyRate::class,
        'category' => Category::class,
        'unit' => Unit::class,
        'product' => Product::class,
        'packaging' => Packaging::class,
        'barcode' => Barcode::class,
        'supplier' => Supplier::class,
        'customer' => Customer::class,
        'customer_payment' => CustomerPayment::class,
        'customer_payment_allocation' => CustomerPaymentAllocation::class,
        'batch' => Batch::class,
        'warehouse' => Warehouse::class,
        'account' => Account::class,
        'account_mapping' => AccountMapping::class,
        'accounting_period' => AccountingPeriod::class,
        'journal_entry' => JournalEntry::class,
        'journal_line' => JournalLine::class,
        'location' => Location::class,
        'expense_category' => ExpenseCategory::class,
        'expense' => Expense::class,
        'recurring_expense' => RecurringExpense::class,
        'purchase' => Purchase::class,
        'purchase_line' => PurchaseLine::class,
        'purchase_expense' => PurchaseExpense::class,
        'stock_transfer' => StockTransfer::class,
        'shrinkage_reason' => ShrinkageReason::class,
        'shrinkage' => Shrinkage::class,
        'stock_count' => StockCount::class,
        'stock_count_line' => StockCountLine::class,
        'payable' => Payable::class,
        'supplier_payment' => SupplierPayment::class,
        'supplier_payment_allocation' => SupplierPaymentAllocation::class,
        'delivery' => Delivery::class,
        'permission_grant' => PermissionGrant::class,
        'print_agent' => PrintAgent::class,
        'print_job' => PrintJob::class,
        'customer_return' => CustomerReturn::class,
        'customer_return_line' => CustomerReturnLine::class,
        'sale' => Sale::class,
        'sale_line' => SaleLine::class,
        'sale_line_batch' => SaleLineBatch::class,
    ];
}
