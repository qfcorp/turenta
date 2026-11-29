<?php
/**
 * Conector con el Panel Tukán Central: operaciones de SOLO LECTURA del bot de soporte (29 nov 2026).
 * consultar_agenda: eventos del negocio con resultado.mensajes (textos de WhatsApp de 3500 letras o menos, 6 como máximo).
 * Pedido firmado como el Central (token v2 + bh + nonce), operación desconocida rechazada, solo ve su negocio y NADA cambia en la base.
 */
use TuRenta\{Altas, TukanCentralLectura, TukanCentralV2};

$db = base_limpia();
planes_de_antes($db);
$hoy = new DateTimeImmutable('today');
$d = fn(string $m) => $hoy->modify($m)->format('Y-m-d');
$SECRETO = str_repeat('cd34', 16);
putenv('TUKAN_CENTRAL_ID=turenta');
putenv("TUKAN_CENTRAL_SECRET=$SECRETO");
putenv('TUKAN_CENTRAL_URL=https://panel.prueba.ec');
putenv('TURENTA_URL=https://turenta.prueba.ec');
$b64 = fn($s) => rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
$FL = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION;
$pedir = function (string $accion, array $cuerpo, ?string $email = 'central@prueba.ec') use ($db, $SECRETO, $b64, $FL): array {
    $c = json_encode($cuerpo === [] ? new stdClass() : $cuerpo, $FL);
    $db->exec('DELETE FROM tukan_central_pedidos');
    $t = time();
    $p = ['v' => 2, 'tipo' => $accion, 'inst' => 'turenta', 'email' => $email, 'nombre' => 'Dimitry', 'rol' => 'dueno', 'iat' => $t, 'exp' => $t + 30,
          'nonce' => bin2hex(random_bytes(16)), 'bh' => $b64(hash('sha256', $c, true))];
    $a = $b64(json_encode($p, $FL));
    return (new TukanCentralV2($db))->procesar($accion, 'POST', 'application/json; charset=utf-8', $c, $a . '.' . $b64(hash_hmac('sha256', $a, $SECRETO, true)), '198.51.100.30');
};
$ej = fn(string $op, array $datos, $cli, ?string $email = 'central@prueba.ec') => $pedir('ejecutar',
    ['operacion_id' => bin2hex(random_bytes(16)), 'accion' => $op, 'cliente_id' => (string) $cli, 'datos' => $datos === [] ? new stdClass() : $datos], $email);
/** Huella de TODAS las tablas menos las de nonces y límite de pedidos (que cada pedido firmado siempre toca). */
$huella = function () use ($db): string {
    $h = [];
    foreach ($db->query("SELECT tablename FROM pg_tables WHERE schemaname = 'public' AND tablename NOT IN ('tukan_central_nonces', 'tukan_central_pedidos') ORDER BY 1")->fetchAll(PDO::FETCH_COLUMN) as $t) {
        $h[] = $t . ':' . $db->query("SELECT md5(coalesce(string_agg(x::text, '|' ORDER BY x::text), '')) FROM \"$t\" x")->fetchColumn();
    }
    return md5(implode(',', $h));
};

