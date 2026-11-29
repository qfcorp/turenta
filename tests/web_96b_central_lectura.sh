#!/usr/bin/env bash
# Pantallas: operaciones de SOLO LECTURA del conector con el Panel Tukán Central (bot de soporte, 29 nov 2026), por HTTP:
# POST /tukan_central.php?accion=ejecutar con X-Tukan-Token firmado (v2 + bh + nonce) y consultar_agenda -> resultado.mensajes.
# Lo corre tests/run_web.sh (sitio de prueba con TUKAN_CENTRAL_ID / _SECRET de prueba). Variables: BASE, DB, PGPASSWORD, TMP
planes_de_antes
L_ID=${TUKAN_CENTRAL_ID:-turenta-prueba}
export L_ID

# Token v2 firmado sobre el cuerpo exacto: l_token tipo archivo
l_token() {
  php -r '
  $t = time(); $cuerpo = (string) file_get_contents($argv[2]);
  $b = fn($s) => rtrim(strtr(base64_encode($s), "+/", "-_"), "=");
  $p = ["v" => 2, "tipo" => $argv[1], "inst" => getenv("L_ID"), "email" => "central@prueba.ec", "nombre" => "Central de prueba", "rol" => "dueno",
        "iat" => $t, "exp" => $t + 30, "nonce" => bin2hex(random_bytes(16)), "bh" => $b(hash("sha256", $cuerpo, true))];
  $a = $b(json_encode($p, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
  echo $a . "." . $b(hash_hmac("sha256", $a, getenv("TUKAN_CENTRAL_SECRET"), true));' -- "$@"
}
# ejecutar: l_ej operacion 'datos json' cliente_id -> código HTTP; respuesta en $TMP/l.out
l_ej() {
  local op=$1 datos=$2 cli=$3 opid; opid=$(php -r 'echo bin2hex(random_bytes(16));')
  printf '{"operacion_id":"%s","accion":"%s","cliente_id":"%s","datos":%s}' "$opid" "$op" "$cli" "$datos" > "$TMP/l_body.json"
  curl -s -o "$TMP/l.out" -w "%{http_code}" -X POST -H "Content-Type: application/json; charset=utf-8" -H "X-Tukan-Token: $(l_token ejecutar "$TMP/l_body.json")" \
       -H "CF-Connecting-IP: 198.51.100.77" --data-binary "@$TMP/l_body.json" "$BASE/tukan_central.php?accion=ejecutar"
}
l_json() {
  php -r '$v = json_decode((string) file_get_contents($argv[1]), true);
  foreach (explode(".", $argv[2]) as $k) $v = is_array($v) ? ($v[$k] ?? null) : null;
  echo is_bool($v) ? ($v ? "true" : "false") : (is_array($v) ? json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : (is_null($v) ? "null" : $v));' "$TMP/l.out" "$1"
}
huella_bd() { for t in $(sql "SELECT tablename FROM pg_tables WHERE schemaname='public' AND tablename NOT IN ('tukan_central_nonces','tukan_central_pedidos') ORDER BY 1"); do
                echo "$t $(sql "SELECT md5(coalesce(string_agg(x::text, '|' ORDER BY x::text), '')) FROM \"$t\" x")"; done | md5sum | cut -d' ' -f1; }

echo "1. Dos negocios con eventos"
registrar quinta "Quinta Lectura Uno $RANDOM"; NA=$NID
registrar quinta "Quinta Lectura Dos $RANDOM"; NB=$NID
CLA=$(sql "INSERT INTO clientes (negocio_id, nombre, telefono) VALUES ($NA, 'Ana Torres', '0991112233') RETURNING id" | head -1)
CLB=$(sql "INSERT INTO clientes (negocio_id, nombre, telefono) VALUES ($NB, 'Cliente Del Otro', '0980000000') RETURNING id" | head -1)
sql "INSERT INTO eventos (negocio_id, codigo, cliente_id, tipo, nombre, fecha, estado, total) VALUES
     ($NA, 'EV-W-1', $CLA, 'boda', 'Boda Web Uno', CURRENT_DATE + 3, 'confirmado', 3000),
     ($NA, 'EV-W-2', $CLA, 'quince', 'Quince Web Cancelado', CURRENT_DATE + 4, 'cancelado', 0),
     ($NB, 'EV-W-3', $CLB, 'boda', 'Evento Secreto Del Otro', CURRENT_DATE + 3, 'confirmado', 1)" > /dev/null
sql "DELETE FROM tukan_central_pedidos" > /dev/null

echo "2. consultar_agenda firmada por HTTP"
H0=$(huella_bd)
r=$(l_ej consultar_agenda '{}' "$NA")
check "200" "200" "$r"
check "ok, sin_cambios y no repetida" "true true false" "$(l_json ok) $(l_json sin_cambios) $(l_json repetida)"
check "1 evento (el cancelado no sale)" "1" "$(l_json resultado.total)"
contiene "mensajes[0] trae la boda" "$TMP/l.out" "Boda Web Uno"
contiene "…y el título AGENDA DE EVENTOS" "$TMP/l.out" "AGENDA DE EVENTOS"
no_contiene "No sale el evento cancelado" "$TMP/l.out" "Cancelado"
no_contiene "No sale el evento del otro negocio" "$TMP/l.out" "Secreto Del Otro"
no_contiene "No sale el teléfono del cliente" "$TMP/l.out" "0991112233"
r=$(l_ej consultar_agenda '{"desde":"2035-01-01","hasta":"2035-01-05"}' "$NA")
contiene "Sin eventos: mensaje amable «No hay…»" "$TMP/l.out" "No hay eventos"
r=$(l_ej consultar_agenda '{"desde":"mañana"}' "$NA")
check "Fecha mala: 422 con campo" "422 datos.desde" "$r $(l_json campo)"
r=$(l_ej consultar_inventada '{}' "$NA")
check "Operación desconocida: 403 no_permitido" "403 no_permitido" "$r $(l_json codigo)"
r=$(l_ej consultar_agenda '{}' 99999999)
check "Negocio que no existe: 404" "404 no_encontrado" "$r $(l_json codigo)"
check "Nada cambió en la base (ni bitácora ni claves de operación)" "$H0" "$(huella_bd)"
