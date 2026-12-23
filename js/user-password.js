(function () {
  document.addEventListener('click', function (event) {
    const employeeTrigger = event.target.closest('[data-reset-employee-password]');
    if (employeeTrigger) {
      const modal = document.getElementById('employeePasswordModal');
      if (!modal) return;
      const form = modal.querySelector('form');
      form.reset();
      form.querySelector('[name="employee_id"]').value = employeeTrigger.dataset.id;
      modal.querySelector('[data-reset-name]').textContent = employeeTrigger.dataset.name || '';
      modal.querySelectorAll('input[type="password"]').forEach(function (input) { input.type = 'password'; });
      if (typeof openModal === 'function') openModal('employeePasswordModal');
      form.querySelector('[name="password"]').focus();
      return;
    }
    const trigger = event.target.closest('[data-reset-password]');
    if (!trigger) return;
    const modal = document.getElementById('userPasswordModal');
    if (!modal) return;
    const form = modal.querySelector('form');
    form.reset();
    form.querySelector('[name="id"]').value = trigger.dataset.id;
    modal.querySelector('[data-reset-name]').textContent = trigger.dataset.name || 'este usuario';
    modal.querySelectorAll('input[type="password"]').forEach(function (input) { input.type = 'password'; });
    if (typeof openModal === 'function') openModal('userPasswordModal');
    form.querySelector('[name="password"]').focus();
  });
  document.addEventListener('change', function (event) {
    if (!event.target.matches('[data-show-reset-password]')) return;
    const modal = event.target.closest('#employeePasswordModal') || document.getElementById('userPasswordModal');
    if (!modal) return;
    modal.querySelectorAll('input[name="password"],input[name="confirm_password"]').forEach(function (input) {
      input.type = event.target.checked ? 'text' : 'password';
    });
  });
})();
