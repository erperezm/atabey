import { Injectable, inject } from '@angular/core';
import { Observable } from 'rxjs';

import { ApiClient } from '../../core/http/api-client';

/** One line of an entry: an account with a debit or a credit (ATB-16.4). */
export interface JournalLine {
  account: { id: number; code: string; name: string };
  debit: string;
  credit: string;
}

/** A manual entry of the books, with whether it was undone. */
export interface ManualEntry {
  id: number;
  entry_date: string;
  description: string;
  reversed: boolean;
  lines: JournalLine[];
}

/** What the admin types for a manual entry: each line has a debit or a credit. */
export interface NewManualEntry {
  entry_date: string;
  description: string;
  lines: { account_id: number; debit?: string; credit?: string }[];
}

/** Manual entries of the books. */
@Injectable({ providedIn: 'root' })
export class JournalApi {
  private readonly api = inject(ApiClient);

  list(projectId: number): Observable<{ data: ManualEntry[] }> {
    return this.api.get<{ data: ManualEntry[] }>(`projects/${projectId}/journal-entries`);
  }

  create(projectId: number, entry: NewManualEntry): Observable<ManualEntry> {
    return this.api.post<ManualEntry>(`projects/${projectId}/journal-entries`, entry);
  }

  reverse(projectId: number, entryId: number): Observable<ManualEntry> {
    return this.api.post<ManualEntry>(`projects/${projectId}/journal-entries/${entryId}/reverse`);
  }
}
