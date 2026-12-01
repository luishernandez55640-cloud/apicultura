# Reporte Ejecutivo de Arquitectura, Auditoría de Seguridad, Remediación y Cumplimiento Legal

**Proyecto:** Sistema de Gestión para Empresa de Apicultura (*Apiarios del Valle*)  
**Stack:** Laravel 13 (MVC + API REST) + Angular 22 (SPA Modular + Bootstrap 5 + Chart.js) + MySQL/SQLite  
**Fecha:** 25 de noviembre de 2026  

---

## 1. Resumen de Arquitectura y Cumplimiento Funcional (Fase 1)

| Código | Requisito / Regla | Implementación Verificada |
|---|---|---|
| **RG-01** | Autenticación JWT y RBAC exacto (`Administrador`, `Apicultor de campo`, `Vendedor`) | `JwtService` (HS256 + `jti` revocable en `jwt_revoked_tokens`), middleware `jwt.auth` y `role:*`, `jwtInterceptor`, `authGuard` y `roleGuard` en Angular. |
| **RG-02** | Integridad Transaccional | `DB::transaction()` con bloqueo pesimista `lockForUpdate()` en `ColmenaService`, `TratamientoService`, `InventarioService`, `VentaService` y `CosechaService`. |
| **RG-03** | Doble Validación Cliente-Servidor | Validadores síncronos/asíncronos en Angular Reactive Forms (`noFechaFuturaValidator`, `fechaRetiroMayorIgualValidator`, `apiarioNombreUnicoValidator`) + *Form Requests* estrictos en Laravel. |
| **RG-04** | Resiliencia y Ergonomía en Campo | Bootstrap 5 responsivo con clase `.btn-field` (mín. 46px táctil), payloads JSON compactos y manejo de estados de carga/error. |
| **RN-01** | Capacidad Máxima de Apiarios | Validación atómica con `lockForUpdate()` en `ColmenaService::crear/actualizar` y protección contra reducción de `capacidad_maxima` en `ApiarioController::update`. |
| **RN-02** | Alerta Sanitaria Preventiva (>30 días Varroa) | Cálculo automático en `DashboardController` y `GET /api/alertas_sanitarias`, con tarjetas rojas críticas en Dashboard y resolución atómica al registrar tratamiento en `POST /api/tratamientos`. |
| **RN-03** | Umbral de Stock Crítico y Prevención de Stock Negativo | Bandera `alerta_stock` (`cantidad_disponible <= stock_minimo`), resaltado visual rojo en tabla Angular y bloqueo de salidas mayores al stock disponible (`422`). |
| **RN-04** | Trazabilidad de Reinas | Validación obligatoria de `genetica_reina` y `anio_reina` (rango válido) en `StoreColmenaRequest`. |
| **RN-05** | Registro Obligatorio de Cosechas | Asociación obligatoria a `id_apiario` existente y `cantidad_kg > 0` en `StoreCosechaRequest`, con gráfica comparativa Chart.js por apiario y temporada. |

---

## 2. Auditoría de Seguridad en Entorno Local Aislado (Fase 2)

> **Alcance Ético y Legal:** Todas las evaluaciones se realizaron exclusivamente sobre el entorno local aislado del propio proyecto (`c:\xampp\htdocs\proyecto_apiarios`), sin interacción con sistemas externos ni de terceros.

| ID | Vector Evaluado | Severidad | Impacto Técnico y de Negocio | Evidencia y Estado |
|---|---|---|---|---|
| **SEC-01** | Inyección SQL en filtros de búsqueda y ordenamiento (`?search=...&sort_by=...`) | **Crítica** | Extracción no autorizada de tablas comerciales (clientes, ventas, credenciales) o corrupción de datos. | **Mitigado:** Consultas Eloquent parametrizadas y lista blanca estricta (`$allowedSorts`) en `ApiarioController`. Verificado por `test_sql_injection_sort_and_search_parameters_are_neutralized`. |
| **SEC-02** | Control de Acceso Roto (RBAC / Escalación de Privilegios) | **Crítica** | Un `Apicultor de campo` o `Vendedor` podría consultar gastos operativos, alterar usuarios o leer ventas ajenas. | **Mitigado:** Middleware `role:*` en cada grupo de rutas API + registro de `ACCESS_DENIED` en `audit_logs` + `roleGuard` en Angular. Verificado por `test_rbac_blocks_privilege_escalation_and_logs_audit`. |
| **SEC-03** | Falsificación de JWT (`alg: none`), manipulación de firma y reutilización tras logout | **Alta** | Suplantación de identidad de `Administrador` o persistencia de sesión tras cierre. | **Mitigado:** Fijación estricta de algoritmo `HS256`, comparación en tiempo constante (`hash_equals`), verificación de `nbf`/`exp` y revocación de `jti` en `jwt_revoked_tokens`. Verificado por `test_unauthenticated_and_forged_jwt_are_rejected` y `test_logout_revokes_jwt_token`. |
| **SEC-04** | XSS (Stored/DOM) y exposición de token en frontend | **Alta** | Robo de sesión JWT o ejecución de scripts arbitrarios en el navegador del operador. | **Mitigado:** Interpolación escapada nativa de Angular (sin uso de `innerHTML` ni `bypassSecurityTrust*`), almacenamiento en `sessionStorage` en lugar de `localStorage`, y cabeceras `Content-Security-Policy` + `X-Content-Type-Options: nosniff`. |
| **SEC-05** | Condiciones de Carrera (Race Conditions) y Manipulación de Total en Ventas / Capacidad de Apiario | **Alta** | Stock negativo bajo ventas concurrentes, fraude financiero enviando `total: 1.00`, o sobrecupo de colmenas (RN-01). | **Mitigado:** `DB::transaction()` + `lockForUpdate()` con orden determinista de ítems (prevención de deadlocks) y recálculo obligatorio del `total` en el servidor (`VentaService`). Verificado por `test_rf04_rf05_rn03_inventory_threshold_and_server_side_sale_total` y `test_rn01_and_rn04_apiary_capacity_and_queen_traceability`. |
| **SEC-06** | Fuerza bruta en Login, CORS permisivo y cabeceras HTTP faltantes | **Media** | Compromiso de contraseñas, secuestro por clickjacking o llamadas cross-origin no autorizadas. | **Mitigado:** `RateLimiter::for('login')` (5 intentos/min → HTTP `429`), `config/cors.php` restringido a orígenes explícitos, `SecurityHeadersMiddleware` (`X-Frame-Options: DENY`, `X-Content-Type-Options: nosniff`, `CSP`, `HSTS` en HTTPS) y `APP_DEBUG=false` en `.env.example`. Verificado por `test_login_rate_limiting_blocks_brute_force`. |

