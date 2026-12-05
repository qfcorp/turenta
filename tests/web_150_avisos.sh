# Avisos de Tukán (5 dic 2026, src/tukan_avisos.php: copia sin cambios de tukan-central/compartido): el dueño y los administradores ven la ventana
# y la campanita; vendedor, coordinador, consulta, el súper usuario, la app de Android y las páginas públicas, no. Panel caído: la página abre normal.
# Levanta un Panel de mentira (tests/avisos_panel_simulado.php) y dos sitios más del mismo programa (uno con el Panel caído, otro con TUKAN_AVISOS=0).
BASE_AV=$BASE
P_PANEL=$((${PUERTO:-8199} + 20)); P_SITIO=$((${PUERTO:-8199} + 21)); P_CAIDO=$((${PUERTO:-8199} + 22)); P_APAGADO=$((${PUERTO:-8199} + 23))
AV_ESTADO=$TMP/avisos_estado; mkdir -p "$AV_ESTADO"
AV_SECRETO=fedcba9876543210fedcba9876543210fedcba9876543210fedcba9876543210
DBENV_AV="TURENTA_DB_NAME=$DB TURENTA_DB_USER=turenta TURENTA_DB_PASS=$PGPASSWORD TURENTA_UPLOADS=$TMP/uploads"
AV_PIDS=()
AV_PHP_ERRORES=$TMP/avisos_php.log
env AV_SECRETO=$AV_SECRETO AV_ESTADO=$AV_ESTADO php -S 127.0.0.1:$P_PANEL tests/avisos_panel_simulado.php > "$TMP/avisos_panel.log" 2>&1 & AV_PIDS+=($!)
sitio_av() { # puerto carpeta-temporal url [TUKAN_AVISOS]   (la copia de avisos va en sys_get_temp_dir(): una por sitio)
  mkdir -p "$2"
  env $DBENV_AV TURENTA_URL=http://127.0.0.1:$1 TUKAN_CENTRAL_ID=turenta-av TUKAN_CENTRAL_SECRET=$AV_SECRETO TUKAN_CENTRAL_URL=$3 TUKAN_AVISOS=${4:-1} \
    TMPDIR=$2 php -d error_log="$AV_PHP_ERRORES" -S 127.0.0.1:$1 -t public tests/router.php > "$TMP/avisos_sitio_$1.log" 2>&1 & AV_PIDS+=($!)
}
sitio_av $P_SITIO "$TMP/cache1" http://127.0.0.1:$P_PANEL
sitio_av $P_CAIDO "$TMP/cache2" http://127.0.0.1:1
sitio_av $P_APAGADO "$TMP/cache3" http://127.0.0.1:$P_PANEL 0
sleep 1
trap_av() { for p in "${AV_PIDS[@]}"; do kill "$p" 2>/dev/null; done; }
JAR_BASE=$JAR

echo "1. El dueño ve la ventana y la campanita"
registrar quinta "Quinta Avisos $RANDOM"; pagar_plan quinta; NAV=$NID; EAV=$EMAIL
BASE=http://127.0.0.1:$P_SITIO
entrar "$EAV" claveSegura1
check "Inicio abre" "200" "$(get "r=inicio")"
contiene "Ventana al centro" "$TMP/pag.html" 'id="tka-ventana"'
contiene "...con el título del aviso" "$TMP/pag.html" 'Aviso de prueba Tukán'
contiene "...el texto escapado (no se ejecuta)" "$TMP/pag.html" '&lt;b&gt;prueba&lt;/b&gt;'
contiene "Campanita en la barra de arriba" "$TMP/pag.html" 'class="tka-campana"'
contiene "...con 1 sin leer" "$TMP/pag.html" 'class="tka-num">1<'
contiene "Textos de la pieza traducibles (entre notr)" "$TMP/pag.html" '<!--notr-->'
check "El Panel recibió el pedido con el cliente y el plan del negocio" "1" "$(grep -c "\"cliente\":\"$NAV\".*\"plan\":\"quinta\"" "$AV_ESTADO/pedidos.log")"
F=$(grep -o '"f":"[0-9a-f]*"' "$TMP/pag.html" | head -1 | sed 's/"f":"//;s/"//')
r=$(curl -s -b "$JAR" -c "$JAR" -H 'Content-Type: application/json' -o "$TMP/ev.json" -w "%{http_code}" --data "{\"aviso\":7,\"tipo\":\"cerrado\",\"f\":\"$F\"}" "$BASE/?tukan_avisos=evento")
check "Clic 'Entendido' llega al programa (200)" "200" "$r"
contiene "...y se manda al Panel" "$AV_ESTADO/eventos.log" '"tipo":"cerrado"'
r=$(curl -s -b "$JAR" -H 'Content-Type: application/json' -o /dev/null -w "%{http_code}" --data '{"aviso":7,"tipo":"cerrado","f":"mala"}' "$BASE/?tukan_avisos=evento")
check "Clic con clave mala: 403" "403" "$r"
r=$(curl -s -o /dev/null -w "%{http_code}" -H 'Content-Type: application/json' --data "{\"aviso\":7,\"tipo\":\"cerrado\",\"f\":\"$F\"}" "$BASE/?tukan_avisos=evento")
check "Clic sin sesión: 403" "403" "$r"
get "r=mas" > /dev/null
contiene "Otra página del panel también lleva la campanita" "$TMP/pag.html" 'class="tka-campana"'

