<?php
declare(strict_types=1);

/**
 * Arranque de TuRenta: configuración, sesión, conexión y funciones de ayuda.
 * La configuración vive en config/.env (fuera de la carpeta pública y fuera de GitHub).
 * Misma forma de trabajar que TuSalón (familia Tukán).
 */

define('RAIZ', dirname(__DIR__));
define('COOKIE_APP', 'te_app');   // cookie que deja la app de Android (?app=play)
// 1) Configuración: config/.env -> variables de entorno
$envFile = RAIZ . '/config/.env';
if (is_file($envFile)) {
    foreach (parse_ini_file($envFile, false, INI_SCANNER_RAW) ?: [] as $k => $v) {
        if (getenv($k) === false) {
            putenv("$k=$v");
        }
    }
}

// Zona horaria del programa (TuRenta en EE.UU.: TURENTA_ZONA=America/New_York en config/.env)
date_default_timezone_set(getenv('TURENTA_ZONA') ?: 'America/Guayaquil');

// Idiomas (pieza compartida de Tukán): el idioma es POR USUARIO (usuarios.idioma); el botón 🌐 lo cambia y lo guarda en su cuenta.
// Para el cliente final (portal, cotización, firma...) manda el idioma del negocio (negocios.idioma_publico, 'es' o 'en');
// index.php lo pone en $GLOBALS['turenta_idioma_negocio'] antes de empezar a traducir.
require_once __DIR__ . '/../src/tukan_idiomas.php';
tukan_idioma_config([
    'dir'       => dirname(__DIR__) . '/idiomas',
    'usuario'   => function () {
        if (empty($_SESSION['usuario_id'])) return null;
        return usuario()['idioma'] ?? null;
    },
    'guardar'   => function (string $l) {
        if (empty($_SESSION['usuario_id'])) return;
        db()->prepare('UPDATE usuarios SET idioma = ? WHERE id = ?')->execute([$l, $_SESSION['usuario_id']]);
    },
    'defecto'   => fn () => $GLOBALS['turenta_idioma_negocio'] ?? (getenv('IDIOMA_PRUEBA') ?: null),
    'faltantes' => getenv('IDIOMA_FALTANTES') ?: null,   // SOLO en pruebas
]);

// Avisos de Tukán (4 dic 2026): copia sin cambios de tukan-central/compartido/tukan_avisos.php (guía: compartido/LEEME_AVISOS.md).
// Solo los ADMINISTRADORES (el dueño y los administradores) de un negocio real ven los avisos que Dimitry escribe en el Panel Tukán Central:
// una ventana al entrar (máximo una por día) y la campanita 🔔. No los ven: el resto de roles, el súper usuario mirando un negocio,
// la cuenta de ejemplo del revisor de Google ni la app de Google Play (ahí no hay promociones del software). El módulo «avisos_tukan»
// (sin precio, en todos los planes) se apaga por negocio desde el Panel. Si el Panel no contesta todo sigue igual (lo consulta el JavaScript).
require_once __DIR__ . '/../src/tukan_avisos.php';
tukan_avisos_config([
    'dir'     => getenv('TURENTA_AVISOS') ?: dirname(__DIR__) . '/datos/avisos',   // fuera de public/, con permiso de escribir (deploy/instalar.sh la crea)
    'admin'   => function (): ?array {
        if (empty($_SESSION['usuario_id']) || !empty($_SESSION['admin_viendo']) || en_app_android()) return null;
        $u = usuario();
        if (!$u || !es_admin_total($u) || \TuRenta\DemoGoogle::esRevisor($u) || ($u['negocio'] ?? '') === \TuRenta\DemoGoogle::NEGOCIO) return null;
        return ['id' => (string) $u['id'], 'nombre' => (string) $u['nombre']];
    },
    'cliente' => function (): ?array {
        $u = usuario();
        return $u ? ['ref' => (string) $u['negocio_id'], 'plan' => (string) $u['plan_codigo']] : null;
    },
    'activo'  => fn(): bool => ($u = usuario()) !== null && modulo_activo($u, 'avisos_tukan'),   // el módulo por negocio (sin precio, en todos los planes)
]);

