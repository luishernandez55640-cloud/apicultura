import { Component, signal } from '@angular/core';
import { TestBed } from '@angular/core/testing';
import { describe, it, expect } from 'vitest';
import { DtReloadDirective } from './dt-reload.directive';
import { DataTableDirective } from './data-table.directive';

@Component({
  standalone: true,
  imports: [DtReloadDirective, DataTableDirective],
  template: `
    <ng-container *appDtReload="items()">
      <table appDataTable>
        <thead>
          <tr><th>Nombre</th></tr>
        </thead>
        <tbody>
          @for (item of items(); track item.id) {
            <tr class="data-row"><td>{{ item.nombre }}</td></tr>
          }
        </tbody>
      </table>
    </ng-container>
  `,
})
class TestHostComponent {
  items = signal<Array<{ id: number; nombre: string }>>([]);
}

describe('DtReloadDirective + DataTableDirective', () => {
  it('renderiza filas nuevas dinámicamente sin perder nodos DOM de Angular', async () => {
    await TestBed.configureTestingModule({
      imports: [TestHostComponent],
    }).compileComponents();

    const fixture = TestBed.createComponent(TestHostComponent);
    fixture.detectChanges();

    // 1. Inicialmente vacío -> luego recibe datos de la API
    fixture.componentInstance.items.set([
      { id: 1, nombre: 'Apiario Sierra Alta' },
      { id: 2, nombre: 'Apiario Valle Florido' },
    ]);
    fixture.detectChanges();
    await new Promise((r) => setTimeout(r, 80));

    let rows = fixture.nativeElement.querySelectorAll('tbody tr.data-row');
    expect(rows.length).toBe(2);
    expect(fixture.nativeElement.textContent).toContain('Apiario Sierra Alta');

    // 2. Se agrega un nuevo registro (simula Guardar Apiario)
    fixture.componentInstance.items.set([
      { id: 1, nombre: 'Apiario Sierra Alta' },
      { id: 2, nombre: 'Apiario Valle Florido' },
      { id: 3, nombre: 'Apiario Nuevo GPS' },
    ]);
    fixture.detectChanges();
    await new Promise((r) => setTimeout(r, 80));

    rows = fixture.nativeElement.querySelectorAll('tbody tr.data-row');
    expect(rows.length).toBe(3);
    expect(fixture.nativeElement.textContent).toContain('Apiario Nuevo GPS');
  });
});
