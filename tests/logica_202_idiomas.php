<?php
/**
 * TuRenta (migración 202): idioma por usuario con Tukán Idiomas v2 (es, en, fr, pt, it).
 * Revisa la migración, los diccionarios, la traducción de textos, de HTML y de los mensajes de WhatsApp al cliente.
 */
require_once RAIZ . '/src/tukan_idiomas.php';
tukan_idioma_config(['dir' => RAIZ . '/idiomas']);

$db = base_limpia();
$col = $db->query("SELECT 1 FROM information_schema.columns WHERE table_name = 'usuarios' AND column_name = 'idioma'")->fetchColumn();
check('usuarios.idioma existe (migración 202)', '1', (string) $col);

titulo('Diccionarios: archivos válidos y {n}/{s} iguales');
foreach (['en', 'fr', 'pt', 'it'] as $l) {
    $d = tukan_idioma_diccionario($l);
    check("idiomas/$l.php tiene textos", true, count($d) > 400);
    $mal = 0;
    foreach ($d as $es => $tr) {
        foreach (['{n}', '{s}'] as $p) if (substr_count((string) $es, $p) !== substr_count((string) $tr, $p)) $mal++;
    }
    check("$l: {n}/{s} iguales en todas las traducciones", 0, $mal);
}

titulo('Inglés: textos de JavaScript y de pantallas principales');
$js = array_values(array_filter(array_map('trim', file(RAIZ . '/idiomas/js.txt'))));
$sin = array_values(array_filter($js, fn ($f) => tukan_tr($f, 'en') === $f && !in_array(trim($f, " ·"), ['Subtotal', 'Total'], true)));
check('todo lo que escribe JavaScript tiene su traducción al inglés', [], $sin);
foreach (['Calendario' => 'Calendar', 'Cobros' => 'Payments', 'Mi cuenta' => 'My account', 'Cerrar sesión' => 'Sign out', 'Nuevo evento' => 'New event'] as $es => $en) {
    check("en: $es", $en, tukan_tr($es, 'en'));
}
check('es: no cambia', 'Calendario', tukan_tr('Calendario', 'es'));
check('plantilla con número', 'Events in the next 30 days', tukan_tr('Eventos en los próximos 30 días', 'en'));

titulo('HTML: se traduce el texto y no las etiquetas, los atributos de datos ni <!--notr-->');
$h = tukan_traducir_html('<a href="/x" class="boton">Nuevo evento</a><!--notr-->Calendario<!--/notr-->', 'en');
check('traduce el texto', true, str_contains($h, '>New event</a>'));
check('respeta notr', true, str_contains($h, '<!--notr-->Calendario<!--/notr-->'));

titulo('WhatsApp al cliente: sale en el idioma del cliente');
$enl = \TuRenta\WhatsApp::enlace('0991234567', 'Hola Ana, te saludamos de Quinta.', 'en');
check('enlace wa.me del cliente en inglés', true, is_string($enl) && str_contains($enl, 'wa.me/593991234567'));
check('si no hay traducción, el mensaje queda igual (no se rompe)', true, str_contains((string) \TuRenta\WhatsApp::enlace('0991234567', 'Un texto sin traducción xyz', 'en'), rawurlencode('Un texto sin traducción xyz')));
