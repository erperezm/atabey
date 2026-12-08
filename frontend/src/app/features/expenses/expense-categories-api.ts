import { Injectable, inject } from '@angular/core';
import { Observable } from 'rxjs';

import { ApiClient } from '../../core/http/api-client';

/** A kind of general expense of the project (ATB-5.8). */
export interface ExpenseCategory {
  id: number;
  name: string;
}

/** Expense categories of a project. */
@Injectable({ providedIn: 'root' })
export class ExpenseCategoriesApi {
  private readonly api = inject(ApiClient);

  list(projectId: number): Observable<ExpenseCategory[]> {
    return this.api.get<ExpenseCategory[]>(`projects/${projectId}/expense-categories`);
  }

  create(projectId: number, name: string): Observable<ExpenseCategory> {
    return this.api.post<ExpenseCategory>(`projects/${projectId}/expense-categories`, { name });
  }

  rename(projectId: number, id: number, name: string): Observable<ExpenseCategory> {
    return this.api.patch<ExpenseCategory>(`projects/${projectId}/expense-categories/${id}`, {
      name,
    });
  }

  remove(projectId: number, id: number): Observable<void> {
    return this.api.delete<void>(`projects/${projectId}/expense-categories/${id}`);
  }
}
