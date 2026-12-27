<?php
/**
 * Actualiza los plugins de Neurona Virtual en un Moodle, desde el repositorio.
 *
 * Se programa con cron en el servidor del sitio (ver README.md). Solo escribe algo cuando actualiza o cuando falla,
 * para que cPanel mande un correo solo en esos casos.
 *
 *   php actualizar.php             busca y aplica
 *   php actualizar.php --probar    muestra lo que haria, sin cambiar nada
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
error_reporting(E_ALL);
umask(022);

const COPIES = 5;

class failure extends Exception {
}

/* ---- Modo interno: se ejecuta dentro de Moodle, en otro proceso, y devuelve lo instalado. ---- */
if (($argv[1] ?? '') === '--interno') {
    define('CLI_SCRIPT', true);
    define('CACHE_DISABLE_ALL', true);
    require($argv[2] . '/config.php');
    $out = ['moodle' => (float) $CFG->version, 'wwwroot' => $CFG->wwwroot, 'plugins' => []];
    foreach (array_slice($argv, 3) as $component) {
        [$type, $name] = explode('_', $component, 2);
        $types = core_component::get_plugin_types();
        $dir = core_component::get_plugin_directory($type, $name);
        $out['plugins'][$component] = [
            'carpeta' => $dir ?: $types[$type] . '/' . $name,
            'existe' => (bool) $dir,
            'bd' => (int) get_config($component, 'version'),
        ];
    }
    echo "\nNEURONA:" . json_encode($out) . "\n";
    exit(0);
}

$dry = in_array('--probar', $argv, true);
$log = [];

function say(string $text): void {
    global $log;
    $log[] = date('Y-m-d H:i:s') . '  ' . $text;
}

function run(array $command, ?string &$output = null): int {
    $output = '';
    exec(implode(' ', array_map('escapeshellarg', $command)) . ' 2>&1', $lines, $code);
    $output = trim(implode("\n", $lines));
    return $code;
}

/** Consola de PHP con el minimo que Moodle exige, aunque el del hosting sea menor. */
function php(): array {
    return [PHP_BINARY, '-d', 'max_input_vars=' . max(5000, (int) ini_get('max_input_vars'))];
}

function moodle_info(string $moodle, array $components): array {
    $code = run(array_merge(php(), [__FILE__, '--interno', $moodle], $components), $output);
    if ($code !== 0 || !preg_match('/^NEURONA:(\{.*\})$/m', $output, $m)) {
        throw new failure("No se pudo leer el Moodle de $moodle:\n" . substr($output, -800));
    }
    return json_decode($m[1], true);
}

function download(array $config, string $path): string {
    $headers = ['User-Agent: neurona-actualizar'];
    if ($config['base'] !== '') {
        $url = rtrim($config['base'], '/') . '/' . $path; // Solo para pruebas.
    } else if ($config['token'] !== '') {
        $url = "https://api.github.com/repos/{$config['repositorio']}/contents/$path?ref=" . rawurlencode($config['rama']);
        $headers[] = 'Accept: application/vnd.github.raw';
        $headers[] = 'Authorization: Bearer ' . $config['token'];
    } else {
        $url = "https://raw.githubusercontent.com/{$config['repositorio']}/{$config['rama']}/$path";
    }
    $curl = curl_init($url);
    curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => $headers, CURLOPT_FAILONERROR => true,
        CURLOPT_CONNECTTIMEOUT => 20, CURLOPT_TIMEOUT => 120, CURLOPT_FOLLOWLOCATION => false]);
    $body = curl_exec($curl);
    if ($body === false) {
        throw new failure("No se pudo descargar $path: " . curl_error($curl));
    }
    return $body;
}

function remove(string $path): void {
    if (is_link($path) || is_file($path)) {
        unlink($path);
    } else if (is_dir($path)) {
        foreach (array_diff(scandir($path), ['.', '..']) as $item) {
            remove("$path/$item");
        }
        rmdir($path);
    }
}

function copy_tree(string $from, string $to): void {
    if (!is_dir($to) && !mkdir($to, 0755, true)) {
        throw new failure("No se pudo crear $to");
    }
    foreach (array_diff(scandir($from), ['.', '..']) as $item) {
        if (is_dir("$from/$item")) {
            copy_tree("$from/$item", "$to/$item");
        } else if (!copy("$from/$item", "$to/$item")) {
            throw new failure("No se pudo copiar $from/$item");
        }
    }
}

