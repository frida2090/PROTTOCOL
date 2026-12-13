<?php
declare(strict_types=1);

require_once __DIR__ . '/notificaciones.php';

const MAX_ARCHIVO_PROTOCOLO_BYTES = 10485760; // 10 MB
const MAX_ENTREGAS_PROTOCOLO = 2; // 1a y 2a entrega ante dictamen de sinodales

function preguntasEvaluacionProtocolo(): array
{
    return [
        1 => 'Título del TT. ¿El título corresponde al producto esperado?',
        2 => 'Resumen. ¿El resumen expresa claramente la propuesta del TT, su importancia y aplicación?',
        3 => 'Palabras clave. ¿Las palabras clave han sido clasificadas adecuadamente?',
        4 => 'Introducción. ¿La presentación del problema a resolver es comprensible?',
        5 => 'Objetivo. ¿El objetivo es preciso y relevante?',
        6 => 'Planteamiento. ¿El planteamiento del problema y la tentativa solución descrita son claros?',
        7 => 'Justificación. ¿Sus contribuciones o beneficios están completamente justificados? Originalidad, vinculación con población usuaria potencial, utilidad de los resultados, complejidad en su elaboración a nivel ingeniería, mejoramiento de lo existente, etc.',
        8 => 'Resultados o productos esperados. ¿Su viabilidad es adecuada? Tiempos, recursos humanos y materiales, alcances, costos y otros puntos que puedan impedir la culminación exitosa del trabajo.',
        9 => 'Metodología. ¿La propuesta metodológica es pertinente?',
        10 => 'Cronograma. ¿El calendario de actividades por estudiante es adecuado?',
    ];
}

function asegurarCatalogoProtocolo(PDO $db): int
{
    $existe = $db->prepare("SELECT TipoFormatoId FROM Catalogo_Formatos WHERE Clave = 'Protocolo'");
    $existe->execute();
    $id = $existe->fetchColumn();
    if ($id !== false) {
        return (int) $id;
    }
    $db->prepare("INSERT INTO Catalogo_Formatos (Clave, Nombre, FormatoEjemplo) VALUES ('Protocolo', 'Registro de protocolo', '')")
        ->execute();
    return (int) $db->lastInsertId();
}

// Ultimo formato (version vigente) del equipo.
function protocoloDelEquipo(PDO $db, int $equipoId): ?array
{
    $query = $db->prepare(
        'SELECT fs.FormatoId, fs.EquipoId, fs.Status, fs.FechaSubida, fs.Observaciones, fs.UserId AS RevisorUserId, fs.FechaRevision, cf.Nombre AS TipoFormato, '
        . '(SELECT COUNT(*) FROM Sinodal_Evaluacion se WHERE se.FormatoId = fs.FormatoId) AS TotalEvaluaciones '
        . 'FROM Formatos_Subidos fs JOIN Catalogo_Formatos cf ON cf.TipoFormatoId = fs.TipoFormatoId '
        . 'WHERE fs.EquipoId = ? ORDER BY fs.FormatoId DESC LIMIT 1'
    );
    $query->execute([$equipoId]);
    $formato = $query->fetch();
    return $formato ?: null;
}

// Historial completo de formatos subidos por un equipo (version 1, 2, ...).
function historialProtocolosDelEquipo(PDO $db, int $equipoId): array
{
    $query = $db->prepare(
        'SELECT fs.FormatoId, fs.EquipoId, fs.Status, fs.FechaSubida, fs.Observaciones, fs.UserId AS RevisorUserId, fs.FechaRevision, cf.Nombre AS TipoFormato '
        . 'FROM Formatos_Subidos fs JOIN Catalogo_Formatos cf ON cf.TipoFormatoId = fs.TipoFormatoId '
        . 'WHERE fs.EquipoId = ? ORDER BY fs.FormatoId ASC'
    );
    $query->execute([$equipoId]);
    return $query->fetchAll();
}

// Cuantas entregas del equipo llegaron a evaluacion de sinodales (v1, v2, ...).
function numeroEntregaEquipo(PDO $db, int $equipoId): int
{
    $query = $db->prepare(
        "SELECT COUNT(*) FROM Formatos_Subidos "
        . "WHERE EquipoId = ? AND Status IN ('Aprobado','RechazadoSinodales','AprobadoSinodales')"
    );
    $query->execute([$equipoId]);
    return (int) $query->fetchColumn();
}

function etiquetaEstadoProtocolo(string $status): string
{
    return match ($status) {
        'Rechazado' => 'Rechazado por la CATT',
        'Aprobado' => 'En evaluacion de sinodales',
        'RechazadoSinodales' => 'En correccion por sinodales',
        'AprobadoSinodales' => 'Aprobado',
        default => 'Pendiente de autorizacion',
    };
}

function claseEstadoProtocolo(string $status): string
{
    return match ($status) {
        'Rechazado' => 'rechazado',
        'Aprobado' => 'pendiente',
        'RechazadoSinodales' => 'correccion',
        'AprobadoSinodales' => 'aprobado',
        default => 'pendiente',
    };
}

// Protocolos que esperan la revision inicial de la CATT.
function protocolosPendientesDeRevision(PDO $db): array
{
    $query = $db->prepare(
        "SELECT fs.FormatoId, fs.EquipoId, fs.FechaSubida, et.TituloProtocolo, et.Descripcion "
        . 'FROM Formatos_Subidos fs '
        . "JOIN Catalogo_Formatos cf ON cf.TipoFormatoId = fs.TipoFormatoId AND cf.Clave = 'Protocolo' "
        . 'JOIN Equipo_TT et ON et.EquipoId = fs.EquipoId '
        . "WHERE fs.Status = 'Pendiente' ORDER BY fs.FechaSubida ASC, fs.FormatoId ASC"
    );
    $query->execute();
    return $query->fetchAll();
}

