import { Injectable, inject } from '@angular/core';
import { Observable } from 'rxjs';

import { ApiClient, QueryParams } from '../../core/http/api-client';

/** One entry of the audit log as the API answers it (ATB-9.4). */
export interface AuditEntry {
  id: number;
  date: string;
  user: { id: number; name: string } | null;
  module: string | null;
  action: string | null;
  description: string;
  subject: { type: string; id: number } | null;
  old: Record<string, unknown>;
  new: Record<string, unknown>;
  properties: Record<string, unknown>;
}

export interface AuditPage {
  data: AuditEntry[];
  meta: { current_page: number; last_page: number; per_page: number; total: number };
}

/** What the filters can offer. */
export interface AuditOptions {
  users: { id: number; name: string }[];
  modules: string[];
  actions: string[];
}

/** The filters the screen sends; empty ones are left out. */
export interface AuditFilters {
  user?: number | null;
  from?: string | null;
  to?: string | null;
  module?: string | null;
  action?: string | null;
  subject_type?: string | null;
  subject_id?: number | null;
  page?: number;
  per_page?: number;
}

/** Reads the audit log of a project (ATB-9.4). It is read-only: nobody writes it from the app. */
@Injectable({ providedIn: 'root' })
export class AuditLogApi {
  private readonly api = inject(ApiClient);

  list(projectId: number, filters: AuditFilters = {}): Observable<AuditPage> {
    return this.api.get<AuditPage>(`projects/${projectId}/audit-log`, filters as QueryParams);
  }

  options(projectId: number): Observable<AuditOptions> {
    return this.api.get<AuditOptions>(`projects/${projectId}/audit-log/options`);
  }
}

/** The fields an entry changed, as "name: before → after" rows. */
export function changedFields(
  entry: AuditEntry,
): { field: string; before: string; after: string }[] {
  const fields = new Set([...Object.keys(entry.old), ...Object.keys(entry.new)]);
  const show = (value: unknown): string =>
    value === null || value === undefined
      ? '—'
      : typeof value === 'object'
        ? JSON.stringify(value)
        : String(value);

  return [...fields].map((field) => ({
    field,
    before: show(entry.old[field]),
    after: show(entry.new[field]),
  }));
}
