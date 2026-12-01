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

  ngOnInit(): void {
    this.cargarLogs();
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
