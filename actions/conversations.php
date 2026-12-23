<?php

require_once __DIR__ . '/../includes/boot.php';
require_login();
require_permission('conversaciones.enviar', 'conversations.php');

$user = $GLOBALS['current_user'];
$companyId = current_company_id();
$myId = (int)$user['id'];

/** Devuelve el user_id destino validando que pertenezca a la empresa. */
function conv_target($otherUserId) {
    $companyId = current_company_id();
    $other = Database::row('SELECT id, name FROM users WHERE id = ? AND company_id = ?', [$otherUserId, $companyId]);
    return $other;
}

/** Busca una conversación directa entre ambos con los filtros dados. */
function conv_find_direct($myId, $otherId, $context, $statuses) {
    $companyId = current_company_id();
    $sql = "SELECT c.id FROM conversations c
             JOIN conversation_participants p1 ON p1.conversation_id = c.id AND p1.user_id = ?
             JOIN conversation_participants p2 ON p2.conversation_id = c.id AND p2.user_id = ?
             WHERE c.company_id = ? AND c.type = 'direct' AND c.status IN ($statuses)
               AND (SELECT COUNT(*) FROM conversation_participants WHERE conversation_id = c.id) = 2";
    $params = [$myId, $otherId, $companyId];
    foreach (['task_id', 'deliverable_id', 'objective_id'] as $col) {
        $val = (int)($context[$col] ?? 0);
        if ($val > 0) {
            $sql .= " AND c.$col = ?";
            $params[] = $val;
        } else {
            $sql .= " AND c.$col IS NULL";
        }
    }
    $sql .= ' LIMIT 1';
    return Database::row($sql, $params);
}

/** Crea una nueva conversación directa (con participantes) y devuelve su id. */
function conv_create($myId, $otherId, $otherName, $status = 'activa', $context = [], $requesterId = null, $reason = null) {
    foreach (['task_id'=>'tasks','deliverable_id'=>'deliverables','objective_id'=>'objectives'] as $key=>$table) {
        if (!empty($context[$key])) require_scope((bool)scoped_resource($table,(int)$context[$key]));
    }
    $companyId = current_company_id();
    $myName = current_user()['name'];
    $convId = Database::execute(
        "INSERT INTO conversations (company_id, title, type, status, task_id, deliverable_id, objective_id, requester_id, request_reason)
         VALUES (?,?, 'direct', ?,?,?,?,?,?)",
        [$companyId,
         $myName . ' / ' . $otherName,
         $status,
         (int)($context['task_id'] ?? 0) ?: null,
         (int)($context['deliverable_id'] ?? 0) ?: null,
         (int)($context['objective_id'] ?? 0) ?: null,
         $requesterId ?: null,
         $reason ?: null]
    );
    Database::execute(
        'INSERT INTO conversation_participants (conversation_id, user_id) VALUES (?,?),(?,?)',
        [$convId, $myId, $convId, $otherId]
    );
    return (int)$convId;
}

/** Abre (o crea) una conversación DIRECTA activa y redirige a ella. */
function conv_open_active($myId, $otherId, $otherName, $context) {
    $existing = conv_find_direct($myId, $otherId, $context, "'activa'");
    if ($existing) {
        redirect('conversations.php?conv=' . (int)$existing['id']);
    }
    $convId = conv_create($myId, $otherId, $otherName, 'activa', $context);
    redirect('conversations.php?conv=' . $convId);
}

// ---------------------------------------------------------------
// GET: abrir conversación directa con un contacto libre (solo con CSRF)
// ---------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    if (!csrf_verify($_GET['csrf'] ?? '')) {
        set_flash('error', 'Sesión de seguridad no válida. Inténtalo de nuevo.');
        redirect('conversations.php');
    }
    $otherUserId = (int)($_GET['user_id'] ?? 0);
    $context = [
        'task_id'       => (int)($_GET['task_id'] ?? 0),
        'deliverable_id'=> (int)($_GET['deliverable_id'] ?? 0),
        'objective_id'  => (int)($_GET['objective_id'] ?? 0),
    ];

    if ($otherUserId <= 0 || $otherUserId === $myId) {
        set_flash('error', 'Selecciona un contacto válido.');
        redirect('conversations.php');
    }
    $other = conv_target($otherUserId);
    if (!$other) {
        set_flash('error', 'El contacto no pertenece a tu empresa.');
        redirect('conversations.php');
    }

    $mode = conversation_mode_with($otherUserId);
    if ($mode === 'blocked') {
        set_flash('error', 'Solo puedes conversar con tu superior y con compañeros de tu departamento. Para hablar con un encargado de otra área indica el motivo.');
        redirect('conversations.php');
    }
    if ($mode === 'reason') {
        set_flash('error', 'Para hablar con ' . $other['name'] . ' (encargado de otra área), indica el motivo en la solicitud.');
        redirect('conversations.php');
    }

    conv_open_active($myId, $otherUserId, $other['name'], $context);
}

