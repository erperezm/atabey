import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { TestBed } from '@angular/core/testing';

import { ApiClient } from './api-client';

describe('ApiClient', () => {
  let api: ApiClient;
  let http: HttpTestingController;

  beforeEach(() => {
    TestBed.configureTestingModule({
      providers: [provideHttpClient(), provideHttpClientTesting()],
    });
    api = TestBed.inject(ApiClient);
    http = TestBed.inject(HttpTestingController);
  });

  afterEach(() => http.verify());

  it('prefixes paths with the API base URL', () => {
    api.get('health').subscribe();
    http.expectOne('/api/health').flush({});
  });

  it('tolerates a leading slash in the path', () => {
    api.get('/health').subscribe();
    http.expectOne('/api/health').flush({});
  });

  it('sends query values and skips null and undefined ones', () => {
    api.get('products', { page: 2, search: 'urea', empty: null, missing: undefined }).subscribe();
    const req = http.expectOne((r) => r.url === '/api/products');
    expect(req.request.params.get('page')).toBe('2');
    expect(req.request.params.get('search')).toBe('urea');
    expect(req.request.params.has('empty')).toBe(false);
    expect(req.request.params.has('missing')).toBe(false);
    req.flush([]);
  });

  it.each([
    ['post', 'POST'],
    ['put', 'PUT'],
    ['patch', 'PATCH'],
  ] as const)('%s sends the body with the %s verb', (method, verb) => {
    api[method]('products/1', { name: 'Urea' }).subscribe();
    const req = http.expectOne('/api/products/1');
    expect(req.request.method).toBe(verb);
    expect(req.request.body).toEqual({ name: 'Urea' });
    req.flush({});
  });

  it('delete uses the DELETE verb', () => {
    api.delete('products/1').subscribe();
    const req = http.expectOne('/api/products/1');
    expect(req.request.method).toBe('DELETE');
    req.flush({});
  });
});
