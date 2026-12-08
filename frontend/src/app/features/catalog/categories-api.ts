import { Injectable, inject } from '@angular/core';
import { Observable } from 'rxjs';

import { ApiClient } from '../../core/http/api-client';

/** A group of products of the project (ATB-3.1). */
export interface Category {
  id: number;
  name: string;
}

/** Product categories of a project. */
@Injectable({ providedIn: 'root' })
export class CategoriesApi {
  private readonly api = inject(ApiClient);

  list(projectId: number): Observable<Category[]> {
    return this.api.get<Category[]>(`projects/${projectId}/categories`);
  }

  create(projectId: number, name: string): Observable<Category> {
    return this.api.post<Category>(`projects/${projectId}/categories`, { name });
  }

  rename(projectId: number, id: number, name: string): Observable<Category> {
    return this.api.patch<Category>(`projects/${projectId}/categories/${id}`, { name });
  }

  remove(projectId: number, id: number): Observable<void> {
    return this.api.delete<void>(`projects/${projectId}/categories/${id}`);
  }
}
