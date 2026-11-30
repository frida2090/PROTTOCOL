<?php
require_once __DIR__ . '/../auth.php';
$user = currentUser();
$flash = consumeFlash();
$pageTitle = $pageTitle ?? 'CATT';
$userPanelUrl = $user ? match ($user['rol']) {
        'estudiante'   => 'panelAlumno.php',
        'profesor'     => 'panelProfesor.php',
        'miembroCatt'  => 'panelMiembroCatt.php',
        'admin'        => 'panelAdmin.php',
        default        => 'calendario.php',
    }
    : 'calendario.php';
$rolesFormulario1 = ['estudiante', 'director', 'sinodal', 'profesor_seguimiento', 'miembroCatt', 'jefeAcademia'];
$puedeUsarFormulario1 = $user && array_intersect($user['roles'] ?? [], $rolesFormulario1);
$rolesAcuse = ['estudiante', 'director', 'sinodal', 'profesor_seguimiento', 'miembroCatt', 'jefeAcademia'];
$puedeUsarAcuse = $user && array_intersect($user['roles'] ?? [], $rolesAcuse);
$rolesSeguimiento = ['estudiante', 'profesor_seguimiento', 'miembroCatt', 'jefeAcademia'];
$puedeUsarSeguimiento = $user && array_intersect($user['roles'] ?? [], $rolesSeguimiento);
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($pageTitle) ?> | PROTTOCOL CATT</title>
    <link rel="stylesheet" href="assets/css/styles.css">
    <link rel="stylesheet" href="assets/css/responsive.css">
    <script src="assets/js/app.js" defer></script>
</head>
<body>
<header class="site-header">
    <a class="brand" href="index.php">
        <img src="assets/img/prottocol.webp" alt="Logo PROTTOCOL">
        <span>CATT <small>Actividades académicas</small></span>
    </a>
    <button class="nav-toggle" type="button" data-nav-toggle aria-controls="main-nav" aria-expanded="false" aria-label="Abrir menú"><span></span><span></span><span></span></button>
    <nav class="main-nav" id="main-nav" aria-label="Navegación principal">
        <?php if ($user): ?>
            <a href="calendario.php">Calendario</a>
            <?php if (($user['rol'] ?? '') === 'miembroCatt'): ?>
                <a href="panelMiembroCatt.php?modal=revisiones">Autorizar TT</a>
                <a href="panelMiembroCatt.php?modal=numero_tt">Liberar TT</a>
            <?php endif; ?>
            <?php if ($puedeUsarFormulario1): ?><a href="formulario1.php">Formulario 1</a><?php endif; ?>
            <?php if ($puedeUsarAcuse): ?><a href="acuseReporteTecnico.php">Acuse final</a><?php endif; ?>
            <?php if ($puedeUsarSeguimiento): ?><a href="seguimientoTT.php">Seguimiento TT</a><?php endif; ?>
            <a href="directorio.php">Directorio académico</a>
            <a class="user-chip" href="<?= e($userPanelUrl) ?>" title="Abrir mi panel"><?= e(fullName($user)) ?></a>
            <a class="nav-logout" href="logout.php">Salir</a>
        <?php else: ?>
            <a href="index.php#inicio">Inicio</a>
            <a href="index.php#procesos">Procesos</a>
            <a href="index.php#formularios">Formularios</a>
            <a href="calendario.php">Actividades</a>
            <a href="directorio.php">Docentes</a>
            <a href="login.php">Iniciar sesión</a>
            <a class="nav-register" href="registro.php">Crear cuenta</a>
        <?php endif; ?>
    </nav>
</header>
<main class="page-shell">
<?php if ($flash): ?>
    <div class="alert alert-<?= e($flash['type']) ?>" role="alert"><?= e($flash['message']) ?></div>
<?php endif; ?>
