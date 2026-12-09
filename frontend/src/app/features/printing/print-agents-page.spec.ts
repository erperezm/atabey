import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { ComponentFixture, TestBed } from '@angular/core/testing';
import { ActivatedRoute, convertToParamMap, provideRouter } from '@angular/router';

import { translocoTesting } from '../../../testing/transloco-testing';
import { PrintAgent } from './print-agents-api';
import { PrintAgentsPage } from './print-agents-page';

const agent = (over: Partial<PrintAgent>): PrintAgent => ({
  id: 1,
  alias: 'Counter',
  format: 'ticket',
  status: 'paired',
  pairing_expires_at: null,
  paired_at: '2026-12-09T10:00:00Z',
  online: false,
  last_seen_at: null,
  revoked_at: null,
  ...over,
});

describe('PrintAgentsPage', () => {
  let fixture: ComponentFixture<PrintAgentsPage>;
  let http: HttpTestingController;
  const root = () => fixture.nativeElement as HTMLElement;
  const button = (text: string) =>
    Array.from(root().querySelectorAll('button')).find((b) =>
      b.textContent?.includes(text),
    ) as HTMLButtonElement;
  const url = 'api/projects/4/print-agents';

  /** Answers the list the page asks for on load and after every change. */
  const list = (agents: PrintAgent[]) => {
    http.expectOne(url).flush(agents);
    fixture.detectChanges();
  };

  beforeEach(() => {
    TestBed.configureTestingModule({
      imports: [PrintAgentsPage, translocoTesting],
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
    fixture = TestBed.createComponent(PrintAgentsPage);
    fixture.detectChanges();
  });

  afterEach(() => http.verify());

  it('says there is no agent yet', () => {
    list([]);
    expect(root().textContent).toContain('No agent is paired yet.');
  });

  it('pairs a new agent and shows its code once', () => {
    list([]);
    (root().querySelector('#new-alias') as HTMLInputElement).value = 'Counter';
    (root().querySelector('#new-alias') as HTMLInputElement).dispatchEvent(new Event('input'));
    button('Pair a new agent').click();

    const req = http.expectOne({ method: 'POST', url });
    expect(req.request.body).toEqual({ alias: 'Counter', format: 'ticket' });
    req.flush({ ...agent({ status: 'pending' }), pairing_code: 'ABCD2345' });
    list([agent({ status: 'pending' })]);

    expect(root().textContent).toContain('ABCD2345');
    button('Done').click();
    fixture.detectChanges();
    expect(root().textContent).not.toContain('ABCD2345');
  });

  it('does not send an empty name', () => {
    list([]);
    button('Pair a new agent').click();
    http.expectNone({ method: 'POST', url });
  });

  it('offers a new code only while the agent is not paired', () => {
    list([agent({ id: 1, status: 'paired' }), agent({ id: 2, alias: 'Old', status: 'expired' })]);
    expect(root().querySelectorAll('button').length).toBeGreaterThan(0);
    expect(
      Array.from(root().querySelectorAll('button')).filter((b) =>
        b.textContent?.includes('New code'),
      ),
    ).toHaveLength(1);
  });

  it('cuts an agent off only on the second tap', () => {
    list([agent({})]);
    button('Cut off').click();
    fixture.detectChanges();
    http.expectNone({ method: 'POST', url: `${url}/1/revoke` });

    button('Tap again to cut off').click();
    http.expectOne({ method: 'POST', url: `${url}/1/revoke` }).flush(agent({ status: 'revoked' }));
    list([agent({ status: 'revoked' })]);
    expect(root().textContent).toContain('Cut off');
  });

  it('renames an agent', () => {
    list([agent({})]);
    button('Rename').click();
    fixture.detectChanges();
    const input = root().querySelector('input[aria-label]') as HTMLInputElement;
    input.value = 'Back office';
    input.dispatchEvent(new Event('input'));
    button('Save').click();

    const req = http.expectOne({ method: 'PATCH', url: `${url}/1` });
    expect(req.request.body).toEqual({ alias: 'Back office', format: 'ticket' });
    req.flush(agent({ alias: 'Back office' }));
    list([agent({ alias: 'Back office' })]);
    expect(root().textContent).toContain('Back office');
  });

  it('shows whether a paired agent is online', () => {
    list([agent({ id: 1, online: true }), agent({ id: 2, alias: 'Back', online: false })]);
    expect(root().textContent).toContain('Online');
    expect(root().textContent).toContain('Offline');
  });

  it('tells when the list cannot be loaded', () => {
    http.expectOne(url).flush({}, { status: 500, statusText: 'Server Error' });
    fixture.detectChanges();
    expect(root().textContent).toContain('The agents could not be loaded.');
  });
});
