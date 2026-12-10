import { Injectable, inject } from '@angular/core';
import { Observable } from 'rxjs';

import { ApiClient } from '../../core/http/api-client';
import { DocumentType } from './suppliers-api';

/** How a document can be delivered to a customer (ATB-4.2). */
export type Channel = 'whatsapp' | 'telegram' | 'email';

/** A customer as the API answers it (ATB-4.2). Phones come in the +1809… form. */
export interface Customer {
  id: number;
  document_type: DocumentType | null;
  /** Digits only, without dashes; null when the customer has no tax id. */
  document_number: string | null;
  name: string;
  email: string | null;
  phone: string | null;
  whatsapp: string | null;
  telegram: string | null;
  preferred_channels: Channel[];
  credit_days: number;
  /** Pesos as a decimal string; null means no limit. */
  credit_limit: string | null;
  /** Days overdue before credit is suspended (1–365); null never suspends. */
  suspend_after_days: number | null;
  /** True while an invoice is overdue by more than that; credit sales are refused. */
  credit_suspended: boolean;
  active: boolean;
  /** The project's own customer for internal use; it cannot be deleted or deactivated. */
  is_internal: boolean;
}

/** What the form sends. */
export type CustomerInput = Omit<
  Customer,
  'id' | 'credit_limit' | 'is_internal' | 'credit_suspended'
> & {
  credit_limit: number | null;
};

/** What the list can be searched and filtered by. */
export interface CustomerQuery {
  q?: string;
  status?: 'active' | 'inactive' | '';
  page?: number;
}

/** One page of customers with the totals the pager needs. */
export interface CustomerPage {
  data: Customer[];
  meta: { current_page: number; last_page: number; per_page: number; total: number };
}

/** Customers of a project. */
@Injectable({ providedIn: 'root' })
export class CustomersApi {
  private readonly api = inject(ApiClient);

  list(projectId: number, query: CustomerQuery = {}): Observable<CustomerPage> {
    // Empty filters are left out so the address stays short and the server applies no filter.
    return this.api.get<CustomerPage>(`projects/${projectId}/customers`, {
      ...query,
      q: query.q || undefined,
      status: query.status || undefined,
    });
  }

  get(projectId: number, id: number): Observable<Customer> {
    return this.api.get<Customer>(`projects/${projectId}/customers/${id}`);
  }

  create(projectId: number, customer: CustomerInput): Observable<Customer> {
    return this.api.post<Customer>(`projects/${projectId}/customers`, customer);
  }

  update(projectId: number, id: number, customer: CustomerInput): Observable<Customer> {
    return this.api.patch<Customer>(`projects/${projectId}/customers/${id}`, customer);
  }

  remove(projectId: number, id: number): Observable<void> {
    return this.api.delete<void>(`projects/${projectId}/customers/${id}`);
  }
}
