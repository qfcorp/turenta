<?php
/**
 * Achicar enlaces (12 dic 2026): src/tukan_acortador.php conectado a TuRenta. El acortador es FALSO siempre:
 * - en este proceso con la opción 'http' de la pieza (correos);
 * - por la web, con un sitio de prueba (php -S) y el acortador simulado tests/acortador_simulado.php (otro php -S): la pantalla
 *   ?r=acortador, el CSRF, el menú y el módulo apagado.
 */
use TuRenta\Modulos;

$er = error_reporting(E_ALL & ~E_WARNING);   // el arranque vuelve a definir RAIZ (ya la definió base.php): solo ese aviso
require_once RAIZ . '/app/bootstrap.php';   // la configuración del acortador vive en el arranque del programa
error_reporting($er);

$db = base_limpia();
[$nid, $dueno] = negocio_prueba($db, 'esencial', 'Quinta Enlaces');
$db->prepare("UPDATE negocios SET estado = 'activo', activo_hasta = current_date + 30 WHERE id = ?")->execute([$nid]);   // pagado (en la demo se ve todo)
modulos_de(0, true);

titulo('1. El módulo');
check('Está en el catálogo, con su emoji y sin precio', ['Achicar enlaces', '🔗', 0.0], [Modulos::CATALOGO['acortador'][0] ?? null, Modulos::CATALOGO['acortador'][1] ?? null, Modulos::CATALOGO['acortador'][3] ?? null]);
check('Va en INCLUIDOS_EN_TODOS', true, in_array('acortador', Modulos::INCLUIDOS_EN_TODOS, true));
check('No se ofrece a la venta (aLaVenta lo saca)', false, isset(Modulos::aLaVenta(Modulos::CATALOGO)['acortador']));
foreach ((new Modulos($db))->planes() as $codigo => $p) check("El plan «{$codigo}» lo trae", true, in_array('acortador', $p['modulos'], true));
check('Un negocio con el plan de lista corta lo tiene encendido', true, modulo_activo($nid, 'acortador'));
check('La pantalla es del módulo', 'acortador', Modulos::RUTAS['acortador'] ?? null);
check('La pieza es la copia sin cambios (versión 1.1)', 'd2bb77135e489c7f05844770e0c3b3e0c39e6b04c409ecebd3cf784e16d702d5', hash_file('sha256', RAIZ . '/src/tukan_acortador.php'));
check('Las 2 tablas están en la migración', 2, (int) $db->query("SELECT count(*) FROM information_schema.tables WHERE table_name IN ('tukan_acortador_enlaces', 'tukan_acortador_ajustes')")->fetchColumn());
check('Traducido en los 4 idiomas (menú)', ['Shorten links', 'Raccourcir les liens', 'Encurtar links', 'Accorcia link'],
      [tukan_tr('Achicar enlaces', 'en'), tukan_tr('Achicar enlaces', 'fr'), tukan_tr('Achicar enlaces', 'pt'), tukan_tr('Achicar enlaces', 'it')]);

titulo('2. Correos (acortador falso)');
// usuario() guarda el usuario de la primera llamada del proceso: aquí la cuenta y el módulo se fijan al negocio de esta prueba
// (la configuración real se prueba por la web, en la parte 3)
$llamadas = 0;
tukan_acortador_config([
    'cliente' => fn(): ?string => (string) $nid, 'usuario' => fn(): ?string => (string) $dueno['id'],
    'activo' => fn(): bool => modulo_activo($nid, 'acortador'),
    'http' => function (array $d) use (&$llamadas): array {
        $llamadas++;
        return $d['action'] === 'db-stats' ? [200, ['db-stats' => ['total_links' => 0]]] : [200, ['status' => 'success', 'url' => ['keyword' => $d['keyword'], 'url' => $d['url']]]];
    },
]);
$largo = 'https://salon.tukanec.com/?r=portal&t=0123456789abcdef0123456789abcdef';
[$h, $t] = correo_achicado('<p>Vea su evento: <a href="' . e($largo) . '">' . e($largo) . '</a></p>', "Vea su evento: $largo");
check('Un correo con enlace largo sale achicado (HTML)', 1, preg_match('~href="https://ir\.tukansoftware\.com/[a-z2-9]{7}"~', $h));
check('… y el texto plano también', 1, preg_match('~^Vea su evento: https://ir\.tukansoftware\.com/[a-z2-9]{7}$~', $t));
check('… y queda en el historial del negocio', 1, (int) $db->query("SELECT count(*) FROM tukan_acortador_enlaces WHERE cliente_ref = '$nid' AND origen = 'auto_correo'")->fetchColumn());
$n = $llamadas;
$demo = ['programa' => 'TuRenta', 'enlace' => $largo, 'usuario' => 'ana@prueba.ec', 'clave' => 'Clave12345', 'hasta' => '20/12/2026', 'contacto' => 'Ana', 'negocio' => 'Quinta Enlaces'];
$m = \TuRenta\CorreoDemo::mensaje($demo);
[$h2, $t2] = correo_achicado($m['html'], $m['texto'], false);
check('El correo de la demo (con la contraseña) NO se achica', [$m['html'], $m['texto'], $n], [$h2, $t2, $llamadas]);
$error = null;
\TuRenta\CorreoDemo::enviar($demo, 'ana@prueba.ec', $error);   // sin /etc/tukan-correo.env: no sale, pero pasa por enviar_correo()
check('… y al enviarlo no se llama al acortador', $n, $llamadas);
check('… porque CorreoDemo pide no achicar', true, str_contains((string) file_get_contents(RAIZ . '/src/CorreoDemo.php'), "\$error, \$op, false)"));
check('Ninguna otra parte manda correos sin pasar por enviar_correo()', ['src/CorreoDemo.php'], array_values(array_map(fn($f) => substr($f, strlen(RAIZ) + 1), array_filter(
    array_merge(glob(RAIZ . '/app/paginas/*.php') ?: [], glob(RAIZ . '/app/*.php') ?: [], glob(RAIZ . '/src/*.php') ?: [], glob(RAIZ . '/bin/*.php') ?: []),
    fn($f) => !in_array(basename($f), ['tukan_correo.php', 'bootstrap.php'], true) && str_contains((string) file_get_contents($f), 'tukan_correo_enviar(')))));
