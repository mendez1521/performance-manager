<?php
/**
 * Conversaciones - comunicación interna de la empresa.
 *  - Contactos libres (compañeros de departamento y superiores) → directas.
 *  - Encargados de otra área → solicitud con motivo (pendiente de aprobación).
 */
require_once __DIR__ . '/includes/boot.php';
require_login();
require_permission('conversaciones.ver');

$user = $GLOBALS['current_user'];
$companyId = current_company_id();
$myId = (int)$user['id'];
$scoped = personal_scope();

// Capturar SVGs de iconos ANTES de que sidebar.php sobrescriba $GLOBALS['icons']
$ICON_FILE_RAW   = icon('file');
$ICON_CHECK_RAW  = icon('check-check');
$ICON_PAPERCLIP_RAW = icon('paperclip');
$ICON_SEND_RAW   = icon('send');
$ICON_TASK_RAW   = icon('clipboard-list');

// ---- Contactos: usuarios activos de la empresa (excepto uno mismo) ----
$contactsRows = Database::query(
    "SELECT u.id, u.name, u.email, u.avatar, r.name AS role_name, r.level AS role_level,
            d.name AS dept_name, e.department_id
     FROM users u
     LEFT JOIN employees e ON e.user_id = u.id AND e.company_id = u.company_id
     LEFT JOIN roles r ON r.id = u.role_id
     LEFT JOIN departments d ON d.id = e.department_id
     WHERE u.company_id = ? AND u.is_active = 1 AND u.id <> ?
     ORDER BY u.name",
    [$companyId, $myId]
);

$contacts = [];
$others = [];
foreach ($contactsRows as $c) {
    $mode = conversation_mode_with((int)$c['id']);
    if ($mode === 'self') continue;
    if ($mode === 'blocked') {
        $others[] = $c; // otros empleados de otro departamento (no contactables)
        continue;
    }
    $c['mode'] = $mode;
    $contacts[] = $c;
}

// ---- Conversaciones donde participa el usuario (con último mensaje y estado) ----
$conversations = Database::query(
    "SELECT c.id, c.title, c.type, c.status, c.requester_id, c.task_id, c.deliverable_id, c.objective_id,
            (SELECT title FROM tasks WHERE id=c.task_id AND company_id=c.company_id) AS task_title,
            (SELECT title FROM deliverables WHERE id=c.deliverable_id AND company_id=c.company_id) AS deliverable_title,
            (SELECT title FROM objectives WHERE id=c.objective_id AND company_id=c.company_id) AS objective_title,
            (SELECT u.avatar FROM conversation_participants cp2 JOIN users u ON u.id = cp2.user_id WHERE cp2.conversation_id = c.id AND cp2.user_id <> $myId LIMIT 1) AS other_avatar,
            (SELECT u.name FROM messages m JOIN users u ON u.id = m.sender_id
             WHERE m.conversation_id = c.id ORDER BY m.created_at DESC LIMIT 1) AS last_sender,
            (SELECT m.attachment_type FROM messages m WHERE m.conversation_id = c.id ORDER BY m.created_at DESC LIMIT 1) AS last_attachment_type,
            (SELECT body FROM messages m WHERE m.conversation_id = c.id ORDER BY m.created_at DESC LIMIT 1) AS last_message,
            (SELECT created_at FROM messages m WHERE m.conversation_id = c.id ORDER BY m.created_at DESC LIMIT 1) AS last_at
     FROM conversations c
     JOIN conversation_participants cp ON cp.conversation_id = c.id AND cp.user_id = ?
     WHERE c.company_id = ?
     ORDER BY c.status = 'pendiente' DESC, COALESCE((SELECT MAX(created_at) FROM messages m WHERE m.conversation_id = c.id), c.created_at) DESC",
    [$myId, $companyId]
);

$pendingRequests = array_values(array_filter($conversations, fn($c) => $c['status'] === 'pendiente' && (int)$c['requester_id'] !== $myId));

// ---- Conversación activa ----
$activeConvId = isset($_GET['conv']) ? (int)$_GET['conv'] : 0;
$activeConversation = null;
$activeMessages = [];
$activeContext = null;

