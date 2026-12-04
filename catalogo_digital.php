<?php
/**
 * Ventrix v6.0 — Catálogo Digital Público
 * Página pública de productos para compartir con clientes (sin login)
 */
require_once 'conexion.php';

$page_title = '🛍️ Catálogo Digital Público';

$cfg = $conexion->query("SELECT nombre_negocio, telefono, rif, direccion FROM config LIMIT 1")->fetch(PDO::FETCH_ASSOC);
$negocio = $cfg['nombre_negocio'] ?? 'Mi Negocio';
$categorias = $conexion->query("SELECT * FROM categorias ORDER BY nombre")->fetchAll(PDO::FETCH_ASSOC);

$catId = intval($_GET['categoria'] ?? 0);
$buscar = trim($_GET['buscar'] ?? '');
$modo = $_GET['modo'] ?? 'precios'; // 'precios' o 'sin_precios'

$sql = "SELECT * FROM productos WHERE stock > 0";
$params = [];

if ($catId > 0) {
    $sql .= " AND categoria_id = :cat";
    $params[':cat'] = $catId;
}

if ($buscar !== '') {
    $sql .= " AND (nombre LIKE :q OR codigo LIKE :q2)";
    $params[':q'] = "%{$buscar}%";
    $params[':q2'] = "%{$buscar}%";
}

$sql .= " ORDER BY nombre";
$stmt = $conexion->prepare($sql);
$stmt->execute($params);
$productos = $stmt->fetchAll(PDO::FETCH_ASSOC);

