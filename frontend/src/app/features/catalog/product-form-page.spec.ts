import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { ComponentFixture, TestBed } from '@angular/core/testing';
import { ActivatedRoute, Router, convertToParamMap, provideRouter } from '@angular/router';
import { MessageService } from 'primeng/api';

import { ProjectPermissions } from '../../core/projects/project-permissions';
import { translocoTesting } from '../../../testing/transloco-testing';
import { ProductFormPage } from './product-form-page';
import { Product, ProductPricing } from './products-api';

const categories = [{ id: 1, name: 'Fungicides' }];
const units = [{ id: 7, name: 'Bottle', symbol: 'btl' }];

const pricing: ProductPricing = {
  settings: {
    profit_method: 'margin',
    profit_percent: '30.00',
    percent_from: 'project',
    itbis_rate: '18.00',
    prices_include_itbis: false,
  },
  cost: { latest: '20.0000', average: '17.5000' },
  suggested: { published: '28.5714', net: '28.5714', itbis: '5.1429', final: '33.7143' },
  price: null,
};
const history = [
  {
    id: 2,
    date: '2026-12-08T14:30:00+00:00',
    user: { id: 1, name: 'Ana' },
    event: 'updated',
    old_price: '100.00',
    new_price: '120.00',
  },
];
const pricingRequest = () => (r: { url: string }) => r.url === 'api/projects/4/products/9/pricing';

const existing: Product = {
  id: 9,
  code: 'FUN-1',
  name: 'Copper',
  category: categories[0],
  unit: units[0],
  weight_per_unit: '0.120',
  itbis_applies: true,
  tracks_expiry: true,
  min_stock: '10.000',
  profit_percent: '45.00',
  sale_price: null,
  active: true,
  photo: null,
};

