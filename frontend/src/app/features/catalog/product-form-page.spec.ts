import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { ComponentFixture, TestBed } from '@angular/core/testing';
import { ActivatedRoute, Router, convertToParamMap, provideRouter } from '@angular/router';
import { MessageService } from 'primeng/api';

import { ProjectPermissions } from '../../core/projects/project-permissions';
import { translocoTesting } from '../../../testing/transloco-testing';
import { ProductFormPage } from './product-form-page';
import { Product } from './products-api';

const categories = [{ id: 1, name: 'Fungicides' }];
const units = [{ id: 7, name: 'Bottle', symbol: 'btl' }];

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
});