// Protocolos aprobados por los sinodales y todavia sin NumeroTT asignado.
function protocolosListosParaNumeroTT(PDO $db): array
{
    $query = $db->prepare(
        "SELECT fs.FormatoId, fs.EquipoId, fs.FechaRevision, et.TituloProtocolo, et.Descripcion "
        . 'FROM Formatos_Subidos fs '
        . "JOIN Catalogo_Formatos cf ON cf.TipoFormatoId = fs.TipoFormatoId AND cf.Clave = 'Protocolo' "
        . 'JOIN Equipo_TT et ON et.EquipoId = fs.EquipoId '
        . "LEFT JOIN TT tt ON tt.EquipoId = et.EquipoId "
        . "WHERE fs.Status = 'AprobadoSinodales' AND tt.TT_id IS NULL "
        . 'ORDER BY fs.FechaRevision ASC, fs.FormatoId ASC'
    );
    $query->execute();
    return $query->fetchAll();
}

// Sinodales que pueden asignarse a un equipo: con rol sinodal y que aún no
// estén vinculados al equipo (evita ofrecer como sinodal a un director del
// mismo protocolo o a cualquier docente ya asignado).
function sinodalesElegiblesParaEquipo(PDO $db, int $equipoId): array
{
    $query = $db->prepare(
        "SELECT u.UserId, u.Nombre, u.ApellidoPaterno, u.ApellidoMaterno "
        . 'FROM Usuarios u '
        . "JOIN Usuario_Roles ur ON ur.UserId = u.UserId AND ur.Rol = 'sinodal' "
        . 'WHERE NOT EXISTS (SELECT 1 FROM Equipo_Asignacion ea WHERE ea.EquipoId = ? AND ea.UserId = u.UserId) '
        . 'ORDER BY u.ApellidoPaterno, u.ApellidoMaterno, u.Nombre'
    );
    $query->execute([$equipoId]);
    return $query->fetchAll();
}

function profesoresSeguimientoElegiblesParaEquipo(PDO $db, int $equipoId): array
{
    $query = $db->prepare(
        'SELECT u.UserId, u.Nombre, u.ApellidoPaterno, u.ApellidoMaterno '
        . 'FROM Usuarios u '
        . "JOIN Usuario_Roles ur ON ur.UserId = u.UserId AND ur.Rol = 'profesor_seguimiento' "
        . 'WHERE NOT EXISTS ('
        . 'SELECT 1 FROM Equipo_Asignacion ea '
        . "WHERE ea.EquipoId = ? AND ea.UserId = u.UserId AND ea.Rol <> 'seguimiento'"
        . ') '
        . 'ORDER BY u.ApellidoPaterno, u.ApellidoMaterno, u.Nombre'
    );
    $query->execute([$equipoId]);
    return $query->fetchAll();
}

function directoresElegiblesParaEquipo(PDO $db, int $equipoId): array
{
    $query = $db->prepare(
        "SELECT u.UserId, u.Nombre, u.ApellidoPaterno, u.ApellidoMaterno "
        . 'FROM Usuarios u '
        . "JOIN Usuario_Roles ur ON ur.UserId = u.UserId AND ur.Rol = 'director' "
        . 'WHERE NOT EXISTS ('
        . 'SELECT 1 FROM Equipo_Asignacion ea '
        . "WHERE ea.EquipoId = ? AND ea.UserId = u.UserId AND ea.Rol <> 'director'"
        . ') '
        . 'ORDER BY u.ApellidoPaterno, u.ApellidoMaterno, u.Nombre'
    );
    $query->execute([$equipoId]);
    return $query->fetchAll();
}

function protocolosAceptadosParaAsignarAcademicos(PDO $db): array
{
    $query = $db->query(
        'SELECT tt.TT_id, tt.EquipoId, tt.NumeroTT, tt.TipoTT, tt.Titulo, tt.profesor_seguimiento_id, '
        . 'u.Nombre AS ProfesorNombre, u.ApellidoPaterno AS ProfesorApellidoPaterno, '
        . 'u.ApellidoMaterno AS ProfesorApellidoMaterno '
        . 'FROM TT tt LEFT JOIN Usuarios u ON u.UserId = tt.profesor_seguimiento_id '
        . 'WHERE EXISTS ('
        . 'SELECT 1 FROM Formatos_Subidos fs '
        . 'JOIN Catalogo_Formatos cf ON cf.TipoFormatoId = fs.TipoFormatoId AND cf.Clave = \'Protocolo\' '
        . "WHERE fs.EquipoId = tt.EquipoId AND fs.Status IN ('Aprobado', 'AprobadoSinodales') "
        . 'AND fs.FormatoId = ('
        . 'SELECT MAX(fs_ultimo.FormatoId) FROM Formatos_Subidos fs_ultimo '
        . 'JOIN Catalogo_Formatos cf_ultimo ON cf_ultimo.TipoFormatoId = fs_ultimo.TipoFormatoId '
        . "WHERE fs_ultimo.EquipoId = tt.EquipoId AND cf_ultimo.Clave = 'Protocolo'"
        . ')'
        . ') '
        . "AND (SELECT COUNT(*) FROM Equipo_Asignacion ea JOIN Usuario_Roles ur ON ur.UserId = ea.UserId AND ur.Rol = 'sinodal' "
        . "WHERE ea.EquipoId = tt.EquipoId AND ea.Rol = 'sinodal') = 3 "
        . 'ORDER BY tt.NumeroTT'
    );
    return $query->fetchAll();
}

