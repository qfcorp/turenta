<?php
/**
 * Bienvenida de Tukán (11 dic 2026): el módulo «bienvenida_tukan» existe y va en todos los planes (también en uno con lista corta) y el saludo sale
 * para el dueño de un negocio recién creado (30 días), con el módulo encendido. Las demás pantallas (vendedor, cuenta vieja, módulo apagado, revisor
 * de Google): tests/prueba_web_bienvenida.sh.
 */
use TuRenta\Modulos;

$er = error_reporting(E_ALL & ~E_WARNING);   // el arranque vuelve a definir RAIZ (ya la definió base.php): solo ese aviso
require_once RAIZ . '/app/bootstrap.php';   // la configuración de la Bienvenida vive en el arranque del programa
error_reporting($er);

$db = base_limpia();

titulo('1. El módulo');
check('Está en el catálogo, con su emoji y sin precio', ['Bienvenida de Tukán', '👋'], [Modulos::CATALOGO['bienvenida_tukan'][0] ?? null, Modulos::CATALOGO['bienvenida_tukan'][1] ?? null]);
check('Va en INCLUIDOS_EN_TODOS', true, in_array('bienvenida_tukan', Modulos::INCLUIDOS_EN_TODOS, true));
check('No se ofrece a la venta (aLaVenta lo saca)', false, isset(Modulos::aLaVenta(Modulos::CATALOGO)['bienvenida_tukan']));
$planes = (new Modulos($db))->planes();
foreach ($planes as $codigo => $p) check("El plan «{$codigo}» lo trae", true, in_array('bienvenida_tukan', $p['modulos'], true));
[$nid, $dueno] = negocio_prueba($db, 'esencial', 'Quinta Nueva');
check('Un negocio con el plan de lista corta lo tiene encendido', true, (new Modulos($db))->activo($nid, 'bienvenida_tukan'));

titulo('2. El saludo');
$_SESSION['usuario_id'] = (int) $dueno['id'];
$h = tukan_bienvenida_html();
check('El dueño de un negocio nuevo ve la ventana', true, str_contains($h, 'id="tkb"'));
check('Con el botón al WhatsApp de Tukán', true, str_contains($h, 'wa.me/593983662181'));
check('Dice TuRenta', true, str_contains($h, 'TuRenta'));
tukan_bienvenida_config(['ahora' => fn() => time() + 25 * 86400]);
check('A los 25 días todavía sale', true, str_contains(tukan_bienvenida_html(), 'id="tkb"'));
tukan_bienvenida_config(['ahora' => fn() => time() + 40 * 86400]);
check('A los 40 días no', '', tukan_bienvenida_html());
tukan_bienvenida_config(['ahora' => null]);
$_SESSION['admin_viendo'] = 1;
check('El súper usuario mirando el negocio no', '', tukan_bienvenida_html());
unset($_SESSION['admin_viendo']);
$_SESSION = [];
check('Sin sesión no', '', tukan_bienvenida_html());
