<?php
require_once __DIR__ . '/includes/boot.php';

// Noticias recientes para la sección del inicio
$latestNews = Database::query(
    "SELECT n.*, u.name AS author_name,
            (SELECT COUNT(*) FROM comments c WHERE c.news_id = n.id AND c.status = 'approved') AS comment_count
     FROM news n
     JOIN users u ON u.id = n.author_id
     WHERE n.status = 'published' AND (n.published_at IS NULL OR n.published_at <= NOW())
     ORDER BY n.published_at DESC, n.id DESC
     LIMIT 3"
) ?: [];

// Equipo del proyecto (dueño, colaboradores, desarrollador) para la sección del inicio.
$teamMembers = get_team_members();
$teamRoleLabels = team_role_labels();
$hasTeamMembers = !empty($teamMembers);

$page_title = 'Gestión del desempeño';
$body_class = '';
require_once __DIR__ . '/partials/head.php';
require_once __DIR__ . '/partials/navbar.php';
?>
  <main>
    <section class="hero section" id="inicio">
      <div class="hero-copy">
        <div class="eyebrow"><span class="pulse"></span> Gestión del desempeño para equipos modernos</div>
        <h1>Convierte el rendimiento de tu equipo en <span>resultados.</span></h1>
        <p class="hero-text">
          Centraliza objetivos, tareas, evaluaciones, competencias y reportes
          en una sola plataforma diseñada para hacer crecer a tu organización.
        </p>
        <div class="hero-actions">
          <a class="btn btn-primary btn-large" href="solicitar-informacion.php">Solicitar información <span>→</span></a>
          <a class="btn btn-ghost btn-large" href="login.php">Iniciar sesión</a>
        </div>
        <div class="trust-row">
