import { Injectable, inject } from '@angular/core';
import { Observable } from 'rxjs';

import { ApiClient } from '../../core/http/api-client';
import { Category } from './categories-api';
import { Unit } from './units-api';

/** A way of packing a product: a box of 10 base units (ATB-3.6). */
export interface Packaging {
  id: number;
  name: string;
  /** Base units in one package, as a decimal string. */
  factor: string;
  /** Own price in pesos, or null when it is the unit price times the factor. */
  sale_price: string | null;
}

/** What the packaging form sends. */
export interface PackagingInput {
  name: string;
  factor: number;
  sale_price: number | null;
}

/** A barcode of a product; no packaging means the base unit itself (ATB-3.7). */
export interface Barcode {
  id: number;
  code: string;
  packaging_id: number | null;
}

/** What a scanned code identifies. */
export interface BarcodeMatch {
  product: { id: number; code: string; name: string; unit: Pick<Unit, 'id' | 'name' | 'symbol'> };
  /** Null when the code is the barcode of one base unit. */
  packaging: Packaging | null;
}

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
  /** Price of one base unit as the project publishes it, or null while nobody set it (ATB-6.3). */
  sale_price: string | null;
  active: boolean;
  /** Version of the photo (changes with each upload), or null when there is none. */
  photo: string | null;
  /** Only in the answers for one product, smallest packaging first; the list leaves it out. */
  packagings?: Packaging[];
  /** Only in the answers for one product. */
  barcodes?: Barcode[];
}

/** What the list can be searched, filtered and sorted by (ATB-3.4). */
export interface ProductQuery {
  q?: string;
  category_id?: number | null;
  status?: 'active' | 'inactive' | '';
  sort?: 'code' | 'name' | 'category';
  direction?: 'asc' | 'desc';
  page?: number;
  per_page?: number;
  /** Also send each product's packagings, for screens that sell by the box. */
  with_packagings?: boolean;
}

/** One page of products with the totals the pager needs. */
export interface ProductPage {
  data: Product[];
  meta: { current_page: number; last_page: number; per_page: number; total: number };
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
  sale_price: number | null;
  active: boolean;
}

/** A price split into what the seller keeps, the ITBIS and what the customer pays (ATB-6.2). */
export interface PriceBreakdown {
  net: string;
  itbis: string;
  final: string;
}

/** What a price earns over the latest cost (ATB-6.3). */
export interface PriceProfit {
  amount: string;
  margin: string | null;
  markup: string | null;
  below_cost: boolean;
}

/** One change of the sale price, as `GET …/price-history` answers it (ATB-6.4). */
export interface PriceChange {
  id: number;
  date: string | null;
  user: { id: number; name: string } | null;
  /** `created` for the first price, `updated` for a change. */
  event: 'created' | 'updated';
  old_price: string | null;
  new_price: string | null;
}

/** Costs, suggested price and profit of a product, as `GET …/pricing` answers (ATB-6.1 to 6.3). */
export interface ProductPricing {
  settings: {
    profit_method: 'margin' | 'markup';
    profit_percent: string;
    percent_from: 'product' | 'project';
    itbis_rate: string;
    prices_include_itbis: boolean;
  };
  cost: { latest: string | null; average: string | null };
  /** From the latest cost; `published` is what to type as the sale price. Null without batches. */
  suggested: (PriceBreakdown & { published: string }) | null;
  /** The saved price, or the one being tried; null without any. */
  price: (PriceBreakdown & { published: string; profit: PriceProfit | null }) | null;
}

/** Products of a project. */
@Injectable({ providedIn: 'root' })
export class ProductsApi {
  private readonly api = inject(ApiClient);

  list(projectId: number, query: ProductQuery = {}): Observable<ProductPage> {
    // Empty filters are left out so the address stays short and the server applies no filter.
    return this.api.get<ProductPage>(`projects/${projectId}/products`, {
      ...query,
      q: query.q || undefined,
      status: query.status || undefined,
      with_packagings: query.with_packagings ? 1 : undefined,
    });
  }

  get(projectId: number, id: number): Observable<Product> {
    return this.api.get<Product>(`projects/${projectId}/products/${id}`);
  }

  /** Costs, the suggested price and the profit of the saved price or of `price` (ATB-6.1 to 6.3). */
  pricing(projectId: number, id: number, price?: number | null): Observable<ProductPricing> {
    return this.api.get<ProductPricing>(`projects/${projectId}/products/${id}/pricing`, {
      price: price ?? undefined,
    });
  }

  /** The changes of the sale price, newest first (ATB-6.4). Only for who may read the audit log. */
  priceHistory(projectId: number, id: number): Observable<{ data: PriceChange[] }> {
    return this.api.get<{ data: PriceChange[] }>(
      `projects/${projectId}/products/${id}/price-history`,
    );
  }

  create(projectId: number, product: ProductInput): Observable<Product> {
    return this.api.post<Product>(`projects/${projectId}/products`, product);
  }

  update(projectId: number, id: number, product: ProductInput): Observable<Product> {
    return this.api.patch<Product>(`projects/${projectId}/products/${id}`, product);
  }

  /** Address of the photo; the version in it makes the browser fetch a new one after a change. */
  photoUrl(projectId: number, product: Pick<Product, 'id' | 'photo'>): string | null {
    return product.photo === null
      ? null
      : `${this.api.url(`projects/${projectId}/products/${product.id}/photo`)}?v=${product.photo}`;
  }

  addPackaging(projectId: number, productId: number, input: PackagingInput): Observable<Packaging> {
    return this.api.post<Packaging>(
      `projects/${projectId}/products/${productId}/packagings`,
      input,
    );
  }

  updatePackaging(
    projectId: number,
    productId: number,
    id: number,
    input: PackagingInput,
  ): Observable<Packaging> {
    return this.api.patch<Packaging>(
      `projects/${projectId}/products/${productId}/packagings/${id}`,
      input,
    );
  }

  removePackaging(projectId: number, productId: number, id: number): Observable<void> {
    return this.api.delete<void>(`projects/${projectId}/products/${productId}/packagings/${id}`);
  }

  addBarcode(
    projectId: number,
    productId: number,
    code: string,
    packagingId: number | null,
  ): Observable<Barcode> {
    return this.api.post<Barcode>(`projects/${projectId}/products/${productId}/barcodes`, {
      code,
      packaging_id: packagingId,
    });
  }

  removeBarcode(projectId: number, productId: number, id: number): Observable<void> {
    return this.api.delete<void>(`projects/${projectId}/products/${productId}/barcodes/${id}`);
  }

  /** What a scanner reading identifies, or a 404 when nothing has that code. */
  lookupBarcode(projectId: number, code: string): Observable<BarcodeMatch> {
    return this.api.get<BarcodeMatch>(`projects/${projectId}/barcode-lookup`, { code });
  }

  uploadPhoto(projectId: number, id: number, file: File): Observable<Product> {
    const body = new FormData();
    body.append('photo', file);
    return this.api.post<Product>(`projects/${projectId}/products/${id}/photo`, body);
  }

  removePhoto(projectId: number, id: number): Observable<void> {
    return this.api.delete<void>(`projects/${projectId}/products/${id}/photo`);
  }

  remove(projectId: number, id: number): Observable<void> {
    return this.api.delete<void>(`projects/${projectId}/products/${id}`);
  }
}
