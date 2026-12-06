import { ChangeDetectionStrategy, Component } from '@angular/core';

/** Landing screen. Replaced by the real dashboard in a later story. */
@Component({
  selector: 'app-home',
  template: `
    <h1>Atabey Project Manager</h1>
    <p>Welcome.</p>
  `,
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class Home {}
