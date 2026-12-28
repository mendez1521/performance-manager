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

        // Send one notice per burst from the same sender to limit email volume.
        $previous = Database::row('SELECT sender_id, (created_at >= NOW() - INTERVAL 15 MINUTE) AS recent FROM messages WHERE conversation_id=? ORDER BY id DESC LIMIT 1', [$conversationId]);
        Database::execute(
            "INSERT INTO messages (conversation_id, sender_id, body) VALUES (?,?,?)",
            [$conversationId, $user['id'], $body]
        );
        try {
            if (!$previous || (int)$previous['sender_id'] !== (int)$user['id'] || !(int)$previous['recent']) {
                $recipients = Database::query('SELECT u.id FROM conversation_participants p JOIN users u ON u.id=p.user_id WHERE p.conversation_id=? AND u.company_id=? AND u.is_active=1 AND u.id<>?',
                    [$conversationId, $companyId, $user['id']]);
                foreach ($recipients as $recipient) {
                    create_notification((int)$recipient['id'], 'New conversation message',
                        'A new message was posted in your conversation. Open the conversation to read and reply.',
                        'message-square', 'conversations.php?conv=' . $conversationId);
                }
            }
        } catch (Throwable $error) { error_log('Conversation notification failed.'); }

        redirect('conversations.php?conv=' . $conversationId);
    } catch (Exception $e) {
        set_flash('error', 'No se pudo enviar el mensaje.');
        redirect('conversations.php?conv=' . $conversationId);
    }
}

redirect('conversations.php');
