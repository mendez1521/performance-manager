<?php
require_once __DIR__.'/includes/boot.php';
require_login();
header('Cache-Control: no-store');
$user = current_user();
$destination = !empty($user['is_super_admin']) ? 'saas-admin.php' : 'dashboard.php';
if ($user['last_login_at'] !== null && empty($user['must_change_password'])) redirect($destination);
$lang = app_locale();
$copy = [];
$t = static function($es,$en,$fr) use (&$copy,$lang) {
    $copy[$en] = ['es'=>$es,'en'=>$en,'fr'=>$fr];
    return $copy[$en][$lang] ?? $en;
};
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf('first-password.php');
    if (in_array($_POST['locale'] ?? null, ['en','es','fr'], true)) {
        $lang = $_POST['locale'];
        set_setting('user_locale_' . (int)$user['id'], $lang);
    }
    $new = $_POST['new_password'] ?? '';
    $confirm = $_POST['confirm_password'] ?? '';
    if (!is_string($new) || strlen($new)>72 || str_contains($new, "\0") || !preg_match('/^.{8,}$/usD',trim($new))) {
        $error = $t('Revisa la longitud de tu contraseña.', 'Check your password length.', 'Vérifiez la longueur du mot de passe.');
    } elseif ($new !== $confirm) {
        $error = $t('Las contraseñas no coinciden.', 'Passwords do not match.', 'Les mots de passe ne correspondent pas.');
    } elseif (password_verify($new,$user['password'])) {
        $error = $t('Elige una contraseña diferente de la actual.', 'Choose a password different from your current password.', 'Choisissez un mot de passe différent du mot de passe actuel.');
    } else {
        $hash = password_hash($new,PASSWORD_DEFAULT);
        $clear = array_key_exists('must_change_password', $user) ? ', must_change_password=0' : '';
        $stmt = Database::getInstance()->getPdo()->prepare("UPDATE users SET password=?, last_login_at=NOW()$clear WHERE id=? AND is_active=1 AND BINARY password=?");
        $stmt->execute([$hash,(int)$user['id'],$user['password']]);
        if ($stmt->rowCount() !== 1) { logout(); redirect('login.php'); }
        session_regenerate_id(true);
        $_SESSION['auth_password_hash'] = $hash;
        unset($_SESSION['csrf_token']);
        audit('password.change','Cambio obligatorio de contraseña');
        redirect($destination);
    }
}
$title=$t('Actualiza tu contraseña','Update your password','Modifiez votre mot de passe');
?>
<!doctype html>
<html lang="<?= e($lang) ?>">
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title) ?> | Performance Manager</title>
<style>
*{box-sizing:border-box}body{margin:0;min-height:100dvh;display:grid;place-items:center;background:linear-gradient(130deg,#d9e9f7,#edf2f9 55%,#f1dbd7);color:#0b3157;font:16px/1.5 system-ui;padding:18px}
main{width:min(100%,490px);background:white;padding:clamp(18px,4vw,30px);border-top:5px solid #0b3157;border-radius:20px;box-shadow:0 18px 55px #10305018}
strong{color:#ad3223;font-size:14px}h1{font-size:26px;line-height:1.2;margin:16px 0 10px}p,small{color:#485e76}label,small{display:block}label{margin-top:16px;font-weight:600}input,button{width:100%;padding:12px;border-radius:10px;font:inherit;border:1px solid #afc2d8;margin:6px 0}button{cursor:pointer;font-weight:650;background:#0b3157;color:white;margin-top:22px}form+form button{background:white;border:0;color:#0b3157;margin:0;padding:8px}[role=alert]{color:#aa271a}
header,.coach{display:flex;align-items:center;justify-content:space-between;gap:12px}
select{font:600 14px system-ui;border:1px solid #cfdeeb;border-radius:10px;padding:7px;color:#0b3157;background:white}
.coach{margin:16px 0;gap:16px}
#pmGuideBuddy{position:relative;width:104px;flex:none}
#pmGuideBuddy svg{display:block;width:100%;overflow:visible}
#pmGuideBuddy img{position:absolute;top:-4%;left:8%;width:73%;height:58.4%;object-fit:contain}
#speech{position:relative;background:#0b3157;color:white;padding:15px;border-radius:16px;flex:1;margin:0;font-size:15px;line-height:1.45}
#speech:before{content:'';position:absolute;top:48%;right:100%;border:9px solid transparent;border-left:0;border-right-color:inherit;border-right-color:#0b3157}
#speech[role=alert]{background:#982d21}
#speech[role=alert]:before{border-right-color:#982d21}
#speech.ready{background:#11634d}#speech.ready:before{border-right-color:#11634d}
input:focus,button:focus-visible,select:focus-visible{outline:3px solid #a4cfee;outline-offset:1px}
input:focus{border-color:#1264a2}
@media(max-width:410px){#pmGuideBuddy{width:75px}#speech{font-size:14px;padding:12px}h1{font-size:22px}}
@media(prefers-reduced-motion:no-preference){
.pm-wave{transform-origin:64px 66px;animation:wave 1.3s ease-out}
.coach.talk img{animation:nod .55s ease-in-out}
.coach.talk .pm-wave{animation:point .65s ease-in-out}
@keyframes wave{25%,65%{transform:rotate(-24deg)}45%,85%{transform:rotate(10deg)}}
@keyframes nod{40%{transform:translateY(3px) rotate(5deg)}}
@keyframes point{45%{transform:rotate(45deg)}}
}
</style>
<main>
<header><strong>Performance Manager</strong>
<select id="language" name="locale" form="password-change" aria-label="Idioma / Language / Langue">
<?php foreach (['en'=>'English','es'=>'Español','fr'=>'Français'] as $code=>$label): ?>
<option value="<?= $code ?>" <?= $lang===$code?'selected':'' ?>><?= $label ?></option>
<?php endforeach; ?>
</select></header>
<h1 data-copy><?= e($title) ?></h1>
<div class="coach">
<div id="pmGuideBuddy" aria-hidden="true">
        <svg viewBox="0 0 96 120" fill="#edf5ff" stroke="#123459" stroke-width="2.5" stroke-linejoin="round">
          <ellipse cx="43" cy="114" rx="34" ry="4" stroke="none" fill="#163562" opacity=".12"/>
          <rect x="25" y="85" width="14" height="21" rx="6" fill="#15365b"/>
          <rect x="46" y="85" width="14" height="21" rx="6" fill="#15365b"/>
          <rect x="18" y="100" width="22" height="12" rx="6"/>
          <rect x="45" y="100" width="22" height="12" rx="6"/>
          <path d="M24 66 Q10 67 12 84" fill="none" stroke-width="10" stroke-linecap="round"/>
          <circle cx="12" cy="86" r="7"/>
          <g class="pm-wave">
            <path d="M62 66 Q80 79 84 55" stroke-width="10" fill="none" stroke-linecap="round"/>
            <path d="M62 66 Q80 79 84 55" stroke="#dfebfa" stroke-width="5" fill="none"/>
            <rect x="77" y="39" width="15" height="18" rx="7" transform="rotate(15 84 48)"/>
            <path d="M79 56L87 58" stroke="#bd3324" stroke-width="4"/>
          </g>
          <rect x="21" y="56" width="43" height="38" rx="15"/>
          <path d="M26 83 Q43 92 59 83" fill="none" stroke="#a8bdd7"/>
          <image href="assets/img/stepsup-consulting.png" x="20" y="64" width="45" height="17" preserveAspectRatio="xMidYMid meet"/>
        </svg>
        <img src="assets/img/stepsup-guide.png" alt="">
      </div>

<p id="speech" aria-live="polite" <?= $error ? 'role="alert"' : '' ?>><?= e($error ?: $t('¡Hola! Antes de entrar, elige una contraseña nueva que solo tú conozcas.','Hi! Before you enter, choose a new password that only you know.','Bonjour ! Avant de continuer, choisissez un nouveau mot de passe que vous seul connaissez.')) ?></p>
</div>
<form method="post" id="password-change">
<?= csrf_field() ?>
<label data-copy for="new"><?= e($t('Nueva contraseña','New password','Nouveau mot de passe')) ?></label>
<input id="new" name="new_password" type="password" required minlength="8" maxlength="72" autocomplete="new-password" aria-describedby="hint">
<small data-copy id="hint"><?= e($t('Mínimo 8 caracteres. Máximo 72 bytes.','At least 8 characters. Maximum 72 bytes.','Au moins 8 caractères. Maximum 72 octets.')) ?></small>
<label data-copy for="confirm"><?= e($t('Confirma tu contraseña','Confirm password','Confirmez le mot de passe')) ?></label>
<input id="confirm" name="confirm_password" type="password" required minlength="8" maxlength="72" autocomplete="new-password">
<button data-copy><?= e($t('Guardar y entrar','Save and continue','Enregistrer et continuer')) ?></button>
</form>
<form method="post" action="actions/logout.php"><?= csrf_field() ?><button data-copy><?= e($t('Cerrar sesión','Sign out','Déconnexion')) ?></button></form>
</main>
<script>
const translations = <?= json_encode($copy, JSON_HEX_TAG|JSON_UNESCAPED_UNICODE) ?>;
const messages = {
  en:['Hi! Before you enter, choose a new password that only you know.','Use at least 8 characters. A longer phrase is easier to remember.','Now type the same password in the second box.','The passwords don’t match yet. Check the second box.','They match! Select “Save and continue” to enter your workspace.','That password is too long. Try a shorter one.'],
  es:['¡Hola! Antes de entrar, elige una contraseña nueva que solo tú conozcas.','Usa al menos 8 caracteres. Puedes elegir una frase fácil de recordar.','Ahora repite la contraseña en el segundo campo.','Todavía no coinciden. Revisa el segundo campo.','¡Coinciden! Pulsa «Guardar y entrar» para abrir tu espacio de trabajo.','La contraseña es demasiado larga. Prueba una más corta.'],
  fr:['Bonjour ! Avant de continuer, choisissez un nouveau mot de passe que vous seul connaissez.','Utilisez au moins 8 caractères. Essayez une phrase facile à retenir.','Répétez le mot de passe dans le deuxième champ.','Les mots de passe ne correspondent pas encore. Vérifiez le deuxième champ.','Les mots de passe correspondent ! Cliquez sur « Enregistrer et continuer ».','Ce mot de passe est trop long. Essayez un mot de passe plus court.']
};
const language=document.querySelector('#language'), speech=document.querySelector('#speech');
const first=document.querySelector('#new'), second=document.querySelector('#confirm');
const coach=document.querySelector('.coach');
const initial=document.documentElement.lang;
const lookup=el=>Object.values(translations).find(row=>row[initial]===el.textContent);
const labels=Array.from(document.querySelectorAll('[data-copy]'),el=>[el,lookup(el)]);
const issue=speech.hasAttribute('role') ? lookup(speech) : null;
function guide(){
 const a=first.value,b=second.value;
 const step=!a?0:new Blob([a]).size>72?5:Array.from(a.trim()).length<8?1:!b?2:a===b?4:3;
 const text=issue && speech.hasAttribute('role') ? issue[language.value] : messages[language.value][step];
 if(speech.textContent===text)return;
 speech.textContent=text;
 speech.classList.toggle('ready',step===4);
 coach.classList.remove('talk');
 void coach.offsetWidth;
 coach.classList.add('talk');
}
first.form.addEventListener('input',()=>{speech.removeAttribute('role');guide()});
language.addEventListener('change',()=>{
 const lang=language.value;
 document.documentElement.lang=lang;
 for(const [el,row] of labels)if(row)el.textContent=row[lang];
 document.title=document.querySelector('h1').textContent+' | Performance Manager';
 guide();
});
</script>
</html>