<span>• Objetivos claros y medibles</span>
          <span>• Evaluaciones 360°</span>
          <span>• Reportes en tiempo real</span>
        </div>
        <div class="founder-brand" aria-label="Relación con StepsUP Consulting LTD">
          <span class="founder-brand-label">Una iniciativa de</span>
          <img src="assets/img/stepsup-consulting.png" alt="StepsUP Consulting LTD" width="814" height="310" loading="lazy">
        </div>
      </div>

      <div class="hero-visual">
        <div class="dashboard-card">
          <div class="dashboard-top">
            <div>
              <span class="mini-label">Rendimiento general</span>
              <strong>87.4%</strong>
            </div>
            <span class="trend">↗ 12.8%</span>
          </div>
          <div class="chart">
            <div class="chart-grid"></div>
            <svg viewBox="0 0 520 220" preserveAspectRatio="none" aria-label="Gráfico de rendimiento">
              <defs>
                <linearGradient id="area" x1="0" y1="0" x2="0" y2="1">
                  <stop offset="0%" stop-opacity=".28"/>
                  <stop offset="100%" stop-opacity="0"/>
                </linearGradient>
              </defs>
              <path class="area" d="M0,180 C55,168 70,140 120,151 C165,161 174,105 220,118 C265,130 278,83 325,94 C370,105 395,55 435,70 C470,82 490,42 520,25 L520,220 L0,220 Z"/>
              <path class="line" d="M0,180 C55,168 70,140 120,151 C165,161 174,105 220,118 C265,130 278,83 325,94 C370,105 395,55 435,70 C470,82 490,42 520,25"/>
            </svg>
            <div class="chart-months"><span>Ene</span><span>Feb</span><span>Mar</span><span>Abr</span><span>May</span><span>Jun</span><span>Jul</span></div>
          </div>
          <div class="metric-row">
            <div><span class="metric-icon blue"><?= icon('objectives') ?></span><div><b>124</b><small>Objetivos</small></div></div>
            <div><span class="metric-icon purple"><?= icon('check') ?></span><div><b>86%</b><small>Completados</small></div></div>
            <div><span class="metric-icon orange"><?= icon('clock') ?></span><div><b>18</b><small>Pendientes</small></div></div>
          </div>
        </div>
        <div class="floating-card floating-one"><span class="avatar">CM</span><div><b>Carlos Mendez</b><small>Objetivo completado</small></div><span class="check">•</span></div>
        <div class="floating-card floating-two"><span class="score">94</span><div><b>Evaluación</b><small>Excelente rendimiento</small></div></div>
      </div>
    </section>

    <section class="stats">
      <div><strong>+40%</strong><span>mejor seguimiento</span></div>
      <div><strong>87%</strong><span>rendimiento promedio</span></div>
      <div><strong>5x</strong><span>más visibilidad</span></div>
      <div><strong>24/7</strong><span>acceso a información</span></div>
    </section>

    <section class="section" id="caracteristicas">
      <div class="section-heading">
        <div class="eyebrow">TODO EN UN SOLO LUGAR</div>
        <h2>Una plataforma para gestionar todo el ciclo de desempeño.</h2>
        <p>Deja atrás hojas de cálculo y procesos dispersos. Performance Manager conecta a empleados, managers y dirección.</p>
      </div>

      <div class="feature-grid">
        <article class="feature-card">
          <span class="feature-icon"><?= icon('objectives') ?></span>
          <h3>Objetivos</h3>
          <p>Define objetivos claros, asigna responsables y controla el avance en tiempo real.</p>
          <a href="solicitar-informacion.php">Conocer más →</a>
        </article>
        <article class="feature-card">
          <span class="feature-icon"><?= icon('deliverables') ?></span>
          <h3>Entregables</h3>
          <p>Registra entregas, aprobaciones, rechazos y tiempos de respuesta.</p>
          <a href="solicitar-informacion.php">Conocer más →</a>
        </article>
        <article class="feature-card">
          <span class="feature-icon"><?= icon('tasks') ?></span>
          <h3>Tareas</h3>
          <p>Organiza responsabilidades, fechas de entrega, estados y prioridades del equipo.</p>
          <a href="solicitar-informacion.php">Conocer más →</a>
        </article>
        <article class="feature-card">
          <span class="feature-icon"><?= icon('evaluations') ?></span>
          <h3>Evaluaciones</h3>
          <p>Crea evaluaciones de desempeño y obtén una visión objetiva del progreso.</p>
          <a href="solicitar-informacion.php">Conocer más →</a>
        </article>
        <article class="feature-card">
          <span class="feature-icon"><?= icon('competencies') ?></span>
          <h3>Competencias</h3>
          <p>Mide competencias técnicas y blandas para detectar fortalezas y oportunidades.</p>
          <a href="solicitar-informacion.php">Conocer más →</a>
        </article>
        <article class="feature-card">
          <span class="feature-icon"><?= icon('reports') ?></span>
          <h3>Reportes</h3>
          <p>Convierte los datos del equipo en indicadores útiles para tomar decisiones.</p>
          <a href="solicitar-informacion.php">Conocer más →</a>
        </article>
      </div>
    </section>

    <section class="section workflow" id="como-funciona">
      <div class="section-heading">
        <div class="eyebrow">CÓMO FUNCIONA</div>
        <h2>Del objetivo al resultado en tres pasos.</h2>
      </div>
      <div class="steps">
        <div class="step"><span>01</span><h3>Configura tu empresa</h3><p>Crea departamentos, puestos, empleados y la estructura jerárquica.</p></div>
        <div class="step"><span>02</span><h3>Gestiona el desempeño</h3><p>Asigna objetivos, tareas, evaluaciones y competencias según cada rol.</p></div>
        <div class="step"><span>03</span><h3>Analiza y mejora</h3><p>Consulta indicadores y reportes para tomar mejores decisiones.</p></div>
      </div>
    </section>

    <section class="cta section">
      <div>
        <span class="eyebrow">EMPIEZA HOY</span>
        <h2>Haz que el desempeño de tu equipo sea medible.</h2>
        <p>Solicita información, conocemos tu equipo y te entregamos el acceso con tu usuario administrador. El precio lo acordamos contigo.</p>
      </div>
      <a class="btn btn-white btn-large" href="solicitar-informacion.php">Solicitar información →</a>
    </section>

    <section class="section faq" id="faq">
      <div class="section-heading">
        <div class="eyebrow">PREGUNTAS FRECUENTES</div>
        <h2>Lo esencial antes de empezar.</h2>
      </div>
