#!/usr/bin/env bash
# Bienvenida de Tukán en TuRenta (11 dic 2026): el saludo con el botón de WhatsApp en las pantallas internas, con el servidor de PHP y curl (sin navegador).
# Comprueba: dueño y administrador de un negocio nuevo SÍ lo ven (id="tkb" y wa.me/593983662181); el vendedor no; entrar no; el negocio de ejemplo del
# revisor de Google no; un negocio viejo (más de 30 días) no; con el módulo apagado no; la app de Google Play SÍ.
# Uso: PGPASSWORD=prueba bash tests/prueba_web_bienvenida.sh
# Variables: DB (base de prueba, se borra; debe contener «prueba»), DB_USER (por defecto «turenta»), DB_HOST (127.0.0.1), DB_PORT (5432).
set -u
cd "$(dirname "$0")/.."
DB=${DB:-turenta_bienvenida_prueba}
case "$DB" in *prueba*) ;; *) echo "La base debe llamarse *prueba*"; exit 1;; esac
DBU=${DB_USER:-turenta}; DBH=${DB_HOST:-127.0.0.1}; DBP=${DB_PORT:-5432}
export PGPASSWORD=${PGPASSWORD:-prueba}
TMP=$(mktemp -d)
libre() { php -r '$s = stream_socket_server("tcp://127.0.0.1:0"); $n = stream_socket_get_name($s, false); echo substr($n, strrpos($n, ":") + 1);'; }
PF=$(libre)
PID=
trap '[ -n "$PID" ] && kill "$PID" 2>/dev/null; rm -rf "$TMP"' EXIT
OK=0; FALLAS=0
check() { if [ "$2" == "$3" ]; then OK=$((OK+1)); echo "  OK    $1"; else FALLAS=$((FALLAS+1)); echo "  FALLA $1 — esperado [$2], salió [$3]"; fi; }
sql() { psql -h "$DBH" -p "$DBP" -U "$DBU" -d "$DB" -tAqc "$1"; }
cuenta() { grep -o 'id="tkb"' "$TMP/pag.html" | wc -l | tr -d ' '; }