// Bienvenida de Tukán (11 dic 2026): copia sin cambios de tukan-central/compartido/tukan_bienvenida.php (guía: compartido/LEEME_BIENVENIDA.md).
// Cuando alguien crea una cuenta nueva (negocio creado hace 30 días o menos), el DUEÑO y los administradores ven una ventana «estamos para ayudarte en tus
// primeros pasos» con un botón al WhatsApp de Tukán y luego el botoncito «¿Ayuda?». No lo ven: el resto de roles, el súper usuario mirando un negocio
// ni la cuenta de ejemplo del revisor de Google. La app de Google Play SÍ lo muestra: es un contacto de soporte, no una compra ni una promoción.
// «creado» = negocios.creado_en. El módulo «bienvenida_tukan» (sin precio, en todos los planes) se apaga por negocio desde el Panel.
require_once __DIR__ . '/../src/tukan_bienvenida.php';
tukan_bienvenida_config([
    'programa' => 'TuRenta',
    'usuario'  => function (): ?array {
        if (empty($_SESSION['usuario_id']) || !empty($_SESSION['admin_viendo'])) return null;
        $u = usuario();
        if (!$u || !es_admin_total($u) || \TuRenta\DemoGoogle::esRevisor($u) || ($u['negocio'] ?? '') === \TuRenta\DemoGoogle::NEGOCIO) return null;
        return ['id' => (string) $u['id'], 'nombre' => (string) $u['nombre']];
    },
    'cliente'  => function (): ?array {
        $u = usuario();
        if (!$u) return null;
        $st = db()->prepare('SELECT creado_en FROM negocios WHERE id = ?');
        $st->execute([(int) $u['negocio_id']]);
        $creado = $st->fetchColumn();
        return $creado ? ['ref' => (string) $u['negocio_id'], 'nombre' => (string) $u['negocio'], 'creado' => (string) $creado] : null;
    },
    'activo'   => fn(): bool => ($u = usuario()) !== null && modulo_activo($u, 'bienvenida_tukan'),   // el módulo por negocio (sin precio, en todos los planes)
]);

// Achicar enlaces (12 dic 2026): copia sin cambios de tukan-central/compartido/tukan_acortador.php (guía: compartido/LEEME_ACORTADOR.md).
// Pantalla «🔗 Achicar enlaces» (?r=acortador), botón debajo de las cajas de texto de las páginas internas (tukan_acortador_html() en
// app/vistas/_diseno.php; no en las páginas públicas ni en los portales del cliente) y los correos que manda el programa con los enlaces
// achicados (enviar_correo(), más abajo; nunca los que llevan contraseñas o enlaces de un solo uso). Acortador propio de Tukán (YOURLS),
// datos en /etc/tukan-acortador.env; si no contesta, todo sale con el enlace largo. La cuenta es el negocio; los Ajustes, el dueño y los
// administradores. La app de Google Play también lo muestra (es una herramienta, no una venta). Módulo «acortador»: sin precio, en todos
// los planes, se apaga por negocio desde el Panel.
require_once __DIR__ . '/../src/tukan_acortador.php';
tukan_acortador_config([
    'programa'   => 'TuRenta',
    'pdo'        => fn(): PDO => db(),
    'cliente'    => fn(): ?string => ($u = usuario()) ? (string) $u['negocio_id'] : null,
    'usuario'    => fn(): ?string => ($u = usuario()) ? (string) $u['id'] : null,
    'activo'     => fn(): bool => ($u = usuario()) !== null && modulo_activo($u, 'acortador'),   // el módulo por negocio (sin precio, en todos los planes)
    'admin'      => fn(): bool => ($u = usuario()) !== null && es_admin_total($u),
    'url'        => '/?r=acortador',
    'csrf'       => fn(): string => token_csrf(), 'csrf_campo' => 'csrf',
]);

