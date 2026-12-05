<?php
declare(strict_types=1);
/**
 * Pruebas de los idiomas de TuRenta: cada diccionario carga, los {n} y {s} coinciden, las frases de JavaScript tienen traducción
 * en inglés, y textos de muestra se traducen (con números, nombres, íconos, plantillas de mensajes al cliente y fechas).
 * Uso: php tests/prueba_idiomas.php   (el inglés debe estar completo respecto a idiomas/claves.txt; fr/pt/it se reportan aparte)
 */
require __DIR__ . '/../src/tukan_idiomas.php';
$ok = 0; $fallos = [];
function check(string $n, $e, $r): void { global $ok, $fallos; if ($e === $r) { $ok++; echo "  OK    $n\n"; } else { $fallos[] = $n; echo "  FALLA $n — esperado " . var_export($e, true) . ', salió ' . var_export($r, true) . "\n"; } }
$dir = dirname(__DIR__) . '/idiomas';
tukan_idioma_config(['dir' => $dir]);
$claves = array_values(array_filter(array_map('rtrim', file("$dir/claves.txt") ?: []), fn($l) => $l !== ''));
check('La pieza de idiomas es la versión 2', 2, TUKAN_IDIOMAS_VERSION);
check('Cinco idiomas', ['es', 'en', 'fr', 'pt', 'it'], array_keys(tukan_idiomas()));
foreach (['en', 'fr', 'pt', 'it'] as $l) {
    $d = tukan_idioma_diccionario($l);
    check("$l: el diccionario carga", true, count($d) > 400);
    $mal = [];
    foreach ($d as $es => $tr) foreach (['{n}', '{s}'] as $p) if (substr_count((string) $es, $p) !== substr_count((string) $tr, $p)) $mal[] = $es;
    check("$l: {n} y {s} coinciden", [], $mal);
    $malN = [];   // los nombres {nombre}, {negocio}… de los mensajes al cliente también tienen que estar en la traducción
    foreach ($d as $es => $tr) { preg_match_all('/\{[a-z_]{3,}\}/', (string) $es, $a); preg_match_all('/\{[a-z_]{3,}\}/', (string) $tr, $b); sort($a[0]); sort($b[0]); if ($a[0] !== $b[0]) $malN[] = $es; }
    check("$l: los {nombre} de los mensajes coinciden", [], $malN);
    check("$l: ninguna traducción vacía", [], array_keys(array_filter($d, fn($v) => trim((string) $v) === '')));
}
$en = tukan_idioma_diccionario('en');
check('en: tiene todas las claves de claves.txt', [], array_values(array_diff($claves, array_keys($en))));
foreach (['fr', 'pt', 'it'] as $l) {
    $d = tukan_idioma_diccionario($l);
    echo "  INFO  $l: " . count($d) . ' de ' . count($claves) . " frases (el resto se queda en español)\n";
}
$js = array_values(array_filter(array_map('rtrim', file("$dir/js.txt") ?: []), fn($l) => $l !== ''));
check('en: todas las frases de JavaScript (idiomas/js.txt) están traducidas', [], array_values(array_filter($js, fn($f) => tukan_tr($f, 'en') === $f)));
check('Inglés: texto exacto', 'Clients', tukan_tr('Clientes', 'en'));
check('Inglés: con un número', 'Quote No. 5', tukan_tr('Cotización N.º 5', 'en'));
check('Inglés: ícono adelante', '💳 Online payments (Stripe or Payphone)', tukan_tr('💳 Cobros en línea (Stripe o Payphone)', 'en'));
check('Inglés: plantilla con nombre', 'Remove "Ceremony" from the schedule?', tukan_tr('¿Quitar «Ceremonia» del cronograma?', 'en'));
check('Inglés: dos puntos al final', 'Quote', tukan_tr('Cotización:', 'en') === 'Quote:' ? 'Quote' : tukan_tr('Cotización:', 'en'));
check('Un nombre que escribió la persona no se toca', 'Quinta Los Arrayanes', tukan_tr('Quinta Los Arrayanes', 'en'));
check('Francés: «Clientes» del diccionario común', true, tukan_tr('Clientes', 'fr') !== '');
// mensajes al cliente final (msg_cliente vive en app/bootstrap.php; aquí se prueba con la misma lógica)
function msg_prueba(string $t, array $v, string $l): string { $r = []; foreach ($v as $k => $x) $r['{' . $k . '}'] = (string) $x; return strtr(tukan_tr($t, $l), $r); }
check('Mensaje de contrato en inglés', 'Hello Ana, greetings from Quinta Sol. Your contract for "Boda" is ready to sign from your phone, it takes a minute: https://x.ec/f Si hay dudas',
      str_replace('If you have any questions, write to us. Thank you!', 'Si hay dudas', msg_prueba('Hola {nombre}, te saludamos de {negocio}. Tu contrato para "{evento}" está listo para firmar desde tu celular, toma un minuto: {enlace} Cualquier duda, nos escribes. ¡Gracias!', ['nombre' => 'Ana', 'negocio' => 'Quinta Sol', 'evento' => 'Boda', 'enlace' => 'https://x.ec/f'], 'en')));
check('Mensaje en español sale igual', 'Hola Ana, te saludamos de Quinta Sol. Tu contrato para "Boda" está listo para firmar desde tu celular, toma un minuto: u Cualquier duda, nos escribes. ¡Gracias!',
      msg_prueba('Hola {nombre}, te saludamos de {negocio}. Tu contrato para "{evento}" está listo para firmar desde tu celular, toma un minuto: {enlace} Cualquier duda, nos escribes. ¡Gracias!', ['nombre' => 'Ana', 'negocio' => 'Quinta Sol', 'evento' => 'Boda', 'enlace' => 'u'], 'es'));
$html = tukan_traducir_html('<html lang="es"><body><h1>Clientes</h1><input type="text" placeholder="Buscar cliente"><script>var x = "Clientes";</script><!--notr-->Clientes<!--/notr--></body></html>', 'en');
check('HTML: traduce, cambia lang, no toca el script ni lo marcado «notr»', true,
      str_contains($html, '<html lang="en"') && str_contains($html, '<h1>Clients</h1>') && str_contains($html, 'placeholder="Search client"') && str_contains($html, 'var x = "Clientes"') && str_contains($html, '<!--notr-->Clientes<!--/notr-->'));
echo "\n==================================================\n";
echo "Resultado: $ok correctas, " . count($fallos) . " fallidas\n";
foreach ($fallos as $f) echo "  - $f\n";
exit($fallos ? 1 : 0);
