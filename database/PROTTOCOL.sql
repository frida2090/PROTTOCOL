CREATE DATABASE IF NOT EXISTS catt_prottocol
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE catt_prottocol;
SET NAMES utf8mb4;

-- Usuarios del sistema
CREATE TABLE Usuarios (
    UserId INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    Nombre VARCHAR(60) NOT NULL,
    ApellidoPaterno VARCHAR(60) NOT NULL,
    ApellidoMaterno VARCHAR(60) NOT NULL,
    Email VARCHAR(160) NOT NULL UNIQUE,
    PasswordHash VARCHAR(255) NOT NULL
);

-- Extension de la tabla Usuario que contenga todos los roles que un usuario puede tener (Para casos como directores y sinodal al mismo tiempo)
CREATE TABLE Usuario_Roles (
    UserId INT UNSIGNED NOT NULL,
    Rol ENUM('estudiante', 'director', 'miembroCatt', 'jefeAcademia', 'admin', 'sinodal', 'profesor_seguimiento') NOT NULL,
    PRIMARY KEY (UserId, Rol), -- Evita roles repetidos para un mismo usuario
    CONSTRAINT fk_usuario_roles FOREIGN KEY (UserId) REFERENCES Usuarios(UserId)
        ON UPDATE CASCADE
        ON DELETE CASCADE
);

    CREATE TABLE Administradores (
        UserId INT UNSIGNED PRIMARY KEY,
        CreadoEn TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        CONSTRAINT fk_administradores_usuario
        FOREIGN KEY (UserId) REFERENCES Usuarios(UserId)
        ON UPDATE CASCADE
        ON DELETE CASCADE
    );

-- Cuenta de administrador de ejemplo para la primera instalación
INSERT INTO Usuarios (Nombre, ApellidoPaterno, ApellidoMaterno, Email, PasswordHash)
VALUES (
    'Administrador',
    'PROTTOCOL',
    '',
    'admin@prottocol.com.mx',
    '$2y$10$RbWbWNuNjSjYw578WlVjxuDxc0g.NNfmzEmTzM1Fuk9wU2quCaA2y'
);

SET @admin_user_id = LAST_INSERT_ID();

INSERT INTO Usuario_Roles (UserId, Rol)
VALUES (@admin_user_id, 'admin');

INSERT INTO Administradores (UserId)
VALUES (@admin_user_id);

-- Estructura de una Academia
CREATE TABLE Academia (
    AcadId INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    Nombre VARCHAR(100) NOT NULL
);

CREATE TABLE Academia_Departamento (
    DeptId INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    Nombre VARCHAR(100) NOT NULL,
    AcadId INT UNSIGNED NOT NULL,
    CONSTRAINT fk_academia_departamento FOREIGN KEY (AcadId) REFERENCES Academia(AcadId)
        ON UPDATE CASCADE
        ON DELETE RESTRICT, -- Impide borrar una academia por error si ya existen departamentos asociados
    CONSTRAINT nombre_por_academia
        UNIQUE (Nombre, AcadId) -- Evita que existan dos departamentos con el mismo nombre en la misma academia
);

-- Departamentos base: sin ellos el administrador no puede dar de alta personal (Empleado.DeptId es obligatorio)
INSERT INTO Academia (Nombre) VALUES ('Escuela Superior de Cómputo');
SET @academia_escom = LAST_INSERT_ID();
INSERT INTO Academia_Departamento (Nombre, AcadId) VALUES
    ('Ciencias e Ingeniería de la Computación', @academia_escom),
    ('Ingeniería en Sistemas Computacionales', @academia_escom),
    ('Formación Básica', @academia_escom),
    ('Formación Integral e Institucional', @academia_escom);

CREATE TABLE Empleado(
    UserId INT UNSIGNED PRIMARY KEY,
    NumeroEmpleado VARCHAR(30) NOT NULL UNIQUE,
    DeptId INT UNSIGNED NOT NULL,
    CONSTRAINT fk_empleado_usuario 
        FOREIGN KEY (UserId) REFERENCES Usuarios(UserId)
        ON UPDATE CASCADE
        ON DELETE CASCADE,
    CONSTRAINT fk_empleado_departamento 
        FOREIGN KEY (DeptId) REFERENCES Academia_Departamento(DeptId)
        ON UPDATE CASCADE
        ON DELETE RESTRICT -- Impide borrar un departamento por error si ya existen empleados asociados
);

