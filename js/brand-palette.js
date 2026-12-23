(function () {
  let savedPalette = null;
  const variableNames = ['--primary', '--primary-dark', '--button-primary', '--button-primary-dark', '--button-on', '--purple'];

  function darken(hex) {
    return '#' + [1, 3, 5].map(function (at) {
      return Math.round(parseInt(hex.slice(at, at + 2), 16) * .85).toString(16).padStart(2, '0');
    }).join('');
  }

  function readableText(hex) {
    const value = hex.replace('#', '');
    const r = parseInt(value.slice(0, 2), 16);
    const g = parseInt(value.slice(2, 4), 16);
    const b = parseInt(value.slice(4, 6), 16);
    return (r * 299 + g * 587 + b * 114) / 1000 >= 150 ? '#0f172a' : '#ffffff';
  }

  function update(form, applyToPanel) {
    const preview = form.querySelector('[data-palette-preview]');
    if (!preview) return;
    const colors = {
      primary: form.elements.brand_color.value,
      button: form.elements.button_color.value,
      accent: form.elements.accent_color.value
    };
    for (const [key, value] of Object.entries(colors)) {
      preview.style.setProperty('--preview-' + key, value);
      form.elements[key === 'primary' ? 'brand_color' : key + '_color'].nextElementSibling.textContent = value.toUpperCase();
    }
    preview.style.setProperty('--preview-on', readableText(colors.button));
    if (applyToPanel) {
      if (!savedPalette) {
        const computed = getComputedStyle(document.documentElement);
        savedPalette = Object.fromEntries(variableNames.map(function (name) {
          return [name, computed.getPropertyValue(name).trim()];
        }));
      }
      const variables = {
        '--primary': colors.primary, '--primary-dark': darken(colors.primary),
        '--button-primary': colors.button, '--button-primary-dark': darken(colors.button),
        '--button-on': readableText(colors.button), '--purple': colors.accent
      };
      Object.entries(variables).forEach(function ([name, value]) {
        document.documentElement.style.setProperty(name, value);
      });
    }
  }

  document.addEventListener('input', function (event) {
    const form = event.target.closest('[data-palette-form]');
    if (form) update(form, true);
  });
  document.addEventListener('spa:beforeNavigate', function () {
    if (!savedPalette) return;
    Object.entries(savedPalette).forEach(function ([name, value]) {
      document.documentElement.style.setProperty(name, value);
    });
    savedPalette = null;
  });
  function init() {
    document.querySelectorAll('[data-palette-form]').forEach(update);
  }
  document.addEventListener('DOMContentLoaded', init);
  const observer = new MutationObserver(function (changes) {
    if (changes.some(function (change) {
      return Array.from(change.addedNodes).some(function (node) {
        return node.nodeType === 1 && (node.matches?.('[data-palette-form]') || node.querySelector?.('[data-palette-form]'));
      });
    })) init();
  });
  observer.observe(document.documentElement, { childList: true, subtree: true });
  init();
})();
