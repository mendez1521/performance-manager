<?php
/**
 * Noticias Admin - panel del dueño (Super Admin):
 *   - CRUD de noticias
 *   - Moderación de comentarios (ver / ocultar / aprobar / eliminar)
 */
require_once __DIR__ . '/includes/boot.php';
require_super_admin();

$user = $GLOBALS['current_user'];

$news = Database::query(
    "SELECT n.*, u.name AS author_name,
            (SELECT COUNT(*) FROM comments c WHERE c.news_id = n.id AND c.status <> 'deleted') AS comment_count
     FROM news n
     JOIN users u ON u.id = n.author_id
     ORDER BY n.published_at DESC, n.id DESC"
) ?: [];

$editNews = null;
if (isset($_GET['edit'])) {
    $editNews = Database::row('SELECT * FROM news WHERE id = ?', [(int)$_GET['edit']]);
}

$comments = Database::query(
    "SELECT c.*, n.title AS news_title, u.name AS user_name
     FROM comments c
     JOIN news n ON n.id = c.news_id
     LEFT JOIN users u ON u.id = c.user_id
     ORDER BY c.created_at DESC, c.id DESC
     LIMIT 80"
) ?: [];

$statusLabels = ['published' => 'Publicada', 'draft' => 'Borrador', 'hidden' => 'Oculta'];
$commentStatusLabels = ['approved' => 'Aprobado', 'pending' => 'Pendiente', 'hidden' => 'Oculto', 'deleted' => 'Eliminado'];
$publishedCount = count(array_filter($news, fn($item) => $item['status'] === 'published'));
$draftCount = count(array_filter($news, fn($item) => $item['status'] === 'draft'));
$pendingCommentCount = count(array_filter($comments, fn($item) => $item['status'] === 'pending'));

