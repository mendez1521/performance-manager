(function () {
  function slug(value) {
    return String(value || '').normalize('NFD').replace(/[\u0300-\u036f]/g, '')
      .toLowerCase().replace(/[^a-z0-9]/g, '');
  }
  function init() {
    const company = document.getElementById('company-name');
    const email = document.getElementById('company-admin_email');
    if (!company || !email || email.dataset.suggestReady === '1') return;
    email.dataset.suggestReady = '1';
    let suggested = '';
    let manual = email.value.trim() !== '';
    function update() {
      if (manual) return;
      const companyPart = slug(company.value);
      if (!companyPart) {
        if (email.value === suggested) email.value = '';
        suggested = '';
        return;
      }
      suggested = 'admin@' + companyPart + '.pm.local';
      email.value = suggested;
      email.dataset.suggested = '1';
    }
    email.addEventListener('input', function () {
      manual = email.value.trim() !== '';
      email.dataset.suggested = '0';
      if (!manual) update();
    });
    company.addEventListener('input', update);
    update();
  }
  document.addEventListener('DOMContentLoaded', init);
  document.addEventListener('spa:loaded', init);
})();
