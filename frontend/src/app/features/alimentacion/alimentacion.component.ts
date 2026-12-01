import { Component, OnInit, computed, inject, signal } from '@angular/core';
import { CommonModule } from '@angular/common';
import { FormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { ApiService } from '../../core/services/api.service';
import { AuthService } from '../../core/services/auth.service';
import { AlertService } from '../../core/services/alert.service';
import { Alimentacion, Apiario, Colmena } from '../../core/models/api.models';
import { noFechaFuturaValidator } from '../../core/validators/apicultura.validators';
import { DataTableDirective } from '../../shared/directives/data-table.directive';
import { DtReloadDirective } from '../../shared/directives/dt-reload.directive';

@Component({
  selector: 'app-alimentacion',
  standalone: true,
  imports: [CommonModule, ReactiveFormsModule, DataTableDirective, DtReloadDirective],
  templateUrl: './alimentacion.component.html',
  styleUrl: './alimentacion.component.scss',
})
export class AlimentacionComponent implements OnInit {
  private readonly fb = inject(FormBuilder);
  private readonly api = inject(ApiService);
  private readonly alert = inject(AlertService);
  readonly auth = inject(AuthService);

  apiarios = signal<Apiario[]>([]);
  colmenas = signal<Colmena[]>([]);
  items = signal<Alimentacion[]>([]);
  selectedApiarioId = signal<number | null>(null);
  editingId = signal<number | null>(null);
  hoy = new Date().toISOString().slice(0, 10);

  // Filtra dinámicamente solo las colmenas del apiario seleccionado
  colmenasFiltradas = computed(() => {
    const id = this.selectedApiarioId();
    if (!id) return [];
    return this.colmenas().filter((c) => c.id_apiario === id);
  });

  form = this.fb.group({
    id_apiario: [null as number | null, Validators.required],
    id_colmena: [null as number | null],
    fecha: [this.hoy, [Validators.required, noFechaFuturaValidator()]],
    tipo: ['Jarabe' as 'Jarabe' | 'Torta proteica', Validators.required],
    cantidad: [2, [Validators.required, Validators.min(0.1)]],
  });

  ngOnInit(): void {
    this.api.getApiarios().subscribe((r) => this.apiarios.set(r.data));
    this.api.getColmenas().subscribe((r) => this.colmenas.set(r.data));
    this.cargar();
  }

  cargar(): void {
    this.api.getAlimentaciones().subscribe((r) => this.items.set([...r.data]));
  }

  onApiarioChange(): void {
    const val = this.form.get('id_apiario')?.value ?? null;
    this.selectedApiarioId.set(val);
    this.form.patchValue({ id_colmena: null });
  }

  editar(al: Alimentacion): void {
    this.editingId.set(al.id);
    this.selectedApiarioId.set(al.id_apiario);
    this.form.patchValue({
      id_apiario: al.id_apiario,
      id_colmena: al.id_colmena ?? null,
      fecha: al.fecha,
      tipo: al.tipo,
      cantidad: Number(al.cantidad),
    });
  }

  cancelar(): void {
    this.editingId.set(null);
    this.selectedApiarioId.set(null);
    this.form.reset({ id_apiario: null, id_colmena: null, fecha: this.hoy, tipo: 'Jarabe', cantidad: 2 });
  }

  guardar(): void {
    if (this.form.invalid) return;
    const id = this.editingId();
    const payload = this.form.getRawValue() as Partial<Alimentacion>;
    const obs = id ? this.api.updateAlimentacion(id, payload) : this.api.createAlimentacion(payload);

    obs.subscribe({
      next: (res) => {
        this.alert.success(res.message);
        this.cancelar();
        this.cargar();
      },
      error: (err) => this.alert.error('Error al guardar alimentación', err.error?.message),
    });
  }

  async eliminar(al: Alimentacion): Promise<void> {
    if (!(await this.alert.confirmDelete(`la alimentación de ${al.tipo} (${al.fecha})`))) return;
    this.api.deleteAlimentacion(al.id).subscribe({
      next: (res) => {
        this.alert.success(res.message);
        this.cargar();
      },
      error: (err) => this.alert.error('Error al eliminar', err.error?.message),
    });
  }
}
