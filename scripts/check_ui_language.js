const fs = require('fs');
const vm = require('vm');
const source = fs.readFileSync('js/i18n.js', 'utf8');
const samples = [
  '4 de 6 secciones', 'Registradas', 'Subir entrega',
  'Entregar tarea', 'Entregar objetivo', 'Enviar entrega',
  'Sube el archivo que evidencia el trabajo terminado de esta tarea.',
  'Sube el archivo que evidencia el avance o cumplimiento de este objetivo.',
  'Archivo (PDF, Word, Excel, imagen o ZIP)',
  'No se pudo guardar el archivo en el servidor.',
  'Volver a entregar', '3 completados', '2 en riesgo',
  'Tareas (4)', 'Sin señales de mejora detectadas',
  'El empleado no tiene puntuaciones bajas ni comentarios pendientes. Mantener el buen ritmo e identificar nuevas metas de crecimiento.',
  'Entrega de la tarea "Prueba" recibida: "archivo.pdf" está pendiente de revisión.'
];
for (const language of ['en', 'fr']) {
  const context = {
    window: {APP_LOCALE: language, confirm: () => true, alert: () => {}},
    document: {readyState: 'loading', addEventListener: () => {}, documentElement: {}},
    MutationObserver: class {observe() {}}, console
  };
  vm.createContext(context);
  vm.runInContext(source, context);
  const untranslated = samples.filter(text => context.window.pmTranslate(text) === text);
  console.log(language, untranslated.length ? untranslated : 'all checked strings translated');
}
