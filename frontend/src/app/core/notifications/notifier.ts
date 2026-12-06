import { Injectable, inject } from '@angular/core';
import { MessageService } from 'primeng/api';

/**
 * Shows short user-facing messages (toasts).
 *
 * Callers pass already-translated text; this service only decides how it is displayed, so
 * the UI library can change without touching feature code.
 */
@Injectable({ providedIn: 'root' })
export class Notifier {
  private readonly messages = inject(MessageService);

  success(detail: string): void {
    this.messages.add({ severity: 'success', detail, life: 4000 });
  }

  error(detail: string): void {
    this.messages.add({ severity: 'error', detail, life: 6000 });
  }
}
