# 🚀 Ventrix v6.0 — Roadmap de Transformación

> **Objetivo:** Convertir Ventrix de un sistema POS monolítico básico a una plataforma SaaS multi-tenant comercializable, segura y completa.

---

## 🗂️ Índice de Fases

| Fase | Nombre | Prioridad | Estado |
|------|--------|-----------|--------|
| F0 | Setup & Organización | 🔴 Crítica | ✅ Completado |
| F1 | Hardening de Seguridad | 🔴 Crítica | 🔄 En progreso |
| F2 | Multi-Tenant & SaaS Core | 🔴 Crítica | ⏳ Pendiente |
| F3 | Funcionalidades Core Faltantes | 🟠 Alta | ⏳ Pendiente |
| F4 | Reportes Avanzados | 🟡 Media | ⏳ Pendiente |
| F5 | UX/UI & Experiencia | 🟡 Media | ⏳ Pendiente |
| F6 | API REST & App Móvil | 🟢 Feature | ⏳ Pendiente |
| F7 | Wish List & Diferenciadores | 🟢 Feature | ⏳ Pendiente |

---

## FASE 1: HARDENING DE SEGURIDAD 🔴

### 1.1 Hashing de PINs ✅
- **Problema:** PINs guardados en texto plano en BD
- **Solución:** `password_hash()` con BCRYPT al guardar/crear usuarios; `password_verify()` en login
- **Archivos:** `conexion.php`, `index.php`, `usuarios.php`, `install.php`

### 1.2 Protección CSRF
- **Problema:** Sin tokens anti-CSRF en formularios POST
- **Solución:** Generar token por sesión, validar en cada POST (excepto API/JSON)
- **Archivos:** `conexion.php` (función global), todos los `<form>` y `fetch()` POST

### 1.3 Rate Limiting en Login
- **Problema:** Fuerza bruta ilimitada
- **Solución:** Tabla `login_attempts` con conteo por IP + bloqueo temporal (5 intentos → 15 min)
- **Archivos:** `index.php` (login), `install.php` (nueva tabla)

### 1.4 Configuración Externalizada
- **Problema:** Credenciales hardcodeadas en `conexion.php`
- **Solución:** Archivo `.env` (usando librería `vlucas/phpdotenv` o parse manual) + `.env.example`
- **Archivos:** `.env`, `.env.example`, `conexion.php`

### 1.5 Protección de Archivos Sensibles
- **Problema:** `install.php`, `test.php`, `admin_bd.php` accesibles sin protección
- **Solución:** 
  - `install.php`: auto-bloqueo después de instalación (crear flag `.installed`)
  - `test.php`: eliminar o proteger con IP whitelist
  - `admin_bd.php`: requerir re-autenticación con PIN admin
  - `.htaccess`: denegar acceso a `*.sql`, `*.log`, `.env`

### 1.6 HTTPS Forzado
- **Solución:** Header `Strict-Transport-Security` + redirect HTTP→HTTPS en `.htaccess`

### 1.7 Logs de Intentos Fallidos
- **Solución:** Tabla `login_attempts` y envío de alerta por email al admin tras N fallos

### 1.8 Headers de Seguridad HTTP
- `X-Frame-Options: DENY`
- `X-Content-Type-Options: nosniff`
- `Content-Security-Policy` básica
- `Referrer-Policy: strict-origin-when-cross-origin`

---

## FASE 2: MULTI-TENANT & SAAS CORE 🔴

### 2.1 Sistema Multi-Tenant
- **Problema:** Solo soporta 1 negocio por instalación
- **Solución:** 
  - Tabla maestra `tenants` (id, nombre, subdominio, db_name, db_host, db_user, db_pass, plan, activo)
  - Cada tenant tiene su propia BD aislada
  - `tenant_resolver.php`: detecta tenant por subdominio o header HTTP
  - Migración: wrapper de PDO que resuelve conexión según tenant

### 2.2 Sistema de Licenciamiento
- **Solución:** 
  - Tabla `licenses` (key, tenant_id, plan, expires_at, activo, max_users, max_products)
  - Validación en cada request (cacheada por 1h en archivo local)
  - Endpoint de activación: `POST /api/license/activate`
  - Panel admin para gestionar licencias

### 2.3 Sistema de Actualizaciones
- **Solución:**
  - Versionado semántico (`VERSION` file)
  - Endpoint `POST /api/update/check` → compara versión actual con latest
  - `updater.php`: descarga y aplica updates (solo archivos, no BD)
  - Backup automático antes de cada update

### 2.4 Gestión de Planes
- **Solución:**
  - Planes: Free (1 caja, 100 productos), Pro (3 cajas, ilimitado), Enterprise (ilimitado)
  - Features por plan en JSON: `{"multi_caja":true,"api_access":false,...}`
  - Middleware `plan_check.php` que verifica acceso a features

---

## FASE 3: FUNCIONALIDADES CORE FALTANTES 🟠

