import { Injectable, inject } from '@angular/core';
import { Observable } from 'rxjs';

import { ApiClient } from '../../core/http/api-client';

/** Goods written off as lost, with the reason and (for those who may see costs) what they cost. */
export interface Shrinkage {
  id: number;
  created_at: string;
  batch: {
    id: number;
    batch_number: string | null;
    expiry_date: string | null;
    product: { id: number; code: string; name: string };
  };
  location: { id: number; name: string; warehouse: { id: number; name: string } };
  reason: { id: number; name: string };
  quantity: string;
  note: string | null;
  /** Set when the write-off was voided (ATB-9.1): the goods are back in the stock. */
  voided: { at: string | null; by: string | null; reason: string | null } | null;
  created_by: string | null;
  /** Only present when the user may see costs. */
  unit_cost?: string;
  total_cost?: string;
}

export interface ShrinkageInput {
  batch_id: number;
  location_id: number;
  shrinkage_reason_id: number;
  quantity: number;
  note: string | null;
}

export interface ShrinkageList {
  data: Shrinkage[];
  meta: { current_page: number; last_page: number; per_page: number; total: number };
}

/** Writing goods off as shrinkage (ATB-7.4). */
@Injectable({ providedIn: 'root' })
export class ShrinkageApi {
  private readonly api = inject(ApiClient);

  list(projectId: number, page = 1): Observable<ShrinkageList> {
    return this.api.get<ShrinkageList>(`projects/${projectId}/stock/shrinkages`, { page });
  }

  create(projectId: number, input: ShrinkageInput): Observable<Shrinkage> {
    return this.api.post<Shrinkage>(`projects/${projectId}/stock/shrinkages`, input);
  }

  /** Voids a write-off with a reason: the goods go back where they were taken from. */
  void(projectId: number, id: number, reason: string): Observable<Shrinkage> {
    return this.api.post<Shrinkage>(`projects/${projectId}/stock/shrinkages/${id}/void`, {
      reason,
    });
  }

  /** Deletes a voided write-off after review. */
  remove(projectId: number, id: number): Observable<void> {
    return this.api.delete<void>(`projects/${projectId}/stock/shrinkages/${id}`);
  }
}