CREATE TABLE DocentesCatalogo (
    DocenteId INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    NombreCompleto VARCHAR(160) NOT NULL UNIQUE,
    UserId INT UNSIGNED NULL UNIQUE,
    INDEX idx_docentes_catalogo_user (UserId),
    CONSTRAINT fk_docentes_catalogo_user
        FOREIGN KEY (UserId) REFERENCES Usuarios(UserId)
        ON UPDATE CASCADE
        ON DELETE SET NULL
);

CREATE TABLE UnidadAprendizaje (
    UnidadId INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    Nombre VARCHAR(200) NOT NULL UNIQUE
);

CREATE TABLE Docente_UnidadAprendizaje (
    DocenteId INT UNSIGNED NOT NULL,
    UnidadId INT UNSIGNED NOT NULL,
    PRIMARY KEY (DocenteId, UnidadId),
    INDEX idx_docente_unidad_unidad (UnidadId, DocenteId),
    CONSTRAINT fk_docente_unidad_docente
        FOREIGN KEY (DocenteId) REFERENCES DocentesCatalogo(DocenteId)
        ON UPDATE CASCADE
        ON DELETE CASCADE,
    CONSTRAINT fk_docente_unidad_unidad
        FOREIGN KEY (UnidadId) REFERENCES UnidadAprendizaje(UnidadId)
        ON UPDATE CASCADE
        ON DELETE CASCADE
);

