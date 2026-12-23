<?php
/**
 * Notificaciones del usuario actual.
 */
require_once __DIR__ . '/includes/boot.php';
require_login();

$user = $GLOBALS['current_user'];
$uid  = (int)$user['id'];

$notifications = Database::query(
    "SELECT * FROM notifications WHERE user_id = $uid ORDER BY created_at DESC"
);
$unread = (int)Database::value("SELECT COUNT(*) FROM notifications WHERE user_id = $uid AND is_read = 0");
$preferencePrefix = 'notify_' . current_company_id() . '_' . $uid . '_';
$inAppEnabled = get_setting($preferencePrefix . 'in_app') !== '0';
$remindersEnabled = get_setting($preferencePrefix . 'reminders') !== '0';

// Iconos por tipo de notificación (default 'bell')
$iconMap = [
    'alert-triangle' => 'alert-triangle',
    'check'          => 'check',
    'target'         => 'target',
    'bell'           => 'bell',
    'message-square' => 'message-square',
    'trending-up'    => 'trending-up',
    'users'          => 'users',
    'package'        => 'package',
    'clock'          => 'clock',
    'clipboard-list' => 'clipboard-list',
];
$iconColorMap = [
    'alert-triangle' => 'orange',
    'check'          => 'green',
    'target'         => 'purple',
    'bell'           => 'orange',
    'message-square' => 'blue',
    'trending-up'    => 'orange',
    'users'          => 'purple',
    'package'        => 'blue',
    'clock'          => 'orange',
    'clipboard-list' => 'purple',
];

