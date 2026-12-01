import { Injectable, inject, signal } from '@angular/core';
import { ApiService } from './api.service';
import { AlertService } from './alert.service';
import { Inspeccion } from '../models/api.models';

const QUEUE_KEY = 'apicultura_offline_inspecciones';

export interface OfflineInspeccionItem {
  localId: string;
  queuedAt: string;
  payload: Partial<Inspeccion>;
}

@Injectable({ providedIn: 'root' })
export class OfflineQueueService {
  private readonly api = inject(ApiService);
  private readonly alert = inject(AlertService);

  readonly isOnline = signal<boolean>(typeof navigator !== 'undefined' ? navigator.onLine : true);
  readonly pendingCount = signal<number>(this.readQueue().length);
  readonly syncing = signal<boolean>(false);

  constructor() {
    if (typeof window !== 'undefined') {
      window.addEventListener('online', () => {
        this.isOnline.set(true);
        if (this.pendingCount() > 0) {
          this.syncNow();
        }
      });
      window.addEventListener('offline', () => {
        this.isOnline.set(false);
      });
    }
  }

  enqueueInspeccion(payload: Partial<Inspeccion>): void {
    const queue = this.readQueue();
    queue.push({
      localId: `OFF-${Date.now()}`,
      queuedAt: new Date().toISOString(),
      payload,
    });
    this.writeQueue(queue);
    this.alert.warning(
      'Guardado sin señal (Modo Campo)',
      'La inspección se guardó en este dispositivo y se sincronizará automáticamente al recuperar señal.'
    );
  }

  syncNow(): void {
    const queue = this.readQueue();
    if (queue.length === 0 || this.syncing() || !this.isOnline()) return;

    this.syncing.set(true);
    const remaining: OfflineInspeccionItem[] = [];
    let synced = 0;

    const processNext = (index: number) => {
      if (index >= queue.length) {
        this.writeQueue(remaining);
        this.syncing.set(false);
        if (synced > 0) {
          this.alert.success('Sincronización completada', `Se enviaron ${synced} inspección(es) guardadas sin señal.`);
        }
        return;
      }

      const item = queue[index];
      this.api.createInspeccion(item.payload).subscribe({
        next: () => {
          synced++;
          processNext(index + 1);
        },
        error: () => {
          remaining.push(item);
          processNext(index + 1);
        },
      });
    };

    processNext(0);
  }

  private readQueue(): OfflineInspeccionItem[] {
    try {
      const raw = localStorage.getItem(QUEUE_KEY);
      return raw ? (JSON.parse(raw) as OfflineInspeccionItem[]) : [];
    } catch {
      return [];
    }
  }

  private writeQueue(items: OfflineInspeccionItem[]): void {
    localStorage.setItem(QUEUE_KEY, JSON.stringify(items));
    this.pendingCount.set(items.length);
  }
}
