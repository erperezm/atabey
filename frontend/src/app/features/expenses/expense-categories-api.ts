import { Injectable, inject } from '@angular/core';
import { Observable } from 'rxjs';

import { ApiClient } from '../../core/http/api-client';

/** A kind of general expense of the project (ATB-5.8). */
export interface ExpenseCategory {
  id: number;
  name: string;
  /** The expense account it posts to; null means general expenses (ATB-16.3). */
  account_id?: number | null;
}

/** Expense categories of a project. */
@Injectable({ providedIn: 'root' })
export class ExpenseCategoriesApi {
  private readonly api = inject(ApiClient);

  list(projectId: number): Observable<ExpenseCategory[]> {
    return this.api.get<ExpenseCategory[]>(`projects/${projectId}/expense-categories`);
  }

  /** `accountId` is sent only by those who may choose accounts (the admin); undefined leaves it out. */
  create(projectId: number, name: string, accountId?: number | null): Observable<ExpenseCategory> {
    return this.api.post<ExpenseCategory>(`projects/${projectId}/expense-categories`, {
      name,
      ...(accountId === undefined ? {} : { account_id: accountId }),
    });
  }

  rename(
    projectId: number,
    id: number,
    name: string,
    accountId?: number | null,
  ): Observable<ExpenseCategory> {
    return this.api.patch<ExpenseCategory>(`projects/${projectId}/expense-categories/${id}`, {
      name,
      ...(accountId === undefined ? {} : { account_id: accountId }),
    });
  }

  remove(projectId: number, id: number): Observable<void> {
    return this.api.delete<void>(`projects/${projectId}/expense-categories/${id}`);
  }
}
