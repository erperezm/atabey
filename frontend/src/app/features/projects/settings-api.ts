import { Injectable, inject } from '@angular/core';
import { Observable } from 'rxjs';

import { ApiClient } from '../../core/http/api-client';

export const PROFIT_METHODS = ['margin', 'markup'] as const;
export const PRORATION_METHODS = ['quantity', 'value', 'weight', 'manual'] as const;

/** The defaults of a project as the API answers them (ATB-2.6). Percentages come as strings. */
export interface ProjectSettings {
  profit_method: (typeof PROFIT_METHODS)[number];
  profit_percent: string;
  itbis_rate: string;
  prices_include_itbis: boolean;
  proration_method: (typeof PRORATION_METHODS)[number];
  expiry_warning_days: number;
}

/** What the form sends: the percentages as numbers. */
export type SettingsInput = Omit<ProjectSettings, 'profit_percent' | 'itbis_rate'> & {
  profit_percent: number;
  itbis_rate: number;
};

/** Reads and changes the defaults of a project (ATB-2.6). */
@Injectable({ providedIn: 'root' })
export class SettingsApi {
  private readonly api = inject(ApiClient);

  get(projectId: number): Observable<ProjectSettings> {
    return this.api.get<ProjectSettings>(`projects/${projectId}/settings`);
  }

  update(projectId: number, settings: Partial<SettingsInput>): Observable<ProjectSettings> {
    return this.api.patch<ProjectSettings>(`projects/${projectId}/settings`, settings);
  }
}
