# Speech de presentación — PROTTOCOL desde la perspectiva de QA

**Duración estimada:** 12–15 minutos + preguntas
**Rol de quien presenta:** Ingeniero(a) de Software en Aseguramiento de Calidad (QA)

> Las indicaciones entre corchetes `[ ]` son notas para ti (qué mostrar en pantalla o cuándo hacer pausa); no se leen en voz alta.

---

## 1. Apertura (≈1 min)

Buenos días. Mi papel en este proyecto fue el de **ingeniero de aseguramiento de calidad**. Eso significa que mi trabajo no fue solamente "probar que funciona", sino responder una pregunta más importante:

**¿Podemos confiar en que PROTTOCOL hace lo que dice que hace, con datos reales, con usuarios reales y aun cuando alguien intenta usarlo mal?**

PROTTOCOL es el sistema que digitaliza el proceso de Trabajos Terminales de la CATT en ESCOM: desde que un alumno registra su protocolo, pasando por la evaluación de sinodales, la liberación del TT, los formularios con firmas y hasta el seguimiento de sesiones con su profesor.

En los próximos minutos voy a explicar tres cosas:
1. Cómo está diseñada la base de datos y por qué.
2. Las reglas de negocio que definimos y cómo las protegemos.
3. Cómo probamos el sistema, qué encontramos y qué tan confiable es hoy.

---

## 2. Contexto técnico (≈1 min)

El sistema está construido en **PHP 8** sin framework, con **MySQL/MariaDB** como base de datos, acceso mediante **PDO con consultas preparadas**, generación de PDFs con **FPDF/FPDI** y conversión de firmas a imagen con **Ghostscript**.

Manejamos **siete roles**: estudiante, director, sinodal, profesor de seguimiento, miembro CATT, jefe de academia y administrador. Una sola persona puede tener varios roles; por ejemplo, un docente puede ser director en un equipo y sinodal en otro. Esa decisión impacta directamente el diseño de la base de datos, que es lo que explico a continuación.

---

## 3. La base de datos (≈4 min)

[Mostrar el diagrama entidad-relación o la lista de tablas]

La base de datos tiene **35 tablas**, y para explicarla las agrupo en **seis módulos**.

### 3.1 Identidad y roles
- **`Usuarios`** guarda los datos comunes de cualquier persona: nombre, correo único y la contraseña, que **nunca se guarda en texto plano**, sino como *hash* con `password_hash`.
- **`Usuario_Roles`** es una tabla intermedia con llave primaria compuesta `(UserId, Rol)`. Así una persona puede tener varios roles, pero **nunca el mismo rol dos veces**.
- Las especializaciones **`Estudiante`** (con número de boleta único), **`Empleado`** (con número de empleado y departamento) y **`Administradores`** extienden al usuario con relación uno a uno.

### 3.2 Estructura académica
- **`Academia`** y **`Academia_Departamento`**: un departamento no puede repetirse dentro de la misma academia gracias a una restricción `UNIQUE (Nombre, AcadId)`.
- **`DocentesCatalogo`**, **`UnidadAprendizaje`** y su tabla puente alimentan el directorio académico.

### 3.3 Equipos y Trabajo Terminal
- **`Equipo_TT`** representa al equipo con su título y su representante.
- **`Equipo_Asignacion`** relaciona docentes con equipos con un rol: director, sinodal o seguimiento. Su llave primaria es `(EquipoId, UserId)`, lo que garantiza desde la base de datos que **un docente tenga un solo rol dentro del mismo equipo**.
- **`TT`** nace cuando la CATT libera el trabajo: tiene un **`NumeroTT` único**, su tipo (TT1, TT2 o TT-R) y la fecha de presentación.
- En `Estudiante`, el campo `EquipoId` asegura que **un alumno pertenezca a un solo equipo**.

