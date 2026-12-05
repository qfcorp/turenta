<?php
/**
 * Diseño del panel del SUPERADMINISTRADOR con la identidad gráfica común de Tukán (29 nov 2026): barra de arriba del color del
 * programa + menú lateral azul noche con secciones y emojis (en celular: botón ☰). Kit: public/assets/tukan-ui.css y tukan-ui.js
 * (idénticos en todos los programas); lo propio del panel de súper usuario: public/assets/tukan-super.css (botones del Inicio).
 * @var string $contenido @var string $titulo @var ?array $admin
 */
$rutaActual = (string) ($_GET['r'] ?? '');
// Menú: una sola definición (secciones con emoji). Las pantallas que cuelgan de una opción la dejan marcada.
$padreAdmin = ['admin_negocio' => 'admin_negocios', 'admin_demo_correo' => 'admin_nuevo'];
$activaAdmin = $padreAdmin[$rutaActual] ?? $rutaActual;
$gruposAdmin = [
    'Principal' => [['admin', '📊', 'Resumen'], ['admin_negocios', '🏢', 'Negocios'], ['admin_nuevo', '➕', 'Nueva demo']],
    'Configuración' => [['admin_planes', '💳', 'Planes y precios'], ['admin_faq', '❓', 'Preguntas IA']],
];
$avisos = tomar_avisos();
// Si entró desde el Panel Tukán Central, botón para volver allá
$volverCentral = (!empty($_SESSION['desde_central']) && \TuRenta\TukanCentral::config()) ? \TuRenta\TukanCentral::urlCentral() : null;
?>
<!doctype html>
<html lang="<?= e(tukan_idioma_actual()) ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="theme-color" content="#6B2D3C">
<meta name="robots" content="noindex">
<title><?= e($titulo) ?></title>
<link rel="stylesheet" href="/assets/app.css?v=<?= filemtime(RAIZ . '/public/assets/app.css') ?>">
<?php foreach (glob(RAIZ . '/public/assets/mod_*.css') ?: [] as $css): ?>
<link rel="stylesheet" href="/assets/<?= e(basename($css)) ?>?v=<?= filemtime($css) ?>">
<?php endforeach; ?>
<link rel="stylesheet" href="/assets/tukan-ui.css?v=<?= filemtime(RAIZ . '/public/assets/tukan-ui.css') ?>">
<link rel="stylesheet" href="/assets/tukan-super.css?v=<?= filemtime(RAIZ . '/public/assets/tukan-super.css') ?>">
<style>:root{ --tk-color:#6B2D3C; --tk-color-claro:#D4A857; --tk-color-texto:#FFFFFF; }</style>
</head>
<body class="<?= $admin ? 'tk tk-super con-sesion' : 'admin' ?>">
<?php if ($admin): ?>
<header class="tk-arriba">
    <div style="display:flex;align-items:center;gap:10px;min-width:0">
        <button class="tk-boton-menu" type="button" aria-label="Abrir el menú" aria-expanded="false">☰</button>
        <a class="tk-marca" href="<?= e(url('admin')) ?>"><span class="tk-logo" aria-hidden="true">Tk</span>
            <span><b>Panel Tukán</b><small>TuRenta · super administrador</small></span></a>
    </div>
    <div class="tk-usuario"><span class="tk-nombre">👤 <?= e($admin['nombre']) ?></span><span class="tk-rol">Súper usuario</span><?= tukan_idioma_selector() ?><a class="tk-salir" href="<?= e(url('admin_salir')) ?>">Salir</a></div>
</header>
<div class="tk-cuerpo">
    <nav class="tk-menu" aria-label="Menú del panel">
        <?php if ($volverCentral): ?><a class="tk-menu-central" href="<?= e($volverCentral) ?>">← Panel Tukán</a><?php endif; ?>
        <?php foreach ($gruposAdmin as $grupo => $opciones): if (!$opciones) continue; ?>
            <div class="tk-menu-titulo"><?= e($grupo) ?></div>
            <?php foreach ($opciones as [$r, $ico, $texto]): ?>
                <a href="<?= e(url($r)) ?>"<?= $activaAdmin === $r ? ' class="activo"' : '' ?><?= $rutaActual === $r ? ' aria-current="page"' : '' ?>><span class="tk-ico" aria-hidden="true"><?= $ico ?></span> <?= e($texto) ?></a>
            <?php endforeach; ?>
        <?php endforeach; ?>
        <a class="tk-menu-salir" href="<?= e(url('admin_salir')) ?>"><span class="tk-ico" aria-hidden="true">🚪</span> Cerrar sesión</a>
    </nav>
    <div class="tk-fondo-menu"></div>
    <main class="tk-contenido" id="contenido">
        <?php foreach ($avisos as $a): ?>
            <p class="tk-aviso <?= $a['tipo'] === 'error' ? 'mal' : 'ok' ?> aviso aviso-<?= e($a['tipo']) ?>" role="status"><?= e($a['texto']) ?></p>
        <?php endforeach; ?>
        <?= $contenido ?>
    </main>
</div>
<?php else: ?>
<main class="principal admin-principal" id="contenido">   <?php /* entrar (sin sesión): sin menú, igual que antes */ ?>
    <?php foreach ($avisos as $a): ?>
        <p class="aviso aviso-<?= e($a['tipo']) ?>" role="status"><?= e($a['texto']) ?></p>
    <?php endforeach; ?>
    <?= $contenido ?>
</main>
<?php endif; ?>
<script src="/assets/tukan-ui.js?v=<?= filemtime(RAIZ . '/public/assets/tukan-ui.js') ?>" defer></script>
<?= idioma_js() ?>
<script src="/assets/app.js?v=<?= filemtime(RAIZ . '/public/assets/app.js') ?>" defer></script>
<script src="/assets/mod_modulos.js?v=<?= filemtime(RAIZ . '/public/assets/mod_modulos.js') ?>" defer></script>
</body>
</html>
