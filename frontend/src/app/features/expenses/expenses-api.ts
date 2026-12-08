import { Injectable, inject } from '@angular/core';
import { Observable } from 'rxjs';

import { ApiClient } from '../../core/http/api-client';

export type ExpenseStatus = 'draft' | 'confirmed' | 'voided';
export type PaymentTerms = 'cash' | 'credit';

/** A general expense as the API answers it (ATB-5.8). Amounts arrive as decimal strings. */
export interface Expense {
  id: number;
  /** `EXP-000012`; null while it is a draft. */
  number: string | null;
  status: ExpenseStatus;
  expense_date: string;
  category: { id: number; name: string };
  description: string;
  supplier: { id: number; name: string } | null;
  receipt_number: string | null;
  /** DGII 606 expense type, "01" to "11". */
  type_606: string | null;
  payment_terms: PaymentTerms;
  due_date: string | null;
  currency: 'DOP' | 'USD';
  exchange_rate: string;
  amount: string;
  amount_dop: string;
  created_by: { id: number; name: string } | null;
  /** Set when it was voided (ATB-9.1). */
  voided: { at: string | null; by: string | null; reason: string | null } | null;
  confirmed_at: string | null;
  /** Whether the person asking may change and confirm it. */
  editable: boolean;
}

/** What the form sends. */
export interface ExpenseInput {
  expense_date: string;
  expense_category_id: number;
  description: string;
  amount: number;
  currency: 'DOP' | 'USD';
  payment_terms: PaymentTerms;
  supplier_id: number | null;
  receipt_number: string | null;
  type_606: string | null;
}

/** What the list can be searched and filtered by. */
export interface ExpenseQuery {
  q?: string;
  status?: ExpenseStatus | '';
  category_id?: number | null;
  from?: string;
  to?: string;
  page?: number;
}

/** One page of expenses with the totals the pager needs. */
export interface ExpensePage {
  data: Expense[];
  meta: { current_page: number; last_page: number; per_page: number; total: number };
}

/** The DGII 606 expense types, as the form offers them. */
export const TYPES_606 = ['01', '02', '03', '04', '05', '06', '07', '08', '09', '10', '11'];

/** General expenses of a project. */
@Injectable({ providedIn: 'root' })
export class ExpensesApi {
  private readonly api = inject(ApiClient);

  list(projectId: number, query: ExpenseQuery = {}): Observable<ExpensePage> {
    // Empty filters are left out so the address stays short and the server applies no filter.
    return this.api.get<ExpensePage>(`projects/${projectId}/expenses`, {
      ...query,
      q: query.q || undefined,
      status: query.status || undefined,
      category_id: query.category_id ?? undefined,
      from: query.from || undefined,
      to: query.to || undefined,
    });
  }

  get(projectId: number, id: number): Observable<Expense> {
    return this.api.get<Expense>(`projects/${projectId}/expenses/${id}`);
  }

  create(projectId: number, expense: ExpenseInput): Observable<Expense> {
    return this.api.post<Expense>(`projects/${projectId}/expenses`, expense);
  }

  update(projectId: number, id: number, expense: ExpenseInput): Observable<Expense> {
    return this.api.patch<Expense>(`projects/${projectId}/expenses/${id}`, expense);
  }

  /** Voids a confirmed expense with a reason. */
  void(projectId: number, id: number, reason: string): Observable<Expense> {
    return this.api.post<Expense>(`projects/${projectId}/expenses/${id}/void`, { reason });
  }

  confirm(projectId: number, id: number): Observable<Expense> {
    return this.api.post<Expense>(`projects/${projectId}/expenses/${id}/confirm`, {});
  }

  remove(projectId: number, id: number): Observable<void> {
    return this.api.delete<void>(`projects/${projectId}/expenses/${id}`);
  }
}
