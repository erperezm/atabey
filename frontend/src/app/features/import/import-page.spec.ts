import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { ComponentFixture, TestBed } from '@angular/core/testing';
import { ActivatedRoute, convertToParamMap, provideRouter } from '@angular/router';

import { translocoTesting } from '../../../testing/transloco-testing';
import { ImportReport } from './import-api';
import { ImportPage } from './import-page';

const clean: ImportReport = {
  simulated: true,
  saved: false,
  counts: {
    suppliers: { created: 1, existing: 0 },
    purchases: { created: 2, existing: 1 },
  },
  problems: [],
};

describe('ImportPage', () => {
  let fixture: ComponentFixture<ImportPage>;
  let http: HttpTestingController;
  const root = () => fixture.nativeElement as HTMLElement;
  const button = (text: string) =>
    Array.from(root().querySelectorAll('button')).find((b) =>
      b.textContent?.includes(text),
    ) as HTMLButtonElement;

  /** Puts a file in the input the way the browser does. */
  const pick = () => {
    const input = root().querySelector('#planilla') as HTMLInputElement;
    const file = new File(['x'], 'planilla.xlsx');
    // jsdom has no DataTransfer, so the input is given the file list directly.
    Object.defineProperty(input, 'files', {
      configurable: true,
      value: { length: 1, item: () => file },
    });
    input.dispatchEvent(new Event('change'));
    fixture.detectChanges();
  };

  beforeEach(() => {
    TestBed.configureTestingModule({
      imports: [ImportPage, translocoTesting],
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
    fixture = TestBed.createComponent(ImportPage);
    fixture.detectChanges();
  });

  afterEach(() => http.verify());

  it('cannot check or import before a file is chosen', () => {
    expect(button('Check the file').disabled).toBe(true);
    expect(button('Import').disabled).toBe(true);
  });

  it('checks the file as a simulation and shows what it would create', () => {
    pick();
    button('Check the file').click();

    const req = http.expectOne('api/projects/4/import/planilla');
    expect((req.request.body as FormData).get('simulate')).toBe('1');
    req.flush(clean);
    fixture.detectChanges();

    expect(root().textContent).toContain('The file is fine');
    expect(root().textContent).toContain('Suppliers');
    expect(button('Import').disabled).toBe(false);
  });

  it('imports for real only after a clean check, and then says it was saved', () => {
    pick();
    button('Check the file').click();
    http.expectOne('api/projects/4/import/planilla').flush(clean);
    fixture.detectChanges();

    button('Import').click();
    const req = http.expectOne('api/projects/4/import/planilla');
    expect((req.request.body as FormData).get('simulate')).toBe('0');
    req.flush({ ...clean, simulated: false, saved: true });
    fixture.detectChanges();

    expect(root().textContent).toContain('The planilla was imported.');
    expect(button('Import').disabled).toBe(true);
  });

  it('lists each problem with its sheet and row and does not allow importing', () => {
    pick();
    button('Check the file').click();
    http.expectOne('api/projects/4/import/planilla').flush({
      ...clean,
      problems: [{ sheet: 'Compras', row: 3, message: 'The supplier is unknown.' }],
    });
    fixture.detectChanges();

    expect(root().textContent).toContain('Compras');
    expect(root().textContent).toContain('row 3');
    expect(root().textContent).toContain('The supplier is unknown.');
    expect(button('Import').disabled).toBe(true);
  });

  it('forgets the report when another file is chosen', () => {
    pick();
    button('Check the file').click();
    http.expectOne('api/projects/4/import/planilla').flush(clean);
    fixture.detectChanges();

    pick();

    expect(root().querySelector('.report')).toBeNull();
    expect(button('Import').disabled).toBe(true);
  });

  it('shows the answer of the API when it refuses', () => {
    pick();
    button('Check the file').click();
    http
      .expectOne('api/projects/4/import/planilla')
      .flush(
        { message: 'The file is not a readable .xlsx spreadsheet.' },
        { status: 422, statusText: 'x' },
      );
    fixture.detectChanges();

    expect(root().querySelector('[role=alert]')?.textContent).toContain('not a readable');
  });
});
