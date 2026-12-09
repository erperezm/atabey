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
  /** Whether the number comes from a list the user can open (ATB-14.3). */
  has_detail: boolean;
  /** Whether the value is a problem by the rules of the project: shown in red (ATB-14.8). */
  alert: boolean;
  value: string;
  previous: string;
  /** The change in percent over the previous period; null when there was nothing to compare with. */
  change: string | null;
}

/** How a cell of a detail table is shown. */
export type ColumnFormat = 'text' | 'money' | 'number' | 'percent' | 'date' | 'yesno';

/** The rows behind one indicator, with the columns to show (ATB-14.3). */
export interface IndicatorDetail {
  key: string;
  period: StatsPeriod;
  columns: { key: string; format: ColumnFormat }[];
  rows: Record<string, string | null>[];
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

  /** Reads the rows behind one indicator for the same period. */
  detail(
    projectId: number,
    category: StatsCategory,
    key: string,
    preset: PeriodPreset,
    from?: string,
    to?: string,
  ): Observable<IndicatorDetail> {
    const query = new URLSearchParams({ preset });
    if (preset === 'custom' && from && to) {
      query.set('from', from);
      query.set('to', to);
    }
    return this.api.get<IndicatorDetail>(
      `projects/${projectId}/dashboard/${category}/${key}?${query.toString()}`,
    );
  }
}
