import { Injectable, inject } from '@angular/core';
import { Observable } from 'rxjs';

import { ApiClient } from '../../core/http/api-client';

export const STATS_CATEGORIES = ['sales', 'purchases', 'inventory', 'finance'] as const;
export type StatsCategory = (typeof STATS_CATEGORIES)[number];

export const PERIOD_PRESETS = [
  'today',
  'last_7_days',
  'last_30_days',
  'this_month',
  'last_month',
  'this_quarter',
  'this_year',
  'custom',
] as const;
export type PeriodPreset = (typeof PERIOD_PRESETS)[number];

export interface StatsPeriod {
  from: string;
  to: string;
  days: number;
}

/** One number of the dashboard with the same number for the period before (ATB-14.2). */
export interface DashboardIndicator {
  key: string;
  format: 'money' | 'number' | 'percent';
  higher_is_better: boolean | null;
  value: string;
  previous: string;
  /** The change in percent over the previous period; null when there was nothing to compare with. */
  change: string | null;
}

export interface Dashboard {
  category: StatsCategory;
  period: StatsPeriod;
  previous: StatsPeriod;
  indicators: DashboardIndicator[];
}

/** Reads the dashboard of one category for a period. */
@Injectable({ providedIn: 'root' })
export class DashboardApi {
  private readonly api = inject(ApiClient);

  get(
    projectId: number,
    category: StatsCategory,
    preset: PeriodPreset,
    from?: string,
    to?: string,
  ): Observable<Dashboard> {
    const query = new URLSearchParams({ category, preset });
    if (preset === 'custom' && from && to) {
      query.set('from', from);
      query.set('to', to);
    }
    return this.api.get<Dashboard>(`projects/${projectId}/dashboard?${query.toString()}`);
  }
}
