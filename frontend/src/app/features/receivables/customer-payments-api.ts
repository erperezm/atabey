import { Injectable, inject } from '@angular/core';
import { Observable } from 'rxjs';

import { ApiClient } from '../../core/http/api-client';

export type PaymentMethod = 'cash' | 'transfer' | 'check' | 'card';
export const PAYMENT_METHODS: PaymentMethod[] = ['cash', 'transfer', 'check', 'card'];

/** A collection from a customer as the API answers it (ATB-11.2). Amounts are pesos as decimal strings. */
export interface CustomerPayment {
  id: number;
  /** `PAY-000012` */
  number: string;
  customer: { id: number; name: string } | null;
  paid_on: string;
  method: PaymentMethod;
  reference: string | null;
  amount: string;
  note: string | null;
  created_by: { id: number; name: string } | null;
  voided: { at: string | null; by: string | null; reason: string | null } | null;
  allocations: { sale_id: number; invoice: string; applied: string }[];
}

/** What the form sends: which invoices, and how much of each. */
export interface CustomerPaymentInput {
  customer_id: number;
  paid_on: string;
  method: PaymentMethod;
  reference: string | null;
  note: string | null;
  allocations: { sale_id: number; amount: string }[];
}

export interface CustomerPaymentQuery {
  customer_id?: number | null;
  voided?: boolean | null;
  page?: number;
}

export interface CustomerPaymentPage {
  data: CustomerPayment[];
  meta: { current_page: number; last_page: number; per_page: number; total: number };
}

/** Collections from the customers of a project. */
@Injectable({ providedIn: 'root' })
export class CustomerPaymentsApi {
  private readonly api = inject(ApiClient);

  list(projectId: number, query: CustomerPaymentQuery = {}): Observable<CustomerPaymentPage> {
    return this.api.get<CustomerPaymentPage>(`projects/${projectId}/customer-payments`, {
      customer_id: query.customer_id ?? undefined,
      voided: query.voided == null ? undefined : query.voided ? 1 : 0,
      page: query.page,
    });
  }

  get(projectId: number, id: number): Observable<CustomerPayment> {
    return this.api.get<CustomerPayment>(`projects/${projectId}/customer-payments/${id}`);
  }

  create(projectId: number, payment: CustomerPaymentInput): Observable<CustomerPayment> {
    return this.api.post<CustomerPayment>(`projects/${projectId}/customer-payments`, payment);
  }

  void(projectId: number, id: number, reason: string): Observable<CustomerPayment> {
    return this.api.post<CustomerPayment>(`projects/${projectId}/customer-payments/${id}/void`, {
      reason,
    });
  }

  remove(projectId: number, id: number): Observable<void> {
    return this.api.delete<void>(`projects/${projectId}/customer-payments/${id}`);
  }
}
