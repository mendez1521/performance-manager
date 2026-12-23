<?php
/**
 * Footer público de landing/marketing.
 */
?>
  <footer class="footer">
    <div class="footer-main">
      <div>
        <a class="brand" href="index.php"><span class="brand-mark">P</span><span>Performance<span>Manager</span></span></a>
        <p>Gestión inteligente del desempeño para equipos que quieren crecer.</p>
      </div>
      <div class="footer-links"><a href="index.php#caracteristicas">Características</a><a href="solicitar-informacion.php">Solicitar información</a><a href="solicitar-informacion.php#faq">Preguntas frecuentes</a><a href="noticias.php">Noticias</a><a href="contact.php">Contacto</a><a href="login.php">Iniciar sesión</a></div>
    </div>
    <div class="footer-bottom"><span>© <?= date('Y') ?> <?= e(APP_NAME) ?></span><span>Hecho para equipos modernos.</span></div>
  </footer>
  <script src="js/lucide.min.js"></script>
  <script src="js/app.js?v=<?= substr(file_exists(__DIR__ . '/../js/app.js') ? md5_file(__DIR__ . '/../js/app.js') : '1', 0, 12) ?>"></script>
</body>
</html>
