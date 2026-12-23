<?php
require_once __DIR__ . '/../includes/boot.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    set_flash('success', 'Tu mensaje fue enviado. Nos pondremos en contacto pronto.');
} else {
    set_flash('error', 'Método no válido.');
}

redirect('contact.php');
