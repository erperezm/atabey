import { Injectable, inject } from '@angular/core';
import { Observable } from 'rxjs';

import { ApiClient } from '../../core/http/api-client';

/** The product a stock line is about. */
export interface StockProduct {
  id: number;
  code: string;
  name: string;
  unit: string;
}

/** One row of the summary: what the project has of a product, and in which warehouses (ATB-7.2). */
export interface StockSummary {
  product: StockProduct;
  /** In the product's base unit, three decimals; narrowed to a warehouse when one is chosen. */
  quantity: string;
  min_stock: string;
  /** Below the minimum, counting the whole project. */
  low: boolean;
  next_expiry: string | null;
  warehouses: { warehouse_id: number; warehouse: string; quantity: string }[];
}

/** One page of the summary with the totals the pager needs. */
export interface StockPage {
  data: StockSummary[];
  meta: { current_page: number; last_page: number; per_page: number; total: number };
}

/** A batch with stock, and where it is. */
export interface StockBatch {
  id: number;
  batch_number: string | null;
  expiry_date: string | null;
  expired: boolean;
  quantity: string;
  locations: {
    location_id: number;
    location: string;
    warehouse_id: number;
    warehouse: string;
    quantity: string;
  }[];
}

export interface StockDetail {
  product: StockProduct;
  batches: StockBatch[];
}

export interface StockQuery {
  q?: string;
  warehouse_id?: number | null;
  page?: number;
}

/** What there is in the warehouses of a project. */
@Injectable({ providedIn: 'root' })
export class StockApi {
  private readonly api = inject(ApiClient);

  list(projectId: number, query: StockQuery = {}): Observable<StockPage> {
    return this.api.get<StockPage>(`projects/${projectId}/stock`, {
      q: query.q || undefined,
      warehouse_id: query.warehouse_id || undefined,
      page: query.page,
    });
  }

  detail(projectId: number, productId: number): Observable<StockDetail> {
    return this.api.get<StockDetail>(`projects/${projectId}/stock/products/${productId}`);
  }
}
