import {
  AfterViewInit,
  ChangeDetectorRef,
  Component,
  ElementRef,
  EventEmitter,
  Input,
  OnChanges,
  OnDestroy,
  Output,
  ViewChild,
  inject,
  signal,
} from '@angular/core';
import { CommonModule } from '@angular/common';
import { FormsModule } from '@angular/forms';
import * as L from 'leaflet';
import { AlertService } from '../../core/services/alert.service';

export interface SelectedLocation {
  latitud: number;
  longitud: number;
  ubicacion: string;
}

type MapLayerMode = 'satelite' | 'calles' | 'terreno';

@Component({
  selector: 'app-map-location-picker',
  standalone: true,
  imports: [CommonModule, FormsModule],
  templateUrl: './map-location-picker.component.html',
  styleUrl: './map-location-picker.component.scss',
})
export class MapLocationPickerComponent implements AfterViewInit, OnChanges, OnDestroy {
  @ViewChild('mapContainer') mapContainer?: ElementRef<HTMLDivElement>;

  @Input() latitud: number | null = null;
  @Input() longitud: number | null = null;
  @Output() locationSelected = new EventEmitter<SelectedLocation>();

  private readonly alert = inject(AlertService);
  private readonly cdr = inject(ChangeDetectorRef);

  private map?: L.Map;
  private tileLayer?: L.TileLayer;
  private labelsLayer?: L.TileLayer;
  private pinMarker?: L.Marker;
  private gpsDot?: L.CircleMarker;
  private gpsAccuracyCircle?: L.Circle;
  private watchId: number | null = null;

  searchQuery = '';
  searching = signal(false);
  tracking = signal(false);
  layerMode = signal<MapLayerMode>('satelite');
  accuracyMeters = signal<number | null>(null);
  currentGpsLat = signal<number | null>(null);
  currentGpsLng = signal<number | null>(null);

  private readonly pinIcon = L.divIcon({
    className: 'apiario-gps-pin',
    html: `<div style="
      width: 28px; height: 28px; border-radius: 50% 50% 50% 0;
      background: #d97706; border: 3px solid #ffffff;
      transform: rotate(-45deg);
      box-shadow: 0 3px 10px rgba(0,0,0,0.45);
      display: flex; align-items: center; justify-content: center;
    "><div style="width: 8px; height: 8px; background: #fff; border-radius: 50%; transform: rotate(45deg);"></div></div>`,
    iconSize: [28, 28],
    iconAnchor: [14, 28],
  });

  ngAfterViewInit(): void {
    if (!this.mapContainer) return;

    // Centro inicial por defecto: Huejutla de Reyes, Hidalgo (Huasteca Sur)
    const startLat = this.latitud ?? 21.1422;
    const startLng = this.longitud ?? -98.4197;

    this.map = L.map(this.mapContainer.nativeElement, { zoomControl: true }).setView(
      [startLat, startLng],
      this.latitud !== null ? 16 : 13
    );

    this.setLayer('satelite');

    if (this.latitud !== null && this.longitud !== null) {
      this.placeOrMovePin(this.latitud, this.longitud);
    }

    this.map.on('click', (e: L.LeafletMouseEvent) => {
      const lat = Number(e.latlng.lat.toFixed(6));
      const lng = Number(e.latlng.lng.toFixed(6));
      this.selectPoint(lat, lng);
    });

    // Garantiza que el mapa ocupe el 100% del contenedor sin franjas grises
    setTimeout(() => this.map?.invalidateSize(), 200);
  }

  ngOnChanges(): void {
    if (this.map && this.latitud !== null && this.longitud !== null) {
      this.placeOrMovePin(this.latitud, this.longitud);
      this.map.setView([this.latitud, this.longitud], Math.max(this.map.getZoom(), 16));
    }
  }

