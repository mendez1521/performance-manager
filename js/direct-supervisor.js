(function () {
  function update(select) {
    if (!select || !select.matches('select[name="assignee_id"], select[name="responsible_id"], select[name="employee_id"]')) return;
    if (!select.querySelector('option[data-supervisor-name]')) return;
    const container = select.closest('.form-group') || select.parentElement;
    if (!container) return;
    let hint = container.querySelector('.direct-supervisor-hint');
    if (!hint) {
      hint = document.createElement('small');
      hint.className = 'direct-supervisor-hint';
      select.insertAdjacentElement('afterend', hint);
    }
    const name = select.selectedOptions[0]?.dataset.supervisorName || '';
    hint.textContent = select.value ? (name ? 'Jefe directo: ' + name : 'Jefe directo: no registrado') : '';
    hint.hidden = !select.value;
  }

  document.addEventListener('change', function (event) { update(event.target); });
  document.addEventListener('focusin', function (event) { update(event.target); });
  document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('select option[data-supervisor-name]').forEach(function (option) { update(option.parentElement); });
  });
  const observer = new MutationObserver(function (changes) {
    changes.forEach(function (change) {
      if (change.type === 'attributes' && change.target.classList.contains('modal-overlay') && change.target.classList.contains('open')) {
        change.target.querySelectorAll('select').forEach(update);
      }
      change.addedNodes.forEach(function (node) {
        if (node.nodeType !== 1) return;
        node.querySelectorAll?.('select option[data-supervisor-name]').forEach(function (option) { update(option.parentElement); });
      });
    });
  });
  observer.observe(document.documentElement, {subtree: true, childList: true, attributes: true, attributeFilter: ['class']});
})();
