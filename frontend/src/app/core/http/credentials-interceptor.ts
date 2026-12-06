import { HttpInterceptorFn } from '@angular/common/http';

/** Sends the session cookie with every request, as Sanctum's SPA authentication requires. */
export const credentialsInterceptor: HttpInterceptorFn = (req, next) =>
  next(req.clone({ withCredentials: true }));
