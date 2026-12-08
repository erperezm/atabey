import { Injectable, inject } from '@angular/core';
import { Observable } from 'rxjs';

import { ApiClient } from '../../core/http/api-client';

/** Kind of Dominican tax id a supplier is registered with. */
export type DocumentType = 'cedula' | 'rnc';

/** A supplier as the API answers it (ATB-4.1). */
export interface Supplier {
  id: number;
  document_type: DocumentType;
  /** Digits only, without dashes. */
  document_number: string;
  name: string;
  contact_name: string | null;
  phone: string | null;
  email: string | null;
  currency: 'DOP' | 'USD';
  credit_days: number;
  lead_time_days: number | null;
  active: boolean;
}

/** What the form sends. */
export type SupplierInput = Omit<Supplier, 'id'>;

/** What the list can be searched and filtered by. */
export interface SupplierQuery {
  q?: string;
  status?: 'active' | 'inactive' | '';
  page?: number;
  per_page?: number;
}

/** One page of suppliers with the totals the pager needs. */
export interface SupplierPage {
  data: Supplier[];
  meta: { current_page: number; last_page: number; per_page: number; total: number };
}

/** Suppliers of a project. */
@Injectable({ providedIn: 'root' })
export class SuppliersApi {
  private readonly api = inject(ApiClient);

  list(projectId: number, query: SupplierQuery = {}): Observable<SupplierPage> {
    // Empty filters are left out so the address stays short and the server applies no filter.
    return this.api.get<SupplierPage>(`projects/${projectId}/suppliers`, {
      ...query,
      q: query.q || undefined,
      status: query.status || undefined,
    });
  }

  get(projectId: number, id: number): Observable<Supplier> {
    return this.api.get<Supplier>(`projects/${projectId}/suppliers/${id}`);
  }

  create(projectId: number, supplier: SupplierInput): Observable<Supplier> {
    return this.api.post<Supplier>(`projects/${projectId}/suppliers`, supplier);
  }

  update(projectId: number, id: number, supplier: SupplierInput): Observable<Supplier> {
    return this.api.patch<Supplier>(`projects/${projectId}/suppliers/${id}`, supplier);
  }

  remove(projectId: number, id: number): Observable<void> {
    return this.api.delete<void>(`projects/${projectId}/suppliers/${id}`);
  }
}
