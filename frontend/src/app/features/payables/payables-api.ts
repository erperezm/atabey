import { Injectable, inject } from '@angular/core';
import { Observable } from 'rxjs';

import { ApiClient } from '../../core/http/api-client';

export type PayableStatus = 'open' | 'paid' | 'voided';

/** What the business owes a supplier for one credit purchase or expense (ATB-10.1). */
export interface Payable {
  id: number;
  /** The document the debt comes from; `number` is null only for a document without one. */
  source: {
    type: 'purchase' | 'expense';
    id: number;
    number: string | null;
    supplier_invoice: string | null;
  };
  supplier: { id: number; name: string };
  issued_on: string;
  due_date: string;
  /** The debt stays in the currency of the invoice. */
  currency: 'DOP' | 'USD';
  amount: string;
  amount_paid: string;
  balance: string;
  status: PayableStatus;
  overdue: boolean;
  days_overdue: number;
}

/** What the list can be searched and filtered by. */
export interface PayableQuery {
  q?: string;
  status?: PayableStatus | '';
  overdue?: boolean;
  supplier_id?: number | null;
  per_page?: number;
  page?: number;
}

/** One page of payables with the totals the pager needs. */
export interface PayablePage {
  data: Payable[];
  meta: { current_page: number; last_page: number; per_page: number; total: number };
}

/** The debts of a project to its suppliers. */
@Injectable({ providedIn: 'root' })
export class PayablesApi {
  private readonly api = inject(ApiClient);

  list(projectId: number, query: PayableQuery = {}): Observable<PayablePage> {
    // Empty filters are left out so the address stays short and the server applies no filter.
    return this.api.get<PayablePage>(`projects/${projectId}/payables`, {
      ...query,
      q: query.q || undefined,
      status: query.status || undefined,
      overdue: query.overdue ? 1 : undefined,
      supplier_id: query.supplier_id ?? undefined,
    });
  }

  /** Moves the due date (admins). */
  setDueDate(projectId: number, id: number, dueDate: string): Observable<Payable> {
    return this.api.patch<Payable>(`projects/${projectId}/payables/${id}`, { due_date: dueDate });
  }
}
