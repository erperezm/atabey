import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { ComponentFixture, TestBed } from '@angular/core/testing';
import { ActivatedRoute, convertToParamMap, provideRouter } from '@angular/router';
import { TranslocoService } from '@jsverse/transloco';

import { translocoTesting } from '../../../testing/transloco-testing';
import { Account } from './accounts-api';
import { AccountsPage } from './accounts-page';

const accounts: Account[] = [
  {
    id: 1,
    code: '1103',
    name: 'Bancos RD$',
    name_en: 'Banks RD$',
    type: 'asset',
    parent_id: null,
    is_system: true,
    active: true,
  },
  {
    id: 2,
    code: '110301',
    name: 'Banco Popular',
    name_en: null,
    type: 'asset',
    parent_id: 1,
    is_system: false,
    active: true,
  },
];

describe('AccountsPage', () => {
  let fixture: ComponentFixture<AccountsPage>;
  let http: HttpTestingController;
  const root = () => fixture.nativeElement as HTMLElement;
  const button = (text: string) =>
    [...root().querySelectorAll('button')].find((b) => b.textContent?.includes(text));

  function open() {
    TestBed.configureTestingModule({
      imports: [AccountsPage, translocoTesting],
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
    fixture = TestBed.createComponent(AccountsPage);
    fixture.detectChanges();
    http.expectOne('api/projects/4/accounts').flush(accounts);
    fixture.detectChanges();
  }

  afterEach(() => http.verify());

  it('lists the accounts with the English label of the catalog and the name of the others', () => {
    open();

    expect(root().textContent).toContain('1103');
    expect(root().textContent).toContain('Banks RD$');
    expect(root().textContent).toContain('Banco Popular');
    expect(root().textContent).toContain('Asset');
  });

  it('shows the Spanish names when the interface is in Spanish', () => {
    open();

    TestBed.inject(TranslocoService).setActiveLang('es');
    fixture.detectChanges();

    expect(root().textContent).toContain('Bancos RD$');
    expect(root().textContent).toContain('Activo');
  });

  it('offers to delete only the accounts the admin added', () => {
    open();

    expect(button('Delete')?.getAttribute('aria-label')).toBe('Delete Banco Popular');
    expect(root().querySelectorAll('button[aria-label^="Delete"]').length).toBe(1);
  });

  it('adds a sub-account under its parent', () => {
    open();

    const set = (id: string, value: string) => {
      const field = root().querySelector(id) as HTMLInputElement | HTMLSelectElement;
      field.value = value;
      field.dispatchEvent(new Event(field instanceof HTMLSelectElement ? 'change' : 'input'));
    };
    set('#new-code', '110302');
    set('#new-name', ' Banco BHD ');
    set('#new-parent', '1');
    (root().querySelector('button[type="submit"]') as HTMLButtonElement).click();

    const req = http.expectOne({ method: 'POST', url: 'api/projects/4/accounts' });
    expect(req.request.body).toEqual({
      code: '110302',
      name: 'Banco BHD',
      name_en: null,
      parent_id: 1,
    });
    req.flush({ ...accounts[1], id: 3, code: '110302', name: 'Banco BHD' });
    http.expectOne('api/projects/4/accounts').flush(accounts);
  });

  it('shows the reason when the code is refused', () => {
    open();

    const code = root().querySelector('#new-code') as HTMLInputElement;
    code.value = '1103';
    code.dispatchEvent(new Event('input'));
    const name = root().querySelector('#new-name') as HTMLInputElement;
    name.value = 'Repeated';
    name.dispatchEvent(new Event('input'));
    (root().querySelector('button[type="submit"]') as HTMLButtonElement).click();
    http
      .expectOne({ method: 'POST', url: 'api/projects/4/accounts' })
      .flush(
        { errors: { code: ['The code has already been taken.'] } },
        { status: 422, statusText: 'x' },
      );
    fixture.detectChanges();

    expect(root().querySelector('[role="alert"]')?.textContent).toContain('already been taken');
  });

  it('switches an account off', () => {
    open();

    (
      root().querySelector('button[aria-label="Switch off Banks RD$"]') as HTMLButtonElement
    ).click();

    const req = http.expectOne({ method: 'PATCH', url: 'api/projects/4/accounts/1' });
    expect(req.request.body).toEqual({ name: 'Bancos RD$', name_en: 'Banks RD$', active: false });
    req.flush({ ...accounts[0], active: false });
    http.expectOne('api/projects/4/accounts').flush(accounts);
  });

  it('renames an account', () => {
    open();

    (root().querySelector('button[aria-label="Edit Banks RD$"]') as HTMLButtonElement).click();
    fixture.detectChanges();
    const name = root().querySelector('tbody input') as HTMLInputElement;
    expect(name.value).toBe('Bancos RD$');
    name.value = 'Bancos en pesos';
    name.dispatchEvent(new Event('input'));
    button('Save')?.click();

    const req = http.expectOne({ method: 'PATCH', url: 'api/projects/4/accounts/1' });
    expect(req.request.body).toEqual({
      name: 'Bancos en pesos',
      name_en: 'Banks RD$',
      active: true,
    });
    req.flush({ ...accounts[0], name: 'Bancos en pesos' });
    http.expectOne('api/projects/4/accounts').flush(accounts);
  });

  it('asks for confirmation before deleting', () => {
    open();

    button('Delete')?.click();
    fixture.detectChanges();
    http.expectNone({ method: 'DELETE', url: 'api/projects/4/accounts/2' });
    button('Confirm delete')?.click();

    http.expectOne({ method: 'DELETE', url: 'api/projects/4/accounts/2' }).flush(null);
    http.expectOne('api/projects/4/accounts').flush([accounts[0]]);
  });
});
