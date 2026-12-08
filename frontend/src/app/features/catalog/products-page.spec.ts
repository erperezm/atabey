import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { ComponentFixture, TestBed } from '@angular/core/testing';
import { ActivatedRoute, convertToParamMap, provideRouter } from '@angular/router';

import { translocoTesting } from '../../../testing/transloco-testing';
import { ProjectPermissions } from '../../core/projects/project-permissions';
import { Product } from './products-api';
import { ProductsPage } from './products-page';

const product = (id: number, code: string, active = true): Product => ({
  id,
  code,
  name: `Product ${code}`,
  category: { id: 1, name: 'Fungicides' },
  unit: { id: 1, name: 'Bottle', symbol: 'btl' },
  weight_per_unit: null,
  itbis_applies: true,
  tracks_expiry: false,
  min_stock: '0.000',
  profit_percent: null,
  active,
});

describe('ProductsPage', () => {
  let fixture: ComponentFixture<ProductsPage>;
  let http: HttpTestingController;
  const root = () => fixture.nativeElement as HTMLElement;
  const button = (text: string) =>
    [...root().querySelectorAll('button')].find((b) => b.textContent?.includes(text));

  function open(allowed: string[], list: Product[] = [product(1, 'A1'), product(2, 'B2', false)]) {
    TestBed.configureTestingModule({
      imports: [ProductsPage, translocoTesting],
      providers: [
        provideHttpClient(),
        provideHttpClientTesting(),
        provideRouter([]),
        {
          provide: ActivatedRoute,
          useValue: { snapshot: { paramMap: convertToParamMap({ id: '4' }) } },
        },
        { provide: ProjectPermissions, useValue: { can: (p: string) => allowed.includes(p) } },
      ],
    });
    http = TestBed.inject(HttpTestingController);
    fixture = TestBed.createComponent(ProductsPage);
    fixture.detectChanges();
    http.expectOne('api/projects/4/products').flush(list);
    fixture.detectChanges();
  }

  afterEach(() => http.verify());

  it('lists products with category, unit and whether they are active', () => {
    open(['products.view']);

    const rows = root().querySelectorAll('tbody tr');
    expect(rows.length).toBe(2);
    expect(rows[0].textContent).toContain('A1');
    expect(rows[0].textContent).toContain('Fungicides');
    expect(rows[0].textContent).toContain('btl');
    expect(rows[1].textContent).toContain('Inactive');
  });

  it('offers no add, edit or delete to someone who can only read', () => {
    open(['products.view']);

    expect(root().querySelector('a[href$="/products/new"]')).toBeNull();
    expect(root().querySelector('tbody a')).toBeNull();
    expect(button('Delete')).toBeUndefined();
  });

  it('links to the form to add and to edit', () => {
    open(['products.view', 'products.create', 'products.update']);

    expect(root().querySelector('a[href$="/projects/4/products/new"]')).not.toBeNull();
    expect(root().querySelector('tbody a[href$="/projects/4/products/1"]')).not.toBeNull();
  });

  it('asks for confirmation before deleting', () => {
    open(['products.view', 'products.delete']);

    button('Delete')?.click();
    fixture.detectChanges();
    http.expectNone({ method: 'DELETE', url: 'api/projects/4/products/1' });
    button('Confirm delete')?.click();

    http.expectOne({ method: 'DELETE', url: 'api/projects/4/products/1' }).flush(null);
    http.expectOne('api/projects/4/products').flush([product(2, 'B2', false)]);
  });

  it('says so when there are no products', () => {
    open(['products.view'], []);

    expect(root().textContent).toContain('There are no products yet.');
  });
});