<div class="faq-list">
        <details><summary>¿Necesito instalar algo?</summary><p>No. Es una plataforma web: entrás desde cualquier navegador, sin instalar programas ni mantener servidores. Solicitás el acceso, te damos tu usuario de administrador y empezás a trabajar.</p></details>
        <details><summary>¿Cómo obtengo acceso?</summary><p>La empresa no se registra sola. Dejás tus datos en el formulario de contacto, te contactamos para conocer tu equipo y te entregamos el usuario administrador con el que repartís las cuentas de tus colaboradores.</p></details>
        <details><summary>¿Cada empresa tendrá sus propios datos?</summary><p>Sí. Cada organización tiene su espacio aislado: empleados, objetivos, evaluaciones y reportes son privados y no se comparten con otras empresas.</p></details>
        <details><summary>¿Puedo personalizar las evaluaciones?</summary><p>Sí. Cada empresa define sus ciclos de evaluación, competencias y criterios, y decide cuánto pesa cada tipo de ítem (tareas, objetivos, entregables) en el puntaje.</p></details>
        <details><summary>¿Cómo se factura?</summary><p>La tarifa se acuerda por teléfono con nuestro equipo y se factura fuera de la plataforma. No hay cobro en línea ni gestión de tarjetas desde el sistema.</p></details>
        <details><summary>¿Qué pasa con mi información?</summary><p>La protegemos: el acceso se maneja con roles y permisos por empresa, y solo los usuarios autorizados ven cada dato.</p></details>
      </div>
    </section>

    <?php if ($latestNews): ?>
    <section class="section news-landing" id="noticias">
      <div class="section-heading news-landing-head">
        <div class="eyebrow">NOTICIAS Y COMUNICADOS</div>
        <h2>Lo último publicado <span>en la plataforma.</span></h2>
        <p>Novedades, comunicados y anuncios del equipo de Performance Manager.</p>
      </div>
      <div class="news-grid">
        <?php foreach ($latestNews as $n): ?>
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
              <p class="news-card-excerpt"><?= e(news_excerpt($n['excerpt'] ?: $n['content'], 110)) ?></p>
              <div class="news-card-meta">
                <span><?= icon('user') ?> <?= e($n['author_name']) ?></span>
                <span><?= icon('clock') ?> <?= e(fecha($n['published_at'], 'd M Y')) ?></span>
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
      <div class="news-landing-all">
        <a class="btn btn-ghost btn-large" href="noticias.php">Ver todas las noticias <span>→</span></a>
      </div>
    </section>
    <?php endif; ?>

    <section class="section team-landing" id="equipo">
      <div class="section-heading">
        <div class="eyebrow">DETRÁS DEL PROYECTO</div>
        <h2>Nuestro equipo</h2>
        <p>Las personas que hacen realidad Performance Manager.</p>
      </div>

      <?php if (!$hasTeamMembers): ?>
        <p class="team-landing-empty">Pronto conocerás a nuestro equipo.</p>
      <?php else: ?>
        <div class="team-landing-grid">
          <?php foreach ($teamMembers as $m): ?>
            <a class="team-landing-card" href="team-member.php?id=<?= (int)$m['id'] ?>">
              <?php if (!empty($m['photo'])): ?>
                <img class="team-landing-avatar team-landing-photo" src="<?= e($m['photo']) ?>" alt="<?= e($m['name']) ?>">
              <?php else: ?>
                <span class="team-landing-avatar"><?= e(initials($m['name'])) ?></span>
              <?php endif; ?>
              <strong><?= e($m['name']) ?></strong>
              <span class="team-landing-role"><?= e($teamRoleLabels[$m['role']] ?? $m['role']) ?></span>
              <?php if ($m['title']): ?><small><?= e($m['title']) ?></small><?php endif; ?>
              <?php if ($m['description']): ?><p><?= e($m['description']) ?></p><?php endif; ?>
              <span class="team-landing-more">Ver perfil <span>→</span></span>
            </a>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </section>
  </main>

<?php require_once __DIR__ . '/partials/footer_landing.php'; ?>