// 2) Cargar clases de src/ y librerías de composer (TCPDF para los PDF)
spl_autoload_register(function (string $clase): void {
    if (str_starts_with($clase, 'TuRenta\\')) {
        $archivo = RAIZ . '/src/' . substr($clase, 8) . '.php';
        if (is_file($archivo)) {
            require $archivo;
        }
    }
});
if (is_file(RAIZ . '/vendor/autoload.php')) {
    require RAIZ . '/vendor/autoload.php';
}

// 3) Sesión segura (el estado para el Panel Tukán Central no la necesita: define TUKAN_SIN_SESION)
if (PHP_SAPI !== 'cli') {
    if (!defined('TUKAN_SIN_SESION')) {
        session_name('turenta');
        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => '/',
            'secure'   => es_https(),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();
    }
    header('X-Frame-Options: SAMEORIGIN');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: same-origin');
    // App de Android (Google Play): abre /?r=inicio&app=play. Se recuerda con una cookie (1 año) para saber que estamos dentro de la app.
    // ?app=web la quita (para probar en un celular que tiene la app y la web a la vez).
    $appParam = (string) ($_GET['app'] ?? '');
    if ($appParam === 'play' || $appParam === 'web') {
        $play = $appParam === 'play';
        setcookie(COOKIE_APP, $play ? 'play' : '', ['expires' => $play ? time() + 60 * 60 * 24 * 365 : time() - 3600, 'path' => '/',
            'httponly' => true, 'samesite' => 'Lax', 'secure' => es_https()]);
        if ($play) $_COOKIE[COOKIE_APP] = 'play'; else unset($_COOKIE[COOKIE_APP]);
    }
}

/**
 * ¿Se está usando dentro de la app de Android (Google Play)? Ahí no se muestran precios del software, planes para comprar,
 * «Pedir cotización», «Renovar» ni enlaces para pagar el software por fuera (WhatsApp, transferencia, Payphone).
 * Lo que el LOCAL le cobra a SUS clientes (cuotas del evento, Payphone del portal) sí se ve: son servicios reales, no contenido
 * digital (ver docs/GOOGLE_PLAY.md).
 */
function en_app_android(): bool
{
    return ($_COOKIE[COOKIE_APP] ?? '') === 'play';
}

/**
 * Cobro del software con Google Play dentro de la app: APAGADO en la versión 1.0.0 (la app es solo para entrar con la cuenta que da Tukán).
 * Se prende con TURENTA_GOOGLE_PLAY_COBRO=1 en config/.env, junto con "cobroGooglePlay": true en la app (qfcorp/tukan-apps).
 * Antes hay que programar la compra y su verificación: docs/GOOGLE_PLAY.md, sección «Cobro con Google Play».
 */
function cobro_google_play(): bool
{
    return getenv('TURENTA_GOOGLE_PLAY_COBRO') === '1';
}

// ---------------------------------------------------------------------
// Funciones de ayuda
// ---------------------------------------------------------------------

function es_https(): bool
{
    return (($_SERVER['HTTPS'] ?? '') === 'on') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
}

function db(): PDO
{
    static $pdo = null;
    return $pdo ??= \TuRenta\Db::conectar();
}