function asignarAcademicosATt(
    PDO $db,
    int $ttId,
    array $directorIds,
    int $profesorSeguimientoId,
    int $asignadorId
): void {
    $directorIds = array_values(array_filter(
        array_map('intval', $directorIds),
        static fn (int $id): bool => $id > 0
    ));
    if (!$directorIds || count($directorIds) > 2 || $profesorSeguimientoId < 1) {
        throw new DomainException('Selecciona un director, opcionalmente un segundo director y un profesor de seguimiento.');
    }
    if (count(array_unique($directorIds)) !== count($directorIds)) {
        throw new DomainException('Selecciona personas distintas para el director y el segundo director.');
    }
    if (count(array_unique(array_merge($directorIds, [$profesorSeguimientoId]))) !== count($directorIds) + 1) {
        throw new DomainException('El profesor de seguimiento y los directores deben ser personas distintas.');
    }

    $placeholdersDirectores = implode(', ', array_fill(0, count($directorIds), '?'));
    $db->beginTransaction();
    try {
        $ttQuery = $db->prepare('SELECT EquipoId, NumeroTT FROM TT WHERE TT_id = ? FOR UPDATE');
        $ttQuery->execute([$ttId]);
        $tt = $ttQuery->fetch();
        if (!$tt) {
            throw new DomainException('El Trabajo Terminal seleccionado no existe.');
        }
        $equipoId = (int) $tt['EquipoId'];

        $protocoloQuery = $db->prepare(
            'SELECT fs.Status FROM Formatos_Subidos fs '
            . 'JOIN Catalogo_Formatos cf ON cf.TipoFormatoId = fs.TipoFormatoId AND cf.Clave = \'Protocolo\' '
            . 'WHERE fs.EquipoId = ? ORDER BY fs.FormatoId DESC LIMIT 1 FOR UPDATE'
        );
        $protocoloQuery->execute([$equipoId]);
        if (!in_array($protocoloQuery->fetchColumn(), ['Aprobado', 'AprobadoSinodales'], true)) {
            throw new DomainException('El protocolo debe estar aceptado antes de asignar sus académicos.');
        }

        $sinodalesQuery = $db->prepare(
            "SELECT ea.UserId FROM Equipo_Asignacion ea "
            . "JOIN Usuario_Roles ur ON ur.UserId = ea.UserId AND ur.Rol = 'sinodal' "
            . "WHERE ea.EquipoId = ? AND ea.Rol = 'sinodal' FOR UPDATE"
        );
        $sinodalesQuery->execute([$equipoId]);
        if (count($sinodalesQuery->fetchAll()) !== 3) {
            throw new DomainException('El protocolo debe tener exactamente tres sinodales asignados.');
        }

        $directoresQuery = $db->prepare(
            "SELECT UserId FROM Usuario_Roles WHERE Rol = 'director' AND UserId IN ({$placeholdersDirectores}) FOR UPDATE"
        );
        $directoresQuery->execute($directorIds);
        if (count($directoresQuery->fetchAll()) !== count($directorIds)) {
            throw new DomainException('Todos los directores seleccionados deben tener el rol de director.');
        }

        $profesorQuery = $db->prepare(
            "SELECT UserId FROM Usuario_Roles WHERE UserId = ? AND Rol = 'profesor_seguimiento' FOR UPDATE"
        );
        $profesorQuery->execute([$profesorSeguimientoId]);
        if ($profesorQuery->fetchColumn() === false) {
            throw new DomainException('El usuario seleccionado no tiene el rol de profesor de seguimiento.');
        }

        $asignacionesIds = array_merge($directorIds, [$profesorSeguimientoId]);
        $placeholdersAsignaciones = implode(', ', array_fill(0, count($asignacionesIds), '?'));
        $asignacionesQuery = $db->prepare(
            "SELECT UserId, Rol FROM Equipo_Asignacion WHERE EquipoId = ? AND UserId IN ({$placeholdersAsignaciones}) FOR UPDATE"
        );
        $asignacionesQuery->execute(array_merge([$equipoId], $asignacionesIds));
        $rolesEsperados = array_fill_keys($directorIds, 'director');
        $rolesEsperados[$profesorSeguimientoId] = 'seguimiento';
        foreach ($asignacionesQuery->fetchAll() as $asignacion) {
            if ($asignacion['Rol'] !== $rolesEsperados[(int) $asignacion['UserId']]) {
                throw new DomainException('Un docente seleccionado ya tiene otro rol asignado en este equipo.');
            }
        }

        $vinculoQuery = $db->prepare(
            'SELECT COUNT(*) FROM EmpleadoEquipo WHERE UserId = ? AND EquipoId = ?'
        );
        $totalEquiposQuery = $db->prepare('SELECT COUNT(*) FROM EmpleadoEquipo WHERE UserId = ?');
        foreach ($asignacionesIds as $docenteId) {
            $vinculoQuery->execute([$docenteId, $equipoId]);
            if ((int) $vinculoQuery->fetchColumn() > 0) {
                continue;
            }
            $totalEquiposQuery->execute([$docenteId]);
            if ((int) $totalEquiposQuery->fetchColumn() >= MAX_EQUIPOS_POR_DOCENTE) {
                throw new DomainException('Un docente seleccionado ya alcanzó el máximo de ' . MAX_EQUIPOS_POR_DOCENTE . ' equipos.');
            }
        }

        $anterioresQuery = $db->prepare(
            "SELECT UserId FROM Equipo_Asignacion WHERE EquipoId = ? AND Rol IN ('director', 'seguimiento') FOR UPDATE"
        );
        $anterioresQuery->execute([$equipoId]);
        $anteriores = array_map('intval', $anterioresQuery->fetchAll(PDO::FETCH_COLUMN));
        $db->prepare(
            "DELETE FROM Equipo_Asignacion WHERE EquipoId = ? AND Rol IN ('director', 'seguimiento')"
        )->execute([$equipoId]);

        $insertarAsignacion = $db->prepare(
            'INSERT INTO Equipo_Asignacion (EquipoId, UserId, Rol, AsignadoPorUserId) VALUES (?, ?, ?, ?)'
        );
        foreach ($directorIds as $directorId) {
            $insertarAsignacion->execute([$equipoId, $directorId, 'director', $asignadorId]);
        }
        $insertarAsignacion->execute([$equipoId, $profesorSeguimientoId, 'seguimiento', $asignadorId]);

        $vincularDocente = $db->prepare('INSERT IGNORE INTO EmpleadoEquipo (UserId, EquipoId) VALUES (?, ?)');
        foreach ($asignacionesIds as $docenteId) {
            $vincularDocente->execute([$docenteId, $equipoId]);
        }

        $asignacionesNuevas = array_fill_keys($asignacionesIds, true);
        $limpiarVinculo = $db->prepare(
            'DELETE FROM EmpleadoEquipo WHERE UserId = ? AND EquipoId = ? '
            . 'AND NOT EXISTS (SELECT 1 FROM Equipo_Asignacion WHERE UserId = ? AND EquipoId = ?)'
        );
        foreach ($anteriores as $anteriorId) {
            if (!isset($asignacionesNuevas[$anteriorId])) {
                $limpiarVinculo->execute([$anteriorId, $equipoId, $anteriorId, $equipoId]);
            }
        }

        $db->prepare('UPDATE TT SET profesor_seguimiento_id = ? WHERE TT_id = ?')
            ->execute([$profesorSeguimientoId, $ttId]);
        notificarUsuarios(
            $db,
            usuariosDelEquipo($db, $equipoId),
            'Asignaciones académicas actualizadas',
            'La CATT actualizó las asignaciones académicas del TT ' . $tt['NumeroTT'] . '.',
            'info',
            'seguimientoTT.php?id=' . $ttId
        );
        $db->commit();
    } catch (Throwable $exception) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        throw $exception;
    }
}

