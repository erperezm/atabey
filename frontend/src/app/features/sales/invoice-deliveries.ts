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
import { DatePipe } from '@angular/common';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import { FormControl, ReactiveFormsModule, Validators } from '@angular/forms';
import { TranslocoPipe } from '@jsverse/transloco';
import { Observable } from 'rxjs';

import { CanDirective } from '../../core/projects/can.directive';
import { Delivery, DeliveriesApi } from './deliveries-api';

/**
 * What happened when the invoice was sent to the customer (ATB-13.8): each delivery with its
 * channel, address, time and result. A seller can send it again, to the preferred channels or to
 * one email address, and retry what failed. The sending itself is done by the server, from its queue.
 */
@Component({
  selector: 'app-invoice-deliveries',
  imports: [ReactiveFormsModule, TranslocoPipe, CanDirective, DatePipe],
  templateUrl: './invoice-deliveries.html',
  styleUrl: './invoice-deliveries.scss',
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class InvoiceDeliveries implements OnInit {
  private readonly api = inject(DeliveriesApi);
  private readonly destroyRef = inject(DestroyRef);

  readonly projectId = input.required<number>();
  readonly saleId = input.required<number>();

  protected readonly deliveries = signal<Delivery[] | null>(null);
  protected readonly failed = signal(false);
  protected readonly busy = signal(false);
  protected readonly error = signal<string | null>(null);
  protected readonly email = new FormControl('', {
    nonNullable: true,
    validators: [Validators.required, Validators.email],
  });

  ngOnInit(): void {
    this.load();
  }

  protected sendAgain(): void {
    this.run(this.api.send(this.projectId(), this.saleId()));
  }

  protected sendTo(): void {
    if (this.email.invalid) {
      this.email.markAsTouched();
      return;
    }
    this.run(this.api.send(this.projectId(), this.saleId(), this.email.value));
    this.email.reset('');
  }

  protected retry(delivery: Delivery): void {
    this.run(this.api.retry(this.projectId(), this.saleId(), delivery.id));
  }

  private load(): void {
    this.api
      .list(this.projectId(), this.saleId())
      .pipe(takeUntilDestroyed(this.destroyRef))
      .subscribe({
        next: (list) => this.deliveries.set(list),
        error: () => this.failed.set(true),
      });
  }

  /** Runs a change and then shows the log again. */
  private run(change: Observable<unknown>): void {
    if (this.busy()) {
      return;
    }
    this.busy.set(true);
    this.error.set(null);
    change.pipe(takeUntilDestroyed(this.destroyRef)).subscribe({
      next: () => {
        this.busy.set(false);
        this.load();
      },
      error: (e: HttpErrorResponse) => {
        this.busy.set(false);
        this.error.set(e.error?.message ?? 'deliveries.error');
      },
    });
  }
}
