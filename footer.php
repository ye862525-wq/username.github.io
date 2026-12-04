</main><!-- /main-content -->
<!-- Offline Queue Engine -->
<script src="offline-queue.js" defer></script>

<script>
// ═══ SIDEBAR TOGGLE (siempre modo overlay en todas las pantallas) ═══
function toggleSidebar() {
  var sidebar = document.getElementById('sidebar');
  var overlay = document.getElementById('sidebar-overlay');
  var toggleBtn = document.getElementById('sidebar-toggle');
  if (!sidebar) return;
  var isOpen = sidebar.classList.toggle('open');
  document.body.classList.toggle('sidebar-is-open', isOpen);
  if (toggleBtn) toggleBtn.classList.toggle('active', isOpen);
  if (overlay) overlay.classList.toggle('show', isOpen);
  localStorage.setItem('sidebar_open', isOpen ? '1' : '0');
}

// Cerrar sidebar al hacer clic en cualquier enlace del menú (todas las pantallas)
document.querySelectorAll('.sidebar-sub a, .sidebar-link').forEach(function(link) {
  link.addEventListener('click', function() {
    var sb = document.getElementById('sidebar');
    var ov = document.getElementById('sidebar-overlay');
    var tb = document.getElementById('sidebar-toggle');
    if (sb) sb.classList.remove('open');
    if (ov) ov.classList.remove('show');
    if (tb) tb.classList.remove('active');
    document.body.classList.remove('sidebar-is-open');
  });
});

// Overlay click → cerrar sidebar
document.addEventListener('DOMContentLoaded', function() {
  var overlay = document.getElementById('sidebar-overlay');
  if (overlay) {
    overlay.addEventListener('click', function(e) {
      e.stopPropagation();
      toggleSidebar();
    });
  }
  if (!localStorage.getItem('sidebar_open')) localStorage.setItem('sidebar_open', '0');
});

// Marcar grupo activo
(function() {
  var current = '<?php echo basename($_SERVER["PHP_SELF"]); ?>';
  document.querySelectorAll('.sidebar-sub a').forEach(function(a) {
    if (a.getAttribute('href') === current) {
      var group = a.closest('.sidebar-group');
      if (group) group.classList.add('open');
    }
  });
})();

// Añadir CSRF automáticamente a peticiones AJAX del frontend heredado.
(function() {
  var meta = document.querySelector('meta[name="csrf-token"]');
  if (!meta || !window.fetch) return;
  var originalFetch = window.fetch;
  window.fetch = function(url, options) {
    options = options || {};
    if (options.body instanceof FormData && !options.body.has('csrf_token')) {
      options.body.append('csrf_token', meta.content);
    }
    return originalFetch(url, options);
  };
})();
</script>
</body>
</html>