// Evaluaciones de sinodales de un formato (dictamen, observaciones, fecha).
function agregarRespuestasEvaluaciones(PDO $db, array $evaluaciones): array
{
    $respuestas = $db->prepare('SELECT NumeroPregunta, Respuesta, Observaciones FROM Sinodal_Evaluacion_Detalle WHERE EvalId = ? ORDER BY NumeroPregunta');
    foreach ($evaluaciones as &$evaluacion) {
        $respuestas->execute([(int) $evaluacion['EvalId']]);
        $evaluacion['Respuestas'] = $respuestas->fetchAll();
    }
    unset($evaluacion);
    return $evaluaciones;
}

function evaluacionesDeFormato(PDO $db, int $formatoId, bool $incluirRespuestas = true): array
{
    $query = $db->prepare(
        'SELECT se.EvalId, se.FormatoId, se.UserId, se.Dictamen, se.Observaciones, se.FechaRevision, '
        . 'u.Nombre, u.ApellidoPaterno, u.ApellidoMaterno, u.Email, em.NumeroEmpleado, ad.Nombre AS DeptNombre, ac.Nombre AS AcadNombre '
        . 'FROM Sinodal_Evaluacion se '
        . 'JOIN Usuarios u ON u.UserId = se.UserId '
        . 'LEFT JOIN Empleado em ON em.UserId = u.UserId '
        . 'LEFT JOIN Academia_Departamento ad ON ad.DeptId = em.DeptId '
        . 'LEFT JOIN Academia ac ON ac.AcadId = ad.AcadId '
        . 'WHERE se.FormatoId = ? '
        . 'ORDER BY se.FechaRevision ASC, se.EvalId ASC'
    );
    $query->execute([$formatoId]);
    $evaluaciones = $query->fetchAll();
    return $incluirRespuestas ? agregarRespuestasEvaluaciones($db, $evaluaciones) : $evaluaciones;
}

// Evaluaciones de todos los formatos de un equipo (por version).
function evaluacionesDeEquipo(PDO $db, int $equipoId): array
{
    $query = $db->prepare(
        'SELECT se.EvalId, se.FormatoId, se.UserId, se.Dictamen, se.Observaciones, se.FechaRevision, '
        . 'u.Nombre, u.ApellidoPaterno, u.ApellidoMaterno '
        . 'FROM Sinodal_Evaluacion se '
        . 'JOIN Usuarios u ON u.UserId = se.UserId '
        . 'JOIN Formatos_Subidos fs ON fs.FormatoId = se.FormatoId '
        . 'WHERE fs.EquipoId = ? '
        . 'ORDER BY se.FormatoId ASC, se.FechaRevision ASC, se.EvalId ASC'
    );
    $query->execute([$equipoId]);
    return agregarRespuestasEvaluaciones($db, $query->fetchAll());
}

function protocolosRevisados(PDO $db): array
{
    $query = $db->query(
        'SELECT DISTINCT fs.FormatoId, fs.EquipoId, fs.Status, fs.FechaSubida, et.TituloProtocolo '
        . 'FROM Formatos_Subidos fs '
        . "JOIN Catalogo_Formatos cf ON cf.TipoFormatoId = fs.TipoFormatoId AND cf.Clave = 'Protocolo' "
        . 'JOIN Equipo_TT et ON et.EquipoId = fs.EquipoId '
        . "WHERE fs.Status <> 'Pendiente' "
        . 'ORDER BY fs.FechaSubida DESC, fs.FormatoId DESC'
    );
    return $query->fetchAll();
}

// Sinodales asignados a un equipo (vía Equipo_Asignacion).
function sinodalesAsignados(PDO $db, int $equipoId): array
{
    $query = $db->prepare(
        'SELECT ea.UserId, u.Nombre, u.ApellidoPaterno, u.ApellidoMaterno '
        . 'FROM Equipo_Asignacion ea '
        . 'JOIN Usuarios u ON u.UserId = ea.UserId '
        . "WHERE ea.EquipoId = ? AND ea.Rol = 'sinodal' "
        . 'ORDER BY u.ApellidoPaterno, u.ApellidoMaterno, u.Nombre'
    );
    $query->execute([$equipoId]);
    return $query->fetchAll();
}

