import { Injectable, inject } from '@angular/core';
import { Observable } from 'rxjs';

import { ApiClient } from '../../core/http/api-client';

/** A unit of measure of the project (ATB-3.2). */
export interface Unit {
  id: number;
  name: string;
  symbol: string;
}

/** The part of a unit the user types. */
export type UnitInput = Pick<Unit, 'name' | 'symbol'>;

/** Units of measure of a project. */
@Injectable({ providedIn: 'root' })
export class UnitsApi {
  private readonly api = inject(ApiClient);

  list(projectId: number): Observable<Unit[]> {
    return this.api.get<Unit[]>(`projects/${projectId}/units`);
  }

  create(projectId: number, unit: UnitInput): Observable<Unit> {
    return this.api.post<Unit>(`projects/${projectId}/units`, unit);
  }

  update(projectId: number, id: number, unit: UnitInput): Observable<Unit> {
    return this.api.patch<Unit>(`projects/${projectId}/units/${id}`, unit);
  }

  remove(projectId: number, id: number): Observable<void> {
    return this.api.delete<void>(`projects/${projectId}/units/${id}`);
  }
}
