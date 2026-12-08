import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { ComponentFixture, TestBed } from '@angular/core/testing';
import { ActivatedRoute, convertToParamMap, provideRouter } from '@angular/router';

import { translocoTesting } from '../../../testing/transloco-testing';
import { SupplierStatement } from './payables-api';
import { SupplierStatementPage } from './supplier-statement-page';

const statement: SupplierStatement = {
  supplier: { id: 3, name: 'Agro Import SRL', document_number: '131234569' },
  from: null,
  to: null,
  currencies: [
    { currency: 'DOP', opening: '0.00', invoiced: '3000.00', paid: '500.00', closing: '2500.00' },
  ],
  lines: [
    {
      date: '2026-12-01',
      type: 'invoice',
      document: 'PUR-000001',
      reference: 'A-1001',
      currency: 'DOP',
      charge: '3000.00',
      payment: '0.00',
      balance: '3000.00',
    },
    {
      date: '2026-12-05',
      type: 'payment',
      document: 'SPY-000001',
      reference: 'TRF-889',
      currency: 'DOP',
      charge: '0.00',
      payment: '500.00',
      balance: '2500.00',
    },
  ],
};

describe('SupplierStatementPage', () => {
  let fixture: ComponentFixture<SupplierStatementPage>;
  let http: HttpTestingController;
  const root = () => fixture.nativeElement as HTMLElement;

  beforeEach(() => {
    TestBed.configureTestingModule({
      imports: [SupplierStatementPage, translocoTesting],
      providers: [
        provideHttpClient(),
        provideHttpClientTesting(),
        provideRouter([]),
        {
          provide: ActivatedRoute,
          useValue: { snapshot: { paramMap: convertToParamMap({ id: '4', supplierId: '3' }) } },
        },
      ],
    });
    http = TestBed.inject(HttpTestingController);
    fixture = TestBed.createComponent(SupplierStatementPage);
    fixture.detectChanges();
  });

  afterEach(() => http.verify());

  it('shows the balance per currency and every movement with its running balance', () => {
    http.expectOne('api/projects/4/suppliers/3/statement').flush(statement);
    fixture.detectChanges();

    expect(root().querySelector('h1')!.textContent).toContain('Agro Import SRL');
    expect(root().querySelector('.summary tbody')!.textContent).toContain('2500.00');
    const rows = root().querySelectorAll('table:not(.summary) tbody tr');
    expect(rows.length).toBe(2);
    expect(rows[1].textContent).toContain('SPY-000001');
    expect(rows[1].textContent).toContain('2500.00');
  });

  it('asks for the range typed', () => {
    http.expectOne('api/projects/4/suppliers/3/statement').flush(statement);
    fixture.detectChanges();

    const from = root().querySelector<HTMLInputElement>('#from')!;
    from.value = '2026-12-01';
    from.dispatchEvent(new Event('input'));
    root().querySelector('form')!.dispatchEvent(new Event('submit'));

    http.expectOne('api/projects/4/suppliers/3/statement?from=2026-12-01').flush(statement);
  });

  it('says so when the statement cannot be loaded', () => {
    http
      .expectOne('api/projects/4/suppliers/3/statement')
      .flush({}, { status: 500, statusText: 'Server Error' });
    fixture.detectChanges();

    expect(root().querySelector('[role=alert]')!.textContent).toContain('could not be loaded');
  });
});
