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
import { TranslocoPipe, TranslocoService } from '@jsverse/transloco';

import { Notifier } from '../../../core/notifications/notifier';
import { AdminUser, UsersApi } from './users-api';

/**
 * Users for the platform administrator (ATB-2.5): deactivate someone without losing their
 * history, or bring them back. A deactivated user cannot sign in and keeps their name on
 * everything they did. The API refuses deactivating yourself or the last platform admin.
 */
@Component({
  selector: 'app-users-page',
  imports: [TranslocoPipe],
  templateUrl: './users-page.html',
  styleUrl: './users-page.scss',
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class UsersPage implements OnInit {
  private readonly api = inject(UsersApi);
  private readonly notifier = inject(Notifier);
  private readonly transloco = inject(TranslocoService);
  private readonly destroyRef = inject(DestroyRef);

  protected readonly users = signal<AdminUser[] | null>(null);
  protected readonly failed = signal(false);

  ngOnInit(): void {
    this.reload();
  }

  protected toggle(user: AdminUser): void {
    const call = user.is_active ? this.api.deactivate(user.id) : this.api.activate(user.id);
    call.pipe(takeUntilDestroyed(this.destroyRef)).subscribe({
      next: () => this.reload(),
      error: (err: HttpErrorResponse) => {
        const errors = (err.error as { errors?: Record<string, string[]> } | null)?.errors;
        const first = err.status === 422 ? Object.values(errors ?? {})[0]?.[0] : undefined;
        this.notifier.error(first ?? this.transloco.translate('users.error'));
      },
    });
  }

  private reload(): void {
    this.failed.set(false);
    this.api
      .list()
      .pipe(takeUntilDestroyed(this.destroyRef))
      .subscribe({
        next: (users) => this.users.set(users),
        error: () => this.failed.set(true),
      });
  }
}