// Evaluaciones que un sinodal tiene pendientes ahora mismo.
//  * v1 (primera entrega): soy sinodal del equipo y aún no he dictado sobre el formato vigente.
//  * v2 (segunda entrega): rechacé la versión anterior y aún no he dictado sobre el formato vigente.
function pendientesEvaluacionParaSinodal(PDO $db, int $userId): array
{
    $query = $db->prepare(
        'SELECT fs.FormatoId, fs.EquipoId, fs.Status, et.TituloProtocolo, et.Descripcion '
        . 'FROM Formatos_Subidos fs '
        . 'JOIN Equipo_TT et ON et.EquipoId = fs.EquipoId '
        . 'JOIN Equipo_Asignacion ea ON ea.EquipoId = fs.EquipoId AND ea.Rol = \'sinodal\' AND ea.UserId = ? '
        . "WHERE fs.Status = 'Aprobado' "
        . 'AND NOT EXISTS (SELECT 1 FROM Sinodal_Evaluacion se WHERE se.FormatoId = fs.FormatoId AND se.UserId = ?) '
        . 'AND ( '
        . '    NOT EXISTS (SELECT 1 FROM Formatos_Subidos fs2 WHERE fs2.EquipoId = fs.EquipoId AND fs2.FormatoId < fs.FormatoId '
        . "              AND fs2.Status IN ('Aprobado','RechazadoSinodales','AprobadoSinodales')) "
        . '    OR EXISTS (SELECT 1 FROM Sinodal_Evaluacion se2 JOIN Formatos_Subidos fs3 ON fs3.FormatoId = se2.FormatoId '
        . '               WHERE se2.UserId = ? AND fs3.EquipoId = fs.EquipoId AND se2.Dictamen = \'rechazado\' '
        . '               AND fs3.FormatoId < fs.FormatoId) '
        . ') '
        . 'ORDER BY fs.FormatoId ASC'
    );
    $query->execute([$userId, $userId, $userId]);
    return $query->fetchAll();
}

