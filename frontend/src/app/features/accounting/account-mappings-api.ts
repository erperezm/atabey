import { Injectable, inject } from '@angular/core';
import { Observable } from 'rxjs';

import { ApiClient } from '../../core/http/api-client';
import { AccountType } from './accounts-api';

/** The part of the books a job belongs to, for grouping on the screen. */
export type MappingOperation = 'money' | 'sales' | 'purchases' | 'stock' | 'expenses' | 'other';

/** One job of the books and the account that does it (ATB-16.2). */
export interface AccountMapping {
  role: string;
  operation: MappingOperation;
  /** The kind of account the job accepts. */
  type: AccountType;
  account_id: number | null;
}

/** Which account does each job of the books in a project. */
@Injectable({ providedIn: 'root' })
export class AccountMappingsApi {
  private readonly api = inject(ApiClient);

  list(projectId: number): Observable<AccountMapping[]> {
    return this.api.get<AccountMapping[]>(`projects/${projectId}/account-mappings`);
  }

  set(projectId: number, role: string, accountId: number): Observable<AccountMapping> {
    return this.api.put<AccountMapping>(`projects/${projectId}/account-mappings/${role}`, {
      account_id: accountId,
    });
  }
}
