from pathlib import Path
from html import unescape
import re

import json
keys = {row[0] for row in json.loads(Path('includes/ui_catalog.json').read_text(encoding='utf-8')).values()}
pages = ['reports.php', 'tasks.php', 'objectives.php', 'mis-asignaciones.php', 'deliverables.php']
for page in pages:
    source = Path(page).read_text(encoding='utf-8')
    text = re.findall(r'>\s*([^<>&?][^<]*?)\s*<', source)
    missing = []
    for value in text:
        value = unescape(value.strip())
        if not value or value in keys or value.startswith(('<?=','<?php','//')):
            continue
        if re.search(r'[áéíóúñÁÉÍÓÚÑ]|\b(?:de|del|la|el|para|por|una|sin|que|los|las|enviar|subir|archivo|reporte|tarea|objetivo|entrega)\b', value.lower()):
            missing.append(value)
    print('\n' + page + ' (' + str(len(set(missing))) + ')')
    for value in sorted(set(missing))[:100]:
        print(value[:170])