$active_page = 'notifications';
$page_title = 'Notificaciones';
require_once __DIR__ . '/partials/head.php';
require_once __DIR__ . '/partials/sidebar.php';
?>
      <div class="page-header">
        <div>
          <h1 data-pm-key="notices.title"><?= e(pm_text('notices.title')) ?></h1>
          <p class="page-subtitle">Mantente al día con la actividad de tu equipo</p>
        </div>
        <div class="page-actions">
          <?php if ($unread): ?><a href="#" data-post-action="actions/notifications.php" data-post-dest="notifications.php" class="btn btn-outline btn-small"><i data-lucide="check-check"></i> Marcar todas leídas</a><?php endif; ?>
        </div>
      </div>

      <?php if ($f = flash('success')): ?>
        <div class="modal-overlay" style="position:static;margin-bottom:16px;background:#dcfce7;color:#16a34a;border-radius:10px;padding:12px;display:block"><?= e($f) ?></div>
      <?php endif; ?>
      <?php if ($err = flash('error')): ?>
        <div class="modal-overlay" style="position:static;margin-bottom:16px;background:#fee2e2;color:#dc2626;border-radius:10px;padding:12px;display:block"><?= e($err) ?></div>
      <?php endif; ?>

      <form class="card notification-preferences" method="post" action="actions/notification_preferences.php">
        <?= csrf_field() ?>
        <div class="notification-preferences-heading"><span class="notification-preferences-icon"><i data-lucide="sliders-horizontal"></i></span><div><h2 data-pm-key="ui.my_notification_preferences"><?= e(pm_text('ui.my_notification_preferences')) ?></h2><p data-pm-key="ui.configure_the_notices_you_want_to_see_on_the_platform"><?= e(pm_text('ui.configure_the_notices_you_want_to_see_on_the_platform')) ?></p></div></div>
        <div class="notification-preferences-options">
          <label class="notification-preference-option"><span class="notification-option-icon"><i data-lucide="bell"></i></span><span class="notification-option-copy"><strong data-pm-key="ui.in_app_notices_2"><?= e(pm_text('ui.in_app_notices_2')) ?></strong><small data-pm-key="ui.important_team_and_evaluation_activity"><?= e(pm_text('ui.important_team_and_evaluation_activity')) ?></small></span><input type="checkbox" name="in_app" value="1" <?= $inAppEnabled ? 'checked' : '' ?>></label>
          <label class="notification-preference-option"><span class="notification-option-icon"><i data-lucide="calendar-clock"></i></span><span class="notification-option-copy"><strong data-pm-key="ui.due_date_reminders"><?= e(pm_text('ui.due_date_reminders')) ?></strong><small data-pm-key="ui.upcoming_task_and_deliverable_dates"><?= e(pm_text('ui.upcoming_task_and_deliverable_dates')) ?></small></span><input type="checkbox" name="reminders" value="1" <?= $remindersEnabled ? 'checked' : '' ?>></label>
        </div>
        <div class="notification-preferences-footer"><button type="submit" class="btn btn-primary btn-small"><i data-lucide="save"></i> Guardar preferencias</button></div>
      </form>

      <div class="card notification-feed">
        <div class="card-header notification-feed-header">
          <div><h2 data-pm-key="ui.recent_activity"><?= e(pm_text('ui.recent_activity')) ?></h2><p data-pm-key="ui.the_most_recent_notices_appear_first"><?= e(pm_text('ui.the_most_recent_notices_appear_first')) ?></p></div>
          <span class="notification-unread-count"><?= $unread ?> sin leer</span>
        </div>
        <div class="notification-list">
          <?php if (!$notifications): ?>
            <div class="notification-empty"><span><i data-lucide="bell-off"></i></span><strong data-pm-key="ui.you_re_all_caught_up"><?= e(pm_text('ui.you_re_all_caught_up')) ?></strong><p data-pm-key="ui.notices_about_tasks_evaluations_and_your_team_s_activit"><?= e(pm_text('ui.notices_about_tasks_evaluations_and_your_team_s_activit')) ?></p></div>
          <?php endif; ?>
          <?php foreach ($notifications as $n): ?>
            <?php
            $icon = $iconMap[$n['icon']] ?? 'bell';
            $color = $iconColorMap[$n['icon']] ?? 'blue';
            $noticeTitleEs = notification_readable_text((string)$n['title'], 'es');
            $noticeTitleEn = notification_readable_text((string)$n['title'], 'en');
            $noticeTitleFr = notification_readable_text((string)$n['title'], 'fr');
            $noticeBodyEs = notification_readable_text((string)$n['body'], 'es');
            $noticeBodyEn = notification_readable_text((string)$n['body'], 'en');
            $noticeBodyFr = notification_readable_text((string)$n['body'], 'fr');
            ?>
            <form method="post" action="<?= e(base_url('actions/open-notification.php')) ?>" class="notification-row<?= (int)$n['is_read'] ? '' : ' is-unread' ?>">
              <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$n['id'] ?>">
              <button type="submit" class="notification-row-open" aria-label="<?= app_locale() === 'en' ? 'Open notification: ' : (app_locale() === 'fr' ? 'Ouvrir la notification : ' : 'Abrir notificación: ') ?><?= e(notification_readable_text((string)$n['title'])) ?>">
              <span class="stat-icon <?= e($color) ?> notification-row-icon"><i data-lucide="<?= e($icon) ?>"></i></span>
              <div class="notification-row-copy">
                <strong data-locale-text-en="<?= e($noticeTitleEn) ?>" data-locale-text-es="<?= e($noticeTitleEs) ?>" data-locale-text-fr="<?= e($noticeTitleFr) ?>"><?= e(notification_readable_text((string)$n['title'])) ?></strong>
                <p data-locale-text-en="<?= e($noticeBodyEn) ?>" data-locale-text-es="<?= e($noticeBodyEs) ?>" data-locale-text-fr="<?= e($noticeBodyFr) ?>"><?= e(notification_readable_text((string)$n['body'])) ?></p>
              </div>
              <div class="notification-row-meta"><time data-localized-short-date="<?= e($n['created_at']) ?>" data-with-time="1"><?= e(localized_short_date($n['created_at'], true)) ?></time><?php if (!(int)$n['is_read']): ?><span class="notification-new-dot" data-locale-source="Nueva"><?= e(pm_system_label('Nueva')) ?></span><?php endif; ?></div>
              </button>
            </form>
          <?php endforeach; ?>
        </div>
      </div>
<?php require_once __DIR__ . '/partials/footer.php'; ?>

