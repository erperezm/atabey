import { Injectable, inject } from '@angular/core';
import { Observable } from 'rxjs';

import { ApiClient } from '../../core/http/api-client';
import { TodayRate } from '../../core/projects/exchange-rate-status';

/** A day's rate with who set it. */
export interface DayRate {
  date: string;
  rate: string;
  set_by: string | null;
}

/** One entry of the history of changes. */
export interface RateChange {
  date: string;
  old_rate: string | null;
  new_rate: string;
  changed_by: string | null;
  changed_at: string;
}

export interface ExchangeRates {
  today: TodayRate;
  rates: DayRate[];
  changes: RateChange[];
}

/** The daily USD rate of a project (ATB-2.7). */
@Injectable({ providedIn: 'root' })
export class ExchangeRatesApi {
  private readonly api = inject(ApiClient);

  list(projectId: number): Observable<ExchangeRates> {
    return this.api.get<ExchangeRates>(`projects/${projectId}/exchange-rates`);
  }

  set(projectId: number, date: string, rate: number): Observable<{ today: TodayRate }> {
    return this.api.put<{ today: TodayRate }>(`projects/${projectId}/exchange-rates/${date}`, {
      rate,
    });
  }
}
