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
import { DatePipe } from '@angular/common';
import { TranslocoPipe, TranslocoService } from '@jsverse/transloco';
import { Observable, timer } from 'rxjs';

import { Printer, PrintJob, PrintersApi } from './printers-api';

/** How often the state of the jobs is read while one is waiting or printing. */
const JOBS_REFRESH_MS = 5_000;

/**
 * Sends the invoice to a print agent (ATB-13.16). The printers come with the ones online first and
 * the user's default already chosen; the seller can pick another one for this invoice or make the
 * picked one their default. Its paper (ticket or letter) is the printer's own.
 */
@Component({
  selector: 'app-invoice-printer',
  imports: [TranslocoPipe, DatePipe],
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
  protected readonly jobs = signal<PrintJob[]>([]);
  protected readonly chosen = signal<number | null>(null);
  protected readonly busy = signal(false);
  protected readonly message = signal<string | null>(null);
  protected readonly error = signal<string | null>(null);

  ngOnInit(): void {
    this.loadJobs();
    // While something is on its way to a printer, its state is read again every few seconds.
    timer(JOBS_REFRESH_MS, JOBS_REFRESH_MS)
      .pipe(takeUntilDestroyed(this.destroyRef))
      .subscribe(() => {
        if (this.jobs().some((j) => j.status === 'pending' || j.status === 'printing')) {
          this.loadJobs();
        }
      });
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

  /** The invoice was printed before, so sending it again makes a copy. */
  protected printedBefore(): boolean {
    return this.jobs().some((j) => j.status === 'printed');
  }

  protected aliasOf(job: PrintJob): string {
    return this.printers()?.find((p) => p.id === job.print_agent_id)?.alias ?? '';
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
    this.run(this.api.send(this.projectId(), this.saleId(), id), () => {
      this.message.set(this.transloco.translate('invoicePrinter.sent'));
      this.loadJobs();
    });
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

  private loadJobs(): void {
    this.api
      .jobs(this.projectId(), this.saleId())
      .pipe(takeUntilDestroyed(this.destroyRef))
      .subscribe({ next: (list) => this.jobs.set(list), error: () => undefined });
  }

  private run(call: Observable<unknown>, done: () => void): void {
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