/** Escapa texto para mostrarlo en HTML. */
function e(mixed $v): string
{
    return htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function url(string $ruta, array $params = []): string
{
    $q = http_build_query(array_merge(['r' => $ruta], $params));
    return '/?' . $q;
}

/** Dirección completa (para enlaces que se mandan por WhatsApp o van en un QR). */
function url_completa(string $ruta, array $params = []): string
{
    $base = rtrim((string) (getenv('TURENTA_URL') ?: ''), '/');
    if ($base === '') {
        $host = $_SERVER['HTTP_HOST'] ?? 'turenta.tukanec.com';
        $base = (es_https() || !str_starts_with($host, '127.') ? 'https://' : 'http://') . $host;
        if (str_starts_with($host, '127.') || str_starts_with($host, 'localhost')) $base = 'http://' . $host;
    }
    return $base . url($ruta, $params);
}

function redirigir(string $ruta, array $params = []): never
{
    header('Location: ' . url($ruta, $params));
    exit;
}

/** Dinero al estilo ecuatoriano: $1.234,50 */
function dinero(float|string|null $v): string
{
    $v = (float) $v;
    return ($v < 0 ? '−$' : '$') . number_format(abs($v), 2, ',', '.');
}

/**
 * Nombres de días y meses en el idioma de la página (o en el que se pida). $tipo: dias, dias_c, meses (con '' al inicio), meses_c.
 * Español es el de siempre; los otros salen de aquí para que las fechas no queden mezcladas con el idioma elegido.
 */
function nombres_fecha(string $tipo, ?string $idioma = null): array
{
    $idioma ??= function_exists('tukan_idioma_actual') ? tukan_idioma_actual() : 'es';
    static $t = [
        'es' => ['dias' => ['domingo', 'lunes', 'martes', 'miércoles', 'jueves', 'viernes', 'sábado'], 'dias_c' => ['dom', 'lun', 'mar', 'mié', 'jue', 'vie', 'sáb'],
                 'meses' => ['', 'enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'],
                 'meses_c' => ['', 'ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic']],
        'en' => ['dias' => ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'], 'dias_c' => ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'],
                 'meses' => ['', 'January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'],
                 'meses_c' => ['', 'Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec']],
        'fr' => ['dias' => ['dimanche', 'lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi'], 'dias_c' => ['dim.', 'lun.', 'mar.', 'mer.', 'jeu.', 'ven.', 'sam.'],
                 'meses' => ['', 'janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'],
                 'meses_c' => ['', 'janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.']],
        'pt' => ['dias' => ['domingo', 'segunda-feira', 'terça-feira', 'quarta-feira', 'quinta-feira', 'sexta-feira', 'sábado'], 'dias_c' => ['dom', 'seg', 'ter', 'qua', 'qui', 'sex', 'sáb'],
                 'meses' => ['', 'janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'],
                 'meses_c' => ['', 'jan', 'fev', 'mar', 'abr', 'mai', 'jun', 'jul', 'ago', 'set', 'out', 'nov', 'dez']],
        'it' => ['dias' => ['domenica', 'lunedì', 'martedì', 'mercoledì', 'giovedì', 'venerdì', 'sabato'], 'dias_c' => ['dom', 'lun', 'mar', 'mer', 'gio', 'ven', 'sab'],
                 'meses' => ['', 'gennaio', 'febbraio', 'marzo', 'aprile', 'maggio', 'giugno', 'luglio', 'agosto', 'settembre', 'ottobre', 'novembre', 'dicembre'],
                 'meses_c' => ['', 'gen', 'feb', 'mar', 'apr', 'mag', 'giu', 'lug', 'ago', 'set', 'ott', 'nov', 'dic']],
    ];
    return ($t[$idioma] ?? $t['es'])[$tipo];
}

/**
 * Fecha escrita en el idioma de la página: corta "sáb 14 nov 2026" / "Sat, Nov 14, 2026"; larga "sábado 14 de noviembre de 2026" / "Saturday, November 14, 2026".
 * $idioma: el del que va a leerla (la persona que usa la página, o el idioma del negocio si es para su cliente).
 */
function fecha_idioma(DateTimeInterface $d, bool $larga, bool $conAnio = true, bool $conDia = true, ?string $idioma = null): string
{
    $idioma ??= function_exists('tukan_idioma_actual') ? tukan_idioma_actual() : 'es';
    $dia = nombres_fecha($larga ? 'dias' : 'dias_c', $idioma)[(int) $d->format('w')];
    $mes = nombres_fecha($larga ? 'meses' : 'meses_c', $idioma)[(int) $d->format('n')];
    $j = $d->format('j');
    $y = $d->format('Y');
    if ($idioma === 'en') {
        return ($conDia ? $dia . ', ' : '') . $mes . ' ' . $j . ($conAnio ? ', ' . $y : '');
    }
    $de = in_array($idioma, ['es', 'pt'], true) && $larga ? ' de ' : ' ';
    return ($conDia ? $dia . ' ' : '') . $j . $de . $mes . ($conAnio ? $de . $y : '');
}

