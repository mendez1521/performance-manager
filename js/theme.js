(function () {
  const storageKey = 'pm_panel_theme';
  let selected = 'light';
  try { selected = localStorage.getItem(storageKey) === 'dark' ? 'dark' : 'light'; } catch (_) {}

  function apply(theme) {
    selected = theme === 'dark' ? 'dark' : 'light';
    document.documentElement.classList.toggle('theme-dark', selected === 'dark');
    document.documentElement.style.colorScheme = selected;
    document.querySelectorAll('[data-theme-choice]').forEach(function (button) {
      button.setAttribute('aria-pressed', String(button.dataset.themeChoice === selected));
    });
  }

  apply(selected);
  document.addEventListener('click', function (event) {
    const choice = event.target.closest('[data-theme-choice]');
    if (choice) {
      apply(choice.dataset.themeChoice);
      try { localStorage.setItem(storageKey, selected); } catch (_) {}
      return;
    }
    const menu = document.getElementById('quickSettings');
    if (menu && menu.open && !menu.contains(event.target)) menu.open = false;
  });
  document.addEventListener('keydown', function (event) {
    if (event.key === 'Escape') {
      const menu = document.getElementById('quickSettings');
      if (menu && menu.open) { menu.open = false; menu.querySelector('summary').focus(); }
    }
  });
  document.addEventListener('DOMContentLoaded', function () { apply(selected); });
})();