// Guarda el dictamen de un sinodal sobre el formato vigente de un equipo y
// recalcula el estado del formato. Devuelve un array con el resultado:
//   ['ok' => bool, 'mensaje' => string, 'baja' => bool, 'estado' => string]
function guardarDictamen(PDO $db, int $formatoId, int $sinodalId, string $dictamen, string $observaciones, string $fechaRevision, array $preguntas): array
{
    $dictamen = strtolower(trim($dictamen));
    if (!in_array($dictamen, ['aprobado', 'rechazado'], true)) {
        return ['ok' => false, 'mensaje' => 'Selecciona un dictamen valido (aprobado o rechazado).', 'baja' => false, 'estado' => ''];
    }
    $preguntasEsperadas = preguntasEvaluacionProtocolo();
    if (count($preguntas) !== count($preguntasEsperadas)) {
        return ['ok' => false, 'mensaje' => 'Responde las diez preguntas del formulario antes de enviar el dictamen.', 'baja' => false, 'estado' => ''];
    }
    foreach ($preguntasEsperadas as $numero => $_texto) {
        $respuesta = $preguntas[$numero] ?? null;
        if (
            !is_array($respuesta)
            || !in_array($respuesta['respuesta'] ?? null, ['SI', 'NO'], true)
            || (isset($respuesta['observaciones']) && !is_string($respuesta['observaciones']))
        ) {
            return ['ok' => false, 'mensaje' => 'Responde las diez preguntas del formulario antes de enviar el dictamen.', 'baja' => false, 'estado' => ''];
        }
    }

    try {
        $db->beginTransaction();

        $formatoQuery = $db->prepare('SELECT fs.FormatoId, fs.EquipoId, fs.Status FROM Formatos_Subidos fs WHERE fs.FormatoId = ? FOR UPDATE');
        $formatoQuery->execute([$formatoId]);
        $formato = $formatoQuery->fetch();
        if (!$formato) {
            throw new DomainException('El formato ya no existe.');
        }
        // Solo un formato en evaluación ('Aprobado' por la CATT) admite dictámenes;
        // uno ya aprobado por la comisión no puede reabrirse ni darse de baja.
        if ($formato['Status'] !== 'Aprobado') {
            throw new DomainException('Este formato ya no esta en evaluacion.');
        }
        $equipoId = (int) $formato['EquipoId'];

        // Soy sinodal asignado del equipo y todavia no he dictado sobre este formato?
        $miAsignacion = $db->prepare("SELECT COUNT(*) FROM Equipo_Asignacion WHERE EquipoId = ? AND UserId = ? AND Rol = 'sinodal'");
        $miAsignacion->execute([$equipoId, $sinodalId]);
        if ((int) $miAsignacion->fetchColumn() === 0) {
            throw new DomainException('No formas parte de la comision de sinodales de este equipo.');
        }

        $yaDicto = $db->prepare('SELECT COUNT(*) FROM Sinodal_Evaluacion WHERE FormatoId = ? AND UserId = ?');
        $yaDicto->execute([$formatoId, $sinodalId]);
        if ((int) $yaDicto->fetchColumn() > 0) {
            throw new DomainException('Ya emitiste tu dictamen sobre este formato.');
        }

        // En la 2a entrega solo re-evalúan los sinodales que rechazaron la versión anterior.
        $versionVigente = numeroEntregaEquipo($db, $equipoId);
        $pendientes = array_map(
            static fn (array $sinodal): int => (int) $sinodal['UserId'],
            sinodalesPendientesDeFormato($db, $equipoId, $formatoId, $versionVigente)
        );
        if (!in_array($sinodalId, $pendientes, true)) {
            throw new DomainException('En esta entrega solo dictaminan los sinodales que rechazaron la versión anterior.');
        }

        $db->prepare('INSERT INTO Sinodal_Evaluacion (FormatoId, UserId, Dictamen, Observaciones, FechaRevision) VALUES (?, ?, ?, ?, ?)')
            ->execute([$formatoId, $sinodalId, $dictamen, $observaciones !== '' ? $observaciones : null, $fechaRevision]);
        $evalId = (int) $db->lastInsertId();
        $insertRespuesta = $db->prepare('INSERT INTO Sinodal_Evaluacion_Detalle (EvalId, NumeroPregunta, Respuesta, Observaciones) VALUES (?, ?, ?, ?)');
        foreach ($preguntasEsperadas as $numero => $_texto) {
            $respuesta = $preguntas[$numero];
            $observacionPregunta = trim($respuesta['observaciones'] ?? '');
            $insertRespuesta->execute([
                $evalId,
                $numero,
                $respuesta['respuesta'],
                $observacionPregunta !== '' ? $observacionPregunta : null,
            ]);
        }

        // Version vigente: cuenta de entregas de sinodales (v1, v2).
        $versionQuery = $db->prepare(
            "SELECT COUNT(*) FROM Formatos_Subidos WHERE EquipoId = ? AND Status IN ('Aprobado','RechazadoSinodales','AprobadoSinodales')"
        );
        $versionQuery->execute([$equipoId]);
        $version = (int) $versionQuery->fetchColumn();

        if ($dictamen === 'rechazado') {
            if ($version >= MAX_ENTREGAS_PROTOCOLO) {
                // Segunda entrega rechazada: baja total del equipo y protocolo.
                borrarEquipoYPertenencias($db, $equipoId);
                $db->commit();
                return [
                    'ok' => true,
                    'mensaje' => 'Emitiste un dictamen de rechazo sobre la segunda entrega. El equipo y su protocolo fueron dados de baja; los alumnos deberan iniciar el proceso de nuevo.',
                    'baja' => true,
                    'estado' => '',
                ];
            }
            $db->prepare("UPDATE Formatos_Subidos SET Status = 'RechazadoSinodales' WHERE FormatoId = ?")->execute([$formatoId]);
            $db->commit();
            return [
                'ok' => true,
                'mensaje' => 'Tu dictamen de rechazo quedo registrado. El alumno debera subir una segunda entrega corregida.',
                'baja' => false,
                'estado' => 'RechazadoSinodales',
            ];
        }

        // Dictamen aprobado: si todos los que deben dictar ya lo hicieron, se aprueba.
        $sinodalesPendientes = sinodalesPendientesDeFormato($db, (int) $equipoId, (int) $formatoId, $version);
        if (count($sinodalesPendientes) === 0) {
            $db->prepare("UPDATE Formatos_Subidos SET Status = 'AprobadoSinodales' WHERE FormatoId = ?")->execute([$formatoId]);
            $db->commit();
            return [
                'ok' => true,
                'mensaje' => 'Tu dictamen de aprobado quedo registrado. El protocolo fue aprobado por la comision de sinodales.',
                'baja' => false,
                'estado' => 'AprobadoSinodales',
            ];
        }

        $db->commit();
        return [
            'ok' => true,
            'mensaje' => 'Tu dictamen de aprobado quedo registrado. Falta la evaluacion de otros sinodales.',
            'baja' => false,
            'estado' => 'Aprobado',
        ];
    } catch (DomainException $exception) {
        if (isset($db) && $db->inTransaction()) {
            $db->rollBack();
        }
        return ['ok' => false, 'mensaje' => $exception->getMessage(), 'baja' => false, 'estado' => ''];
    } catch (Throwable $exception) {
        if (isset($db) && $db->inTransaction()) {
            $db->rollBack();
        }
        return ['ok' => false, 'mensaje' => 'No fue posible registrar el dictamen. Intenta de nuevo.', 'baja' => false, 'estado' => ''];
    }
}

// Sinodales que aun deben dictar sobre un formato dado.
function sinodalesPendientesDeFormato(PDO $db, int $equipoId, int $formatoId, int $version): array
{
    // En la v1 dictan todos los sinodales asignados que todavía no dictaminaron.
    // En la v2 (o posteriores) solo re-evaluan los que rechazaron la version anterior.
    if ($version <= 1) {
        $query = $db->prepare(
            'SELECT u.UserId, u.Nombre, u.ApellidoPaterno, u.ApellidoMaterno '
            . 'FROM Equipo_Asignacion ea '
            . 'JOIN Usuarios u ON u.UserId = ea.UserId '
            . "WHERE ea.EquipoId = ? AND ea.Rol = 'sinodal' "
            . 'AND NOT EXISTS (SELECT 1 FROM Sinodal_Evaluacion se WHERE se.FormatoId = ? AND se.UserId = ea.UserId) '
            . 'ORDER BY u.ApellidoPaterno, u.ApellidoMaterno, u.Nombre'
        );
        $query->execute([$equipoId, $formatoId]);
        return $query->fetchAll();
    }

    $query = $db->prepare(
        'SELECT u.UserId, u.Nombre, u.ApellidoPaterno, u.ApellidoMaterno '
        . 'FROM Equipo_Asignacion ea '
        . 'JOIN Usuarios u ON u.UserId = ea.UserId '
        . "WHERE ea.EquipoId = ? AND ea.Rol = 'sinodal' "
        . 'AND EXISTS (SELECT 1 FROM Sinodal_Evaluacion se JOIN Formatos_Subidos fs ON fs.FormatoId = se.FormatoId '
        . '           WHERE se.UserId = ea.UserId AND fs.EquipoId = ? AND se.Dictamen = \'rechazado\' '
        . '           AND fs.FormatoId < ?) '
        . 'AND NOT EXISTS (SELECT 1 FROM Sinodal_Evaluacion se2 WHERE se2.FormatoId = ? AND se2.UserId = ea.UserId) '
        . 'ORDER BY u.ApellidoPaterno, u.ApellidoMaterno, u.Nombre'
    );
    $query->execute([$equipoId, $equipoId, $formatoId, $formatoId]);
    return $query->fetchAll();
}

