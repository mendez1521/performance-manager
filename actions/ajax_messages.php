<?php
/**
 * Endpoint AJAX para conversaciones en tiempo real.
 *  - POST action=send: envía un mensaje y devuelve el mensaje creado (JSON).
 *  - GET  action=poll: devuelve mensajes nuevos, estado de la conversación
 *        y lista de conversaciones/últimos mensajes (para refrescar el sidebar).
 * Todas las respuestas son JSON.
 */
require_once __DIR__ . '/../includes/boot.php';
require_login();
require_permission('conversaciones.ver');

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private');

$user = $GLOBALS['current_user'];
$companyId = current_company_id();
$myId = (int)$user['id'];

function json_out($data) {
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function json_error($msg, $code = 'error') {
    json_out(['ok' => false, 'code' => $code, 'message' => $msg]);
}

$method = $_SERVER['REQUEST_METHOD'];
// Polling only reads data. Releasing the session lock lets the same person
// navigate or submit work while a conversation refresh is still running.
if ($method === 'GET') session_write_close();

// ---------------------------------------------------------------------
// POST: enviar mensaje
// ---------------------------------------------------------------------
if ($method === 'POST') {
    require_csrf();
    $conversationId = (int)($_POST['conversation_id'] ?? 0);
    $body           = trim($_POST['body'] ?? '');

    // Adjunto (imagen o documento), opcional
    $attachmentType = null;
    $attachmentPath = null;
    $attachmentName = null;
    if (!empty($_FILES['attachment']) && ($_FILES['attachment']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
        $up = save_chat_upload('attachment');
        if (!$up['ok']) json_error($up['error']);
        $attachmentType = ($up['type'] === 'image') ? 'image' : 'file';
        $attachmentPath = $up['path'];
        $attachmentName = $up['name'];
    }

    if ($conversationId <= 0 || ($body === '' && !$attachmentPath)) {
        if ($attachmentPath) { @unlink(__DIR__ . '/../uploads/' . $attachmentPath); }
        json_error('El mensaje no puede estar vacío.');
    }

    try {
        $conversation = Database::row(
            "SELECT c.id, c.status FROM conversations c WHERE c.id = ? AND c.company_id = ?",
            [$conversationId, $companyId]
        );
        if (!$conversation) { if ($attachmentPath) { @unlink(__DIR__ . '/../uploads/' . $attachmentPath); } json_error('La conversación no existe.'); }

        if ($conversation['status'] !== 'activa') {
            if ($attachmentPath) { @unlink(__DIR__ . '/../uploads/' . $attachmentPath); }
            json_error('La conversación no está activa.', 'not_active');
        }

        $participant = Database::row(
            'SELECT 1 FROM conversation_participants WHERE conversation_id = ? AND user_id = ?',
            [$conversationId, $myId]
        );
        if (!$participant) { if ($attachmentPath) { @unlink(__DIR__ . '/../uploads/' . $attachmentPath); } json_error('No formas parte de esta conversación.'); }

        $msgId = Database::execute(
            'INSERT INTO messages (conversation_id, sender_id, body, attachment_type, attachment_path, attachment_name) VALUES (?,?,?,?,?,?)',
            [$conversationId, $myId, $body, $attachmentType, $attachmentPath, $attachmentName]
        );
        json_out([
            'ok'   => true,
            'message' => [
                'id'               => (int)$msgId,
                'conversation_id'  => (int)$conversationId,
                'sender_id'        => $myId,
                'sender_name'      => $user['name'],
                'sender_avatar'    => report_image_url($user['avatar'] ?? '', 'avatar'),
                'body'             => $body,
                'attachment_type'  => $attachmentType,
                'has_attachment'   => !empty($attachmentPath),
                'attachment_name'  => $attachmentName,
                'created_at'       => date('Y-m-d H:i:s'),
                'mine'             => true,
            ],
        ]);
    } catch (Exception $e) {
        if ($attachmentPath) { @unlink(__DIR__ . '/../uploads/' . $attachmentPath); }
        json_error('No se pudo enviar el mensaje.');
    }
}

// ---------------------------------------------------------------------
// GET: polling de mensajes / estado / lista
// ---------------------------------------------------------------------
if ($method === 'GET') {
    $convId   = (int)($_GET['conv_id'] ?? 0);
    $afterId  = (int)($_GET['after_id'] ?? 0);

    $result = ['ok' => true, 'conv_id' => $convId];

    // 1) Mensajes de la conversación activa (si el usuario es participante)
    $result['messages'] = [];
    if ($convId > 0) {
        $convParticipant = Database::row(
            'SELECT c.status FROM conversations c
             JOIN conversation_participants cp ON cp.conversation_id = c.id AND cp.user_id = ?
             WHERE c.id = ? AND c.company_id = ?',
            [$myId, $convId, $companyId]
        );
        if ($convParticipant) {
            $result['conv_status'] = $convParticipant['status'];
            $result['messages'] = Database::query(
                "SELECT m.id, m.sender_id, m.body, m.attachment_type, (m.attachment_path IS NOT NULL AND LENGTH(m.attachment_path)>0) AS has_attachment, m.attachment_name, m.created_at, u.name AS sender_name, u.avatar AS sender_avatar
                 FROM messages m LEFT JOIN users u ON u.id = m.sender_id
                 WHERE m.conversation_id = ? AND m.id > ?
                 ORDER BY m.id ASC",
                [$convId, $afterId]
            );
            foreach ($result['messages'] as &$m) {
                $m['id'] = (int)$m['id'];
                $m['has_attachment'] = (bool)$m['has_attachment'];
                $m['sender_id'] = (int)$m['sender_id'];
                $m['mine'] = ((int)$m['sender_id'] === $myId);
                $m['sender_avatar'] = report_image_url($m['sender_avatar'] ?? '', 'avatar');
            }
            unset($m);
        }
    }

    // 2) Lista de conversaciones del usuario (documentos/último mensaje/estado)
    $result['conversations'] = Database::query(
        "SELECT c.id, c.title, c.status, c.requester_id, c.request_reason,
                requester.name AS requester_name,
                (SELECT u.name FROM messages m JOIN users u ON u.id = m.sender_id
                 WHERE m.conversation_id = c.id ORDER BY m.id DESC LIMIT 1) AS last_sender,
                (SELECT m.attachment_type FROM messages m WHERE m.conversation_id = c.id ORDER BY m.id DESC LIMIT 1) AS last_attachment_type,
                (SELECT body FROM messages m WHERE m.conversation_id = c.id ORDER BY m.id DESC LIMIT 1) AS last_message
         FROM conversations c
         JOIN conversation_participants cp ON cp.conversation_id = c.id AND cp.user_id = ?
         LEFT JOIN users requester ON requester.id = c.requester_id
         WHERE c.company_id = ?
         ORDER BY c.status = 'pendiente' DESC, COALESCE((SELECT MAX(created_at) FROM messages m WHERE m.conversation_id = c.id), c.created_at) DESC",
        [$myId, $companyId]
    );
    foreach ($result['conversations'] as &$c) {
        $c['id'] = (int)$c['id'];
        $c['requester_id'] = (int)$c['requester_id'];
    }
    unset($c);

    // 3) Solicitudes pendientes para el banner
    $result['pending'] = [];
    foreach ($result['conversations'] as $c) {
        if ($c['status'] === 'pendiente' && (int)$c['requester_id'] !== $myId) {
            $result['pending'][] = [
                'id'             => $c['id'],
                'requester_name' => $c['requester_name'] ?? 'Alguien',
                'request_reason' => $c['request_reason'] ?? '—',
            ];
        }
    }

    json_out($result);
}

json_error('Método no permitido.');
