import { Component, OnInit, computed, inject, signal } from '@angular/core';
import { CommonModule } from '@angular/common';
import { FormBuilder, FormsModule, ReactiveFormsModule, Validators } from '@angular/forms';
import { ApiService } from '../../core/services/api.service';
import { AuthService } from '../../core/services/auth.service';
import { AlertService } from '../../core/services/alert.service';
import { Alimentacion, Apiario, Colmena } from '../../core/models/api.models';
import { noFechaFuturaValidator } from '../../core/validators/apicultura.validators';
import { DataTableDirective } from '../../shared/directives/data-table.directive';
import { DtReloadDirective } from '../../shared/directives/dt-reload.directive';

const TIPOS_ALIMENTO_BASE = ['Jarabe', 'Torta proteica'];

@Component({
  selector: 'app-alimentacion',
  standalone: true,
  imports: [CommonModule, FormsModule, ReactiveFormsModule, DataTableDirective, DtReloadDirective],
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
  tiposAlimento = signal<string[]>([...TIPOS_ALIMENTO_BASE]);
  mostrarNuevoTipo = signal(false);
  nuevoTipoAlimento = '';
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
    tipo: ['Jarabe', [Validators.required, Validators.minLength(2), Validators.maxLength(100)]],
    cantidad: [2, [Validators.required, Validators.min(0.1)]],
    unidad: ['Litros', Validators.required],
  });

  ngOnInit(): void {
    this.api.getApiarios().subscribe((r) => this.apiarios.set(r.data));
    this.api.getColmenas().subscribe((r) => this.colmenas.set(r.data));
    this.cargar();
  }

  cargar(): void {
    this.api.getAlimentaciones().subscribe((r) => {
      this.items.set([...r.data]);
      const existentes = new Set(this.tiposAlimento());
      r.data.forEach((al) => {
        if (al.tipo && !existentes.has(al.tipo)) {
          existentes.add(al.tipo);
        }
      });
      this.tiposAlimento.set(Array.from(existentes));
    });
  }

  onTipoChange(): void {
    const tipo = (this.form.get('tipo')?.value || '').toLowerCase();
    if (tipo.includes('jarabe') || tipo.includes('líquido') || tipo.includes('liquido')) {
      this.form.patchValue({ unidad: 'Litros' });
    } else {
      this.form.patchValue({ unidad: 'Kg' });
    }
  }

  agregarTipoAlimento(): void {
    const valor = this.nuevoTipoAlimento.trim();
    if (valor.length < 2 || valor.length > 100) {
      this.alert.error('Nombre inválido', 'Escribe entre 2 y 100 caracteres para el nuevo alimento.');
      return;
    }
    const existente = this.tiposAlimento().find((t) => t.toLowerCase() === valor.toLowerCase());
    if (!existente) {
      this.tiposAlimento.update((lista) => [...lista, valor]);
    }
    this.form.patchValue({ tipo: existente ?? valor });
    this.onTipoChange();
    this.nuevoTipoAlimento = '';
    this.mostrarNuevoTipo.set(false);
    this.alert.success('Tipo de alimento listo', `Se seleccionó "${existente ?? valor}".`);
  }

  onApiarioChange(): void {
    const val = this.form.get('id_apiario')?.value ?? null;
    this.selectedApiarioId.set(val);
    this.form.patchValue({ id_colmena: null });
  }

  editar(al: Alimentacion): void {
    this.editingId.set(al.id);
    this.selectedApiarioId.set(al.id_apiario);
    if (al.tipo && !this.tiposAlimento().includes(al.tipo)) {
      this.tiposAlimento.update((lista) => [...lista, al.tipo]);
    }
    this.form.patchValue({
      id_apiario: al.id_apiario,
      id_colmena: al.id_colmena ?? null,
      fecha: al.fecha,
      tipo: al.tipo,
      cantidad: Number(al.cantidad),
      unidad: al.unidad || (al.tipo.toLowerCase().includes('jarabe') ? 'Litros' : 'Kg'),
    });
  }

  cancelar(): void {
    this.editingId.set(null);
    this.selectedApiarioId.set(null);
    this.form.reset({
      id_apiario: null,
      id_colmena: null,
      fecha: this.hoy,
      tipo: 'Jarabe',
      cantidad: 2,
      unidad: 'Litros',
    });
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
