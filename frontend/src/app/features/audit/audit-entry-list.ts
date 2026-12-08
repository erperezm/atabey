import { ChangeDetectionStrategy, Component, input } from '@angular/core';
import { TranslocoPipe } from '@jsverse/transloco';

import { AuditEntry, changedFields } from './audit-log-api';

/**
 * A list of audit entries: when, who, what, and the fields that changed with their value before
 * and after (ATB-9.4). Used by the audit log screen and by the history of a single record.
 */
@Component({
  selector: 'app-audit-entry-list',
  imports: [TranslocoPipe],
  template: `
    <ul class="entries">
      @for (entry of entries(); track entry.id) {
        <li>
          <p class="line">
            <time [attr.datetime]="entry.date">{{ when(entry.date) }}</time>
            <strong>{{ entry.user?.name ?? ('audit.system' | transloco) }}</strong>
            <span class="action">{{ entry.action ?? '—' }}</span>
            @if (entry.module) {
              <span class="module">{{ entry.module }}</span>
            }
          </p>
          @if (rows(entry); as fields) {
            @if (fields.length > 0) {
              <table class="changes">
                <thead>
                  <tr>
                    <th scope="col">{{ 'audit.field' | transloco }}</th>
                    <th scope="col">{{ 'audit.before' | transloco }}</th>
                    <th scope="col">{{ 'audit.after' | transloco }}</th>
                  </tr>
                </thead>
                <tbody>
                  @for (row of fields; track row.field) {
                    <tr>
                      <th scope="row">{{ row.field }}</th>
                      <td>{{ row.before }}</td>
                      <td>{{ row.after }}</td>
                    </tr>
                  }
                </tbody>
              </table>
            }
          }
        </li>
      }
    </ul>
  `,
  styles: `
    .entries {
      padding: 0;
      list-style: none;
    }
    li {
      padding: 0.5rem 0;
      border-bottom: 1px solid var(--p-content-border-color);
    }
    .line {
      display: flex;
      flex-wrap: wrap;
      gap: 0.75rem;
      margin: 0;
    }
    .action,
    .module {
      padding: 0.125rem 0.5rem;
      font-size: 0.75rem;
      border: 1px solid var(--p-content-border-color);
      border-radius: 1rem;
    }
    .changes {
      margin: 0.5rem 0 0 1rem;
      border-collapse: collapse;
    }
    .changes th,
    .changes td {
      padding: 0.125rem 0.75rem 0.125rem 0;
      text-align: left;
    }
  `,
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class AuditEntryList {
  readonly entries = input.required<AuditEntry[]>();

  protected rows(entry: AuditEntry) {
    return changedFields(entry);
  }

  protected when(iso: string): string {
    return new Date(iso).toLocaleString();
  }
}