### 3.1 Devoluciones / Notas de Crédito
- **Módulo:** `devoluciones.php`
- Flujo: seleccionar factura → elegir productos a devolver → motivo → afecta inventario y crédito cliente
- PDF de nota de crédito formal

### 3.2 Cotizaciones / Presupuestos
- **Módulo:** `cotizaciones.php`
- Similar a venta pero sin afectar inventario
- Estados: pendiente, aceptada, rechazada, vencida
- Convertir cotización a venta con 1 clic
- PDF de cotización

### 3.3 Órdenes de Compra
- **Módulo:** `ordenes_compra.php`
- Flujo: crear OC → enviar a proveedor → recibir mercancía → convertir a compra
- Estados: borrador, enviada, parcial, completa, cancelada

### 3.4 Múltiples Almacenes
- Tabla `almacenes` (id, nombre, direccion)
- Columna `almacen_id` en `productos` → tabla pivote `inventario_almacenes`
- Transferencias entre almacenes: `transferencias.php`

### 3.5 Numeración Fiscal (Series)
- Tabla `series_facturacion` (id, tenant_id, tipo, serie, consecutivo, activo)
- Tipos: factura, nota_credito, nota_debito, cotizacion, orden_compra
- Auto-incremento atómico con `FOR UPDATE`

### 3.6 Impuestos Configurables
- Tabla `impuestos` (id, nombre, tasa, tipo: iva/islr/retencion, activo)
- Relación muchos-a-muchos con productos: `producto_impuestos`
- Cálculo en venta: suma de impuestos aplicables

### 3.7 Retenciones en Compras
- IVA retenido (75% en Venezuela), ISLR retenido
- Cálculo automático en registro de compras
- Reporte de retenciones para declaración

### 3.8 Cuentas por Pagar a Proveedores
- Módulo: `cuentas_pagar.php`
- Tabla `cuentas_pagar` (compra_id, proveedor_id, monto, saldo, vencimiento, estado)
- Registro de pagos parciales
- Reporte de aging

### 3.9 Toma de Inventario Físico
- Módulo: `inventario_fisico.php`
- Crear conteo → bloquear movimientos → registrar diferencias → ajustar automáticamente
- Reporte de diferencias

### 3.10 Variantes de Productos
- Tabla `productos_variantes` (id, producto_id, tipo, valor, sku, costo_adicional, precio_adicional, stock)
- Tipos: talla, color, tamaño, sabor

### 3.11 Lotes y Caducidad
- Tabla `lotes` (id, producto_id, numero_lote, fecha_vencimiento, stock)
- Alerta de productos próximos a vencer
- FIFO para ventas: consumir lotes más antiguos primero

### 3.12 Comisiones por Vendedor
- Configuración: % comisión por vendedor (configurable a nivel usuario)
- Reporte de comisiones por período

### 3.13 Descuentos Flexibles
- Tabla `descuentos`: tipo (producto/cliente/cantidad/tiempo), valor, fecha_inicio, fecha_fin
- Aplicar en carrito automáticamente
- Reglas: "2x1", "% por volumen", "cliente VIP X%"

### 3.14 Listas de Precios
- Tabla `listas_precios` (id, nombre, tenant_id)
- Asignar clientes a lista
- Precios diferenciados por lista

### 3.15 Gastos / Caja Chica
- Módulo: `gastos.php`
- Categorías de gasto: operativo, servicios, nómina, impuestos, otros
- Registro con comprobante (imagen)
- Reporte de egresos

### 3.16 Múltiples Cajas Simultáneas
- Permitir múltiples cajas abiertas en paralelo
- Control de solapamiento por turno
- Dashboard consolidado de cajas

---

## FASE 4: REPORTES AVANZADOS 🟡

### 4.1 Utilidad por Producto
- Margen bruto y neto por producto con filtro de fechas

### 4.2 Ventas por Vendedor
- Total ventas, ticket promedio, comisiones por vendedor

### 4.3 Rentabilidad por Categoría
- Margen promedio, rotación, contribución a ventas totales

### 4.4 Rotación de Inventario
- Días de inventario, índice de rotación, productos estancados

### 4.5 Tendencias y Proyecciones
- Regresión lineal simple para proyectar ventas próximos 30/60/90 días

### 4.6 Comparativa de Períodos
- Mes actual vs mes anterior, vs mismo mes año anterior

### 4.7 Horas Pico / Días Fuerte
- Heatmap de ventas por hora/día de la semana

### 4.8 Flujo de Caja
- Entradas (ventas, cobros) vs Salidas (compras, gastos, mermas)
- Saldo diario/semanal/mensual

---

## FASE 5: UX/UI & EXPERIENCIA 🟡

### 5.1 Diseño Responsive Completo
- Mobile-first con breakpoints: 480px, 768px, 1024px, 1440px
- Menú hamburguesa en móvil
- Teclado numérico virtual para tablets

### 5.2 Modo Offline (PWA)
- Service Worker con cache de assets
- Cola de transacciones offline → sincronizar al reconectar
- Indicador de estado de conexión

