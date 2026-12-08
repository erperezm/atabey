import { Injectable, inject } from '@angular/core';
import { Observable } from 'rxjs';

import { ApiClient } from '../../core/http/api-client';

/** A warehouse of the project, with locations of its own (ATB-7.1). */
export interface Warehouse {
  id: number;
  name: string;
  description: string | null;
  /** The main warehouse every project has: it can be renamed, never deleted or switched off. */
  is_default: boolean;
  active: boolean;
  /** The warehouse the signed-in member works in by default. */
  is_mine: boolean;
}

/** What the form sends. */
export interface WarehouseInput {
  name: string;
  description: string | null;
  active?: boolean;
}

/** Warehouses of a project. */
@Injectable({ providedIn: 'root' })
export class WarehousesApi {
  private readonly api = inject(ApiClient);

  list(projectId: number): Observable<Warehouse[]> {
    return this.api.get<Warehouse[]>(`projects/${projectId}/warehouses`);
  }

  create(projectId: number, warehouse: WarehouseInput): Observable<Warehouse> {
    return this.api.post<Warehouse>(`projects/${projectId}/warehouses`, warehouse);
  }

  update(projectId: number, id: number, warehouse: WarehouseInput): Observable<Warehouse> {
    return this.api.patch<Warehouse>(`projects/${projectId}/warehouses/${id}`, warehouse);
  }

  /** Chooses the warehouse the signed-in member works in by default. */
  choose(projectId: number, id: number): Observable<Warehouse> {
    return this.api.put<Warehouse>(`projects/${projectId}/warehouses/mine`, { warehouse_id: id });
  }

  remove(projectId: number, id: number): Observable<void> {
    return this.api.delete<void>(`projects/${projectId}/warehouses/${id}`);
  }
}
