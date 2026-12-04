<?php
/**
 * Ventrix v6.0 — README principal
 */
?>
# 🚀 Ventrix v6.0 — Sistema de Ventas e Inventario

**Sistema POS completo para PyMEs en Venezuela**  
Multi-moneda (Bs + USD con tasa BCV) · Inventario · Facturación PDF · Control de Caja · SaaS Multi-Tenant

---

## 📦 Módulos

| Módulo | Archivo | Estado |
|--------|---------|--------|
| 🔐 Punto de Venta | `index.php` | ✅ Completo |
| 📦 Productos | `productos.php` | ✅ Completo |
| 👥 Clientes | `clientes.php` | ✅ Completo |
| 🏭 Proveedores | `proveedores.php` | ✅ Completo |
| 📥 Compras | `compras.php` | ✅ Completo |
| 📋 Créditos | `creditos.php` | ✅ Completo |
| 📌 Apartados | `apartados.php` | ✅ Completo |
| 💵 Cierre de Caja | `cierre_caja.php` | ✅ Completo |
| 📊 Dashboard | `dashboard.php` | ✅ Completo |
| 📑 Reportes | `reportes.php` | ✅ Completo |
| 📈 Kárdex | `kardex.php` | ✅ Completo |
| 🗑️ Mermas | `mermas.php` | ✅ Completo |
| 🔐 Usuarios | `usuarios.php` | ✅ Completo |
| 🏷️ Categorías | `categorias.php` | ✅ Completo |
| 📜 Historial | `ventas_historial.php` | ✅ Completo |
| 📄 Factura PDF | `generar_factura.php` | ✅ Completo |
| 🖨️ Etiquetas | `etiquetas.php` | ✅ Completo |
| 📤 Importar Excel | `importar_excel.php` | ✅ Completo |
| 🔄 **Devoluciones** | `devoluciones.php` | 🆕 v6 |
| 📋 **Cotizaciones** | `cotizaciones.php` | 🆕 v6 |
| 📦 **Órdenes de Compra** | `ordenes_compra.php` | 🆕 v6 |
| 💸 **Gastos/Caja Chica** | `gastos.php` | 🆕 v6 |
| 📐 **Variantes** | `variantes.php` | 🆕 v6 |
| 💵 **Comisiones** | `comisiones.php` | 🆕 v6 |
| 🎯 **Metas** | `metas.php` | 🆕 v6 |
| 🏷️ **Descuentos** | `descuentos.php` | 🆕 v6 |
| 💲 **Precios x Cliente** | `precios_cliente.php` | 🆕 v6 |
| 📋 **Cuentas por Pagar** | `cuentas_pagar.php` | 🆕 v6 |
| 📦 **Inventario Físico** | `inventario_fisico.php` | 🆕 v6 |
| 📅 **Lotes/Vencimiento** | `lotes.php` | 🆕 v6 |
| 🏪 **Almacenes** | `almacenes.php` | 🆕 v6 |
| 🎁 **Gift Cards** | `gift_cards.php` | 🆕 v6 |
| ⭐ **Fidelización** | `fidelizacion.php` | 🆕 v6 |
| 📊 **Reportes Avanzados** | `reportes_avanzados.php` | 🆕 v6 |
| 💵 **Cajas Simultáneas** | `cajas_simultaneas.php` | 🆕 v6 |
| 🔌 **API REST** | `api/index.php` | 🆕 v6 |
| 📱 **PWA** | `manifest.json` + `sw.js` | 🆕 v6 |
| 🎨 **Tema Claro/Oscuro** | `tema.css` | 🆕 v6 |
| ⌨️ **Atajos de Teclado** | `atajos.js` | 🆕 v6 |
| 📧 **Email** | `notificaciones_email.php` | 🆕 v6 |

---

## 🔐 Seguridad v6.0

- ✅ PINs con bcrypt (`password_hash`) + migración automática
- ✅ Protección CSRF en todos los formularios
- ✅ Rate limiting (5 intentos → 15 min bloqueo)
- ✅ Configuración `.env` (sin credenciales hardcodeadas)
- ✅ Headers de seguridad HTTP (CSP, HSTS, X-Frame-Options)
- ✅ 2FA preparado (TOTP Google Authenticator)
- ✅ Auditoría de intentos de login

---

## ⚡ Instalación Rápida

1. Copiar `.env.example` → `.env` y editar credenciales DB
2. `http://localhost/Ventrix/install.php`
3. Ejecutar `migrations/001_v6_tables.sql` para nuevas tablas
4. `http://localhost/Ventrix/` (Admin: 1234 / Cajero: 0000)

---

**Ventrix v6.0** — Construido con ❤️ para comercios venezolanos 🇻🇪
