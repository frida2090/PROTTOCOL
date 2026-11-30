<?php
declare(strict_types=1);

function roleMenuItems(string $role): array
{
    $menuItems = [
        'estudiante' => [
            'inicio' => ['label' => 'Inicio', 'url' => 'panelAlumno.php'],
            'perfil' => ['label' => 'Datos personales', 'url' => 'panelAlumno.php?modal=perfil'],
            'tramites' => ['label' => 'Trámites', 'url' => 'panelAlumno.php?modal=tramites'],
            'formatos' => ['label' => 'Formatos', 'url' => 'panelAlumno.php?modal=formatos'],
            'calendario' => ['label' => 'Calendario', 'url' => 'calendario.php'],
            'avisos' => ['label' => 'Avisos', 'url' => 'panelAlumno.php'],
        ],
        'profesor' => [
            'inicio' => ['label' => 'Inicio', 'url' => 'panelProfesor.php'],   
            'perfil' => ['label' => 'Datos personales', 'url' => 'panelProfesor.php?modal=perfil'],
            'revisiones' => ['label' => 'Revisiones asignadas', 'url' => 'panelProfesor.php?modal=revisiones'],
            'dictamen'   => ['label' => 'Registrar dictamen', 'url' => 'panelProfesor.php?modal=dictamen'],
            'calendario' => ['label' => 'Calendario', 'url' => 'calendario.php']
           
        ],
        'miembroCatt' => [
            'inicio' => ['label' => 'Inicio', 'url' => 'panelMiembroCatt.php'],
            'perfil' => ['label' => 'Datos personales', 'url' => 'panelMiembroCatt.php?modal=perfil'],
            'revisiones' => ['label' => 'Revisiones asignadas', 'url' => 'panelMiembroCatt.php?modal=revisiones'],
            'equipos' => ['label' => 'Asignar equipos TT', 'url' => 'panelMiembroCatt.php?modal=equipos'],
            'asignar_academicos' => ['label' => 'Asignar Director y Seguimiento', 'url' => 'panelMiembroCatt.php?modal=asignar_academicos'],
            'calendario' => ['label' => 'Calendario', 'url' => 'calendario.php'],
            'actividad' => ['label' => 'Nueva Actividad', 'url' => 'calendario.php#nueva-actividad']
        ],
        'admin' => [
            'inicio'   => ['label' => 'Inicio', 'url' => 'panelAdmin.php'],
            'perfil'   => ['label' => 'Datos personales', 'url' => 'panelAdmin.php?modal=perfil'],
            'usuarios' => ['label' => 'Usuarios', 'url' => 'panelAdmin.php?modal=usuarios'],
        ],
    ];

    return $menuItems[$role] ?? $menuItems['estudiante'];
}


function renderSidebar(string $active = 'inicio'): void{
    $user = currentUser();
    if(!$user){
        echo '<p>Usuario no autenticado.</p>';
        return;
    }

    $items = roleMenuItems($user['rol']);
    ?>

    <aside class="dashboard-sidebar"> 
        <div class="sidebar-brand">
            <span class="sidebar-badge">CATT</span>
            <div class="sidebar-user">
                <strong>Panel</strong>
                <small><?=e(ucfirst($user['rol'])) ?? 'Usuario'?></small>
            </div>
        </div>

        <nav class="dashboard-nav" aria-label="Menu lateral">
            <?php foreach ($items as $key => $item): ?>
                <a class="dashboard-link <?= $active === $key ? 'active' : '' ?>" href="<?= e($item['url']) ?>">
                    <span><?= e($item['label']) ?></span>
                </a>
            <?php endforeach; ?>
        </nav>

        <div class="sidebar-user-info">
                <p>Sesion Activa:</p>
                <strong><?= e(fullName($user)) ?: 'Usuario' ?></strong>
                <strong><?= e($user['correo']) ?? 'Correo' ?></strong>
        </div>    
    </aside>
    <?php
}
?>