describe('ProductFormPage', () => {
  let fixture: ComponentFixture<ProductFormPage>;
  let http: HttpTestingController;
  const root = () => fixture.nativeElement as HTMLElement;
  const field = (id: string) => root().querySelector(`#${id}`) as HTMLInputElement;
  const type = (id: string, value: string) => {
    field(id).value = value;
    field(id).dispatchEvent(new Event('input'));
  };
  const choose = (id: string, value: string) => {
    const select = field(id) as unknown as HTMLSelectElement;
    select.value = [...select.options].find((o) => o.text.includes(value))!.value;
    select.dispatchEvent(new Event('change'));
  };

  function open(productId: string | null, product?: Product, cats = categories, us = units) {
    TestBed.configureTestingModule({
      imports: [ProductFormPage, translocoTesting],
      providers: [
        provideHttpClient(),
        provideHttpClientTesting(),
        provideRouter([]),
        MessageService,
        { provide: ProjectPermissions, useValue: { can: () => true } },
        {
          provide: ActivatedRoute,
          useValue: {
            snapshot: {
              paramMap: convertToParamMap(
                productId === null ? { id: '4' } : { id: '4', productId },
              ),
            },
          },
        },
      ],
    });
    http = TestBed.inject(HttpTestingController);
    fixture = TestBed.createComponent(ProductFormPage);
    fixture.detectChanges();
    http.expectOne('api/projects/4/categories').flush(cats);
    http.expectOne('api/projects/4/units').flush(us);
    if (productId !== null)
      http.expectOne(`api/projects/4/products/${productId}`).flush(product ?? null);
    if (productId === '9' && product) {
      http.expectOne(pricingRequest()).flush(pricing);
      http.expectOne('api/projects/4/products/9/price-history').flush({ data: history });
    }
    fixture.detectChanges();
  }

  afterEach(() => http.verify());

  it('creates a product and goes back to the list', () => {
    open(null);
    const navigate = vi.spyOn(TestBed.inject(Router), 'navigate').mockResolvedValue(true);

    type('code', 'FUN-1');
    type('name', 'Copper');
    choose('category', 'Fungicides');
    choose('unit', 'Bottle');
    type('min-stock', '5');
    (root().querySelector('button[type="submit"]') as HTMLButtonElement).click();

    const req = http.expectOne({ method: 'POST', url: 'api/projects/4/products' });
    expect(req.request.body).toMatchObject({
      code: 'FUN-1',
      name: 'Copper',
      category_id: 1,
      unit_id: 7,
      min_stock: 5,
      weight_per_unit: null,
      profit_percent: null,
      itbis_applies: true,
      tracks_expiry: false,
    });
    req.flush({ ...existing });
    expect(navigate).toHaveBeenCalledWith(['/projects', 4, 'products']);
  });

  it('does not send a product without code, name, category and unit', () => {
    open(null);

    (root().querySelector('button[type="submit"]') as HTMLButtonElement).click();

    http.expectNone({ method: 'POST', url: 'api/projects/4/products' });
  });

  it('shows the server’s reason when the code is taken', () => {
    open(null);

    type('code', 'FUN-1');
    type('name', 'Copper');
    choose('category', 'Fungicides');
    choose('unit', 'Bottle');
    (root().querySelector('button[type="submit"]') as HTMLButtonElement).click();
    http
      .expectOne({ method: 'POST', url: 'api/projects/4/products' })
      .flush(
        { errors: { code: ['The code has already been taken.'] } },
        { status: 422, statusText: 'x' },
      );
    fixture.detectChanges();

    expect(root().textContent).toContain('The code has already been taken.');
  });

  it('loads the product to edit and saves the changes', () => {
    open('9', existing);
    vi.spyOn(TestBed.inject(Router), 'navigate').mockResolvedValue(true);

    expect(field('code').value).toBe('FUN-1');
    expect(field('weight').value).toBe('0.12');
    expect(root().querySelector('input[formcontrolname="active"]')).not.toBeNull();
    type('name', 'Copper 100 ml');
    (root().querySelector('button[type="submit"]') as HTMLButtonElement).click();

    const req = http.expectOne({ method: 'PATCH', url: 'api/projects/4/products/9' });
    expect(req.request.body).toMatchObject({
      name: 'Copper 100 ml',
      profit_percent: 45,
      active: true,
    });
    req.flush(existing);
  });

  it('shows the photo of the product and uploads a new one', () => {
    open('9', { ...existing, photo: 'v1' });

    expect(root().querySelector('.photo img')?.getAttribute('src')).toBe(
      'api/projects/4/products/9/photo?v=v1',
    );

    const input = root().querySelector('#photo-file') as HTMLInputElement;
    const file = new File(['x'], 'corn.png', { type: 'image/png' });
    Object.defineProperty(input, 'files', { value: [file] });
    input.dispatchEvent(new Event('change'));

    const req = http.expectOne({ method: 'POST', url: 'api/projects/4/products/9/photo' });
    expect((req.request.body as FormData).get('photo')).toBe(file);
    req.flush({ ...existing, photo: 'v2' });
    fixture.detectChanges();

    expect(root().querySelector('.photo img')?.getAttribute('src')).toBe(
      'api/projects/4/products/9/photo?v=v2',
    );
  });

  it('shows why the server refused a photo', () => {
    open('9', existing);

    const input = root().querySelector('#photo-file') as HTMLInputElement;
    Object.defineProperty(input, 'files', { value: [new File(['x'], 'a.png')] });
    input.dispatchEvent(new Event('change'));
    http
      .expectOne({ method: 'POST', url: 'api/projects/4/products/9/photo' })
      .flush(
        { errors: { photo: ['The photo must be an image.'] } },
        { status: 422, statusText: 'x' },
      );
    fixture.detectChanges();

    expect(root().querySelector('.photo [role="alert"]')?.textContent).toContain(
      'must be an image',
    );
  });

  it('removes the photo', () => {
    open('9', { ...existing, photo: 'v1' });

    const remove = [...root().querySelectorAll('.photo button')].find((b) =>
      b.textContent?.includes('Remove photo'),
    ) as HTMLButtonElement;
    remove.click();
    http.expectOne({ method: 'DELETE', url: 'api/projects/4/products/9/photo' }).flush(null);
    fixture.detectChanges();

    expect(root().querySelector('.photo img')).toBeNull();
    expect(root().textContent).toContain('This product has no photo yet.');
  });

  it('offers no photo upload when creating a product', () => {
    open(null);

    expect(root().querySelector('#photo-file')).toBeNull();
  });

  it('tells the user to create categories and units first when there are none', () => {
    open(null, undefined, [], []);

    expect(root().textContent).toContain('A product needs a category and a unit');
  });

  it('shows the costs and the suggested price, and fills the price when it is used', () => {
    open('9', existing);

    expect(root().textContent).toContain('17.5000');
    expect(root().textContent).toContain('Suggested price: 28.5714 (30.00% margin)');
    [...root().querySelectorAll('button')]
      .find((b) => b.textContent?.includes('Use this price'))!
      .click();

    const request = http.expectOne(pricingRequest());
    expect(request.request.params.get('price')).toBe('28.5714');
    request.flush({
      ...pricing,
      price: {
        published: '28.5714',
        net: '28.5714',
        itbis: '5.1429',
        final: '33.7143',
        profit: { amount: '8.5714', margin: '30.00', markup: '42.86', below_cost: false },
      },
    });
    fixture.detectChanges();
    expect(field('sale-price').value).toBe('28.5714');
    expect(root().textContent).toContain('33.7143');
    expect(root().textContent).toContain('margin 30.00%');
  });

  it('warns when the price typed is below the cost', () => {
    open('9', existing);
    type('sale-price', '10');
    field('sale-price').dispatchEvent(new Event('change'));

    http.expectOne(pricingRequest()).flush({
      ...pricing,
      price: {
        published: '10.0000',
        net: '10.0000',
        itbis: '1.8000',
        final: '11.8000',
        profit: { amount: '-10.0000', margin: '-100.00', markup: '-50.00', below_cost: true },
      },
    });
    fixture.detectChanges();

    expect(root().textContent).toContain('This price is below the cost');
  });

  it('shows who changed the price and when', () => {
    open('9', existing);
    const text = (fixture.nativeElement as HTMLElement).querySelector('.history')!.textContent!;
    expect(text).toContain('Ana');
    expect(text).toContain('100.00');
    expect(text).toContain('120.00');
    expect(text).toContain('2026-12-08 14:30');
  });
});
