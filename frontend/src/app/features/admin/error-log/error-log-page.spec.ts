import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { ComponentFixture, TestBed } from '@angular/core/testing';

import { translocoTesting } from '../../../../testing/transloco-testing';
import { ErrorLogPage } from './error-log-page';

describe('ErrorLogPage', () => {
  let fixture: ComponentFixture<ErrorLogPage>;
  let http: HttpTestingController;

  const text = () => (fixture.nativeElement as HTMLElement).textContent ?? '';

  beforeEach(() => {
    TestBed.configureTestingModule({
      imports: [ErrorLogPage, translocoTesting],
      providers: [provideHttpClient(), provideHttpClientTesting()],
    });
    http = TestBed.inject(HttpTestingController);
    fixture = TestBed.createComponent(ErrorLogPage);
    fixture.detectChanges();
  });

  afterEach(() => http.verify());

  it('lists the latest errors with their details', () => {
    http.expectOne('api/admin/error-log').flush({
      data: [
        {
          timestamp: '2026-12-07T09:00:00-04:00',
          level: 'CRITICAL',
          message: 'Database is gone',
          details: '#0 /app/Foo.php(12): bar()',
        },
        {
          timestamp: '2026-12-07T08:00:00-04:00',
          level: 'ERROR',
          message: 'No details',
          details: '',
        },
      ],
    });
    fixture.detectChanges();

    expect(text()).toContain('Database is gone');
    expect(text()).toContain('CRITICAL');
    expect(text()).toContain('#0 /app/Foo.php(12): bar()');
    expect(fixture.nativeElement.querySelectorAll('details').length).toBe(1);
  });

  it('says so when there are no errors', () => {
    http.expectOne('api/admin/error-log').flush({ data: [] });
    fixture.detectChanges();

    expect(text()).toContain('No errors');
  });

  it('shows a message when the log cannot be loaded', () => {
    http.expectOne('api/admin/error-log').flush({}, { status: 500, statusText: 'x' });
    fixture.detectChanges();

    expect(fixture.nativeElement.querySelector('[role="alert"]')).not.toBeNull();
  });

  it('asks the server again when refreshed', () => {
    http.expectOne('api/admin/error-log').flush({ data: [] });
    fixture.detectChanges();

    fixture.nativeElement.querySelector('button').click();

    http.expectOne('api/admin/error-log').flush({ data: [] });
  });
});
