<?php
declare(strict_types=1);

function crearNotificacion(
    PDO $pdo,
    int $usuarioId,
    string $titulo,
    string $mensaje,
    string $tipo = 'info',
    ?string $urlDestino = null
): void {
    if ($usuarioId < 1 || mb_strlen($titulo) > 150 || mb_strlen($mensaje) < 1
        || !in_array($tipo, ['info', 'accion_requerida', 'aprobado', 'rechazado'], true)
        || ($urlDestino !== null && mb_strlen($urlDestino) > 255)) {
        throw new InvalidArgumentException('Los datos de la notificación no son válidos.');
    }

    $query = $pdo->prepare(
        'INSERT INTO notificaciones (usuario_id, titulo, mensaje, tipo, url_destino) VALUES (?, ?, ?, ?, ?)'
    );
    $query->execute([$usuarioId, $titulo, $mensaje, $tipo, $urlDestino]);
}

function notificarUsuarios(
    PDO $pdo,
    array $usuarioIds,
    string $titulo,
    string $mensaje,
    string $tipo = 'info',
    ?string $urlDestino = null
): void {
    if (mb_strlen($titulo) > 150 || mb_strlen($mensaje) < 1
        || !in_array($tipo, ['info', 'accion_requerida', 'aprobado', 'rechazado'], true)
        || ($urlDestino !== null && mb_strlen($urlDestino) > 255)) {
        throw new InvalidArgumentException('Los datos de la notificación no son válidos.');
    }

    $idsNormalizados = [];
    foreach ($usuarioIds as $usuarioId) {
        if ((!is_int($usuarioId) && (!is_string($usuarioId) || !ctype_digit($usuarioId)))
            || (int) $usuarioId < 1) {
            throw new InvalidArgumentException('La lista de usuarios para notificar contiene un ID no válido.');
        }
        $idsNormalizados[] = (int) $usuarioId;
    }
    $usuarioIds = array_values(array_unique($idsNormalizados));
    if (!$usuarioIds) {
        return;
    }

    $query = $pdo->prepare(
        'INSERT INTO notificaciones (usuario_id, titulo, mensaje, tipo, url_destino) VALUES (?, ?, ?, ?, ?)'
    );
    foreach ($usuarioIds as $usuarioId) {
        $query->execute([$usuarioId, $titulo, $mensaje, $tipo, $urlDestino]);
    }
}

function obtenerNotificacionesUsuario(PDO $pdo, int $usuarioId, bool $soloNoLeidas = false, int $limite = 15): array
{
    $sql = 'SELECT id, usuario_id, titulo, mensaje, tipo, url_destino, leida, created_at '
        . 'FROM notificaciones WHERE usuario_id = ?';
    if ($soloNoLeidas) {
        $sql .= ' AND leida = 0';
    }
    $sql .= ' ORDER BY created_at DESC, id DESC LIMIT ?';
    $query = $pdo->prepare($sql);
    $query->bindValue(1, $usuarioId, PDO::PARAM_INT);
    $query->bindValue(2, max(1, min($limite, 100)), PDO::PARAM_INT);
    $query->execute();
    return $query->fetchAll();
}

function contarNoLeidas(PDO $pdo, int $usuarioId): int
{
    $query = $pdo->prepare('SELECT COUNT(*) FROM notificaciones WHERE usuario_id = ? AND leida = 0');
    $query->execute([$usuarioId]);
    return (int) $query->fetchColumn();
}

function marcarComoLeida(PDO $pdo, int $notificacionId, int $usuarioId): void
{
    $query = $pdo->prepare('UPDATE notificaciones SET leida = 1 WHERE id = ? AND usuario_id = ?');
    $query->execute([$notificacionId, $usuarioId]);
}

function marcarTodasLeidas(PDO $pdo, int $usuarioId): void
{
    $query = $pdo->prepare('UPDATE notificaciones SET leida = 1 WHERE usuario_id = ? AND leida = 0');
    $query->execute([$usuarioId]);
}

function usuariosConRoles(PDO $pdo, array $roles): array
{
    $roles = array_values(array_unique(array_filter(
        array_map('strval', $roles),
        static fn (string $rol): bool => $rol !== ''
    )));
    if (!$roles) {
        return [];
    }

    $placeholders = implode(', ', array_fill(0, count($roles), '?'));
    $query = $pdo->prepare(
        "SELECT DISTINCT UserId FROM Usuario_Roles WHERE Rol IN ({$placeholders})"
    );
    $query->execute($roles);
    return array_map('intval', $query->fetchAll(PDO::FETCH_COLUMN));
}

function usuariosDelEquipo(PDO $pdo, int $equipoId): array
{
    $query = $pdo->prepare(
        'SELECT UserId FROM Estudiante WHERE EquipoId = ? '
        . 'UNION SELECT UserId FROM Equipo_Asignacion WHERE EquipoId = ?'
    );
    $query->execute([$equipoId, $equipoId]);
    return array_map('intval', $query->fetchAll(PDO::FETCH_COLUMN));
}