### 3.4 Protocolo y evaluación
- **`Formatos_Subidos`** guarda cada entrega del protocolo en PDF. Su campo `Status` funciona como una **máquina de estados**: `Pendiente → Rechazado` o `Aprobado → RechazadoSinodales` o `AprobadoSinodales`.
- **`Sinodal_Evaluacion`** registra cada dictamen, con la restricción `UNIQUE (FormatoId, UserId)`: **un sinodal no puede dictaminar dos veces la misma versión**, ni aunque la aplicación fallara.
- **`Sinodal_Evaluacion_Detalle`** guarda las diez respuestas del cuestionario.

### 3.5 Formularios con firma
- **`Formulario1`** y **`Formulario1_Firma`** manejan las solicitudes de movimiento (cambio de título, alta o baja de alumno, etc.).
- **`acuses_reporte_tecnico`** y **`acuse_entregas`** manejan el Acuse de Recibo (Formulario 2).
- **`seguimientos_tt`**, **`seguimiento_sesiones`** y **`seguimiento_asistencias_alumnos`** manejan el Formulario 3.
- Todos usan el mismo ciclo de estados: `pendiente_firmas → en_revision_catt → aprobado / rechazado`, y restricciones `UNIQUE` que impiden que una misma persona firme dos veces.

### 3.6 Soporte
- **`calendario`** y **`calendario_participante`** para actividades y presentaciones.
- **`notificaciones`**, con un índice compuesto `(usuario_id, leida, created_at)` pensado para la consulta más frecuente: "mis avisos sin leer, del más reciente al más antiguo".
- **`migraciones`**, que registra qué scripts de actualización ya se aplicaron, para que el esquema pueda evolucionar **sin reinstalar ni perder datos**.

### 3.7 Decisiones de integridad que vale la pena destacar
[Pausa: este es un punto fuerte de la presentación]

Desde QA nos importa que **la base de datos se defienda sola**, no solo la aplicación:

- **`ON DELETE CASCADE`** donde el dato hijo no tiene sentido sin el padre: si se borra un usuario, se borran sus roles y sus notificaciones.
- **`ON DELETE RESTRICT`** donde borrar sería una pérdida grave: **no se puede borrar un equipo que ya tiene TT, alumnos o protocolos**.
- **`ON DELETE SET NULL`** para conservar la historia: si se elimina al miembro CATT que revisó un protocolo, el protocolo se conserva.
- **`CHECK`** en el avance de las sesiones: el porcentaje siempre está entre 0 y 100.
- **`ENUM`** para estados y roles, que impiden valores inventados.
- **Transacciones con `SELECT … FOR UPDATE`** en operaciones críticas, como autorizar un protocolo o asignar sinodales, para que dos miembros de la CATT trabajando al mismo tiempo no generen datos inconsistentes.

---

## 4. Reglas de negocio (≈3 min)

[Mostrar una lámina con la lista]

Estas son las reglas que definimos, y cada una está **implementada en el código y verificada con al menos una prueba automática**:

**Equipos y protocolo**
1. Un equipo tiene **máximo 4 alumnos**, y un alumno pertenece a **un solo equipo**.
2. Un docente participa como máximo en **8 equipos** y tiene **un solo rol por equipo**.
3. El protocolo debe ser **PDF de máximo 10 MB**, y solo los estudiantes pueden registrarlo.
4. Cada equipo tiene **máximo 2 entregas** del protocolo.

**Evaluación**
5. La CATT puede **rechazar con observaciones obligatorias** o **autorizar asignando exactamente 3 sinodales**.
6. Cada sinodal responde un cuestionario de **10 preguntas** y emite **un solo dictamen por versión**.
7. El protocolo solo se aprueba cuando **los tres sinodales aprueban**.
8. Si un sinodal rechaza, hay una **segunda entrega** en la que **solo dictaminan los sinodales que rechazaron**.
9. Si se rechaza la segunda entrega, **el equipo se da de baja** y debe iniciar de nuevo.

