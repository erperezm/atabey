import {
  ChangeDetectionStrategy,
  Component,
  DestroyRef,
  OnInit,
  inject,
  signal,
} from '@angular/core';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import { FormBuilder, ReactiveFormsModule } from '@angular/forms';
import { ActivatedRoute, RouterLink } from '@angular/router';
import { TranslocoPipe } from '@jsverse/transloco';
import { ButtonModule } from 'primeng/button';

import { AuditEntryList } from './audit-entry-list';
import { AuditFilters, AuditLogApi, AuditOptions, AuditPage } from './audit-log-api';

/**
 * The audit log of a project (ATB-9.4): who did what and when, filtered by user, date, module
 * and action, with the values before and after. Only the admin may open it; the API enforces
 * it, and the screen shows what the server answers.
 */
@Component({
  selector: 'app-audit-log-page',
  imports: [ReactiveFormsModule, RouterLink, TranslocoPipe, ButtonModule, AuditEntryList],
  templateUrl: './audit-log-page.html',
  styleUrl: './audit-log-page.scss',
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class AuditLogPage implements OnInit {
  private readonly api = inject(AuditLogApi);
  private readonly destroyRef = inject(DestroyRef);
  private readonly projectId = Number(inject(ActivatedRoute).snapshot.paramMap.get('id'));

  protected readonly options = signal<AuditOptions | null>(null);
  protected readonly result = signal<AuditPage | null>(null);
  protected readonly failed = signal(false);
  protected readonly loading = signal(false);
  protected readonly homeLink = ['/projects', this.projectId];

  protected readonly filters = inject(FormBuilder).nonNullable.group({
    user: [''],
    from: [''],
    to: [''],
    module: [''],
    action: [''],
  });

  ngOnInit(): void {
    this.api
      .options(this.projectId)
      .pipe(takeUntilDestroyed(this.destroyRef))
      .subscribe({
        next: (options) => this.options.set(options),
        error: () => this.failed.set(true),
      });
    this.load(1);
  }

  /** Applies the filters, going back to the first page. */
  protected apply(): void {
    this.load(1);
  }

  protected clear(): void {
    this.filters.reset();
    this.load(1);
  }

  protected go(page: number): void {
    this.load(page);
  }

  private load(page: number): void {
    const value = this.filters.getRawValue();
    const query: AuditFilters = {
      user: value.user ? Number(value.user) : null,
      from: value.from || null,
      to: value.to || null,
      module: value.module || null,
      action: value.action || null,
      page,
    };

    this.failed.set(false);
    this.loading.set(true);
    this.api
      .list(this.projectId, query)
      .pipe(takeUntilDestroyed(this.destroyRef))
      .subscribe({
        next: (result) => {
          this.result.set(result);
          this.loading.set(false);
        },
        error: () => {
          this.failed.set(true);
          this.loading.set(false);
        },
      });
  }
}
