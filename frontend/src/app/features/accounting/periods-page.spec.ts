import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { ComponentFixture, TestBed } from '@angular/core/testing';
import { ActivatedRoute, convertToParamMap, provideRouter } from '@angular/router';

import { translocoTesting } from '../../../testing/transloco-testing';
import { PeriodsPage } from './periods-page';

const closed = { month: '2026-10', closed_at: '2026-11-03T14:00:00+00:00' };

describe('PeriodsPage', () => {
  let fixture: ComponentFixture<PeriodsPage>;
  let http: HttpTestingController;
  const root = () => fixture.nativeElement as HTMLElement;
  const url = 'api/projects/4/accounting-periods';

  beforeEach(() => {
    TestBed.configureTestingModule({
      imports: [PeriodsPage, translocoTesting],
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
    fixture = TestBed.createComponent(PeriodsPage);
    fixture.detectChanges();
    http.expectOne(url).flush({ data: [closed] });
    fixture.detectChanges();
  });

  afterEach(() => http.verify());

  function typeMonth(value: string) {
    const input = root().querySelector<HTMLInputElement>('#month')!;
    input.value = value;
    input.dispatchEvent(new Event('input'));
    fixture.detectChanges();
  }

  it('lists the closed months', () => {
    expect(root().querySelector('tbody')!.textContent).toContain('2026-10');
    expect(root().querySelector('tbody')!.textContent).toContain('2026-11-03');
  });

  it('closes the month typed and reloads the list', () => {
    typeMonth('2026-09');
    root().querySelector('form')!.dispatchEvent(new Event('submit'));

    const post = http.expectOne(url);
    expect(post.request.method).toBe('POST');
    expect(post.request.body).toEqual({ month: '2026-09' });
    post.flush(
      { month: '2026-09', closed_at: '2026-12-09T10:00:00+00:00' },
      { status: 201, statusText: 'Created' },
    );
    http
      .expectOne(url)
      .flush({ data: [closed, { month: '2026-09', closed_at: '2026-12-09T10:00:00+00:00' }] });
    fixture.detectChanges();

    expect(root().querySelectorAll('tbody tr').length).toBe(2);
  });

  it('does not send a month that is not a month', () => {
    typeMonth('');
    expect(root().querySelector<HTMLButtonElement>('button[type=submit]')!.disabled).toBe(true);
  });

  it('shows what the server objected to', () => {
    typeMonth('2026-12');
    root().querySelector('form')!.dispatchEvent(new Event('submit'));
    http
      .expectOne(url)
      .flush(
        { errors: { month: ['A month can only be closed once it has ended.'] } },
        { status: 422, statusText: 'Unprocessable' },
      );
    fixture.detectChanges();

    expect(root().querySelector('[role=alert]')!.textContent).toContain('once it has ended');
  });

  it('reopens a month', () => {
    root().querySelector<HTMLButtonElement>('tbody button')!.click();

    const del = http.expectOne(`${url}/2026-10`);
    expect(del.request.method).toBe('DELETE');
    del.flush(null, { status: 204, statusText: 'No Content' });
    http.expectOne(url).flush({ data: [] });
    fixture.detectChanges();

    expect(root().querySelector('tbody')).toBeNull();
  });
});
