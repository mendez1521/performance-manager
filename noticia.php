<?php
/**
 * Detalle de una noticia con comentarios.
 * Se accede por /noticias/{id} (rewrite en .htaccess) o noticia.php?id={id}.
 */
require_once __DIR__ . '/includes/boot.php';

$newsId = (int)($_GET['id'] ?? 0);
$news = Database::row(
    "SELECT n.*, u.name AS author_name
     FROM news n
     JOIN users u ON u.id = n.author_id
     WHERE n.id = ? AND n.status = 'published' AND (n.published_at IS NULL OR n.published_at <= NOW())",
    [$newsId]
);

if (!$news) {
    http_response_code(404);
    $page_title = 'Noticia no encontrada';
    $body_class = 'noticia-page';
    $page_base = base_url('');
    require_once __DIR__ . '/partials/head.php';
    require_once __DIR__ . '/partials/navbar.php';
    ?>
    <main class="noticias-main">
      <div class="news-notfound">
        <?= icon('file') ?>
        <h1>Esta noticia no existe o ya no está publicada</h1>
        <a class="btn btn-primary btn-large" href="noticias.php"><span>←</span> Volver a noticias</a>
      </div>
    </main>
    <?php
    require_once __DIR__ . '/partials/footer_landing.php';
    exit;
}

$comments = Database::query(
    "SELECT * FROM comments WHERE news_id = ? AND status = 'approved' ORDER BY created_at ASC, id ASC",
    [$newsId]
) ?: [];

$commentCount = count($comments);
$user = $GLOBALS['current_user'];
$meSubscribed = $user ? has_active_subscription($user) : false;
$meType = $meSubscribed ? 'suscrito' : ($user ? 'usuario' : 'visitante');

