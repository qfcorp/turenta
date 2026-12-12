<?php
declare(strict_types=1);

/**
 * Acortador (YOURLS) SIMULADO para probar «🔗 Achicar enlaces» por la web (php -S 127.0.0.1:PUERTO tests/acortador_simulado.php).
 * Imita yourls-api.php: revisa la firma (TKA_SIM_TOKEN), contesta «shorturl» con la palabra pedida y «db-stats».
 * Nunca se llama al acortador de verdad en las pruebas.
 */
$json = function (int $c, array $d): never { http_response_code($c); header('Content-Type: application/json; charset=utf-8'); echo json_encode($d); exit; };
if ((string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) !== '/yourls-api.php') $json(404, ['message' => 'no']);
if (($_POST['signature'] ?? '') !== getenv('TKA_SIM_TOKEN')) $json(403, ['message' => 'Please log in']);
if (($_POST['action'] ?? '') === 'db-stats') $json(200, ['db-stats' => ['total_links' => 0]]);
if (($_POST['action'] ?? '') === 'shorturl') $json(200, ['status' => 'success', 'url' => ['keyword' => (string) ($_POST['keyword'] ?? ''), 'url' => (string) ($_POST['url'] ?? '')]]);
$json(400, ['message' => 'accion']);
