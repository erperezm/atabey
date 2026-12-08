import {
  ChangeDetectionStrategy,
  Component,
  DestroyRef,
  OnInit,
  inject,
  signal,
} from '@angular/core';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import { FormBuilder, ReactiveFormsModule } from '@angular/forms';
import { ActivatedRoute, RouterLink } from '@angular/router';
import { TranslocoPipe } from '@jsverse/transloco';
import { InputTextModule } from 'primeng/inputtext';

import { ReceivablesApi, CustomerStatement } from './receivables-api';

/** A customer's credit invoices, collections and balance over a date range (ATB-11.3). */
@Component({
  selector: 'app-customer-statement-page',
  imports: [ReactiveFormsModule, RouterLink, TranslocoPipe, InputTextModule],
  templateUrl: './customer-statement-page.html',
  styleUrl: './customer-statement-page.scss',
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class CustomerStatementPage implements OnInit {
  private readonly api = inject(ReceivablesApi);
  private readonly destroyRef = inject(DestroyRef);
  private readonly route = inject(ActivatedRoute).snapshot.paramMap;
  protected readonly projectId = Number(this.route.get('id'));
  protected readonly customerId = Number(this.route.get('customerId'));

  protected readonly statement = signal<CustomerStatement | null>(null);
  protected readonly failed = signal(false);
  protected readonly range = inject(FormBuilder).nonNullable.group({ from: '', to: '' });
  protected readonly listLink = ['/projects', this.projectId, 'receivables'];

  ngOnInit(): void {
    this.load();
  }

  protected load(): void {
    this.failed.set(false);
    const { from, to } = this.range.getRawValue();
    this.api
      .statement(this.projectId, this.customerId, from, to)
      .pipe(takeUntilDestroyed(this.destroyRef))
      .subscribe({ next: (s) => this.statement.set(s), error: () => this.failed.set(true) });
  }
}