---

## 3. Remediación (Hardening) y Evidencia de Pruebas Automatizadas (Fase 3)

### Controles Estructurales Implementados
- **Criptografía:** Contraseñas hasheadas con `Bcrypt` (`BCRYPT_ROUNDS=12`, compatible con `Argon2id` vía `config/hashing.php`), JWT firmado con HMAC-SHA256 y `hash_equals()`.
- **Concurrencia e Integridad:** Bloqueo pesimista (`lockForUpdate()`) en inventario, ventas y asignación de colmenas.
- **Trazabilidad:** Bitácora centralizada `audit_logs` para inicios de sesión (exitosos/fallidos), denegaciones de acceso (`403`), operaciones CRUD críticas y solicitudes ARCO.

### Resultados de Ejecución de Suites de Pruebas
- **Backend (Laravel PHPUnit):** `13 passed (13 tests, 50 assertions)` — 0 fallos.
- **Frontend (Angular Vitest):** `4 passed (2 test files, 4 tests)` — 0 fallos.
- **Compilación Producción Angular (`ng build`):** Exitosa sin errores de TypeScript ni plantillas.

---

## 4. Análisis de Cumplimiento con la Ley Mexicana (Fase 4)

### 4.1. Código Penal Federal (Delitos Informáticos — Arts. 211 bis 1 a 211 bis 7)
- **Marco aplicable:** Los artículos **211 bis 1 a 211 bis 7** del Código Penal Federal tipifican como delito el acceso ilícito a sistemas y equipos de informática protegidos por algún mecanismo de seguridad, así como conocer, copiar, modificar o destruir información sin autorización (incluyendo agravantes para sistemas del Estado o instituciones financieras).
- **Controles del sistema:**
  1. **Mecanismos de seguridad efectivos:** Autenticación JWT con revocación, control de acceso basado en roles (`Administrador`, `Apicultor de campo`, `Vendedor`), cifrado de contraseñas y limitación de tasa (`throttle`).
  2. **Trazabilidad y evidencia forense:** Tabla `audit_logs` con registro de `user_id`, `rol`, `accion`, `recurso`, `ip_address`, `user_agent` y marca de tiempo para investigar incidentes o accesos indebidos.
  3. **Regla ética y jurídica de pruebas de seguridad:** Las pruebas de auditoría ofensiva o *pentesting* **únicamente** deben ejecutarse sobre entornos locales propios o infraestructura de terceros cuando exista **autorización expresa, previa y por escrito** del titular del sistema (delimitando alcance, ventana de pruebas y reglas de compromiso).

### 4.2. Ley Federal de Protección de Datos Personales en Posesión de los Particulares (LFPDPPP)
- **Inventario de datos personales tratados:**
  - *Clientes:* nombre, teléfono, dirección y tipo de cliente.
  - *Proveedores:* empresa, teléfono, correo electrónico y dirección.
  - *Empleados/Usuarios:* nombre, teléfono, usuario, correo y rol.
  - *Datos personales sensibles:* **No se recolectan** (principio de proporcionalidad y minimización).
- **Cumplimiento implementado en el sistema:**
  1. **Aviso de Privacidad Integral:** Disponible públicamente en `GET /api/privacidad/aviso` y en la vista `/privacidad` del SPA Angular, especificando responsable, finalidades primarias, ausencia de datos sensibles y medios para ejercer derechos ARCO.
  2. **Consentimiento expreso:** Validación obligatoria de `consentimiento_privacidad` al dar de alta clientes y registro de `aviso_privacidad_aceptado_at` en usuarios.
  3. **Flujo operativo de Derechos ARCO (Acceso, Rectificación, Cancelación y Oposición):** Endpoint público con *rate limiting* (`POST /api/privacidad/arco`) que emite un **folio único** y calcula automáticamente la fecha límite de respuesta a **20 días hábiles** (art. 32 LFPDPPP), más panel administrativo para seguimiento y resolución (`GET/PUT /api/privacidad/arco`).
  4. **Medidas de seguridad técnicas y administrativas:** RBAC estricto para evitar que personal no autorizado consulte directorios de clientes, proveedores o empleados, sumado a protección contra eliminación accidental de historiales fiscales/comerciales.
