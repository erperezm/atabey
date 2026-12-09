import { Injectable, inject } from '@angular/core';
import { Observable } from 'rxjs';

import { ApiClient } from '../../core/http/api-client';

/** One member with the statistics categories their role gives and the ones granted on top (ATB-14.1). */
export interface StatsAccessMember {
  user_id: number;
  name: string;
  role: string;
  from_role: string[];
  granted: string[];
}

export interface StatsAccess {
  categories: string[];
  members: StatsAccessMember[];
}

/** Who may see which statistics category of a project. */
@Injectable({ providedIn: 'root' })
export class StatsAccessApi {
  private readonly api = inject(ApiClient);

  list(projectId: number): Observable<StatsAccess> {
    return this.api.get<StatsAccess>(`projects/${projectId}/stats-access`);
  }

  /** Sets the categories given to a member on top of their role. */
  set(projectId: number, userId: number, granted: string[]): Observable<{ granted: string[] }> {
    return this.api.put<{ granted: string[] }>(`projects/${projectId}/stats-access/${userId}`, {
      granted,
    });
  }
}
