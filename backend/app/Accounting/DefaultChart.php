<?php

namespace App\Accounting;

use App\Models\Account;
use App\Models\Project;
use App\Projects\CurrentProject;

/**
 * The chart of accounts every project starts with (ATB-16.1): 42 accounts numbered the way Dominican
 * accountants expect. Names are stored in Spanish, as the DGII and local accountants use them, with an
 * English label for the English interface. It is a proposal: the project's accountant reviews it, and the
 * admin adds sub-accounts and renames or switches off accounts, but the codes of these stay.
 */
final class DefaultChart
{
    /** @var list<array{string, string, string}> code, Spanish name, English label */
    private const ACCOUNTS = [
        ['1101', 'Efectivo en caja', 'Cash on hand'],
        ['1102', 'Caja chica', 'Petty cash'],
        ['1103', 'Bancos RD$', 'Banks RD$'],
        ['1104', 'Bancos US$', 'Banks US$'],
        ['1105', 'Anticipos a proveedores', 'Advances to suppliers'],
        ['1201', 'Cuentas por cobrar', 'Accounts receivable'],
        ['1301', 'Inventario de mercancías', 'Merchandise inventory'],
        ['1302', 'Mercancía en tránsito', 'Goods in transit'],
        ['1401', 'ITBIS adelantado (pagado en compras)', 'ITBIS paid on purchases'],
        ['1402', 'ITBIS retenido por clientes', 'ITBIS withheld by customers'],
        ['1403', 'ISR retenido por clientes', 'Income tax withheld by customers'],
        ['2101', 'Cuentas por pagar locales', 'Accounts payable, local'],
        ['2102', 'Cuentas por pagar del exterior', 'Accounts payable, foreign'],
        ['2103', 'Anticipos de clientes', 'Customer advances'],
        ['2201', 'ITBIS por pagar (cobrado en ventas)', 'ITBIS charged on sales'],
        ['2202', 'ITBIS retenido a terceros por pagar', 'ITBIS withheld from suppliers'],
        ['2203', 'ISR retenido a terceros por pagar', 'Income tax withheld from suppliers'],
        ['2301', 'Préstamos por pagar', 'Loans payable'],
        ['3101', 'Capital aportado', 'Owner\'s capital'],
        ['3102', 'Resultados acumulados', 'Retained earnings'],
        ['3103', 'Resultado del ejercicio', 'Profit or loss for the year'],
        ['4101', 'Ventas gravadas', 'Taxable sales'],
        ['4102', 'Ventas exentas', 'Exempt sales'],
        ['4103', 'Devoluciones y descuentos en ventas', 'Sales returns and discounts'],
        ['4201', 'Ganancia cambiaria', 'Foreign exchange gain'],
        ['4202', 'Otros ingresos', 'Other income'],
        ['5101', 'Costo de ventas', 'Cost of goods sold'],
        ['5102', 'Mermas y ajustes de inventario', 'Shrinkage and inventory adjustments'],
        ['5103', 'Consumo interno', 'Internal consumption'],
        ['6101', 'Alquiler', 'Rent'],
        ['6102', 'Electricidad', 'Electricity'],
        ['6103', 'Agua', 'Water'],
        ['6104', 'Internet y teléfono', 'Internet and phone'],
        ['6105', 'Sueldos y salarios', 'Salaries'],
        ['6106', 'Comisiones bancarias y de tarjetas', 'Card and bank fees'],
        ['6107', 'Combustible', 'Fuel'],
        ['6108', 'Pérdida cambiaria', 'Foreign exchange loss'],
        ['6109', 'ITBIS no deducible', 'Non-deductible ITBIS'],
        ['6110', 'Reparaciones y mantenimiento', 'Repairs and maintenance'],
        ['6111', 'Seguros', 'Insurance'],
        ['6112', 'Impuestos y licencias', 'Taxes and licenses'],
        ['6113', 'Otros gastos', 'Other expenses'],
    ];

    public function __construct(private readonly CurrentProject $current) {}

    /** Gives the project the catalog if it has no account at all; never touches existing ones. */
    public function ensureFor(Project $project): void
    {
        $this->current->runAs($project, function (): void {
            if (Account::query()->exists()) {
                return;
            }

            foreach (self::ACCOUNTS as [$code, $name, $label]) {
                Account::query()->create([
                    'code' => $code, 'name' => $name, 'name_en' => $label,
                    'type' => AccountType::fromCode($code), 'is_system' => true,
                ]);
            }
        });
    }
}