$page_title = $news['title'];
$body_class = 'noticia-page';
// La página se sirve también bajo /noticias/{id}: fija la base para que las
// rutas relativas (css, js, enlaces y el formulario) resuelvan desde la raíz.
$page_base = base_url('');
require_once __DIR__ . '/partials/head.php';
require_once __DIR__ . '/partials/navbar.php';
?>
  <main class="noticias-main">
    <article class="news-detail">
      <header class="news-detail-head">
        <a class="news-back" href="noticias.php"><span>←</span> Volver a noticias</a>
        <span class="news-cat"><?= e($news['category']) ?></span>
        <h1><?= e($news['title']) ?></h1>
        <div class="news-detail-meta">
          <span><?= icon('user') ?> <?= e($news['author_name']) ?></span>
          <span><?= icon('clock') ?> <?= e(fecha($news['published_at'], 'd M Y H:i')) ?></span>
          <span><?= icon('conversations') ?> <?= $commentCount ?> comentario<?= $commentCount === 1 ? '' : 's' ?></span>
        </div>
      </header>

      <?php if (!empty($news['image'])): ?>
        <div class="news-detail-img">
          <img src="<?= e($news['image']) ?>" alt="<?= e($news['title']) ?>">
        </div>
      <?php endif; ?>

      <div class="news-detail-body">
        <?= nl2p($news['content']) ?>
      </div>

      <?php if (!empty($news['external_url'])): ?>
        <div class="news-external">
          <span class="news-external-icon"><?= icon('paperclip') ?></span>
          <div class="news-external-copy">
            <strong>Enlace de interés</strong>
            <p>Esta noticia te invita a visitar un sitio externo.</p>
          </div>
          <a class="btn btn-primary btn-small" href="<?= e($news['external_url']) ?>" target="_blank" rel="nofollow noopener">Ir al enlace <span>→</span></a>
        </div>
      <?php endif; ?>

      <div class="news-share">
        <span class="news-share-label">Compartir</span>
        <?php $shareUrl = rtrim(base_url(news_url($news)), '/'); ?>
        <a href="javascript:void(0)" class="btn btn-ghost btn-small share-copy" data-copy="<?= e($shareUrl) ?>">
          <?= icon('paperclip') ?> Copiar enlace
        </a>
        <a class="btn btn-ghost btn-small" target="_blank" rel="noopener"
           href="https://api.whatsapp.com/send?text=<?= rawurlencode($news['title'] . ' - ' . $shareUrl) ?>">
          WhatsApp
        </a>
        <a class="btn btn-ghost btn-small" target="_blank" rel="noopener"
           href="https://www.facebook.com/sharer/sharer.php?u=<?= rawurlencode($shareUrl) ?>">
          Facebook
        </a>
        <a class="btn btn-ghost btn-small" href="mailto:?subject=<?= rawurlencode($news['title']) ?>&body=<?= rawurlencode($news['title'] . ' - ' . $shareUrl) ?>">
          <?= icon('mail') ?> Email
        </a>
      </div>
    </article>

    <section class="comments-section" id="comentarios">
      <div class="comments-head">
        <div>
          <h2><?= icon('conversations') ?> Comentarios <span class="comments-count"><?= $commentCount ?></span></h2>
          <p>Comenta sin registrarte o entra con tu cuenta para que se muestre tu etiqueta.</p>
        </div>
        <div class="comments-legend">
          <span class="comment-badge badge-suscrito">SUSCRITO</span>
          <span class="comment-badge badge-usuario">USUARIO</span>
          <span class="comment-badge badge-visitante">VISITANTE</span>
        </div>
      </div>

      <div class="comment-form-wrap">
        <form method="post" action="actions/comments.php" class="comment-form" novalidate>
          <?= csrf_field() ?>
          <input type="hidden" name="news_id" value="<?= (int)$newsId ?>">
          <input type="text" name="website" class="hp-field" tabindex="-1" autocomplete="off" aria-hidden="true" placeholder=" ">

          <?php if ($user): ?>
            <div class="comment-form-userinfo">
              <?= person_avatar_html($user['name'], $user['avatar'] ?? '', 'avatar avatar-sm') ?>
              <span>Comentando como <strong><?= e($user['name']) ?></strong></span>
              <span class="comment-badge badge-<?= $meType ?>"><?= $meSubscribed ? 'SUSCRITO' : 'USUARIO' ?></span>
            </div>
          <?php else: ?>
            <div class="comment-form-row">
              <label class="form-label">Tu nombre</label>
              <input type="text" name="guest_name" class="form-input" maxlength="120"
                     placeholder="Cómo te llamas" required autocomplete="name">
            </div>
          <?php endif; ?>

          <div class="comment-form-row">
            <label class="form-label">Tu comentario</label>
            <textarea name="content" class="form-input" rows="4" maxlength="1200"
                      placeholder="Escribe tu comentario..." required></textarea>
          </div>

          <div class="comment-form-foot">
            <small>Máx. 1200 caracteres · Publicación inmediata</small>
            <button type="submit" class="btn btn-primary"><?= icon('send') ?> Publicar comentario</button>
          </div>
        </form>
      </div>

      <?php if ($f = flash('success')): ?>
        <div class="public-flash public-flash-success"><?= e($f) ?></div>
      <?php endif; ?>
      <?php if ($f = flash('error')): ?>
        <div class="public-flash public-flash-error"><?= e($f) ?></div>
      <?php endif; ?>

      <div class="comments-list">
        <?php if (!$comments): ?>
          <div class="comments-empty">
            <?= icon('conversations') ?>
            <p>Aún no hay comentarios. ¡Sé el primero en opinar!</p>
          </div>
        <?php endif; ?>
        <?php foreach ($comments as $cm): ?>
          <?php $ci = commenter_info($cm); ?>
          <article class="comment-item">
            <?= person_avatar_html($ci['name'], $ci['avatar'] ?? '', 'comment-avatar') ?>
            <div class="comment-body">
              <div class="comment-head">
                <strong><?= e($ci['name']) ?></strong>
                <span class="comment-badge badge-<?= $ci['type'] ?>"><?= e($ci['label']) ?></span>
                <time><?= e(fecha($cm['created_at'], 'd M Y H:i')) ?></time>
              </div>
              <p><?= nl2br(e($cm['content'])) ?></p>
            </div>
          </article>
        <?php endforeach; ?>
      </div>
    </section>
  </main>
  <script>
    (function () {
      var btn = document.querySelector('.share-copy');
      if (btn) {
        btn.addEventListener('click', function () {
          var target = btn.dataset.copy || location.href;
          var done = function () {
            var old = btn.textContent;
            btn.textContent = '¡Enlace copiado!';
            btn.classList.add('is-copied');
            setTimeout(function () {
              btn.textContent = old;
              btn.classList.remove('is-copied');
            }, 2000);
          };
          if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(target).then(done, done);
          } else {
            var ta = document.createElement('textarea');
            ta.value = target;
            document.body.appendChild(ta);
            ta.select();
            try { document.execCommand('copy'); done(); } catch (e) {}
            document.body.removeChild(ta);
          }
        });
      }
    })();
  </script>
<?php require_once __DIR__ . '/partials/footer_landing.php'; ?>
