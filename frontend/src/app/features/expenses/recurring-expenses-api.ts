import { Injectable, inject } from '@angular/core';
import { Observable } from 'rxjs';

import { ApiClient } from '../../core/http/api-client';
import { PaymentTerms } from './expenses-api';

/** A monthly expense that becomes a draft by itself (ATB-5.9). */
export interface RecurringExpense {
  id: number;
  category: { id: number; name: string };
  description: string;
  supplier: { id: number; name: string } | null;
  type_606: string | null;
  payment_terms: PaymentTerms;
  currency: 'DOP' | 'USD';
  amount: string;
  /** 1 to 28. */
  day_of_month: number;
  active: boolean;
  /** `YYYY-MM` of the last draft it made. */
  last_generated_month: string | null;
}

/** What the form sends. */
export interface RecurringExpenseInput {
  expense_category_id: number;
  description: string;
  amount: number;
  currency: 'DOP' | 'USD';
  payment_terms: PaymentTerms;
  supplier_id: number | null;
  type_606: string | null;
  day_of_month: number;
  active: boolean;
}

/** The monthly expenses of a project. */
@Injectable({ providedIn: 'root' })
export class RecurringExpensesApi {
  private readonly api = inject(ApiClient);

  list(projectId: number): Observable<{ data: RecurringExpense[] }> {
    return this.api.get<{ data: RecurringExpense[] }>(`projects/${projectId}/recurring-expenses`);
  }

  create(projectId: number, input: RecurringExpenseInput): Observable<RecurringExpense> {
    return this.api.post<RecurringExpense>(`projects/${projectId}/recurring-expenses`, input);
  }

  update(
    projectId: number,
    id: number,
    input: RecurringExpenseInput,
  ): Observable<RecurringExpense> {
    return this.api.patch<RecurringExpense>(
      `projects/${projectId}/recurring-expenses/${id}`,
      input,
    );
  }

  remove(projectId: number, id: number): Observable<void> {
    return this.api.delete<void>(`projects/${projectId}/recurring-expenses/${id}`);
  }
}
