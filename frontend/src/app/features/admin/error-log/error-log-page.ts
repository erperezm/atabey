import { DatePipe } from '@angular/common';
import {
  ChangeDetectionStrategy,
  Component,
  DestroyRef,
  OnInit,
  inject,
  signal,
} from '@angular/core';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import { TranslocoPipe } from '@jsverse/transloco';
import { ButtonModule } from 'primeng/button';

import { ApiClient } from '../../../core/http/api-client';

/** One error from the server's log (see `App\Logs\ErrorLogReader` in the backend). */
export interface ErrorLogEntry {
  /** ISO 8601 date and time with the server's offset. */
  timestamp: string;
  level: 'ERROR' | 'CRITICAL' | 'ALERT' | 'EMERGENCY';
  message: string;
  /** Stack trace and context, empty when the entry has none. */
  details: string;
}

/**
 * Latest application errors, for the platform administrator (ATB-0.14).
 *
 * The hosting has no console, so this is the way to see why something failed. The backend
 * refuses anyone who is not the platform administrator; this screen only shows the answer.
 */
@Component({
  selector: 'app-error-log-page',
  imports: [DatePipe, TranslocoPipe, ButtonModule],
  templateUrl: './error-log-page.html',
  styleUrl: './error-log-page.scss',
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class ErrorLogPage implements OnInit {
  private readonly api = inject(ApiClient);
  private readonly destroyRef = inject(DestroyRef);

  protected readonly entries = signal<ErrorLogEntry[] | null>(null);
  protected readonly failed = signal(false);

  ngOnInit(): void {
    this.reload();
  }

  protected reload(): void {
    this.failed.set(false);
    this.api
      .get<{ data: ErrorLogEntry[] }>('admin/error-log')
      .pipe(takeUntilDestroyed(this.destroyRef))
      .subscribe({
        next: (response) => this.entries.set(response.data),
        error: () => this.failed.set(true),
      });
  }
}
