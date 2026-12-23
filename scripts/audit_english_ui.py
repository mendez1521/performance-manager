"""List likely Spanish UI strings missing from the English browser dictionary."""
from __future__ import annotations

import html
import pathlib
import re
import sys
import ast
import json

ROOT = pathlib.Path(__file__).resolve().parents[1]
js = (ROOT / 'js/i18n.js').read_text(encoding='utf-8')
keys = set(re.findall(r"\['((?:\\.|[^'\\])*)'\s*,\s*'", js))
keys.update(re.findall(r"(?:^|[,\s])'((?:\\.|[^'\\])*)'\s*:", js, re.M))
keys.update(re.findall(r'(?:^|[,\s])"((?:\\.|[^"\\])*)"\s*:', js, re.M))

keys.update(row[0] for row in json.loads((ROOT / "includes/ui_catalog.json").read_text(encoding="utf8")).values())
files = [p for p in ROOT.glob('*.php') if p.name != 'install.php']
files += list((ROOT / 'partials').glob('*.php'))
files += list((ROOT / 'actions').glob('*.php'))
files += list((ROOT / 'includes').glob('*.php'))
files += list((ROOT / 'api').glob('*.php'))
rows: list[tuple[str, int, str]] = []
for path in files:
    source = path.read_text(encoding='utf-8', errors='replace')
    visible = re.sub(r'<\?php.*?\?>|<\?=.*?\?>', ' ', source, flags=re.S)
    visible = re.sub(r'<script\b.*?</script>|<style\b.*?</style>', ' ', visible, flags=re.S | re.I)
    for match in re.finditer(r'>([^<>]+)<', visible):
        value = html.unescape(re.sub(r'\s+', ' ', match.group(1))).strip()
        if not value or len(value) < 4 or value in keys:
            continue
        if re.search(r'[ÁÉÍÓÚáéíóúñÑ¿¡]|\b(?:de|del|para|que|con|por|sin|una|un|tu|su|los|las|este|esta|tus|sus)\b', value, re.I):
            line = visible.count('\n', 0, match.start()) + 1
            rows.append((path.relative_to(ROOT).as_posix(), line, value))

    if path.parent.name == 'actions':
        for match in re.finditer(r"(?:set_flash\(|\bthrow new [A-Za-z]+\(|\$message\s*=)\s*['\"]([^'\"\n]{12,})['\"]", source):
            value = match.group(1).strip()
            if value in keys or not re.search(r'[ÁÉÍÓÚáéíóúñÑ¿¡]|\b(?:de|del|para|que|con|por|sin|una|un|tu|su|los|las|este|esta|tus|sus)\b', value, re.I):
                continue
            line = source.count('\n', 0, match.start()) + 1
            rows.append((path.relative_to(ROOT).as_posix(), line, value))

if '--php-literals' in sys.argv:
    rows.clear()
    for path in files:
        if path.name == 'icons.php':
            continue
        source = path.read_text(encoding='utf-8', errors='replace')
        for match in re.finditer(r"(?<![A-Za-z0-9_])(['\"])((?:\\.|(?!\1)[^\\\n])*)\1", source):
            value = match.group(2).strip()
            if len(value) < 8 or len(value) > 170 or value in keys or '<' in value or '>' in value or '$' in value:
                continue
            if not re.search(r'[ÁÉÍÓÚáéíóúñÑ¿¡]|\b(?:de|del|para|que|con|por|sin|una|un|tu|su|los|las|este|esta|tus|sus)\b', value, re.I):
                continue
            if re.search(r'\b(?:SELECT|UPDATE|INSERT|DELETE|JOIN|WHERE|CREATE|FROM|ALTER|VALUES|ORDER BY|GROUP BY)\b', value, re.I):
                continue
            rows.append((path.relative_to(ROOT).as_posix(), source.count('\n', 0, match.start()) + 1, value))

if '--js-literals' in sys.argv:
    rows.clear()
    for path in (ROOT / 'js').glob('*.js'):
        if path.name in ('i18n.js', 'lucide.min.js'):
            continue
        source = path.read_text(encoding='utf-8', errors='replace')
        for match in re.finditer(r"(?<![A-Za-z0-9_])(['\"])((?:\\.|(?!\1)[^\\\n])*)\1", source):
            value = match.group(2).strip()
            if len(value) < 8 or len(value) > 170 or value in keys:
                continue
            if not re.search(r'[ÁÉÍÓÚáéíóúñÑ¿¡]|\b(?:de|del|para|que|con|por|sin|una|un|tu|su|los|las|este|esta|tus|sus)\b', value, re.I):
                continue
            rows.append((path.relative_to(ROOT).as_posix(), source.count('\n', 0, match.start()) + 1, value))

for path, line, value in rows:
    print(f'{path}:{line}: {value}')
print(f'\n{len(rows)} possible untranslated UI strings', file=sys.stderr)
