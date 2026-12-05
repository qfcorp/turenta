#!/usr/bin/env bash
# Avisos de Tukán en TuRenta, de punta a punta con un navegador de verdad (Chromium con Playwright) y un Panel Tukán Central DE PRUEBA
# (el de ../tukan-central, con "php -S"; sin internet). Comprueba: la ventana al entrar (una por día), la campanita, la franja, el urgente,
# quién NO los ve (vendedor, consulta, sin sesión, cuenta de ejemplo del revisor de Google, app de Google Play, súper usuario mirando),
# el módulo «avisos_tukan» apagado, que no se ofrezca a la venta (Mi plan, pedir demo) y el Panel caído.
# Uso: PGPASSWORD=prueba bash tests/prueba_web_avisos.sh [carpeta de capturas]
# Variables: TUKAN_CENTRAL_DIR (carpeta de tukan-central, por defecto ../tukan-central), DB (base de prueba, se borra; su nombre debe contener «prueba»).
set -u
cd "$(dirname "$0")/.."
RAIZ=$(pwd)
CENTRAL=${TUKAN_CENTRAL_DIR:-$RAIZ/../tukan-central}
[ -f "$CENTRAL/compartido/tukan_avisos.php" ] || { echo "No encuentro tukan-central en $CENTRAL (TUKAN_CENTRAL_DIR=...)"; exit 1; }
CENTRAL=$(cd "$CENTRAL" && pwd)
DB=${DB:-turenta_avisos_web_prueba}
case "$DB" in *prueba*) ;; *) echo "DB debe contener 'prueba'"; exit 1 ;; esac
export PGPASSWORD=${PGPASSWORD:-prueba}
TMP=$(mktemp -d)
CAPTURAS="${1:-$TMP/capturas}"; mkdir -p "$CAPTURAS"
libre() { php -r '$s = stream_socket_server("tcp://127.0.0.1:0"); $n = stream_socket_get_name($s, false); echo substr($n, strrpos($n, ":") + 1);'; }
PC=$(libre); PF=$(libre)
PIDS=()
trap 'for p in "${PIDS[@]}"; do kill "$p" 2>/dev/null; done; rm -rf "$TMP"' EXIT
esperar() { for _ in $(seq 1 60); do curl -s -o /dev/null "$1" && return 0; sleep 0.1; done; echo "No arrancó $1"; return 1; }

# --- TuRenta: base nueva (schema + migraciones), dos negocios reales (Quinta y Básico), la cuenta de ejemplo del revisor de Google y usuarios de cada rol
psql -h 127.0.0.1 -U turenta -d postgres -qc "DROP DATABASE IF EXISTS $DB" > /dev/null 2>&1
psql -h 127.0.0.1 -U turenta -d postgres -qc "CREATE DATABASE $DB" > /dev/null || { echo "ERROR: no se pudo crear la base $DB"; exit 1; }
ENTORNO="TURENTA_DB_NAME=$DB TURENTA_DB_USER=turenta TURENTA_DB_PASS=$PGPASSWORD TURENTA_UPLOADS=$TMP/uploads TURENTA_AVISOS=$TMP/avisos TURENTA_URL=http://127.0.0.1:$PF
         TUKAN_SOLO_CENTRAL=0 TUKAN_IA_ENV=/no/existe TUKAN_CORREO_ENV=/no/existe"
