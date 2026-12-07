import { Injectable, inject } from '@angular/core';
import { Observable } from 'rxjs';

import { ApiClient } from '../../../core/http/api-client';

/** Currencies a project can keep its books in. */
export const BASE_CURRENCIES = ['DOP', 'USD'] as const;
export type BaseCurrency = (typeof BASE_CURRENCIES)[number];

/** A project as the platform admin sees it (`ProjectResource` in the backend). */
export interface AdminProject {
  id: number;
  name: string;
  description: string | null;
  tax_id: string | null;
  address: string | null;
  base_currency: BaseCurrency;
  archived: boolean;
  members_count: number;
}

/** What the form sends. */
export interface ProjectInput {
  name: string;
  description: string | null;
  tax_id: string | null;
  address: string | null;
  base_currency: BaseCurrency;
}

/** The platform admin's calls for managing projects (ATB-2.1). */
@Injectable({ providedIn: 'root' })
export class ProjectsApi {
  private readonly api = inject(ApiClient);

  list(includeArchived: boolean): Observable<AdminProject[]> {
    return this.api.get<AdminProject[]>('admin/projects', {
      include_archived: includeArchived ? 1 : null,
    });
  }

  get(id: number): Observable<AdminProject> {
    return this.api.get<AdminProject>(`admin/projects/${id}`);
  }

  create(input: ProjectInput): Observable<AdminProject> {
    return this.api.post<AdminProject>('admin/projects', input);
  }

  update(id: number, input: ProjectInput): Observable<AdminProject> {
    return this.api.patch<AdminProject>(`admin/projects/${id}`, input);
  }

  archive(id: number): Observable<AdminProject> {
    return this.api.post<AdminProject>(`admin/projects/${id}/archive`);
  }

  restore(id: number): Observable<AdminProject> {
    return this.api.post<AdminProject>(`admin/projects/${id}/restore`);
  }
}