$tasa = function_exists('obtenerTasa') ? obtenerTasa() : 1;
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($negocio) ?> · Catálogo Digital</title>
    <link rel="stylesheet" href="assets/css/estilos.css">
    <style>
        :root {
            --glass-bg: rgba(25, 25, 55, 0.7);
            --glass-border: rgba(255, 255, 255, 0.08);
            --accent-glow: rgba(124, 111, 247, 0.25);
        }
        body {
            background-color: var(--bg-primary, #0a0a14);
            color: var(--text-primary, #e8eaf0);
            font-family: 'Source Sans Pro', -apple-system, BlinkMacSystemFont, sans-serif;
            margin: 0;
            padding: 0;
            min-height: 100vh;
        }

        .catalogo-container {
            max-width: 1200px;
            margin: 0 auto;
            padding: 24px 16px 80px 16px;
        }

        .header-catalogo {
            background: var(--glass-bg);
            backdrop-filter: blur(16px);
            -webkit-backdrop-filter: blur(16px);
            border-radius: 16px;
            padding: 30px 24px;
            text-align: center;
            box-shadow: 0 8px 32px rgba(0,0,0,0.3);
            margin-bottom: 24px;
            border: 1px solid var(--glass-border);
        }

        .modo-btn {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 8px 18px;
            border-radius: 20px;
            font-size: 13px;
            font-weight: 600;
            text-decoration: none;
            margin: 0 4px;
            transition: all 0.3s ease;
        }

        .modo-activo {
            background: linear-gradient(135deg, #7c6ff7, #5eead4);
            color: #0a0a14;
            box-shadow: 0 4px 15px rgba(124, 111, 247, 0.3);
        }

        .modo-inactivo {
            background: rgba(255, 255, 255, 0.05);
            color: var(--text-secondary, #9498b0);
            border: 1px solid var(--glass-border);
        }
        .modo-inactivo:hover {
            background: rgba(255, 255, 255, 0.1);
            color: #fff;
        }

        .filtros-box {
            background: var(--glass-bg);
            backdrop-filter: blur(16px);
            -webkit-backdrop-filter: blur(16px);
            padding: 18px;
            border-radius: 14px;
            border: 1px solid var(--glass-border);
            display: flex;
            gap: 14px;
            flex-wrap: wrap;
            margin-bottom: 25px;
            box-shadow: 0 8px 32px rgba(0,0,0,0.2);
        }

        .form-control {
            background: rgba(255, 255, 255, 0.04);
            border: 1px solid var(--glass-border);
            border-radius: 10px;
            color: var(--text-primary, #fff);
            padding: 10px 14px;
            font-size: 0.95rem;
            transition: all 0.3s ease;
        }
        .form-control:focus {
            outline: none;
            border-color: var(--accent, #7c6ff7);
            box-shadow: 0 0 0 3px var(--accent-glow);
        }
        .form-control::placeholder {
            color: #64748b;
        }
        select.form-control option {
            background: #12122d;
            color: #fff;
        }

        .grid-productos {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(220px, 1fr));
            gap: 20px;
        }

        .product-card {
            background: var(--glass-bg);
            backdrop-filter: blur(16px);
            -webkit-backdrop-filter: blur(16px);
            border: 1px solid var(--glass-border);
            border-radius: 14px;
            padding: 20px;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            transition: transform 0.3s ease, box-shadow 0.3s ease;
            box-shadow: 0 4px 20px rgba(0,0,0,0.2);
        }

        .product-card:hover {
            transform: translateY(-4px);
            box-shadow: 0 10px 30px rgba(124, 111, 247, 0.15);
            border-color: rgba(124, 111, 247, 0.3);
        }

        /* Imagen del producto */
        .product-img-wrap {
            width: 100%;
            aspect-ratio: 1 / 1;
            border-radius: 10px;
            overflow: hidden;
            background: rgba(255, 255, 255, 0.03);
            border: 1px solid var(--glass-border);
            margin-bottom: 14px;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .product-img-wrap img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            transition: transform 0.4s ease;
            display: block;
            cursor: zoom-in;
        }

        .product-card:hover .product-img-wrap img {
            transform: scale(1.06);
        }

        .product-img-placeholder {
            font-size: 42px;
            opacity: 0.35;
            user-select: none;
        }

        /* ============ LIGHTBOX ============ */
        .lightbox {
            position: fixed;
            inset: 0;
            background: rgba(5, 5, 15, 0.92);
            backdrop-filter: blur(8px);
            -webkit-backdrop-filter: blur(8px);
            display: none;
            align-items: center;
            justify-content: center;
            z-index: 9999;
            padding: 24px;
            opacity: 0;
            transition: opacity 0.25s ease;
        }

        .lightbox.on {
            display: flex;
            opacity: 1;
        }

        .lightbox-content {
            position: relative;
            max-width: min(90vw, 900px);
            max-height: 88vh;
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 16px;
            transform: scale(0.94);
            transition: transform 0.25s ease;
        }

        .lightbox.on .lightbox-content {
            transform: scale(1);
        }

        .lightbox-img-wrap {
            background: rgba(255, 255, 255, 0.04);
            border: 1px solid var(--glass-border);
            border-radius: 16px;
            padding: 10px;
            box-shadow: 0 20px 60px rgba(0,0,0,0.6);
            display: flex;
            align-items: center;
            justify-content: center;
            max-width: 100%;
            max-height: 78vh;
        }

        .lightbox-img-wrap img {
            max-width: 100%;
            max-height: 74vh;
            object-fit: contain;
            border-radius: 10px;
            display: block;
        }

        .lightbox-info {
            text-align: center;
            color: #e8eaf0;
            max-width: 600px;
        }

        .lightbox-info .lb-nombre {
            font-size: 17px;
            font-weight: 700;
            margin-bottom: 4px;
        }

        .lightbox-info .lb-codigo {
            font-size: 12px;
            color: #9498b0;
            margin-bottom: 6px;
        }

        .lightbox-info .lb-precio {
            font-size: 18px;
            font-weight: 700;
            color: #4ade80;
        }

        .lightbox-close {
            position: absolute;
            top: -14px;
            right: -14px;
            width: 42px;
            height: 42px;
            border-radius: 50%;
            background: linear-gradient(135deg, #7c6ff7, #5eead4);
            color: #0a0a14;
            border: none;
            font-size: 22px;
            font-weight: 700;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            box-shadow: 0 6px 20px rgba(124, 111, 247, 0.5);
            transition: transform 0.2s ease;
            line-height: 1;
            padding: 0;
            z-index: 2;
        }

        .lightbox-close:hover {
            transform: scale(1.1) rotate(90deg);
        }

        .lightbox-nav {
            position: absolute;
            top: 50%;
            transform: translateY(-50%);
            width: 48px;
            height: 48px;
            border-radius: 50%;
            background: rgba(255, 255, 255, 0.08);
            border: 1px solid var(--glass-border);
            color: #fff;
            font-size: 22px;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            transition: all 0.2s ease;
            user-select: none;
            padding: 0;
        }

        .lightbox-nav:hover {
            background: rgba(124, 111, 247, 0.3);
            border-color: rgba(124, 111, 247, 0.6);
            transform: translateY(-50%) scale(1.08);
        }

        .lightbox-nav.prev { left: 16px; }
        .lightbox-nav.next { right: 16px; }

        .lightbox-nav:disabled {
            opacity: 0.25;
            cursor: not-allowed;
        }

        .lightbox-nav:disabled:hover {
            background: rgba(255, 255, 255, 0.08);
            border-color: var(--glass-border);
            transform: translateY(-50%);
        }

        .lightbox-counter {
            position: absolute;
            bottom: -34px;
            left: 50%;
            transform: translateX(-50%);
            font-size: 12px;
            color: #9498b0;
            background: rgba(255, 255, 255, 0.06);
            padding: 4px 12px;
            border-radius: 20px;
            border: 1px solid var(--glass-border);
            white-space: nowrap;
        }

        @media (max-width: 600px) {
            .lightbox-close { top: -8px; right: -8px; width: 36px; height: 36px; font-size: 18px; }
            .lightbox-nav { width: 40px; height: 40px; font-size: 18px; }
            .lightbox-nav.prev { left: 6px; }
            .lightbox-nav.next { right: 6px; }
        }

        .whatsapp-btn {
            position: fixed;
            bottom: 25px;
            right: 25px;
            background: #25d366;
            color: #ffffff;
            width: 58px;
            height: 58px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 28px;
            box-shadow: 0 6px 20px rgba(37, 211, 102, 0.4);
            text-decoration: none;
            z-index: 100;
            transition: transform 0.3s ease, box-shadow 0.3s ease;
        }

        .whatsapp-btn:hover {
            transform: scale(1.1);
            box-shadow: 0 8px 25px rgba(37, 211, 102, 0.6);
        }

        /* Evitar scroll del body cuando el lightbox está abierto */
        body.lb-open {
            overflow: hidden;
        }
    </style>
</head>
<body>

<div class="catalogo-container">
    <!-- Header público -->
    <div class="header-catalogo">
        <h1 style="margin:0 0 8px 0; color:var(--text-primary, #fff); font-size: 1.8rem;">🛍️ <?= htmlspecialchars($negocio) ?></h1>
        <p style="margin:0; color:var(--text-secondary, #9498b0); font-size:14px;">
            <?= htmlspecialchars($cfg['direccion'] ?? '') ?> 
            <?= !empty($cfg['telefono']) ? ' | 📞 ' . htmlspecialchars($cfg['telefono']) : '' ?> 
            <?= !empty($cfg['rif']) ? ' | RIF: ' . htmlspecialchars($cfg['rif']) : '' ?>
        </p>

        <div style="margin-top:20px;">
            <a href="?modo=precios<?= $catId ? '&categoria='.$catId : '' ?><?= $buscar ? '&buscar='.urlencode($buscar) : '' ?>" class="modo-btn <?= $modo == 'precios' ? 'modo-activo' : 'modo-inactivo' ?>">
                💰 Con Precios
            </a>
            <a href="?modo=sin_precios<?= $catId ? '&categoria='.$catId : '' ?><?= $buscar ? '&buscar='.urlencode($buscar) : '' ?>" class="modo-btn <?= $modo == 'sin_precios' ? 'modo-activo' : 'modo-inactivo' ?>">
                📋 Sin Precios
            </a>
        </div>
    </div>

    <!-- Buscador y Categorías -->
    <form method="GET" action="catalogo_digital.php" class="filtros-box">
        <input type="hidden" name="modo" value="<?= htmlspecialchars($modo) ?>">
        
        <input type="text" name="buscar" placeholder="🔍 Buscar producto por nombre o código..." value="<?= htmlspecialchars($buscar) ?>" onchange="this.form.submit()" class="form-control" style="flex:2; min-width:200px;">
        
        <select name="categoria" onchange="this.form.submit()" class="form-control" style="flex:1; min-width:180px;">
            <option value="">Todas las categorías</option>
            <?php foreach ($categorias as $c): ?>
                <option value="<?= $c['id'] ?>" <?= $catId == $c['id'] ? 'selected' : '' ?>>
                    <?= htmlspecialchars($c['icono'] ?? '📦') ?> <?= htmlspecialchars($c['nombre']) ?>
                </option>
            <?php endforeach; ?>
        </select>
    </form>

    <!-- Lista de Productos -->
    <?php if (count($productos) > 0): ?>
        <?php
        // Recolectamos solo los productos con imagen para el lightbox
        $conImagen = array_values(array_filter($productos, fn($p) => trim($p['imagen_url'] ?? '') !== ''));
        $totalConImagen = count($conImagen);
        ?>
        <div class="grid-productos" id="gridProductos">
            <?php foreach ($productos as $p): 
                $precio = function_exists('precioVentaEfectivo') ? precioVentaEfectivo($p, $tasa) : (floatval($p['precio_bs'] ?? 0));
                $imgUrl = trim($p['imagen_url'] ?? '');
                // Índice del producto dentro del array de los que tienen imagen (para lightbox)
                $lbIndex = -1;
                if ($imgUrl !== '') {
                    $lbIndex = array_search($p['id'], array_column($conImagen, 'id'), true);
                }
            ?>
                <div class="product-card">
                    <!-- Imagen del producto -->
                    <div class="product-img-wrap">
                        <?php if ($imgUrl !== ''): ?>
                            <img 
                                src="<?= htmlspecialchars($imgUrl) ?>" 
                                alt="<?= htmlspecialchars($p['nombre']) ?>" 
                                loading="lazy"
                                data-lb-index="<?= (int)$lbIndex ?>"
                                onerror="this.parentElement.innerHTML='<span class=&quot;product-img-placeholder&quot;>🖼️</span>';"
                            >
                        <?php else: ?>
                            <span class="product-img-placeholder">🖼️</span>
                        <?php endif; ?>
                    </div>

                    <div>
                        <strong style="font-size:16px; color:var(--text-primary, #fff); display:block; margin-bottom:6px;">
                            <?= htmlspecialchars($p['nombre']) ?>
                        </strong>
                        
                        <?php if (!empty($p['codigo'])): ?>
                            <small style="color:var(--text-secondary, #9498b0); font-size:12px; display:block; margin-bottom:12px;">
                                Cód: <?= htmlspecialchars($p['codigo']) ?>
                            </small>
                        <?php endif; ?>
                    </div>

                    <div style="margin-top:15px; border-top:1px dashed var(--glass-border); padding-top:12px;">
                        <?php if ($modo == 'precios'): ?>
                            <div style="font-size:18px; font-weight:bold; color:#4ade80;">
                                Bs. <?= number_format($precio, 2) ?>
                            </div>
                            <?php if (floatval($p['precio_usd'] ?? 0) > 0): ?>
                                <small style="color:var(--text-secondary, #9498b0); font-size:12px;">
                                    ≈ $<?= number_format($p['precio_usd'], 2) ?> USD
                                </small>
                            <?php endif; ?>
                        <?php else: ?>
                            <div style="font-size:14px; color:var(--text-secondary, #9498b0); font-style:italic;">
                                Consultar precio
                            </div>
                        <?php endif; ?>

                        <div style="margin-top:8px; font-size:12px; color:#34d399; font-weight:bold;">
                            <?= $p['stock'] > 0 ? '✅ Disponible' : '❌ Agotado' ?>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php else: ?>
        <div style="text-align:center; color:var(--text-secondary, #9498b0); padding:50px 0; background:var(--glass-bg); backdrop-filter:blur(16px); border-radius:14px; border:1px solid var(--glass-border);">
            <p style="font-size:16px; margin:0;">No se encontraron productos disponibles en esta búsqueda.</p>
        </div>
    <?php endif; ?>

    <!-- Pie de página -->
    <div style="text-align:center; margin-top:40px; color:var(--text-secondary, #9498b0); font-size:12px;">
        © <?= date('Y') ?> <?= htmlspecialchars($negocio) ?> — Catálogo Digital Público
    </div>
</div>

<!-- ============ LIGHTBOX ============ -->
<div class="lightbox" id="lightbox" role="dialog" aria-modal="true" aria-label="Vista ampliada del producto">
    <div class="lightbox-content">
        <button type="button" class="lightbox-close" id="lbClose" aria-label="Cerrar">&times;</button>

        <?php if ($totalConImagen > 1): ?>
            <button type="button" class="lightbox-nav prev" id="lbPrev" aria-label="Anterior">‹</button>
            <button type="button" class="lightbox-nav next" id="lbNext" aria-label="Siguiente">›</button>
        <?php endif; ?>

        <div class="lightbox-img-wrap">
            <img id="lbImg" src="" alt="">
        </div>

        <div class="lightbox-info">
            <div class="lb-nombre" id="lbNombre"></div>
            <div class="lb-codigo" id="lbCodigo"></div>
            <?php if ($modo == 'precios'): ?>
                <div class="lb-precio" id="lbPrecio"></div>
            <?php endif; ?>
        </div>

        <?php if ($totalConImagen > 1): ?>
            <div class="lightbox-counter" id="lbCounter">1 / <?= $totalConImagen ?></div>
        <?php endif; ?>
    </div>
</div>

<!-- Datos para el lightbox (JSON) -->
<script>
    window.__LB_PRODUCTS__ = <?= json_encode(array_map(function($p) use ($tasa, $modo) {
        return [
            'id'     => (int)$p['id'],
            'nombre' => $p['nombre'],
            'codigo' => $p['codigo'] ?? '',
            'img'    => $p['imagen_url'] ?? '',
            'precio' => $modo === 'precios'
                ? number_format(
                    function_exists('precioVentaEfectivo') ? precioVentaEfectivo($p, $tasa) : (floatval($p['precio_bs'] ?? 0)),
                    2, '.', ''
                  )
                : null,
            'precio_usd' => $modo === 'precios' ? floatval($p['precio_usd'] ?? 0) : null,
        ];
    }, array_values(array_filter($productos, fn($p) => trim($p['imagen_url'] ?? '') !== ''))), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
</script>

<!-- Botón de WhatsApp flotante -->
<?php if (!empty($cfg['telefono'])): 
    $numWa = preg_replace('/[^0-9]/', '', $cfg['telefono']);
?>
    <a href="https://wa.me/58<?= $numWa ?>?text=Hola,%20vi%20su%20cat%C3%A1logo%20digital%20y%20me%20gustar%C3%ADa%20consultar%20sobre..." 
       class="whatsapp-btn" 
       target="_blank" 
       title="Consultar por WhatsApp">
       💬
    </a>
<?php endif; ?>

<script>
(function () {
    'use strict';

    const lb        = document.getElementById('lightbox');
    const lbImg     = document.getElementById('lbImg');
    const lbNombre  = document.getElementById('lbNombre');
    const lbCodigo  = document.getElementById('lbCodigo');
    const lbPrecio  = document.getElementById('lbPrecio');
    const lbCounter = document.getElementById('lbCounter');
    const btnClose  = document.getElementById('lbClose');
    const btnPrev   = document.getElementById('lbPrev');
    const btnNext   = document.getElementById('lbNext');

    const productos = Array.isArray(window.__LB_PRODUCTS__) ? window.__LB_PRODUCTS__ : [];
    let current = 0;

    const total = productos.length;
    if (total === 0) return; // Nada que hacer

    function render() {
        const p = productos[current];
        if (!p) return;

        lbImg.src = p.img;
        lbImg.alt = p.nombre || '';

        lbNombre.textContent = p.nombre || '';
        lbCodigo.textContent = p.codigo ? ('Cód: ' + p.codigo) : '';

        if (lbPrecio) {
            if (p.precio) {
                let txt = 'Bs. ' + Number(p.precio).toLocaleString('es-VE', {
                    minimumFractionDigits: 2, maximumFractionDigits: 2
                });
                if (p.precio_usd && Number(p.precio_usd) > 0) {
                    txt += '  ·  ≈ $' + Number(p.precio_usd).toLocaleString('es-VE', {
                        minimumFractionDigits: 2, maximumFractionDigits: 2
                    });
                }
                lbPrecio.textContent = txt;
            } else {
                lbPrecio.textContent = '';
            }
        }

        if (lbCounter) {
            lbCounter.textContent = (current + 1) + ' / ' + total;
        }

        if (btnPrev) btnPrev.disabled = total <= 1;
        if (btnNext) btnNext.disabled = total <= 1;
    }

    function open(index) {
        current = Math.max(0, Math.min(index, total - 1));
        render();
        lb.classList.add('on');
        document.body.classList.add('lb-open');
    }

    function close() {
        lb.classList.remove('on');
        document.body.classList.remove('lb-open');
        // Limpiar después de la transición
        setTimeout(() => { lbImg.src = ''; }, 250);
    }

    function next() {
        if (total <= 1) return;
        current = (current + 1) % total;
        render();
    }

    function prev() {
        if (total <= 1) return;
        current = (current - 1 + total) % total;
        render();
    }

    // Click en las imágenes del grid
    document.querySelectorAll('.product-img-wrap img[data-lb-index]').forEach(function (img) {
        img.addEventListener('click', function () {
            const idx = parseInt(this.dataset.lbIndex, 10);
            if (!Number.isNaN(idx) && idx >= 0) open(idx);
        });
    });

    // Cerrar
    btnClose.addEventListener('click', close);
    lb.addEventListener('click', function (e) {
        // Click fuera del contenido cierra
        if (e.target === lb) close();
    });

    // Navegación
    if (btnPrev) btnPrev.addEventListener('click', function (e) { e.stopPropagation(); prev(); });
    if (btnNext) btnNext.addEventListener('click', function (e) { e.stopPropagation(); next(); });

    // Teclado
    document.addEventListener('keydown', function (e) {
        if (!lb.classList.contains('on')) return;
        if (e.key === 'Escape')      { e.preventDefault(); close(); }
        else if (e.key === 'ArrowRight') { e.preventDefault(); next(); }
        else if (e.key === 'ArrowLeft')  { e.preventDefault(); prev(); }
    });

    // Swipe en móvil
    let touchStartX = 0;
    let touchStartY = 0;
    lb.addEventListener('touchstart', function (e) {
        if (e.touches.length !== 1) return;
        touchStartX = e.touches[0].clientX;
        touchStartY = e.touches[0].clientY;
    }, { passive: true });

    lb.addEventListener('touchend', function (e) {
        if (!lb.classList.contains('on')) return;
        const dx = e.changedTouches[0].clientX - touchStartX;
        const dy = e.changedTouches[0].clientY - touchStartY;
        // Swipe horizontal (ignorar si fue más vertical)
        if (Math.abs(dx) > 60 && Math.abs(dx) > Math.abs(dy)) {
            if (dx < 0) next(); else prev();
        }
    }, { passive: true });
})();
</script>

</body>
</html>