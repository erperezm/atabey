import { ComponentFixture, TestBed } from '@angular/core/testing';

import { translocoTesting } from '../../../testing/transloco-testing';
import { VoidPanel } from './void-panel';

describe('VoidPanel', () => {
  let fixture: ComponentFixture<VoidPanel>;
  let reasons: string[];
  const root = () => fixture.nativeElement as HTMLElement;
  const button = (text: string) =>
    [...root().querySelectorAll('button')].find((b) => b.textContent?.trim() === text)!;
  const type = (value: string) => {
    const input = root().querySelector('input') as HTMLInputElement;
    input.value = value;
    input.dispatchEvent(new Event('input'));
  };

  beforeEach(() => {
    TestBed.configureTestingModule({ imports: [VoidPanel, translocoTesting] });
    fixture = TestBed.createComponent(VoidPanel);
    reasons = [];
    fixture.componentInstance.confirmed.subscribe((r) => reasons.push(r));
    fixture.detectChanges();
  });

  it('starts as a single Void button without a reason box', () => {
    expect(button('Void')).toBeTruthy();
    expect(root().querySelector('input')).toBeNull();
  });

  it('asks why and reports the trimmed reason once it is long enough', () => {
    button('Void').click();
    fixture.detectChanges();
    type('  Wrong customer ');
    button('Confirm void').click();

    expect(reasons).toEqual(['Wrong customer']);
  });

  it('does not report a reason that is too short and says why', () => {
    button('Void').click();
    fixture.detectChanges();
    type(' ab ');
    button('Confirm void').click();
    fixture.detectChanges();

    expect(reasons).toEqual([]);
    expect(root().textContent).toContain('Say why you void it');
  });

  it('shows what the server said and goes back to one button when cancelled', () => {
    fixture.componentRef.setInput('error', 'Already sold');
    button('Void').click();
    fixture.detectChanges();
    expect(root().textContent).toContain('Already sold');

    button('Cancel').click();
    fixture.detectChanges();
    expect(root().querySelector('input')).toBeNull();
  });
});
