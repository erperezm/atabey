import { provideHttpClient, withInterceptors } from '@angular/common/http';
import { ApplicationConfig, provideBrowserGlobalErrorListeners } from '@angular/core';
import { provideRouter } from '@angular/router';
import Aura from '@primeuix/themes/aura';
import { MessageService } from 'primeng/api';
import { providePrimeNG } from 'primeng/config';

import { routes } from './app.routes';
import { apiErrorInterceptor } from './core/http/api-error-interceptor';
import { credentialsInterceptor } from './core/http/credentials-interceptor';

export const appConfig: ApplicationConfig = {
  providers: [
    provideBrowserGlobalErrorListeners(),
    provideRouter(routes),
    // XSRF handling stays at Angular's defaults (XSRF-TOKEN cookie -> X-XSRF-TOKEN header),
    // which is exactly what Laravel Sanctum's SPA mode uses.
    provideHttpClient(withInterceptors([credentialsInterceptor, apiErrorInterceptor])),
    providePrimeNG({ theme: { preset: Aura } }),
    MessageService,
  ],
};
