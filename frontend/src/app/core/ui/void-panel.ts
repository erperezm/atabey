import { ChangeDetectionStrategy, Component, input, output, signal } from '@angular/core';
import { TranslocoPipe } from '@jsverse/transloco';

/** Shortest reason the server accepts for a void. */
export const MIN_VOID_REASON = 3;

/**
 * The same way to void anything (ATB-9.1): a Void button that asks why, and only reports the
 * reason once it is long enough. The page that uses it calls the server and shows the result;
 * this only collects the reason, so every document voids the same way.
 */
@Component({
  selector: 'app-void-panel',
  imports: [TranslocoPipe],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    @if (!open()) {
      <button type="button" [disabled]="busy()" (click)="start()">
        {{ 'voiding.void' | transloco }}
      </button>
    } @else {
      <span class="void-panel">
        <input
          type="text"
          maxlength="255"
          autocomplete="off"
          [attr.aria-label]="'voiding.reason' | transloco"
          [placeholder]="'voiding.reason' | transloco"
          [value]="reason()"
          (input)="reason.set($any($event.target).value)"
        />
        <button type="button" [disabled]="busy()" (click)="confirm()">
          {{ 'voiding.confirm' | transloco }}
        </button>
        <button type="button" (click)="open.set(false)">{{ 'voiding.cancel' | transloco }}</button>
        @if (tooShort()) {
          <span class="error" role="alert">{{ 'voiding.reasonRequired' | transloco }}</span>
        } @else if (error(); as message) {
          <span class="error" role="alert">{{ message }}</span>
        }
      </span>
    }
  `,
  styles: `
    .void-panel {
      display: inline-flex;
      flex-wrap: wrap;
      gap: 0.5rem;
      align-items: center;
    }

    .error {
      color: var(--p-red-600, #b91c1c);
    }
  `,
})
export class VoidPanel {
  /** True while the page waits for the server. */
  readonly busy = input(false);
  /** What the server said when it refused, shown next to the reason. */
  readonly error = input<string | null>(null);
  /** The reason typed, trimmed, once it is long enough. */
  readonly confirmed = output<string>();

  protected readonly open = signal(false);
  protected readonly reason = signal('');
  protected readonly tooShort = signal(false);

  protected start(): void {
    this.reason.set('');
    this.tooShort.set(false);
    this.open.set(true);
  }

  protected confirm(): void {
    const reason = this.reason().trim();
    if (reason.length < MIN_VOID_REASON) {
      this.tooShort.set(true);
      return;
    }
    this.tooShort.set(false);
    this.confirmed.emit(reason);
  }
}