/** Fecha corta: "sáb 14 nov 2026" (en inglés: "Sat, Nov 14, 2026"). */
function fecha_corta(?string $fecha, bool $conAnio = true): string
{
    if (!$fecha) return '';
    return fecha_idioma(new DateTimeImmutable($fecha), false, $conAnio);
}

/** Fecha larga: "sábado 14 de noviembre de 2026" (en inglés: "Saturday, November 14, 2026"). */
function fecha_larga(?string $fecha): string
{
    if (!$fecha) return '';
    return fecha_idioma(new DateTimeImmutable($fecha), true);
}

function hora_corta(?string $hora): string
{
    return $hora ? substr($hora, 0, 5) : '';
}

function aviso(string $texto, string $tipo = 'ok'): void
{
    $_SESSION['avisos'][] = ['texto' => $texto, 'tipo' => $tipo];
}

function tomar_avisos(): array
{
    $a = $_SESSION['avisos'] ?? [];
    unset($_SESSION['avisos']);
    return $a;
}

function token_csrf(): string
{
    return $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
}

function campo_csrf(): string
{
    return '<input type="hidden" name="csrf" value="' . e(token_csrf()) . '">';
}

function verificar_csrf(): void
{
    if (!hash_equals(token_csrf(), (string) ($_POST['csrf'] ?? ''))) {
        http_response_code(400);
        exit('La página caducó. Vuelve atrás y recarga antes de enviar.');
    }
}

function es_post(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
}

/**
 * La única salida de correos del programa (src/tukan_correo.php, info@tukansoftware.com). Los enlaces largos salen achicados con el
 * acortador de Tukán (módulo «acortador» + ajuste «correos» del negocio). $achicar = false para los correos con contraseñas, códigos,
 * verificación o enlaces de un solo uso (la demo con la contraseña del dueño, src/CorreoDemo.php): esos salen siempre largos.
 */
function enviar_correo(string $para, string $asunto, string $html, string $texto, ?string &$error = null, array $opciones = [], bool $achicar = true): bool
{
    require_once RAIZ . '/src/tukan_correo.php';
    [$html, $texto] = correo_achicado($html, $texto, $achicar);
    return tukan_correo_enviar($para, $asunto, $html, $texto, $error, $opciones);
}

/** Cuerpo HTML y texto del correo como sale (con los enlaces achicados si toca). Nunca rompe: si el acortador falla, salen largos. */
function correo_achicado(string $html, string $texto, bool $achicar = true): array
{
    if (!$achicar || !function_exists('tukan_acortador_auto')) return [$html, $texto];
    return [tukan_acortador_auto_html($html, 'correo'), tukan_acortador_auto($texto, 'correo')];
}

/** Usuario con sesión iniciada (o null), con los datos de su negocio. */
function usuario(): ?array
{
    static $u = false;
    if ($u !== false) {
        return $u;
    }
    if (empty($_SESSION['usuario_id'])) {
        return $u = null;
    }
    $st = db()->prepare(
        'SELECT u.id, u.nombre, u.email, u.rol, u.negocio_id, u.telefono,
                n.nombre AS negocio, n.slug, n.plan_codigo, n.estado, n.prueba_hasta, n.activo_hasta, n.color, n.iva_pct,
                n.pausa_tipo, n.pausa_motivo, pl.nombre AS plan_nombre, u.idioma
           FROM usuarios u JOIN negocios n ON n.id = u.negocio_id JOIN planes pl ON pl.codigo = n.plan_codigo
          WHERE u.id = ? AND u.activo AND n.eliminado_en IS NULL'
    );
    $st->execute([$_SESSION['usuario_id']]);
    return $u = ($st->fetch() ?: null);
}

function requiere_sesion(): array
{
    $u = usuario();
    if (!$u) {
        redirigir('login');
    }
    return $u;
}

/** ¿El usuario puede cambiar cosas? (consulta solo mira) */
function puede_editar(array $u): bool
{
    return $u['rol'] !== 'consulta';
}

