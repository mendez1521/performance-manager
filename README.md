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
