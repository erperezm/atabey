import { HttpClient, provideHttpClient, withInterceptors } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { TestBed } from '@angular/core/testing';
import { TranslocoService } from '@jsverse/transloco';

import { translocoTesting } from '../../../testing/transloco-testing';
import { languageInterceptor } from './language-interceptor';

describe('languageInterceptor', () => {
  let http: HttpTestingController;

  beforeEach(() => {
    TestBed.configureTestingModule({
      imports: [translocoTesting],
      providers: [
        provideHttpClient(withInterceptors([languageInterceptor])),
        provideHttpClientTesting(),
      ],
    });
    http = TestBed.inject(HttpTestingController);
  });

  afterEach(() => http.verify());

  it('follows the language when it changes', () => {
    const transloco = TestBed.inject(TranslocoService);
    const client = TestBed.inject(HttpClient);

    client.get('api/a').subscribe();
    expect(http.expectOne('api/a').request.headers.get('Accept-Language')).toBe('en');

    transloco.setActiveLang('es');
    client.get('api/b').subscribe();
    expect(http.expectOne('api/b').request.headers.get('Accept-Language')).toBe('es');
  });
});
