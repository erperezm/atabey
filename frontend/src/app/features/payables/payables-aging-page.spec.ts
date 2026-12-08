import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { ComponentFixture, TestBed } from '@angular/core/testing';
import { ActivatedRoute, convertToParamMap, provideRouter } from '@angular/router';

import { translocoTesting } from '../../../testing/transloco-testing';
import { Aging } from './payables-api';
import { PayablesAgingPage } from './payables-aging-page';

const row = {
  supplier: { id: 1, name: 'Agro Import SRL' },
  currency: 'DOP' as const,
  current: '20.00',
  d1_30: '40.00',
  d31_60: '60.00',
  d61_90: '80.00',
  d90_plus: '100.00',
  total: '300.00',
};

describe('PayablesAgingPage', () => {
  let fixture: ComponentFixture<PayablesAgingPage>;
  let http: HttpTestingController;
  const root = () => fixture.nativeElement as HTMLElement;

  function open(aging: Aging) {
    TestBed.configureTestingModule({
      imports: [PayablesAgingPage, translocoTesting],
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
    fixture = TestBed.createComponent(PayablesAgingPage);
    fixture.detectChanges();
    http.expectOne('api/projects/4/payables/aging').flush(aging);
    fixture.detectChanges();
  }

  afterEach(() => http.verify());

  it('shows each supplier by days overdue, with the totals', () => {
    open({ as_of: '2026-12-08', rows: [row], totals: [{ ...row, supplier: null }] });

    const cells = root().querySelector('tbody tr')!.textContent!;
    expect(cells).toContain('Agro Import SRL');
    for (const amount of ['20.00', '40.00', '60.00', '80.00', '100.00', '300.00']) {
      expect(cells).toContain(amount);
    }
    expect(root().querySelector('tfoot')!.textContent).toContain('300.00');
  });

  it('says so when nothing is owed', () => {
    open({ as_of: '2026-12-08', rows: [], totals: [] });

    expect(root().textContent).toContain('Nothing is owed.');
  });

  it('asks for another day when one is chosen', () => {
    open({ as_of: '2026-12-08', rows: [], totals: [] });

    const input = root().querySelector<HTMLInputElement>('#as-of')!;
    input.value = '2026-10-15';
    input.dispatchEvent(new Event('input'));
    root().querySelector('form')!.dispatchEvent(new Event('submit'));

    http
      .expectOne('api/projects/4/payables/aging?as_of=2026-10-15')
      .flush({ as_of: '2026-10-15', rows: [row], totals: [row] });
  });
});
