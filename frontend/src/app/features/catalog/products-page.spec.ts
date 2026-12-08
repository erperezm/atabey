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
  sale_price: null,
  active,
  photo: null,
});

describe('ProductsPage', () => {
  let fixture: ComponentFixture<ProductsPage>;
  let http: HttpTestingController;
  const root = () => fixture.nativeElement as HTMLElement;
  const button = (text: string) =>
    [...root().querySelectorAll('button')].find((b) => b.textContent?.includes(text));

  const page = (list: Product[], current = 1, last = 1) => ({
    data: list,
    meta: { current_page: current, last_page: last, per_page: 25, total: list.length },
  });
  const categories = [{ id: 1, name: 'Fungicides' }];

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
    http.expectOne('api/projects/4/categories').flush(categories);
    http.expectOne(listUrl()).flush(page(list));
    fixture.detectChanges();
  }

  /** The list request: the address of the endpoint with its query. */
  const listUrl = (query = 'sort=code&direction=asc&page=1') => `api/projects/4/products?${query}`;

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

  it('shows the photo as a thumbnail and a placeholder when there is none', () => {
    open(['products.view'], [{ ...product(1, 'A1'), photo: 'v1' }, product(2, 'B2')]);

    const rows = root().querySelectorAll('tbody tr');
    expect(rows[0].querySelector('img')?.getAttribute('src')).toBe(
      'api/projects/4/products/1/photo?v=v1',
    );
    expect(rows[1].querySelector('img')).toBeNull();
    expect(rows[1].querySelector('.placeholder')).not.toBeNull();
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
    http.expectOne(listUrl()).flush(page([product(2, 'B2', false)]));
  });

  it('searches by text and category, starting from the first page', () => {
    open(['products.view']);

    const q = root().querySelector('#q') as HTMLInputElement;
    q.value = 'cop';
    q.dispatchEvent(new Event('input'));
    const select = root().querySelector('#filter-category') as HTMLSelectElement;
    select.value = select.options[1].value;
    select.dispatchEvent(new Event('change'));

    http
      .expectOne(listUrl('q=cop&category_id=1&sort=code&direction=asc&page=1'))
      .flush(page([product(1, 'A1')]));
  });

  it('sorts by a column and reverses it on a second click', () => {
    open(['products.view']);

    (root().querySelectorAll('th button')[1] as HTMLButtonElement).click();
    http.expectOne(listUrl('sort=name&direction=asc&page=1')).flush(page([product(1, 'A1')]));
    fixture.detectChanges();
    expect(root().querySelectorAll('th')[2].getAttribute('aria-sort')).toBe('ascending');

    (root().querySelectorAll('th button')[1] as HTMLButtonElement).click();
    http.expectOne(listUrl('sort=name&direction=desc&page=1')).flush(page([]));
  });

  it('moves between pages', () => {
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
        { provide: ProjectPermissions, useValue: { can: () => false } },
      ],
    });
    http = TestBed.inject(HttpTestingController);
    fixture = TestBed.createComponent(ProductsPage);
    fixture.detectChanges();
    http.expectOne('api/projects/4/categories').flush(categories);
    http.expectOne(listUrl()).flush(page([product(1, 'A1')], 1, 2));
    fixture.detectChanges();

    expect(root().textContent).toContain('Page 1 of 2');
    button('Next')?.click();
    http.expectOne(listUrl('sort=code&direction=asc&page=2')).flush(page([product(3, 'C3')], 2, 2));
    fixture.detectChanges();

    expect(root().textContent).toContain('C3');
    expect((button('Next') as HTMLButtonElement).disabled).toBe(true);
  });

  it('says that nothing matches when a search finds no product', () => {
    open(['products.view']);

    const q = root().querySelector('#q') as HTMLInputElement;
    q.value = 'zzz';
    q.dispatchEvent(new Event('input'));
    (root().querySelector('.filters button[type="submit"]') as HTMLButtonElement).click();
    http.expectOne(listUrl('q=zzz&sort=code&direction=asc&page=1')).flush(page([]));
    fixture.detectChanges();

    expect(root().textContent).toContain('No product matches the search.');
  });

  it('says so when there are no products', () => {
    open(['products.view'], []);

    expect(root().textContent).toContain('There are no products yet.');
  });
});
