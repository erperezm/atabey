import { HttpClient, provideHttpClient, withInterceptors } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { TestBed } from '@angular/core/testing';

import { credentialsInterceptor } from './credentials-interceptor';

describe('credentialsInterceptor', () => {
  it('sends cookies with every request', () => {
    TestBed.configureTestingModule({
      providers: [
        provideHttpClient(withInterceptors([credentialsInterceptor])),
        provideHttpClientTesting(),
      ],
    });
    const http = TestBed.inject(HttpTestingController);

    TestBed.inject(HttpClient).get('/api/health').subscribe();

    const req = http.expectOne('/api/health');
    expect(req.request.withCredentials).toBe(true);
    req.flush({});
    http.verify();
  });
});
