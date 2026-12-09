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
  /** On its way between warehouses, in no location yet. */
  in_transit: string;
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

export type TransferStatus = 'completed' | 'in_transit' | 'received' | 'cancelled' | 'voided';

/** A batch moved between two locations (ATB-7.3) or between warehouses with a stop in transit (ATB-7.8). */
export interface StockTransfer {
  id: number;
  created_at: string;
  product: { id: number; code: string; name: string };
  batch: { id: number; batch_number: string | null; expiry_date: string | null };
  from: { id: number; name: string; warehouse: string };
  status: TransferStatus;
  /** Empty while in transit: the place is chosen when the goods are received. */
  to: { id: number; name: string; warehouse: string } | null;
  to_warehouse: { id: number; name: string } | null;
  received_at: string | null;
  received_by: { id: number; name: string } | null;
  quantity: string;
  note: string | null;
  /** Set when it was voided (ATB-9.1): the goods went back where they came from. */
  voided: { at: string | null; by: string | null; reason: string | null } | null;
  created_by: { id: number; name: string } | null;
}

export interface StockTransferInput {
  batch_id: number;
  from_location_id: number;
  to_location_id: number;
  quantity: number;
  note: string | null;
}

/** Sending a batch to another warehouse, to be received there. */
export interface StockShipmentInput {
  batch_id: number;
  from_location_id: number;
  to_warehouse_id: number;
  quantity: number;
  note: string | null;
}

export interface StockTransferPage {
  data: StockTransfer[];
  meta: { current_page: number; last_page: number; per_page: number; total: number };
}

/** A batch with stock that is expired or about to be (ATB-7.5). */
export interface ExpiryRow {
  batch: { id: number; batch_number: string | null; expiry_date: string };
  product: { id: number; code: string; name: string; unit: string };
  status: 'expired' | 'expiring';
  /** Whole days until it expires; negative once it has. */
  days_left: number;
  quantity: string;
  locations: {
    location_id: number;
    location: string;
    warehouse_id: number;
    warehouse: string;
    quantity: string;
  }[];
}

export interface ExpiryList {
  warning_days: number;
  expired_count: number;
  expiring_count: number;
  data: ExpiryRow[];
}

/** One batch in one location of a count sheet: what the system holds there (ATB-7.6). */
export interface CountSheetRow {
  batch: { id: number; batch_number: string | null; expiry_date: string | null };
  product: { id: number; code: string; name: string; unit: string };
  location: { id: number; name: string };
  system: string;
}

export interface CountSheet {
  warehouse: { id: number; name: string };
  data: CountSheetRow[];
}

/** A count that was applied: what the system had, what was found, and what the gap cost. */
export interface StockCount {
  id: number;
  created_at: string;
  warehouse: { id: number; name: string };
  reason: string;
  created_by: string | null;
  lines: {
    batch: { id: number; batch_number: string | null };
    product: { id: number; code: string; name: string };
    location: { id: number; name: string };
    system: string;
    counted: string;
    difference: string;
    difference_cost: string;
  }[];
}

export interface StockCountInput {
  warehouse_id: number;
  reason: string;
  lines: { batch_id: number; location_id: number; counted: number }[];
}

export interface StockCountList {
  data: StockCount[];
  meta: { current_page: number; last_page: number; per_page: number; total: number };
}

/** One movement of a product with the balance after it (ATB-7.7). */
export interface KardexRow {
  id: number;
  created_at: string;
  type:
    | 'receipt'
    | 'issue'
    | 'transfer_in'
    | 'transfer_out'
    | 'shrinkage'
    | 'adjustment'
    | 'reversal'
    | 'customer_return';
  /** Signed, in the base unit. */
  quantity: string;
  balance: string;
  batch: { id: number; batch_number: string | null };
  location: { id: number; name: string; warehouse: string };
  note: string | null;
  created_by: string | null;
}

export interface Kardex {
  product: { id: number; code: string; name: string };
  data: KardexRow[];
  meta: { current_page: number; last_page: number; per_page: number; total: number };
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

  expiry(projectId: number, warehouseId?: number | null): Observable<ExpiryList> {
    return this.api.get<ExpiryList>(`projects/${projectId}/stock/expiry`, {
      warehouse_id: warehouseId || undefined,
    });
  }

  countSheet(projectId: number, warehouseId: number): Observable<CountSheet> {
    return this.api.get<CountSheet>(`projects/${projectId}/stock/counts/sheet`, {
      warehouse_id: warehouseId,
    });
  }

  counts(projectId: number, page = 1): Observable<StockCountList> {
    return this.api.get<StockCountList>(`projects/${projectId}/stock/counts`, { page });
  }

  applyCount(projectId: number, input: StockCountInput): Observable<StockCount> {
    return this.api.post<StockCount>(`projects/${projectId}/stock/counts`, input);
  }

  kardex(
    projectId: number,
    productId: number,
    page = 1,
    warehouseId?: number | null,
  ): Observable<Kardex> {
    return this.api.get<Kardex>(`projects/${projectId}/stock/products/${productId}/kardex`, {
      page,
      warehouse_id: warehouseId || undefined,
    });
  }

  transfers(projectId: number, page = 1, status?: TransferStatus): Observable<StockTransferPage> {
    return this.api.get<StockTransferPage>(`projects/${projectId}/stock/transfers`, {
      page,
      status,
    });
  }

  ship(projectId: number, input: StockShipmentInput): Observable<StockTransfer> {
    return this.api.post<StockTransfer>(`projects/${projectId}/stock/shipments`, input);
  }

  /** Receives goods in transit; no location means the general one of the destination warehouse. */
  receive(projectId: number, id: number, locationId: number | null): Observable<StockTransfer> {
    return this.api.post<StockTransfer>(`projects/${projectId}/stock/transfers/${id}/receive`, {
      location_id: locationId,
    });
  }

  /** Voids a transfer that was made or received: the goods return to where they left. */
  voidTransfer(projectId: number, id: number, reason: string): Observable<StockTransfer> {
    return this.api.post<StockTransfer>(`projects/${projectId}/stock/transfers/${id}/void`, {
      reason,
    });
  }

  /** Deletes a voided transfer after review. */
  removeTransfer(projectId: number, id: number): Observable<void> {
    return this.api.delete<void>(`projects/${projectId}/stock/transfers/${id}`);
  }

  /** Calls goods in transit back to the origin warehouse. */
  cancel(projectId: number, id: number, locationId: number | null): Observable<StockTransfer> {
    return this.api.post<StockTransfer>(`projects/${projectId}/stock/transfers/${id}/cancel`, {
      location_id: locationId,
    });
  }

  transfer(projectId: number, input: StockTransferInput): Observable<StockTransfer> {
    return this.api.post<StockTransfer>(`projects/${projectId}/stock/transfers`, input);
  }
}
