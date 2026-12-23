"""Run locally from the project root. Uses an isolated SQLite fixture, no accounts."""
import shutil
import subprocess
import tempfile
import uuid
from pathlib import Path
from urllib.request import urlopen
from urllib.error import HTTPError

root = Path(__file__).resolve().parents[1]
php = shutil.which('php') or r'C:\xampp\php\php.exe'
fixture = """<?php
function require_login() {}
function current_user(){return ['id'=>(int)$GLOBALS['actor']];}
function current_company_id(){return (int)$GLOBALS['tenant'];}
function can($key){return $GLOBALS['allowed'] && $key !== 'entregables.revisar';}
function require_permission($key){if(!can($key)) exit('DENIED');}
function pm_system_label($label){return 'DENIED';}
function upload_real_mime($path){return mime_content_type($path);}
class Database {
 public static function row($query,$params) {
   $db=new PDO('sqlite::memory:');
   $db->exec("CREATE TABLE messages(id,conversation_id,attachment_type,attachment_path,attachment_name);
     CREATE TABLE conversations(id,company_id INTEGER);
     CREATE TABLE conversation_participants(conversation_id,user_id INTEGER);
     CREATE TABLE employees(id,user_id);
     CREATE TABLE deliverables(id INTEGER,employee_id,reviewer_id,company_id INTEGER,file_path,file_name);
     INSERT INTO employees VALUES(1,15);
     INSERT INTO deliverables VALUES(1,1,NULL,10,'deliverables/demo.txt','Demo.txt');
     INSERT INTO conversations VALUES(1,10);
     INSERT INTO conversation_participants VALUES(1,15);
     INSERT INTO messages VALUES('1',1,'file','chat/demo.txt','Demo.txt');");
   $st=$db->prepare($query);$st->execute($params);return $st->fetch(PDO::FETCH_ASSOC);
 }
 public static function value($query,$params){return 'employee';}
}
"""
with tempfile.TemporaryDirectory() as workspace:
    base=Path(workspace)
    (base/'includes').mkdir()
    (base/'includes/boot.php').write_text(fixture,encoding='utf-8')
    shutil.copy(root/'includes/private_files.php',base/'includes')
    for bucket in ('chat','deliverables'):
        folder=base/'uploads'/bucket
        folder.mkdir(parents=True)
        (folder/'demo.txt').write_text('DEMO')
    for endpoint in ('chat-attachment.php','download.php'):
        shutil.copy(root/endpoint,base)
        for actor,tenant,allowed,expect in [(15,10,1,'DEMO'),(16,10,1,'DENIED'),(15,11,1,'DENIED'),(15,10,0,'DENIED')]:
            code=f'$actor={actor};$tenant={tenant};$allowed={allowed};$_GET["id"]=1;require "{endpoint}";'
            result=subprocess.run([php,'-r',code],cwd=base,capture_output=True,check=True)
            assert result.stdout.decode()==expect and not result.stderr, result
        print(endpoint,'4 checks OK')
# Check Apache rules using only new, disposable, non-sensitive text files.
for bucket in ('chat','deliverables'):
    file=root/'uploads'/bucket/(uuid.uuid4().hex+'.txt')
    with file.open('x') as out:
        out.write('TEST')
    try:
        url='http://127.0.0.1/'+root.name+'/uploads/'+bucket+'/'+file.name
        try:
            with urlopen(url,timeout=4) as response:
                raise AssertionError(response.status)
        except HTTPError as err:
            assert err.code==403,err
            print(bucket,'Apache denied direct access')
    finally:
        file.unlink()
