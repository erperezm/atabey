import { ChangeDetectionStrategy, Component } from '@angular/core';
import { TranslocoPipe } from '@jsverse/transloco';

/** Landing screen. Replaced by the real dashboard in a later story. */
@Component({
  selector: 'app-home',
  imports: [TranslocoPipe],
  template: `
    <h1>{{ 'app.name' | transloco }}</h1>
    <p>{{ 'home.welcome' | transloco }}</p>
  `,
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class Home {}
