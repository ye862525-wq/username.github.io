/* ============================================================
   Ventrix v8 — Sistema Unificado de Temas y Colores
   - Persistencia en localStorage
   - Sincronización con ajustes de BD
   - Botones de color del sidebar funcionales
   - Dark/Light toggle
   ============================================================ */
(function() {
    'use strict';

    // Definición de temas de acento (para las bolitas del sidebar)
    var ACCENT_THEMES = {
        purple: { '--accent': '#7c6ff7', '--accent-glow': 'rgba(124,111,247,0.4)', '--border-glow': 'rgba(120,100,255,0.15)' },
        blue:   { '--accent': '#3b82f6', '--accent-glow': 'rgba(59,130,246,0.4)', '--border-glow': 'rgba(59,130,246,0.15)' },
        green:  { '--accent': '#22c55e', '--accent-glow': 'rgba(34,197,94,0.4)', '--border-glow': 'rgba(34,197,94,0.15)' },
        orange: { '--accent': '#f97316', '--accent-glow': 'rgba(249,115,22,0.4)', '--border-glow': 'rgba(249,115,22,0.15)' },
        pink:   { '--accent': '#ec4899', '--accent-glow': 'rgba(236,72,153,0.4)', '--border-glow': 'rgba(236,72,153,0.15)' },
        teal:   { '--accent': '#14b8a6', '--accent-glow': 'rgba(20,184,166,0.4)', '--border-glow': 'rgba(20,184,166,0.15)' }
    };

    // Objeto VentrixTheme global
    window.VentrixTheme = {
        /** Aplicar un tema de color por nombre */
        apply: function(themeName) {
            if (!ACCENT_THEMES[themeName]) return;
            var colors = ACCENT_THEMES[themeName];
            var root = document.documentElement;
            for (var key in colors) {
                if (colors.hasOwnProperty(key)) {
                    root.style.setProperty(key, colors[key]);
                }
            }
            localStorage.setItem('ventrix_accent_theme', themeName);
            // También guardar en BD
            this._saveToServer(themeName);
        },

        /** Obtener el tema de acento actual */
        getCurrentAccent: function() {
            return localStorage.getItem('ventrix_accent_theme') || 'purple';
        },

        /** Alternar dark/light */
        toggleMode: function() {
            var isLight = document.documentElement.classList.contains('light-mode');
            this.setMode(isLight ? 'dark' : 'light');
        },

        /** Establecer modo (dark/light) */
        setMode: function(mode) {
            var isLight = (mode === 'light');
            document.documentElement.classList.toggle('light-mode', isLight);
            localStorage.setItem('ventrix_theme', mode);
            var toggle = document.getElementById('dark-mode-toggle');
            if (toggle) toggle.checked = !isLight;
        },

        /** Guardar tema de acento en BD */
        _saveToServer: function(themeName) {
            try {
                var fd = new FormData();
                fd.append('accion', 'tema_color');
                fd.append('tema', themeName);
                fetch('guardar_ajustes.php', { method: 'POST', body: fd });
            } catch(e) {}
        },

        /** Aplicar colores de fondo/texto desde BD */
        applyColorsFromDB: function(bg, fg, img) {
            if (bg) document.body.style.background = bg;
            if (fg) document.body.style.color = fg;
            if (img) {
                document.body.style.backgroundImage = 'url(' + img + ')';
                document.body.style.backgroundSize = 'cover';
                document.body.style.backgroundAttachment = 'fixed';
            }
        },

        /** Cargar todo: temas + colores desde BD */
        init: function() {
            // 1. Restaurar tema de acento guardado
            var savedAccent = this.getCurrentAccent();
            if (savedAccent !== 'purple') {
                this.apply(savedAccent);
            }

            // 2. Restaurar dark/light mode
            var savedTheme = localStorage.getItem('ventrix_theme');
            if (!savedTheme) {
                var h = new Date().getHours();
                savedTheme = (h >= 6 && h < 18) ? 'light' : 'dark';
            }
            this.setMode(savedTheme);

            // 3. Cargar colores e imagen de fondo desde BD (sobrescribe si hay personalización)
            fetch('obtener_ajustes.php?_=' + Date.now())
                .then(function(r) { return r.json(); })
                .then(function(d) {
                    if (d.success && d.ajustes) {
                        var a = d.ajustes;
                        window.VentrixTheme.applyColorsFromDB(
                            a.color_fondo || '',
                            a.color_texto || '',
                            a.imagen_fondo || ''
                        );
                    }
                })
                .catch(function() {});
        }
    };

    // Inicializar al cargar
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', function() { window.VentrixTheme.init(); });
    } else {
        window.VentrixTheme.init();
    }

    // Exponer toggleDarkMode global (llamado por sidebar)
    window.toggleDarkMode = function() {
        window.VentrixTheme.toggleMode();
    };
})();