**Liberación y formularios**
10. Solo se libera un TT aprobado por sinodales, con **número de TT único**, tipo TT1/TT2, profesor de seguimiento y fecha de presentación.
11. Las firmas son **PDF de máximo 1 MB**, se convierten a imagen y cada firmante firma **una sola vez**.
12. Cuando todas las firmas están completas, el documento pasa a **revisión de la CATT**.
13. El Formulario 1 se descarga **desde 7 días antes** de la presentación; el Acuse, **solo en los 7 días previos y hasta el día** de la presentación.
14. El avance acumulado del seguimiento **nunca puede superar el 100 %**, y una sesión ya firmada **no se puede editar**.

**Seguridad (reglas generales)**
15. Todo formulario exige un **token CSRF**; sin él, la operación se rechaza.
16. Todo dato capturado por un usuario se **escapa** antes de mostrarse, para evitar inyección de código.
17. No se puede eliminar **al último administrador**, ni un administrador puede quitarse a sí mismo ese rol.
18. Las notificaciones solo las abre su dueño y **solo redirigen a rutas internas** del sistema.

---

## 5. Estrategia de pruebas (≈2 min)

[Mostrar la pirámide de pruebas o la tabla de resultados]

Trabajamos en dos niveles:

**Pruebas de componentes — 19 pruebas.** Verifican piezas aisladas: el esquema, la conversión de PDF a imagen, los límites de archivo, las ventanas de descarga y el cálculo del avance.

**Pruebas de extremo a extremo — 68 pruebas.** Aquí está el valor real. El script:
- crea una **base de datos nueva y desechable** a partir del script de instalación,
- ejecuta las migraciones,
- levanta el servidor web,
- y **recorre el proceso completo como lo haría una persona**: registra alumnos, da de alta docentes, envía el protocolo, lo rechaza, lo reenvía, lo evalúan los sinodales, se libera el TT, se firman los formularios y se registran sesiones de seguimiento.

Además de los caminos felices, probamos los **casos negativos**: un alumno ajeno intentando descargar un protocolo, un sinodal dictaminando dos veces, una fecha inválida, un formulario enviado sin token, un nombre con código malicioso. Al final, el script **revisa el log del servidor** para confirmar que no hubo ni un solo error de PHP.

Una decisión importante: **las pruebas nunca tocan la base de datos real**. Usan su propia instancia y su propia base, y al terminar la eliminan junto con los archivos que generaron.

---

## 6. Hallazgos (≈2 min)

[Esta es la parte que más demuestra el valor de QA]

Cuando ejecutamos las 68 pruebas sobre el código original, el resultado fue **32 aprobadas y 36 fallidas**. Las 19 pruebas de componentes pasaban todas, y eso es precisamente la lección: **que cada pieza funcione por separado no garantiza que el proceso completo funcione**.

Encontramos **12 defectos**. Los más relevantes:

- **Crítico:** en la primera entrega, el sistema nunca descontaba a los sinodales que ya habían votado. El protocolo **jamás podía llegar a "Aprobado por sinodales"**, y eso bloqueaba en cascada la liberación del TT, el Formulario 1, el Acuse y el Seguimiento. Es decir, **la mitad del sistema era inalcanzable**.
- **Alto:** en la segunda entrega podía dictaminar un sinodal que no había rechazado, y con su rechazo se daba de baja a todo el equipo.
- **Alto:** los equipos registrados por la CATT no tenían forma de subir su protocolo: un callejón sin salida.
- **Seguridad:** varios formularios del administrador y del calendario no tenían protección CSRF, y el diálogo para eliminar usuarios era vulnerable a inyección de JavaScript.
- **Instalación:** en una instalación nueva el calendario quedaba vacío y no existían departamentos, así que **ni siquiera se podía dar de alta al personal**.
- **Experiencia de usuario:** una expresión regular mal escrita hacía que **todas** las notificaciones mandaran al calendario, y un formulario de dictamen decía "guardado" sin guardar nada.

