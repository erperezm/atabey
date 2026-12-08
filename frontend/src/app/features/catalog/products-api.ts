import { Injectable, inject } from '@angular/core';
import { Observable } from 'rxjs';

import { ApiClient } from '../../core/http/api-client';
import { Category } from './categories-api';
import { Unit } from './units-api';

/** A product as the API answers it (ATB-3.3). Decimals arrive as strings to keep their digits. */
export interface Product {
  id: number;
  code: string;
  name: string;
  category: Pick<Category, 'id' | 'name'>;
  unit: Unit;
  weight_per_unit: string | null;
  itbis_applies: boolean;
  tracks_expiry: boolean;
  min_stock: string;
  /** Empty: the project's default percentage applies. */
  profit_percent: string | null;
  active: boolean;
}

/** What the form sends. */
export interface ProductInput {
  code: string;
  name: string;
  category_id: number;
  unit_id: number;
  weight_per_unit: number | null;
  itbis_applies: boolean;
  tracks_expiry: boolean;
  min_stock: number;
  profit_percent: number | null;
  active: boolean;
}

/** Products of a project. */
@Injectable({ providedIn: 'root' })
export class ProductsApi {
  private readonly api = inject(ApiClient);

  list(projectId: number): Observable<Product[]> {
    return this.api.get<Product[]>(`projects/${projectId}/products`);
  }

  get(projectId: number, id: number): Observable<Product> {
    return this.api.get<Product>(`projects/${projectId}/products/${id}`);
  }

  create(projectId: number, product: ProductInput): Observable<Product> {
    return this.api.post<Product>(`projects/${projectId}/products`, product);
  }

  update(projectId: number, id: number, product: ProductInput): Observable<Product> {
    return this.api.patch<Product>(`projects/${projectId}/products/${id}`, product);
  }

  remove(projectId: number, id: number): Observable<void> {
    return this.api.delete<void>(`projects/${projectId}/products/${id}`);
  }
}
