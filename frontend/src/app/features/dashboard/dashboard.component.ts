import { Component, ElementRef, OnDestroy, OnInit, ViewChild, inject, signal } from '@angular/core';
import { CommonModule } from '@angular/common';
import { RouterLink } from '@angular/router';
import {
  ArcElement,
  BarController,
  BarElement,
  CategoryScale,
  Chart,
  DoughnutController,
  Legend,
  LinearScale,
  Tooltip,
} from 'chart.js';
import { ApiService } from '../../core/services/api.service';
import { AuthService } from '../../core/services/auth.service';
import { AlertService } from '../../core/services/alert.service';
import { DashboardData } from '../../core/models/api.models';

Chart.register(
  BarController,
  BarElement,
  DoughnutController,
  ArcElement,
  CategoryScale,
  LinearScale,
  Tooltip,
  Legend
);

@Component({
  selector: 'app-dashboard',
  standalone: true,
  imports: [CommonModule, RouterLink],
  templateUrl: './dashboard.component.html',
  styleUrl: './dashboard.component.scss',
})
export class DashboardComponent implements OnInit, OnDestroy {
  @ViewChild('statusChart') statusChart?: ElementRef<HTMLCanvasElement>;

  private readonly api = inject(ApiService);
  private readonly alert = inject(AlertService);
  readonly auth = inject(AuthService);
  private chart?: Chart;

  data = signal<DashboardData | null>(null);
  loading = signal(true);

  ngOnInit(): void {
    this.cargar();
  }

  cargar(): void {
    this.loading.set(true);
    this.api.getDashboard().subscribe({
      next: (res) => {
        this.data.set(res);
        this.loading.set(false);
        setTimeout(() => this.renderChart(res), 60);
      },
      error: () => this.loading.set(false),
    });
  }

  exportar(endpoint: string, filename: string): void {
    this.api.descargarReporte(endpoint, filename).subscribe({
      next: () => this.alert.success('Reporte descargado', filename),
      error: () => this.alert.error('Error al exportar', 'No se pudo generar el documento.'),
    });
  }

  private renderChart(res: DashboardData): void {
    if (!this.statusChart) return;
    this.chart?.destroy();

    const colmenasSanas = Math.max(0, res.kpis.colmenas_activas - res.kpis.alertas_sanitarias_count);
    this.chart = new Chart(this.statusChart.nativeElement, {
      type: 'doughnut',
      data: {
        labels: ['Colmenas al día', 'Alertas Varroa (>30d)', 'Stock Crítico (RN-03)'],
        datasets: [
          {
            data: [colmenasSanas, res.kpis.alertas_sanitarias_count, res.kpis.alertas_stock_count],
            backgroundColor: ['#16a34a', '#dc2626', '#f59e0b'],
            borderWidth: 2,
          },
        ],
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: { legend: { position: 'bottom' } },
      },
    });
  }

  ngOnDestroy(): void {
    this.chart?.destroy();
  }
}
