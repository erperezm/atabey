import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { ComponentFixture, TestBed } from '@angular/core/testing';
import { ActivatedRoute, Router, convertToParamMap, provideRouter } from '@angular/router';
import { MessageService } from 'primeng/api';

import { translocoTesting } from '../../../testing/transloco-testing';
import { CustomerFormPage } from './customer-form-page';
import { Customer } from './customers-api';

const existing: Customer = {
  id: 9,
  document_type: 'cedula',
  document_number: '00100000009',
  name: 'Juan Almonte',
  email: 'juan@example.com',
  phone: '+18095550101',
  whatsapp: '+18295550102',
  telegram: '@juan',
  preferred_channels: ['whatsapp', 'email'],
  credit_days: 15,
  credit_limit: '50000.00',
  suspend_after_days: 45,
  credit_suspended: false,
  active: true,
  is_internal: false,
};

describe('CustomerFormPage', () => {
  let fixture: ComponentFixture<CustomerFormPage>;
  let http: HttpTestingController;
  const root = () => fixture.nativeElement as HTMLElement;
  const field = (id: string) => root().querySelector(`#${id}`) as HTMLInputElement;
  const type = (id: string, value: string) => {
    field(id).value = value;
    field(id).dispatchEvent(new Event('input'));
  };

  function open(customerId: string | null, customer?: Customer) {
    TestBed.configureTestingModule({
      imports: [CustomerFormPage, translocoTesting],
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
                customerId === null ? { id: '4' } : { id: '4', customerId },
              ),
            },
          },
        },
      ],
    });
    http = TestBed.inject(HttpTestingController);
    fixture = TestBed.createComponent(CustomerFormPage);
    fixture.detectChanges();
    if (customerId !== null)
      http.expectOne(`api/projects/4/customers/${customerId}`).flush(customer ?? null);
    fixture.detectChanges();
  }

  afterEach(() => http.verify());

  it('creates a customer with only a name, sending the empty fields as none', () => {
    open(null);
    const navigate = vi.spyOn(TestBed.inject(Router), 'navigate').mockResolvedValue(true);
    type('name', '  Cliente de mostrador ');
    (root().querySelector('form') as HTMLFormElement).dispatchEvent(new Event('submit'));

    const request = http.expectOne({ method: 'POST', url: 'api/projects/4/customers' });
    expect(request.request.body).toMatchObject({
      document_type: null,
      document_number: null,
      name: 'Cliente de mostrador',
      email: null,
      phone: null,
      whatsapp: null,
      telegram: null,
      preferred_channels: [],
      credit_days: 0,
      credit_limit: null,
      suspend_after_days: 30,
    });
    request.flush({ ...existing, id: 10 });
    expect(navigate).toHaveBeenCalledWith(['/projects', 4, 'customers']);
  });

  it('sends the tax id, phones, channels and credit as typed', () => {
    open(null);
    vi.spyOn(TestBed.inject(Router), 'navigate').mockResolvedValue(true);
    const kind = field('document-type') as unknown as HTMLSelectElement;
    kind.value = 'cedula';
    kind.dispatchEvent(new Event('change'));
    type('document-number', '001-0000000-9');
    type('name', 'Juan');
    type('phone', '809-555-0101');
    type('whatsapp', '829 555 0102');
    type('credit-days', '15');
    type('credit-limit', '50000');
    const boxes = [...root().querySelectorAll('.channels input')] as HTMLInputElement[];
    boxes[2].click(); // email
    boxes[0].click(); // whatsapp, chosen after: the order offered is kept
    (root().querySelector('form') as HTMLFormElement).dispatchEvent(new Event('submit'));

    const request = http.expectOne({ method: 'POST', url: 'api/projects/4/customers' });
    expect(request.request.body).toMatchObject({
      document_type: 'cedula',
      document_number: '001-0000000-9',
      phone: '809-555-0101',
      whatsapp: '829 555 0102',
      preferred_channels: ['whatsapp', 'email'],
      credit_days: 15,
      credit_limit: 50000,
    });
    request.flush(existing);
  });

  it('sends the days that suspend credit, or null when it is left empty', () => {
    open(null);
    vi.spyOn(TestBed.inject(Router), 'navigate').mockResolvedValue(true);
    type('name', 'Juan');
    type('suspend-after-days', '');
    (root().querySelector('form') as HTMLFormElement).dispatchEvent(new Event('submit'));

    const request = http.expectOne({ method: 'POST', url: 'api/projects/4/customers' });
    expect(request.request.body).toMatchObject({ suspend_after_days: null });
    request.flush(existing);
  });

  it('does not send a form without a name', () => {
    open(null);
    (root().querySelector('form') as HTMLFormElement).dispatchEvent(new Event('submit'));

    http.expectNone('api/projects/4/customers');
  });

  it('loads the customer to edit, with its channels checked, and updates it', () => {
    open('9', existing);
    vi.spyOn(TestBed.inject(Router), 'navigate').mockResolvedValue(true);
    expect(field('name').value).toBe('Juan Almonte');
    expect(field('credit-limit').value).toBe('50000');
    expect(field('suspend-after-days').value).toBe('45');
    const boxes = [...root().querySelectorAll('.channels input')] as HTMLInputElement[];
    expect(boxes.map((b) => b.checked)).toEqual([true, false, true]);

    type('name', 'Juan A.');
    (root().querySelector('form') as HTMLFormElement).dispatchEvent(new Event('submit'));
    const request = http.expectOne({ method: 'PATCH', url: 'api/projects/4/customers/9' });
    expect(request.request.body).toMatchObject({ name: 'Juan A.', credit_limit: 50000 });
    request.flush(existing);
  });

  it('does not offer to deactivate the internal-use customer', () => {
    open('9', { ...existing, name: 'Internal use', is_internal: true });

    expect(root().textContent).toContain('cannot be deleted or deactivated');
    expect(root().querySelector('input[formControlName="active"]')).toBeNull();
  });

  it('offers to deactivate a regular customer', () => {
    open('9', existing);

    expect(root().querySelector('input[formControlName="active"]')).not.toBeNull();
  });

  it('shows the reason the server gives next to the field', () => {
    open(null);
    type('name', 'Juan');
    type('phone', '305-555-0100');
    (root().querySelector('form') as HTMLFormElement).dispatchEvent(new Event('submit'));
    http
      .expectOne({ method: 'POST', url: 'api/projects/4/customers' })
      .flush(
        { errors: { phone: ['The phone number is not valid.'] } },
        { status: 422, statusText: 'Unprocessable' },
      );
    fixture.detectChanges();

    expect(root().textContent).toContain('The phone number is not valid.');
  });

  it('says so when the customer cannot be loaded', () => {
    TestBed.configureTestingModule({
      imports: [CustomerFormPage, translocoTesting],
      providers: [
        provideHttpClient(),
        provideHttpClientTesting(),
        provideRouter([]),
        MessageService,
        {
          provide: ActivatedRoute,
          useValue: { snapshot: { paramMap: convertToParamMap({ id: '4', customerId: '9' }) } },
        },
      ],
    });
    http = TestBed.inject(HttpTestingController);
    fixture = TestBed.createComponent(CustomerFormPage);
    fixture.detectChanges();
    http
      .expectOne('api/projects/4/customers/9')
      .flush(null, { status: 404, statusText: 'Not Found' });
    fixture.detectChanges();

    expect(root().querySelector('[role="alert"]')?.textContent).toContain('could not be loaded');
  });
});
