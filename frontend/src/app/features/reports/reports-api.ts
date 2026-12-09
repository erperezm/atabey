import { Injectable, inject } from '@angular/core';
import { Observable } from 'rxjs';

import { ApiClient } from '../../core/http/api-client';

/** What one batch of a purchase invested, sold, earned, left and lost (ATB-12.1). Amounts are pesos. */
export interface ProfitabilityFigures {
  received_quantity: string;
  invested: string;
  sold_quantity: string;
  sales: string;
  cost_of_sales: string;
  profit: string;
  /** Percent of the sales; empty when nothing was sold. */
  margin: string | null;
  stock_quantity: string;
  stock_value: string;
  lost_quantity: string;
  lost_cost: string;
}

export interface PurchaseProfitability extends ProfitabilityFigures {
  purchase: {
    id: number;
    number: number | null;
    reference: string | null;
    date: string;
    supplier: string;
    origin: string | null;
  };
  batches: (ProfitabilityFigures & { batch_id: number; product: string })[];
}

/** One line of the inventory valuation: a batch in a location, or on its way (ATB-12.2). */
export interface ValuationRow {
  warehouse: { id: number; name: string };
  product: { id: number; name: string };
  batch: { id: number; number: string | null };
  /** Empty while the goods are in transit. */
  location: string | null;
  in_transit: boolean;
  quantity: string;
  unit_cost: string;
  value: string;
}

export interface InventoryValuation {
  rows: ValuationRow[];
  warehouses: { id: number; name: string; value: string; in_transit: string }[];
  total: string;
}

/** What one product sold and earned in a period (ATB-12.3). Amounts are pesos, the margin a percent. */
export interface ProductProfitability {
  product: { id: number; code: string; name: string };
  sold_quantity: string;
  sales: string;
  cost: string;
  profit: string;
  margin: string | null;
}

/** One project in the comparison of projects (ATB-12.4). Amounts are pesos, the margin a percent. */
export interface ProjectComparison {
  project: { id: number; name: string };
  sales: string;
  cost: string;
  profit: string;
  margin: string | null;
  inventory_value: string;
  receivable: string;
  payable: string;
}

/** Sales, cost and profit of one bucket (a day, week, month or year) or of a whole period (ATB-12.5). */
export interface PeriodFigures {
  sales: string;
  cost: string;
  profit: string;
  margin: string | null;
}

export type Granularity = 'day' | 'week' | 'month' | 'year';

export interface SalesByPeriod {
  period: { from: string; to: string; days: number };
  granularity: Granularity;
  /** `period` is the first day of the bucket. */
  rows: (PeriodFigures & { period: string })[];
  total: PeriodFigures;
  /** The period of the same length just before. */
  previous: PeriodFigures;
}

/** Reports for admins that show costs. */
@Injectable({ providedIn: 'root' })
export class ReportsApi {
  private readonly api = inject(ApiClient);

  purchaseProfitability(
    projectId: number,
    from?: string,
    to?: string,
  ): Observable<{ data: PurchaseProfitability[] }> {
    return this.api.get<{ data: PurchaseProfitability[] }>(
      `projects/${projectId}/reports/purchase-profitability`,
      { from: from || undefined, to: to || undefined },
    );
  }

  inventoryValuation(projectId: number): Observable<InventoryValuation> {
    return this.api.get<InventoryValuation>(`projects/${projectId}/reports/inventory-valuation`);
  }

  productProfitability(
    projectId: number,
    from?: string,
    to?: string,
  ): Observable<{ data: ProductProfitability[] }> {
    return this.api.get<{ data: ProductProfitability[] }>(
      `projects/${projectId}/reports/product-profitability`,
      { from: from || undefined, to: to || undefined },
    );
  }

  /** The projects the user may see reports of, side by side. Not tied to one project. */
  projectsComparison(from?: string, to?: string): Observable<{ data: ProjectComparison[] }> {
    return this.api.get<{ data: ProjectComparison[] }>('reports/projects-comparison', {
      from: from || undefined,
      to: to || undefined,
    });
  }

  salesByPeriod(
    projectId: number,
    preset: string,
    granularity: Granularity,
  ): Observable<SalesByPeriod> {
    return this.api.get<SalesByPeriod>(`projects/${projectId}/reports/sales-by-period`, {
      preset,
      granularity,
    });
  }
}
