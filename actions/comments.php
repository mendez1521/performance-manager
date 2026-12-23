<?php
/**
 * Publica un comentario en una noticia (POST desde noticia.php).
 * Funciona sin iniciar sesión: los visitantes solo indican su nombre.
 */
require_once __DIR__ . '/../includes/boot.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$_POST) {
        set_flash('error', 'Solicitud inválida.');
        redirect('noticias.php');
    }
    require_csrf();

    $newsId = (int)($_POST['news_id'] ?? 0);
    $news = Database::row("SELECT id FROM news WHERE id = ? AND status = 'published'", [$newsId]);
    if (!$news) {
        set_flash('error', 'La noticia no existe o no está publicada.');
        redirect('noticias.php');
    }
    $back = 'noticia.php?id=' . $newsId . '#comentarios';

    // Anti-spam: campo trampa que nunca se llena humanamente.
    if (trim((string)($_POST['website'] ?? '')) !== '') {
        set_flash('success', 'Comentario publicado. ¡Gracias por tu aporte!');
        redirect($back);
    }

    if (!rate_limit('comment', 6, 60)) {
        set_flash('error', 'Estás comentando demasiado rápido. Espera unos segundos.');
        redirect($back);
    }

    $content = trim(strip_tags((string)($_POST['content'] ?? '')));
    $content = mb_substr($content, 0, 1200);
    if ($content === '') {
        set_flash('error', 'Escribe tu comentario antes de publicarlo.');
        redirect($back);
    }

    $user = current_user();
    if ($user) {
        $userId    = (int)$user['id'];
        $guestName = null;
    } else {
        $guestName = trim(strip_tags((string)($_POST['guest_name'] ?? '')));
        $guestName = mb_substr($guestName, 0, 120);
        if ($guestName === '') {
            set_flash('error', 'Escribe tu nombre para publicar el comentario.');
            redirect($back);
        }
        $userId = null;
    }

    Database::execute(
        'INSERT INTO comments (news_id, user_id, guest_name, content, status) VALUES (?, ?, ?, ?, ?)',
        [$newsId, $userId, $guestName, $content, 'approved']
    );
    set_flash('success', 'Comentario publicado. ¡Gracias por tu aporte!');
    redirect($back);
}

redirect('noticias.php');