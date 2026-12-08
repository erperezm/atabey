import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { ComponentFixture, TestBed } from '@angular/core/testing';
import { ActivatedRoute, Router, convertToParamMap, provideRouter } from '@angular/router';
import { MessageService } from 'primeng/api';

import { translocoTesting } from '../../../testing/transloco-testing';
import { SupplierFormPage } from './supplier-form-page';
import { Supplier } from './suppliers-api';

const existing: Supplier = {
  id: 9,
  document_type: 'rnc',
  document_number: '131234569',
  name: 'Agro Sur',
  contact_name: 'Rosa',
  phone: '809-555-0100',
  email: null,
  currency: 'USD',
  credit_days: 30,
  lead_time_days: 5,
  active: true,
};

describe('SupplierFormPage', () => {
  let fixture: ComponentFixture<SupplierFormPage>;
  let http: HttpTestingController;
  const root = () => fixture.nativeElement as HTMLElement;
  const field = (id: string) => root().querySelector(`#${id}`) as HTMLInputElement;
  const type = (id: string, value: string) => {
    field(id).value = value;
    field(id).dispatchEvent(new Event('input'));
  };

  function open(supplierId: string | null, supplier?: Supplier) {
    TestBed.configureTestingModule({
      imports: [SupplierFormPage, translocoTesting],
      providers: [
        provideHttpClient(),
        provideHttpClientTesting(),
        provideRouter([]),
        MessageService,
        {
          provide: ActivatedRoute,
          useValue: {
            snapshot: {
              paramMap: convertToParamMap(
                supplierId === null ? { id: '4' } : { id: '4', supplierId },
              ),
            },
          },
        },
      ],
    });
    http = TestBed.inject(HttpTestingController);
    fixture = TestBed.createComponent(SupplierFormPage);
    fixture.detectChanges();
    if (supplierId !== null)
      http.expectOne(`api/projects/4/suppliers/${supplierId}`).flush(supplier ?? null);
    fixture.detectChanges();
  }

  afterEach(() => http.verify());

  it('creates a supplier, sending empty optional fields as none, and goes back to the list', () => {
    open(null);
    const navigate = vi.spyOn(TestBed.inject(Router), 'navigate').mockResolvedValue(true);
    type('document-number', '1-31-23456-9');
    type('name', '  Agro Sur ');
    (root().querySelector('form') as HTMLFormElement).dispatchEvent(new Event('submit'));

    const request = http.expectOne({ method: 'POST', url: 'api/projects/4/suppliers' });
    expect(request.request.body).toMatchObject({
      document_type: 'rnc',
      document_number: '1-31-23456-9',
      name: 'Agro Sur',
      contact_name: null,
      phone: null,
      email: null,
      currency: 'DOP',
      credit_days: 0,
      lead_time_days: null,
    });
    request.flush({ ...existing, id: 10 });
    expect(navigate).toHaveBeenCalledWith(['/projects', 4, 'suppliers']);
  });

  it('does not send a form without a tax id or a name', () => {
    open(null);
    (root().querySelector('form') as HTMLFormElement).dispatchEvent(new Event('submit'));

    http.expectNone('api/projects/4/suppliers');
  });

  it('loads the supplier to edit and updates it', () => {
    open('9', existing);
    vi.spyOn(TestBed.inject(Router), 'navigate').mockResolvedValue(true);
    expect(field('name').value).toBe('Agro Sur');
    expect(field('credit-days').value).toBe('30');
    expect(root().textContent).toContain('Active (can be used');

    type('name', 'Agro Norte');
    (root().querySelector('form') as HTMLFormElement).dispatchEvent(new Event('submit'));
    const request = http.expectOne({ method: 'PATCH', url: 'api/projects/4/suppliers/9' });
    expect(request.request.body).toMatchObject({ name: 'Agro Norte', lead_time_days: 5 });
    request.flush(existing);
  });

  it('shows the reason the server gives next to the field', () => {
    open(null);
    type('document-number', '131234560');
    type('name', 'Agro');
    (root().querySelector('form') as HTMLFormElement).dispatchEvent(new Event('submit'));
    http
      .expectOne({ method: 'POST', url: 'api/projects/4/suppliers' })
      .flush(
        { errors: { document_number: ['The RNC is not valid.'] } },
        { status: 422, statusText: 'Unprocessable' },
      );
    fixture.detectChanges();

    expect(root().textContent).toContain('The RNC is not valid.');
  });

  it('says so when the supplier cannot be loaded', () => {
    TestBed.configureTestingModule({
      imports: [SupplierFormPage, translocoTesting],
      providers: [
        provideHttpClient(),
        provideHttpClientTesting(),
        provideRouter([]),
        MessageService,
        {
          provide: ActivatedRoute,
          useValue: { snapshot: { paramMap: convertToParamMap({ id: '4', supplierId: '9' }) } },
        },
      ],
    });
    http = TestBed.inject(HttpTestingController);
    fixture = TestBed.createComponent(SupplierFormPage);
    fixture.detectChanges();
    http
      .expectOne('api/projects/4/suppliers/9')
      .flush(null, { status: 404, statusText: 'Not Found' });
    fixture.detectChanges();

    expect(root().querySelector('[role="alert"]')?.textContent).toContain('could not be loaded');
  });
});