$active_page = 'news_admin';
$page_title = 'Noticias Admin';
require_once __DIR__ . '/partials/head.php';
require_once __DIR__ . '/partials/sidebar.php';
?>
      <div class="news-admin-hero"><div><span class="news-admin-eyebrow">CENTRO DE CONTENIDOS</span><h1>Noticias y comunicados</h1><p data-pm-key="ui.publish_updates_and_manage_your_community_conversations"><?= e(pm_text('ui.publish_updates_and_manage_your_community_conversations')) ?></p></div><button type="button" class="btn btn-primary" id="newsFormToggle"><i data-lucide="plus"></i> <?= $editNews ? 'Cancelar edición' : 'Nueva noticia' ?></button></div>
      <div class="news-admin-overview" aria-label="Resumen de publicaciones"><div><span class="news-admin-overview-icon"><i data-lucide="newspaper"></i></span><strong><?= $publishedCount ?></strong><small data-pm-key="ui.published"><?= e(pm_text('ui.published')) ?></small></div><div><span class="news-admin-overview-icon"><i data-lucide="file-pen-line"></i></span><strong><?= $draftCount ?></strong><small data-pm-key="ui.drafts"><?= e(pm_text('ui.drafts')) ?></small></div><div><span class="news-admin-overview-icon"><i data-lucide="message-circle"></i></span><strong><?= $pendingCommentCount ?></strong><small data-pm-key="ui.pending_comments"><?= e(pm_text('ui.pending_comments')) ?></small></div></div>

      <?php if ($f = flash('success')): ?>
        <div class="alert alert-success" style="margin-bottom:16px"><?= e($f) ?></div>
      <?php endif; ?>
      <?php if ($f = flash('error')): ?>
        <div class="alert alert-danger" style="margin-bottom:16px"><?= e($f) ?></div>
      <?php endif; ?>

      <section class="card news-admin-editor" id="newsFormSection" style="margin-bottom:20px;<?= $editNews ? '' : 'display:none' ?>">
        <div class="card-header">
          <div>
            <h3 data-pm-key="<?= $editNews ? 'news.edit' : 'news.publish' ?>"><?= $editNews ? 'Editar noticia'  : 'Publicar nueva noticia' ?></h3>
            <small class="text-muted">Las noticias publicadas aparecen en el sitio público</small>
          </div>
        </div>
        <form method="post" action="actions/news-save.php" enctype="multipart/form-data" style="padding:0 24px 20px">
          <?= csrf_field() ?>
          <?php if ($editNews): ?>
            <input type="hidden" name="id" value="<?= (int)$editNews['id'] ?>">
          <?php endif; ?>
          <div class="form-group">
            <label class="form-label">Título</label>
            <input type="text" name="title" class="form-input" maxlength="200" required
                   value="<?= e($editNews['title'] ?? '') ?>" placeholder="Título de la noticia">
          </div>
          <div class="form-row">
            <div class="form-group">
              <label class="form-label">Categoría</label>
              <input type="text" name="category" class="form-input" maxlength="60"
                     value="<?= e($editNews['category'] ?? 'COMUNICADO') ?>"
                     placeholder="Ej.: COMUNICADO, NOVEDAD, GUÍA" list="newsCategories">
              <datalist id="newsCategories">
                <option value="COMUNICADO"></option>
                <option value="NOVEDAD"></option>
                <option value="GUÍA"></option>
                <option value="EVENTO"></option>
              </datalist>
            </div>
            <div class="form-group">
              <label class="form-label">Slug (opcional)</label>
              <input type="text" name="slug" class="form-input" maxlength="220" value="<?= e($editNews['slug'] ?? '') ?>"
                     placeholder="Se genera solo a partir del título">
            </div>
          </div>
          <div class="form-row">
            <div class="form-group">
              <label class="form-label">Estado</label>
              <select name="status" class="form-input">
                <?php foreach ($statusLabels as $k => $lbl): ?>
                  <option value="<?= $k ?>" <?= (($editNews['status'] ?? 'published') === $k ? 'selected' : '') ?>><?= $lbl ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="form-group">
              <label class="form-label">Fecha de publicación</label>
              <input type="datetime-local" name="published_at" class="form-input"
                     value="<?= $editNews ? e(date('Y-m-d\TH:i', strtotime($editNews['published_at'] ?? 'now'))) : '' ?>">
            </div>
          </div>
          <div class="form-group">
            <label class="form-label">Imagen</label>
            <div class="news-img-field">
              <div>
                <input type="text" name="image" class="form-input" maxlength="255"
                       value="<?= e($editNews['image'] ?? '') ?>" placeholder="URL de la imagen (https://…, /ruta/)">
              </div>
              <div>
                <input type="file" name="image_file" class="news-file-input" accept="image/png,image/jpeg,image/gif,image/webp">
                <small class="text-muted">PNG, JPG, GIF o WEBP · máx. 20 MB. Si subes un archivo, reemplaza la URL.</small>
              </div>
              <?php if ($editNews && !empty($editNews['image'])): ?>
                <div class="news-img-preview">
                  <img src="<?= e($editNews['image']) ?>" alt="Imagen actual" loading="lazy">
                  <span data-pm-key="ui.current_image"><?= e(pm_text('ui.current_image')) ?></span>
                </div>
              <?php endif; ?>
            </div>
          </div>
          <div class="form-group">
            <label class="form-label">Enlace externo (opcional)</label>
            <input type="url" name="external_url" class="form-input" maxlength="255"
                   value="<?= e($editNews['external_url'] ?? '') ?>"
                   placeholder="https://otrapagina.com (si quieres publicidad o promocionar otra página)">
            <small class="text-muted">Si lo dejas, mostrará un botón "Visitar" en la noticia (se abre en una pestaña nueva).</small>
          </div>
          <div class="form-group">
            <label class="form-label">Resumen (opcional)</label>
            <textarea name="excerpt" class="form-input" rows="2" maxlength="300" placeholder="Resumen corto para la tarjeta"><?= e($editNews['excerpt'] ?? '') ?></textarea>
          </div>
          <div class="form-group">
            <label class="form-label">Contenido</label>
            <textarea name="content" class="form-input" rows="8" required placeholder="Escribe el contenido de la noticia..."><?= e($editNews['content'] ?? '') ?></textarea>
          </div>
          <div style="display:flex;justify-content:flex-end;gap:10px">
            <button type="submit" class="btn btn-primary"><?= $editNews ? 'Guardar cambios' : 'Publicar noticia' ?></button>
          </div>
        </form>
      </section>

      <details class="news-admin-contact" id="newsContact"><summary><span class="news-admin-contact-icon"><i data-lucide="contact-round"></i></span><span><strong data-pm-key="ui.site_contact_details"><?= e(pm_text('ui.site_contact_details')) ?></strong><small data-pm-key="ui.email_phone_and_address_shown_on_the_public_page"><?= e(pm_text('ui.email_phone_and_address_shown_on_the_public_page')) ?></small></span><i data-lucide="chevron-down" class="news-admin-contact-chevron"></i></summary>
        <form method="post" action="actions/saas.php" class="news-admin-contact-form">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="contact">
          <div class="form-row">
            <div class="form-group">
              <label class="form-label">Correo de contacto</label>
              <input type="email" name="contact_email" class="form-input" value="<?= e((string)(get_setting('contact_email') ?: '')) ?>" placeholder="contacto@tuempresa.com">
            </div>
            <div class="form-group">
              <label class="form-label">Teléfono</label>
              <input type="tel" name="contact_phone" class="form-input" value="<?= e((string)(get_setting('contact_phone') ?: '')) ?>" placeholder="+00 000 000 000">
            </div>
          </div>
          <div class="form-group">
            <label class="form-label">Dirección</label>
            <input type="text" name="contact_address" class="form-input" value="<?= e((string)(get_setting('contact_address') ?: '')) ?>" placeholder="Calle 123, Ciudad, País">
          </div>
          <div style="display:flex;justify-content:flex-end">
            <button type="submit" class="btn btn-primary btn-small">Guardar datos de contacto</button>
          </div>
        </form>
      </details>

      <section class="card news-admin-publications" style="margin-bottom:20px">
        <div class="card-header">
          <div>
            <h3 data-pm-key="ui.posts"><?= e(pm_text('ui.posts')) ?></h3>
            <small class="text-muted"><?= count($news) ?> noticias entre publicadas, borradores y ocultas</small>
          </div>
        </div>
        <?php if (!$news): ?>
          <div class="news-admin-empty"><i data-lucide="newspaper"></i><strong data-pm-key="ui.your_news_space_is_ready"><?= e(pm_text('ui.your_news_space_is_ready')) ?></strong><p data-pm-key="ui.create_the_first_news_item_to_share_updates_with_visito"><?= e(pm_text('ui.create_the_first_news_item_to_share_updates_with_visito')) ?></p><button type="button" class="btn btn-primary btn-small" onclick="document.getElementById('newsFormToggle').click()">Crear primera noticia</button></div>
        <?php else: ?>
          <div class="news-admin-list"><?php foreach ($news as $n): ?>
            <article class="news-admin-item">
              <div class="news-admin-thumb"><?php if (!empty($n['image'])): ?><img src="<?= e($n['image']) ?>" alt="" loading="lazy"><?php else: ?><i data-lucide="newspaper"></i><?php endif; ?></div>
              <div class="news-admin-item-main"><div class="news-admin-item-meta"><span><?= e($n['category'] ?: 'NOTICIA') ?></span><span class="news-admin-status <?= e($n['status']) ?>"><?= e($statusLabels[$n['status']] ?? $n['status']) ?></span></div><h4><?= e($n['title']) ?></h4><p><?= e(mb_strimwidth(trim((string)($n['excerpt'] ?: $n['content'])), 0, 130, '…')) ?></p><div class="news-admin-item-foot"><span><i data-lucide="calendar-days"></i> <?= $n['published_at'] ? e(fecha($n['published_at'], 'd M Y')) : 'Sin fecha' ?></span><span><i data-lucide="message-circle"></i> <?= (int)$n['comment_count'] ?> comentarios</span></div></div>
              <div class="news-admin-item-actions"><a class="btn btn-ghost btn-small" href="<?= e(news_url($n)) ?>" target="_blank" rel="noopener">Ver</a><a class="btn btn-ghost btn-small" href="noticias-admin.php?edit=<?= (int)$n['id'] ?>#newsFormSection">Editar</a><form method="post" action="actions/news-delete.php" onsubmit="return confirm('¿Eliminar esta noticia y sus comentarios?');"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$n['id'] ?>"><button type="submit" class="btn btn-danger btn-small">Eliminar</button></form></div>
            </article>
          <?php endforeach; ?></div>
        <?php endif; ?>
      </section>

      <section class="card news-admin-moderation" id="moderacion">
        <div class="card-header">
          <div>
            <h3 data-pm-key="ui.comment_moderation"><?= e(pm_text('ui.comment_moderation')) ?></h3>
            <small class="text-muted">Aprobar, ocultar o eliminar comentarios. Los visitantes pueden dejar comentarios sin registrarse.</small>
          </div>
        </div>
        <?php if (!$comments): ?>
          <div style="padding:0 24px 20px" class="text-muted">No hay comentarios todavía.</div>
        <?php else: ?>
          <div class="activity-list">
            <?php foreach ($comments as $cm): ?>
              <?php $ci = commenter_info($cm); ?>
              <?php if ((int)$cm['user_id'] !== 0 && isset($cm['user_name']) && $cm['user_name'] === null) continue; ?>
              <div class="activity-item">
                <?= person_avatar_html($ci['name'], $ci['avatar'] ?? '', 'avatar avatar-sm') ?>
                <div class="activity-info">
                  <strong><?= e($ci['name']) ?> <span class="comment-badge badge-<?= $ci['type'] ?>"><?= e($ci['label']) ?></span></strong>
                  <small class="text-muted">
                    <?= $commentStatusLabels[$cm['status']] ?? $cm['status'] ?> · <?= e(fecha($cm['created_at'], 'd M Y H:i')) ?>
                    <?php if (!empty($cm['news_title'])): ?> · en "<?= e(mb_strimwidth($cm['news_title'], 0, 60, '…')) ?>"<?php endif; ?>
                  </small>
                  <p style="margin:6px 0 8px;color:#334155"><?= nl2br(e($cm['content'])) ?></p>
                  <div style="display:flex;gap:8px;flex-wrap:wrap">
                    <?php if ($cm['status'] === 'pending'): ?>
                      <form method="post" action="actions/comment-mod.php" style="display:inline;margin:0">
                        <?= csrf_field() ?>
                        <input type="hidden" name="id" value="<?= (int)$cm['id'] ?>">
                        <input type="hidden" name="action" value="approve">
                        <button type="submit" class="btn btn-ghost btn-small">Aprobar</button>
                      </form>
                    <?php endif; ?>
                    <?php if ($cm['status'] === 'approved'): ?>
                      <form method="post" action="actions/comment-mod.php" style="display:inline;margin:0">
                        <?= csrf_field() ?>
                        <input type="hidden" name="id" value="<?= (int)$cm['id'] ?>">
                        <input type="hidden" name="action" value="hide">
                        <button type="submit" class="btn btn-ghost btn-small">Ocultar</button>
                      </form>
                    <?php endif; ?>
                    <?php if ($cm['status'] === 'hidden'): ?>
                      <form method="post" action="actions/comment-mod.php" style="display:inline;margin:0">
                        <?= csrf_field() ?>
                        <input type="hidden" name="id" value="<?= (int)$cm['id'] ?>">
                        <input type="hidden" name="action" value="approve">
                        <button type="submit" class="btn btn-ghost btn-small">Restaurar</button>
                      </form>
                    <?php endif; ?>
                    <?php if ($cm['status'] !== 'deleted'): ?>
                      <form method="post" action="actions/comment-mod.php" style="display:inline;margin:0"
                            onsubmit="return confirm('¿Eliminar este comentario?');">
                        <?= csrf_field() ?>
                        <input type="hidden" name="id" value="<?= (int)$cm['id'] ?>">
                        <input type="hidden" name="action" value="delete">
                        <button type="submit" class="btn btn-danger btn-small">Eliminar</button>
                      </form>
                    <?php endif; ?>
                  </div>
                </div>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </section>

      <script>
        (function () {
          var toggle = document.getElementById('newsFormToggle');
          var section = document.getElementById('newsFormSection');
          if (toggle && section) {
            toggle.addEventListener('click', function () {
              var open = section.style.display !== 'none';
              section.style.display = open ? 'none' : 'block';
              toggle.textContent = open ? 'Nueva noticia' : 'Cancelar edición';
            });
          }
        })();
      </script>
<?php require_once __DIR__ . '/partials/footer.php'; ?>
