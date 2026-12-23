from pathlib import Path
import io, subprocess, zipfile
php = r'C:\xampp\php\php.exe'
code = '''require "includes/boot.php"; $_SESSION["user_id"]=2; $_COOKIE["pm_language_v3"]="en"; $_GET["export"]="xlsx"; $_GET["emp"]=14; include "reports.php";'''
result = subprocess.run([php, '-r', code], cwd=Path(__file__).parent.parent, capture_output=True, check=True)
with zipfile.ZipFile(io.BytesIO(result.stdout)) as workbook:
    xml = '\n'.join(workbook.read(name).decode('utf-8') for name in workbook.namelist() if name.endswith('.xml'))
    for marker in ['Individual report:', 'AREAS FOR IMPROVEMENT', 'No improvement issues identified']:
        print(marker, marker in xml)
    for marker in ['Reporte individual:', 'ÁREAS DE MEJORA', 'Sin señales de mejora detectadas']:
        print(marker, marker in xml)
