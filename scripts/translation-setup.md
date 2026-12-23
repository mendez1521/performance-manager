# Traducción privada del texto de trabajo

La preferencia de cada cuenta usa la tabla settings existente. La interfaz y los ejemplos funcionan sin Python. Para traducir el contenido marcado con data-work-text, PHP inicia el proceso scripts/translate_work.py por lotes, con un máximo de 24 textos y 8000 bytes por solicitud. Se omiten campos de edición, contenido protegido, enlaces y correos. Si el motor falla se conserva el original.

## Instalación en otro servidor

1. Verificar que el alojamiento permite ejecutar procesos con proc_open y dispone de Python, memoria y CPU suficientes. Probar con varias sesiones simultáneas antes de habilitarlo en producción.
2. Crear una carpeta privada fuera de la raíz pública. Configurar PM_TRANSLATION_HOME en PHP con su ruta absoluta. Por defecto se busca .pm-translation en el directorio personal del proceso de PHP.
3. Dentro de esa carpeta ejecutar `python -m venv venv`. Activar el entorno e instalar `python -m pip install ctranslate2==4.9.3 lingua-language-detector==2.2.0 sacremoses==0.2.0 sentencepiece==0.2.3 subword-nmt==0.3.8`. En Windows local se probó Python 3.14. Usar un entorno nuevo en Linux.
4. Copiar las cuatro carpetas de modelos del entorno local o extraer los paquetes de Argos Translate de https://argos-net.com/v1/ conservando la carpeta interior y los archivos de atribución. Revisar las licencias para el uso previsto.

| Carpeta | Paquete |
|---|---|
| enes | translate-en_es-1_0.argosmodel |
| esen | translate-es_en-1_9.argosmodel |
| enfr | translate-en_fr-1_9.argosmodel |
| fren | translate-fr_en-1_9.argosmodel |

5. Dar acceso de lectura y ejecución al usuario de PHP. Verificar que el archivo scripts/translate_work.py está instalado y que la configuración del servidor impide su descarga directa. Probar un título en cada idioma. Español y francés se traducen pasando por inglés.

La detección puede ser ambigua en textos cortos. Si la traducción cambia las cifras se muestra el original. Las traducciones se reutilizan en memoria durante la navegación de la página. Las solicitudes nuevas cargan los modelos otra vez.
