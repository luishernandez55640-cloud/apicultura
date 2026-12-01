import { Component, OnInit, computed, inject, signal } from '@angular/core';
import { CommonModule } from '@angular/common';
import { FormsModule } from '@angular/forms';
import { ApiService } from '../../core/services/api.service';
import { AuthService } from '../../core/services/auth.service';
import { AlertService } from '../../core/services/alert.service';
import { Inventario } from '../../core/models/api.models';
import { DataTableDirective } from '../../shared/directives/data-table.directive';
import { DtReloadDirective } from '../../shared/directives/dt-reload.directive';

@Component({
  selector: 'app-inventario',
  standalone: true,
  imports: [CommonModule, FormsModule, DataTableDirective, DtReloadDirective],
  templateUrl: './inventario.component.html',
  styleUrl: './inventario.component.scss',
})
export class InventarioComponent implements OnInit {
  private readonly api = inject(ApiService);
  private readonly auth = inject(AuthService);
  private readonly alert = inject(AlertService);

  items = signal<Inventario[]>([]);
  deltas: Record<number, number> = {};
  canEdit = this.auth.hasRole(['Administrador', 'Apicultor de campo']);

  kpis = computed(() => {
    const list = this.items();
    const criticos = list.filter((i) => i.alerta_stock).length;
    const valorEstimado = list.reduce(
      (sum, i) => sum + Number(i.cantidad_disponible || 0) * Number(i.articulo?.precio_referencia || 0),
      0
    );
    return { total: list.length, criticos, valorEstimado };
  });

  ngOnInit(): void {
    this.cargar();
  }

  cargar(): void {
    this.api.getInventario().subscribe((res) => {
      this.items.set(res.data);
      res.data.forEach((i) => {
        if (!this.deltas[i.id]) this.deltas[i.id] = 5;
      });
    });
  }

  mover(inv: Inventario, tipo: 'entrada' | 'salida'): void {
    const delta = Number(this.deltas[inv.id] || 0);
    if (delta <= 0) return;
    this.api.updateInventario(inv.id, { tipo_movimiento: tipo, delta }).subscribe({
      next: (res) => {
        if (res.alerta_stock) {
          this.alert.warning('Stock Crítico (RN-03)', `${inv.articulo?.nombre} quedó en nivel de reabastecimiento.`);
        } else {
          this.alert.success('Inventario actualizado', `Nuevo stock: ${res.data.cantidad_disponible}`);
        }
        this.items.update((list) => list.map((x) => (x.id === inv.id ? res.data : x)));
      },
      error: (err) => {
        const firstErr = Object.values(err.error?.errors || {}).flat()[0] as string | undefined;
        this.alert.error('Movimiento rechazado', firstErr || err.error?.message);
      },
    });
  }

  exportar(endpoint: string, filename: string): void {
    this.api.descargarReporte(endpoint, filename).subscribe({
      next: () => this.alert.success('Archivo descargado', filename),
      error: () => this.alert.error('Error al exportar'),
    });
  }
}
