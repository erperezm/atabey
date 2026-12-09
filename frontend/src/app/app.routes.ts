import { Routes } from '@angular/router';

import { authGuard, guestGuard, platformAdminGuard } from './core/auth/guards';
import { homeRedirectGuard } from './core/projects/home-redirect';
import { Home } from './features/home/home';

export const routes: Routes = [
  { path: '', component: Home, pathMatch: 'full', canActivate: [authGuard, homeRedirectGuard] },
  {
    // Everything a project owns lives under /projects/:id, so the address says which project.
    path: 'projects/:id',
    pathMatch: 'full',
    canActivate: [authGuard],
    loadComponent: () =>
      import('./features/projects/project-home-page').then((m) => m.ProjectHomePage),
  },
  {
    path: 'login',
    canActivate: [guestGuard],
    loadComponent: () => import('./features/auth/login-page').then((m) => m.LoginPage),
  },
  {
    // Who belongs to a project (ATB-2.2). The API lets in the platform admin and that project's admin.
    path: 'projects/:id/members',
    canActivate: [authGuard],
    loadComponent: () => import('./features/projects/members-page').then((m) => m.MembersPage),
  },
  {
    // Who sees which statistics category (ATB-14.1). The API lets in only the project's admin.
    path: 'projects/:id/stats-access',
    canActivate: [authGuard],
    loadComponent: () =>
      import('./features/projects/stats-access-page').then((m) => m.StatsAccessPage),
  },
  {
    // The dashboard with a tab per statistics category (ATB-14.2). The API checks each category.
    path: 'projects/:id/dashboard',
    canActivate: [authGuard],
    loadComponent: () => import('./features/stats/dashboard-page').then((m) => m.DashboardPage),
  },
  {
    path: 'forgot-password',
    canActivate: [guestGuard],
    loadComponent: () =>
      import('./features/auth/forgot-password-page').then((m) => m.ForgotPasswordPage),
  },
  {
    path: 'reset-password',
    canActivate: [guestGuard],
    loadComponent: () =>
      import('./features/auth/reset-password-page').then((m) => m.ResetPasswordPage),
  },
  {
    // Defaults of a project (ATB-2.6). The API lets in the project admin and the platform admin.
    path: 'projects/:id/settings',
    canActivate: [authGuard],
    loadComponent: () => import('./features/projects/settings-page').then((m) => m.SettingsPage),
  },
  {
    // The daily USD rate (ATB-2.7). Members read it; the API lets only admins set it.
    path: 'projects/:id/exchange-rates',
    canActivate: [authGuard],
    loadComponent: () =>
      import('./features/projects/exchange-rates-page').then((m) => m.ExchangeRatesPage),
  },
  {
    // Product categories (ATB-3.1). Members read; the API decides who may change them.
    path: 'projects/:id/categories',
    canActivate: [authGuard],
    loadComponent: () => import('./features/catalog/categories-page').then((m) => m.CategoriesPage),
  },
  {
    // Units of measure (ATB-3.2). Members read; the API decides who may change them.
    path: 'projects/:id/units',
    canActivate: [authGuard],
    loadComponent: () => import('./features/catalog/units-page').then((m) => m.UnitsPage),
  },
  {
    // Products (ATB-3.3). `new` is listed before the id so it is not taken for one.
    path: 'projects/:id/products',
    canActivate: [authGuard],
    loadComponent: () => import('./features/catalog/products-page').then((m) => m.ProductsPage),
  },
  {
    path: 'projects/:id/products/new',
    canActivate: [authGuard],
    loadComponent: () =>
      import('./features/catalog/product-form-page').then((m) => m.ProductFormPage),
  },
  {
    path: 'projects/:id/products/:productId',
    canActivate: [authGuard],
    loadComponent: () =>
      import('./features/catalog/product-form-page').then((m) => m.ProductFormPage),
  },
  {
    // Suppliers (ATB-4.1). `new` is listed before the id so it is not taken for one.
    path: 'projects/:id/suppliers',
    canActivate: [authGuard],
    loadComponent: () => import('./features/parties/suppliers-page').then((m) => m.SuppliersPage),
  },
  {
    path: 'projects/:id/suppliers/new',
    canActivate: [authGuard],
    loadComponent: () =>
      import('./features/parties/supplier-form-page').then((m) => m.SupplierFormPage),
  },
  {
    path: 'projects/:id/suppliers/:supplierId',
    canActivate: [authGuard],
    loadComponent: () =>
      import('./features/parties/supplier-form-page').then((m) => m.SupplierFormPage),
  },
  {
    // Customers (ATB-4.2). `new` is listed before the id so it is not taken for one.
    path: 'projects/:id/customers',
    canActivate: [authGuard],
    loadComponent: () => import('./features/parties/customers-page').then((m) => m.CustomersPage),
  },
  {
    path: 'projects/:id/customers/new',
    canActivate: [authGuard],
    loadComponent: () =>
      import('./features/parties/customer-form-page').then((m) => m.CustomerFormPage),
  },
  {
    path: 'projects/:id/customers/:customerId',
    canActivate: [authGuard],
    loadComponent: () =>
      import('./features/parties/customer-form-page').then((m) => m.CustomerFormPage),
  },
  {
    // Pairing the print agents of the project (ATB-13.13). The API restricts it to the admin.
    path: 'projects/:id/print-agents',
    canActivate: [authGuard],
    loadComponent: () =>
      import('./features/printing/print-agents-page').then((m) => m.PrintAgentsPage),
  },
  {
    // What there is, by product, warehouse and batch (ATB-7.2). Members read.
    path: 'projects/:id/stock',
    canActivate: [authGuard],
    loadComponent: () => import('./features/stock/stock-page').then((m) => m.StockPage),
  },
  {
    // Moving a batch between locations of a warehouse (ATB-7.3). Members read; operators move.
    path: 'projects/:id/stock/transfers',
    canActivate: [authGuard],
    loadComponent: () =>
      import('./features/stock/stock-transfers-page').then((m) => m.StockTransfersPage),
  },
  {
    // Every movement of a product with its running balance (ATB-7.7). Members read.
    path: 'projects/:id/stock/products/:productId/kardex',
    canActivate: [authGuard],
    loadComponent: () =>
      import('./features/stock/stock-kardex-page').then((m) => m.StockKardexPage),
  },
  {
    // Physical count of a warehouse and adjustment of its differences (ATB-7.6). Admin only.
    path: 'projects/:id/stock/count',
    canActivate: [authGuard],
    loadComponent: () => import('./features/stock/stock-count-page').then((m) => m.StockCountPage),
  },
  {
    // Batches expired or about to expire (ATB-7.5). Members read.
    path: 'projects/:id/stock/expiry',
    canActivate: [authGuard],
    loadComponent: () =>
      import('./features/stock/stock-expiry-page').then((m) => m.StockExpiryPage),
  },
  {
    // Writing goods off as shrinkage (ATB-7.4). Members read; operators write off.
    path: 'projects/:id/stock/shrinkage',
    canActivate: [authGuard],
    loadComponent: () => import('./features/stock/shrinkage-page').then((m) => m.ShrinkagePage),
  },
  {
    // The reasons for losing goods (ATB-7.4). Members read; operators edit; the admin deletes.
    path: 'projects/:id/shrinkage-reasons',
    canActivate: [authGuard],
    loadComponent: () =>
      import('./features/stock/shrinkage-reasons-page').then((m) => m.ShrinkageReasonsPage),
  },
  {
    // Warehouses of the project (ATB-7.1). Members read and pick theirs; the project admin defines them.
    path: 'projects/:id/warehouses',
    canActivate: [authGuard],
    loadComponent: () =>
      import('./features/warehouse/warehouses-page').then((m) => m.WarehousesPage),
  },
  {
    // Locations of the warehouse (ATB-7.1). Members read; the project admin defines them.
    path: 'projects/:id/locations',
    canActivate: [authGuard],
    loadComponent: () => import('./features/warehouse/locations-page').then((m) => m.LocationsPage),
  },
  {
    // Purchases (ATB-5.1). `new` is listed before the id so it is not taken for one.
    path: 'projects/:id/purchases',
    canActivate: [authGuard],
    loadComponent: () => import('./features/purchases/purchases-page').then((m) => m.PurchasesPage),
  },
  {
    path: 'projects/:id/purchases/new',
    canActivate: [authGuard],
    loadComponent: () =>
      import('./features/purchases/purchase-form-page').then((m) => m.PurchaseFormPage),
  },
  {
    // Receiving a draft by scanning (ATB-5.6); listed before the plain id.
    path: 'projects/:id/purchases/:purchaseId/receive',
    canActivate: [authGuard],
    loadComponent: () =>
      import('./features/purchases/purchase-receive-page').then((m) => m.PurchaseReceivePage),
  },
  {
    path: 'projects/:id/purchases/:purchaseId',
    canActivate: [authGuard],
    loadComponent: () =>
      import('./features/purchases/purchase-form-page').then((m) => m.PurchaseFormPage),
  },
  {
    // Payments to suppliers (ATB-10.2). `new` is listed first so it is not taken for an id.
    path: 'projects/:id/supplier-payments',
    canActivate: [authGuard],
    loadComponent: () =>
      import('./features/payables/supplier-payments-page').then((m) => m.SupplierPaymentsPage),
  },
  {
    path: 'projects/:id/supplier-payments/new',
    canActivate: [authGuard],
    loadComponent: () =>
      import('./features/payables/supplier-payment-form-page').then(
        (m) => m.SupplierPaymentFormPage,
      ),
  },
  {
    // Collections from customers (ATB-11.2). `new` is listed first so it is not taken for an id.
    path: 'projects/:id/customer-payments',
    canActivate: [authGuard],
    loadComponent: () =>
      import('./features/receivables/customer-payments-page').then((m) => m.CustomerPaymentsPage),
  },
  {
    path: 'projects/:id/customer-payments/new',
    canActivate: [authGuard],
    loadComponent: () =>
      import('./features/receivables/customer-payment-form-page').then(
        (m) => m.CustomerPaymentFormPage,
      ),
  },
  {
    path: 'projects/:id/customer-payments/:paymentId/receipt',
    canActivate: [authGuard],
    loadComponent: () =>
      import('./features/receivables/customer-payment-receipt-page').then(
        (m) => m.CustomerPaymentReceiptPage,
      ),
  },
  {
    // What customers owe for credit invoices (ATB-11.1).
    path: 'projects/:id/receivables',
    canActivate: [authGuard],
    loadComponent: () =>
      import('./features/receivables/receivables-page').then((m) => m.ReceivablesPage),
  },
  {
    // What is owed by days overdue (ATB-10.4) and the statement of a supplier (ATB-10.3).
    path: 'projects/:id/payables/aging',
    canActivate: [authGuard],
    loadComponent: () =>
      import('./features/payables/payables-aging-page').then((m) => m.PayablesAgingPage),
  },
  {
    path: 'projects/:id/suppliers/:supplierId/statement',
    canActivate: [authGuard],
    loadComponent: () =>
      import('./features/payables/supplier-statement-page').then((m) => m.SupplierStatementPage),
  },
  {
    // The invoices of the project: open, print, void and delete (ATB-13.10).
    path: 'projects/:id/sales',
    canActivate: [authGuard],
    loadComponent: () => import('./features/sales/sales-page').then((m) => m.SalesPage),
  },
  {
    // Touch invoicing (ATB-13.1 to 13.6).
    path: 'projects/:id/sales/new',
    canActivate: [authGuard],
    loadComponent: () => import('./features/sales/sale-page').then((m) => m.SalePage),
  },
  {
    // Goods a customer brings back from a sale (ATB-8.4).
    path: 'projects/:id/sales/:saleId/return',
    canActivate: [authGuard],
    loadComponent: () => import('./features/sales/sale-return-page').then((m) => m.SaleReturnPage),
  },
  {
    // An invoice laid out for paper: 80 mm ticket or letter (ATB-13.7).
    path: 'projects/:id/sales/:saleId/invoice',
    canActivate: [authGuard],
    loadComponent: () =>
      import('./features/sales/sale-invoice-page').then((m) => m.SaleInvoicePage),
  },
  {
    // Cost reports for admins: profitability per purchase (ATB-12.1) and stock valuation (ATB-12.2).
    path: 'projects/:id/reports/purchase-profitability',
    canActivate: [authGuard],
    loadComponent: () =>
      import('./features/reports/purchase-profitability-page').then(
        (m) => m.PurchaseProfitabilityPage,
      ),
  },
  {
    // What each product sold and earned in a period (ATB-12.3).
    path: 'projects/:id/reports/product-profitability',
    canActivate: [authGuard],
    loadComponent: () =>
      import('./features/reports/product-profitability-page').then(
        (m) => m.ProductProfitabilityPage,
      ),
  },
  {
    // The projects of the user side by side (ATB-12.4); not tied to one project.
    path: 'reports/projects-comparison',
    canActivate: [authGuard],
    loadComponent: () =>
      import('./features/reports/projects-comparison-page').then((m) => m.ProjectsComparisonPage),
  },
  {
    // Sales, cost and profit by day, week, month or year (ATB-12.5).
    path: 'projects/:id/reports/sales-by-period',
    canActivate: [authGuard],
    loadComponent: () =>
      import('./features/reports/sales-by-period-page').then((m) => m.SalesByPeriodPage),
  },
  {
    path: 'projects/:id/reports/inventory-valuation',
    canActivate: [authGuard],
    loadComponent: () =>
      import('./features/reports/inventory-valuation-page').then((m) => m.InventoryValuationPage),
  },
  {
    // What customers owe by days overdue (ATB-11.4) and the statement of a customer (ATB-11.3).
    path: 'projects/:id/receivables/aging',
    canActivate: [authGuard],
    loadComponent: () =>
      import('./features/receivables/receivables-aging-page').then((m) => m.ReceivablesAgingPage),
  },
  {
    path: 'projects/:id/customers/:customerId/statement',
    canActivate: [authGuard],
    loadComponent: () =>
      import('./features/receivables/customer-statement-page').then((m) => m.CustomerStatementPage),
  },
  {
    // What the project owes its suppliers (ATB-10.1).
    path: 'projects/:id/payables',
    canActivate: [authGuard],
    loadComponent: () => import('./features/payables/payables-page').then((m) => m.PayablesPage),
  },
  {
    // General expenses (ATB-5.8). `new` is listed before the id so it is not taken for one.
    path: 'projects/:id/expenses',
    canActivate: [authGuard],
    loadComponent: () => import('./features/expenses/expenses-page').then((m) => m.ExpensesPage),
  },
  {
    path: 'projects/:id/expenses/new',
    canActivate: [authGuard],
    loadComponent: () =>
      import('./features/expenses/expense-form-page').then((m) => m.ExpenseFormPage),
  },
  {
    path: 'projects/:id/expenses/:expenseId',
    canActivate: [authGuard],
    loadComponent: () =>
      import('./features/expenses/expense-form-page').then((m) => m.ExpenseFormPage),
  },
  {
    // Monthly expenses that become drafts by themselves (ATB-5.9). The API lets in only the admin.
    path: 'projects/:id/recurring-expenses',
    canActivate: [authGuard],
    loadComponent: () =>
      import('./features/expenses/recurring-expenses-page').then((m) => m.RecurringExpensesPage),
  },
  {
    path: 'projects/:id/expense-categories',
    canActivate: [authGuard],
    loadComponent: () =>
      import('./features/expenses/expense-categories-page').then((m) => m.ExpenseCategoriesPage),
  },
  {
    // Chart of accounts (ATB-16.1). The API lets in only the admin of the project.
    path: 'projects/:id/accounts',
    canActivate: [authGuard],
    loadComponent: () => import('./features/accounting/accounts-page').then((m) => m.AccountsPage),
  },
  {
    // Manual entries of the books (ATB-16.4). The API lets in only the admin of the project.
    path: 'projects/:id/journal',
    canActivate: [authGuard],
    loadComponent: () =>
      import('./features/accounting/journal-entries-page').then((m) => m.JournalEntriesPage),
  },
  {
    // Close and reopen months of the books (ATB-16.6). The API lets in only the admin of the project.
    path: 'projects/:id/periods',
    canActivate: [authGuard],
    loadComponent: () => import('./features/accounting/periods-page').then((m) => m.PeriodsPage),
  },
  {
    // Journal, ledger and trial balance (ATB-16.7). The API lets in only the admin of the project.
    path: 'projects/:id/books',
    canActivate: [authGuard],
    loadComponent: () => import('./features/accounting/books-page').then((m) => m.BooksPage),
  },
  {
    // Which account does each job of the books (ATB-16.2).
    path: 'projects/:id/accounts/mapping',
    canActivate: [authGuard],
    loadComponent: () =>
      import('./features/accounting/account-mappings-page').then((m) => m.AccountMappingsPage),
  },
  {
    // Import the planilla of purchases, transfers and expenses (ATB-5.10). Admin only, enforced by the API.
    path: 'projects/:id/import',
    canActivate: [authGuard],
    loadComponent: () => import('./features/import/import-page').then((m) => m.ImportPage),
  },
  {
    // Who did what and when (ATB-9.4). The API lets in only the admin of the project.
    path: 'projects/:id/audit-log',
    canActivate: [authGuard],
    loadComponent: () => import('./features/audit/audit-log-page').then((m) => m.AuditLogPage),
  },
  {
    path: 'profile',
    canActivate: [authGuard],
    loadComponent: () => import('./features/profile/profile-page').then((m) => m.ProfilePage),
  },
  {
    // Web installer and updater (ATB-0.8). Works before any user exists.
    path: 'install',
    loadComponent: () => import('./features/install/install-page').then((m) => m.InstallPage),
  },
  {
    // Projects are managed by the platform administrator (ATB-2.1). The API enforces it too.
    path: 'admin/projects',
    canActivate: [authGuard, platformAdminGuard],
    children: [
      {
        path: '',
        loadComponent: () =>
          import('./features/admin/projects/projects-page').then((m) => m.ProjectsPage),
      },
      {
        path: 'new',
        loadComponent: () =>
          import('./features/admin/projects/project-form-page').then((m) => m.ProjectFormPage),
      },
      {
        path: ':id',
        loadComponent: () =>
          import('./features/admin/projects/project-form-page').then((m) => m.ProjectFormPage),
      },
    ],
  },
  {
    // Deactivating users, for the platform administrator (ATB-2.5). The API enforces it too.
    path: 'admin/users',
    canActivate: [authGuard, platformAdminGuard],
    loadComponent: () => import('./features/admin/users/users-page').then((m) => m.UsersPage),
  },
  {
    // Latest server errors, for the platform administrator (ATB-0.14). The API enforces the
    // permission as well; the guard only keeps the screen away from everyone else.
    path: 'admin/error-log',
    canActivate: [authGuard, platformAdminGuard],
    loadComponent: () =>
      import('./features/admin/error-log/error-log-page').then((m) => m.ErrorLogPage),
  },
];
