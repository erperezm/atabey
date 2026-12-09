import { provideHttpClient } from '@angular/common/http';
import { ComponentFixture, TestBed } from '@angular/core/testing';

import { translocoTesting } from '../../../testing/transloco-testing';
import { ExportLinks } from './export-links';

describe('ExportLinks', () => {
  let fixture: ComponentFixture<ExportLinks>;
  const links = () =>
    Array.from((fixture.nativeElement as HTMLElement).querySelectorAll<HTMLAnchorElement>('a'));

  beforeEach(() => {
    TestBed.configureTestingModule({
      imports: [ExportLinks, translocoTesting],
      providers: [provideHttpClient()],
    });
    fixture = TestBed.createComponent(ExportLinks);
    fixture.componentRef.setInput('path', 'projects/4/reports/product-profitability');
    fixture.componentRef.setInput('query', { from: '2026-12-01', to: '', category_id: null });
  });

  it('links to the Excel and PDF files with the filters that are set', () => {
    fixture.detectChanges();

    const [excel, pdf] = links();
    expect(excel.getAttribute('href')).toBe(
      'api/projects/4/reports/product-profitability?from=2026-12-01&format=xlsx',
    );
    expect(pdf.getAttribute('href')).toBe(
      'api/projects/4/reports/product-profitability?from=2026-12-01&format=pdf',
    );
  });

  it('follows the filters when they change', () => {
    fixture.detectChanges();
    fixture.componentRef.setInput('query', { to: '2026-12-09' });
    fixture.detectChanges();

    expect(links()[0].getAttribute('href')).toContain('to=2026-12-09&format=xlsx');
  });
});
