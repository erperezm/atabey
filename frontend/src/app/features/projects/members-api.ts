import { Injectable, inject } from '@angular/core';
import { Observable } from 'rxjs';

import { ApiClient } from '../../core/http/api-client';

export const PROJECT_ROLES = ['viewer', 'operator', 'admin'] as const;
export type ProjectRole = (typeof PROJECT_ROLES)[number];

/** A person with a role in a project (`Members::list` in the backend). */
export interface Member {
  user_id: number;
  name: string;
  email: string;
  role: ProjectRole;
  is_active: boolean;
}

/** What the "add member" form sends. Name and password matter only for a brand-new user. */
export interface NewMember {
  email: string;
  role: ProjectRole;
  name?: string;
  password?: string;
}

/** Who belongs to a project and with which role (ATB-2.2). */
@Injectable({ providedIn: 'root' })
export class MembersApi {
  private readonly api = inject(ApiClient);

  list(projectId: number): Observable<Member[]> {
    return this.api.get<Member[]>(`projects/${projectId}/members`);
  }

  add(projectId: number, member: NewMember): Observable<Member> {
    return this.api.post<Member>(`projects/${projectId}/members`, member);
  }

  /** Takes the member out of this project; the user and their history stay (ATB-2.5). */
  remove(projectId: number, userId: number): Observable<void> {
    return this.api.delete<void>(`projects/${projectId}/members/${userId}`);
  }

  changeRole(projectId: number, userId: number, role: ProjectRole): Observable<Member> {
    return this.api.patch<Member>(`projects/${projectId}/members/${userId}`, { role });
  }
}