env $ENTORNO php -r 'require "tests/base.php"; $db = base_limpia(); $a = new TuRenta\Altas($db);
    $n1 = $a->crearNegocioConDueno("Quinta Uno", "Dueña Uno", "0990000001", "dueno1@prueba.ec", "claveSegura1", "quinta");
    $n2 = $a->crearNegocioConDueno("Salón Dos", "Dueño Dos", "0990000002", "dueno2@prueba.ec", "claveSegura1", "esencial");
    $g = $a->crearNegocioConDueno(TuRenta\DemoGoogle::NEGOCIO, "Revisor", "0990000003", TuRenta\DemoGoogle::CORREO, "claveSegura1", "quinta");
    $db->exec("UPDATE negocios SET estado = \x27activo\x27, activo_hasta = NULL, prueba_hasta = NULL WHERE id IN (" . (int) $n1["negocio_id"] . ", " . (int) $n2["negocio_id"] . ")");
    $ins = $db->prepare("INSERT INTO usuarios (negocio_id, nombre, email, password_hash, rol) VALUES (?,?,?,?,?)");
    foreach ([["admin", "Ana Administradora"], ["vendedor", "Vera Vendedora"], ["consulta", "Carla Consulta"], ["coordinador", "Cris Coordinador"]] as [$rol, $nom])
        $ins->execute([(int) $n1["negocio_id"], $nom, $rol . "@prueba.ec", password_hash("claveSegura1", PASSWORD_DEFAULT), $rol]);
    $db->prepare("INSERT INTO superadmins (nombre, email, password_hash) VALUES (?,?,?)")->execute(["Dimitry", "super@tukan.prueba", password_hash("SuperClave2026", PASSWORD_DEFAULT)]);
    echo (int) $n1["negocio_id"] . "," . (int) $n2["negocio_id"];' > "$TMP/ids.txt" 2> "$TMP/prep.err" || { echo "ERROR preparando TuRenta"; cat "$TMP/prep.err"; exit 1; }
N1=$(cut -d, -f1 "$TMP/ids.txt"); N2=$(cut -d, -f2 "$TMP/ids.txt")

# --- Panel Tukán Central de prueba: el programa con sus dos negocios y los avisos de siempre.
# (TuRenta es copia de TuEvento y el Panel todavía no tiene un tipo «turenta»: la prueba usa el tipo «tuevento»; el id real lo pone conectar_central.sh)
CID=${CENTRAL_ID_PRUEBA:-tuevento}
export TUKAN_CENTRAL_DATOS="$TMP/central" TUKAN_CENTRAL_ENV=/no/existe TELEGRAM_BOT_TOKEN=
TUKAN_CENTRAL_KEY=$(php -r "echo bin2hex(random_bytes(32));"); export TUKAN_CENTRAL_KEY
( cd "$CENTRAL" && php tests/avisos_preparar_central.php "$CID" "$N1,$N2" quinta ) > "$TMP/central.txt" || { echo "ERROR preparando el Panel de prueba"; cat "$TMP/central.txt"; exit 1; }
SECRETO=$(sed -n 1p "$TMP/central.txt")
( cd "$CENTRAL" && TUKAN_CENTRAL_URL="http://127.0.0.1:$PC" exec php -S "127.0.0.1:$PC" -t public ) > "$TMP/central.log" 2>&1 & PIDS+=($!)
CENTRAL_PID=$!
esperar "http://127.0.0.1:$PC/" || exit 1

# --- TuRenta con el conector al Panel de prueba
env $ENTORNO TUKAN_CENTRAL_ID="$CID" TUKAN_CENTRAL_SECRET="$SECRETO" TUKAN_CENTRAL_URL="http://127.0.0.1:$PC" \
  php -S "127.0.0.1:$PF" -t public tests/router.php > "$TMP/turenta.log" 2>&1 & PIDS+=($!)
esperar "http://127.0.0.1:$PF/?r=login" || exit 1

echo "== php src/tukan_avisos.php probar"
printf 'TUKAN_CENTRAL_ID=%s\nTUKAN_CENTRAL_SECRET=%s\nTUKAN_CENTRAL_URL=http://127.0.0.1:%s\n' "$CID" "$SECRETO" "$PC" > "$TMP/prueba.env"
php src/tukan_avisos.php probar "$TMP/prueba.env" "$N1" | tail -4

BASE="http://127.0.0.1:$PF" DB="$DB" N1="$N1" N2="$N2" AVISOS_DIR="$TMP/avisos" SALIDA="$CAPTURAS" CENTRAL_DB="$TMP/central/central.sqlite" CENTRAL_PID="$CENTRAL_PID" \
  python3 tests/prueba_web_avisos.py
RES=$?
if grep -qiE "fatal|warning|deprecated|notice" "$TMP/turenta.log"; then echo "AVISOS DE PHP:"; grep -hiE "fatal|warning|deprecated|notice" "$TMP/turenta.log" | sort | uniq -c | head; RES=1; else echo "Sin avisos de PHP."; fi
[ $RES -ne 0 ] && { echo "--- turenta.log"; tail -15 "$TMP/turenta.log"; echo "--- central.log"; tail -10 "$TMP/central.log"; }
exit $RES
