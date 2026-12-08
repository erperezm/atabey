import { Injectable, inject } from '@angular/core';
import { Observable } from 'rxjs';

import { ApiClient } from '../../core/http/api-client';

export type ReceivableStatus = 'open' | 'paid' | 'voided';

/** A credit invoice and what the customer still owes on it (ATB-11.1). */
export interface Receivable {
  /** The id of the credit invoice (sale). */
  id: number;
  /** `INV-000012` */
  invoice: string;
  /** Empty for a walk-in customer, who cannot buy on credit. */
  customer: { id: number; name: string } | null;
  issued_on: string;
  due_date: string | null;
  /** Sales are in pesos. */
  total: string;
  amount_paid: string;
  balance: string;
  status: ReceivableStatus;
  overdue: boolean;
  days_overdue: number;
}

/** What the list can be searched and filtered by. */
export interface ReceivableQuery {
  q?: string;
  status?: ReceivableStatus | '';
  overdue?: boolean;
  customer_id?: number | null;
  per_page?: number;
  page?: number;
}

/** One page of receivables with the totals the pager needs. */
export interface ReceivablePage {
  data: Receivable[];
  meta: { current_page: number; last_page: number; per_page: number; total: number };
}

/** The credit invoices of a project: what its customers owe. */
@Injectable({ providedIn: 'root' })
export class ReceivablesApi {
  private readonly api = inject(ApiClient);

  list(projectId: number, query: ReceivableQuery = {}): Observable<ReceivablePage> {
    // Empty filters are left out so the address stays short and the server applies no filter.
    return this.api.get<ReceivablePage>(`projects/${projectId}/receivables`, {
      ...query,
      q: query.q || undefined,
      status: query.status || undefined,
      overdue: query.overdue ? 1 : undefined,
      customer_id: query.customer_id ?? undefined,
    });
  }

  /** Moves the due date (admins). */
  setDueDate(projectId: number, id: number, dueDate: string): Observable<Receivable> {
    return this.api.patch<Receivable>(`projects/${projectId}/receivables/${id}`, {
      due_date: dueDate,
    });
  }
}
