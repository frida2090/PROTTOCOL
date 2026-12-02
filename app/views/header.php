<?php
require_once __DIR__ . '/../auth.php';
require_once __DIR__ . '/../notificaciones.php';
require_once __DIR__ . '/../../config/database.php';
$user = currentUser();
$flash = consumeFlash();
$notificaciones = $user ? obtenerNotificacionesUsuario(database(), (int) $user['id']) : [];
$notificacionesNoLeidas = $user ? contarNoLeidas(database(), (int) $user['id']) : 0;
$pageTitle = $pageTitle ?? 'CATT';
$rolPrincipal = strtolower((string) ($user['rol'] ?? ''));
$rolesUsuario = is_array($user['roles'] ?? null)
    ? array_map(static fn ($rol): string => strtolower((string) $rol), $user['roles'])
    : [];
$esCatt = in_array($rolPrincipal, ['miembrocatt', 'catt', 'jefeacademia'], true)
    || (bool) array_intersect($rolesUsuario, ['miembrocatt', 'catt', 'jefeacademia']);
$esAlumno = in_array('estudiante', $rolesUsuario, true);
$esDirectorOSinodal = (bool) array_intersect($rolesUsuario, ['director', 'sinodal']);
$esProfesorSeguimiento = in_array('profesor_seguimiento', $rolesUsuario, true);
$userPanelUrl = $user ? match ($rolPrincipal) {
        'estudiante' => 'panelAlumno.php',
        'profesor', 'director', 'sinodal', 'profesor_seguimiento' => 'panelProfesor.php',
        'miembrocatt', 'catt', 'jefeacademia' => 'panelMiembroCatt.php',
        'admin' => 'panelAdmin.php',
        default => 'calendario.php',
    }
    : 'calendario.php';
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
            <?php if ($esCatt): ?>
                <div class="nav-dropdown" data-nav-dropdown>
                    <button class="nav-dropdown-toggle" type="button" aria-expanded="false" aria-controls="nav-catt-menu">Gestión CATT <span aria-hidden="true">⌄</span></button>
                    <div class="nav-dropdown-menu" id="nav-catt-menu">
                        <a href="panelMiembroCatt.php">Panel CATT</a>
                        <a href="panelMiembroCatt.php?modal=revisiones">Autorizar TT</a>
                        <a href="panelMiembroCatt.php?modal=numero_tt">Liberar TT</a>
                        <a href="panelMiembroCatt.php?modal=asignar_academicos">Asignar Director y Seguimiento</a>
                    </div>
                </div>
                <div class="nav-dropdown" data-nav-dropdown>
                    <button class="nav-dropdown-toggle" type="button" aria-expanded="false" aria-controls="nav-catt-formularios-menu">Formularios <span aria-hidden="true">⌄</span></button>
                    <div class="nav-dropdown-menu" id="nav-catt-formularios-menu">
                        <a href="formulario1.php">Formulario 1</a>
                        <a href="acuseReporteTecnico.php">Acuse final</a>
                        <a href="seguimientoTT.php">Seguimiento TT</a>
                    </div>
                </div>
            <?php endif; ?>
            <?php if (!$esCatt && $esAlumno): ?>
                <div class="nav-dropdown" data-nav-dropdown>
                    <button class="nav-dropdown-toggle" type="button" aria-expanded="false" aria-controls="nav-alumno-menu">Mis Trámites <span aria-hidden="true">⌄</span></button>
                    <div class="nav-dropdown-menu" id="nav-alumno-menu">
                        <a href="formulario1.php">Formulario 1</a>
                        <a href="acuseReporteTecnico.php">Acuse final</a>
                        <a href="seguimientoTT.php">Seguimiento TT</a>
                    </div>
                </div>
            <?php endif; ?>
            <?php if (!$esCatt && $esDirectorOSinodal): ?>
                <div class="nav-dropdown" data-nav-dropdown>
                    <button class="nav-dropdown-toggle" type="button" aria-expanded="false" aria-controls="nav-revisiones-menu">Firmas y Revisiones <span aria-hidden="true">⌄</span></button>
                    <div class="nav-dropdown-menu" id="nav-revisiones-menu">
                        <a href="formulario1.php">Formulario 1</a>
                        <a href="acuseReporteTecnico.php">Acuse final</a>
                    </div>
                </div>
            <?php endif; ?>
            <?php if (!$esCatt && $esProfesorSeguimiento): ?>
                <div class="nav-dropdown" data-nav-dropdown>
                    <button class="nav-dropdown-toggle" type="button" aria-expanded="false" aria-controls="nav-seguimiento-menu">Seguimiento y Firmas <span aria-hidden="true">⌄</span></button>
                    <div class="nav-dropdown-menu" id="nav-seguimiento-menu">
                        <a href="seguimientoTT.php">Seguimiento TT</a>
                        <a href="formulario1.php">Formulario 1</a>
                        <a href="acuseReporteTecnico.php">Acuse final</a>
                    </div>
                </div>
            <?php endif; ?>
            <a href="directorio.php">Directorio académico</a>
            <a class="user-chip" href="<?= e($userPanelUrl) ?>" title="Abrir mi panel"><?= e(fullName($user)) ?></a>
            <div class="nav-dropdown notification-dropdown" data-nav-dropdown>
                <button class="nav-dropdown-toggle notification-toggle" type="button" aria-expanded="false" aria-controls="nav-notifications-menu" aria-label="Notificaciones">
                    <svg aria-hidden="true" viewBox="0 0 24 24" focusable="false"><path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4" /></svg>
                    <span class="notification-label">Notificaciones</span>
                    <?php if ($notificacionesNoLeidas > 0): ?><span class="notification-badge"><?= $notificacionesNoLeidas > 99 ? '99+' : $notificacionesNoLeidas ?></span><?php endif; ?>
                </button>
                <div class="nav-dropdown-menu notification-menu" id="nav-notifications-menu">
                    <div class="notification-menu-heading">
                        <strong>Notificaciones recientes</strong>
                        <?php if ($notificacionesNoLeidas > 0): ?>
                            <form method="post" action="notificaciones_accion.php">
                                <?= csrfField() ?>
                                <input type="hidden" name="action" value="marcar_todas">
                                <input type="hidden" name="return_to" value="<?= e(basename((string) ($_SERVER['SCRIPT_NAME'] ?? 'calendario.php'))) ?>">
                                <button class="notification-mark-all" type="submit">Marcar todas como leídas</button>
                            </form>
                        <?php endif; ?>
                    </div>
                    <?php if (!$notificaciones): ?>
                        <p class="notification-empty">No tienes notificaciones.</p>
                    <?php else: ?>
                        <?php foreach ($notificaciones as $notificacion): ?>
                            <?php $claseNotificacion = (int) $notificacion['leida'] === 1 ? 'is-read' : 'is-unread'; ?>
                            <?php if (!empty($notificacion['url_destino'])): ?>
                                <a class="notification-item <?= e($claseNotificacion) ?>" href="notificaciones_accion.php?action=abrir&amp;id=<?= (int) $notificacion['id'] ?>">
                                    <span class="notification-item-heading">
                                        <strong><?= e($notificacion['titulo']) ?></strong>
                                        <small><?= e(str_replace('_', ' ', (string) $notificacion['tipo'])) ?></small>
                                    </span>
                                    <span><?= e($notificacion['mensaje']) ?></span>
                                    <time datetime="<?= e((string) $notificacion['created_at']) ?>"><?= e((string) $notificacion['created_at']) ?></time>
                                </a>
                            <?php else: ?>
                                <div class="notification-item <?= e($claseNotificacion) ?>">
                                    <span class="notification-item-heading">
                                        <strong><?= e($notificacion['titulo']) ?></strong>
                                        <small><?= e(str_replace('_', ' ', (string) $notificacion['tipo'])) ?></small>
                                    </span>
                                    <span><?= e($notificacion['mensaje']) ?></span>
                                    <time datetime="<?= e((string) $notificacion['created_at']) ?>"><?= e((string) $notificacion['created_at']) ?></time>
                                </div>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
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
