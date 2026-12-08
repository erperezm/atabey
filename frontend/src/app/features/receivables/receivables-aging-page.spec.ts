import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { ComponentFixture, TestBed } from '@angular/core/testing';
import { ActivatedRoute, convertToParamMap, provideRouter } from '@angular/router';

import { translocoTesting } from '../../../testing/transloco-testing';
import { ReceivableAging } from './receivables-api';
import { ReceivablesAgingPage } from './receivables-aging-page';

const row = {
  customer: { id: 1, name: 'Colmado Rosa' },
  current: '20.00',
  d1_30: '40.00',
  d31_60: '60.00',
  d61_90: '80.00',
  d90_plus: '100.00',
  total: '300.00',
};

describe('ReceivablesAgingPage', () => {
  let fixture: ComponentFixture<ReceivablesAgingPage>;
  let http: HttpTestingController;
  const root = () => fixture.nativeElement as HTMLElement;

  function open(aging: ReceivableAging) {
    TestBed.configureTestingModule({
      imports: [ReceivablesAgingPage, translocoTesting],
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
    fixture = TestBed.createComponent(ReceivablesAgingPage);
    fixture.detectChanges();
    http.expectOne('api/projects/4/receivables/aging').flush(aging);
    fixture.detectChanges();
  }

  afterEach(() => http.verify());

  it('shows each customer by days overdue, with the totals', () => {
    open({ as_of: '2026-12-08', rows: [row], totals: { ...row, customer: null } });

    const cells = root().querySelector('tbody tr')!.textContent!;
    expect(cells).toContain('Colmado Rosa');
    for (const amount of ['20.00', '40.00', '60.00', '80.00', '100.00', '300.00']) {
      expect(cells).toContain(amount);
    }
    expect(root().querySelector('tfoot')!.textContent).toContain('300.00');
  });

  it('says so when nothing is owed', () => {
    open({ as_of: '2026-12-08', rows: [], totals: { ...row, customer: null } });

    expect(root().textContent).toContain('Nothing is owed.');
  });

  it('asks for another day when one is chosen', () => {
    open({ as_of: '2026-12-08', rows: [], totals: { ...row, customer: null } });

    const input = root().querySelector<HTMLInputElement>('#as-of')!;
    input.value = '2026-10-15';
    input.dispatchEvent(new Event('input'));
    root().querySelector('form')!.dispatchEvent(new Event('submit'));

    http
      .expectOne('api/projects/4/receivables/aging?as_of=2026-10-15')
      .flush({ as_of: '2026-10-15', rows: [row], totals: row });
  });
});
