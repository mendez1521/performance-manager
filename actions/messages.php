<?php
/**
 * Envía un mensaje en una conversación (POST desde conversations.php).
 * Valida que el usuario sea participante y que la conversación pertenezca
 * a la misma empresa antes de insertar el mensaje.
 */
require_once __DIR__ . '/../includes/boot.php';
require_login();
require_permission('conversaciones.enviar', 'conversations.php');

$user = $GLOBALS['current_user'];
$companyId = current_company_id();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $conversationId = (int)($_POST['conversation_id'] ?? 0);
    $body           = trim($_POST['body'] ?? '');

    if ($conversationId <= 0 || $body === '') {
        set_flash('error', 'No se pudo enviar el mensaje. Verifica los datos.');
        redirect('conversations.php');
    }

    try {
        // La conversación debe pertenecer a la empresa y estar activa
        $conversation = Database::row(
            "SELECT c.id, c.status FROM conversations c
             WHERE c.id = ? AND c.company_id = ?",
            [$conversationId, $companyId]
        );
        if (!$conversation) {
            set_flash('error', 'La conversación no existe o no pertenece a tu empresa.');
            redirect('conversations.php');
        }
        if ($conversation['status'] !== 'activa') {
            set_flash('error', 'La conversación no está activa para enviar mensajes.');
            redirect('conversations.php?conv=' . $conversationId);
        }

        // El usuario debe ser participante de la conversación
        $participant = Database::row(
            "SELECT 1 FROM conversation_participants
             WHERE conversation_id = ? AND user_id = ?",
            [$conversationId, $user['id']]
        );
        if (!$participant) {
            set_flash('error', 'No formas parte de esta conversación.');
            redirect('conversations.php');
        }

        Database::execute(
            "INSERT INTO messages (conversation_id, sender_id, body) VALUES (?,?,?)",
            [$conversationId, $user['id'], $body]
        );

        redirect('conversations.php?conv=' . $conversationId);
    } catch (Exception $e) {
        set_flash('error', 'No se pudo enviar el mensaje.');
        redirect('conversations.php?conv=' . $conversationId);
    }
}

redirect('conversations.php');
