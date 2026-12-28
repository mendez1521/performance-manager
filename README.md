# Performance Manager

Aplicación web multiempresa en PHP y MariaDB/MySQL para gestionar tareas, objetivos, entregas y evaluaciones.

## Desarrollo local con XAMPP

1. Clona el repositorio en htdocs/performance-manager. Inicia Apache y MariaDB. Usa PHP 8.2 con PDO MySQL y habilita mod_rewrite y las reglas .htaccess.
2. Copia config/config.example.php como config/config.php. Ajusta DB_HOST, DB_PORT, DB_USER, DB_PASS, DB_NAME y APP_URL en tu copia. Usa una base de desarrollo independiente y una cuenta local con permisos para inicializarla.
3. Solo para una base nueva y vacía, activa APP_DEBUG en la copia local y ejecuta desde la raíz en PowerShell:
   
       C:\xampp\php\php.exe install.php

   El instalador carga database/schema.sql y genera cuentas de demostración. Revisa el resultado, devuelve APP_DEBUG a false y cambia las claves de demostración. No lo ejecutes en producción ni sobre una base existente.
4. Abre http://localhost/performance-manager/login.php. Para actualizar una base existente, revisa las migraciones pendientes con el equipo antes de aplicarlas. El inicio de sesión requiere auth_attempt_windows, incluida en database/migrations/2026-12-21-auth-attempts.sql.
5. Para probar los límites de acceso en desarrollo ejecuta C:\xampp\php\php.exe scripts/test_auth_attempts.php.

## Colaboración

- Usa una rama por cambio y solicita revisión mediante un pull request a main.
- Revisa git status y git diff --cached antes de confirmar. Evita agregar archivos ignorados con -f.
- Mantén fuera del repositorio credenciales, documentos de usuarios, copias de la base de datos y paquetes de publicación. Comparte cambios de esquema mediante migraciones.
- Conserva las reglas .htaccess de uploads. El asistente local es opcional y se excluye del repositorio.
- Publica en cPanel mediante un paquete de despliegue separado. Conserva la configuración y los archivos del servidor. No subas la carpeta .git.

## Recuperación de contraseña

Los enlaces nuevos se guardan como hashes. Después de desplegar esta versión,
aplica `database/migrations/2026-12-28-password-reset-token-hashes.sql` para
convertir los tokens antiguos sin invalidar sus enlaces. La aplicación acepta
temporalmente ambos formatos. La extensión PHP fileinfo es necesaria para
validar las subidas de archivos.

## Notificaciones por correo

Los avisos generados por los eventos existentes se muestran en la aplicación y
se envían al correo de la cuenta de forma predeterminada. Cada usuario puede
activar o desactivar cada canal en **Notificaciones → Mis preferencias**.
Los recordatorios conservan su propia preferencia.

Para habilitar el envío, instala las dependencias con `composer install --no-dev`
y configura `MAIL_FROM` con un remitente autorizado en `config/config.php`.
Para SMTP, configura `SMTP_HOST`, `SMTP_PORT`, `SMTP_SECURITY` (`tls` o `ssl`),
`SMTP_USERNAME` y `SMTP_PASSWORD`. El ejemplo admite las variables de entorno
`PM_SMTP_HOST`, `PM_SMTP_PORT`, `PM_SMTP_SECURITY`, `PM_SMTP_USERNAME` y
`PM_SMTP_PASSWORD`. Si el host SMTP queda vacío se utiliza `mail()` del servidor.
Mantén las credenciales fuera del repositorio y asegúrate de que estén disponibles
para el proceso de PHP del servidor web. Configura también `APP_URL` con la URL
pública para que los enlaces de los correos funcionen.

Comprueba la configuración sin enviar mensajes con
`php scripts/notification_mail_check.php`. Para enviar una prueba real a una
dirección autorizada, añade `--send-to=correo@dominio.com`. La aceptación del
transporte no garantiza que el mensaje llegue a la bandeja de entrada.
Los envíos se realizan durante la generación del aviso y no tienen reintentos
automáticos. Los avisos internos se conservan si falla el correo.

## Eventos de notificación

Los avisos nuevos se generan en inglés y usan el mismo título y cuerpo en la
aplicación y el correo. Los títulos escritos por usuarios se conservan tal cual.

- Las asignaciones de tareas, objetivos y entregables avisan al responsable.
- Las entregas avisan al revisor asignado o al supervisor correspondiente.
- Los perfiles completados o actualizados avisan al supervisor o jefe de área.
- Las evaluaciones y los planes avisan a sus participantes durante la revisión y el cierre.

Los avisos históricos conservan su texto original. Las preferencias de cada
usuario controlan los canales. Para verificar el enrutamiento sin enviar correos
reales, ejecuta `php scripts/test_work_notifications.php`.

## Despliegue en cPanel

La URL de producción indicada es `https://perfomances.steps-up.com`.
En el `config/config.php` privado del hosting, configura
`define('APP_URL', 'https://perfomances.steps-up.com');` o establece
`PM_APP_URL` en el entorno de PHP. Conserva las credenciales y los datos de
la base de datos del hosting. Instala las dependencias con `composer install --no-dev`
en la raíz del proyecto y configura SMTP de forma privada.

Tras respaldar la base de datos y revisar las migraciones pendientes, prueba
una asignación y una entrega con dos cuentas de prueba. Comprueba ambos canales.