/** Dueño, administrador o vendedor: ventas, cotizaciones, contratos y cobros. */
function es_comercial(array $u): bool
{
    return in_array($u['rol'], ['dueno', 'admin', 'vendedor'], true);
}

/**
 * Dueño o administrador: el nivel más alto dentro del negocio (menú, Usuarios, Configuración, Mi plan, dinero…).
 * Úsalo para TODOS los permisos. Los administradores (máx. 4) tienen el mismo nivel que el dueño.
 */
function es_admin_total(array $u): bool
{
    return in_array($u['rol'] ?? '', ['dueno', 'admin'], true);
}

/**
 * Solo el dueño original (la cuenta registrada ante Tukán). NO es un permiso: los permisos van con es_admin_total().
 * Exclusivo del dueño: ser el contacto del negocio ante el Panel Tukán Central y no poder ser cambiado ni desactivado.
 */
function es_dueno(array $u): bool
{
    return ($u['rol'] ?? '') === 'dueno';
}

/** Corta la página si el usuario no tiene permiso. */
function exigir(bool $permitido, string $mensaje = 'Tu usuario no tiene permiso para esta acción.'): void
{
    if (!$permitido) {
        http_response_code(403);
        vista('error', ['mensaje' => $mensaje], 'Sin permiso · TuRenta');
        exit;
    }
}

/** Días que le quedan a la demo (null si ya pagó). */
function dias_prueba(array $u): ?int
{
    if ($u['estado'] !== 'prueba' || !$u['prueba_hasta']) {
        return null;
    }
    $hoy = new DateTimeImmutable('today');
    $fin = new DateTimeImmutable($u['prueba_hasta']);
    return $hoy > $fin ? -1 : (int) $hoy->diff($fin)->days;
}

/** Muestra una vista dentro del diseño general. */
function vista(string $nombre, array $datos = [], string $titulo = 'TuRenta'): void
{
    extract($datos, EXTR_SKIP);
    $u = usuario();
    ob_start();
    require RAIZ . "/app/vistas/$nombre.php";
    $contenido = ob_get_clean();
    require RAIZ . '/app/vistas/_diseno.php';
}

/** Vista del panel del super administrador (Tukán). */
function vista_admin(string $nombre, array $datos = [], string $titulo = 'Panel Tukán'): void
{
    extract($datos, EXTR_SKIP);
    $admin = superadmin();
    ob_start();
    require RAIZ . "/app/vistas/$nombre.php";
    $contenido = ob_get_clean();
    require RAIZ . '/app/vistas/_admin.php';
}

/**
 * Vista pública (página del negocio, portal del cliente, invitación, firma), sin menú del sistema.
 * $marca = datos del negocio para pintar su nombre y color.
 */
function vista_publica(string $nombre, array $datos = [], string $titulo = 'TuRenta', ?array $marca = null): void
{
    extract($datos, EXTR_SKIP);
    ob_start();
    require RAIZ . "/app/vistas/$nombre.php";
    $contenido = ob_get_clean();
    require RAIZ . '/app/vistas/_publico.php';
}

function planes(): \TuRenta\Planes
{
    static $p = null;
    return $p ??= new \TuRenta\Planes(db());
}

/** WhatsApp de ventas de Tukán (se cambia en el panel del super administrador). */
function whatsapp_ventas(): string
{
    return planes()->ajuste('whatsapp_ventas') ?: '593983662181';
}

function precio_plan(string $codigo): string
{
    foreach (planes()->lista() as $p) {
        if ($p['codigo'] === $codigo) return dinero($p['precio_mensual']);
    }
    return '';
}

/** Super administrador con sesión (o null). */
function superadmin(): ?array
{
    static $a = false;
    if ($a !== false) return $a;
    if (empty($_SESSION['admin_id'])) return $a = null;
    $st = db()->prepare('SELECT id, nombre, email FROM superadmins WHERE id = ? AND activo');
    $st->execute([$_SESSION['admin_id']]);
    return $a = ($st->fetch() ?: null);
}

