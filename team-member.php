<?php
/**
 * Ficha pública de un miembro del equipo (dueño, colaborador o desarrollador).
 * Los datos se editan desde el panel admin (team.php).
 */
require_once __DIR__ . '/includes/boot.php';

$id = (int)($_GET['id'] ?? 0);
$member = null;
$members = [];

foreach (get_team_members() as $m) {
    $members[] = $m;
    if ((int)$m['id'] === $id) {
        $member = $m;
    }
}

$roleLabels = team_role_labels();

$page_title = $member ? $member['name'] . ' · Equipo' : 'Miembro no encontrado · Equipo';
require_once __DIR__ . '/partials/head.php';
require_once __DIR__ . '/partials/navbar.php';
?>
<main>
  <section class="member section" id="equipo">
    <?php if (!$member): ?>
      <div class="member-empty">
        <h1>Miembro no encontrado</h1>
        <p>No existe un miembro del equipo con ese identificador.</p>
        <a class="btn btn-primary" href="index.php#equipo">← Volver al equipo</a>
      </div>
    <?php else: ?>
      <div class="member-card">
        <div class="member-hero">
          <?php if (!empty($member['photo'])): ?>
            <img class="member-avatar member-photo" src="<?= e($member['photo']) ?>" alt="<?= e($member['name']) ?>">
          <?php else: ?>
            <span class="member-avatar"><?= e(initials($member['name'])) ?></span>
          <?php endif; ?>
          <div>
            <span class="member-role"><?= e($roleLabels[$member['role']] ?? $member['role']) ?></span>
            <h1><?= e($member['name']) ?></h1>
            <?php if ($member['title']): ?><p data-work-text class="member-title"><?= e($member['title']) ?></p><?php endif; ?>
          </div>
        </div>
        <?php if ($member['description']): ?>
          <div class="member-bio">
            <h2>Sobre su aporte</h2>
            <p data-work-text><?= e($member['description']) ?></p>
          </div>
        <?php endif; ?>
        <a class="btn btn-ghost" href="index.php#equipo">← Volver al equipo</a>
      </div>

      <?php
      $others = array_values(array_filter($members, function ($x) use ($id) {
          return (int)$x['id'] !== $id;
      }));
      ?>
      <?php if ($others): ?>
        <div class="member-others">
          <h2>El resto del equipo</h2>
          <div class="team-landing-grid">
            <?php foreach ($others as $m): ?>
              <a class="team-landing-card" href="team-member.php?id=<?= (int)$m['id'] ?>">
                <?php if (!empty($m['photo'])): ?>
                  <img class="team-landing-avatar team-landing-photo" src="<?= e($m['photo']) ?>" alt="<?= e($m['name']) ?>">
                <?php else: ?>
                  <span class="team-landing-avatar"><?= e(initials($m['name'])) ?></span>
                <?php endif; ?>
                <strong><?= e($m['name']) ?></strong>
                <span class="team-landing-role"><?= e($roleLabels[$m['role']] ?? $m['role']) ?></span>
                <?php if ($m['title']): ?><small><?= e($m['title']) ?></small><?php endif; ?>
                <span class="team-landing-more">Ver perfil <span>→</span></span>
              </a>
            <?php endforeach; ?>
          </div>
        </div>
      <?php endif; ?>
    <?php endif; ?>
  </section>
</main>
<?php require_once __DIR__ . '/partials/footer_landing.php'; ?>