import { Injectable, inject } from '@angular/core';
import { Observable } from 'rxjs';

import { ApiClient } from '../../core/http/api-client';

export type PurchaseStatus = 'draft' | 'confirmed' | 'voided';
export type PurchaseKind = 'batch' | 'container';
export type PaymentTerms = 'cash' | 'credit';
/** How the expenses are shared among the lines (ATB-5.4). */
export type ProrationMethod = 'quantity' | 'value' | 'weight' | 'manual';

/** One line of a purchase as the API answers it (ATB-5.1). Amounts arrive as decimal strings. */
export interface PurchaseLine {
  id: number;
  product: { id: number; code: string; name: string; unit: string };
  /** Null when the line is counted in base units. */
  packaging: { id: number; name: string; factor: string } | null;
  quantity: string;
  /** What the supplier's invoice says, to compare with what arrived. */
  expected_quantity: string | null;
  unit_cost: string;
  line_total: string;
  /** The line in pesos, at the rate of the document. */
  line_total_dop: string;
  batch_number: string | null;
  expiry_date: string | null;
  location: { id: number; name: string };
  warehouse: { id: number; name: string };
  /** Typed share of the expenses, for the manual method. */
  proration_percent: string | null;
  /** Units in the base unit of the product (packages times their factor). */
  base_quantity: string;
  /** Percent of the expenses this line takes. */
  share: string;
  /** Its part of the expenses, in pesos. */
  allocated_dop: string;
  /** Cost of one base unit before and after the expenses, in pesos. */
  original_unit_cost_dop: string;
  final_unit_cost_dop: string;
  /** Set when the purchase is confirmed: price and profit percent the project suggests, per base unit. */
  suggested_price: string | null;
  expected_margin: string | null;
  batch_id: number | null;
}

/** A cost that comes with a purchase, such as freight (ATB-5.3). */
export interface PurchaseExpense {
  id: number;
  category: { id: number; name: string };
  description: string;
  supplier: { id: number; name: string } | null;
  currency: 'DOP' | 'USD';
  exchange_rate: string;
  amount: string;
  amount_dop: string;
}

/** A purchase as the API answers it. The list leaves out the lines and expenses. */
export interface Purchase {
  id: number;
  /** `PUR-000012`; null while it is a draft. */
  number: string | null;
  status: PurchaseStatus;
  purchase_date: string;
  supplier: { id: number; name: string };
  supplier_invoice: string | null;
  kind: PurchaseKind;
  payment_terms: PaymentTerms;
  due_date: string | null;
  origin: string | null;
  currency: 'DOP' | 'USD';
  exchange_rate: string;
  /** An admin set the rate of this document by hand. */
  rate_overridden: boolean;
  proration_method: ProrationMethod;
  line_count: number;
  total: string;
  total_dop: string;
  created_by: { id: number; name: string } | null;
  /** Set when it was voided (ATB-9.1). */
  voided: { at: string | null; by: string | null; reason: string | null } | null;
  /** Set when an admin corrected it (ATB-9.5): the last correction. */
  corrected: { at: string | null; by: string | null; reason: string | null } | null;
  confirmed_at: string | null;
  /** Whether the person asking may change it. */
  editable: boolean;
  /** What the expenses add up to, in pesos. */
  expenses_total_dop: string;
  lines?: PurchaseLine[];
  expenses?: PurchaseExpense[];
}

/** What the form sends for each line; with an `id` the line already on the draft is kept. */
export interface PurchaseLineInput {
  id?: number;
  product_id: number;
  packaging_id: number | null;
  quantity: number;
  expected_quantity?: number | null;
  unit_cost: number;
  batch_number: string | null;
  expiry_date: string | null;
  location_id: number;
  proration_percent?: number | null;
}

/** What the form sends for each expense; with an `id` the one already on the draft is kept. */
export interface PurchaseExpenseInput {
  id?: number;
  expense_category_id: number;
  description: string;
  supplier_id: number | null;
  currency: 'DOP' | 'USD';
  amount: number;
}

/** What the form sends. */
export interface PurchaseInput {
  purchase_date: string;
  supplier_id: number;
  supplier_invoice: string | null;
  kind: PurchaseKind;
  payment_terms: PaymentTerms;
  origin: string | null;
  currency: 'DOP' | 'USD';
  /** Empty means the default of the project. */
  proration_method?: ProrationMethod | null;
  /** Only an admin may send it; empty means the rate of the day. */
  exchange_rate?: number | null;
  lines: PurchaseLineInput[];
  expenses: PurchaseExpenseInput[];
}

/** What the list can be searched and filtered by. */
export interface PurchaseQuery {
  q?: string;
  status?: PurchaseStatus | '';
  supplier_id?: number | null;
  from?: string;
  to?: string;
  page?: number;
}

/** One page of purchases with the totals the pager needs. */
export interface PurchasePage {
  data: Purchase[];
  meta: { current_page: number; last_page: number; per_page: number; total: number };
}

/** Purchases of a project. */
@Injectable({ providedIn: 'root' })
export class PurchasesApi {
  private readonly api = inject(ApiClient);

  list(projectId: number, query: PurchaseQuery = {}): Observable<PurchasePage> {
    // Empty filters are left out so the address stays short and the server applies no filter.
    return this.api.get<PurchasePage>(`projects/${projectId}/purchases`, {
      ...query,
      q: query.q || undefined,
      status: query.status || undefined,
      supplier_id: query.supplier_id ?? undefined,
      from: query.from || undefined,
      to: query.to || undefined,
    });
  }

  get(projectId: number, id: number): Observable<Purchase> {
    return this.api.get<Purchase>(`projects/${projectId}/purchases/${id}`);
  }

  create(projectId: number, purchase: PurchaseInput): Observable<Purchase> {
    return this.api.post<Purchase>(`projects/${projectId}/purchases`, purchase);
  }

  update(projectId: number, id: number, purchase: PurchaseInput): Observable<Purchase> {
    return this.api.put<Purchase>(`projects/${projectId}/purchases/${id}`, purchase);
  }

  /** Voids a confirmed purchase with a reason; its goods leave the stock again. */
  void(projectId: number, id: number, reason: string): Observable<Purchase> {
    return this.api.post<Purchase>(`projects/${projectId}/purchases/${id}/void`, { reason });
  }

  /** Corrects a confirmed purchase as an admin: the goods are received again with the new data. */
  correct(
    projectId: number,
    id: number,
    purchase: PurchaseInput,
    reason: string,
  ): Observable<Purchase> {
    return this.api.put<Purchase>(`projects/${projectId}/purchases/${id}/correct`, {
      ...purchase,
      reason,
    });
  }

  /** Confirms the saved draft: the goods enter inventory. */
  confirm(projectId: number, id: number): Observable<Purchase> {
    return this.api.post<Purchase>(`projects/${projectId}/purchases/${id}/confirm`, {});
  }

  remove(projectId: number, id: number): Observable<void> {
    return this.api.delete<void>(`projects/${projectId}/purchases/${id}`);
  }
}