function registrar_admin(string $accion, ?int $negocioId = null): void
{
    $a = superadmin();
    db()->prepare('INSERT INTO registro_admin (admin_id, negocio_id, accion) VALUES (?,?,?)')
        ->execute([$a['id'] ?? null, $negocioId, mb_substr($accion, 0, 300)]);
}

/** Ayuda e IA del programa (src/Ia.php con la librería compartida src/tukan_ia.php). */
function ia(): \TuRenta\Ia
{
    static $i = null;
    return $i ??= new \TuRenta\Ia(db(), modulos());
}

function modulos(): \TuRenta\Modulos
{
    static $m = null;
    return $m ??= new \TuRenta\Modulos(db());
}

/** Módulos encendidos de un negocio (se calcula una vez por página; modulos_olvidar() lo vuelve a leer). */
function modulos_de(int $negocioId, bool $olvidar = false): array
{
    static $cache = [];
    if ($olvidar) { $cache = []; return []; }
    return $cache[$negocioId] ??= modulos()->activos($negocioId);
}

function modulos_olvidar(): void
{
    modulos_de(0, true);
}

/**
 * ¿El negocio tiene encendido este módulo? (Anexo B: la única pregunta que se hace en todo el programa.)
 * $negocio: el usuario (negocio_id), una fila de negocios (id) o el id. $id = '' es la base: siempre true.
 */
function modulo_activo(array|int|null $negocio, string $id): bool
{
    if ($id === '') return true;
    $nid = is_int($negocio) ? $negocio : (int) ($negocio['negocio_id'] ?? $negocio['id'] ?? 0);
    if ($nid <= 0) return false;
    return in_array($id, modulos_de($nid), true);
}

/** Si el módulo está apagado, muestra "Este módulo no está en tu plan" (403) y devuelve false. Los datos no se tocan. */
function requiere_modulo(array $u, string $id): bool
{
    if (modulo_activo($u, $id)) return true;
    http_response_code(403);
    vista('modulo_apagado', ['modulo' => $id], \TuRenta\Modulos::nombre($id) . ' · TuRenta');
    return false;
}

/** Número escrito con coma o punto -> float (o null si está vacío). */
function numero(mixed $v): ?float
{
    $v = trim((string) $v);
    if ($v === '') return null;
    $v = str_replace(' ', '', $v);
    // 1.234,50 -> 1234.50 ; 1234,50 -> 1234.50 ; 1234.50 -> 1234.50
    if (str_contains($v, ',') && str_contains($v, '.')) $v = str_replace('.', '', $v);
    elseif (preg_match('/^-?\d{1,3}(\.\d{3})+$/', $v)) $v = str_replace('.', '', $v);   // 12.000 = doce mil
    return (float) str_replace(',', '.', $v);
}

/** Texto de un campo del formulario, sin espacios a los lados. */
function campo(string $nombre, string $defecto = ''): string
{
    return trim((string) ($_POST[$nombre] ?? $defecto));
}

/** Formas de pago que se muestran en las listas. */
function metodos_pago(): array
{
    return \TuRenta\Pagos::METODOS;
}

/** Guarda en el historial del evento quién hizo qué. */
function registrar_cambio(int $negocioId, ?int $eventoId, string $accion, ?array $quien = null, ?string $nombre = null): void
{
    $quien ??= usuario();
    db()->prepare('INSERT INTO registro_cambios (negocio_id, evento_id, usuario_id, quien, accion) VALUES (?,?,?,?,?)')
        ->execute([$negocioId, $eventoId, $quien['id'] ?? null, $nombre ?? ($quien['nombre'] ?? 'Sistema'), mb_substr($accion, 0, 400)]);
}

