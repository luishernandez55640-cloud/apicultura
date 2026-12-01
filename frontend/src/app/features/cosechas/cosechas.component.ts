import { Component, ElementRef, OnDestroy, OnInit, ViewChild, computed, inject, signal } from '@angular/core';
import { CommonModule } from '@angular/common';
import { FormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { Chart, BarController, BarElement, CategoryScale, LinearScale, Tooltip, Legend } from 'chart.js';
import { ApiService } from '../../core/services/api.service';
import { AuthService } from '../../core/services/auth.service';
import { AlertService } from '../../core/services/alert.service';
import { Apiario, Cosecha } from '../../core/models/api.models';
import { noFechaFuturaValidator } from '../../core/validators/apicultura.validators';
import { DataTableDirective } from '../../shared/directives/data-table.directive';
import { DtReloadDirective } from '../../shared/directives/dt-reload.directive';
import { FormatoKgPipe } from '../../shared/pipes/formato-kg.pipe';

Chart.register(BarController, BarElement, CategoryScale, LinearScale, Tooltip, Legend);

@Component({
  selector: 'app-cosechas',
  standalone: true,
  imports: [CommonModule, ReactiveFormsModule, DataTableDirective, DtReloadDirective, FormatoKgPipe],
  templateUrl: './cosechas.component.html',
  styleUrl: './cosechas.component.scss',
})
export class CosechasComponent implements OnInit, OnDestroy {
  @ViewChild('chartCanvas') chartCanvas?: ElementRef<HTMLCanvasElement>;

  private readonly fb = inject(FormBuilder);
  private readonly api = inject(ApiService);
  private readonly alert = inject(AlertService);
  readonly auth = inject(AuthService);
  private chart?: Chart;

  apiarios = signal<Apiario[]>([]);
  cosechas = signal<Cosecha[]>([]);
  hoy = new Date().toISOString().slice(0, 10);

  kpis = computed(() => {
    const list = this.cosechas();
    const totalKg = list.reduce((s, c) => s + Number(c.cantidad_kg || 0), 0);
    const conHumedad = list.filter((c) => c.porcentaje_humedad != null);
    const humedadProm =
      conHumedad.length > 0
        ? conHumedad.reduce((s, c) => s + Number(c.porcentaje_humedad || 0), 0) / conHumedad.length
        : null;
    return { totalKg, humedadProm, count: list.length };
  });

  form = this.fb.group({
    id_apiario: [null as number | null, Validators.required],
    fecha: [this.hoy, [Validators.required, noFechaFuturaValidator()]],
    producto: ['Miel' as 'Miel' | 'Polen' | 'Propóleo' | 'Jalea Real', Validators.required],
    cantidad_kg: [10, [Validators.required, Validators.min(0.1)]],
    porcentaje_humedad: [18.5 as number | null, [Validators.min(10), Validators.max(30)]],
    temporada: ['Cítricos 2026', Validators.required],
    origen_floral: ['Azahar de naranja / cítricos'],
    lote: [''],
  });

  ngOnInit(): void {
    this.api.getApiarios().subscribe((r) => this.apiarios.set(r.data));
    this.cargar();
  }

  cargar(): void {
    this.api.getCosechas().subscribe((r) => this.cosechas.set([...r.data]));
    this.api.getRendimientoCosechas().subscribe((r) => this.renderChart(r.data));
  }

  guardar(): void {
    if (this.form.invalid) return;
    this.api.createCosecha(this.form.getRawValue() as Partial<Cosecha>).subscribe({
      next: (res) => {
        this.alert.success(res.message);
        this.cargar();
      },
      error: (err) => this.alert.error('Error al registrar cosecha', err.error?.message),
    });
  }

  async eliminar(c: Cosecha): Promise<void> {
    const ok = await this.alert.confirmAction(
      '¿Anular cosecha y revertir stock?',
      `Se descontarán ${c.cantidad_kg} kg de ${c.producto} del inventario general.`,
      'Sí, anular cosecha'
    );
    if (!ok) return;
    this.api.deleteCosecha(c.id).subscribe({
      next: (res) => {
        this.alert.success(res.message);
        this.cargar();
      },
      error: (err) => {
        const firstErr = Object.values(err.error?.errors || {}).flat()[0] as string | undefined;
        this.alert.error('No se pudo anular', firstErr || err.error?.message);
      },
    });
  }

  exportarPdf(): void {
    this.api.descargarReporte('pdf/cosechas', 'reporte_cosechas.pdf').subscribe({
      next: () => this.alert.success('PDF generado con FPDF'),
      error: () => this.alert.error('Error al exportar PDF'),
    });
  }

  exportarExcel(): void {
    this.api.descargarReporte('excel/cosechas', 'reporte_cosechas.xlsx').subscribe({
      next: () => this.alert.success('Excel generado con PhpSpreadsheet'),
      error: () => this.alert.error('Error al exportar Excel'),
    });
  }

  private renderChart(rows: Array<{ apiario: string; temporada: string; total_kg: number }>): void {
    if (!this.chartCanvas) return;
    this.chart?.destroy();

    const labels = rows.map((r) => `${r.apiario} (${r.temporada})`);
    const values = rows.map((r) => Number(r.total_kg));

    this.chart = new Chart(this.chartCanvas.nativeElement, {
      type: 'bar',
      data: {
        labels,
        datasets: [
          {
            label: 'Producción (kg)',
            data: values,
            backgroundColor: '#d97706',
            borderRadius: 6,
          },
        ],
      },
      options: { responsive: true, maintainAspectRatio: false },
    });
  }

  ngOnDestroy(): void {
    this.chart?.destroy();
  }
}
