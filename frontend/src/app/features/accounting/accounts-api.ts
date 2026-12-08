import { Injectable, inject } from '@angular/core';
import { Observable } from 'rxjs';

import { ApiClient } from '../../core/http/api-client';

export type AccountType = 'asset' | 'liability' | 'equity' | 'income' | 'cost' | 'expense';

/** An account of the project's chart of accounts (ATB-16.1). */
export interface Account {
  id: number;
  code: string;
  /** The name accountants use (Spanish). */
  name: string;
  /** English label; null on accounts the admin added. */
  name_en: string | null;
  type: AccountType;
  parent_id: number | null;
  /** Part of the standard chart: it is switched off, never deleted. */
  is_system: boolean;
  active: boolean;
}

/** What the admin enters to add an account. */
export interface NewAccount {
  code: string;
  name: string;
  name_en: string | null;
  parent_id: number | null;
}

/** What the admin may change in an existing account. */
export interface AccountChanges {
  name: string;
  name_en: string | null;
  active: boolean;
}

/** The chart of accounts of a project. */
@Injectable({ providedIn: 'root' })
export class AccountsApi {
  private readonly api = inject(ApiClient);

  list(projectId: number): Observable<Account[]> {
    return this.api.get<Account[]>(`projects/${projectId}/accounts`);
  }

  create(projectId: number, account: NewAccount): Observable<Account> {
    return this.api.post<Account>(`projects/${projectId}/accounts`, account);
  }

  update(projectId: number, id: number, changes: AccountChanges): Observable<Account> {
    return this.api.patch<Account>(`projects/${projectId}/accounts/${id}`, changes);
  }

  remove(projectId: number, id: number): Observable<void> {
    return this.api.delete<void>(`projects/${projectId}/accounts/${id}`);
  }
}