// ---------------------------------------------------------------
// POST
// ---------------------------------------------------------------
require_csrf();
$action = $_POST['action'] ?? 'open';

if ($action === 'open') {
    $otherUserId = (int)($_POST['user_id'] ?? 0);
    $context = [
        'task_id'       => (int)($_POST['task_id'] ?? 0),
        'deliverable_id'=> (int)($_POST['deliverable_id'] ?? 0),
        'objective_id'  => (int)($_POST['objective_id'] ?? 0),
    ];
    $reason      = trim($_POST['reason'] ?? '');
    $returnTo    = in_array($_POST['return_to'] ?? 'conversations.php', ['conversations.php', 'tasks.php', 'mis-asignaciones.php'], true) ? $_POST['return_to'] : 'conversations.php';

    if ($otherUserId <= 0 || $otherUserId === $myId) {
        set_flash('error', 'Selecciona un contacto válido.');
        redirect('conversations.php');
    }
    $other = conv_target($otherUserId);
    if (!$other) {
        set_flash('error', 'El contacto no pertenece a tu empresa.');
        redirect('conversations.php');
    }

    $mode = conversation_mode_with($otherUserId);

    // Directa (sin motivo): compañeros / superior
    if ($mode === 'free') {
        conv_open_active($myId, $otherUserId, $other['name'], $context);
    }

    // Solicitud con motivo: encargado de otra área
    if ($mode === 'reason') {
        $targetTaskId = $context['task_id'];
        if ($reason === '') {
            set_flash('error', 'Indica el motivo por el que deseas hablar con ' . $other['name'] . '.');
            redirect($returnTo);
        }
        // Si ya hay una activa, se usa; si hay pendiente, se reenvía; lo demás crea una nueva.
        $existingActive = conv_find_direct($myId, $otherUserId, $context, "'activa'");
        if ($existingActive) {
            redirect('conversations.php?conv=' . (int)$existingActive['id']);
        }
        $existingPending = conv_find_direct($myId, $otherUserId, $context, "'pendiente'");
        if ($existingPending) {
            Database::execute("UPDATE conversations SET request_reason = ? WHERE id = ?", [$reason, $existingPending['id']]);
            set_flash('success', 'Solicitud enviada (motivo actualizado). Queda pendiente de aprobación.');
            redirect('conversations.php?conv=' . (int)$existingPending['id']);
        }
        $convId = conv_create($myId, $otherUserId, $other['name'], 'pendiente', $context, $myId, $reason);
        set_flash('success', 'Solicitud enviada a ' . $other['name'] . '. Queda pendiente de aprobación.');
        redirect('conversations.php?conv=' . $convId);
    }

    set_flash('error', 'No puedes iniciar conversación con esta persona.');
    redirect('conversations.php');
}

// Aprobar / rechazar una solicitud pendiente
if ($action === 'approve' || $action === 'reject') {
    $convId = (int)($_POST['conversation_id'] ?? 0);

    $conversation = Database::row(
        "SELECT * FROM conversations WHERE id = ? AND company_id = ? AND status = 'pendiente'",
        [$convId, $companyId]
    );
    if (!$conversation) {
        set_flash('error', 'Solicitud no encontrada o ya respondida.');
        redirect('conversations.php');
    }
    // Solo el destinatario (no el solicitante) puede responder
    if ((int)$conversation['requester_id'] === $myId) {
        set_flash('error', 'No puedes aprobar tu propia solicitud.');
        redirect('conversations.php');
    }
    $participant = Database::row(
        'SELECT 1 FROM conversation_participants WHERE conversation_id = ? AND user_id = ?',
        [$convId, $myId]
    );
    if (!$participant) {
        set_flash('error', 'No formas parte de esta conversación.');
        redirect('conversations.php');
    }

    $newStatus = $action === 'approve' ? 'activa' : 'rechazada';
    Database::execute("UPDATE conversations SET status = ? WHERE id = ?", [$newStatus, $convId]);
    audit('conversation.' . $action, '#' . $convId);
    set_flash('success', $action === 'approve'
        ? 'Solicitud aprobada. Ya pueden conversar.'
        : 'Solicitud rechazada.');
    redirect('conversations.php?conv=' . $convId);
}

redirect('conversations.php');