if ($activeConvId) {
    $activeConversation = Database::row(
        "SELECT c.*, (SELECT u.avatar FROM conversation_participants cp2 JOIN users u ON u.id = cp2.user_id WHERE cp2.conversation_id = c.id AND cp2.user_id <> $myId LIMIT 1) AS other_avatar FROM conversations c
         JOIN conversation_participants cp ON cp.conversation_id = c.id AND cp.user_id = ?
         WHERE c.id = ? AND c.company_id = ?",
        [$myId, $activeConvId, $companyId]
    );
    if ($activeConversation) {
        $activeMessages = Database::query(
            "SELECT m.id, m.body, m.attachment_type, m.attachment_path, m.attachment_name, m.created_at, m.sender_id, u.name AS sender_name, u.avatar AS sender_avatar
             FROM messages m
             JOIN users u ON u.id = m.sender_id
             WHERE m.conversation_id = ? ORDER BY m.created_at ASC",
            [$activeConvId]
        );
    }
    // Contexto vinculado (cuando se abrió el chat desde "Hablar" de una asignación)
    $activeContext = null;
    if ($activeConversation) {
        if ((int)$activeConversation['deliverable_id'] > 0) {
            $row = Database::row(
                "SELECT title FROM deliverables WHERE id = ? AND company_id = ?",
                [(int)$activeConversation['deliverable_id'], $companyId]
            );
            if ($row) $activeContext = ['kind' => 'Entregable', 'title' => $row['title'], 'link' => 'mis-asignaciones.php'];
        }
        if (!$activeContext && (int)$activeConversation['task_id'] > 0) {
            $row = Database::row(
                "SELECT title FROM tasks WHERE id = ? AND company_id = ?",
                [(int)$activeConversation['task_id'], $companyId]
            );
            if ($row) $activeContext = ['kind' => 'Tarea', 'title' => $row['title'], 'link' => 'tasks.php?q=' . rawurlencode($row['title'])];
        }
        if (!$activeContext && (int)$activeConversation['objective_id'] > 0) {
            $row = Database::row(
                "SELECT title FROM objectives WHERE id = ? AND company_id = ?",
                [(int)$activeConversation['objective_id'], $companyId]
            );
            if ($row) $activeContext = ['kind' => 'Objetivo', 'title' => $row['title'], 'link' => 'mis-asignaciones.php'];
        }
    }
}

// Contacto de una conversación pendiente (para mostrar el motivo / quién pidió)
function conv_pending_info($convId) {
    return Database::row(
        "SELECT u.name AS requester_name, c.request_reason
         FROM conversations c JOIN users u ON u.id = c.requester_id
         WHERE c.id = ?",
        [$convId]
    );
}

