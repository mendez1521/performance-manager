<?php
/**
 * Noticias y Comunicados - listado público en tarjetas.
 */
require_once __DIR__ . '/includes/boot.php';

$news = Database::query(
    "SELECT n.*, u.name AS author_name,
            (SELECT COUNT(*) FROM comments c WHERE c.news_id = n.id AND c.status = 'approved') AS comment_count
     FROM news n
     JOIN users u ON u.id = n.author_id
     WHERE n.status = 'published' AND (n.published_at IS NULL OR n.published_at <= NOW())
     ORDER BY n.published_at DESC, n.id DESC"
) ?: [];

$topPost = $news[0] ?? null;

$page_title = 'Noticias y Comunicados';
$body_class = 'noticias-page';
require_once __DIR__ . '/partials/head.php';
require_once __DIR__ . '/partials/navbar.php';
?>
  <main class="noticias-main">
    <section class="news-hero">
      <div class="eyebrow"><span class="pulse"></span> NOTICIAS Y COMUNICADOS</div>
      <h1>Entérate de todo lo nuevo <span>con la plataforma.</span></h1>
      <p>Anuncios, novedades y comunicados publicados por el equipo de Performance Manager.</p>
    </section>

    <?php if ($f = flash('success')): ?>
      <div class="public-flash public-flash-success"><?= e($f) ?></div>
    <?php endif; ?>
    <?php if ($f = flash('error')): ?>
      <div class="public-flash public-flash-error"><?= e($f) ?></div>
    <?php endif; ?>

    <?php if ($topPost): ?>
      <a class="news-feature" href="<?= e(news_url($topPost)) ?>">
        <?php if (!empty($topPost['image'])): ?>
          <img src="<?= e($topPost['image']) ?>" alt="<?= e($topPost['title']) ?>" loading="lazy">
        <?php else: ?>
          <span class="news-feature-fallback"><?= icon('image') ?></span>
        <?php endif; ?>
        <span class="news-feature-copy">
          <span class="news-cat news-cat-feature"><?= e($topPost['category']) ?></span>
          <strong>Publicación destacada</strong>
          <h2><?= e($topPost['title']) ?></h2>
          <p><?= e(news_excerpt($topPost['excerpt'] ?: $topPost['content'], 170)) ?></p>
          <span class="news-feature-go">Leer la noticia <span>→</span></span>
        </span>
      </a>
      <?php if (!empty($topPost['external_url'])): ?>
        <a class="news-feature-ext" href="<?= e($topPost['external_url']) ?>" target="_blank" rel="nofollow noopener"><?= icon('paperclip') ?> Ir al sitio externo <span>→</span></a>
      <?php endif; ?>
    <?php endif; ?>

    <section class="news-section">
      <div class="news-section-head">
        <h2>Todas las noticias</h2>
        <span class="news-count"><?= count($news) ?> publicacion<?= count($news) === 1 ? '' : 'es' ?></span>
      </div>

      <?php if (!$news): ?>
        <div class="news-empty">
          <?= icon('file') ?>
          <h3>Aún no hay noticias</h3>
          <p>Pronto publicaremos novedades sobre la plataforma.</p>
        </div>
      <?php else: ?>
        <?php $gridNews = count($news) > 1 ? array_slice($news, 1) : $news; ?>
        <div class="news-grid">
          <?php foreach ($gridNews as $n): ?>
            <article class="news-card">
              <a class="news-card-thumb" href="<?= e(news_url($n)) ?>">
                <?php if (!empty($n['image'])): ?>
                  <img src="<?= e($n['image']) ?>" alt="<?= e($n['title']) ?>" loading="lazy">
                <?php else: ?>
                  <span class="news-card-noimg"><?= icon('image') ?></span>
                <?php endif; ?>
                <span class="news-cat"><?= e($n['category']) ?></span>
              </a>
              <div class="news-card-body">
                <h3><a href="<?= e(news_url($n)) ?>"><?= e($n['title']) ?></a></h3>
                <p class="news-card-excerpt"><?= e(news_excerpt($n['excerpt'] ?: $n['content'], 130)) ?></p>
                <div class="news-card-meta">
                  <span><?= icon('user') ?> <?= e($n['author_name']) ?></span>
                  <span><?= icon('clock') ?> <?= e(fecha($n['published_at'], 'd M Y')) ?></span>
                  <span><?= icon('conversations') ?> <?= (int)$n['comment_count'] ?> comentario<?= (int)$n['comment_count'] === 1 ? '' : 's' ?></span>
                </div>
                <div class="news-card-actions">
                  <a class="btn btn-primary btn-small news-card-cta" href="<?= e(news_url($n)) ?>">Leer noticia <span>→</span></a>
                  <?php if (!empty($n['external_url'])): ?>
                    <a class="btn btn-ghost btn-small news-card-ext" href="<?= e($n['external_url']) ?>" target="_blank" rel="nofollow noopener"><?= icon('paperclip') ?> Visitar</a>
                  <?php endif; ?>
                </div>
              </div>
            </article>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </section>

    <section class="news-cta section">
      <div class="comunidad-cta">
        <div class="comunidad-cta-text">
          <span class="badge badge-primary">Performance Manager</span>
          <h3>¿Aún no usas la plataforma?</h3>
          <p>Centraliza objetivos, tareas y evaluaciones en un solo lugar y entérate de cada novedad.</p>
        </div>
        <a class="btn btn-primary btn-large" href="register.php">Comenzar gratis <span>→</span></a>
      </div>
    </section>
  </main>
<?php require_once __DIR__ . '/partials/footer_landing.php'; ?>