echo "2. Quien no es dueño ni administrador no ve nada"
for rol in vendedor coordinador consulta; do
  EMR="av_$rol$RANDOM@prueba.ec"
  sql "INSERT INTO usuarios (negocio_id, nombre, email, password_hash, rol) SELECT negocio_id, 'Usuario $rol', '$EMR', password_hash, '$rol' FROM usuarios WHERE negocio_id=$NAV AND rol='dueno' LIMIT 1" > /dev/null
  entrar "$EMR" claveSegura1
  check "$rol entra" "200" "$(get "r=inicio")"
  no_contiene "$rol: sin ventana" "$TMP/pag.html" 'id="tka-ventana"'
  no_contiene "$rol: sin campanita" "$TMP/pag.html" 'tka-campana'
done
EMA="av_admin$RANDOM@prueba.ec"
sql "INSERT INTO usuarios (negocio_id, nombre, email, password_hash, rol) SELECT negocio_id, 'Admin Dos', '$EMA', password_hash, 'dueno' FROM usuarios WHERE negocio_id=$NAV AND rol='dueno' LIMIT 1" > /dev/null
sql "UPDATE usuarios SET rol='admin' WHERE email='$EMA'" > /dev/null 2>&1
entrar "$EMA" claveSegura1
get "r=inicio" > /dev/null
if [ "$(sql "SELECT rol FROM usuarios WHERE email='$EMA'")" = "admin" ]; then
  contiene "Un administrador del negocio sí la ve" "$TMP/pag.html" 'id="tka-ventana"'
else
  contiene "Otro dueño del negocio también la ve" "$TMP/pag.html" 'id="tka-ventana"'
fi
rm -f "$JAR"
check "Sin sesión (login): abre" "200" "$(get "r=login")"
no_contiene "Sin sesión: sin ventana" "$TMP/pag.html" 'id="tka-ventana"'
no_contiene "Sin sesión: sin campanita" "$TMP/pag.html" 'tka-campana'
entrar "$EAV" claveSegura1
check "App de Android (Google Play): abre" "200" "$(get "r=inicio&app=play")"
no_contiene "App de Android: sin ventana" "$TMP/pag.html" 'id="tka-ventana"'
no_contiene "App de Android: sin campanita" "$TMP/pag.html" 'tka-campana'
get "r=inicio&app=web" > /dev/null

echo "3. Urgente: ventana en cada página"
touch "$AV_ESTADO/urgente"; rm -rf "$TMP"/cache1/tukan-avisos-*
BASE=http://127.0.0.1:$P_SITIO
entrar "$EAV" claveSegura1
get "r=inicio&app=web" > /dev/null
contiene "Urgente: ventana" "$TMP/pag.html" 'id="tka-ventana"'
contiene "...que pide «Ya lo leí»" "$TMP/pag.html" 'Ya lo leí'
rm -f "$AV_ESTADO/urgente"

echo "4. Panel caído: la página abre normal"
BASE=http://127.0.0.1:$P_CAIDO
entrar "$EAV" claveSegura1
T0=$(date +%s)
check "Con el Panel caído la página abre" "200" "$(get "r=inicio")"
contiene "...con su contenido normal" "$TMP/pag.html" 'principal'
no_contiene "...sin ventana (no hay copia)" "$TMP/pag.html" 'id="tka-ventana"'
check "...y sin demorarse (menos de 8 s)" "1" "$([ $(( $(date +%s) - T0 )) -lt 8 ] && echo 1 || echo 0)"

echo "5. Apagado en el servidor (TUKAN_AVISOS=0)"
BASE=http://127.0.0.1:$P_APAGADO
entrar "$EAV" claveSegura1
check "Abre" "200" "$(get "r=inicio")"
no_contiene "Sin ventana" "$TMP/pag.html" 'id="tka-ventana"'
no_contiene "Sin campanita" "$TMP/pag.html" 'tka-campana'

echo "6. Sin errores"
BASE=$BASE_AV; JAR=$JAR_BASE
check "Sin errores de PHP en los sitios de avisos" "0" "$(cat "$TMP"/avisos_sitio_*.log "$AV_PHP_ERRORES" 2>/dev/null | grep -ciE 'fatal|warning|deprecated|notice')"
trap_av
BASE=$BASE_AV
