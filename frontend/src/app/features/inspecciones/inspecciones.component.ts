import { Component, OnInit, inject, signal } from '@angular/core';
import { CommonModule } from '@angular/common';
import { FormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { ApiService } from '../../core/services/api.service';
import { AuthService } from '../../core/services/auth.service';
import { AlertService } from '../../core/services/alert.service';
import { OfflineQueueService } from '../../core/services/offline-queue.service';
import { Colmena, Inspeccion } from '../../core/models/api.models';
import { noFechaFuturaValidator } from '../../core/validators/apicultura.validators';
import { DataTableDirective } from '../../shared/directives/data-table.directive';
import { DtReloadDirective } from '../../shared/directives/dt-reload.directive';

@Component({
  selector: 'app-inspecciones',
  standalone: true,
  imports: [CommonModule, ReactiveFormsModule, DataTableDirective, DtReloadDirective],
  templateUrl: './inspecciones.component.html',
  styleUrl: './inspecciones.component.scss',
})
export class InspeccionesComponent implements OnInit {
  private readonly fb = inject(FormBuilder);
  private readonly api = inject(ApiService);
  private readonly alert = inject(AlertService);
  private readonly offline = inject(OfflineQueueService);
  readonly auth = inject(AuthService);

  colmenas = signal<Colmena[]>([]);
  inspecciones = signal<Inspeccion[]>([]);
  editingId = signal<number | null>(null);
  hoy = new Date().toISOString().slice(0, 10);

  form = this.fb.group({
    id_colmena: [null as number | null, Validators.required],
    fecha: [this.hoy, [Validators.required, noFechaFuturaValidator()]],
    cuadros_cria: [4, [Validators.required, Validators.min(0)]],
    cuadros_miel: [3, [Validators.required, Validators.min(0)]],
    presencia_reina: [true, Validators.required],
    estado_general: ['Fuerte' as 'Fuerte' | 'Regular' | 'Débil', Validators.required],
    temperamento: ['Moderada' as 'Mansa' | 'Moderada' | 'Defensiva', Validators.required],
    presencia_pec: [false],
    presencia_polilla: [false],
    celdas_reales: [false],
    observaciones: [''],
  });

  ngOnInit(): void {
    this.api.getColmenas().subscribe((res) => this.colmenas.set(res.data));
    this.cargar();
  }

  cargar(): void {
    this.api.getInspecciones().subscribe((res) => this.inspecciones.set([...res.data]));
  }

  editar(i: Inspeccion): void {
    this.editingId.set(i.id);
    this.form.patchValue({
      id_colmena: i.id_colmena,
      fecha: i.fecha,
      cuadros_cria: i.cuadros_cria,
      cuadros_miel: i.cuadros_miel,
      presencia_reina: i.presencia_reina,
      estado_general: i.estado_general,
      temperamento: i.temperamento || 'Moderada',
      presencia_pec: !!i.presencia_pec,
      presencia_polilla: !!i.presencia_polilla,
      celdas_reales: !!i.celdas_reales,
      observaciones: i.observaciones || '',
    });
  }

  cancelar(): void {
    this.editingId.set(null);
    this.resetForm();
  }

  guardar(): void {
    if (this.form.invalid) return;
    const payload = this.form.getRawValue() as Partial<Inspeccion>;
    const id = this.editingId();

    if (id) {
      this.api.updateInspeccion(id, payload).subscribe({
        next: (res) => {
          this.alert.success(res.message);
          this.cancelar();
          this.cargar();
        },
        error: (err) => this.alert.error('Error al actualizar inspección', err.error?.message),
      });
      return;
    }

    // Modo Offline para zonas sin señal en la Huasteca
    if (!this.offline.isOnline()) {
      this.offline.enqueueInspeccion(payload);
      this.resetForm();
      return;
    }

    this.api.createInspeccion(payload).subscribe({
      next: (res) => {
        this.alert.success(res.message);
        this.inspecciones.update((list) => [res.data, ...list]);
        this.resetForm();
      },
      error: (err) => {
        if (err.status === 0) {
          this.offline.enqueueInspeccion(payload);
          this.resetForm();
        } else {
          this.alert.error('Error al registrar inspección', err.error?.message);
        }
      },
    });
  }

  async eliminar(i: Inspeccion): Promise<void> {
    if (!(await this.alert.confirmDelete(`la inspección del ${i.fecha} (${i.colmena?.numero_colmena || ''})`))) return;
    this.api.deleteInspeccion(i.id).subscribe({
      next: (res) => {
        this.alert.success(res.message);
        this.cargar();
      },
      error: (err) => this.alert.error('Error al eliminar', err.error?.message),
    });
  }

  private resetForm(): void {
    this.form.reset({
      id_colmena: null,
      fecha: this.hoy,
      cuadros_cria: 4,
      cuadros_miel: 3,
      presencia_reina: true,
      estado_general: 'Fuerte',
      temperamento: 'Moderada',
      presencia_pec: false,
      presencia_polilla: false,
      celdas_reales: false,
      observaciones: '',
    });
  }
}
