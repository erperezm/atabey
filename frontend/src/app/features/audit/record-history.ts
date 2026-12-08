import {
  ChangeDetectionStrategy,
  Component,
  DestroyRef,
  effect,
  inject,
  input,
  signal,
} from '@angular/core';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import { TranslocoPipe } from '@jsverse/transloco';

import { ProjectPermissions } from '../../core/projects/project-permissions';
import { AuditEntry, AuditLogApi } from './audit-log-api';
import { AuditEntryList } from './audit-entry-list';

/**
 * The history of one record, for its own screen (ATB-9.4): `<app-record-history type="project"
 * [id]="3" [projectId]="3" />`. It shows nothing unless the user may read the audit log, so a
 * screen can include it without checking permissions itself.
 */
@Component({
  selector: 'app-record-history',
  imports: [AuditEntryList, TranslocoPipe],
  template: `
    @if (allowed()) {
      <section aria-labelledby="history-title">
        <h2 id="history-title">{{ 'audit.historyTitle' | transloco }}</h2>
        @if (failed()) {
          <p role="alert">{{ 'audit.loadError' | transloco }}</p>
        } @else if (entries(); as list) {
          @if (list.length === 0) {
            <p>{{ 'audit.noHistory' | transloco }}</p>
          } @else {
            <app-audit-entry-list [entries]="list" />
          }
        }
      </section>
    }
  `,
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class RecordHistory {
  readonly projectId = input.required<number>();
  /** Short name of the record's type, as the audit log uses it: `project`, `user`… */
  readonly type = input.required<string>();
  readonly id = input.required<number>();

  private readonly api = inject(AuditLogApi);
  private readonly destroyRef = inject(DestroyRef);
  private readonly permissions = inject(ProjectPermissions);

  protected readonly entries = signal<AuditEntry[] | null>(null);
  protected readonly failed = signal(false);
  protected readonly allowed = () => this.permissions.can('audit.view');

  private loaded = false;

  constructor() {
    // The permissions arrive after the screen opens, so wait for them before asking.
    effect(() => {
      if (!this.allowed() || this.loaded) {
        return;
      }
      this.loaded = true;
      this.api
        .list(this.projectId(), { subject_type: this.type(), subject_id: this.id(), per_page: 20 })
        .pipe(takeUntilDestroyed(this.destroyRef))
        .subscribe({
          next: (page) => this.entries.set(page.data),
          error: () => this.failed.set(true),
        });
    });
  }
}