// Elimina un equipo y todo lo vinculado, sin depender de ON DELETE CASCADE (MyISAM).
function borrarEquipoYPertenencias(PDO $db, int $equipoId): void
{
    // Dictámenes de sinodales sobre los formatos del equipo.
    $db->prepare('DELETE se FROM Sinodal_Evaluacion se JOIN Formatos_Subidos fs ON fs.FormatoId = se.FormatoId WHERE fs.EquipoId = ?')->execute([$equipoId]);
    // Vínculos de docentes y roles del equipo.
    $db->prepare('DELETE FROM EmpleadoEquipo WHERE EquipoId = ?')->execute([$equipoId]);
    $db->prepare('DELETE FROM Equipo_Asignacion WHERE EquipoId = ?')->execute([$equipoId]);
    // Formatos subidos (el PDF).
    $db->prepare('DELETE FROM Formatos_Subidos WHERE EquipoId = ?')->execute([$equipoId]);
    // Director externo vinculado.
    $db->prepare('DELETE FROM Externo WHERE EquipoId = ?')->execute([$equipoId]);
    // Liberar a los alumnos del equipo.
    $db->prepare('UPDATE Estudiante SET EquipoId = NULL WHERE EquipoId = ?')->execute([$equipoId]);
    // Borrar el equipo.
    $db->prepare('DELETE FROM Equipo_TT WHERE EquipoId = ?')->execute([$equipoId]);
}

// Número de TT registrado para un equipo (o null).
function ttDeEquipo(PDO $db, int $equipoId): ?array
{
    $query = $db->prepare('SELECT TT_id, NumeroTT, TipoTT, Titulo, Descripcion, Status, EquipoId, fecha_presentacion FROM TT WHERE EquipoId = ?');
    $query->execute([$equipoId]);
    $tt = $query->fetch();
    return $tt ?: null;
}

