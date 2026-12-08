import { Injectable, inject } from '@angular/core';
import { Observable } from 'rxjs';

import { ApiClient } from '../../core/http/api-client';

/** A place inside a warehouse where batches are kept (ATB-7.1). */
export interface Location {
  id: number;
  warehouse_id: number;
  name: string;
  description: string | null;
  /** The "General" location every project has: it can be renamed, never deleted or switched off. */
  is_default: boolean;
  active: boolean;
}

/** What the form sends. */
export interface LocationInput {
  /** Where a new location goes; a location never changes warehouse, so updates omit it. */
  warehouse_id?: number;
  name: string;
  description: string | null;
  active?: boolean;
}

/** Locations of the warehouse of a project. */
@Injectable({ providedIn: 'root' })
export class LocationsApi {
  private readonly api = inject(ApiClient);

  list(projectId: number): Observable<Location[]> {
    return this.api.get<Location[]>(`projects/${projectId}/locations`);
  }

  create(projectId: number, location: LocationInput): Observable<Location> {
    return this.api.post<Location>(`projects/${projectId}/locations`, location);
  }

  update(projectId: number, id: number, location: LocationInput): Observable<Location> {
    return this.api.patch<Location>(`projects/${projectId}/locations/${id}`, location);
  }

  remove(projectId: number, id: number): Observable<void> {
    return this.api.delete<void>(`projects/${projectId}/locations/${id}`);
  }
}
