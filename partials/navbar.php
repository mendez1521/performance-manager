<?php
/**
 * Barra de navegación pública (landing / marketing).
 *
 * El menú colapsable agrupa los enlaces y los botones de acción para que en
 * móvil ninguno quede inaccesible. El botón lo controla js/app.js mediante la
 * clase `.open` y `aria-expanded`.
 */
?>
  <header class="navbar">
    <a class="brand" href="index.php">
      <span class="brand-mark">P</span>
      <span>Performance<span>Manager</span></span>
    </a>
      <div class="navbar-partner" aria-label="Una iniciativa de StepsUP Consulting LTD">
        <span>una iniciativa de</span>
        <img src="assets/img/stepsup-consulting.png" alt="StepsUP Consulting LTD" width="814" height="310">
      </div>

    <div class="nav-menu" id="nav-menu">
      <nav class="nav-links" aria-label="Navegación principal">
        <a href="index.php#caracteristicas">Características</a>
        <a href="index.php#como-funciona">Cómo funciona</a>
        <a href="noticias.php">Noticias</a>
        <a href="solicitar-informacion.php">Por qué elegirnos</a>
        <a href="index.php#equipo">Conócenos</a>
        <a href="contact.php">Contacto</a>
      </nav>
      <div class="nav-actions">
        <details class="quick-settings quick-language" id="quickLanguage">
          <summary title="Idioma" aria-label="Elegir idioma"><span data-current-language><?= e(strtoupper(app_locale())) ?></span></summary>
          <div class="quick-settings-panel quick-language-panel" role="group" aria-label="Idioma de la interfaz">
            <strong>Idioma</strong>
            <button type="button" data-language-choice="es" aria-pressed="<?= app_locale() === 'es' ? 'true' : 'false' ?>" translate="no">ES · Español</button>
            <button type="button" data-language-choice="en" aria-pressed="<?= app_locale() === 'en' ? 'true' : 'false' ?>" translate="no">EN · English</button>
            <button type="button" data-language-choice="fr" aria-pressed="<?= app_locale() === 'fr' ? 'true' : 'false' ?>" translate="no">FR · Français</button>
          </div>
        </details>
        <a class="login-link" href="login.php">Iniciar sesión</a>
        <a class="btn btn-primary btn-small" href="solicitar-informacion.php">Solicitar información</a>
      </div>
    </div>

    <button type="button" class="menu-toggle" aria-label="Abrir menú" aria-expanded="false" aria-controls="nav-menu">
      <span class="menu-bar" aria-hidden="true"></span>
      <span class="menu-bar" aria-hidden="true"></span>
      <span class="menu-bar" aria-hidden="true"></span>
    </button>
  </header>
