import { ChangeDetectionStrategy, Component, computed, inject } from '@angular/core';
import { RouterLink } from '@angular/router';
import { TranslocoPipe } from '@jsverse/transloco';

import { ActiveProject } from '../../core/projects/active-project';
import { ExchangeRateStatus } from '../../core/projects/exchange-rate-status';
import { ProjectPermissions } from '../../core/projects/project-permissions';

/**
 * A warning under the top bar while today's USD rate is missing in the active project (ATB-2.7).
 * Everyone sees it, because USD documents cannot be saved meanwhile; whoever may set the rate
 * also gets the link to do it.
 */
@Component({
  selector: 'app-rate-banner',
  imports: [RouterLink, TranslocoPipe],
  template: `
    @if (status.missing() && project(); as current) {
      <div class="banner" role="status">
        <i class="pi pi-exclamation-triangle" aria-hidden="true"></i>
        <span>{{ 'rates.banner' | transloco }}</span>
        @if (canSet()) {
          <a [routerLink]="['/projects', current.id, 'exchange-rates']">{{
            'rates.bannerAction' | transloco
          }}</a>
        }
      </div>
    }
  `,
  styles: `
    .banner {
      display: flex;
      flex-wrap: wrap;
      align-items: center;
      gap: 0.5rem;
      padding: 0.5rem 1rem;
      color: var(--p-orange-900, #7c2d12);
      background: var(--p-orange-100, #ffedd5);
      border-bottom: 1px solid var(--p-orange-300, #fdba74);
    }
  `,
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class RateBanner {
  protected readonly status = inject(ExchangeRateStatus);
  private readonly permissions = inject(ProjectPermissions);
  protected readonly project = inject(ActiveProject).project;
  protected readonly canSet = computed(() => this.permissions.can('exchange_rate.set'));
}
