import { Injectable, inject } from '@angular/core';
import { Observable } from 'rxjs';

import { ApiClient } from '../../core/http/api-client';

/** A reason for losing goods (ATB-7.4). */
export interface ShrinkageReason {
  id: number;
  name: string;
}

/** Shrinkage reasons of a project. */
@Injectable({ providedIn: 'root' })
export class ShrinkageReasonsApi {
  private readonly api = inject(ApiClient);

  list(projectId: number): Observable<ShrinkageReason[]> {
    return this.api.get<ShrinkageReason[]>(`projects/${projectId}/shrinkage-reasons`);
  }

  create(projectId: number, name: string): Observable<ShrinkageReason> {
    return this.api.post<ShrinkageReason>(`projects/${projectId}/shrinkage-reasons`, { name });
  }

  rename(projectId: number, id: number, name: string): Observable<ShrinkageReason> {
    return this.api.patch<ShrinkageReason>(`projects/${projectId}/shrinkage-reasons/${id}`, {
      name,
    });
  }

  remove(projectId: number, id: number): Observable<void> {
    return this.api.delete<void>(`projects/${projectId}/shrinkage-reasons/${id}`);
  }
}
