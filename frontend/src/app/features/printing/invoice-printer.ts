import { HttpErrorResponse } from '@angular/common/http';
import {
  ChangeDetectionStrategy,
  Component,
  DestroyRef,
  OnInit,
  inject,
  input,
  signal,
} from '@angular/core';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import { TranslocoPipe, TranslocoService } from '@jsverse/transloco';

import { Printer, PrintersApi } from './printers-api';

/**
 * Sends the invoice to a print agent (ATB-13.16). The printers come with the ones online first and
 * the user's default already chosen; the seller can pick another one for this invoice or make the
 * picked one their default. Its paper (ticket or letter) is the printer's own.
 */
@Component({
  selector: 'app-invoice-printer',
  imports: [TranslocoPipe],
  templateUrl: './invoice-printer.html',
  styleUrl: './invoice-printer.scss',
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class InvoicePrinter implements OnInit {
  private readonly api = inject(PrintersApi);
  private readonly transloco = inject(TranslocoService);
  private readonly destroyRef = inject(DestroyRef);

  readonly projectId = input.required<number>();
  readonly saleId = input.required<number>();

  protected readonly printers = signal<Printer[] | null>(null);
  protected readonly chosen = signal<number | null>(null);
  protected readonly busy = signal(false);
  protected readonly message = signal<string | null>(null);
  protected readonly error = signal<string | null>(null);

  ngOnInit(): void {
    this.api
      .list(this.projectId())
      .pipe(takeUntilDestroyed(this.destroyRef))
      .subscribe({
        next: (list) => {
          this.printers.set(list);
          this.chosen.set((list.find((p) => p.is_default) ?? list[0])?.id ?? null);
        },
        error: () => this.printers.set([]),
      });
  }

  protected choose(event: Event): void {
    this.chosen.set(Number((event.target as HTMLSelectElement).value));
    this.message.set(null);
  }

  protected isDefault(): boolean {
    return this.printers()?.find((p) => p.id === this.chosen())?.is_default === true;
  }

  protected send(): void {
    const id = this.chosen();
    if (id === null || this.busy()) {
      return;
    }
    this.run(this.api.send(this.projectId(), this.saleId(), id), () =>
      this.message.set(this.transloco.translate('invoicePrinter.sent')),
    );
  }

  protected makeDefault(): void {
    const id = this.chosen();
    if (id === null || this.busy()) {
      return;
    }
    this.run(this.api.setDefault(this.projectId(), id), () => {
      this.printers.update((list) => list?.map((p) => ({ ...p, is_default: p.id === id })) ?? null);
      this.message.set(this.transloco.translate('invoicePrinter.defaultSet'));
    });
  }

  private run(call: import('rxjs').Observable<unknown>, done: () => void): void {
    this.busy.set(true);
    this.error.set(null);
    this.message.set(null);
    call.pipe(takeUntilDestroyed(this.destroyRef)).subscribe({
      next: () => {
        this.busy.set(false);
        done();
      },
      error: (e: HttpErrorResponse) => {
        this.busy.set(false);
        this.error.set(e.error?.message ?? this.transloco.translate('invoicePrinter.error'));
      },
    });
  }
}