// Asigna el Número de TT a un equipo aprobado por los sinodales.
function asignarNumeroTT(
    PDO $db,
    int $equipoId,
    string $numeroTT,
    string $tipoTT,
    int $cattUserId,
    int $profesorSeguimientoId,
    string $fechaPresentacion
): array
{
    $numeroTT = strtoupper(trim($numeroTT));
    $fechaValida = preg_match('/^\d{4}-\d{2}-\d{2}$/', $fechaPresentacion) === 1
        && checkdate(
            (int) substr($fechaPresentacion, 5, 2),
            (int) substr($fechaPresentacion, 8, 2),
            (int) substr($fechaPresentacion, 0, 4)
        );
    if ($numeroTT === '' || mb_strlen($numeroTT) > 20 || !in_array($tipoTT, ['TT1', 'TT2'], true)) {
        return ['ok' => false, 'mensaje' => 'Captura un número de TT válido y selecciona TT1 o TT2.'];
    }
    if ($profesorSeguimientoId < 1) {
        return ['ok' => false, 'mensaje' => 'Selecciona un profesor de seguimiento.'];
    }
    if (!$fechaValida) {
        return ['ok' => false, 'mensaje' => 'Selecciona una fecha de presentación válida.'];
    }

    try {
        $db->beginTransaction();

        // El equipo debe estar aprobado por sinodales y sin TT previo.
        $pendiente = $db->prepare(
            "SELECT fs.FormatoId FROM Formatos_Subidos fs WHERE fs.EquipoId = ? AND fs.Status = 'AprobadoSinodales' "
            . 'AND NOT EXISTS (SELECT 1 FROM TT tt WHERE tt.EquipoId = fs.EquipoId) LIMIT 1'
        );
        $pendiente->execute([$equipoId]);
        if ($pendiente->fetchColumn() === false) {
            throw new DomainException('Este equipo no está aprobado por los sinodales o ya tiene un número de TT asignado.');
        }

        $sinodales = $db->prepare(
            "SELECT ea.UserId FROM Equipo_Asignacion ea "
            . "JOIN Usuario_Roles ur ON ur.UserId = ea.UserId AND ur.Rol = 'sinodal' "
            . "WHERE ea.EquipoId = ? AND ea.Rol = 'sinodal' FOR UPDATE"
        );
        $sinodales->execute([$equipoId]);
        if (count($sinodales->fetchAll()) !== 3) {
            throw new DomainException('El TT debe tener exactamente tres sinodales asignados antes de liberarse.');
        }

        $profesor = $db->prepare(
            "SELECT UserId FROM Usuario_Roles WHERE UserId = ? AND Rol = 'profesor_seguimiento' FOR UPDATE"
        );
        $profesor->execute([$profesorSeguimientoId]);
        if ($profesor->fetchColumn() === false) {
            throw new DomainException('Selecciona un usuario con rol de profesor de seguimiento.');
        }

        $asignacionProfesor = $db->prepare(
            'SELECT Rol FROM Equipo_Asignacion WHERE EquipoId = ? AND UserId = ? FOR UPDATE'
        );
        $asignacionProfesor->execute([$equipoId, $profesorSeguimientoId]);
        $rolEnEquipo = $asignacionProfesor->fetchColumn();
        if ($rolEnEquipo !== false && $rolEnEquipo !== 'seguimiento') {
            throw new DomainException('El profesor de seguimiento no puede tener otro rol en el mismo equipo.');
        }

        $miembroEquipo = $db->prepare(
            'SELECT COUNT(*) FROM EmpleadoEquipo WHERE UserId = ? AND EquipoId = ?'
        );
        $miembroEquipo->execute([$profesorSeguimientoId, $equipoId]);
        $yaVinculado = (int) $miembroEquipo->fetchColumn() > 0;
        if (!$yaVinculado) {
            $equiposProfesor = $db->prepare('SELECT COUNT(*) FROM EmpleadoEquipo WHERE UserId = ?');
            $equiposProfesor->execute([$profesorSeguimientoId]);
            if ((int) $equiposProfesor->fetchColumn() >= MAX_EQUIPOS_POR_DOCENTE) {
                throw new DomainException('El profesor seleccionado ya alcanzó el máximo de ' . MAX_EQUIPOS_POR_DOCENTE . ' equipos.');
            }
        }

        $duplicado = $db->prepare('SELECT COUNT(*) FROM TT WHERE NumeroTT = ?');
        $duplicado->execute([$numeroTT]);
        if ((int) $duplicado->fetchColumn() > 0) {
            throw new DomainException('Ese número de TT ya está registrado. Captura uno distinto.');
        }

        $equipo = $db->prepare('SELECT TituloProtocolo, Descripcion FROM Equipo_TT WHERE EquipoId = ?');
        $equipo->execute([$equipoId]);
        $datos = $equipo->fetch();
        if (!$datos) {
            throw new DomainException('El equipo ya no existe.');
        }

        $asignacionesAnteriores = $db->prepare(
            "SELECT UserId FROM Equipo_Asignacion WHERE EquipoId = ? AND Rol = 'seguimiento' AND UserId <> ? FOR UPDATE"
        );
        $asignacionesAnteriores->execute([$equipoId, $profesorSeguimientoId]);
        $profesoresAnteriores = $asignacionesAnteriores->fetchAll(PDO::FETCH_COLUMN);
        $db->prepare(
            "DELETE FROM Equipo_Asignacion WHERE EquipoId = ? AND Rol = 'seguimiento' AND UserId <> ?"
        )->execute([$equipoId, $profesorSeguimientoId]);
        $limpiarVinculosAnteriores = $db->prepare(
            'DELETE FROM EmpleadoEquipo WHERE EquipoId = ? AND UserId = ? '
            . 'AND NOT EXISTS (SELECT 1 FROM Equipo_Asignacion WHERE EquipoId = ? AND UserId = ?)'
        );
        foreach ($profesoresAnteriores as $profesorAnteriorId) {
            $limpiarVinculosAnteriores->execute([
                $equipoId,
                (int) $profesorAnteriorId,
                $equipoId,
                (int) $profesorAnteriorId,
            ]);
        }

        if ($rolEnEquipo === false) {
            $db->prepare(
                'INSERT INTO Equipo_Asignacion (EquipoId, UserId, Rol, AsignadoPorUserId) VALUES (?, ?, ?, ?)'
            )->execute([$equipoId, $profesorSeguimientoId, 'seguimiento', $cattUserId]);
        }
        $db->prepare('INSERT IGNORE INTO EmpleadoEquipo (UserId, EquipoId) VALUES (?, ?)')
            ->execute([$profesorSeguimientoId, $equipoId]);

        $db->prepare(
            "INSERT INTO TT (NumeroTT, TipoTT, Titulo, Descripcion, Status, EquipoId, fecha_presentacion, profesor_seguimiento_id) "
            . "VALUES (?, ?, ?, ?, 'En Desarrollo', ?, ?, ?)"
        )->execute([
            $numeroTT,
            $tipoTT,
            $datos['TituloProtocolo'],
            $datos['Descripcion'],
            $equipoId,
            $fechaPresentacion,
            $profesorSeguimientoId,
        ]);
        $ttId = (int) $db->lastInsertId();
        notificarUsuarios(
            $db,
            usuariosDelEquipo($db, $equipoId),
            'Trabajo Terminal liberado',
            'El TT ' . $numeroTT . ' fue autorizado y liberado por la CATT. Ya puedes consultar sus datos y seguimiento.',
            'aprobado',
            'seguimientoTT.php?id=' . $ttId
        );

        $db->commit();
        return ['ok' => true, 'mensaje' => "TT {$numeroTT} autorizado y liberado con profesor de seguimiento y fecha de presentación asignados."];
    } catch (DomainException $exception) {
        if (isset($db) && $db->inTransaction()) {
            $db->rollBack();
        }
        return ['ok' => false, 'mensaje' => $exception->getMessage()];
    } catch (Throwable $exception) {
        if (isset($db) && $db->inTransaction()) {
            $db->rollBack();
        }
        return ['ok' => false, 'mensaje' => 'No fue posible asignar el número de TT. Intenta de nuevo.'];
    }
}

function puedeVerFormato(PDO $db, array $user, array $formato): bool
{
    $roles = $user['roles'] ?? [];
    if (array_intersect($roles, ['admin', 'miembroCatt', 'jefeAcademia'])) {
        return true;
    }

    $equipoId = (int) ($formato['EquipoId'] ?? 0);
    if ($equipoId < 1) {
        return false;
    }

    if (in_array('estudiante', $roles, true)) {
        $query = $db->prepare('SELECT COUNT(*) FROM Estudiante WHERE UserId = ? AND EquipoId = ?');
        $query->execute([(int) $user['id'], $equipoId]);
        return (int) $query->fetchColumn() > 0;
    }

    if (array_intersect($roles, ['director', 'sinodal', 'profesor_seguimiento'])) {
        $query = $db->prepare('SELECT COUNT(*) FROM EmpleadoEquipo WHERE UserId = ? AND EquipoId = ?');
        $query->execute([(int) $user['id'], $equipoId]);
        return (int) $query->fetchColumn() > 0;
    }

    return false;
}
