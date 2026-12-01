import { Component, inject, signal } from '@angular/core';
import { CommonModule } from '@angular/common';
import { ActivatedRoute, NavigationEnd, Router, RouterLink, RouterLinkActive, RouterOutlet } from '@angular/router';
import { filter } from 'rxjs';
import { AuthService } from './core/services/auth.service';
import { AlertService } from './core/services/alert.service';
import { OfflineQueueService } from './core/services/offline-queue.service';

@Component({
  selector: 'app-root',
  standalone: true,
  imports: [CommonModule, RouterOutlet, RouterLink, RouterLinkActive],
  templateUrl: './app.html',
  styleUrl: './app.scss',
})
export class App {
  readonly auth = inject(AuthService);
  readonly offline = inject(OfflineQueueService);
  private readonly alert = inject(AlertService);
  private readonly router = inject(Router);
  private readonly activatedRoute = inject(ActivatedRoute);

  breadcrumbSection = signal('General');
  breadcrumbTitle = signal('Panel Principal');

  constructor() {
    this.router.events.pipe(filter((e) => e instanceof NavigationEnd)).subscribe(() => {
      let route = this.activatedRoute;
      while (route.firstChild) {
        route = route.firstChild;
      }
      const data = route.snapshot.data;
      this.breadcrumbSection.set(data['section'] || 'General');
      this.breadcrumbTitle.set(data['title'] || 'Panel Principal');
    });
  }

  async cerrarSesion(): Promise<void> {
    const ok = await this.alert.confirmAction(
      '¿Cerrar sesión?',
      'Su token JWT actual será revocado de forma segura.',
      'Cerrar sesión'
    );
    if (ok) {
      this.auth.logout();
    }
  }
}
