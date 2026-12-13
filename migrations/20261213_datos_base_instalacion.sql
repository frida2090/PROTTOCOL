-- Datos base que faltaban en instalaciones nuevas y existentes.
-- 1) Departamentos: Empleado.DeptId es obligatorio y no hay pantalla para crearlos, por lo que
--    sin ellos el administrador no puede dar de alta directores, sinodales ni miembros CATT.
-- 2) Calendario institucional: la semilla original dependía de la cuenta inexistente
--    profesor@catt.local y no insertaba nada. Solo se siembra si el calendario está vacío.
-- Es idempotente: puede ejecutarse aunque los datos ya existan.

INSERT INTO Academia (Nombre)
SELECT 'Escuela Superior de Cómputo' FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM Academia_Departamento);

INSERT INTO Academia_Departamento (Nombre, AcadId)
SELECT d.Nombre, a.AcadId
FROM (
    SELECT 'Ciencias e Ingeniería de la Computación' AS Nombre
    UNION ALL SELECT 'Ingeniería en Sistemas Computacionales'
    UNION ALL SELECT 'Formación Básica'
    UNION ALL SELECT 'Formación Integral e Institucional'
) d
JOIN Academia a ON a.Nombre = 'Escuela Superior de Cómputo'
WHERE NOT EXISTS (
    SELECT 1 FROM Academia_Departamento x WHERE x.AcadId = a.AcadId AND x.Nombre = d.Nombre
);

INSERT INTO calendario (fecha, fecha_fin, actividad, descripcion, creado_por_user_id)
SELECT datos.fecha, datos.fecha_fin, datos.actividad, datos.descripcion, admin.UserId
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
JOIN (
    SELECT MIN(ur.UserId) AS UserId FROM Usuario_Roles ur WHERE ur.Rol = 'admin'
) admin ON admin.UserId IS NOT NULL
WHERE NOT EXISTS (SELECT 1 FROM calendario);
