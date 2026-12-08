import { Injectable, inject } from '@angular/core';
import { Observable } from 'rxjs';

import { ApiClient } from '../../core/http/api-client';

export type PaymentMethod = 'cash' | 'transfer' | 'check' | 'card';
export const PAYMENT_METHODS: PaymentMethod[] = ['transfer', 'cash', 'check', 'card'];

/** A payment to a supplier as the API answers it (ATB-10.2). Amounts arrive as decimal strings. */
export interface SupplierPayment {
  id: number;
  /** `SPY-000012` */
  number: string;
  supplier: { id: number; name: string };
  paid_on: string;
  method: PaymentMethod;
  reference: string | null;
  currency: 'DOP' | 'USD';
  /** Pesos per dollar of the payment day; 1 when no dollars are involved. */
  exchange_rate: string;
  amount: string;
  amount_dop: string;
  note: string | null;
  created_by: { id: number; name: string } | null;
  voided: { at: string | null; by: string | null; reason: string | null } | null;
  allocations: {
    payable_id: number;
    document: string | null;
    currency: 'DOP' | 'USD';
    applied: string;
    paid: string;
    /** In pesos; positive is a loss. */
    exchange_difference: string;
  }[];
}

/** What the form sends: which debts, and how much of each in the currency of the debt. */
export interface SupplierPaymentInput {
  supplier_id: number;
  paid_on: string;
  method: PaymentMethod;
  reference: string | null;
  currency: 'DOP' | 'USD';
  note: string | null;
  allocations: { payable_id: number; amount: string }[];
}

export interface SupplierPaymentQuery {
  supplier_id?: number | null;
  voided?: boolean | null;
  page?: number;
}

export interface SupplierPaymentPage {
  data: SupplierPayment[];
  meta: { current_page: number; last_page: number; per_page: number; total: number };
}

/** Payments to the suppliers of a project. */
@Injectable({ providedIn: 'root' })
export class SupplierPaymentsApi {
  private readonly api = inject(ApiClient);

  list(projectId: number, query: SupplierPaymentQuery = {}): Observable<SupplierPaymentPage> {
    return this.api.get<SupplierPaymentPage>(`projects/${projectId}/supplier-payments`, {
      supplier_id: query.supplier_id ?? undefined,
      voided: query.voided == null ? undefined : query.voided ? 1 : 0,
      page: query.page,
    });
  }

  create(projectId: number, payment: SupplierPaymentInput): Observable<SupplierPayment> {
    return this.api.post<SupplierPayment>(`projects/${projectId}/supplier-payments`, payment);
  }

  void(projectId: number, id: number, reason: string): Observable<SupplierPayment> {
    return this.api.post<SupplierPayment>(`projects/${projectId}/supplier-payments/${id}/void`, {
      reason,
    });
  }

  remove(projectId: number, id: number): Observable<void> {
    return this.api.delete<void>(`projects/${projectId}/supplier-payments/${id}`);
  }
}
