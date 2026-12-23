/* Presentación breve al entrar al panel; la navegación interna permanece inmediata. */
(function () {
  const element = document.getElementById('pmLoadingScreen');
  if (!element || !document.body.classList.contains('app-body')) return;

  const key = 'pm_intro_seen_v2_' + (element.dataset.introToken || 'anonymous');
  try {
    if (sessionStorage.getItem(key) === '1') return;
    sessionStorage.setItem(key, '1');
  } catch (_) {
    // Si el navegador bloquea el almacenamiento, la presentación sigue funcionando.
  }

  const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  const startedAt = Date.now();
  const minimumMs = reducedMotion ? 800 : 2200;
  element.classList.add('is-visible');
  element.setAttribute('aria-hidden', 'false');

  function finish() {
    const remaining = Math.max(0, minimumMs - (Date.now() - startedAt));
    window.setTimeout(function () {
      element.classList.remove('is-visible');
      element.setAttribute('aria-hidden', 'true');
    }, remaining);
  }

  if (document.readyState === 'complete') finish();
  else window.addEventListener('load', finish, { once: true });
})();
