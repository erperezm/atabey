import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { ComponentFixture, TestBed } from '@angular/core/testing';
import { ActivatedRoute, convertToParamMap, provideRouter } from '@angular/router';

import { translocoTesting } from '../../../testing/transloco-testing';
import { ProjectPermissions } from '../../core/projects/project-permissions';
import { ShrinkageReasonsPage } from './shrinkage-reasons-page';

const reasons = [
  { id: 1, name: 'Fungicides' },
  { id: 2, name: 'Seeds' },
];

describe('ShrinkageReasonsPage', () => {
  let fixture: ComponentFixture<ShrinkageReasonsPage>;
  let http: HttpTestingController;
  const root = () => fixture.nativeElement as HTMLElement;
  const button = (text: string) =>
    [...root().querySelectorAll('button')].find((b) => b.textContent?.includes(text));

  function open(allowed: string[]) {
    TestBed.configureTestingModule({
      imports: [ShrinkageReasonsPage, translocoTesting],
      providers: [
        provideHttpClient(),
        provideHttpClientTesting(),
        provideRouter([]),
        {
          provide: ActivatedRoute,
          useValue: { snapshot: { paramMap: convertToParamMap({ id: '4' }) } },
        },
        { provide: ProjectPermissions, useValue: { can: (p: string) => allowed.includes(p) } },
      ],
    });
    http = TestBed.inject(HttpTestingController);
    fixture = TestBed.createComponent(ShrinkageReasonsPage);
    fixture.detectChanges();
    http.expectOne('api/projects/4/shrinkage-reasons').flush(reasons);
    fixture.detectChanges();
  }

  afterEach(() => http.verify());

  it('lists the reasons and offers no buttons to someone who can only read', () => {
    open(['shrinkage_reasons.view']);

    expect(root().textContent).toContain('Fungicides');
    expect(root().textContent).toContain('Seeds');
    expect(root().querySelector('#new-name')).toBeNull();
    expect(button('Rename')).toBeUndefined();
    expect(button('Delete')).toBeUndefined();
  });

  it('adds a reason and reloads the list', () => {
    open(['shrinkage_reasons.view', 'shrinkage_reasons.create']);

    const input = root().querySelector('#new-name') as HTMLInputElement;
    input.value = ' Herbicides ';
    input.dispatchEvent(new Event('input'));
    (root().querySelector('button[type="submit"]') as HTMLButtonElement).click();

    const req = http.expectOne({ method: 'POST', url: 'api/projects/4/shrinkage-reasons' });
    expect(req.request.body).toEqual({ name: 'Herbicides' });
    req.flush({ id: 3, name: 'Herbicides' });
    http
      .expectOne('api/projects/4/shrinkage-reasons')
      .flush([...reasons, { id: 3, name: 'Herbicides' }]);
    fixture.detectChanges();

    expect(root().textContent).toContain('Herbicides');
  });

  it('shows the reason when the name already exists', () => {
    open(['shrinkage_reasons.view', 'shrinkage_reasons.create']);

    const input = root().querySelector('#new-name') as HTMLInputElement;
    input.value = 'Seeds';
    input.dispatchEvent(new Event('input'));
    (root().querySelector('button[type="submit"]') as HTMLButtonElement).click();
    http
      .expectOne({ method: 'POST', url: 'api/projects/4/shrinkage-reasons' })
      .flush(
        { errors: { name: ['The name has already been taken.'] } },
        { status: 422, statusText: 'x' },
      );
    fixture.detectChanges();

    expect(root().querySelector('[role="alert"]')?.textContent).toContain('already been taken');
  });

  it('renames a reason', () => {
    open(['shrinkage_reasons.view', 'shrinkage_reasons.update']);

    button('Rename')?.click();
    fixture.detectChanges();
    const input = root().querySelector('tbody input') as HTMLInputElement;
    expect(input.value).toBe('Fungicides');
    input.value = 'Chemicals';
    input.dispatchEvent(new Event('input'));
    button('Save')?.click();

    const req = http.expectOne({ method: 'PATCH', url: 'api/projects/4/shrinkage-reasons/1' });
    expect(req.request.body).toEqual({ name: 'Chemicals' });
    req.flush({ id: 1, name: 'Chemicals' });
    http.expectOne('api/projects/4/shrinkage-reasons').flush(reasons);
  });

  it('asks for confirmation before deleting', () => {
    open(['shrinkage_reasons.view', 'shrinkage_reasons.delete']);

    button('Delete')?.click();
    fixture.detectChanges();
    http.expectNone({ method: 'DELETE', url: 'api/projects/4/shrinkage-reasons/1' });
    button('Confirm delete')?.click();

    http.expectOne({ method: 'DELETE', url: 'api/projects/4/shrinkage-reasons/1' }).flush(null);
    http.expectOne('api/projects/4/shrinkage-reasons').flush([reasons[1]]);
  });
});
