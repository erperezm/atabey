import { Injectable, inject } from '@angular/core';
import { Observable } from 'rxjs';

import { ApiClient } from '../../core/http/api-client';

/** One time an invoice was (or is waiting to be) sent to a customer (ATB-13.8). */
export interface Delivery {
  id: number;
  channel: 'email' | 'whatsapp' | 'telegram';
  recipient: string;
  status: 'queued' | 'sent' | 'failed';
  attempts: number;
  error: string | null;
  sent_at: string | null;
  created_at: string | null;
}

/** The deliveries of an invoice: the log, sending again and retrying what failed. */
@Injectable({ providedIn: 'root' })
export class DeliveriesApi {
  private readonly api = inject(ApiClient);

  list(projectId: number, saleId: number): Observable<Delivery[]> {
    return this.api.get<Delivery[]>(`projects/${projectId}/sales/${saleId}/deliveries`);
  }

  /** Sends again to the customer's preferred channels, or to one email address when it is given. */
  send(projectId: number, saleId: number, email?: string): Observable<Delivery[]> {
    const body = email === undefined ? {} : { channel: 'email', recipient: email };
    return this.api.post<Delivery[]>(`projects/${projectId}/sales/${saleId}/deliveries`, body);
  }

  retry(projectId: number, saleId: number, deliveryId: number): Observable<Delivery> {
    return this.api.post<Delivery>(
      `projects/${projectId}/sales/${saleId}/deliveries/${deliveryId}/retry`,
    );
  }
}
