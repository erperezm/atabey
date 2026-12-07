import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { TestBed } from '@angular/core/testing';

import { MembersApi } from './members-api';

describe('MembersApi', () => {
  let http: HttpTestingController;
  let api: MembersApi;

  beforeEach(() => {
    TestBed.configureTestingModule({
      providers: [provideHttpClient(), provideHttpClientTesting()],
    });
    http = TestBed.inject(HttpTestingController);
    api = TestBed.inject(MembersApi);
  });

  afterEach(() => http.verify());

  it('lists, adds and changes the role of members of one project', () => {
    api.list(4).subscribe();
    expect(http.expectOne('api/projects/4/members').request.method).toBe('GET');

    api.add(4, { email: 'a@example.com', role: 'viewer' }).subscribe();
    const add = http.expectOne('api/projects/4/members');
    expect(add.request.method).toBe('POST');
    expect(add.request.body).toEqual({ email: 'a@example.com', role: 'viewer' });

    api.changeRole(4, 9, 'admin').subscribe();
    const change = http.expectOne('api/projects/4/members/9');
    expect(change.request.method).toBe('PATCH');
    expect(change.request.body).toEqual({ role: 'admin' });
  });
});
