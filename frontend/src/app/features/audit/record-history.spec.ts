import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { Component, signal } from '@angular/core';
import { TestBed } from '@angular/core/testing';

import { translocoTesting } from '../../../testing/transloco-testing';
import { ProjectPermissions } from '../../core/projects/project-permissions';
import { RecordHistory } from './record-history';

@Component({
  imports: [RecordHistory],
  template: `<app-record-history [projectId]="4" type="project" [id]="4" />`,
})
class Host {}

describe('RecordHistory', () => {
  const allowed = signal(false);
  let http: HttpTestingController;

  function open() {
    TestBed.configureTestingModule({
      imports: [Host, translocoTesting],
      providers: [
        provideHttpClient(),
        provideHttpClientTesting(),
        { provide: ProjectPermissions, useValue: { can: () => allowed() } },
      ],
    });
    http = TestBed.inject(HttpTestingController);
    const fixture = TestBed.createComponent(Host);
    fixture.detectChanges();
    return fixture;
  }

  afterEach(() => http.verify());

  it('shows nothing and asks for nothing without permission', () => {
    allowed.set(false);
    const fixture = open();

    http.expectNone((r) => r.url.includes('audit-log'));
    expect(fixture.nativeElement.querySelector('section')).toBeNull();
  });

  it('asks for the history of this record once the user may read the log', async () => {
    allowed.set(false);
    const fixture = open();

    allowed.set(true);
    fixture.detectChanges();
    await fixture.whenStable();

    const req = http.expectOne((r) => r.url === 'api/projects/4/audit-log');
    expect(req.request.params.get('subject_type')).toBe('project');
    expect(req.request.params.get('subject_id')).toBe('4');
    req.flush({
      data: [
        {
          id: 1,
          date: '2026-12-08T10:00:00-04:00',
          user: { id: 2, name: 'Ana' },
          module: 'projects',
          action: 'updated',
          description: 'updated',
          subject: { type: 'project', id: 4 },
          old: { itbis_rate: '18.00' },
          new: { itbis_rate: '16.00' },
          properties: {},
        },
      ],
      meta: { current_page: 1, last_page: 1, per_page: 20, total: 1 },
    });
    fixture.detectChanges();

    expect(fixture.nativeElement.textContent).toContain('16.00');
  });
});
