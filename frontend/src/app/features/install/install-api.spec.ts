import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { TestBed } from '@angular/core/testing';

import { InstallApi, InstallForm } from './install-api';

describe('InstallApi', () => {
  let api: InstallApi;
  let http: HttpTestingController;

  beforeEach(() => {
    TestBed.configureTestingModule({
      providers: [provideHttpClient(), provideHttpClientTesting()],
    });
    api = TestBed.inject(InstallApi);
    http = TestBed.inject(HttpTestingController);
  });

  afterEach(() => http.verify());

  it('reads the status without a token', () => {
    api.status().subscribe();
    const req = http.expectOne('api/install/status');
    expect(req.request.method).toBe('GET');
    expect(req.request.headers.has('X-Install-Token')).toBe(false);
    req.flush({});
  });

  it('sends the token in a header, never in the URL or the body', () => {
    api.requirements('secret-token').subscribe();
    const req = http.expectOne('api/install/requirements');
    expect(req.request.headers.get('X-Install-Token')).toBe('secret-token');
    expect(JSON.stringify(req.request.body)).not.toContain('secret-token');
    req.flush({});
  });

  it('posts the database data to test it', () => {
    const database = { host: 'h', port: 3306, database: 'd', username: 'u', password: 'p' };
    api.testDatabase('t', database).subscribe();
    const req = http.expectOne('api/install/database');
    expect(req.request.body).toEqual(database);
    expect(req.request.headers.get('X-Install-Token')).toBe('t');
    req.flush({});
  });

  it('posts the whole form to install', () => {
    const form: InstallForm = {
      database: { host: 'h', port: 3306, database: 'd', username: 'u', password: 'p' },
      app_url: 'https://example.com',
      locale: 'es',
      admin: { name: 'A', email: 'a@example.com', password: 'abcdefghi1' },
    };
    api.install('t', form).subscribe();
    const req = http.expectOne('api/install');
    expect(req.request.method).toBe('POST');
    expect(req.request.body).toEqual(form);
    req.flush({});
  });

  it('posts to the update endpoint', () => {
    api.update('t').subscribe();
    const req = http.expectOne('api/install/update');
    expect(req.request.headers.get('X-Install-Token')).toBe('t');
    req.flush({});
  });
});