$db->prepare("UPDATE negocios SET modulos_quitados = 'acortador' WHERE id = ?")->execute([$nid]);
modulos_de(0, true); modulos()->olvidar();
check('Módulo apagado: el correo sale igual', "Vea su evento: $largo", correo_achicado('', "Vea su evento: $largo")[1]);
check('Módulo apagado: sin botón en las páginas', '', tukan_acortador_html());
$db->prepare("UPDATE negocios SET modulos_quitados = '' WHERE id = ?")->execute([$nid]);
modulos_de(0, true); modulos()->olvidar();
check('Módulo encendido: el botón sale en las páginas', true, str_contains(tukan_acortador_html(), 'data-modo="barra"'));
tukan_acortador_config(['http' => null]);

titulo('3. Por la web (sitio de prueba + acortador simulado)');
$libre = function (): int { for ($i = 0; $i < 50; $i++) { $p = random_int(20000, 60000); if (!@fsockopen('127.0.0.1', $p)) return $p; } return 0; };
$PW = $libre(); $PA = $libre();
$dir = sys_get_temp_dir() . '/turenta_tka_' . getmypid();
@mkdir($dir, 0777, true);
$token = 'PruebaToken12345';
file_put_contents("$dir/acortador.env", "TUKAN_ACORTADOR_URL=http://127.0.0.1:$PA\nTUKAN_ACORTADOR_TOKEN=$token\n");
$es = [0 => ['file', '/dev/null', 'r'], 1 => ['file', "$dir/web.log", 'a'], 2 => ['file', "$dir/web.log", 'a']];
$sim = proc_open([PHP_BINARY, '-S', "127.0.0.1:$PA", RAIZ . '/tests/acortador_simulado.php'], $es, $tt, null, ['PATH' => (string) getenv('PATH'), 'TKA_SIM_TOKEN' => $token]);
$web = proc_open([PHP_BINARY, '-S', "127.0.0.1:$PW", '-t', RAIZ . '/public', RAIZ . '/tests/router.php'], $es, $tt, null,
    ['TUKAN_ACORTADOR_ENV' => "$dir/acortador.env", 'TUKAN_ACORTADOR_URL' => '', 'TUKAN_ACORTADOR_TOKEN' => ''] + getenv());
