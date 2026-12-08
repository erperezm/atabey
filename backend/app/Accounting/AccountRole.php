<?php

namespace App\Accounting;

/**
 * The jobs an account does when an operation is posted (ATB-16.2). Each operation names the roles it
 * uses, never account codes, so the project's accountant can point a role at another account without
 * touching code. Every role starts on the account of the standard chart that does that job.
 */
enum AccountRole: string
{
    case Cash = 'cash';
    case PettyCash = 'petty_cash';
    case Bank = 'bank';
    case BankUsd = 'bank_usd';
    case Receivable = 'receivable';
    case Inventory = 'inventory';
    case GoodsInTransit = 'goods_in_transit';
    case ItbisPaid = 'itbis_paid';
    case ItbisWithheldByCustomers = 'itbis_withheld_by_customers';
    case IsrWithheldByCustomers = 'isr_withheld_by_customers';
    case PayableLocal = 'payable_local';
    case PayableForeign = 'payable_foreign';
    case ItbisCharged = 'itbis_charged';
    case ItbisWithheldFromSuppliers = 'itbis_withheld_from_suppliers';
    case IsrWithheldFromSuppliers = 'isr_withheld_from_suppliers';
    case SalesTaxable = 'sales_taxable';
    case SalesExempt = 'sales_exempt';
    case SalesReturns = 'sales_returns';
    case FxGain = 'fx_gain';
    case OtherIncome = 'other_income';
    case CostOfGoodsSold = 'cost_of_goods_sold';
    case Shrinkage = 'shrinkage';
    case InternalUse = 'internal_use';
    case BankFees = 'bank_fees';
    case FxLoss = 'fx_loss';
    case NonDeductibleItbis = 'non_deductible_itbis';
    case GeneralExpense = 'general_expense';

    /** The code of the account of the standard chart that does this job. */
    public function defaultCode(): string
    {
        return match ($this) {
            self::Cash => '1101',
            self::PettyCash => '1102',
            self::Bank => '1103',
            self::BankUsd => '1104',
            self::Receivable => '1201',
            self::Inventory => '1301',
            self::GoodsInTransit => '1302',
            self::ItbisPaid => '1401',
            self::ItbisWithheldByCustomers => '1402',
            self::IsrWithheldByCustomers => '1403',
            self::PayableLocal => '2101',
            self::PayableForeign => '2102',
            self::ItbisCharged => '2201',
            self::ItbisWithheldFromSuppliers => '2202',
            self::IsrWithheldFromSuppliers => '2203',
            self::SalesTaxable => '4101',
            self::SalesExempt => '4102',
            self::SalesReturns => '4103',
            self::FxGain => '4201',
            self::OtherIncome => '4202',
            self::CostOfGoodsSold => '5101',
            self::Shrinkage => '5102',
            self::InternalUse => '5103',
            self::BankFees => '6106',
            self::FxLoss => '6108',
            self::NonDeductibleItbis => '6109',
            self::GeneralExpense => '6113',
        };
    }

    /** The kind of account this job needs, so a bank cannot be mapped to a sales account. */
    public function type(): AccountType
    {
        // The standard chart numbers its accounts by type, so the default code tells it.
        return AccountType::fromCode($this->defaultCode()) ?? AccountType::Asset;
    }

    /** The operation the role belongs to, for grouping on the screen. */
    public function operation(): string
    {
        return match ($this) {
            self::Cash, self::PettyCash, self::Bank, self::BankUsd => 'money',
            self::Receivable, self::SalesTaxable, self::SalesExempt, self::SalesReturns, self::ItbisCharged,
            self::ItbisWithheldByCustomers, self::IsrWithheldByCustomers => 'sales',
            self::Inventory, self::GoodsInTransit, self::ItbisPaid, self::PayableLocal, self::PayableForeign,
            self::ItbisWithheldFromSuppliers, self::IsrWithheldFromSuppliers => 'purchases',
            self::CostOfGoodsSold, self::Shrinkage, self::InternalUse => 'stock',
            self::BankFees, self::GeneralExpense, self::NonDeductibleItbis => 'expenses',
            self::FxGain, self::FxLoss, self::OtherIncome => 'other',
        };
    }
}
