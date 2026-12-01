import { Component, OnInit, inject, signal } from '@angular/core';
import { CommonModule } from '@angular/common';
import { FormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { ApiService } from '../../core/services/api.service';
import { AuthService } from '../../core/services/auth.service';
import { AlertService } from '../../core/services/alert.service';
import { Colmena, HistorialReina } from '../../core/models/api.models';
import { noFechaFuturaValidator } from '../../core/validators/apicultura.validators';
import { DataTableDirective } from '../../shared/directives/data-table.directive';
import { DtReloadDirective } from '../../shared/directives/dt-reload.directive';

@Component({
  selector: 'app-reinas',
  standalone: true,
  imports: [CommonModule, ReactiveFormsModule, DataTableDirective, DtReloadDirective],
  templateUrl: './reinas.component.html',
  styleUrl: './reinas.component.scss',
})
export class ReinasComponent implements OnInit {
  private readonly fb = inject(FormBuilder);
  private readonly api = inject(ApiService);
  private readonly alert = inject(AlertService);
  readonly auth = inject(AuthService);

  currentYear = new Date().getFullYear();
  hoy = new Date().toISOString().slice(0, 10);

  colmenas = signal<Colmena[]>([]);
  reinas = signal<HistorialReina[]>([]);
  editingId = signal<number | null>(null);

  form = this.fb.group({
    id_colmena: [null as number | null, Validators.required],
    genetica: ['Italiana', Validators.required],
    anio_nacimiento: [this.currentYear, [Validators.required, Validators.min(this.currentYear - 10), Validators.max(this.currentYear)]],
    origen: ['Criadero certificado' as HistorialReina['origen'], Validators.required],
    criadero_proveedor: [''],
    fecha_introduccion: [this.hoy, [Validators.required, noFechaFuturaValidator()]],
    motivo_cambio: [''],
    observaciones: [''],
  });

  ngOnInit(): void {
    this.cargar();
  }

  cargar(): void {
    this.api.getColmenas().subscribe((r) => this.colmenas.set(r.data));
    this.api.getReinas().subscribe((r) => this.reinas.set([...r.data]));
  }

  colorCalculado(): HistorialReina['color_marca'] {
    const anio = Number(this.form.get('anio_nacimiento')?.value || this.currentYear);
    switch (anio % 5) {
      case 1: return 'Blanco';
      case 2: return 'Amarillo';
      case 3: return 'Rojo';
      case 4: return 'Verde';
      default: return 'Azul';
    }
  }

  badgeStyle(color: string): Record<string, string> {
    const map: Record<string, { bg: string; fg: string; border?: string }> = {
      Blanco: { bg: '#ffffff', fg: '#0f172a', border: '1px solid #94a3b8' },
      Amarillo: { bg: '#facc15', fg: '#0f172a' },
      Rojo: { bg: '#dc2626', fg: '#ffffff' },
      Verde: { bg: '#16a34a', fg: '#ffffff' },
      Azul: { bg: '#2563eb', fg: '#ffffff' },
    };
    const cfg = map[color] ?? map['Azul'];
    return { backgroundColor: cfg.bg, color: cfg.fg, border: cfg.border ?? 'none' };
  }

  editar(r: HistorialReina): void {
    this.editingId.set(r.id);
    this.form.patchValue({
      id_colmena: r.id_colmena,
      genetica: r.genetica,
      anio_nacimiento: r.anio_nacimiento,
      origen: r.origen,
      criadero_proveedor: r.criadero_proveedor || '',
      fecha_introduccion: r.fecha_introduccion,
      motivo_cambio: r.motivo_cambio || '',
      observaciones: r.observaciones || '',
    });
  }

  cancelar(): void {
    this.editingId.set(null);
    this.form.reset({
      id_colmena: null,
      genetica: 'Italiana',
      anio_nacimiento: this.currentYear,
      origen: 'Criadero certificado',
      criadero_proveedor: '',
      fecha_introduccion: this.hoy,
      motivo_cambio: '',
      observaciones: '',
    });
  }

  guardar(): void {
    if (this.form.invalid) return;
    const id = this.editingId();
    const raw = this.form.getRawValue();
    const payload: Partial<HistorialReina> = {
      ...(raw as Partial<HistorialReina>),
      color_marca: this.colorCalculado(),
    };
    const obs = id ? this.api.updateReina(id, payload) : this.api.createReina(payload);

    obs.subscribe({
      next: (res) => {
        this.alert.success(res.message);
        this.cancelar();
        this.cargar();
      },
      error: (err) => this.alert.error('Error al guardar reina', err.error?.message),
    });
  }

  async eliminar(r: HistorialReina): Promise<void> {
    if (!(await this.alert.confirmDelete(`el registro de reina ${r.genetica} (${r.colmena?.numero_colmena || ''})`))) return;
    this.api.deleteReina(r.id).subscribe({
      next: (res) => {
        this.alert.success(res.message);
        this.cargar();
      },
      error: (err) => this.alert.error('Error al eliminar', err.error?.message),
    });
  }

  async marcarPerdida(r: HistorialReina): Promise<void> {
    const ok = await this.alert.confirmAction(
      '¿Reportar pérdida/muerte de reina?',
      `Colmena ${r.colmena?.numero_colmena} — ${r.genetica} (${r.anio_nacimiento})`,
      'Sí, marcar pérdida'
    );
    if (!ok) return;

    this.api.updateEstadoReina(r.id, { estado: 'Perdida / Muerta', motivo_cambio: 'Reportada en campo' }).subscribe({
      next: (res) => {
        this.alert.warning(res.message);
        this.cargar();
      },
      error: (err) => this.alert.error('No se pudo actualizar', err.error?.message),
    });
  }

  exportar(endpoint: string, filename: string): void {
    this.api.descargarReporte(endpoint, filename).subscribe({
      next: () => this.alert.success('Reporte descargado', filename),
      error: () => this.alert.error('Error al exportar'),
    });
  }
}
