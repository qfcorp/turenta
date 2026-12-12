<?php
declare(strict_types=1);

// «🔗 Achicar enlaces» (src/tukan_acortador.php; módulo «acortador», en todos los planes). GET: la pantalla dentro del diseño.
// POST: los pedidos de la pantalla y del botón debajo de las cajas de texto (JSON), con el CSRF del programa.
// La sesión y el módulo apagado los revisa public/index.php.
if (es_post()) {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    if (!hash_equals(token_csrf(), (string) ($_POST['csrf'] ?? ''))) {
        http_response_code(403);
        echo json_encode(['ok' => false, 'error' => 'La página caducó. Vuelve atrás y recarga antes de enviar.'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    echo json_encode(tukan_acortador_atender($_POST), JSON_UNESCAPED_UNICODE);
    exit;
}
vista('acortador', [], 'Achicar enlaces · TuRenta');
