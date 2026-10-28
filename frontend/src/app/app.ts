import { Component } from '@angular/core';
import { RouterOutlet } from '@angular/router';
import { GlobalLoading } from './shared/global-loading';

@Component({
  imports: [RouterOutlet, GlobalLoading],
  selector: 'app-root',
  template: '<router-outlet /><crm-global-loading />',
})
export class App {}
