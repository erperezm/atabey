import { Injectable, inject } from '@angular/core';
import { Observable } from 'rxjs';

import { ApiClient } from '../../core/http/api-client';

export type PrintFormat = 'ticket' | 'letter';

export type AgentStatus = 'pending' | 'expired' | 'paired' | 'revoked';

/** A print agent of the project (ATB-13.13). */
export interface PrintAgent {
  id: number;
  alias: string;
  /** The paper of its printer. */
  format: PrintFormat;
  status: AgentStatus;
  /** Until when the pairing code can be used; only while it is pending. */
  pairing_expires_at: string | null;
  /** Called in during the last few seconds. */
  online: boolean;
  paired_at: string | null;
  last_seen_at: string | null;
  revoked_at: string | null;
}

/** An agent that was just given a pairing code, shown once. */
export interface PrintAgentWithCode extends PrintAgent {
  pairing_code: string;
}

/** Pairing, renaming and cutting off the print agents of a project. */
@Injectable({ providedIn: 'root' })
export class PrintAgentsApi {
  private readonly api = inject(ApiClient);

  list(projectId: number): Observable<PrintAgent[]> {
    return this.api.get<PrintAgent[]>(`projects/${projectId}/print-agents`);
  }

  create(projectId: number, alias: string, format: PrintFormat): Observable<PrintAgentWithCode> {
    return this.api.post<PrintAgentWithCode>(`projects/${projectId}/print-agents`, {
      alias,
      format,
    });
  }

  rename(
    projectId: number,
    id: number,
    alias: string,
    format: PrintFormat,
  ): Observable<PrintAgent> {
    return this.api.patch<PrintAgent>(`projects/${projectId}/print-agents/${id}`, {
      alias,
      format,
    });
  }

  renewCode(projectId: number, id: number): Observable<PrintAgentWithCode> {
    return this.api.post<PrintAgentWithCode>(`projects/${projectId}/print-agents/${id}/code`);
  }

  revoke(projectId: number, id: number): Observable<PrintAgent> {
    return this.api.post<PrintAgent>(`projects/${projectId}/print-agents/${id}/revoke`);
  }
}