/** Descomprime un paquete y comprueba que sea lo que dice el canal. */
function unpack_plugin(string $zip, string $component, array $plugin, string $to): string {
    $name = explode('_', $component, 2)[1];
    $archive = new ZipArchive();
    if ($archive->open($zip) !== true) {
        throw new failure("$component: el paquete no es un ZIP valido.");
    }
    for ($i = 0; $i < $archive->numFiles; $i++) {
        $entry = $archive->getNameIndex($i);
        if (strpos($entry, "$name/") !== 0 || preg_match('#(^|/)\.\.(/|$)|\\\\#', $entry)) {
            throw new failure("$component: el paquete tiene una ruta no permitida ($entry).");
        }
    }
    if (!$archive->extractTo("$to/$component")) {
        throw new failure("$component: no se pudo descomprimir.");
    }
    $archive->close();
    $text = (string) @file_get_contents("$to/$component/$name/version.php");
    if (!preg_match("/component\s*=\s*'" . preg_quote($component, '/') . "'/", $text)
            || !preg_match('/->version\s*=\s*' . (int) $plugin['version'] . '\b/', $text)) {
        throw new failure("$component: el contenido no corresponde a la version {$plugin['version']}.");
    }
    return "$to/$component/$name";
}

function update(array $config, bool $dry): void {
    $moodle = rtrim($config['moodle'], '/');
    if (!is_file("$moodle/config.php")) {
        throw new failure("No encuentro config.php en $moodle");
    }
    $cli = is_file("$moodle/admin/cli/upgrade.php") ? "$moodle/admin/cli" : "$moodle/public/admin/cli";
    $channel = json_decode(download($config, "canales/{$config['canal']}.json"), true);
    if (!is_array($channel) || !isset($channel['plugins'])) {
        throw new failure('El canal no se pudo leer.');
    }
    $plugins = array_filter($channel['plugins'], function($key) {
        return (bool) preg_match('/^(local|block)_neurona[a-z0-9]*$/', $key);
    }, ARRAY_FILTER_USE_KEY);
    if (!$plugins) {
        return;
    }
    $site = moodle_info($moodle, array_keys($plugins));

    $todo = [];
    foreach ($plugins as $component => $plugin) {
        $here = $site['plugins'][$component];
        if (!$here['existe'] && !$config['instalar_faltantes']) {
            continue;
        }
        if ($here['bd'] >= $plugin['version']) {
            continue;
        }
        if ($site['moodle'] < $plugin['requiere']) {
            throw new failure("$component {$plugin['release']} necesita un Moodle mas nuevo que el de este sitio.");
        }
        $todo[$component] = $plugin;
    }
    if (!$todo) {
        return;
    }
    foreach ($todo as $component => $plugin) {
        foreach ($plugin['dependencias'] as $needs => $version) {
            $will = $todo[$needs]['version'] ?? ($site['plugins'][$needs]['bd'] ?? 0);
            if ($will < $version) {
                throw new failure("$component {$plugin['release']} necesita $needs $version y este sitio tendria $will.");
            }
        }
    }
    foreach ($todo as $component => $plugin) {
        say(($dry ? 'Se actualizaria ' : 'Actualizando ') . "$component: {$site['plugins'][$component]['bd']} -> {$plugin['version']} ({$plugin['release']})");
        if ($dry) {
            say('  en ' . (realpath($site['plugins'][$component]['carpeta']) ?: $site['plugins'][$component]['carpeta']));
        }
    }
    if ($dry) {
        return;
    }
    // Otra actualizacion a medias no es nuestra: no se toca.
    if (run(array_merge(php(), ["$cli/upgrade.php", '--is-pending']), $output) !== 0) {
        throw new failure("El sitio ya tiene otra actualizacion pendiente. Entra como administrador, terminala y se reintentara solo.");
    }

    $work = __DIR__ . '/temporal';
    remove($work);
    mkdir($work, 0700, true);
    $new = [];
    foreach ($todo as $component => $plugin) {
        $data = download($config, $plugin['archivo']);
        if (!hash_equals($plugin['sha256'], hash('sha256', $data))) {
            throw new failure("$component: el paquete descargado no coincide con su huella. No se instalo nada.");
        }
        file_put_contents("$work/$component.zip", $data);
        $new[$component] = unpack_plugin("$work/$component.zip", $component, $plugin, $work);
    }

    // Copia de lo que hay y cambio de carpetas.
    $backup = __DIR__ . '/copias/' . date('Ymd-His');
    foreach (array_keys($todo) as $component) {
        $dir = $site['plugins'][$component]['carpeta'];
        if ($site['plugins'][$component]['existe']) {
            copy_tree($dir, "$backup/$component");
        }
        if (!is_writable(dirname($dir)) || (is_dir($dir) && !is_writable($dir))) {
            throw new failure("Sin permiso para escribir en $dir. No se cambio nada.");
        }
    }
    $restore = function(array $components) use ($site, $backup) {
        foreach ($components as $component) {
            $dir = $site['plugins'][$component]['carpeta'];
            remove($dir);
            if (is_dir("$backup/$component")) {
                copy_tree("$backup/$component", $dir);
            }
        }
    };
    $done = [];
    try {
        foreach ($new as $component => $from) {
            $done[] = $component;
            remove($site['plugins'][$component]['carpeta']);
            copy_tree($from, $site['plugins'][$component]['carpeta']);
        }
    } catch (Throwable $e) {
        $restore($done);
        throw new failure('Fallo al copiar los archivos; se dejo la version anterior. ' . $e->getMessage());
    }

    $code = run(array_merge(php(), ["$cli/upgrade.php", '--non-interactive']), $output);
    $tail = substr($output, -1500);
    try {
        $after = moodle_info($moodle, array_keys($todo));
    } catch (Throwable $e) {
        $after = null;
    }
    $bad = [];
    foreach ($todo as $component => $plugin) {
        if (!$after || $after['plugins'][$component]['bd'] < $plugin['version']) {
            $bad[] = $component;
        }
    }
    if ($code !== 0 || $bad) {
        if (!$after) {
            $restore($bad);
            $after = moodle_info($moodle, array_keys($todo));
        }
        // Solo se puede volver atras si Moodle no llego a registrar la version nueva.
        $back = array_filter($bad, function($component) use ($after, $site) {
            return $after['plugins'][$component]['bd'] === $site['plugins'][$component]['bd'];
        });
        $restore($back);
        run(array_merge(php(), ["$cli/purge_caches.php"]));
        if (run(array_merge(php(), ["$cli/upgrade.php", '--is-pending'])) !== 0) {
            // Moodle guarda la lista de extensiones; con las carpetas de antes no hay nada que actualizar.
            run(array_merge(php(), ["$cli/upgrade.php", '--non-interactive']));
        }
        file_put_contents(__DIR__ . '/PAUSA', "Pausado tras un fallo el " . date('Y-m-d H:i') . ". Borra este archivo para reintentar.\n");
        throw new failure('La actualizacion fallo. Vuelven a la version anterior: ' . (implode(', ', $back) ?: 'ninguno')
            . ".\nCopia previa: $backup\nQuedo en pausa hasta que borres el archivo PAUSA.\n$tail");
    }
    remove($work);
    foreach (array_slice(array_reverse(glob(__DIR__ . '/copias/*', GLOB_ONLYDIR)), COPIES) as $old) {
        remove($old);
    }
    $curl = curl_init($site['wwwroot'] . '/login/index.php');
    curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 60, CURLOPT_FOLLOWLOCATION => true, CURLOPT_USERAGENT => 'neurona-actualizar']);
    curl_exec($curl);
    $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    if ($status === 0) {
        say('Listo. No se pudo comprobar la pagina desde el servidor; abre el sitio para confirmarlo.');
    } else {
        say($status >= 500 ? "ATENCION: el sitio responde con error $status. Copia previa: $backup" : "Listo. El sitio responde ($status).");
    }
}

