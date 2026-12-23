(function () {
  function refresh(picker) {
    var chosen = picker.querySelectorAll('input[name="recipient_ids[]"]:checked');
    var count = chosen.length;
    var label = picker.querySelector('[data-recipient-count]');
    if (label) label.textContent = count + (count === 1 ? ' seleccionado' : ' seleccionados');
    var selected = picker.querySelector('[data-recipient-selected]');
    if (!selected) return;
    selected.replaceChildren();
    if (!count) {
      var empty = document.createElement('span');
      empty.className = 'recipient-picker-empty';
      empty.textContent = 'Nadie seleccionado todavía';
      selected.appendChild(empty);
      return;
    }
    chosen.forEach(function (input) {
      var option = input.closest('.assignment-recipient-option');
      var chip = document.createElement('button');
      chip.type = 'button';
      chip.className = 'recipient-picker-chip';
      chip.dataset.recipientRemove = input.value;
      chip.textContent = option.querySelector('.recipient-picker-person strong').textContent + ' ×';
      chip.setAttribute('aria-label', 'Quitar a ' + option.querySelector('.recipient-picker-person strong').textContent);
      selected.appendChild(chip);
    });
  }

  function normalize(value) {
    return String(value || '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();
  }

  function filterDepartment(picker) {
    var department = picker.querySelector('[data-recipient-department]').value;
    var search = normalize(picker.querySelector('[data-recipient-search]')?.value.trim());
    var visible = 0;
    picker.querySelectorAll('.assignment-recipient-option').forEach(function (option) {
      var input = option.querySelector('input[name="recipient_ids[]"]');
      var matches = (!department || input.dataset.departments.split(',').includes(department))
        && (!search || normalize(option.dataset.search).includes(search));
      option.hidden = !matches;
      if (matches) visible++;
    });
    var button = picker.querySelector('[data-recipient-add-department]');
    if (button) button.hidden = !department || !visible;
    var hint = picker.querySelector('[data-recipient-visible]');
    if (hint) hint.textContent = visible + (visible === 1 ? ' persona disponible' : ' personas disponibles') + (department ? ' en este departamento' : '');
    var noResults = picker.querySelector('[data-recipient-no-results]');
    if (noResults) noResults.hidden = visible !== 0;
    refresh(picker);
  }

  function setContext(picker, input, pair) {
    if (!pair) return;
    var context = picker.querySelector('input[data-recipient-context="' + input.value + '"]');
    if (!context) {
      context = document.createElement('input');
      context.type = 'hidden';
      context.name = 'recipient_contexts[' + input.value + ']';
      context.dataset.recipientContext = input.value;
      picker.appendChild(context);
    }
    context.value = pair.split(':')[1];
  }

  document.addEventListener('click', function (event) {
    var remove = event.target.closest('[data-recipient-remove]');
    if (remove) {
      var owner = remove.closest('[data-assignment-recipients]');
      var selectedInput = Array.from(owner.querySelectorAll('input[name="recipient_ids[]"]')).find(function (input) { return input.value === remove.dataset.recipientRemove; });
      if (selectedInput) {
        selectedInput.checked = false;
        owner.querySelector('input[data-recipient-context="' + selectedInput.value + '"]')?.remove();
        refresh(owner);
      }
      return;
    }
    var button = event.target.closest('[data-recipient-add-department]');
    if (!button) return;
    var picker = button.closest('[data-assignment-recipients]');
    var department = picker.querySelector('[data-recipient-department]').value;
    if (!department) return;
    picker.querySelectorAll('input[name="recipient_ids[]"]').forEach(function (input) {
      if (!input.dataset.departments.split(',').includes(department)) return;
      input.checked = true;
      var pair = input.dataset.assignments.split(',').find(function (entry) { return entry.split(':')[0] === department; });
      if (!pair) return;
      setContext(picker, input, pair);
    });
    refresh(picker);
  });

  document.addEventListener('change', function (event) {
    if (event.target.matches('[data-assignment-recipients] [data-recipient-department]')) {
      filterDepartment(event.target.closest('[data-assignment-recipients]'));
      return;
    }
    if (event.target.matches('[data-assignment-recipients] input[name="recipient_ids[]"]')) {
      var picker = event.target.closest('[data-assignment-recipients]');
      if (!event.target.checked) picker.querySelector('input[data-recipient-context="' + event.target.value + '"]')?.remove();
      else {
        var department = picker.querySelector('[data-recipient-department]').value;
        var pair = event.target.dataset.assignments.split(',').find(function (entry) {
          return entry.split(':')[0] === department;
        }) || event.target.dataset.assignments.split(',')[0];
        setContext(picker, event.target, pair);
      }
      refresh(picker);
    }
  });

  document.addEventListener('input', function (event) {
    if (event.target.matches('[data-assignment-recipients] [data-recipient-search]')) {
      filterDepartment(event.target.closest('[data-assignment-recipients]'));
    }
  });

  document.addEventListener('reset', function (event) {
    if (event.target.querySelector('[data-assignment-recipients]')) {
      event.target.querySelectorAll('[data-recipient-context]').forEach(function (node) { node.remove(); });
      setTimeout(function () { event.target.querySelectorAll('[data-assignment-recipients]').forEach(function (picker) {
        picker.querySelector('[data-recipient-department]').value = '';
        picker.querySelector('[data-recipient-search]').value = '';
        filterDepartment(picker);
      }); }, 0);
    }
  });

  document.addEventListener('submit', function (event) {
    var picker = event.target.querySelector('[data-assignment-recipients]');
    if (!picker || picker.querySelector('input[name="recipient_ids[]"]:checked')) return;
    event.preventDefault();
    alert(window.pmTranslate ? window.pmTranslate('Selecciona al menos un miembro.') : 'Selecciona al menos un miembro.');
  });

  document.querySelectorAll('[data-assignment-recipients]').forEach(filterDepartment);
  document.addEventListener('spa:loaded', function () {
    document.querySelectorAll('[data-assignment-recipients]').forEach(filterDepartment);
  });
})();
