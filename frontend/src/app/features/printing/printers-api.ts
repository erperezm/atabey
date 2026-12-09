import { Injectable, inject } from '@angular/core';
import { Observable } from 'rxjs';

import { ApiClient } from '../../core/http/api-client';

/** A printer a seller can pick (ATB-13.16): a paired print agent. */
export interface Printer {
  id: number;
  alias: string;
  format: 'ticket' | 'letter';
  online: boolean;
  is_default: boolean;
}

/** The result of sending an invoice to a printer. */
export interface PrintJob {
  id: number;
  print_agent_id: number;
  status: 'pending' | 'printing' | 'printed' | 'failed' | 'expired';
  attempts: number;
  /** A reprint of an invoice that was already printed. */
  is_copy: boolean;
  error: string | null;
  created_at: string | null;
}

/** The printers of the project, the default one of the user, and sending an invoice to one. */
@Injectable({ providedIn: 'root' })
export class PrintersApi {
  private readonly api = inject(ApiClient);

  /** Paired printers, the ones online first. */
  list(projectId: number): Observable<Printer[]> {
    return this.api.get<Printer[]>(`projects/${projectId}/printers`);
  }

  setDefault(projectId: number, printerId: number | null): Observable<unknown> {
    return this.api.put<unknown>(`projects/${projectId}/printers/default`, {
      print_agent_id: printerId,
    });
  }

  /** What was sent to printers for this invoice, newest first. */
  jobs(projectId: number, saleId: number): Observable<PrintJob[]> {
    return this.api.get<PrintJob[]>(`projects/${projectId}/sales/${saleId}/print-jobs`);
  }

  /** Queues the invoice for the printer; without one it goes to the user's default. */
  send(projectId: number, saleId: number, printerId: number | null): Observable<PrintJob> {
    return this.api.post<PrintJob>(
      `projects/${projectId}/sales/${saleId}/print-jobs`,
      printerId === null ? {} : { print_agent_id: printerId },
    );
  }
}