$status = 0;
$lock = fopen(__DIR__ . '/.bloqueo', 'c');
if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) {
    exit(0); // Ya hay otra ejecucion en marcha.
}
try {
    $config = parse_ini_file(__DIR__ . '/config.ini', false, INI_SCANNER_TYPED);
    if (!$config) {
        throw new failure('Falta config.ini junto a este archivo.');
    }
    $config = array_map(function($v) {
        return $v ?? '';
    }, $config) + ['repositorio' => '', 'rama' => 'main', 'canal' => 'estable', 'moodle' => '', 'token' => '', 'base' => '', 'instalar_faltantes' => false];
    if (!in_array($config['canal'], ['prueba', 'estable'], true)) {
        throw new failure('En config.ini, canal debe ser prueba o estable.');
    }
    foreach (['curl', 'zip'] as $extension) {
        if (!extension_loaded($extension)) {
            throw new failure("A este PHP le falta la extension $extension.");
        }
    }
    if (is_file(__DIR__ . '/PAUSA') && !$dry) {
        exit(0);
    }
    update($config, $dry);
    if ($dry && !$log) {
        say('Todo esta al dia.');
    }
} catch (Throwable $e) {
    say('ERROR: ' . $e->getMessage());
    $status = 1;
}
if ($log) {
    $text = implode("\n", $log) . "\n";
    // El mismo error se avisa una vez al dia, no en cada ejecucion.
    $mark = __DIR__ . '/.ultimo-error';
    $error = $status ? md5(preg_replace('/\d{4}-\d\d-\d\d \d\d:\d\d:\d\d|\d{8}-\d{6}/', '', $text)) : '';
    $repeated = $error !== '' && is_file($mark) && file_get_contents($mark) === $error && filemtime($mark) > time() - 86400;
    if ($dry || !$repeated) {
        echo $text;
        if (!$dry) {
            file_put_contents($mark, $error);
        }
    }
    if (!$dry) {
        file_put_contents(__DIR__ . '/registro.log', $text, FILE_APPEND);
    }
}
exit($status);
