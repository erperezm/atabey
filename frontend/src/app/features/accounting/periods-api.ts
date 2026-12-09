import { Injectable, inject } from '@angular/core';
import { Observable } from 'rxjs';

import { ApiClient } from '../../core/http/api-client';

/** A month of the books declared closed (ATB-16.6). */
export interface ClosedMonth {
  /** `YYYY-MM`. */
  month: string;
  closed_at: string;
}

/** Closing and reopening months of the books. */
@Injectable({ providedIn: 'root' })
export class PeriodsApi {
  private readonly api = inject(ApiClient);

  list(projectId: number): Observable<{ data: ClosedMonth[] }> {
    return this.api.get<{ data: ClosedMonth[] }>(`projects/${projectId}/accounting-periods`);
  }

  close(projectId: number, month: string): Observable<ClosedMonth> {
    return this.api.post<ClosedMonth>(`projects/${projectId}/accounting-periods`, { month });
  }

  reopen(projectId: number, month: string): Observable<void> {
    return this.api.delete<void>(`projects/${projectId}/accounting-periods/${month}`);
  }
}
