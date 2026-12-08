import {
  ChangeDetectionStrategy,
  Component,
  DestroyRef,
  OnInit,
  inject,
  signal,
} from '@angular/core';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import { FormControl, ReactiveFormsModule } from '@angular/forms';
import { ActivatedRoute, RouterLink } from '@angular/router';
import { TranslocoPipe } from '@jsverse/transloco';
import { InputTextModule } from 'primeng/inputtext';

import { ReceivableAging, ReceivablesApi } from './receivables-api';

/** What customers owe grouped by days overdue, per customer (ATB-11.4). */
@Component({
  selector: 'app-receivables-aging-page',
  imports: [ReactiveFormsModule, RouterLink, TranslocoPipe, InputTextModule],
  templateUrl: './receivables-aging-page.html',
  styleUrl: './receivables-aging-page.scss',
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class ReceivablesAgingPage implements OnInit {
  private readonly api = inject(ReceivablesApi);
  private readonly destroyRef = inject(DestroyRef);
  protected readonly projectId = Number(inject(ActivatedRoute).snapshot.paramMap.get('id'));

  protected readonly aging = signal<ReceivableAging | null>(null);
  protected readonly failed = signal(false);
  protected readonly asOf = new FormControl('', { nonNullable: true });
  protected readonly buckets = ['current', 'd1_30', 'd31_60', 'd61_90', 'd90_plus'] as const;
  protected readonly listLink = ['/projects', this.projectId, 'receivables'];

  ngOnInit(): void {
    this.load();
  }

  protected load(): void {
    this.failed.set(false);
    this.api
      .aging(this.projectId, this.asOf.value)
      .pipe(takeUntilDestroyed(this.destroyRef))
      .subscribe({ next: (aging) => this.aging.set(aging), error: () => this.failed.set(true) });
  }
}