psql -h "$DBH" -p "$DBP" -U "$DBU" -d postgres -qc "DROP DATABASE IF EXISTS $DB" > /dev/null 2>&1
psql -h "$DBH" -p "$DBP" -U "$DBU" -d postgres -qc "CREATE DATABASE $DB" > /dev/null || { echo "ERROR: no se pudo crear la base $DB"; exit 1; }
psql -h "$DBH" -p "$DBP" -U "$DBU" -d "$DB" -q -v ON_ERROR_STOP=1 -f db/schema.sql > /dev/null || { echo "ERROR en schema.sql"; exit 1; }
for m in db/migraciones/*.sql; do psql -h "$DBH" -p "$DBP" -U "$DBU" -d "$DB" -q -v ON_ERROR_STOP=1 -f "$m" > /dev/null 2>&1 || { echo "ERROR en $m"; exit 1; }; done
export TURENTA_DB_HOST=$DBH TURENTA_DB_PORT=$DBP TURENTA_DB_NAME=$DB TURENTA_DB_USER=$DBU TURENTA_DB_PASS=$PGPASSWORD
export TURENTA_UPLOADS=$TMP/uploads TURENTA_AVISOS=$TMP/avisos TURENTA_URL=http://127.0.0.1:$PF TUKAN_IA_ENV=/no/existe TUKAN_CORREO_ENV=/no/existe
mkdir -p "$TMP/uploads"
php -r '
require "tests/base.php";
$db = \TuRenta\Db::conectar();
$alta = new \TuRenta\Altas($db);
$a = $alta->crearNegocioConDueno("Quinta Nueva", "Dueña Nueva", "0990000000", "nueva@bienvenida.test", "claveSegura1", "quinta", "Quito", "super");
$b = $alta->crearNegocioConDueno(\TuRenta\DemoGoogle::NEGOCIO, "Revisor", "0990000000", \TuRenta\DemoGoogle::CORREO, "claveSegura1", "quinta", "Quito", "super");
$h = password_hash("claveSegura1", PASSWORD_DEFAULT);
$ins = $db->prepare("INSERT INTO usuarios (negocio_id, nombre, email, password_hash, rol) VALUES (?,?,?,?,?)");
$ins->execute([$a["negocio_id"], "Vera Vendedora", "vendedora@bienvenida.test", $h, "vendedor"]);
$ins->execute([$a["negocio_id"], "Ana Admin", "admin@bienvenida.test", $h, "admin"]);
' > /dev/null || { echo "ERROR preparando los datos"; exit 1; }
php -d error_reporting=E_ALL -d display_errors=0 -d log_errors=1 -d error_log="$TMP/php.log" -S "127.0.0.1:$PF" -t public tests/router.php > "$TMP/servidor.log" 2>&1 & PID=$!
for _ in $(seq 1 60); do curl -s -o /dev/null "http://127.0.0.1:$PF/?r=login" && break; sleep 0.1; done
BASE="http://127.0.0.1:$PF"

# entrar CORREO → deja la sesión en $TMP/jar
entrar() {
  rm -f "$TMP/jar"
  curl -s -c "$TMP/jar" -b "$TMP/jar" -o "$TMP/pag.html" "$BASE/?r=login"
  local t; t=$(grep -o 'name="csrf" value="[^"]*"' "$TMP/pag.html" | head -1 | sed 's/.*value="//;s/"$//')
  curl -s -c "$TMP/jar" -b "$TMP/jar" -o /dev/null --data-urlencode "csrf=$t" --data-urlencode "email=$1" --data-urlencode "clave=claveSegura1" "$BASE/?r=login"
}
pagina() { curl -s -c "$TMP/jar" -b "$TMP/jar" -o "$TMP/pag.html" -w "%{http_code}" "$BASE/?r=$1"; }

echo "== la pieza"
php src/tukan_bienvenida.php probar | grep -q "BIENVENIDA: FUNCIONA" && check "php src/tukan_bienvenida.php probar" ok ok || check "php src/tukan_bienvenida.php probar" ok falla
if [ -f ../tukan-central/compartido/tukan_bienvenida.php ]; then
  cmp -s src/tukan_bienvenida.php ../tukan-central/compartido/tukan_bienvenida.php && check "Es igual a la de tukan-central (sin cambios)" ok ok || check "Es igual a la de tukan-central (sin cambios)" ok distinta
fi

echo "== dueño y administrador de un negocio nuevo"
entrar nueva@bienvenida.test
check "Inicio del dueño" 200 "$(pagina inicio)"
check "Trae la ventana (una sola vez)" 1 "$(cuenta)"
grep -q "wa.me/593983662181" "$TMP/pag.html" && check "Con el botón al WhatsApp de Tukán" ok ok || check "Con el botón al WhatsApp de Tukán" ok falta
grep -q "Bienvenido a TuRenta" "$TMP/pag.html" && check "Dice TuRenta" ok ok || check "Dice TuRenta" ok falta
entrar admin@bienvenida.test
check "Inicio del administrador" 200 "$(pagina inicio)"
check "El administrador la ve" 1 "$(cuenta)"

echo "== la app de Google Play también (es soporte, no una compra)"
check "Inicio con ?app=play" 200 "$(pagina 'inicio&app=play')"
check "En la app de Android sale" 1 "$(cuenta)"

echo "== quién no la ve"
entrar vendedora@bienvenida.test
check "Inicio del vendedor" 200 "$(pagina inicio)"
check "El vendedor no" 0 "$(cuenta)"
entrar "$(sql "SELECT email FROM usuarios WHERE negocio_id = (SELECT id FROM negocios WHERE nombre LIKE 'Quinta Ejemplo Google%') AND rol = 'dueno' LIMIT 1")"
check "Inicio del revisor de Google" 200 "$(pagina inicio)"
check "El negocio de ejemplo del revisor no" 0 "$(cuenta)"
rm -f "$TMP/jar"
check "Pantalla de entrar" 200 "$(pagina login)"
check "Sin saludo en entrar" 0 "$(cuenta)"

echo "== negocio viejo y módulo apagado"
sql "UPDATE negocios SET creado_en = now() - interval '40 days' WHERE nombre = 'Quinta Nueva'" > /dev/null
entrar nueva@bienvenida.test
check "Inicio del negocio de hace 40 días" 200 "$(pagina inicio)"
check "No sale" 0 "$(cuenta)"
sql "UPDATE negocios SET creado_en = now() - interval '25 days' WHERE nombre = 'Quinta Nueva'" > /dev/null
check "A los 25 días sí" 200 "$(pagina inicio)"
check "Sale" 1 "$(cuenta)"
# En demo todo está encendido (Modulos::estado); lo apagado por Tukán cuenta cuando el negocio ya pagó
sql "UPDATE negocios SET estado = 'activo', activo_hasta = current_date + 30, modulos_quitados = 'bienvenida_tukan' WHERE nombre = 'Quinta Nueva'" > /dev/null
check "Con el módulo apagado" 200 "$(pagina inicio)"
check "No sale" 0 "$(cuenta)"

echo "== avisos de PHP"
[ -f "$TMP/php.log" ] && sed -i '/in Unknown on line 0/d' "$TMP/php.log"
if [ -s "$TMP/php.log" ]; then FALLAS=$((FALLAS+1)); echo "  FALLA avisos de PHP:"; sed 's/^\[[^]]*\] //' "$TMP/php.log" | sort | uniq -c | head; else OK=$((OK+1)); echo "  OK    Sin avisos de PHP"; fi
echo "Correctas: $OK · Fallas: $FALLAS"
[ "$FALLAS" -eq 0 ]