$active_page = 'conversations';
$page_title = 'Conversaciones';
require_once __DIR__ . '/partials/head.php';
require_once __DIR__ . '/partials/sidebar.php';
?>
      <div class="page-header">
        <div>
          <h1>Conversaciones</h1>
          <p class="page-subtitle">Comunícate con tu equipo</p>
        </div>
        <div class="page-actions">
          <button class="btn btn-primary btn-small" style="width:auto" onclick="openModal('newConvModal')"><i data-lucide="plus"></i> Nueva</button>
        </div>
      </div>

      <?php if ($f = flash('success')): ?>
        <div style="margin-bottom:16px;background:#dcfce7;color:#16a34a;border-radius:10px;padding:12px"><?= e($f) ?></div>
      <?php endif; ?>
      <?php if ($err = flash('error')): ?>
        <div style="margin-bottom:16px;background:#fee2e2;color:#dc2626;border-radius:10px;padding:12px"><?= e($err) ?></div>
      <?php endif; ?>

      <div class="card" id="pendingRequestsBox" style="margin-bottom:16px;border:1px solid #fbbf24;<?= $pendingRequests ? '' : 'display:none' ?>">
        <div style="padding:14px 18px;font-weight:600;color:#92400e">Solicitudes de conversación pendientes</div>
        <div class="pending-list" style="padding:0 18px 14px">
          <?php foreach ($pendingRequests as $req): $pi = conv_pending_info((int)$req['id']); ?>
            <div style="display:flex;align-items:center;justify-content:space-between;gap:12px;padding:10px 0;border-top:1px solid #f1f5f9">
              <div style="flex:1">
                <strong><?= e($pi['requester_name'] ?? 'Alguien') ?></strong>
                <small style="display:block;color:#64748b">Motivo: <?= e($pi['request_reason'] ?? '—') ?></small>
              </div>
              <div style="display:flex;gap:8px">
                <form method="post" action="actions/conversations.php" class="pending-action">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="approve">
                  <input type="hidden" name="conversation_id" value="<?= (int)$req['id'] ?>">
                  <button class="btn btn-success btn-small" style="width:auto">Aprobar</button>
                </form>
                <form method="post" action="actions/conversations.php" class="pending-action">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="reject">
                  <input type="hidden" name="conversation_id" value="<?= (int)$req['id'] ?>">
                  <button class="btn btn-danger btn-small" style="width:auto">Rechazar</button>
                </form>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
      </div>

      <div class="card" style="padding:0">
        <div class="conversations-layout" style="border:none">
          <div class="conversations-sidebar" style="border-bottom:none">
            <div class="conv-search">
              <input type="text" placeholder="Buscar...">
            </div>
            <div class="conv-list">
              <div class="conv-item" style="font-weight:600"><div class="conv-info"><p>Conversaciones</p></div></div>
              <?php if (!$conversations): ?>
                <div class="conv-item"><div class="conv-info"><p>No tienes conversaciones todavía.</p></div></div>
              <?php endif; ?>
              <?php foreach ($conversations as $conv): ?>
                <a href="conversations.php?conv=<?= (int)$conv['id'] ?>" class="conv-item" data-conv="<?= (int)$conv['id'] ?>" style="text-decoration:none;color:inherit;display:flex;gap:12px;padding:12px 16px;border-bottom:1px solid #f1f5f9">
                  <?= person_avatar_html($conv['title'] ?: 'C', $conv['type'] === 'direct' ? ($conv['other_avatar'] ?? '') : '', 'avatar avatar-sm') ?>
                  <div class="conv-info" style="flex:1;min-width:0">
                    <div class="conv-top">
                      <strong style="font-size:13px"><?= e($conv['title'] ?: 'Conversación') ?></strong>
                      <?php if ($conv['status'] === 'pendiente'): ?>
                        <span style="background:#fef3c7;color:#92400e;font-size:11px;padding:2px 8px;border-radius:99px">pendiente</span>
                      <?php elseif ($conv['status'] === 'rechazada'): ?>
                        <span style="background:#fee2e2;color:#dc2626;font-size:11px;padding:2px 8px;border-radius:99px">rechazada</span>
                      <?php endif; ?>
                    </div>
                    <small class="conv-last" style="display:block;color:#94a3b8;font-size:12px"><?= e(($conv['last_sender'] ? $conv['last_sender'] . ': ' : '') . (($conv['last_attachment_type'] === 'image') ? '🖼 Imagen' : (($conv['last_attachment_type'] === 'file') ? '📄 ' . 'Documento' : ($conv['last_message'] ?? 'Sin mensajes')))) ?></small>
                    <?php if ($conv['task_title'] || $conv['deliverable_title'] || $conv['objective_title']): ?>
                      <small class="conv-context-preview"><?= e($conv['task_title'] ? 'Tarea · '.$conv['task_title'] : ($conv['deliverable_title'] ? 'Entregable · '.$conv['deliverable_title'] : 'Objetivo · '.$conv['objective_title'])) ?></small>
                    <?php endif; ?>
                  </div>
                </a>
              <?php endforeach; ?>

              <div class="conv-item" style="font-weight:600;margin-top:8px"><div class="conv-info"><p>Contactos</p></div></div>
              <?php if (!$contacts): ?>
                <div class="conv-item"><div class="conv-info"><p>Sin contactos disponibles.</p></div></div>
              <?php endif; ?>
              <?php foreach ($contacts as $contact): ?>
                <?php if ($contact['mode'] === 'reason'): ?>
                  <a href="#" class="conv-item" style="text-decoration:none;color:inherit;display:flex;gap:12px;padding:12px 16px;border-bottom:1px solid #f1f5f9" onclick="openReasonModal(<?= (int)$contact['id'] ?>,'<?= e(addslashes($contact['name'])) ?>');return false">
                    <?= person_avatar_html($contact['name'], $contact['avatar'] ?? '', 'avatar avatar-sm') ?>
                    <div class="conv-info">
                      <div class="conv-top">
                        <strong><?= e($contact['name']) ?></strong>
                        <small><?= pm_role_caption((string)($contact['role_name'] ?? '')) ?><?php if ($contact['dept_name']): ?> · <span<?= pm_department_attrs($contact['dept_name']) ?>><?= e($contact['dept_name']) ?></span><?php endif; ?></small>
                      </div>
                      <small style="color:#d97706">Requiere autorización para hablar</small>
                    </div>
                  </a>
                <?php else: ?>
                  <a href="<?= e(conv_open_href($contact['id'])) ?>" class="conv-item" style="text-decoration:none;color:inherit;display:flex;gap:12px;padding:12px 16px;border-bottom:1px solid #f1f5f9">
                    <?= person_avatar_html($contact['name'], $contact['avatar'] ?? '', 'avatar avatar-sm') ?>
                    <div class="conv-info">
                      <div class="conv-top">
                        <strong><?= e($contact['name']) ?></strong>
                        <small><?= pm_role_caption((string)($contact['role_name'] ?? '')) ?><?php if ($contact['dept_name']): ?> · <span<?= pm_department_attrs($contact['dept_name']) ?>><?= e($contact['dept_name']) ?></span><?php endif; ?></small>
                      </div>
                    </div>
                  </a>
                <?php endif; ?>
              <?php endforeach; ?>
            </div>
          </div>

          <div class="conversation-main">
            <div class="conv-chat-header">
              <?= person_avatar_html($activeConversation ? ($activeConversation['title'] ?: 'C') : 'C', ($activeConversation['type'] ?? '') === 'direct' ? ($activeConversation['other_avatar'] ?? '') : '') ?>
              <div>
                <?php if ($activeConversation): ?>
                  <strong><?= e($activeConversation['title'] ?: 'Conversación') ?></strong>
                  <small>
                    <?php if ($activeConversation['status'] === 'activa'): ?>
                      Conversación activa
                    <?php elseif ($activeConversation['status'] === 'pendiente'): ?>
                      Pendiente de aprobación por la otra persona
                    <?php else: ?>
                      Conversación rechazada
                    <?php endif; ?>
                  </small>
                <?php else: ?>
                  <strong>Selecciona una conversación</strong>
                  <small>Elige un contacto para ver los mensajes</small>
                <?php endif; ?>
              </div>
            </div>
            <?php if ($activeContext): ?>
              <div class="conv-assignment-context">
                <div class="conv-assignment-icon"><?= $ICON_TASK_RAW ?></div>
                <div class="conv-assignment-copy"><span>Conversación sobre <?= e(mb_strtolower($activeContext['kind'])) ?></span><strong><?= e($activeContext['title']) ?></strong></div>
                <a href="<?= e($activeContext['link']) ?>">Ver <?= e(mb_strtolower($activeContext['kind'])) ?> <i data-lucide="arrow-up-right"></i></a>
              </div>
            <?php endif; ?>
            <div class="conv-messages" id="convMessages">
              <?php if ($activeConversation && $activeMessages): ?>
                <?php foreach ($activeMessages as $msg): ?>
                  <div class="<?= (int)$msg['sender_id'] === $myId || $msg['sender_name'] === $user['name'] ? 'msg msg-self' : 'msg msg-other' ?>" data-msgid="<?= (int)$msg['id'] ?>">
                    <?= person_avatar_html($msg['sender_name'], $msg['sender_avatar'] ?? '', 'avatar avatar-xs') ?>
                    <div class="msg-bubble">
                      <?php if ($msg['attachment_type'] === 'image' && $msg['attachment_path']): ?>
                        <a href="chat-attachment.php?id=<?= (int)$msg['id'] ?>" target="_blank" class="msg-attach-img">
                          <img src="chat-attachment.php?id=<?= (int)$msg['id'] ?>" alt="<?= e($msg['attachment_name']) ?>" loading="lazy">
                        </a>
                      <?php elseif ($msg['attachment_type'] === 'file' && $msg['attachment_path']): ?>
                        <a href="chat-attachment.php?id=<?= (int)$msg['id'] ?>" target="_blank" class="msg-attach-file" download>
                          <span class="attach-ic"><?= $ICON_FILE_RAW ?></span>
                          <span><?= e($msg['attachment_name'] ?: 'Documento') ?></span>
                        </a>
                      <?php endif; ?>
                      <?php if ($msg['body'] !== ''): ?><p><?= e($msg['body']) ?></p><?php endif; ?>
                      <small>
                        <span><?= fecha($msg['created_at'], 'd M H:i') ?></span>
                        <?php if ((int)$msg['sender_id'] === $myId): ?><span class="msg-tick"><i data-lucide="check-check" style="width:13px;height:13px"></i></span><?php endif; ?>
                      </small>
                    </div>
                  </div>
                <?php endforeach; ?>
              <?php else: ?>
                <div class="msg msg-other msg-empty-placeholder" style="margin:16px">
                  <div class="msg-bubble">
                    <p>Sin mensajes todavía. Inicia la conversación con un miembro de tu empresa.</p>
                  </div>
                </div>
              <?php endif; ?>
            </div>
            <?php
            // Último id de mensaje conocido (para polling incremental)
            $lastMsgId = 0;
            if ($activeMessages) {
                $lastMsgId = (int)end($activeMessages)['id'];
            }
            ?>
            <div class="conv-input">
              <?php if ($activeConversation && $activeConversation['status'] === 'activa'): ?>
                <form class="conversation-chat-form" style="display:flex;flex-direction:column;gap:8px;width:100%">
                  <?= csrf_field() ?>
                  <input type="hidden" name="conversation_id" value="<?= (int)$activeConversation['id'] ?>">
                  <div id="chatPreview" style="display:none;gap:8px;padding:8px 10px;background:#f8fafc;border-radius:10px;align-items:center;max-width:420px">
                    <span id="chatPreviewIcon" style="color:var(--primary)"></span>
                    <span id="chatPreviewName" style="font-size:13px;color:#334155;flex:1;min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap"></span>
                    <button type="button" id="chatPreviewClear" style="border:none;background:none;color:#64748b;cursor:pointer" title="Quitar adjunto"><i data-lucide="x" style="width:16px;height:16px"></i></button>
                  </div>
                  <div style="display:flex;align-items:center;gap:10px;width:100%">
                    <label class="chat-attach-btn" title="Adjuntar archivo" style="cursor:pointer">
                      <?= $ICON_PAPERCLIP_RAW ?>
                      <input type="file" name="attachment" id="chatAttachment" accept=".png,.jpg,.jpeg,.gif,.webp,.pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.txt,.csv,.zip" style="display:none">
                    </label>
                    <textarea name="body" rows="1" placeholder="<?= $activeContext ? 'Escribe sobre esta '.e(mb_strtolower($activeContext['kind'])).'...' : 'Escribe un mensaje...' ?>" style="flex:1;resize:none" autocomplete="off"></textarea>
                    <button type="submit" class="chat-send-btn" title="Enviar" style="cursor:pointer"><?= $ICON_SEND_RAW ?></button>
                  </div>
                </form>
              <?php else: ?>
                <div style="display:flex;align-items:center;gap:10px;width:100%">
                  <input type="text" placeholder="<?= $activeConversation ? ($activeConversation['status'] === 'pendiente' ? 'Esperando aprobación...' : 'Conversación no activa') : 'Escribe un mensaje...' ?>" disabled>
                  <button class="btn btn-primary btn-small" style="width:auto" disabled>Enviar</button>
                </div>
              <?php endif; ?>
            </div>
          </div>
        </div>
      </div>

      <!-- Modal nueva conversación -->
      <div class="modal-overlay" id="newConvModal">
        <div class="modal">
          <div class="modal-header">
            <h2>Nueva conversación</h2>
            <button class="modal-close" onclick="closeModal('newConvModal')"><i data-lucide="x"></i></button>
          </div>
          <div class="modal-body">
            <p style="color:#64748b;font-size:13px;margin-bottom:16px">Selecciona el contacto con quien quieres conversar.</p>
            <?php if ($contacts): ?>
              <div style="display:flex;flex-direction:column;gap:6px">
                <?php foreach ($contacts as $contact): ?>
                  <?php if ($contact['mode'] === 'reason'): ?>
                    <a href="#" onclick="openReasonModal(<?= (int)$contact['id'] ?>,'<?= e(addslashes($contact['name'])) ?>');closeModal('newConvModal');return false" style="display:flex;align-items:center;gap:12px;padding:11px 14px;border:1px solid #e2e8f0;border-radius:11px;transition:.18s">
                      <?= person_avatar_html($contact['name'], $contact['avatar'] ?? '', 'avatar avatar-sm') ?>
                      <span>
                        <strong style="display:block;font-size:13px"><?= e($contact['name']) ?></strong>
                        <small style="color:#d97706">Requiere indicar el motivo</small>
                      </span>
                    </a>
                  <?php else: ?>
                    <a href="<?= e(conv_open_href($contact['id'])) ?>" style="display:flex;align-items:center;gap:12px;padding:11px 14px;border:1px solid #e2e8f0;border-radius:11px;transition:.18s">
                      <?= person_avatar_html($contact['name'], $contact['avatar'] ?? '', 'avatar avatar-sm') ?>
                      <span>
                        <strong style="display:block;font-size:13px"><?= e($contact['name']) ?></strong>
                        <small style="color:#94a3b8"><?= e($contact['email']) ?></small>
                      </span>
                    </a>
                  <?php endif; ?>
                <?php endforeach; ?>
              </div>
            <?php else: ?>
              <p style="color:#94a3b8;font-size:13px">No hay contactos disponibles.</p>
            <?php endif; ?>
          </div>
        </div>
      </div>

      <!-- Modal: solicitud con motivo (encargado de otra área) -->
      <div class="modal-overlay" id="reasonModal">
        <div class="modal">
          <div class="modal-header">
            <h2>Solicitud de conversación</h2>
            <button class="modal-close" onclick="closeModal('reasonModal')"><i data-lucide="x"></i></button>
          </div>
          <div class="modal-body">
            <form method="post" action="actions/conversations.php">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="open">
              <input type="hidden" name="user_id" id="reasonUserId" value="">
              <input type="hidden" name="task_id" id="reasonTaskId" value="">
              <input type="hidden" name="return_to" value="conversations.php">
              <p style="color:#64748b;font-size:13px;margin:0 0 8px">Para hablar con <strong id="reasonUserName">...</strong> (encargado de otra área), indica el motivo:</p>
              <textarea name="reason" id="reasonText" rows="3" style="width:100%;padding:10px;border:1px solid #e2e8f0;border-radius:10px;font-size:13px" required></textarea>
              <div style="display:flex;justify-content:flex-end;gap:8px;margin-top:14px">
                <button type="button" class="btn btn-secondary btn-small" style="width:auto" onclick="closeModal('reasonModal')">Cancelar</button>
                <button class="btn btn-primary btn-small" style="width:auto">Enviar solicitud</button>
              </div>
            </form>
          </div>
        </div>
      </div>

      <script>
        function openReasonModal(userId, userName, taskId) {
          document.getElementById('reasonUserId').value = userId;
          document.getElementById('reasonTaskId').value = taskId ? taskId : '';
          document.getElementById('reasonUserName').innerText = userName;
          openModal('reasonModal');
        }

        // --- Conversación en tiempo real (AJAX) ---
        (function () {
          var BASE = 'actions/ajax_messages.php';
          var csrf = document.querySelector('input[name="csrf_token"]') && document.querySelector('input[name="csrf_token"]').value;
          var csrfField = document.querySelector('.conversation-chat-form') ? document.querySelector('.conversation-chat-form input[name="csrf_token"]').value : '';
          var activeConv = <?= (int)$activeConvId ?>;
          var lastMsgId = <?= (int)$lastMsgId ?>;
          var msgList = document.getElementById('convMessages');
          var CHAT_FORM = document.querySelector('.conversation-chat-form');
          var curUser = '<?= e($user['name']) ?>';
          var ICON_FILE = <?= json_encode($ICON_FILE_RAW) ?>;
          var ICON_CHECK = <?= json_encode($ICON_CHECK_RAW) ?>;

          function scrollToBottom() {
            if (msgList && document.querySelector('.conversation-main')) {
              document.querySelector('.conversation-main').scrollTop = 999999;
              msgList.scrollTop = msgList.scrollHeight;
            }
          }

          function fmtTime(t) {
            var d = new Date(t.replace(' ', 'T'));
            var hh = String(d.getHours()).padStart(2, '0');
            var mm = String(d.getMinutes()).padStart(2, '0');
            return d.getDate() + ' ' + ['ene','feb','mar','abr','may','jun','jul','ago','sep','oct','nov','dic'][d.getMonth()] + ' ' + hh + ':' + mm;
          }

          function initials(name) {
            if (!name) return '?';
            return name.trim().split(/\s+/).map(function (p) { return p[0]; }).slice(0, 2).join('').toUpperCase();
          }

          // Añade un mensaje al final del hilo (y recorre scroll)
          function esc(s) {
            return (s == null ? '' : String(s)).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
          }
          function appendMessage(m, prependEmptyGuard) {
            if (!msgList) return;
            var empty = msgList.querySelector('.msg-empty-placeholder');
            if (empty) empty.remove();
            var el = document.createElement('div');
            el.className = (m.mine || m.sender_name === curUser) ? 'msg msg-self' : 'msg msg-other';
            el.setAttribute('data-msgid', m.id);
            var bubble = '<div class="msg-bubble">';
            if (m.attachment_type === 'image' && m.has_attachment) {
              bubble += '<a href="chat-attachment.php?id=' + Number(m.id) + '" target="_blank" class="msg-attach-img"><img src="chat-attachment.php?id=' + Number(m.id) + '" alt="' + esc(m.attachment_name || 'Imagen') + '" loading="lazy"></a>';
            } else if (m.attachment_type === 'file' && m.has_attachment) {
              bubble += '<a href="chat-attachment.php?id=' + Number(m.id) + '" target="_blank" class="msg-attach-file" download><span class="attach-ic">' + ICON_FILE + '</span><span>' + esc(m.attachment_name || 'Documento') + '</span></a>';
            }
            if (m.body) bubble += '<p>' + esc(m.body) + '</p>';
            bubble += '<small><span>' + fmtTime(m.created_at) + '</span>';
            if (m.mine || m.sender_name === curUser) bubble += '<span class="msg-tick">' + ICON_CHECK + '</span>';
            bubble += '</small></div>';
            var safeAvatar = /^uploads\/report-images\/avatar\/[a-f0-9]{32}\.(?:jpg|png|webp)$/.test(m.sender_avatar || '') ? m.sender_avatar : '';
            el.innerHTML = '<span class="avatar avatar-xs">' + (safeAvatar ? '<img src="' + esc(safeAvatar) + '" alt="" loading="lazy">' : esc(initials(m.sender_name))) + '</span>' + bubble;
            msgList.appendChild(el);
            scrollToBottom();
          }

          // Enviar mensaje vía AJAX (texto + adjunto opcional)
          var fileInput = document.getElementById('chatAttachment');
          var previewBox = document.getElementById('chatPreview');
          var previewName = document.getElementById('chatPreviewName');
          var previewIcon = document.getElementById('chatPreviewIcon');
          var previewClear = document.getElementById('chatPreviewClear');
          var textArea = CHAT_FORM ? CHAT_FORM.querySelector('textarea[name="body"]') : null;
          var IS_IMG = /\.(png|jpe?g|gif|webp)$/i;

          function updatePreview() {
            if (!fileInput || !fileInput.files.length) { if (previewBox) previewBox.style.display = 'none'; return; }
            var f = fileInput.files[0];
            if (previewName) previewName.textContent = f.name;
            if (previewIcon) previewIcon.innerHTML = IS_IMG.test(f.name) ? '<i data-lucide="image" style="width:18px;height:18px"></i>' : ICON_FILE;
            if (previewBox) { previewBox.style.display = 'flex'; }
            if (window.lucide) window.lucide.createIcons();
          }
          if (fileInput) fileInput.addEventListener('change', updatePreview);
          if (previewClear) {
            previewClear.addEventListener('click', function () {
              fileInput.value = '';
              updatePreview();
            });
          }

          if (CHAT_FORM) {
            CHAT_FORM.addEventListener('submit', function (e) {
              e.preventDefault();
              var body = textArea ? textArea.value.trim() : '';
              var hasFile = fileInput && fileInput.files.length;
              if (!body && !hasFile) return;
              var fdata = new FormData();
              fdata.append('conversation_id', activeConv);
              fdata.append('body', body);
              fdata.append('csrf_token', csrfField);
              if (hasFile) { fdata.append('attachment', fileInput.files[0]); }
              var btn = CHAT_FORM.querySelector('button[type="submit"]');
              var old = btn.innerHTML;
              btn.disabled = true;
              fetch(BASE, { method: 'POST', body: fdata })
                .then(function (r) { return r.json(); })
                .then(function (res) {
                  btn.disabled = false; btn.innerHTML = old;
                  if (res.ok && res.message) {
                    if (textArea) textArea.value = '';
                    if (fileInput) fileInput.value = '';
                    if (previewBox) previewBox.style.display = 'none';
                    appendMessage(res.message);
                    if (res.message.id > lastMsgId) lastMsgId = res.message.id;
                    refreshList();
                  } else if (res.code === 'not_active') {
                    alert(window.pmTranslate(res.message || 'La conversación ya no está activa.'));
                    location.reload();
                  } else {
                    alert(window.pmTranslate(res.message || 'No se pudo enviar el mensaje.'));
                  }
                })
                .catch(function () {
                  btn.disabled = false; btn.innerHTML = old;
                  alert(window.pmTranslate('Error de red. Intenta de nuevo.'));
                });
            });
          }

          // Refrescar el sidebar (últimos mensajes y estado)
          function renderList(convs) {
            var sidebarItems = document.querySelector('.conversations-sidebar');
            if (!sidebarItems) return;
            convs.forEach(function (c) {
              var link = sidebarItems.querySelector('a[data-conv="' + c.id + '"]');
              if (!link) return;
              var p = link.querySelector('.conv-last');
              if (p) {
                var txt = c.last_sender ? c.last_sender + ': ' : '';
                if (c.last_attachment_type === 'image') txt += '🖼 Imagen';
                else if (c.last_attachment_type === 'file') txt += '📄 Documento';
                else txt += (c.last_message || 'Sin mensajes');
                p.textContent = txt;
              }
            });
          }

          // Refresh de solicitudes pendientes (banner)
          function renderPending(pending) {
            var box = document.getElementById('pendingRequestsBox');
            if (!box) return;
            var list = box.querySelector('.pending-list');
            if (!pending.length) { box.style.display = 'none'; return; }
            box.style.display = 'block';
            list.innerHTML = '';
            pending.forEach(function (p) {
              var r = document.createElement('div');
              r.style.cssText = 'display:flex;align-items:center;justify-content:space-between;gap:12px;padding:10px 0;border-top:1px solid #f1f5f9';
              var info = document.createElement('div');
              info.style.flex = '1';
              var strong = document.createElement('strong');
              strong.textContent = p.requester_name;
              var small = document.createElement('small');
              small.style.cssText = 'display:block;color:#64748b';
              small.textContent = 'Motivo: ' + p.request_reason;
              info.appendChild(strong); info.appendChild(small);
              r.appendChild(info);
              var ab = document.createElement('div');
              ab.style.cssText = 'display:flex;gap:8px';
              var ap = document.createElement('button');
              ap.className = 'btn btn-success btn-small'; ap.style.width = 'auto';
              ap.textContent = 'Aprobar';
              var rj = document.createElement('button');
              rj.className = 'btn btn-danger btn-small'; rj.style.width = 'auto';
              rj.textContent = 'Rechazar';
              [ap, rj].forEach(function (b) {
                b.addEventListener('click', function () {
                  var fd = new FormData();
                  fd.append('action', b === ap ? 'approve' : 'reject');
                  fd.append('conversation_id', p.id);
                  fd.append('csrf_token', csrf);
                  fetch('actions/conversations.php', { method: 'POST', body: fd })
                    .then(function () { refreshList(); })
                    .catch(function () {});
                });
              });
              ab.appendChild(ap); ab.appendChild(rj);
              r.appendChild(ab);
              list.appendChild(r);
            });
          }

          var pollRequest = null;
          function refreshList() {
            if (pollRequest || document.visibilityState !== 'visible' || !document.getElementById('convMessages')) return;
            pollRequest = new AbortController();
            var currentPoll = pollRequest;
            fetch(BASE + '?action=poll&conv_id=' + activeConv + '&after_id=' + lastMsgId, {signal: currentPoll.signal, credentials: 'same-origin'})
              .then(function (r) { return r.json(); })
              .then(function (res) {
                if (!res.ok) return;
                // Mensajes nuevos en la conversación activa
                if (res.messages && res.messages.length) {
                  res.messages.forEach(function (m) {
                    if (m.id > lastMsgId) { appendMessage(m); if (m.id > lastMsgId) lastMsgId = m.id; }
                  });
                }
                if (res.conversations) renderList(res.conversations);
                if (res.pending) renderPending(res.pending);
              })
              .catch(function () {})
              .finally(function () { if (pollRequest === currentPoll) pollRequest = null; });
          }

          // Do not overlap requests; refresh promptly when the tab becomes visible.
          var pollTimer = setInterval(refreshList, 6000);
          document.addEventListener('visibilitychange', refreshList);
          window.addEventListener('load', scrollToBottom);

          // Limpieza cuando se navega a otra sección (SPA) o se recarga la página:
          // usa un closure propio y un listener único para evitar duplicaciones de timers.
          var myTimer = pollTimer;
          window.__convCleanup = function () {
            if (myTimer) { clearInterval(myTimer); myTimer = null; }
            if (pollRequest) { pollRequest.abort(); pollRequest = null; }
            document.removeEventListener('visibilitychange', refreshList);
          };
          if (!window.__convCleanupBound) {
            window.__convCleanupBound = true;
            document.addEventListener('spa:beforeNavigate', function () {
              if (window.__convCleanup) { window.__convCleanup(); }
            });
            window.addEventListener('beforeunload', function () {
              if (window.__convCleanup) { window.__convCleanup(); }
            });
          }
        })();
      </script>
<?php require_once __DIR__ . '/partials/footer.php'; ?>
