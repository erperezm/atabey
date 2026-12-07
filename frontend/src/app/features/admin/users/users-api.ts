import { Injectable, inject } from '@angular/core';
import { Observable } from 'rxjs';

import { ApiClient } from '../../../core/http/api-client';

/** A user as the platform admin sees them (`Admin\UserController` in the backend). */
export interface AdminUser {
  id: number;
  name: string;
  email: string;
  is_active: boolean;
  is_platform_admin: boolean;
  projects_count: number;
}

/** Deactivating and reactivating users (ATB-2.5). Users are never deleted. */
@Injectable({ providedIn: 'root' })
export class UsersApi {
  private readonly api = inject(ApiClient);

  list(): Observable<AdminUser[]> {
    return this.api.get<AdminUser[]>('admin/users');
  }

  deactivate(id: number): Observable<AdminUser> {
    return this.api.post<AdminUser>(`admin/users/${id}/deactivate`);
  }

  activate(id: number): Observable<AdminUser> {
    return this.api.post<AdminUser>(`admin/users/${id}/activate`);
  }
}
