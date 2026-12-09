import { DecimalPipe } from '@angular/common';
import { HttpErrorResponse } from '@angular/common/http';
import {
  ChangeDetectionStrategy,
  Component,
  DestroyRef,
  computed,
  effect,
  inject,
  signal,
  untracked,
} from '@angular/core';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import { FormControl, ReactiveFormsModule } from '@angular/forms';
import { ActivatedRoute, RouterLink } from '@angular/router';
import { TranslocoPipe, TranslocoService } from '@jsverse/transloco';

import { ProjectPermissions } from '../../core/projects/project-permissions';
import {
  Dashboard,
  DashboardApi,
  DashboardIndicator,
  IndicatorDetail,
  PERIOD_PRESETS,
  PeriodPreset,
  STATS_CATEGORIES,
  StatsCategory,
} from './dashboard-api';

/**
 * The dashboard (ATB-14.2): a tab for each statistics category the user may see (ATB-14.1), a period
 * filter, and every indicator next to the same number for the period before it. The numbers come
 * from the indicators the E14 stories add; a category without any shows an empty note.
 */
@Component({
  selector: 'app-dashboard-page',
  imports: [ReactiveFormsModule, RouterLink, TranslocoPipe, DecimalPipe],
  templateUrl: './dashboard-page.html',
  styleUrl: './dashboard-page.scss',
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class DashboardPage {
  private readonly api = inject(DashboardApi);
  private readonly permissions = inject(ProjectPermissions);
  private readonly transloco = inject(TranslocoService);
  private readonly destroyRef = inject(DestroyRef);
  private readonly projectId = Number(inject(ActivatedRoute).snapshot.paramMap.get('id'));

  protected readonly presets = PERIOD_PRESETS;
  /** The categories this user may see, in the usual order. */
  protected readonly tabs = computed(() =>
    STATS_CATEGORIES.filter((category) => this.permissions.can(`stats.${category}.view`)),
  );
  protected readonly category = signal<StatsCategory | null>(null);
  protected readonly preset = signal<PeriodPreset>('this_month');
  protected readonly data = signal<Dashboard | null>(null);
  protected readonly loading = signal(false);
  /** The indicator whose rows are open, and the rows once they arrive. */
  protected readonly openKey = signal<string | null>(null);
  protected readonly detail = signal<IndicatorDetail | null>(null);
  protected readonly detailError = signal(false);
  protected readonly error = signal<string | null>(null);
  protected readonly backLink = ['/projects', this.projectId];

  protected readonly from = new FormControl('', { nonNullable: true });
  protected readonly to = new FormControl('', { nonNullable: true });

  constructor() {
    // The first tab opens once the permissions are known; a tab that is lost is replaced.
    effect(() => {
      const tabs = this.tabs();
      const current = untracked(() => this.category());
      if (current === null || !tabs.includes(current)) {
        this.category.set(tabs[0] ?? null);
      }
    });
    // Every change of tab or period reads the dashboard again, except a custom period still being typed.
    effect(() => {
      const category = this.category();
      const preset = this.preset();
      if (category === null || preset === 'custom') {
        return;
      }
      untracked(() => this.load(category, preset));
    });
  }

  protected openTab(category: StatsCategory): void {
    this.closeDetail();
    this.category.set(category);
  }

  /** Opens the rows behind an indicator, or closes them when they are already open. */
  protected toggleDetail(indicator: DashboardIndicator): void {
    const category = this.category();
    if (this.openKey() === indicator.key || category === null) {
      this.closeDetail();
      return;
    }
    this.openKey.set(indicator.key);
    this.loadDetail(category, indicator.key);
  }

  protected closeDetail(): void {
    this.openKey.set(null);
    this.detail.set(null);
    this.detailError.set(false);
  }

  protected setPreset(event: Event): void {
    this.preset.set((event.target as HTMLSelectElement).value as PeriodPreset);
  }

  /** Reads a custom period once both days are typed. */
  protected applyCustom(): void {
    const category = this.category();
    if (category !== null && this.from.value !== '' && this.to.value !== '') {
      this.load(category, 'custom');
    }
  }

  /** The change as text with its sign, or null when there is nothing to compare with. */
  protected change(indicator: DashboardIndicator): string | null {
    if (indicator.change === null) {
      return null;
    }
    return `${Number(indicator.change) > 0 ? '+' : ''}${indicator.change}%`;
  }

  /** `good`, `bad` or `neutral`, by whether the change goes the way the indicator wants. */
  protected tone(indicator: DashboardIndicator): 'good' | 'bad' | 'neutral' {
    const change = Number(indicator.change);
    if (indicator.change === null || change === 0 || indicator.higher_is_better === null) {
      return 'neutral';
    }
    return change > 0 === indicator.higher_is_better ? 'good' : 'bad';
  }

  private loadDetail(category: StatsCategory, key: string): void {
    this.detail.set(null);
    this.detailError.set(false);
    this.api
      .detail(this.projectId, category, key, this.preset(), this.from.value, this.to.value)
      .pipe(takeUntilDestroyed(this.destroyRef))
      .subscribe({
        next: (detail) => {
          if (this.openKey() === key) {
            this.detail.set(detail);
          }
        },
        error: () => this.detailError.set(true),
      });
  }

  private load(category: StatsCategory, preset: PeriodPreset): void {
    this.closeDetail();
    this.loading.set(true);
    this.error.set(null);
    this.api
      .get(this.projectId, category, preset, this.from.value, this.to.value)
      .pipe(takeUntilDestroyed(this.destroyRef))
      .subscribe({
        next: (data) => {
          // A slow answer for a tab that was left must not replace the one on screen.
          if (data.category === this.category()) {
            this.data.set(data);
          }
          this.loading.set(false);
        },
        error: (e: HttpErrorResponse) => {
          this.loading.set(false);
          this.error.set(e.error?.message ?? this.transloco.translate('dashboard.loadError'));
        },
      });
  }
}