-- Se trabaja con la tabla equipo durante el periodo del proceso de Protocolo
CREATE TABLE Equipo_TT(
    EquipoId INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    TituloProtocolo VARCHAR(100) NOT NULL,
    Descripcion TEXT NOT NULL,
    RepresentanteUserId INT UNSIGNED NULL UNIQUE, -- Primer integrante en orden alfabético
    FechaCreacion TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

-- Directores, sinodales y profesor de seguimiento de cada equipo (un rol por docente y equipo)
CREATE TABLE Equipo_Asignacion (
    EquipoId INT UNSIGNED NOT NULL,
    UserId INT UNSIGNED NOT NULL,
    Rol ENUM('director', 'sinodal', 'seguimiento') NOT NULL,
    AsignadoPorUserId INT UNSIGNED NULL,
    FechaAsignacion TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (EquipoId, UserId),
    INDEX idx_equipo_asignacion_usuario (UserId, EquipoId),
    CONSTRAINT fk_equipo_asignacion_equipo
        FOREIGN KEY (EquipoId) REFERENCES Equipo_TT(EquipoId)
        ON UPDATE CASCADE
        ON DELETE CASCADE,
    CONSTRAINT fk_equipo_asignacion_usuario
        FOREIGN KEY (UserId) REFERENCES Usuarios(UserId)
        ON UPDATE CASCADE
        ON DELETE CASCADE,
    CONSTRAINT fk_equipo_asignacion_asignador
        FOREIGN KEY (AsignadoPorUserId) REFERENCES Usuarios(UserId)
        ON UPDATE CASCADE
        ON DELETE SET NULL
);

CREATE TABLE TT(
    TT_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    NumeroTT VARCHAR(20) NOT NULL UNIQUE,
    TipoTT ENUM('TT1', 'TT2', 'TT-R') NOT NULL DEFAULT 'TT1',
    Titulo VARCHAR(100) NOT NULL,
    Descripcion TEXT NOT NULL,
    Status ENUM('En Desarrollo', 'Concluido', 'Baja') NOT NULL DEFAULT 'En Desarrollo',
    EquipoId INT UNSIGNED NOT NULL UNIQUE,
    profesor_seguimiento_id INT UNSIGNED NULL,
    fecha_presentacion DATE NULL,
    CONSTRAINT fk_tt_equipo 
        FOREIGN KEY (EquipoId) REFERENCES Equipo_TT(EquipoId)
        ON UPDATE CASCADE
        ON DELETE RESTRICT, -- Impide borrar un equipo por error si ya existe un TT asociado
    CONSTRAINT fk_tt_profesor_seguimiento
        FOREIGN KEY (profesor_seguimiento_id) REFERENCES Usuarios(UserId)
        ON UPDATE CASCADE
        ON DELETE SET NULL
);

UPDATE TT tt
JOIN Equipo_Asignacion ea ON ea.EquipoId = tt.EquipoId AND ea.Rol = 'seguimiento'
SET tt.profesor_seguimiento_id = ea.UserId
WHERE tt.profesor_seguimiento_id IS NULL;

INSERT IGNORE INTO Usuario_Roles (UserId, Rol)
SELECT DISTINCT UserId, 'profesor_seguimiento'
FROM Equipo_Asignacion
WHERE Rol = 'seguimiento';

CREATE TABLE Formulario1 (
    Formulario1Id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    TT_id INT UNSIGNED NOT NULL,
    CreadoPorUserId INT UNSIGNED NOT NULL,
    TipoTT ENUM('TT1', 'TT2') NOT NULL,
    Fecha DATE NOT NULL,
    NumeroTT VARCHAR(20) NOT NULL,
    TituloActual VARCHAR(100) NOT NULL,
    Movimiento ENUM('A', 'B', 'C', 'D', 'E', 'F', 'G', 'H', 'I', 'J') NOT NULL,
    NuevoTitulo VARCHAR(100) NULL,
    AlumnoNoBoleta VARCHAR(10) NULL,
    AlumnoPlan ENUM('ISC 2009', 'ISC 2020', 'LCD', 'IIA') NULL,
    AlumnoNombre VARCHAR(160) NULL,
    DirectorNombre VARCHAR(160) NULL,
    CicloEscolar VARCHAR(30) NULL,
    Estado ENUM('pendiente_firmas', 'en_revision_catt', 'aprobado', 'rechazado') NOT NULL DEFAULT 'pendiente_firmas',
    Observaciones TEXT NULL,
    CreadoEn TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    ActualizadoEn TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_formulario1_tt_estado (TT_id, Estado),
    CONSTRAINT fk_formulario1_tt
        FOREIGN KEY (TT_id) REFERENCES TT(TT_id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,
    CONSTRAINT fk_formulario1_creador
        FOREIGN KEY (CreadoPorUserId) REFERENCES Usuarios(UserId)
        ON UPDATE CASCADE
        ON DELETE RESTRICT
);

CREATE TABLE Formulario1_Firma (
    FirmaId INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    Formulario1Id INT UNSIGNED NOT NULL,
    UserId INT UNSIGNED NOT NULL,
    Rol ENUM('estudiante', 'director', 'sinodal', 'profesor_seguimiento') NOT NULL,
    RutaArchivo VARCHAR(255) NULL,
    RutaArchivoPng VARCHAR(255) NULL,
    FechaCarga DATETIME NULL,
    UNIQUE KEY uq_formulario1_firma_actor (Formulario1Id, UserId, Rol),
    INDEX idx_formulario1_firma_usuario (UserId, Formulario1Id),
    CONSTRAINT fk_formulario1_firma_formulario
        FOREIGN KEY (Formulario1Id) REFERENCES Formulario1(Formulario1Id)
        ON UPDATE CASCADE
        ON DELETE CASCADE,
    CONSTRAINT fk_formulario1_firma_usuario
        FOREIGN KEY (UserId) REFERENCES Usuarios(UserId)
        ON UPDATE CASCADE
        ON DELETE RESTRICT
);

CREATE TABLE firmas_documentos (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    usuario_id INT UNSIGNED NOT NULL,
    rol ENUM('estudiante', 'director', 'sinodal', 'profesor_seguimiento') NOT NULL,
    tipo_formulario VARCHAR(50) NOT NULL,
    formulario_id INT UNSIGNED NOT NULL,
    firma_pdf_path VARCHAR(255) NOT NULL,
    firma_png_path VARCHAR(255) NOT NULL,
    fecha_carga DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_firmas_documentos_formulario (tipo_formulario, formulario_id),
    INDEX idx_firmas_documentos_usuario (usuario_id),
    CONSTRAINT fk_firmas_documentos_usuario
        FOREIGN KEY (usuario_id) REFERENCES Usuarios(UserId)
        ON UPDATE CASCADE
        ON DELETE RESTRICT
);

CREATE TABLE solicitudes_actualizacion_tt (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tt_id INT UNSIGNED NOT NULL,
    solicitante_user_id INT UNSIGNED NOT NULL,
    fecha_solicitud DATE NOT NULL,
    titulo_actual VARCHAR(100) NOT NULL,
    titulo_nuevo VARCHAR(100) NULL,
    movimientos JSON NOT NULL,
    alumno_no_boleta VARCHAR(10) NULL,
    alumno_plan ENUM('ISC 2009', 'ISC 2020', 'LCD', 'IIA') NULL,
    alumno_nombre VARCHAR(160) NULL,
    director_user_id INT UNSIGNED NULL,
    director_nombre VARCHAR(160) NULL,
    ciclo_aplazamiento VARCHAR(30) NULL,
    ciclo_reactivacion VARCHAR(30) NULL,
    ciclo_baja VARCHAR(30) NULL,
    estado ENUM('pendiente_firmas', 'en_revision_catt', 'aprobado', 'rechazado') NOT NULL DEFAULT 'pendiente_firmas',
    observaciones_catt TEXT NULL,
    creada_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    actualizada_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_solicitudes_actualizacion_tt_estado (tt_id, estado),
    CONSTRAINT fk_solicitudes_actualizacion_tt
        FOREIGN KEY (tt_id) REFERENCES TT(TT_id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,
    CONSTRAINT fk_solicitudes_actualizacion_solicitante
        FOREIGN KEY (solicitante_user_id) REFERENCES Usuarios(UserId)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,
    CONSTRAINT fk_solicitudes_actualizacion_director
        FOREIGN KEY (director_user_id) REFERENCES Usuarios(UserId)
        ON UPDATE CASCADE
        ON DELETE SET NULL
);

CREATE TABLE acuses_reporte_tecnico (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tt_id INT UNSIGNED NOT NULL,
    tipo_tt ENUM('TT-I', 'TT-II', 'TT-R') NOT NULL,
    fecha_emision DATE NOT NULL,
    estado ENUM('pendiente_firmas', 'en_revision_catt', 'aprobado', 'rechazado') NOT NULL DEFAULT 'pendiente_firmas',
    observaciones_catt TEXT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_acuses_reporte_tt_estado (tt_id, estado),
    CONSTRAINT fk_acuses_reporte_tt
        FOREIGN KEY (tt_id) REFERENCES TT(TT_id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT
);

CREATE TABLE acuse_entregas (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    acuse_id INT UNSIGNED NOT NULL,
    usuario_id INT UNSIGNED NOT NULL,
    rol ENUM('director', 'sinodal', 'profesor_seguimiento') NOT NULL,
    medio_entrega ENUM('formato_impreso', 'correo_electronico', 'disco_usb', 'otro') NULL,
    otro_especificar VARCHAR(255) NULL,
    firma_pdf_path VARCHAR(255) NULL,
    firma_png_path VARCHAR(255) NULL,
    fecha_firma DATETIME NULL,
    UNIQUE KEY uq_acuse_entrega_actor (acuse_id, usuario_id, rol),
    INDEX idx_acuse_entregas_usuario (usuario_id, acuse_id),
    CONSTRAINT fk_acuse_entregas_acuse
        FOREIGN KEY (acuse_id) REFERENCES acuses_reporte_tecnico(id)
        ON UPDATE CASCADE
        ON DELETE CASCADE,
    CONSTRAINT fk_acuse_entregas_usuario
        FOREIGN KEY (usuario_id) REFERENCES Usuarios(UserId)
        ON UPDATE CASCADE
        ON DELETE RESTRICT
);

CREATE TABLE seguimientos_tt (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tt_id INT UNSIGNED NOT NULL UNIQUE,
    profesor_seguimiento_id INT UNSIGNED NOT NULL,
    unidad_aprendizaje VARCHAR(200) NOT NULL,
    grupo VARCHAR(30) NOT NULL,
    ciclo_escolar VARCHAR(30) NOT NULL,
    lugar_reunion VARCHAR(200) NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_seguimientos_tt_tt
        FOREIGN KEY (tt_id) REFERENCES TT(TT_id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,
    CONSTRAINT fk_seguimientos_tt_profesor
        FOREIGN KEY (profesor_seguimiento_id) REFERENCES Usuarios(UserId)
        ON UPDATE CASCADE
        ON DELETE RESTRICT
);

CREATE TABLE seguimiento_sesiones (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    seguimiento_id INT UNSIGNED NOT NULL,
    numero_sesion SMALLINT UNSIGNED NOT NULL,
    fecha_hora DATETIME NOT NULL,
    actividades_programadas TEXT NOT NULL,
    porcentaje_avance DECIMAL(5, 2) NOT NULL,
    observaciones TEXT NULL,
    firma_profesor_pdf_path VARCHAR(255) NULL,
    firma_profesor_png_path VARCHAR(255) NULL,
    asistio_profesor BOOLEAN NOT NULL DEFAULT FALSE,
    UNIQUE KEY uq_seguimiento_numero_sesion (seguimiento_id, numero_sesion),
    CONSTRAINT chk_seguimiento_porcentaje
        CHECK (porcentaje_avance >= 0 AND porcentaje_avance <= 100),
    CONSTRAINT fk_seguimiento_sesiones_seguimiento
        FOREIGN KEY (seguimiento_id) REFERENCES seguimientos_tt(id)
        ON UPDATE CASCADE
        ON DELETE CASCADE
);

CREATE TABLE seguimiento_asistencias_alumnos (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    sesion_id INT UNSIGNED NOT NULL,
    alumno_id INT UNSIGNED NOT NULL,
    asistio BOOLEAN NOT NULL DEFAULT FALSE,
    firma_alumno_pdf_path VARCHAR(255) NULL,
    firma_alumno_png_path VARCHAR(255) NULL,
    fecha_registro DATETIME NULL,
    UNIQUE KEY uq_seguimiento_asistencia_alumno (sesion_id, alumno_id),
    INDEX idx_seguimiento_asistencia_alumno (alumno_id, sesion_id),
    CONSTRAINT fk_seguimiento_asistencia_sesion
        FOREIGN KEY (sesion_id) REFERENCES seguimiento_sesiones(id)
        ON UPDATE CASCADE
        ON DELETE CASCADE,
    CONSTRAINT fk_seguimiento_asistencia_alumno
        FOREIGN KEY (alumno_id) REFERENCES Usuarios(UserId)
        ON UPDATE CASCADE
        ON DELETE RESTRICT
);

CREATE TABLE Externo(
    UserId INT UNSIGNED PRIMARY KEY,
    OrgProcedencia VARCHAR(100) NOT NULL,
    EquipoId INT UNSIGNED NULL, 
    CONSTRAINT fk_externo_usuario 
        FOREIGN KEY (UserId) REFERENCES Usuarios(UserId)
        ON UPDATE CASCADE
        ON DELETE CASCADE,
    CONSTRAINT fk_externo_equipo 
        FOREIGN KEY (EquipoId) REFERENCES Equipo_TT(EquipoId)
        ON UPDATE CASCADE
        ON DELETE RESTRICT
);

CREATE TABLE Estudiante(
    UserId INT UNSIGNED PRIMARY KEY,
    NumeroBoleta VARCHAR(10) NOT NULL UNIQUE,
    Creditos INT UNSIGNED NOT NULL,
    EquipoId INT UNSIGNED NULL, -- Un alumno solo pertenece a un equipo
    CONSTRAINT fk_estudiante_usuario 
        FOREIGN KEY (UserId) REFERENCES Usuarios(UserId)
        ON UPDATE CASCADE
        ON DELETE CASCADE,
    CONSTRAINT fk_estudiante_equipo 
        FOREIGN KEY (EquipoId) REFERENCES Equipo_TT(EquipoId)
        ON UPDATE CASCADE
        ON DELETE RESTRICT -- Impide borrar un equipo por error si ya existen estudiantes asociados
);

ALTER TABLE Equipo_TT
    ADD CONSTRAINT fk_equipo_representante
        FOREIGN KEY (RepresentanteUserId) REFERENCES Estudiante(UserId)
        ON UPDATE CASCADE
        ON DELETE SET NULL;

-- Permite que un empleado pueda pertenecer a varios equipos de TT
CREATE TABLE EmpleadoEquipo(
    UserId INT UNSIGNED NOT NULL,
    EquipoId INT UNSIGNED NOT NULL, 
    PRIMARY KEY(UserId, EquipoId),
    CONSTRAINT fk_empleado_equipo_usuario 
        FOREIGN KEY (UserId) REFERENCES Usuarios(UserId)
        ON UPDATE CASCADE
        ON DELETE CASCADE,
    CONSTRAINT fk_empleado_equipo_equipo 
        FOREIGN KEY (EquipoId) REFERENCES Equipo_TT(EquipoId)
        ON UPDATE CASCADE
        ON DELETE RESTRICT
);

CREATE TABLE Catalogo_Formatos(
    TipoFormatoId INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    Clave ENUM('Protocolo', 'Solicitud de Modificacion') NOT NULL UNIQUE,
    Nombre VARCHAR(100) NOT NULL,
    FormatoEjemplo MEDIUMBLOB NOT NULL -- Archivos de ejemplo para que los usuarios se puedan guiar
);

CREATE TABLE Formatos_Subidos(
    FormatoId INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    EquipoId INT UNSIGNED NOT NULL,
    TipoFormatoId INT UNSIGNED NOT NULL,
    FormatoSubido MEDIUMBLOB NOT NULL,
    FechaSubida TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    Status ENUM('Pendiente', 'Rechazado', 'Aprobado', 'RechazadoSinodales', 'AprobadoSinodales') NOT NULL DEFAULT 'Pendiente',
    Observaciones TEXT NULL,
    UserId INT UNSIGNED, -- Usuario que revisa el formato (miembro Catt)
    FechaRevision TIMESTAMP NULL,
    CONSTRAINT fk_formatos_subidos_equipo 
        FOREIGN KEY (EquipoId) REFERENCES Equipo_TT(EquipoId)
        ON UPDATE CASCADE
        ON DELETE RESTRICT, -- Impide borrar un equipo por error si ya existen formatos asociados
    CONSTRAINT fk_formatos_subidos_tipo_formato 
        FOREIGN KEY (TipoFormatoId) REFERENCES Catalogo_Formatos(TipoFormatoId)
        ON UPDATE CASCADE
        ON DELETE RESTRICT, -- Impide borrar un tipo de formato por error si ya existen formatos asociados
    CONSTRAINT fk_formatos_subidos_usuario 
        FOREIGN KEY (UserId) REFERENCES Usuarios(UserId)
        ON UPDATE CASCADE
        ON DELETE SET NULL -- Impide borrar un usuario por error si ya existen formatos asociados
);

CREATE TABLE Formato_Protocolo (
    FormatoId INT UNSIGNED PRIMARY KEY,
    FormatoVersion INT UNSIGNED NOT NULL,
    Constraint fk_formato_protocolo 
        FOREIGN KEY (FormatoId) REFERENCES Formatos_Subidos(FormatoId)
        ON UPDATE CASCADE
        ON DELETE CASCADE
);

-- Los jefes de academia revisan los formatos asociados a su academia y los pueden enviar al departamento correspondiente
CREATE TABLE Academia_Formato(
    AFormatoId INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    AcadId INT UNSIGNED NOT NULL,
    FormatoId INT UNSIGNED NOT NULL,
    Status ENUM('Pendiente de asignar departamento', 'Departamento asignado'),
    FechaRecibido TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, -- Fecha cuando se recibio el formato?
    CONSTRAINT uq_acad_formato UNIQUE (AcadId, FormatoId),
    CONSTRAINT fk_af_academia 
        FOREIGN KEY (AcadId) REFERENCES Academia(AcadId)
        ON UPDATE CASCADE
        ON DELETE CASCADE,
    CONSTRAINT fk_af_formato FOREIGN KEY (FormatoId) REFERENCES Formatos_Subidos(FormatoId)
        ON UPDATE CASCADE
        ON DELETE CASCADE
);

CREATE TABLE Departamento_Formato(
    DFormatoId INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    AFormatoId INT UNSIGNED NOT NULL,
    DeptId INT UNSIGNED NOT NULL,
    FechaAsignado TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, 
    CONSTRAINT uq_depto_formato UNIQUE (AFormatoId, DeptId),
    CONSTRAINT fk_df_aformato FOREIGN KEY (AFormatoId) REFERENCES Academia_Formato(AFormatoId)
        ON UPDATE CASCADE
        ON DELETE CASCADE,
    CONSTRAINT fk_df_depto FOREIGN KEY (DeptId) REFERENCES Academia_Departamento(DeptId)
        ON UPDATE CASCADE
        ON DELETE RESTRICT
);

CREATE TABLE Sinodal_Evaluacion(
    EvalId INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    FormatoId INT UNSIGNED NOT NULL,
    UserId INT UNSIGNED NOT NULL,
    Dictamen ENUM('aprobado', 'rechazado') NOT NULL DEFAULT 'aprobado',
    Observaciones TEXT NULL,
    FechaRevision TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT uq_formato_sinodal UNIQUE (FormatoId, UserId),
    CONSTRAINT fk_se_formato FOREIGN KEY (FormatoId) REFERENCES Formatos_Subidos(FormatoId)
        ON UPDATE CASCADE
        ON DELETE CASCADE,
    CONSTRAINT fk_se_sinodal FOREIGN KEY (UserId) REFERENCES Empleado(UserId)
        ON UPDATE CASCADE
        ON DELETE RESTRICT 
);

CREATE TABLE Sinodal_Evaluacion_Detalle(
    EvalId INT UNSIGNED NOT NULL,
    NumeroPregunta TINYINT UNSIGNED NOT NULL,
    Respuesta ENUM('SI', 'NO') NOT NULL,
    Observaciones TEXT NULL,
    PRIMARY KEY (EvalId, NumeroPregunta),
    CONSTRAINT fk_sed_evaluacion FOREIGN KEY (EvalId) REFERENCES Sinodal_Evaluacion(EvalId)
        ON UPDATE CASCADE
        ON DELETE CASCADE
);

CREATE TABLE calendario (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    fecha DATE NOT NULL,
    fecha_fin DATE NULL,
    actividad VARCHAR(180) NOT NULL,
    descripcion TEXT NULL,
    tipo_tt ENUM('TT1', 'TT2') NULL,
    creado_por_user_id INT UNSIGNED NOT NULL,
    creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_calendario_fecha (fecha),
    CONSTRAINT fk_calendario_creador
        FOREIGN KEY (creado_por_user_id) REFERENCES Usuarios(UserId)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,
    CONSTRAINT chk_calendario_rango
        CHECK (fecha_fin IS NULL OR fecha_fin >= fecha)
);

CREATE TABLE calendario_participante (
    calendario_id INT UNSIGNED NOT NULL,
    UserId INT UNSIGNED NOT NULL,
    Rol ENUM('estudiante', 'director', 'miembroCatt', 'jefeAcademia', 'admin', 'sinodal', 'profesor_seguimiento') NOT NULL,
    PRIMARY KEY (calendario_id, UserId, Rol),
    INDEX idx_calendario_participante_usuario (UserId, Rol, calendario_id),
    CONSTRAINT fk_calendario_participante_evento
        FOREIGN KEY (calendario_id) REFERENCES calendario(id)
        ON UPDATE CASCADE
        ON DELETE CASCADE,
    CONSTRAINT fk_calendario_participante_usuario_rol
        FOREIGN KEY (UserId, Rol) REFERENCES Usuario_Roles(UserId, Rol)
        ON UPDATE CASCADE
        ON DELETE CASCADE,
    CONSTRAINT chk_calendario_participante_rol
        CHECK (Rol <> 'admin')
);

INSERT INTO calendario (fecha, fecha_fin, actividad, descripcion, creado_por_user_id)
SELECT datos.fecha, datos.fecha_fin, datos.actividad, datos.descripcion, u.UserId
FROM (
    SELECT '2026-07-15' fecha, '2026-09-04' fecha_fin, 'Modificaciones al protocolo' actividad, '15 de julio al 4 de septiembre de 2026' descripcion
    UNION ALL SELECT '2026-08-25', NULL, 'Plática informativa (TT-I, TT-II y TTR 2027/1)', NULL
    UNION ALL SELECT '2026-09-14', NULL, 'Publicación de grupos', NULL
    UNION ALL SELECT '2026-10-22', NULL, 'Publicación calendario de presentaciones', 'Reprogramación por formato'
    UNION ALL SELECT '2026-10-29', '2026-11-13', 'Presentación ordinaria del trabajo terminal (TT-I)', '29 de octubre al 13 de noviembre de 2026'
    UNION ALL SELECT '2026-11-17', '2026-12-01', 'Presentación ordinaria del trabajo terminal (TT-II)', '17 de noviembre al 1 de diciembre de 2026'
    UNION ALL SELECT '2026-12-04', '2026-12-08', 'Presentación extraordinaria del trabajo terminal I y II', '4, 7 y 8 de diciembre de 2026'
  UNION ALL SELECT '2026-12-11', NULL, 'Entrega de calificaciones finales ordinarias CATT', NULL
  UNION ALL SELECT '2026-12-11', '2026-12-15', 'Captura de calificaciones finales ordinarias docentes titulares', '11, 14 y 15 de diciembre de 2026'
  UNION ALL SELECT '2026-10-28', NULL, 'Entrega de calificaciones ordinarias de seguimiento TT-I', NULL
  UNION ALL SELECT '2026-11-13', NULL, 'Entrega de calificaciones ordinarias de seguimiento TT-II', NULL
  UNION ALL SELECT '2026-11-13', NULL, 'Entrega de calificaciones extraordinarias de seguimiento TT-I', NULL
  UNION ALL SELECT '2026-12-01', NULL, 'Entrega de calificaciones extraordinarias de seguimiento TT-II', NULL
  UNION ALL SELECT '2026-12-16', NULL, 'Entrega de calificaciones finales extraordinarias CATT', NULL
  UNION ALL SELECT '2026-01-14', '2026-01-16', 'Captura de calificaciones finales extraordinarias docentes titulares', '14 al 16 de enero de 2026'
  UNION ALL SELECT '2026-11-03', '2026-11-30', 'Apertura de Select (plan 2009) para ELECTIVA', '3 al 30 de noviembre de 2026'
  UNION ALL SELECT '2026-09-07', NULL, 'Publicación de propuestas de protocolo (A cursar en 2027-2)', NULL
  UNION ALL SELECT '2026-09-11', NULL, 'Plática informativa (A cursar en 2027-2)', NULL
  UNION ALL SELECT '2026-09-21', '2026-09-25', 'Registro de protocolos', '21 al 25 de septiembre de 2026'
  UNION ALL SELECT '2026-10-08', '2026-10-14', 'Asignación de sinodales', '8 al 14 de octubre de 2026'
  UNION ALL SELECT '2026-10-19', '2026-10-23', 'Primera evaluación de protocolos', '19 al 23 de octubre de 2026'
  UNION ALL SELECT '2026-10-28', NULL, 'Envío de dictámenes de la evaluación', NULL
  UNION ALL SELECT '2026-11-03', '2026-11-09', 'Registro de protocolos reestructurados para segunda evaluación', '3 al 9 de noviembre de 2026'
  UNION ALL SELECT '2026-11-10', '2026-11-17', 'Segunda evaluación de protocolos', '10 al 17 de noviembre de 2026'
  UNION ALL SELECT '2026-11-20', NULL, 'Entrega de dictámenes reestructurados', NULL
  UNION ALL SELECT '2026-12-07', NULL, 'Publicación de propuestas de protocolo (A recursar en 2027-2 TTR)', NULL
  UNION ALL SELECT '2026-12-14', '2026-12-18', 'Registro de protocolos (TTR)', '14 al 18 de diciembre de 2026'
  UNION ALL SELECT '2027-01-08', NULL, 'Junta con la CATT para asignación de sinodales (TTR)', NULL
  UNION ALL SELECT '2027-01-11', '2027-01-15', 'Asignación de sinodales (TTR)', '11 al 15 de enero de 2027'
  UNION ALL SELECT '2027-01-18', '2027-01-22', 'Primera evaluación de protocolos (TTR)', '18 al 22 de enero de 2027'
  UNION ALL SELECT '2027-01-27', NULL, 'Envío de dictámenes de la evaluación (TTR)', NULL
  UNION ALL SELECT '2027-01-28', '2027-02-04', 'Registro de protocolos reestructurados para segunda evaluación (TTR)', '28 de enero al 4 de febrero de 2027'
  UNION ALL SELECT '2027-02-08', '2027-02-12', 'Segunda evaluación de protocolos (TTR)', '8 al 12 de febrero de 2027'
  UNION ALL SELECT '2027-02-15', NULL, 'Entrega de dictámenes reestructurados (TTR)', NULL
) datos
JOIN Usuarios u ON u.Email = 'admin@prottocol.com.mx';

CREATE TABLE notificaciones (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    usuario_id INT UNSIGNED NOT NULL,
    titulo VARCHAR(150) NOT NULL,
    mensaje TEXT NOT NULL,
    tipo ENUM('info', 'accion_requerida', 'aprobado', 'rechazado') NOT NULL DEFAULT 'info',
    url_destino VARCHAR(255) NULL,
    leida TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_notificaciones_usuario_leida_fecha (usuario_id, leida, created_at),
    CONSTRAINT fk_notificaciones_usuario
        FOREIGN KEY (usuario_id) REFERENCES Usuarios(UserId)
        ON UPDATE CASCADE
        ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE migraciones (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    archivo VARCHAR(255) NOT NULL UNIQUE,
    ejecutada_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

INSERT INTO migraciones (archivo)
VALUES
    ('20261124_actualizacion_esquema_tt.sql'),
    ('20261124_02_agregar_rol_profesor_seguimiento.sql'),
    ('20261130_agregar_tipo_tt.sql'),
    ('20261202_notificaciones.sql'),
    ('20261213_datos_base_instalacion.sql');

