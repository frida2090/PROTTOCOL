<?php
declare(strict_types=1);

require_once __DIR__ . '/../app/auth.php';
require_once __DIR__ . '/../app/notificaciones.php';
require_once __DIR__ . '/../config/database.php';

$user = currentUser();
if (!$user) {
    redirect('login.php');
}

$rutaInterna = static function (?string $ruta, string $porDefecto): string {
    if ($ruta === null || $ruta === '' || !preg_match('/^[A-Za-z0-9_./-]+(?:\?[A-Za-z0-9_.=&%-]*)?$/D', $ruta)) {
        return $porDefecto;
    }
    $partes = parse_url($ruta);
    if ($partes === false || isset($partes['scheme']) || isset($partes['host'])
        || str_starts_with($ruta, '/') || str_contains((string) ($partes['path'] ?? ''), '..')) {
        return $porDefecto;
    }
    return $ruta;
};

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'marcar_todas') {
    if (!csrfValid()) {
        http_response_code(400);
        exit('La sesión expiró. Vuelve a cargar la página e intenta de nuevo.');
    }
    marcarTodasLeidas(database(), (int) $user['id']);
    $returnTo = $_POST['return_to'] ?? null;
    redirect($rutaInterna(is_string($returnTo) ? $returnTo : null, 'calendario.php'));
}

if ($_SERVER['REQUEST_METHOD'] === 'GET' && ($_GET['action'] ?? '') === 'abrir') {
    $idEntrada = $_GET['id'] ?? null;
    $notificacionId = is_string($idEntrada) && ctype_digit($idEntrada) ? (int) $idEntrada : 0;
    $query = database()->prepare('SELECT url_destino FROM notificaciones WHERE id = ? AND usuario_id = ?');
    $query->execute([$notificacionId, (int) $user['id']]);
    $destino = $query->fetchColumn();
    if ($destino === false) {
        http_response_code(404);
        exit('La notificación no existe o no te pertenece.');
    }
    marcarComoLeida(database(), $notificacionId, (int) $user['id']);
    redirect($rutaInterna(is_string($destino) ? $destino : null, 'calendario.php'));
}

http_response_code(400);
exit('La acción de notificaciones no es válida.');
