import { Injectable, inject } from '@angular/core';
import { Observable } from 'rxjs';

import { ApiClient } from '../../core/http/api-client';
import { PaymentMethod } from '../receivables/customer-payments-api';

/** One line to price or to process: a product, maybe a packaging, and how much. */
export interface SaleLineInput {
  product_id: number;
  packaging_id: number | null;
  quantity: string;
}

/** What processing a sale sends (ATB-13.6). */
export interface SaleInput {
  /** Makes a retry after a lost answer safe: the same key never makes a second invoice. */
  idempotency_key: string;
  customer_id: number | null;
  payment_type: 'cash' | 'credit';
  payment_method?: PaymentMethod;
  lines: SaleLineInput[];
}

/** What the sale would come to, line by line (ATB-13.5). Pesos as decimal strings. */
export interface SalePreview {
  lines: { unit_price: string; discount: string; net: string; itbis: string; total: string }[];
  subtotal: string;
  discount_total: string;
  itbis_total: string;
  total: string;
}

/** The processed invoice, as much of it as the screen shows. */
export interface Sale {
  id: number;
  number: number;
  /** `INV-000012` */
  reference: string;
  total: string;
  warnings?: string[];
}

/** One line of a processed invoice (ATB-13.7). */
export interface SaleDetailLine {
  id: number;
  product: { id: number; code: string; name: string };
  packaging: { id: number; name: string } | null;
  quantity: string;
  unit_price: string;
  discount_percent: string;
  itbis_rate: string;
  discount_amount: string;
  net_amount: string;
  itbis_amount: string;
  total: string;
}

/** A processed invoice with what a printed copy shows. */
export interface SaleDetail extends Sale {
  sold_on: string;
  payment_type: 'cash' | 'credit';
  due_date: string | null;
  customer: { id: number; name: string } | null;
  customer_document: string | null;
  seller: { id: number; name: string };
  issuer: { name: string; tax_id: string | null; address: string | null };
  voided: { at: string | null; by: string | null; reason: string | null } | null;
  subtotal: string;
  discount_total: string;
  itbis_total: string;
  lines: SaleDetailLine[];
}

/** Invoices of goods sold. */
@Injectable({ providedIn: 'root' })
export class SalesApi {
  private readonly api = inject(ApiClient);

  /** Prices the lines without saving anything. */
  preview(projectId: number, lines: SaleLineInput[]): Observable<SalePreview> {
    return this.api.post<SalePreview>(`projects/${projectId}/sales/preview`, { lines });
  }

  /** Processes the sale at once: stock, cost, profit and, for cash, the payment. */
  create(projectId: number, sale: SaleInput): Observable<Sale> {
    return this.api.post<Sale>(`projects/${projectId}/sales`, sale);
  }

  /** A processed invoice, with its lines. */
  get(projectId: number, id: number): Observable<SaleDetail> {
    return this.api.get<SaleDetail>(`projects/${projectId}/sales/${id}`);
  }
}
