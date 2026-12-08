import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { ComponentFixture, TestBed } from '@angular/core/testing';
import { ActivatedRoute, convertToParamMap, provideRouter } from '@angular/router';

import { translocoTesting } from '../../../testing/transloco-testing';
import { Account } from './accounts-api';
import { AccountMapping } from './account-mappings-api';
import { AccountMappingsPage } from './account-mappings-page';

const account = (id: number, code: string, name: string, type: Account['type'], active = true) =>
  ({ id, code, name, name_en: null, type, parent_id: null, is_system: true, active }) as Account;

const accounts = [
  account(1, '1101', 'Efectivo', 'asset'),
  account(2, '1103', 'Bancos', 'asset'),
  account(3, '1104', 'Bancos US$', 'asset', false),
  account(4, '4101', 'Ventas gravadas', 'income'),
];
const mappings: AccountMapping[] = [
  { role: 'cash', operation: 'money', type: 'asset', account_id: 1 },
  { role: 'sales_taxable', operation: 'sales', type: 'income', account_id: 4 },
];

describe('AccountMappingsPage', () => {
  let fixture: ComponentFixture<AccountMappingsPage>;
  let http: HttpTestingController;
  const root = () => fixture.nativeElement as HTMLElement;
  const select = (role: string) => root().querySelector(`#role-${role}`) as HTMLSelectElement;

  beforeEach(() => {
    TestBed.configureTestingModule({
      imports: [AccountMappingsPage, translocoTesting],
      providers: [
        provideHttpClient(),
        provideHttpClientTesting(),
        provideRouter([]),
        {
          provide: ActivatedRoute,
          useValue: { snapshot: { paramMap: convertToParamMap({ id: '4' }) } },
        },
      ],
    });
    http = TestBed.inject(HttpTestingController);
    fixture = TestBed.createComponent(AccountMappingsPage);
    fixture.detectChanges();
    http.expectOne('api/projects/4/accounts').flush(accounts);
    http.expectOne('api/projects/4/account-mappings').flush(mappings);
    fixture.detectChanges();
  });

  afterEach(() => http.verify());

  it('shows each job with its account, grouped by operation', () => {
    expect(root().textContent).toContain('Taxable sales');
    expect(root().textContent).toContain('Cash on hand');
    expect(select('cash').selectedOptions[0].textContent).toContain('1101 Efectivo');
  });

  it('offers only active accounts of the type of the job', () => {
    const options = [...select('cash').options].map((o) => o.textContent?.trim());

    expect(options).toEqual(['1101 Efectivo', '1103 Bancos']);
  });

  it('points a job at another account', () => {
    select('cash').value = '2';
    select('cash').dispatchEvent(new Event('change'));

    const req = http.expectOne({ method: 'PUT', url: 'api/projects/4/account-mappings/cash' });
    expect(req.request.body).toEqual({ account_id: 2 });
    req.flush({ ...mappings[0], account_id: 2 });
    fixture.detectChanges();

    expect(select('cash').selectedOptions[0].textContent).toContain('1103 Bancos');
  });

  it('shows the reason when the account is refused', () => {
    select('cash').value = '2';
    select('cash').dispatchEvent(new Event('change'));
    http
      .expectOne({ method: 'PUT', url: 'api/projects/4/account-mappings/cash' })
      .flush(
        { message: 'This job needs an account of type asset.' },
        { status: 422, statusText: 'x' },
      );
    fixture.detectChanges();

    expect(root().querySelector('[role="alert"]')?.textContent).toContain('needs an account');
  });
});
