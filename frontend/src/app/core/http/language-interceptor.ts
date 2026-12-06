import { HttpInterceptorFn } from '@angular/common/http';
import { inject } from '@angular/core';
import { TranslocoService } from '@jsverse/transloco';

/**
 * Tells the API which language the user reads, so error and validation messages come back
 * already translated (the backend reads `Accept-Language`).
 */
export const languageInterceptor: HttpInterceptorFn = (req, next) =>
  next(req.clone({ setHeaders: { 'Accept-Language': inject(TranslocoService).getActiveLang() } }));
