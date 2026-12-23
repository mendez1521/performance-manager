<?php
// Model files and the Python environment live outside the web directory.
function pm_translate_work(array $texts, string $target): array {
    $base = getenv('USERPROFILE') ?: getenv('HOME');
    if (!$base && function_exists('posix_getpwuid') && function_exists('posix_geteuid')) {
        $base = posix_getpwuid(posix_geteuid())['dir'] ?? '';
    }
    $home = getenv('PM_TRANSLATION_HOME') ?: ($base ? $base . '/.pm-translation' : '');
    if (!$home) throw new RuntimeException('Translation directory unavailable');
    $worker = $home . '/translate_work.py';
    if (!is_file($worker) && PHP_OS_FAMILY === 'Windows') $worker = __DIR__.'/../scripts/translate_work.py';
    $python = $home . (PHP_OS_FAMILY === 'Windows' ? '/venv/Scripts/python.exe' : '/venv/bin/python');
    if (!is_file($python) || !is_file($worker) || !function_exists('proc_open')) throw new RuntimeException('Translation unavailable');
    $payload = json_encode(compact('texts','target'), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    $process = proc_open([$python, '-I', $worker],
        [['pipe','r'],['pipe','w'],['file',PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null','a']],
        $pipes, $home, null, ['bypass_shell'=>true]);
    if (!is_resource($process)) throw new RuntimeException('Worker unavailable');
    fwrite($pipes[0], $payload);
    fclose($pipes[0]);
    $result = stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    if (proc_close($process) !== 0) throw new RuntimeException('Worker failed');
    $values = json_decode($result,true,8,JSON_THROW_ON_ERROR);
    if (!is_array($values) || count($values) !== count($texts)) throw new RuntimeException('Invalid result');
    return $values;
}
