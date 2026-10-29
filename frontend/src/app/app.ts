import { Appearance } from './core/appearance';
import { Component, inject } from '@angular/core';
import { RouterOutlet } from '@angular/router';
import { GlobalLoading } from './shared/global-loading';

@Component({
  imports: [RouterOutlet, GlobalLoading],
  selector: 'app-root',
  template: '<router-outlet /><crm-global-loading />',
})
export class App {
  constructor() { inject(Appearance); }
}
