import { Injectable, inject } from '@angular/core';
import { Observable } from 'rxjs';

import { ApiClient } from '../../core/http/api-client';

/** One problem found in the file: where, and what is wrong. */
export interface ImportProblem {
  sheet: string;
  row: number | null;
  message: string;
}

/** What an import did, or would do when it was only a simulation (ATB-5.10). */
export interface ImportReport {
  simulated: boolean;
  /** True only when it was for real and nothing was wrong. */
  saved: boolean;
  counts: Record<string, { created: number; existing: number }>;
  problems: ImportProblem[];
}

/** Imports the planilla of purchases, transfers and expenses into a project. */
@Injectable({ providedIn: 'root' })
export class ImportApi {
  private readonly api = inject(ApiClient);

  /** Runs the whole import; a simulation saves nothing and says what a real one would do. */
  run(projectId: number, file: File, simulate: boolean): Observable<ImportReport> {
    const body = new FormData();
    body.append('file', file);
    body.append('simulate', simulate ? '1' : '0');

    return this.api.post<ImportReport>(`projects/${projectId}/import/planilla`, body);
  }
}