titulo('1. Dos negocios con eventos (uno perdido, uno cancelado y uno fuera de fechas)');
[$A] = negocio_prueba($db, 'quinta', 'Quinta Los Arrayanes');
[$B] = negocio_prueba($db, 'quinta', 'Hacienda Otra');
$ca = (int) $db->query("INSERT INTO clientes (negocio_id, nombre, telefono) VALUES ($A, 'Ana Torres', '0991112233') RETURNING id")->fetchColumn();
$cb = (int) $db->query("INSERT INTO clientes (negocio_id, nombre, telefono) VALUES ($B, 'Cliente Del Otro Negocio', '0980000000') RETURNING id")->fetchColumn();
$evt = function (int $neg, int $cli, string $cod, string $nombre, string $fecha, string $estado, float $total = 0, string $tipo = 'boda') use ($db): int {
    return (int) $db->query("INSERT INTO eventos (negocio_id, codigo, cliente_id, tipo, nombre, fecha, hora_inicio, hora_fin, invitados, estado, total)
                             VALUES ($neg, '$cod', $cli, '$tipo', '$nombre', '$fecha', '18:00', '02:00', 120, '$estado', $total) RETURNING id")->fetchColumn();
};
$e1 = $evt($A, $ca, 'EV-T-1', 'Boda de Ana y Luis', $d('+3 days'), 'confirmado', 3000);
$e2 = $evt($A, $ca, 'EV-T-2', 'Quince de Sofía', $d('+10 days'), 'cotizado', 1500, 'quince');
$e3 = $evt($A, $ca, 'EV-T-3', 'Evento Perdido', $d('+4 days'), 'perdido');
$e4 = $evt($A, $ca, 'EV-T-4', 'Evento Cancelado', $d('+5 days'), 'cancelado');
$e5 = $evt($A, $ca, 'EV-T-5', 'Boda Lejana', $d('+60 days'), 'confirmado', 2000);
$e6 = $evt($B, $cb, 'EV-T-6', 'Boda Secreta Del Otro Negocio', $d('+3 days'), 'confirmado', 9999);
$db->exec("INSERT INTO pagos (negocio_id, evento_id, tipo, monto, metodo, estado) VALUES ($A, $e1, 'evento', 1000, 'transferencia', 'confirmado')");
$antes = $huella();

titulo('2. consultar_agenda: por defecto de hoy a 14 días');
[$http, $j] = $ej('consultar_agenda', [], $A);
check('200 ok', [200, true], [$http, $j['ok'] ?? null]);
check('operación y sin_cambios', ['consultar_agenda', true, false], [$j['operacion'] ?? null, $j['sin_cambios'] ?? null, $j['repetida'] ?? null]);
$r = $j['resultado'];
check('2 eventos (sin perdido, cancelado ni el lejano)', 2, $r['total']);
check('Rango por defecto: hoy a +14', [$d('today'), $d('+14 days')], [$r['desde'], $r['hasta']]);
check('1 mensaje', 1, count($r['mensajes']));
$m = $r['mensajes'][0];
check('Título con el nombre del negocio', true, str_contains($m, 'QUINTA LOS ARRAYANES — AGENDA DE EVENTOS'));
check('Aparece la boda y el quince', [true, true], [str_contains($m, 'Boda de Ana y Luis'), str_contains($m, 'Quince de Sofía')]);
check('Saldo de la boda ($3.000 - $1.000)', true, str_contains($m, 'Total $3.000,00 · pagado $1.000,00 · saldo $2.000,00'));
check('No salen perdido, cancelado, lejano ni el otro negocio', [false, false, false, false], [str_contains($m, 'Perdido'), str_contains($m, 'Cancelado'), str_contains($m, 'Lejana'), str_contains($m, 'Secreta')]);
check('No sale el teléfono ni el enlace secreto', false, str_contains($m, '0991112233') || str_contains($m, 'token'));
check('Cada mensaje ≤ 3500', true, max(array_map('mb_strlen', $r['mensajes'])) <= 3500);
check('Lista estructurada', [$e1, $e2], array_column($r['eventos'], 'id'));
check('El cliente de la respuesta es el negocio pedido', (string) $A, $j['cliente']['id']);

titulo('3. Rango pedido, rango largo y sin datos');
[, $j] = $ej('consultar_agenda', ['desde' => $d('+50 days'), 'hasta' => $d('+70 days')], $A);
check('Rango con la boda lejana', [1, true], [$j['resultado']['total'], str_contains($j['resultado']['mensajes'][0], 'Boda Lejana')]);
[, $j] = $ej('consultar_agenda', ['desde' => $d('+70 days'), 'hasta' => $d('+50 days')], $A);
check('desde > hasta: se acomodan', [$d('+50 days'), 1], [$j['resultado']['desde'], $j['resultado']['total']]);
[, $j] = $ej('consultar_agenda', ['desde' => $d('+100 days'), 'hasta' => $d('+105 days')], $A);
check('Sin eventos: mensaje amable «No hay…»', [0, true], [$j['resultado']['total'], str_contains($j['resultado']['mensajes'][0], 'No hay eventos')]);
[, $j] = $ej('consultar_agenda', ['desde' => $d('today'), 'hasta' => $d('+400 days')], $A);
check('Rango largo se corta a 92 días', $d('+92 days'), $j['resultado']['hasta']);
[$http, $j] = $ej('consultar_agenda', ['desde' => '2026-13-45'], $A);
check('Fecha mala: 422 con campo', [422, 'invalido', 'datos.desde'], [$http, $j['codigo'], $j['campo']]);
[, $j] = $ej('consultar_agenda', [], $B);
check('El otro negocio ve solo lo suyo', [1, true, false], [$j['resultado']['total'], str_contains($j['resultado']['mensajes'][0], 'Boda Secreta'), str_contains($j['resultado']['mensajes'][0], 'Boda de Ana')]);

titulo('4. Muchos eventos: varios mensajes, ≤ 3500 letras, máximo 6');
$dBase = $hoy->modify('+1 day');
for ($i = 0; $i < 40; $i++) $evt($A, $ca, 'EV-M-' . $i, 'Evento de prueba número ' . $i . ' con un nombre bastante largo para ocupar espacio', $dBase->modify('+' . ($i % 10) . ' days')->format('Y-m-d'), 'confirmado', 1000);
[, $j] = $ej('consultar_agenda', [], $A);
$r = $j['resultado'];
check('42 eventos', 42, $r['total']);
check('Más de un mensaje y no más de 6', true, count($r['mensajes']) > 1 && count($r['mensajes']) <= 6);
check('Todos ≤ 3500', true, max(array_map('mb_strlen', $r['mensajes'])) <= 3500);
check('Entraron todos', 42, $r['incluidos']);
for ($i = 40; $i < 400; $i++) $evt($A, $ca, 'EV-M-' . $i, 'Evento de prueba número ' . $i . ' con un nombre bastante largo para ocupar espacio', $dBase->modify('+' . ($i % 10) . ' days')->format('Y-m-d'), 'confirmado', 1000);
[, $j] = $ej('consultar_agenda', [], $A);
$r = $j['resultado'];
check('Con 400: exactamente 6 mensajes', 6, count($r['mensajes']));
check('Todos ≤ 3500', true, max(array_map('mb_strlen', $r['mensajes'])) <= 3500);
check('El último avisa cuántos faltan', true, (bool) preg_match('/… y \d+ más/u', end($r['mensajes'])));
check('Total real y entraron menos', true, $r['total'] >= 400 && $r['incluidos'] < $r['total']);

titulo('5. Rechazos y nada cambia en la base');
$antes = $huella();
[$http, $j] = $ej('consultar_agenda', [], $A);
[$h2, $j2] = $ej('consultar_agenda', ['desde' => $d('+1 day')], $A);
check('Dos lecturas seguidas: 200', [200, 200], [$http, $h2]);
check('Operación desconocida: 403 no_permitido', [403, 'no_permitido', 'no_disponible'], (function () use ($ej, $A) { [$h, $x] = $ej('consultar_inventada', [], $A); return [$h, $x['codigo'], $x['detalle']['motivo'] ?? null]; })());
check('Sin cliente_id: 422', [422, 'cliente_id'], (function () use ($pedir) { [$h, $x] = $pedir('ejecutar', ['operacion_id' => bin2hex(random_bytes(16)), 'accion' => 'consultar_agenda', 'datos' => new stdClass()]); return [$h, $x['campo'] ?? null]; })());
check('Negocio que no existe: 404', [404, 'no_encontrado'], (function () use ($ej) { [$h, $x] = $ej('consultar_agenda', [], 999999); return [$h, $x['codigo']]; })());
check('Sin operacion_id: 422', [422, 'operacion_id'], (function () use ($pedir, $A) { [$h, $x] = $pedir('ejecutar', ['accion' => 'consultar_agenda', 'cliente_id' => (string) $A, 'datos' => new stdClass()]); return [$h, $x['campo'] ?? null]; })());
$db->exec("UPDATE negocios SET eliminado_en = now() WHERE id = $B");
check('Negocio en la papelera: 409', [409, 'en_papelera'], (function () use ($ej, $B) { [$h, $x] = $ej('consultar_agenda', [], $B); return [$h, $x['detalle']['motivo'] ?? null]; })());
$db->exec("UPDATE negocios SET eliminado_en = NULL WHERE id = $B");
$db->exec("INSERT INTO superadmins (nombre, email, password_hash, activo) VALUES ('Inactivo', 'inactivo@prueba.ec', 'x', false)");
$antes2 = $huella();
check('Súper usuario desactivado: 403', 403, $ej('consultar_agenda', [], $A, 'inactivo@prueba.ec')[0]);
check('Firma mala: 401', 401, (function () use ($db, $A, $b64, $FL) {
    $c = json_encode(['operacion_id' => bin2hex(random_bytes(16)), 'accion' => 'consultar_agenda', 'cliente_id' => (string) $A, 'datos' => new stdClass()], $FL);
    $t = time(); $a = $b64(json_encode(['v' => 2, 'tipo' => 'ejecutar', 'inst' => 'turenta', 'email' => 'x@y.ec', 'iat' => $t, 'exp' => $t + 30, 'nonce' => bin2hex(random_bytes(16)), 'bh' => $b64(hash('sha256', $c, true))], $FL));
    return (new TukanCentralV2($db))->procesar('ejecutar', 'POST', 'application/json', $c, $a . '.' . $b64(hash_hmac('sha256', $a, 'otra-clave-distinta-de-32-letras!!', true)), '198.51.100.31')[0];
})());
check('Nada cambió en la base (tampoco bitácora ni claves de operación ni súper usuarios)', $antes2, $huella());
check('Las lecturas no dejan filas en tukan_central_operaciones ni en registro_admin', [0, 0],
      [(int) $db->query('SELECT count(*) FROM tukan_central_operaciones')->fetchColumn(), (int) $db->query("SELECT count(*) FROM registro_admin WHERE accion LIKE '%Panel Tukán Central%'")->fetchColumn()]);

titulo('6. Capacidades y escrituras intactas');
[, $cap] = $pedir('capacidades', []);
check('capacidades lista consultar_agenda en ejecutar', true, in_array('consultar_agenda', $cap['ejecutar'], true));
check('OPERACIONES de TuRenta = lo que anuncia', TukanCentralV2::OPERACIONES, $cap['ejecutar']);
[$h, $x] = $ej('nota_interna', ['texto' => 'Sigue andando'], $A);
check('Una escritura sigue igual (nota_interna): 200 y bitácora', [200, 1], [$h, (int) $db->query("SELECT count(*) FROM registro_admin WHERE accion LIKE '%nota%' OR accion LIKE '%Nota%'")->fetchColumn() >= 1 ? 1 : 0]);
