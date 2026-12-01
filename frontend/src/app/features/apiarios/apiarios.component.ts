import { ChangeDetectorRef, Component, OnInit, computed, inject, signal } from '@angular/core';
import { CommonModule } from '@angular/common';
import { FormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { ApiService } from '../../core/services/api.service';
import { AlertService } from '../../core/services/alert.service';
import { AuthService } from '../../core/services/auth.service';
import { Apiario, Colmena } from '../../core/models/api.models';
import {
  FLORA_PATTERN,
  SOLO_ENTEROS_PATTERN,
  apiarioNombreUnicoValidator,
} from '../../core/validators/apicultura.validators';
import { DataTableDirective } from '../../shared/directives/data-table.directive';
import { DtReloadDirective } from '../../shared/directives/dt-reload.directive';
import { OnlyLettersDirective } from '../../shared/directives/only-letters.directive';
import {
  MapLocationPickerComponent,
  SelectedLocation,
} from '../../shared/components/map-location-picker.component';
import { ExcelImportButtonComponent } from '../../shared/components/excel-import-button.component';

@Component({
  selector: 'app-apiarios',
  standalone: true,
  imports: [
    CommonModule,
    ReactiveFormsModule,
    DataTableDirective,
    DtReloadDirective,
    OnlyLettersDirective,
    MapLocationPickerComponent,
    ExcelImportButtonComponent,
  ],
  templateUrl: './apiarios.component.html',
  styleUrl: './apiarios.component.scss',
})
export class ApiariosComponent implements OnInit {
  private readonly fb = inject(FormBuilder);
  private readonly api = inject(ApiService);
  private readonly alert = inject(AlertService);
  private readonly cdr = inject(ChangeDetectorRef);
  readonly auth = inject(AuthService);

  currentYear = new Date().getFullYear();
  apiarios = signal<Apiario[]>([]);
  colmenas = signal<Colmena[]>([]);

  kpis = computed(() => {
    const list = this.apiarios();
    const activos = list.filter((a) => a.estado === 'Activo').length;
    const capTotal = list.reduce((s, a) => s + Number(a.capacidad_maxima || 0), 0);
    const colmActivas = this.colmenas().filter((c) => c.estado === 'Activa').length;
    const ocupacion = capTotal > 0 ? Math.round((colmActivas / capTotal) * 100) : 0;
    return { activos, colmActivas, capTotal, ocupacion };
  });
  editingId = signal<number | null>(null);
  editingColmenaId = signal<number | null>(null);

  apiarioForm = this.fb.group({
    nombre: ['', [Validators.required, Validators.minLength(3), Validators.maxLength(120)], [apiarioNombreUnicoValidator(this.api, () => this.editingId())]],
    ubicacion: ['', [Validators.required, Validators.minLength(3), Validators.maxLength(255)]],
    latitud: [null as number | null, [Validators.min(-90), Validators.max(90)]],
    longitud: [null as number | null, [Validators.min(-180), Validators.max(180)]],
    capacidad_maxima: [20, [Validators.required, Validators.min(1), Validators.max(10000), Validators.pattern(SOLO_ENTEROS_PATTERN)]],
    flora_predominante: ['', [Validators.required, Validators.maxLength(150), Validators.pattern(FLORA_PATTERN)]],
    tipo_acceso: ['Camioneta 4x2' as 'Camioneta 4x2' | 'Solo 4x4 en lluvias' | 'A pie / bestia'],
    distancia_viviendas_m: [null as number | null, [Validators.min(0)]],
    codigo_upp: ['', [Validators.maxLength(40)]],
    notas: ['', [Validators.maxLength(2000)]],
    estado: ['Activo' as 'Activo' | 'Inactivo', Validators.required],
  });

  colmenaForm = this.fb.group({
    id_apiario: [null as number | null, Validators.required],
    numero_colmena: ['', [Validators.required, Validators.maxLength(50)]],
    genetica_reina: ['Italiana', [Validators.required, Validators.minLength(2)]],
    anio_reina: [this.currentYear, [Validators.required, Validators.min(this.currentYear - 10), Validators.max(this.currentYear)]],
  });

  ngOnInit(): void {
    this.cargarTodo();
  }

  cargarTodo(): void {
    this.api.getApiarios().subscribe((res) => this.apiarios.set([...res.data]));
    this.api.getColmenas().subscribe((res) => this.colmenas.set([...res.data]));
  }

  onLocationPicked(loc: SelectedLocation): void {
    this.apiarioForm.patchValue({
      latitud: loc.latitud,
      longitud: loc.longitud,
      ubicacion: loc.ubicacion,
    });
    this.cdr.detectChanges();
  }

  guardarApiario(): void {
    if (this.apiarioForm.invalid) return;
    const payload = this.apiarioForm.getRawValue() as Partial<Apiario>;
    const id = this.editingId();
    const obs = id ? this.api.updateApiario(id, payload) : this.api.createApiario(payload);
    obs.subscribe({
      next: (res) => {
        this.alert.success(res.message);
        this.cancelarEdicion();
        this.cargarTodo();
      },
      error: (err) => this.alert.error('No se pudo guardar', err.error?.message),
    });
  }

  editarApiario(a: Apiario): void {
    this.editingId.set(a.id);
    this.apiarioForm.patchValue({
      nombre: a.nombre,
      ubicacion: a.ubicacion,
      latitud: a.latitud ?? null,
      longitud: a.longitud ?? null,
      capacidad_maxima: a.capacidad_maxima,
      flora_predominante: a.flora_predominante,
      tipo_acceso: a.tipo_acceso ?? 'Camioneta 4x2',
      distancia_viviendas_m: a.distancia_viviendas_m ?? null,
      codigo_upp: a.codigo_upp ?? '',
      notas: a.notas ?? '',
      estado: a.estado,
    });
    window.scrollTo({ top: 0, behavior: 'smooth' });
  }

  async eliminarApiario(a: Apiario): Promise<void> {
    if (!(await this.alert.confirmDelete(`el apiario "${a.nombre}"`))) return;
    this.api.deleteApiario(a.id).subscribe({
      next: (res) => {
        this.alert.success(res.message);
        this.cargarTodo();
      },
      error: (err) => this.alert.error('No se pudo eliminar', err.error?.message),
    });
  }

  cancelarEdicion(): void {
    this.editingId.set(null);
    this.apiarioForm.reset({
      nombre: '',
      ubicacion: '',
      latitud: null,
      longitud: null,
      capacidad_maxima: 20,
      flora_predominante: '',
      notas: '',
      estado: 'Activo',
    });
  }

  guardarColmena(): void {
    if (this.colmenaForm.invalid) return;
    const payload = this.colmenaForm.getRawValue() as Partial<Colmena>;
    const id = this.editingColmenaId();
    const obs = id ? this.api.updateColmena(id, payload) : this.api.createColmena(payload);
    obs.subscribe({
      next: (res) => {
        this.alert.success(res.message);
        this.cancelarColmena();
        this.cargarTodo();
      },
      error: (err) => {
        const firstErr = Object.values(err.error?.errors || {}).flat()[0] as string | undefined;
        this.alert.error('Validación rechazada', firstErr || err.error?.message);
      },
    });
  }

  editarColmena(c: Colmena): void {
    this.editingColmenaId.set(c.id);
    this.colmenaForm.patchValue({
      id_apiario: c.id_apiario,
      numero_colmena: c.numero_colmena,
      genetica_reina: c.genetica_reina,
      anio_reina: c.anio_reina,
    });
  }

  async eliminarColmena(c: Colmena): Promise<void> {
    if (!(await this.alert.confirmDelete(`la colmena "${c.numero_colmena}"`))) return;
    this.api.deleteColmena(c.id).subscribe({
      next: (res) => {
        this.alert.success(res.message);
        this.cargarTodo();
      },
      error: (err) => this.alert.error('Error al eliminar', err.error?.message),
    });
  }

  cancelarColmena(): void {
    this.editingColmenaId.set(null);
    this.colmenaForm.reset({ id_apiario: null, numero_colmena: '', genetica_reina: 'Italiana', anio_reina: this.currentYear });
  }

  exportarPdf(): void {
    this.api.descargarReporte('pdf/apiarios', 'reporte_apiarios.pdf').subscribe({
      next: () => this.alert.success('PDF generado con FPDF'),
      error: () => this.alert.error('Error al generar PDF'),
    });
  }

  exportarExcel(): void {
    this.api.descargarReporte('excel/apiarios', 'reporte_apiarios.xlsx').subscribe({
      next: () => this.alert.success('Excel generado con PhpSpreadsheet'),
      error: () => this.alert.error('Error al generar Excel'),
    });
  }
}
