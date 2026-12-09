import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { ComponentFixture, TestBed } from '@angular/core/testing';

import { translocoTesting } from '../../../testing/transloco-testing';
import { InvoicePrinter } from './invoice-printer';
import { PrintJob, Printer } from './printers-api';

const printer = (over: Partial<Printer>): Printer => ({
  id: 1,
  alias: 'Counter',
  format: 'ticket',
  online: true,
  is_default: false,
  ...over,
});

describe('InvoicePrinter', () => {
  let fixture: ComponentFixture<InvoicePrinter>;
  let http: HttpTestingController;
  const root = () => fixture.nativeElement as HTMLElement;
  const button = (text: string) =>
    Array.from(root().querySelectorAll('button')).find((b) => b.textContent?.includes(text)) as
      HTMLButtonElement | undefined;

  const job = (over: Partial<PrintJob>): PrintJob => ({
    id: 9,
    print_agent_id: 1,
    status: 'printed',
    attempts: 1,
    is_copy: false,
    error: null,
    created_at: '2026-12-09T10:00:00Z',
    ...over,
  });

  const open = (list: Printer[], jobs: PrintJob[] = []) => {
    fixture = TestBed.createComponent(InvoicePrinter);
    fixture.componentRef.setInput('projectId', 4);
    fixture.componentRef.setInput('saleId', 5);
    fixture.detectChanges();
    http.expectOne('api/projects/4/sales/5/print-jobs').flush(jobs);
    http.expectOne('api/projects/4/printers').flush(list);
    fixture.detectChanges();
  };

  beforeEach(() => {
    TestBed.configureTestingModule({
      imports: [InvoicePrinter, translocoTesting],
      providers: [provideHttpClient(), provideHttpClientTesting()],
    });
    http = TestBed.inject(HttpTestingController);
  });

  afterEach(() => http.verify());

  it('says there is no printer yet', () => {
    open([]);
    expect(root().textContent).toContain('No printer is paired yet');
    expect(button('Send to printer')).toBeUndefined();
  });

  it('lists each printer with its paper and whether it is online, the default chosen', () => {
    open([
      printer({ id: 1, alias: 'Counter' }),
      printer({ id: 2, alias: 'Office', format: 'letter', online: false, is_default: true }),
    ]);

    const text = root().textContent!.replace(/\s+/g, ' ');
    expect(text).toContain('Counter · 80 mm ticket · online');
    expect(text).toContain('Office · Letter · offline · default');
    expect((root().querySelector('select') as HTMLSelectElement).value).toBe('2');
  });

  it('sends the invoice to the chosen printer', () => {
    open([printer({ id: 1 }), printer({ id: 2, alias: 'Office', is_default: true })]);
    const select = root().querySelector('select') as HTMLSelectElement;
    select.value = '1';
    select.dispatchEvent(new Event('change'));
    fixture.detectChanges();
    button('Send to printer')!.click();

    const req = http.expectOne({ method: 'POST', url: 'api/projects/4/sales/5/print-jobs' });
    expect(req.request.body).toEqual({ print_agent_id: 1 });
    req.flush(job({ status: 'pending' }));
    http.expectOne('api/projects/4/sales/5/print-jobs').flush([job({ status: 'pending' })]);
    fixture.detectChanges();
    expect(root().textContent).toContain('Sent to the printer.');
  });

  it('makes the chosen printer the default', () => {
    open([printer({ id: 1 }), printer({ id: 2, alias: 'Office', is_default: true })]);
    const select = root().querySelector('select') as HTMLSelectElement;
    select.value = '1';
    select.dispatchEvent(new Event('change'));
    fixture.detectChanges();
    button('Make my default')!.click();

    const req = http.expectOne({ method: 'PUT', url: 'api/projects/4/printers/default' });
    expect(req.request.body).toEqual({ print_agent_id: 1 });
    req.flush({ print_agent_id: 1 });
    fixture.detectChanges();

    expect(root().textContent).toContain('This is now your default printer.');
    expect(button('Make my default')).toBeUndefined();
  });

  it('shows what the server says when it cannot send', () => {
    open([printer({})]);
    button('Send to printer')!.click();
    http
      .expectOne({ method: 'POST', url: 'api/projects/4/sales/5/print-jobs' })
      .flush(
        { message: 'Choose a paired print agent.' },
        { status: 422, statusText: 'Unprocessable' },
      );
    fixture.detectChanges();

    expect(root().querySelector('[role=alert]')?.textContent).toContain(
      'Choose a paired print agent.',
    );
  });

  it('lists what was sent, with copies marked, and offers a reprint of a printed invoice', () => {
    open(
      [printer({})],
      [job({ id: 2, is_copy: true }), job({ id: 1, status: 'expired', created_at: null })],
    );
    const text = root().textContent!.replace(/\s+/g, ' ');

    expect(text).toContain('Counter · printed · copy');
    expect(text).toContain('Counter · expired, nobody took it');
    expect(button('Reprint (copy)')).toBeDefined();
  });

  it('keeps the plain send button while nothing was printed', () => {
    open([printer({})], [job({ status: 'failed', error: 'Out of paper' })]);

    expect(button('Send to printer')).toBeDefined();
    expect(root().textContent).toContain('Out of paper');
  });
});
