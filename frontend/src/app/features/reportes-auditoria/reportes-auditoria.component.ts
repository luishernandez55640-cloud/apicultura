import { Component, OnInit, inject, signal } from '@angular/core';
import { CommonModule } from '@angular/common';
import { FormsModule } from '@angular/forms';
import { ApiService } from '../../core/services/api.service';
import { AlertService } from '../../core/services/alert.service';
import { DataTableDirective } from '../../shared/directives/data-table.directive';
import { DtReloadDirective } from '../../shared/directives/dt-reload.directive';
import {
  ExcelImportButtonComponent,
  ModuloImportacion,
} from '../../shared/components/excel-import-button.component';

interface RespaldoItem {
  archivo: string;
  tipo: string;
  tipo_clave: 'auto' | 'manual';
  fecha: string;
  tamano_kb: number;
  sha256: string;
}

@Component({
  selector: 'app-reportes-auditoria',
  standalone: true,
  imports: [CommonModule, FormsModule, DataTableDirective, DtReloadDirective, ExcelImportButtonComponent],
  templateUrl: './reportes-auditoria.component.html',
  styleUrl: './reportes-auditoria.component.scss',
})
export class ReportesAuditoriaComponent implements OnInit {
  private readonly api = inject(ApiService);
  private readonly alert = inject(AlertService);

  desde = '';
  hasta = '';
  filtroAccion = '';
  moduloImportar: ModuloImportacion = 'apiarios';

  logs = signal<Array<Record<string, unknown>>>([]);
  resumen = signal({ total: 0, login_failed: 0, access_denied: 0, exports: 0 });

  // Respaldos semanales automáticos y manuales
  respaldos = signal<RespaldoItem[]>([]);
  frecuenciaRespaldo = signal('Automático cada semana (cada 7 días)');
  ultimoRespaldo = signal<string | null>(null);
  proximoRespaldo = signal<string>('');
  generandoRespaldo = signal(false);

  ngOnInit(): void {
    this.cargarLogs();
    this.cargarRespaldos();
  }

  cargarLogs(): void {
    this.api
      .getAuditLogs({ accion: this.filtroAccion, desde: this.desde, hasta: this.hasta })
      .subscribe((res) => {
        this.logs.set([...res.data]);
        if (res.resumen) {
          this.resumen.set(res.resumen);
        }
      });
  }

  cargarRespaldos(): void {
    this.api.getRespaldos().subscribe({
      next: (res) => {
        this.respaldos.set(res.data);
        this.frecuenciaRespaldo.set(res.frecuencia);
        this.ultimoRespaldo.set(res.ultimo_respaldo);
        this.proximoRespaldo.set(res.proximo_respaldo_automatico);
        if (res.auto_generado_ahora) {
          this.cargarLogs();
        }
      },
      error: () => undefined,
    });
  }

  generarRespaldoManual(): void {
    if (this.generandoRespaldo()) return;
    this.generandoRespaldo.set(true);
    this.api.crearRespaldo().subscribe({
      next: (res) => {
        this.generandoRespaldo.set(false);
        this.alert.success('Respaldo generado', res.message);
        this.cargarRespaldos();
        this.cargarLogs();
      },
      error: (err) => {
        this.generandoRespaldo.set(false);
        this.alert.error('Error al generar respaldo', err.error?.message);
      },
    });
  }

  descargarRespaldo(archivo: string): void {
    this.api.descargarRespaldo(archivo).subscribe({
      next: () => {
        this.alert.success('Respaldo descargado', archivo);
        this.cargarLogs();
      },
      error: () => this.alert.error('Error al descargar respaldo'),
    });
  }

  async eliminarRespaldo(archivo: string): Promise<void> {
    if (!(await this.alert.confirmDelete(`el respaldo ${archivo}`))) return;
    this.api.eliminarRespaldo(archivo).subscribe({
      next: (res) => {
        this.alert.success(res.message);
        this.cargarRespaldos();
        this.cargarLogs();
      },
      error: (err) => this.alert.error('Error al eliminar respaldo', err.error?.message),
    });
  }

  limpiarFechas(): void {
    this.desde = '';
    this.hasta = '';
    this.filtroAccion = '';
    this.cargarLogs();
  }

  descargar(endpoint: string, filename: string): void {
    this.api
      .descargarReporte(endpoint, filename, {
        desde: this.desde,
        hasta: this.hasta,
        accion: this.filtroAccion,
      })
      .subscribe({
        next: () => {
          this.alert.success('Reporte descargado', filename);
          this.cargarLogs();
        },
        error: () => this.alert.error('Error al generar reporte'),
      });
  }

  getUsuario(log: Record<string, unknown>): string {
    const user = log['user'] as { usuario?: string; nombre?: string } | null | undefined;
    return user?.usuario || user?.nombre || 'Anónimo';
  }
}
