<?php
/**
 * Equipo - gestiona el dueño, los colaboradores y el desarrollador
 * que hicieron realidad el proyecto. Solo lectura pública en el dashboard.
 */
require_once __DIR__ . '/includes/boot.php';
require_login();
require_super_admin();

$members = get_team_members();
$grouped = get_team_grouped();
$roleLabels = team_role_labels();

$active_page = 'team';
$page_title = 'Equipo';
require_once __DIR__ . '/partials/head.php';
require_once __DIR__ . '/partials/sidebar.php';
?>
      <div class="page-header">
        <div>
          <h1>Equipo</h1>
          <p class="page-subtitle">El dueño, los colaboradores y el desarrollador que hicieron realidad Performance Manager</p>
        </div>
        <div class="page-actions">
          <button class="btn btn-primary btn-small" data-new-team>+ Agregar miembro</button>
        </div>
      </div>

      <?php if ($f = flash('success')): ?>
        <div class="modal-overlay" style="position:static;margin-bottom:16px;background:#dcfce7;color:#16a34a;border-radius:10px;padding:12px;display:block"><?= e($f) ?></div>
      <?php endif; ?>
      <?php if ($err = flash('error')): ?>
        <div class="modal-overlay" style="position:static;margin-bottom:16px;background:#fee2e2;color:#dc2626;border-radius:10px;padding:12px;display:block"><?= e($err) ?></div>
      <?php endif; ?>

      <div class="card">
        <div class="card-header">
          <h3>Vista previa en el dashboard</h3>
          <span class="text-muted"><?= count($members) ?> miembro(s)</span>
        </div>
        <div class="team-grid">
          <?php if (!$members): ?>
            <p class="text-muted" style="padding:8px 4px">Aún no hay miembros. Agrega el primero con el botón «+ Agregar miembro».</p>
          <?php endif; ?>

          <?php foreach (['owner', 'colaboradores', 'desarrollador'] as $gkey):
              $gList = $grouped[$gkey] ?? [];
              if (!$gList) continue;
              $gLabel = $gkey === 'colaboradores' ? $roleLabels['colaborador'] : ($roleLabels[$gkey] ?? $gkey);
              $gIcon = $gkey === 'owner' ? 'crown' : ($gkey === 'desarrollador' ? 'code' : 'users');
          ?>
            <div class="team-group">
              <h4 class="team-group-title"><i data-lucide="<?= $gIcon ?>" style="width:16px;height:16px"></i> <?= e($gLabel) ?></h4>
              <div class="team-group-row">
                <?php foreach ($gList as $m): ?>
                  <div class="team-card">
                    <div class="team-avatar">
                      <?php if (!empty($m['photo'])): ?><img class="team-photo" src="<?= e($m['photo']) ?>" alt="<?= e($m['name']) ?>"><?php else: ?><?= e(initials($m['name'])) ?><?php endif; ?>
                    </div>
                    <div class="team-info">
                      <strong><?= e($m['name']) ?></strong>
                      <small><?= e($m['title'] ?: '—') ?></small>
                      <?php if ($m['description']): ?><p data-work-text><?= e($m['description']) ?></p><?php endif; ?>
                    </div>
                  </div>
                <?php endforeach; ?>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
      </div>

      <div class="card" style="margin-top:20px">
        <div class="card-header">
          <h3>Miembros del equipo</h3>
        </div>
        <table class="data-table">
          <thead>
            <tr><th>Miembro</th><th>Rol</th><th>Cargo</th><th></th></tr>
          </thead>
          <tbody>
            <?php if (!$members): ?>
              <tr><td colspan="4" class="text-muted">No hay miembros registrados.</td></tr>
            <?php endif; ?>
            <?php foreach ($members as $m): ?>
              <tr>
                <td><div class="cell-user"><span class="avatar avatar-sm"><?= e(initials($m['name'])) ?></span> <?= e($m['name']) ?></div></td>
                <td><span class="badge badge-secondary"><?= e($roleLabels[$m['role']] ?? $m['role']) ?></span></td>
                <td data-work-text><?= e($m['title'] ?: '—') ?></td>
                <td style="text-align:right;white-space:nowrap">
                  <button class="btn btn-ghost btn-small" data-edit-team
                    data-id="<?= (int)$m['id'] ?>"
                    data-role="<?= e($m['role']) ?>"
                    data-name="<?= e($m['name']) ?>"
                    data-title="<?= e($m['title']) ?>"
                    data-description="<?= e($m['description']) ?>"
                    data-photo="<?= e($m['photo']) ?>"
                    data-sort="<?= (int)$m['sort_order'] ?>">Editar</button>
                  <a class="btn btn-ghost btn-small" href="team-member.php?id=<?= (int)$m['id'] ?>" target="_blank">Ver perfil</a>
                  <form method="post" action="actions/team.php" style="display:inline" onsubmit="return confirm('¿Eliminar este miembro del equipo?')">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="delete">
                    <input type="hidden" name="id" value="<?= (int)$m['id'] ?>">
                    <button class="btn btn-ghost btn-small" style="color:#dc2626">Eliminar</button>
                  </form>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>

      <div class="modal-overlay" id="teamModal">
        <div class="modal">
          <div class="modal-header">
            <h2 id="teamTitle">Agregar miembro</h2>
            <button class="modal-close" onclick="closeModal('teamModal')"><i data-lucide="x"></i></button>
          </div>
          <form class="modal-body" method="post" action="actions/team.php" enctype="multipart/form-data">
            <?= csrf_field() ?>
            <input type="hidden" name="action" id="teamAction" value="create">
            <input type="hidden" name="id" id="teamId" value="">
            <div class="form-group">
              <label>Nombre</label>
              <input type="text" name="name" id="teamName" class="form-input" required>
            </div>
            <div class="form-group">
              <label>Rol en el equipo</label>
              <select name="role" id="teamRole" class="form-select">
                <?php foreach ($roleLabels as $rk => $rlabel): ?>
                  <option value="<?= e($rk) ?>"><?= e($rlabel) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="form-group">
              <label>Cargo / posición</label>
              <input type="text" name="title" id="teamTitleField" class="form-input" placeholder="Ej: CEO, Líder de proyecto, Desarrollador Full-Stack">
            </div>
            <div class="form-group">
              <label>Descripción</label>
              <textarea name="description" id="teamDescription" class="form-input" rows="3" placeholder="Breve descripción del aporte de esta persona al proyecto"></textarea>
            </div>
            <div class="form-group">
              <label>Foto (subir desde tu equipo)</label>
              <input type="file" name="photo_file" id="teamPhotoFile" class="form-input" accept="image/png,image/jpeg,image/gif,image/webp">
              <small class="text-muted">JPG, PNG, GIF o WEBP · máx. 20 MB.</small>
            </div>
            <div class="form-group">
              <label>… o URL de foto (opcional)</label>
              <input type="text" name="photo" id="teamPhoto" class="form-input" placeholder="https://.../foto.jpg">
            </div>
            <div class="form-group">
              <label>Orden</label>
              <input type="number" name="sort_order" id="teamSort" class="form-input" value="0" min="0">
            </div>
            <div class="modal-footer">
              <button type="button" class="btn btn-ghost btn-small" onclick="closeModal('teamModal')">Cancelar</button>
              <button class="btn btn-primary btn-small" type="submit">Guardar</button>
            </div>
          </form>
        </div>
      </div>