  setLayer(mode: MapLayerMode): void {
    this.layerMode.set(mode);
    if (!this.map) return;

    if (this.tileLayer) this.map.removeLayer(this.tileLayer);
    if (this.labelsLayer) {
      this.map.removeLayer(this.labelsLayer);
      this.labelsLayer = undefined;
    }

    if (mode === 'satelite') {
      this.tileLayer = L.tileLayer(
        'https://server.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}',
        { maxZoom: 19, attribution: '&copy; Esri Satélite' }
      ).addTo(this.map);

      this.labelsLayer = L.tileLayer(
        'https://services.arcgisonline.com/ArcGIS/rest/services/Reference/World_Transportation/MapServer/tile/{z}/{y}/{x}',
        { maxZoom: 19, opacity: 0.78 }
      ).addTo(this.map);
    } else if (mode === 'terreno') {
      this.tileLayer = L.tileLayer('https://{s}.tile.opentopomap.org/{z}/{x}/{y}.png', {
        maxZoom: 17,
        attribution: '&copy; OpenTopoMap',
      }).addTo(this.map);
    } else {
      this.tileLayer = L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
        maxZoom: 19,
        attribution: '&copy; OpenStreetMap',
      }).addTo(this.map);
    }
  }

  fijarEnCentroDelMapa(): void {
    if (!this.map) return;
    const center = this.map.getCenter();
    const lat = Number(center.lat.toFixed(6));
    const lng = Number(center.lng.toFixed(6));
    this.selectPoint(lat, lng);
    this.alert.success('Ubicación fijada en la mira', `${lat}, ${lng}`);
  }

  private placeOrMovePin(lat: number, lng: number): void {
    if (!this.map) return;
    if (this.pinMarker) {
      this.pinMarker.setLatLng([lat, lng]);
    } else {
      this.pinMarker = L.marker([lat, lng], {
        icon: this.pinIcon,
        draggable: true,
      }).addTo(this.map);

      this.pinMarker.on('dragend', () => {
        const pos = this.pinMarker!.getLatLng();
        this.selectPoint(Number(pos.lat.toFixed(6)), Number(pos.lng.toFixed(6)));
      });
    }
  }

  private async selectPoint(lat: number, lng: number, labelOverride?: string): Promise<void> {
    this.placeOrMovePin(lat, lng);
    this.map?.setView([lat, lng], Math.max(this.map.getZoom(), 16));

    let label = labelOverride || `${lat}, ${lng}`;
    if (!labelOverride) {
      try {
        const res = await fetch(
          `https://nominatim.openstreetmap.org/reverse?format=jsonv2&lat=${lat}&lon=${lng}`,
          { headers: { 'Accept-Language': 'es' } }
        );
        if (res.ok) {
          const data = (await res.json()) as { display_name?: string };
          if (data.display_name) {
            const shortName = data.display_name.split(',').slice(0, 3).join(',').trim();
            label = `${lat}, ${lng} - ${shortName}`;
          }
        }
      } catch {
        // Offline fallback keeps exact coordinates
      }
    }

    this.locationSelected.emit({ latitud: lat, longitud: lng, ubicacion: label });
    this.cdr.detectChanges();
  }

  onManualCoordsChange(latVal: unknown, lngVal: unknown): void {
    const lat = Number(latVal);
    const lng = Number(lngVal);
    if (!Number.isNaN(lat) && !Number.isNaN(lng) && lat >= -90 && lat <= 90 && lng >= -180 && lng <= 180) {
      this.selectPoint(Number(lat.toFixed(6)), Number(lng.toFixed(6)));
    }
  }

  toggleLiveGps(): void {
    if (this.tracking()) {
      this.stopLiveGps();
      return;
    }

    if (!navigator.geolocation) {
      this.alert.error('GPS no soportado', 'Tu navegador no soporta geolocalización.');
      return;
    }

    this.tracking.set(true);
    let firstFix = true;

    this.watchId = navigator.geolocation.watchPosition(
      (pos) => {
        const lat = Number(pos.coords.latitude.toFixed(6));
        const lng = Number(pos.coords.longitude.toFixed(6));
        const acc = Math.round(pos.coords.accuracy);

        this.currentGpsLat.set(lat);
        this.currentGpsLng.set(lng);
        this.accuracyMeters.set(acc);

        if (this.map) {
          if (this.gpsDot) {
            this.gpsDot.setLatLng([lat, lng]);
          } else {
            this.gpsDot = L.circleMarker([lat, lng], {
              radius: 8,
              color: '#ffffff',
              fillColor: '#2563eb',
              fillOpacity: 1,
              weight: 3,
            }).addTo(this.map);
          }

          if (this.gpsAccuracyCircle) {
            this.gpsAccuracyCircle.setLatLng([lat, lng]).setRadius(acc);
          } else {
            this.gpsAccuracyCircle = L.circle([lat, lng], {
              radius: acc,
              color: '#3b82f6',
              fillColor: '#3b82f6',
              fillOpacity: 0.14,
              weight: 1,
            }).addTo(this.map);
          }

          if (firstFix) {
            firstFix = false;
            this.map.setView([lat, lng], 17);
            if (this.latitud === null || this.longitud === null) {
              this.selectPoint(lat, lng);
            }
          }
        }
        this.cdr.detectChanges();
      },
      (err) => {
        this.stopLiveGps();
        this.alert.error('GPS no disponible', err.message || 'Verifica los permisos de ubicación en tu navegador.');
      },
      { enableHighAccuracy: true, maximumAge: 2000, timeout: 15000 }
    );
  }

  fijarEnMiPosicionActual(): void {
    const lat = this.currentGpsLat();
    const lng = this.currentGpsLng();
    if (lat !== null && lng !== null) {
      this.selectPoint(lat, lng);
      this.alert.success('Apiario fijado en tu posición GPS', `${lat}, ${lng}`);
    }
  }

  private stopLiveGps(): void {
    if (this.watchId !== null) {
      navigator.geolocation.clearWatch(this.watchId);
      this.watchId = null;
    }
    this.tracking.set(false);
    this.cdr.detectChanges();
  }

  /**
   * Detecta si el usuario pegó coordenadas (21.1422, -98.4197) o un enlace de Google Maps
   * (@21.1422,-98.4197 o ?q=21.1422,-98.4197) antes de buscar por nombre en Nominatim.
   */
  private parseDirectCoordinates(input: string): { lat: number; lng: number } | null {
    const match = input.match(/(-?\d{1,2}\.\d{3,8})\s*,\s*(-?\d{1,3}\.\d{3,8})/);
    if (!match) return null;
    const lat = Number(match[1]);
    const lng = Number(match[2]);
    if (lat >= -90 && lat <= 90 && lng >= -180 && lng <= 180) {
      return { lat: Number(lat.toFixed(6)), lng: Number(lng.toFixed(6)) };
    }
    return null;
  }

  async buscarLugar(event?: Event): Promise<void> {
    event?.preventDefault();
    const q = this.searchQuery.trim();
    if (!q) return;

    // 1. Si pegó link de Google Maps o coordenadas directas, ir al punto exacto sin depender de búsqueda por texto
    const parsed = this.parseDirectCoordinates(q);
    if (parsed) {
      await this.selectPoint(parsed.lat, parsed.lng);
      this.alert.success('Coordenadas detectadas', `${parsed.lat}, ${parsed.lng}`);
      return;
    }

    // 2. Búsqueda geográfica por nombre (ej. "Huejutla, Hidalgo")
    this.searching.set(true);
    try {
      const res = await fetch(
        `https://nominatim.openstreetmap.org/search?format=json&limit=1&q=${encodeURIComponent(q)}`,
        { headers: { 'Accept-Language': 'es' } }
      );
      const results = (await res.json()) as Array<{ lat: string; lon: string; display_name: string }>;
      if (results.length > 0) {
        const lat = Number(parseFloat(results[0].lat).toFixed(6));
        const lng = Number(parseFloat(results[0].lon).toFixed(6));
        const shortName = results[0].display_name.split(',').slice(0, 3).join(',').trim();
        await this.selectPoint(lat, lng, `${lat}, ${lng} - ${shortName}`);
        this.alert.success('Ubicación encontrada', shortName);
      } else {
        this.alert.warning('Sin resultados', 'No se encontró ese lugar. Intenta con municipio y estado o pega coordenadas.');
      }
    } catch {
      this.alert.error('Error al buscar', 'No se pudo consultar el mapa en línea.');
    } finally {
      this.searching.set(false);
    }
  }

  ngOnDestroy(): void {
    this.stopLiveGps();
    this.map?.remove();
  }
}
