(function() {
  function getCsrfToken() {
    var meta = document.querySelector('meta[name="csrf-token"]');
    return meta ? (meta.getAttribute('content') || '') : '';
  }
  window.getCsrfToken = getCsrfToken;

  function setVoiceButtonState(listening) {
    var btn = document.getElementById('btn-voz');
    if (!btn) return;
    btn.classList.toggle('processing', listening);
    btn.disabled = listening;
    btn.setAttribute('aria-pressed', listening ? 'true' : 'false');
    btn.title = listening ? 'Escuchando…' : 'Buscar por voz';
    btn.innerHTML = listening ? '<span class="spinner"></span><span class="btn-text"> Escuchando…</span>' : '🎤';
  }

  function toggleVoz() {
    var input = document.getElementById('input-buscar');
    if (!input) return;

    var SpeechRecognition = window.SpeechRecognition || window.webkitSpeechRecognition;
    if (!SpeechRecognition) {
      if (window.toast) window.toast('🎙️ Reconocimiento de voz no disponible en este navegador.', 'warn');
      else alert('Reconocimiento de voz no disponible en este navegador.');
      return;
    }

    var recognition = window.__ventrixVoiceRecognition;
    if (!recognition) {
      recognition = new SpeechRecognition();
      recognition.lang = 'es-VE';
      recognition.interimResults = false;
      recognition.maxAlternatives = 1;
      recognition.continuous = false;

      recognition.onstart = function() {
        recognition.running = true;
        setVoiceButtonState(true);
        if (window.toast) window.toast('🎤 Escuchando… habla ahora', 'info');
      };

      recognition.onresult = function(event) {
        var transcript = '';
        for (var i = 0; i < event.results.length; i++) {
          transcript += event.results[i][0].transcript || '';
        }
        transcript = transcript.trim();
        if (transcript) {
          input.value = transcript;
          input.focus();
          var evt = new Event('input', { bubbles: true });
          input.dispatchEvent(evt);
          if (window.toast) window.toast('🗣️ Buscando: ' + transcript, 'info');
        }
      };

      recognition.onerror = function(event) {
        recognition.running = false;
        setVoiceButtonState(false);
        if (window.toast) window.toast('⚠️ No pude entender el audio. Intenta de nuevo.', 'warn');
      };

      recognition.onend = function() {
        recognition.running = false;
        setVoiceButtonState(false);
      };

      window.__ventrixVoiceRecognition = recognition;
    }

    if (recognition.running) {
      recognition.stop();
      return;
    }

    recognition.running = true;
    recognition.start();
  }

  window.toggleVoz = toggleVoz;
  window.posScriptReady = true;
})();