### 5.3 Tema Claro/Oscuro
- Toggle en navbar, guardado en localStorage
- Variables CSS para ambos temas

### 5.4 Atajos de Teclado
- F1: Buscar producto, F2: Cobrar, F4: Nuevo cliente, etc.
- Barra de atajos visible (toggle)

### 5.5 Onboarding / Tour Guiado
- 4-step intro para nuevos usuarios
- Tooltips en features principales

### 5.6 Etiquetas Mejoradas
- Selección de tamaño: 30mm, 50mm, 80mm
- Previsualización antes de imprimir
- Lote de impresión con selección múltiple

### 5.7 Ticket Térmico Real
- Integración con impresora térmica vía plugin Chrome/Edge
- Alternativa: generar PDF 80mm para impresión térmica

---

## FASE 6: API REST & APP MÓVIL 🟢

### 6.1 API RESTful
- `GET/POST/PUT/DELETE /api/v1/products`
- `GET/POST /api/v1/sales`
- `GET /api/v1/reports/*`
- Autenticación JWT (access + refresh tokens)
- Rate limiting por API key
- Documentación OpenAPI/Swagger

### 6.2 App Complementaria (Dueño)
- Dashboard en tiempo real (ventas del día, caja actual)
- Notificaciones push de eventos importantes
- Vista rápida multi-sucursal

### 6.3 Integración Pasarelas de Pago
- MercadoPago / Stripe / PayPal
- Pago con QR en caja
- Conciliación automática

---

## FASE 7: WISH LIST & DIFERENCIADORES 🟢

### 7.1 Fidelización Completa
- Canje de puntos en caja con UI dedicada
- Configuración de campañas de puntos (doble puntuación en días especiales)

### 7.2 Gift Cards
- Generar códigos de regalo con monto y vencimiento
- Usar como método de pago en caja

### 7.3 Módulo de Delivery
- Tracking de órdenes con estados
- Asignación a repartidores
- Zonas de entrega y costo

### 7.4 Programación de Precios (Ofertas)
- Fecha inicio/fin para precios de oferta
- Activación/desactivación automática por cron

### 7.5 Alertas Inteligentes
- Predicción de reorden basada en velocidad de venta (promedio móvil)
- Alerta: "Te quedan X días de stock de Y producto"

### 7.6 Consolidación Multi-Sucursal
- Dashboard unificado de múltiples tiendas
- Transferencias entre sucursales

### 7.7 Backups Cloud Automáticos
- Backup diario a Google Drive / Dropbox
- Retención configurable

### 7.8 Auditoría Avanzada
- Log de quién vio qué (productos, reportes, clientes)
- Export de logs para auditoría

### 7.9 Permisos Granulares
- Matriz de permisos: ver, crear, editar, eliminar, exportar por módulo
- Roles personalizables (no solo admin/cajero)

### 7.10 2FA
- TOTP (Google Authenticator) para admins
- Backup codes

### 7.11 Exportaciones Contables
- Libro de IVA (compras y ventas)
- Formato para contadores (Excel con formato fiscal)

### 7.12 WhatsApp Business API
- Enviar factura por WhatsApp
- Notificaciones de estado de pedido
- Catálogo digital para compartir

### 7.13 QR en Facturas
- QR con datos de factura para verificación rápida
- Link a factura digital

### 7.14 Catálogo Digital
- Página pública de productos con precios
- Compartir link con clientes
- Modo "sin precio" para compartir por WhatsApp

---

## 📋 Priorización por Esfuerzo vs Impacto

```
IMPACTO ↑
         │  F2: Multi-tenant    F6: API REST
         │  F3: Funcionalidades  F7: Wish List
         │  F1: Seguridad        
         │  F4: Reportes        F5: UX/UI
         └──────────────────────────────→ ESFUERZO
```

### Orden de Ejecución Recomendado:
1. **Sprint 1** (Semana 1-2): F1 completo (Seguridad)
2. **Sprint 2** (Semana 3-4): F3.1-F3.5 (Core faltante crítico)
3. **Sprint 3** (Semana 5-8): F2 (Multi-tenant + Licencias)
4. **Sprint 4** (Semana 9-10): F3.6-F3.16 (Resto funcionalidades)
5. **Sprint 5** (Semana 11-12): F4 (Reportes)
6. **Sprint 6** (Semana 13-14): F5 (UX/UI)
7. **Sprint 7** (Semana 15+): F6 y F7

---

## 🔧 Stack Tecnológico Propuesto

| Capa | Tecnología |
|------|------------|
| Backend | PHP 8.1+ con PDO/MySQL |
| Frontend | Vanilla JS + progresivo a Alpine.js |
| PWA | Service Worker + Web App Manifest |
| PDF | FPDF (existente) + DomPDF para templates |
| API | Rutas PHP simplificadas con JWT |
| Cache | APCu + file cache |
| Colas | Base de datos (tabla jobs) |
| Assets | Bundler simple o sin bundler con ES modules |
