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

  /** What is owed grouped by days overdue, as of a day (today when left out). */
  aging(projectId: number, asOf?: string): Observable<Aging> {
    return this.api.get<Aging>(`projects/${projectId}/payables/aging`, {
      as_of: asOf || undefined,
    });
  }

  /** A supplier's statement over a date range (all of its history when left out). */
  statement(
    projectId: number,
    supplierId: number,
    from?: string,
    to?: string,
  ): Observable<SupplierStatement> {
    return this.api.get<SupplierStatement>(
      `projects/${projectId}/suppliers/${supplierId}/statement`,
      {
        from: from || undefined,
        to: to || undefined,
      },
    );
  }

  /** Moves the due date (admins). */
  setDueDate(projectId: number, id: number, dueDate: string): Observable<Payable> {
    return this.api.patch<Payable>(`projects/${projectId}/payables/${id}`, { due_date: dueDate });
  }
}

/** One row of the aging: what a supplier is owed in a currency, by days past the due date. */
export interface AgingRow {
  supplier: { id: number; name: string } | null;
  currency: 'DOP' | 'USD';
  current: string;
  d1_30: string;
  d31_60: string;
  d61_90: string;
  d90_plus: string;
  total: string;
}

export interface Aging {
  as_of: string;
  rows: AgingRow[];
  totals: AgingRow[];
}

/** A supplier's invoices and payments over a date range, with a running balance per currency. */
export interface SupplierStatement {
  supplier: { id: number; name: string; document_number: string };
  from: string | null;
  to: string | null;
  currencies: {
    currency: 'DOP' | 'USD';
    opening: string;
    invoiced: string;
    paid: string;
    closing: string;
  }[];
  lines: {
    date: string;
    type: 'invoice' | 'payment';
    document: string | null;
    reference: string | null;
    currency: 'DOP' | 'USD';
    charge: string;
    payment: string;
    balance: string;
  }[];
}