/** IP del visitante (detrás del túnel de Cloudflare). */
function ip_visitante(): string
{
    return substr((string) ($_SERVER['HTTP_CF_CONNECTING_IP'] ?? $_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
}


// ---------------------------------------------------------------------------
// Páginas del cliente en inglés (TuRenta para negocios de EE.UU.: negocios.idioma_publico = 'en', migración 200)
// ---------------------------------------------------------------------------

function vista_publica_en(string $nombre, array $datos = [], string $titulo = 'TuRenta', ?array $marca = null): void
{
    extract($datos, EXTR_SKIP);
    ob_start();
    require RAIZ . "/app/vistas/$nombre.php";
    $contenido = ob_get_clean();
    require RAIZ . '/app/vistas/_publico_en.php';
}

/** $1,234.50 */
function dinero_en(float|string|null $v): string
{
    $v = (float) $v;
    return ($v < 0 ? '-$' : '$') . number_format(abs($v), 2, '.', ',');
}

/** Saturday, December 13, 2026 */
function fecha_en(?string $fecha, bool $larga = true): string
{
    if (!$fecha) return '';
    $t = strtotime($fecha);
    return $t === false ? '' : date($larga ? 'l, F j, Y' : 'M j, Y', $t);
}

/** 3:00 PM */
function hora_en(?string $hora): string
{
    if (!$hora) return '';
    $t = strtotime('2000-01-01 ' . substr($hora, 0, 5));
    return $t === false ? '' : date('g:i A', $t);
}

function verificar_csrf_en(): void
{
    if (!hash_equals(token_csrf(), (string) ($_POST['csrf'] ?? ''))) {
        http_response_code(400);
        exit('This page expired. Please go back, reload the page and try again.');
    }
}

/** (954) 555-0123 a partir de 19545550123 */
function telefono_en(?string $tel): string
{
    $d = (string) preg_replace('/\D/', '', (string) $tel);
    if (strlen($d) === 11 && $d[0] === '1') $d = substr($d, 1);
    return strlen($d) === 10 ? '(' . substr($d, 0, 3) . ') ' . substr($d, 3, 3) . '-' . substr($d, 6) : (string) $tel;
}

/**
 * Idioma del CLIENTE FINAL del negocio del usuario que está usando el panel: el del negocio (negocios.idioma_publico, 'es' o 'en').
 * Es el idioma de los mensajes de WhatsApp, PDF y correos que salen hacia ese cliente (no el idioma que el usuario eligió para su panel).
 * Sin sesión (tareas automáticas, pruebas) es español.
 */
function idioma_cliente(?int $negocioId = null): string
{
    static $cache = [];
    if ($negocioId === null) {
        if (PHP_SAPI === 'cli' || empty($_SESSION['usuario_id'])) return 'es';
        $negocioId = (int) (usuario()['negocio_id'] ?? 0);
    }
    if ($negocioId <= 0) return 'es';
    if (!isset($cache[$negocioId])) {
        try {
            $st = db()->prepare('SELECT idioma_publico FROM negocios WHERE id = ?');
            $st->execute([$negocioId]);
            $cache[$negocioId] = (string) $st->fetchColumn() === 'en' ? 'en' : 'es';
        } catch (Throwable) {
            $cache[$negocioId] = 'es';
        }
    }
    return $cache[$negocioId];
}

/**
 * Texto para el cliente final en SU idioma. La plantilla lleva las partes variables entre llaves ({nombre}, {negocio}…):
 * se traduce la plantilla entera con el diccionario (tukan_tr) y después se rellenan los valores. Sin traducción sale en español.
 */
function msg_cliente(string $plantilla, array $valores = [], ?string $idioma = null): string
{
    $idioma ??= idioma_cliente();
    $t = function_exists('tukan_tr') ? tukan_tr($plantilla, $idioma) : $plantilla;
    $r = [];
    foreach ($valores as $k => $v) $r['{' . $k . '}'] = (string) $v;
    return strtr($t, $r);
}

/** Frases que escribe el JavaScript (public/assets/*.js las pide con TR('...')); el diccionario las traduce. */
function idiomas_js_turenta(): array
{
    static $f = null;
    if ($f === null) {
        $a = RAIZ . '/idiomas/js.txt';
        $f = is_file($a) ? array_values(array_filter(array_map('rtrim', file($a) ?: []), fn ($l) => $l !== '')) : [];
    }
    return $f;
}