register_shutdown_function(function () use ($sim, $web, $dir) {
    foreach ([$sim, $web] as $p) if (is_resource($p)) { proc_terminate($p); proc_close($p); }
    exec('rm -rf ' . escapeshellarg($dir));
});
for ($i = 0; $i < 150 && (!@fsockopen('127.0.0.1', $PW) || !@fsockopen('127.0.0.1', $PA)); $i++) usleep(100000);
$pedir = function (string $q, ?array $post = null) use ($PW, $dir): array {
    $c = curl_init("http://127.0.0.1:$PW/?$q");
    curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEJAR => "$dir/cookies", CURLOPT_COOKIEFILE => "$dir/cookies", CURLOPT_TIMEOUT => 20]);
    if ($post !== null) curl_setopt_array($c, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => http_build_query($post), CURLOPT_HTTPHEADER => ['X-Requested-With: XMLHttpRequest']]);
    $cuerpo = (string) curl_exec($c);
    $codigo = (int) curl_getinfo($c, CURLINFO_HTTP_CODE);
    curl_close($c);
    return [$codigo, $cuerpo];
};
$csrf = fn(string $html): string => preg_match('/name="csrf" value="([^"]+)"/', $html, $m) ? html_entity_decode($m[1]) : '';
[, $html] = $pedir('r=login');
$pedir('r=login', ['csrf' => $csrf($html), 'email' => $dueno['email'], 'clave' => 'claveSegura1']);
[$c, $html] = $pedir('r=acortador');
check('GET ?r=acortador muestra la pantalla', [200, true], [$c, str_contains($html, 'id="tka-form"')]);
check('… dentro del diseño, con el menú «🔗 Achicar enlaces»', true, str_contains($html, 'class="lateral"') && str_contains($html, 'href="/?r=acortador"') && str_contains($html, '🔗 Achicar enlaces'));
check('… con los Ajustes para el dueño', true, str_contains($html, 'id="tka-ajustes"'));
check('El botón bajo las cajas de texto va antes de </body>', true, (bool) preg_match('~data-modo="barra".*</body>~s', $html));
[$c, $j] = $pedir('r=acortador', ['accion' => 'achicar', 'url' => 'https://salon.tukanec.com/?r=portal&t=abcdefabcdefabcdefabcdefabcdef12']);
check('POST sin CSRF: rechazado con JSON 403', [403, false], [$c, json_decode($j, true)['ok'] ?? null]);
$tok = preg_match('~data-url="/\?r=acortador" data-csrf="([^"]+)"~', $html, $m)   // el de la pieza (la campanita de Avisos trae el suyo)
       ? html_entity_decode($m[1]) : '';
[$c, $j] = $pedir('r=acortador', ['csrf' => $tok, 'accion' => 'achicar', 'url' => 'https://salon.tukanec.com/?r=portal&t=abcdefabcdefabcdefabcdefabcdef12', 'dominio' => 'ir.qfcorp.pro']);
$r = json_decode($j, true) ?: [];
check('POST con CSRF: achica (acortador simulado)', [200, true, 1], [$c, $r['ok'] ?? null, preg_match('~^https://ir\.qfcorp\.pro/[a-z2-9]{7}$~', (string) ($r['corto'] ?? ''))]);
check('… y queda en el historial del negocio', 1, (int) $db->query("SELECT count(*) FROM tukan_acortador_enlaces WHERE cliente_ref = '$nid' AND url_larga LIKE '%abcdef12' AND origen = 'manual'")->fetchColumn());
[$c, $html] = $pedir('r=mas');
check('Más (celular): el enlace «🔗 Achicar enlaces»', [200, true], [$c, substr_count($html, 'href="/?r=acortador"') >= 2]);
[$c, $html] = $pedir('r=inicio');
check('Inicio: menú «🔗 Achicar enlaces» y botón de las cajas', [200, true, true], [$c, str_contains($html, 'href="/?r=acortador"'), str_contains($html, 'data-modo="barra"')]);
$db->prepare("UPDATE negocios SET modulos_quitados = 'acortador' WHERE id = ?")->execute([$nid]);
[$c, $html] = $pedir('r=inicio');
check('Módulo apagado: sin menú ni botón', [200, false, false], [$c, str_contains($html, 'href="/?r=acortador"'), str_contains($html, 'data-modo="barra"')]);
[$c, $html] = $pedir('r=acortador');
check('Módulo apagado: sin pantalla («no está en tu plan»)', [403, false, true], [$c, str_contains($html, 'id="tka-form"'), str_contains($html, 'Este módulo no está en tu plan')]);
$db->prepare("UPDATE negocios SET modulos_quitados = '' WHERE id = ?")->execute([$nid]);
$pedir('r=salir');
[$c, $html] = $pedir('r=login');
check('La pantalla de ingreso no trae el botón', [200, false], [$c, str_contains($html, 'data-modo="barra"')]);
[$c] = $pedir('r=acortador');
check('Sin sesión no se abre (va al ingreso)', 302, $c);
$slug = (string) $db->query("SELECT slug FROM negocios WHERE id = $nid")->fetchColumn();
[$c, $html] = $pedir('r=sitio&s=' . rawurlencode($slug));
check('La página pública del negocio abre', 200, $c);
check('La página pública del negocio no trae el botón', false, str_contains($html, 'data-modo="barra"'));
check('El sitio de prueba no dejó avisos de PHP', [], array_values(array_filter(explode("\n", (string) @file_get_contents("$dir/web.log")), fn($l) => preg_match('/PHP (Warning|Notice|Deprecated|Fatal)|Stack trace/', $l))));