<script>
(function () {
  var modal = document.getElementById('teamModal');
  if (!modal) return;
  function urlDec(v) {
    var t = document.createElement('textarea');
    t.innerHTML = v || '';
    return t.value;
  }
  document.querySelectorAll('[data-new-team]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      document.getElementById('teamAction').value = 'create';
      document.getElementById('teamId').value = '';
      document.getElementById('teamTitle').textContent = 'Agregar miembro';
      document.getElementById('teamName').value = '';
      document.getElementById('teamRole').value = 'colaborador';
      document.getElementById('teamTitleField').value = '';
      document.getElementById('teamDescription').value = '';
      document.getElementById('teamPhoto').value = '';
      document.getElementById('teamSort').value = '0';
      window.openModal && window.openModal('teamModal');
    });
  });
  document.querySelectorAll('[data-edit-team]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      document.getElementById('teamAction').value = 'update';
      document.getElementById('teamId').value = btn.getAttribute('data-id');
      document.getElementById('teamTitle').textContent = 'Editar miembro';
      document.getElementById('teamName').value = urlDec(btn.getAttribute('data-name'));
      document.getElementById('teamRole').value = urlDec(btn.getAttribute('data-role'));
      document.getElementById('teamTitleField').value = urlDec(btn.getAttribute('data-title'));
      document.getElementById('teamDescription').value = urlDec(btn.getAttribute('data-description'));
      document.getElementById('teamPhoto').value = urlDec(btn.getAttribute('data-photo'));
      document.getElementById('teamSort').value = btn.getAttribute('data-sort');
      window.openModal && window.openModal('teamModal');
    });
  });
})();
</script>
<?php require_once __DIR__ . '/partials/footer.php'; ?>
