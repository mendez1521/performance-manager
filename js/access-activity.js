(function () {
  let timer = null;
  let request = null;
  function cell(value, className) {
    const td = document.createElement('td');
    if (className) td.className = className;
    td.textContent = value == null ? '' : String(value);
    return td;
  }
  function render(data) {
    const root = document.getElementById('access-activity-live');
    if (!root) return;
    root.querySelector('[data-online-count]').textContent = data.online;
    root.querySelector('[data-session-count]').textContent = data.total;
    const body = root.querySelector('[data-access-rows]');
    body.replaceChildren();
    data.sessions.forEach(function (session) {
      const tr = document.createElement('tr');
      const person = document.createElement('td');
      const name = document.createElement('strong');
      name.textContent = session.user_name;
      const email = document.createElement('small');
      email.textContent = session.email;
      person.append(name, email);
      tr.append(person);
      if (data.provider) tr.append(cell(session.company_name || 'Plataforma'));
      tr.append(cell(session.started_at_label), cell(session.last_seen_at_label), cell(session.ended_at_label));
      const elapsed = session.online ? session.live_seconds : session.duration_seconds;
      tr.append(cell(Math.floor(elapsed / 3600) + ' h ' + Math.floor(elapsed % 3600 / 60) + ' min'));
      const status = document.createElement('td');
      const badge = document.createElement('span');
      badge.className = 'access-state' + (session.online ? ' is-online' : '');
      badge.textContent = session.online ? 'En línea' : (session.ended_at ? 'Salió' : 'Sin actividad');
      status.append(badge);
      tr.append(status);
      body.append(tr);
    });
    if (!data.sessions.length) {
      const tr = document.createElement('tr');
      const empty = document.createElement('td');
      empty.className = 'access-empty';
      empty.colSpan = data.provider ? 7 : 6;
      const icon = document.createElement('span');
      icon.className = 'access-empty-icon';
      icon.setAttribute('aria-hidden', 'true');
      icon.textContent = '◷';
      const title = document.createElement('strong');
      title.textContent = 'Aún no hay accesos registrados';
      const detail = document.createElement('small');
      detail.textContent = 'Cuando alguien entre, su actividad aparecerá aquí automáticamente.';
      empty.append(icon,title,detail);
      tr.append(empty);
      body.append(tr);
    }
    const updated = root.querySelector('[data-access-updated]');
    if (updated) updated.textContent = 'Actualizado ' + new Date().toTimeString().slice(0,8);
  }
  function refresh() {
    const root = document.getElementById('access-activity-live');
    if (!root || document.visibilityState !== 'visible') return;
    if (request) return;
    request = new AbortController();
    const currentRequest = request;
    const select = root.querySelector('#activity-company');
    const company = select ? select.value : '0';
    fetch('actions/access-activity-feed.php?company_id=' + encodeURIComponent(company), {credentials:'same-origin',cache:'no-store',signal:currentRequest.signal})
      .then(function (response) { if (!response.ok) throw new Error('feed'); return response.json(); })
      .then(function (data) { if (document.getElementById('access-activity-live')) render(data); })
      .catch(function (error) { if (error.name !== 'AbortError') { const label = root.querySelector('[data-access-updated]'); if (label) label.textContent = 'No se pudo actualizar; se intentará de nuevo.'; } })
      .finally(function () { if (request === currentRequest) request = null; });
  }
  function init() {
    if (timer) clearInterval(timer);
    if (request) { request.abort(); request = null; }
    const root = document.getElementById('access-activity-live');
    if (!root) return;
    const select = root.querySelector('#activity-company');
    if (select) select.addEventListener('change', function () {
      const url = new URL(location.href);
      if (select.value === '0') url.searchParams.delete('company_id'); else url.searchParams.set('company_id',select.value);
      history.replaceState(history.state,'',url);
      refresh();
    });
    refresh();
    timer = setInterval(refresh, 15000);
  }
  document.addEventListener('DOMContentLoaded',init);
  document.addEventListener('spa:loaded',init);
  document.addEventListener('visibilitychange',function () { if (document.visibilityState === 'visible') refresh(); });
})();
