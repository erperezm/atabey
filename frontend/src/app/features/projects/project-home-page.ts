import { ChangeDetectionStrategy, Component, DestroyRef, inject, signal } from '@angular/core';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import { ActivatedRoute, RouterLink } from '@angular/router';
import { TranslocoPipe } from '@jsverse/transloco';
import { catchError, map, of, switchMap, tap } from 'rxjs';

import { ApiClient } from '../../core/http/api-client';
import { ExchangeRateStatus } from '../../core/projects/exchange-rate-status';

/** The project as `GET /api/projects/{id}` answers it. */
interface ProjectInfo {
  id: number;
  name: string;
  role: 'viewer' | 'operator' | 'admin';
  /** What the user may do here (ATB-2.4), e.g. `members.manage`. */
  permissions: string[];
}

/** The counts the expiry list answers with; the home page shows only these. */
interface ExpirySummary {
  expired_count: number;
  expiring_count: number;
}

/**
 * Start page of one project (ATB-2.3): a summary of the role, the expiry alert and today's
 * rate. The links to every screen live in the side menu (ATB-0.18). Opening it also tells the server which project the user
 * works in, so the next sign-in opens this one. It follows the address: going from one project
 * to another cancels what was loading for the first, so nothing of it is ever shown in the second.
 */
@Component({
  selector: 'app-project-home-page',
  imports: [RouterLink, TranslocoPipe],
  template: `
    @if (failed()) {
      <p role="alert" class="error">{{ 'projectHome.error' | transloco }}</p>
    } @else if (project(); as current) {
      <h1>{{ current.name }}</h1>
      <p>
        {{
          'projectHome.role' | transloco: { role: ('members.roles.' + current.role | transloco) }
        }}
      </p>
      <section class="summary" [attr.aria-label]="'projectHome.summary' | transloco">
        @if (expiry(); as alert) {
          <p class="alert" [class.alert-danger]="alert.expired_count > 0" role="status">
            <i class="pi pi-clock" aria-hidden="true"></i>
            <a [routerLink]="['/projects', current.id, 'stock', 'expiry']">
              {{
                'projectHome.expiry'
                  | transloco: { expired: alert.expired_count, expiring: alert.expiring_count }
              }}
            </a>
          </p>
        }
        <p class="rate">
          <i class="pi pi-dollar" aria-hidden="true"></i>
          <a [routerLink]="['/projects', current.id, 'exchange-rates']">
            @if (rate.rate(); as today) {
              {{ 'projectHome.rate' | transloco: { rate: today } }}
            } @else if (rate.missing()) {
              {{ 'projectHome.rateMissing' | transloco }}
            } @else {
              {{ 'projects.exchangeRates' | transloco }}
            }
          </a>
        </p>
      </section>
      <p class="hint">{{ 'projectHome.menuHint' | transloco }}</p>
    }
  `,
  styles: [
    '.error { color: var(--p-red-600); }',
    '.alert-danger a { color: var(--p-red-600); }',
    '.summary p { display: flex; align-items: center; gap: 0.5rem; margin: 0.5rem 0; }',
    '.hint { color: var(--p-text-muted-color); }',
  ],
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class ProjectHomePage {
  private readonly api = inject(ApiClient);
  private readonly destroyRef = inject(DestroyRef);

  protected readonly rate = inject(ExchangeRateStatus);
  protected readonly project = signal<ProjectInfo | null>(null);
  protected readonly failed = signal(false);
  /** Batches expired or about to expire, for the indicator (ATB-7.5). */
  protected readonly expiry = signal<ExpirySummary | null>(null);

  constructor() {
    inject(ActivatedRoute)
      .paramMap.pipe(
        map((params) => Number(params.get('id'))),
        // A new project replaces the old one at once; switchMap drops the old request.
        tap(() => {
          this.project.set(null);
          this.expiry.set(null);
          this.failed.set(false);
        }),
        switchMap((id) =>
          this.api.get<ProjectInfo>(`projects/${id}`).pipe(
            catchError(() => {
              this.failed.set(true);
              return of(null);
            }),
          ),
        ),
        takeUntilDestroyed(this.destroyRef),
      )
      .subscribe((project) => {
        this.project.set(project);
        if (project?.permissions.includes('stock.view')) this.loadExpiry(project.id);
      });
  }

  /** Shows the indicator only when something is expired or about to be. */
  private loadExpiry(id: number): void {
    this.api
      .get<ExpirySummary>(`projects/${id}/stock/expiry`)
      .pipe(
        catchError(() => of(null)),
        takeUntilDestroyed(this.destroyRef),
      )
      .subscribe((summary) => {
        const attention = summary && summary.expired_count + summary.expiring_count > 0;
        // Ignore the answer if the user moved to another project meanwhile.
        if (this.project()?.id === id) this.expiry.set(attention ? summary : null);
      });
  }
}
