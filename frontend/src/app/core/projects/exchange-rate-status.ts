import { Injectable, computed, inject, signal } from '@angular/core';
import { takeUntilDestroyed, toObservable } from '@angular/core/rxjs-interop';
import { Subject, catchError, distinctUntilChanged, map, merge, of, switchMap, tap } from 'rxjs';

import { ApiClient } from '../http/api-client';
import { ActiveProject } from './active-project';

/** What `GET /api/projects/{id}/exchange-rates/today` answers (ATB-2.7). */
export interface TodayRate {
  date: string;
  rate: string | null;
  missing: boolean;
}

/**
 * Whether today's USD rate is set in the active project. While it is missing nothing in USD can
 * be saved, so the layout shows a banner. It is read again whenever the active project changes
 * and after someone sets the rate. Unknown (loading or failed) counts as "not missing", so the
 * banner never flashes by mistake; the server blocks USD documents either way.
 */
@Injectable({ providedIn: 'root' })
export class ExchangeRateStatus {
  private readonly api = inject(ApiClient);
  private readonly active = inject(ActiveProject);
  private readonly today = signal<TodayRate | null>(null);
  private readonly refreshed = new Subject<void>();

  /** Today's rate when the server gave one, to show what a dollar amount is worth in pesos. */
  readonly rate = computed(() => this.today()?.rate ?? null);

  /** True only when the server said today's rate is missing. */
  readonly missing = computed(() => this.today()?.missing === true);

  constructor() {
    const projectChanged = toObservable(this.active.project).pipe(
      map((project) => project?.id ?? null),
      distinctUntilChanged(),
    );
    // A refresh re-reads the project that is active now.
    const reread = this.refreshed.pipe(map(() => this.active.project()?.id ?? null));

    merge(projectChanged.pipe(tap(() => this.today.set(null))), reread)
      .pipe(
        switchMap((id) =>
          id === null
            ? of(null)
            : this.api
                .get<TodayRate>(`projects/${id}/exchange-rates/today`)
                .pipe(catchError(() => of(null))),
        ),
        takeUntilDestroyed(),
      )
      .subscribe((answer) => this.today.set(answer));
  }

  /** Reads today's rate again, for example right after it was set. */
  refresh(): void {
    this.refreshed.next();
  }
}
