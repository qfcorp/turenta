<?php
declare(strict_types=1);
/**
 * Arma los diccionarios de TuRenta (idiomas/en.php, fr.php, pt.php, it.php) a partir de idiomas/xx.json
 * (texto en español => traducción). Revisa que {n} y {s} coincidan y que no falte ninguna clave de idiomas/claves.txt.
 *   php bin/idiomas.php            arma los cuatro
 *   php bin/idiomas.php --revisar  solo dice lo que falta (no escribe)
 * Cómo agregar textos nuevos: docs/IDIOMAS.md.
 */
if (PHP_SAPI !== 'cli') exit;
$dir = dirname(__DIR__) . '/idiomas';
$claves = array_values(array_filter(array_map(fn($l) => rtrim($l, "\r\n"), file("$dir/claves.txt") ?: []), fn($l) => trim($l) !== ''));
$soloRevisar = in_array('--revisar', $argv, true);
$malo = 0;
foreach (['en', 'fr', 'pt', 'it'] as $l) {
    $f = "$dir/$l.json";
    if (!is_file($f)) { echo "$l: falta $l.json\n"; $malo++; continue; }
    $d = json_decode((string) file_get_contents($f), true);
    if (!is_array($d)) { echo "$l: $l.json no es un JSON válido\n"; $malo++; continue; }
    $faltan = array_values(array_filter($claves, fn($k) => !isset($d[$k]) || trim((string) $d[$k]) === ''));
    $mal = [];
    foreach ($d as $es => $tr) {
        foreach (['{n}', '{s}'] as $p) if (substr_count((string) $es, $p) !== substr_count((string) $tr, $p)) $mal[] = $es;
    }
    echo "$l: " . count($d) . ' textos' . ($faltan ? ', faltan ' . count($faltan) : '') . ($mal ? ', {n}/{s} distintos en ' . count($mal) : '') . "\n";
    foreach (array_slice(array_unique($mal), 0, 10) as $m) echo "   {n}/{s}: $m\n";
    foreach (array_slice($faltan, 0, 10) as $m) echo "   falta: $m\n";
    if ($mal) { $malo++; continue; }
    if (!$soloRevisar) {
        ksort($d, SORT_STRING);
        file_put_contents("$dir/$l.php", "<?php\n// Diccionario de TuRenta: $l (lo arma bin/idiomas.php desde idiomas/$l.json; no se edita a mano)\nreturn " . var_export($d, true) . ";\n");
    }
}
exit($malo ? 1 : 0);