Después de corregirlos, el resultado es **68 de 68 pruebas de extremo a extremo y 19 de 19 de componentes**. También validamos que la migración nueva funciona sobre una base de datos ya existente, sin perder información.

---

## 7. Trazabilidad (≈30 s)

Documentamos **37 casos de uso** en cuatro diagramas UML, cada uno con precondiciones, flujo principal, flujos alternos y postcondiciones. Además, construimos una **matriz de trazabilidad** que conecta cada caso de uso con el archivo que lo implementa y con las pruebas que lo validan. Hoy, **32 de los 37 casos tienen evidencia automática**, uno la tiene de forma parcial y cuatro requieren validación manual, y eso está declarado explícitamente.

---

## 8. Riesgos conocidos y siguientes pasos (≈1 min)

Parte de ser honestos como QA es decir **qué no está resuelto**:
- El inicio de sesión y el registro aún no tienen token CSRF (riesgo bajo).
- Aprobar un cambio de título en el Formulario 1 no actualiza todavía el título del TT.
- Al emitir un dictamen no se notifica a los alumnos ni a la CATT.
- Algunos casos, como programar presentaciones o consultar la evaluación, se validan manualmente.

Nuestra recomendación es **integrar las pruebas a cada cambio del código**, para que ningún defecto que ya corregimos vuelva a aparecer.

---

## 9. Cierre (≈30 s)

Para cerrar: la calidad no se agrega al final, **se diseña desde la base de datos**, se expresa en **reglas claras** y se **demuestra con evidencia**. Pasamos de un sistema en el que más de la mitad de las pruebas fallaban, y cuyo flujo principal no podía completarse, a uno que **recorre de principio a fin todo el proceso de un Trabajo Terminal** y que tiene una prueba automática detrás de cada regla importante.

Muchas gracias. Con gusto respondo sus preguntas.

---

## Anexo: preguntas probables y respuestas sugeridas

**¿Por qué una tabla `Usuario_Roles` en lugar de una columna `rol` en `Usuarios`?**
Porque un docente puede ser director y sinodal a la vez. Con una columna habría que duplicar usuarios o concatenar texto; con la tabla intermedia la base de datos garantiza que no se repitan roles.

**¿Por qué guardan los PDF del protocolo en la base de datos y las firmas en disco?**
El protocolo es el documento oficial y queda versionado junto con su estado (`MEDIUMBLOB`). Las firmas se guardan como archivo porque además se convierten a PNG para insertarlas en los documentos finales.

**¿Cómo evitan la inyección SQL?**
Todas las consultas que reciben datos del usuario usan sentencias preparadas de PDO; los valores nunca se concatenan dentro del SQL.

**¿Qué es CSRF y por qué importa?**
Es un ataque en el que otra página hace que tu navegador envíe un formulario sin que te des cuenta, aprovechando tu sesión abierta. Por ejemplo, podría eliminar usuarios si el administrador visita un sitio malicioso. El token aleatorio por sesión lo impide; lo comprobamos con pruebas que envían formularios falsificados.

**¿Por qué las pruebas de componentes pasaban si el sistema estaba roto?**
Porque cada función se probaba con datos preparados a mano. El defecto crítico estaba en la **interacción** entre pasos (asignar sinodales → votar → contar pendientes). Solo una prueba que recorre el flujo completo lo podía detectar.

**¿Cómo se actualiza una base de datos que ya está en uso?**
Con `php migrate.php`. Revisa la tabla `migraciones`, aplica solo los scripts que faltan y los registra. Los scripts son idempotentes, así que ejecutarlos dos veces no duplica información.

**¿Cómo se ejecutan las pruebas?**
Con `php tests/pruebas_e2e.php` (de extremo a extremo) y `php tests/run_tests.php` (componentes). La primera crea y elimina su propia base de datos, cuyo nombre debe terminar en `_pruebas` para que nunca se ejecute sobre la base real.
