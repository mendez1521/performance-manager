(function () {
  const picker = document.querySelector('.company-country-picker');
  if (!picker || picker.dataset.ready) return;
  picker.dataset.ready = 'true';
  const catalog = JSON.parse(picker.dataset.sectorCatalog);
  const country = picker.querySelector('.company-country-select');
  const choice = picker.parentElement.querySelector('.company-sector-choice');
  const sector = picker.parentElement.querySelector('input[name="sector"]');
  const customLabel = picker.parentElement.querySelector('.company-sector-custom-label');
  const status = picker.querySelector('.company-map-status');
  const svg = picker.querySelector('svg');
  function custom(show) { sector.hidden = !show; customLabel.hidden = !show; }
  function sync(preserve) {
    const code = country.selectedOptions[0]?.dataset.code || '';
    const previous = preserve ? sector.value : '';
    const list = [...new Set([...(catalog.countries[code] || []), ...catalog.default])];
    choice.replaceChildren(new Option(country.value ? 'Selecciona un sector' : 'Selecciona primero un país', ''));
    if (country.value) list.forEach(name => choice.add(new Option(name, name)));
    if (country.value) choice.add(new Option('Otro sector (especificar)', '__other__'));
    choice.disabled = !country.value;
    sector.value = previous;
    if (previous && country.value) choice.value = list.includes(previous) ? previous : '__other__';
    custom(choice.value === '__other__' || !!previous && !country.value);
    svg.querySelectorAll('[data-country]').forEach(path => path.classList.toggle('selected', path.dataset.country === code));
    updateCountryStatus();
  }
  function updateCountryStatus() {
    if (!status) return;
    status.setAttribute('translate','no');
    const label = value => window.pmTranslate ? window.pmTranslate(value) : value;
    status.textContent = country.value ? label('País seleccionado') + ': ' + country.selectedOptions[0].textContent : label('Selecciona un país en el mapa o en la lista.');
  }
  country.addEventListener('change', () => sync(false));
  choice.addEventListener('change', () => {
    custom(choice.value === '__other__');
    sector.value = choice.value === '__other__' ? '' : choice.value;
    if (choice.value === '__other__') sector.focus();
  });
  svg.addEventListener('click', event => {
    const path = event.target.closest('[data-country]');
    if (!path) return;
    const option = [...country.options].find(o => o.dataset.code === path.dataset.country);
    if (option && country.value !== option.value) { country.value = option.value; sync(false); }
  });
  let box = [0, 0, 720, 340];
  picker.querySelectorAll('[data-map-command]').forEach(button => button.addEventListener('click', () => {
    const cmd = button.dataset.mapCommand;
    if (cmd === 'reset') box = [0, 0, 720, 340];
    if (cmd === 'in' || cmd === 'out') {
      const width = Math.max(45, Math.min(720, box[2] * (cmd === 'in' ? .5 : 2)));
      const height = width * 340 / 720;
      box = [box[0] + (box[2] - width) / 2, box[1] + (box[3] - height) / 2, width, height];
    }
    if (cmd === 'left') box[0] -= box[2] * .3;
    if (cmd === 'right') box[0] += box[2] * .3;
    if (cmd === 'up') box[1] -= box[3] * .3;
    if (cmd === 'down') box[1] += box[3] * .3;
    box[0] = Math.max(0, Math.min(720 - box[2], box[0]));
    box[1] = Math.max(0, Math.min(340 - box[3], box[1]));
    svg.setAttribute('viewBox', box.join(' '));
  }));
  document.addEventListener('pm:language-changed', updateCountryStatus);
  document.addEventListener('DOMContentLoaded', updateCountryStatus, {once:true});
  sync(true);
})();
