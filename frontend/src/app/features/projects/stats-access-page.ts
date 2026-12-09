import { HttpErrorResponse } from '@angular/common/http';
import {
  ChangeDetectionStrategy,
  Component,
  DestroyRef,
  OnInit,
  inject,
  signal,
} from '@angular/core';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import { ActivatedRoute, RouterLink } from '@angular/router';
import { TranslocoPipe, TranslocoService } from '@jsverse/transloco';

import { Notifier } from '../../core/notifications/notifier';
import { StatsAccess, StatsAccessApi, StatsAccessMember } from './stats-access-api';

/**
 * Who sees which statistics category (ATB-14.1). Each member's role already gives some categories
 * (shown ticked and fixed); the admin can tick more for one member, and the change is saved at once.
 * A grant never takes anything away from a role. The API lets in only the project's admin.
 */
@Component({
  selector: 'app-stats-access-page',
  imports: [RouterLink, TranslocoPipe],
  templateUrl: './stats-access-page.html',
  styleUrl: './stats-access-page.scss',
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class StatsAccessPage implements OnInit {
  private readonly api = inject(StatsAccessApi);
  private readonly notifier = inject(Notifier);
  private readonly transloco = inject(TranslocoService);
  private readonly destroyRef = inject(DestroyRef);
  private readonly projectId = Number(inject(ActivatedRoute).snapshot.paramMap.get('id'));

  protected readonly data = signal<StatsAccess | null>(null);
  protected readonly failed = signal(false);
  protected readonly busy = signal(false);
  protected readonly backLink = ['/projects', this.projectId];

  ngOnInit(): void {
    this.api
      .list(this.projectId)
      .pipe(takeUntilDestroyed(this.destroyRef))
      .subscribe({ next: (data) => this.data.set(data), error: () => this.failed.set(true) });
  }

  /** The text key of a category: `stats.sales.view` is `statsAccess.categories.sales`. */
  protected label(category: string): string {
    return `statsAccess.categories.${category.split('.')[1]}`;
  }

  protected has(member: StatsAccessMember, category: string): boolean {
    return member.from_role.includes(category) || member.granted.includes(category);
  }

  /** Ticks or unticks a category that the role does not give. */
  protected toggle(member: StatsAccessMember, category: string): void {
    if (this.busy() || member.from_role.includes(category)) {
      return;
    }
    const granted = member.granted.includes(category)
      ? member.granted.filter((c) => c !== category)
      : [...member.granted, category];
    this.busy.set(true);
    this.api
      .set(this.projectId, member.user_id, granted)
      .pipe(takeUntilDestroyed(this.destroyRef))
      .subscribe({
        next: (saved) => {
          this.busy.set(false);
          this.data.update((d) =>
            d === null
              ? d
              : {
                  ...d,
                  members: d.members.map((m) =>
                    m.user_id === member.user_id ? { ...m, granted: saved.granted } : m,
                  ),
                },
          );
          this.notifier.success(this.transloco.translate('statsAccess.saved'));
        },
        error: (e: HttpErrorResponse) => {
          this.busy.set(false);
          this.notifier.error(e.error?.message ?? this.transloco.translate('statsAccess.error'));
        },
      });
  }
}
