import { Injectable, inject } from '@angular/core';
import { Observable } from 'rxjs';

import { ApiClient } from '../../core/http/api-client';
import { PaymentMethod } from '../receivables/customer-payments-api';

/** What can still come back from a sale, and what the customer owes on it (ATB-8.4). */
export interface Returnable {
  sale: {
    id: number;
    reference: string;
    sold_on: string;
    payment_type: 'cash' | 'credit';
    customer: { id: number; name: string } | null;
    voided: boolean;
    /** What the customer still owes on a credit sale; a return takes it down first. */
    owed: string;
  };
  lines: {
    sale_line_id: number;
    product: { id: number; code: string; name: string };
    packaging: { id: number; name: string } | null;
    unit_price: string;
    total: string;
    sold: string;
    returned: string;
    remaining: string;
  }[];
}

/** What the form sends. */
export interface CustomerReturnInput {
  returned_on: string;
  reason: string;
  refund_method: PaymentMethod | null;
  lines: { sale_line_id: number; quantity: number }[];
}

/** A recorded return. */
export interface CustomerReturn {
  id: number;
  reference: string;
  returned_on: string;
  reason: string;
  sale: { id: number; reference: string };
  total: string;
  balance_applied: string;
  refunded: string;
  refund_method: PaymentMethod | null;
}

/** Customer returns of a project. */
@Injectable({ providedIn: 'root' })
export class CustomerReturnsApi {
  private readonly api = inject(ApiClient);

  returnable(projectId: number, saleId: number): Observable<Returnable> {
    return this.api.get<Returnable>(`projects/${projectId}/sales/${saleId}/returnable`);
  }

  create(
    projectId: number,
    saleId: number,
    input: CustomerReturnInput,
  ): Observable<CustomerReturn> {
    return this.api.post<CustomerReturn>(`projects/${projectId}/sales/${saleId}/returns`, input);
  }
}
