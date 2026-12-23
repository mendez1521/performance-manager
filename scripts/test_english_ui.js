const fs = require('fs');
const vm = require('vm');
const assert = require('assert');

const listeners = {};
const context = {
  window: { APP_LOCALE: 'en', confirm: message => message, alert: message => message },
  document: {
    readyState: 'loading',
    addEventListener: (event, callback) => { listeners[event] = callback; },
    documentElement: {},
  },
  MutationObserver: class { observe() {} },
  console,
};
vm.createContext(context);
vm.runInContext(fs.readFileSync('js/i18n.js', 'utf8'), context);

const cases = {
  'Responsabilidades actuales': 'Current responsibilities',
  'Entregables esperados': 'Expected deliverables',
  'Competencias necesarias': 'Required competencies',
  'Conocimientos y habilidades aplicables': 'Relevant knowledge and skills',
  'El perfil individual aún no está creado. El empleado debe completar sus funciones reales desde su perfil de puesto.': 'The individual profile has not been created yet. The employee must describe their actual duties in their job profile.',
  'La evaluación final de este período ya fue cerrada.': 'The final evaluation for this period has already been closed.',
  '¿Eliminar esta evaluación? Esta acción no se puede deshacer.': 'Delete this evaluation? This action cannot be undone.',
  'Se ha creado una evaluación para ti en el período 2027. Puedes consultar su estado en Evaluaciones; la calificación se mostrará cuando concluya el proceso.': 'An evaluation has been created for you for the 2027 period. You can check its status under Evaluations; the score will appear when the process is complete.',
  'Ha comenzado la evaluación de tu desempeño. Consulta Evaluaciones para seguir su estado.': 'Your performance evaluation has started. Check Evaluations to follow its progress.',
  'Se agregó «Puntualidad» a tus comportamientos esperados. Revísala y responde.': '“Puntualidad” was added to your expected behaviors. Review it and respond.',
  '¿Mover esta tarea a "En progreso"?': 'Move this task to "In progress"?',
  'Se te asignó el objetivo "Reducir demoras". Fecha límite: 15 dic 2026.': 'The objective “Reducir demoras” was assigned to you. Due date: 15 Dec 2026.',
  'Tu entrega "Informe" fue devuelta para corrección. Puedes volver a entregarla cuando la mejores. Sugerencia del revisor: Corrige la tabla.': 'Your deliverable “Informe” was returned for correction. You can resubmit it after making the changes. Reviewer suggestion: Corrige la tabla.',
  'Contraseña de Carlos restablecida. Comunícale la nueva de forma privada.': 'Password reset for Carlos. Share the new password privately.',
  '2 persona(s) necesitan una conversación de seguimiento.': '2 people need a performance check-in.',
  'Binaria: 100 puntos dentro del plazo y la tolerancia; 0 puntos al superarlos. Tolerancia: 3 días.': 'Binary: 100 points within the deadline and grace period; 0 afterward. Grace period: 3 days.',
  '¿Desactivar el departamento "Finanzas"? Se conservará su historial.': 'Deactivate department “Finanzas”? Its history will be preserved.',
  '2 resultado(s) para "Carlos"': '2 results for “Carlos”',
  'Carlos Mendez': 'Carlos Mendez',
};
for (const [source, target] of Object.entries(cases)) {
  assert.strictEqual(context.window.pmTranslate(source), target, source);
}
assert.strictEqual(context.window.confirm('¿Eliminar esta evaluación? Esta acción no se puede deshacer.'), 'Delete this evaluation? This action cannot be undone.');
assert.strictEqual(context.window.alert('No se pudo cargar la evaluación.'), 'The evaluation could not be loaded.');
console.log(`${Object.keys(cases).length} English UI translations passed`);
