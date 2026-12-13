<?php
declare(strict_types=1);

/*
 * Pruebas de extremo a extremo (E2E) de PROTTOCOL.
 *
 * 1. Crea desde cero una base de datos DESECHABLE (por defecto `prottocol_e2e_pruebas`)
 *    importando database/PROTTOCOL.sql. Nunca toca la base `catt_prottocol`.
 * 2. Levanta el servidor embebido de PHP sobre public/ apuntando a esa base.
 * 3. Simula a cada actor por HTTP real (sesiones, tokens CSRF, carga de PDFs) y
 *    verifica el resultado en pantalla y en la base de datos.
 *
 * Uso:   php tests/pruebas_e2e.php
 * Entorno (opcional): TEST_DB_HOST, TEST_DB_PORT, TEST_DB_USER, TEST_DB_PASS,
 *                     TEST_DB_NAME (debe terminar en _pruebas), TEST_HTTP_PORT.
 */

if (PHP_SAPI !== 'cli') {
    exit("Solo se ejecuta desde la terminal.\n");
}
if (!extension_loaded('curl')) {
    fwrite(STDERR, "Se requiere la extensión curl de PHP.\n");
    exit(1);
}

require_once __DIR__ . '/../vendor/autoload.php';

$raiz = dirname(__DIR__);
$dbHost = getenv('TEST_DB_HOST') ?: '127.0.0.1';
$dbPort = (int) (getenv('TEST_DB_PORT') ?: 3306);
$dbUser = getenv('TEST_DB_USER') ?: 'root';
$dbPass = getenv('TEST_DB_PASS') ?: '';
$dbName = getenv('TEST_DB_NAME') ?: 'prottocol_e2e_pruebas';
$httpPort = (int) (getenv('TEST_HTTP_PORT') ?: 8765);
$base = "http://127.0.0.1:{$httpPort}/";

if (!preg_match('/^[a-z0-9_]+_pruebas$/', $dbName)) {
    fwrite(STDERR, "Por seguridad TEST_DB_NAME debe terminar en _pruebas.\n");
    exit(1);
}

$tmp = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'prottocol_e2e_' . bin2hex(random_bytes(4));
mkdir($tmp, 0700, true);

// Archivos de firma existentes antes de las pruebas: al final se borran solo los nuevos.
$listarStorage = static function () use ($raiz): array {
    $archivos = [];
    if (is_dir($raiz . '/storage')) {
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($raiz . '/storage', FilesystemIterator::SKIP_DOTS));
        foreach ($it as $archivo) {
            if ($archivo->isFile()) {
                $archivos[] = $archivo->getPathname();
            }
        }
    }
    return $archivos;
};
$storageInicial = $listarStorage();

// ---------------------------------------------------------------------------
// Utilidades
// ---------------------------------------------------------------------------

function e2eSepararSql(string $sql): array
{
    $sentencias = [];
    $actual = '';
    $comilla = null;
    $comentarioLinea = false;
    $comentarioBloque = false;
    $n = strlen($sql);
    for ($i = 0; $i < $n; $i++) {
        $c = $sql[$i];
        $s = $sql[$i + 1] ?? '';
        if ($comentarioLinea) {
            if ($c === "\n") {
                $comentarioLinea = false;
                $actual .= "\n";
            }
            continue;
        }
        if ($comentarioBloque) {
            if ($c === '*' && $s === '/') {
                $comentarioBloque = false;
                $i++;
            }
            continue;
        }
        if ($comilla !== null) {
            $actual .= $c;
            if ($c === '\\' && $comilla !== '`') {
                $actual .= $sql[++$i] ?? '';
            } elseif ($c === $comilla) {
                if ($s === $comilla) {
                    $actual .= $sql[++$i];
                } else {
                    $comilla = null;
                }
            }
            continue;
        }
        if ($c === '#' || ($c === '-' && $s === '-' && ctype_space($sql[$i + 2] ?? ' '))) {
            $comentarioLinea = true;
        } elseif ($c === '/' && $s === '*') {
            $comentarioBloque = true;
            $i++;
        } elseif (in_array($c, ["'", '"', '`'], true)) {
            $comilla = $c;
            $actual .= $c;
        } elseif ($c === ';') {
            if (trim($actual) !== '') {
                $sentencias[] = trim($actual);
            }
            $actual = '';
        } else {
            $actual .= $c;
        }
    }
    if (trim($actual) !== '') {
        $sentencias[] = trim($actual);
    }
    return $sentencias;
}

final class Cliente
{
    public int $status = 0;
    public string $body = '';
    public ?string $location = null;
    public string $contentType = '';
    private string $cookies;

    public function __construct(private string $base, string $tmp, public string $nombre)
    {
        $this->cookies = $tmp . DIRECTORY_SEPARATOR . 'cookies_' . preg_replace('/\W/', '_', $nombre) . '.txt';
    }

    public function get(string $ruta): self
    {
        return $this->peticion('GET', $ruta, null);
    }

    public function post(string $ruta, array $campos, bool $multipart = false): self
    {
        return $this->peticion('POST', $ruta, $multipart ? $campos : http_build_query($campos));
    }

    /** Sigue redirecciones (máx. 5) y devuelve el cuerpo final. */
    public function seguir(): self
    {
        for ($i = 0; $i < 5 && $this->location !== null; $i++) {
            $this->get($this->location);
        }
        return $this;
    }

    /**
     * Token CSRF legítimo de la sesión. Si la página indicada no muestra un formulario
     * (por ejemplo, porque redirige), se toma de otra pantalla de la misma sesión: así
     * se comprueba que la regla la aplica el servidor y no solo la interfaz.
     */
    public function token(string $ruta): string
    {
        foreach ([$ruta, 'formulario1.php', 'acuseReporteTecnico.php', 'seguimientoTT.php', 'calendario.php'] as $pagina) {
            $this->get($pagina);
            if (preg_match('/name="csrf_token" value="([a-f0-9]+)"/', $this->body, $m)) {
                return $m[1];
            }
        }
        return '';
    }

    public function login(string $correo, string $password): self
    {
        return $this->post('login.php', ['correo' => $correo, 'password' => $password]);
    }

    public function alerta(): string
    {
        return preg_match('/<div class="alert alert-(\w+)"[^>]*>(.*?)<\/div>/s', $this->body, $m)
            ? $m[1] . ': ' . html_entity_decode(trim(strip_tags($m[2])), ENT_QUOTES, 'UTF-8')
            : '';
    }

    private function peticion(string $metodo, string $ruta, string|array|null $datos): self
    {
        $url = str_starts_with($ruta, 'http') ? $ruta : $this->base . ltrim($ruta, '/');
        $ch = curl_init($url);
        $cabeceras = [];
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_COOKIEJAR => $this->cookies,
            CURLOPT_COOKIEFILE => $this->cookies,
            CURLOPT_TIMEOUT => 60,
            CURLOPT_HEADERFUNCTION => static function ($ch, string $linea) use (&$cabeceras): int {
                $partes = explode(':', $linea, 2);
                if (count($partes) === 2) {
                    $cabeceras[strtolower(trim($partes[0]))] = trim($partes[1]);
                }
                return strlen($linea);
            },
        ]);
        if ($metodo === 'POST') {
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, $datos);
        }
        $cuerpo = curl_exec($ch);
        if ($cuerpo === false) {
            throw new RuntimeException('HTTP ' . $metodo . ' ' . $url . ': ' . curl_error($ch));
        }
        $this->status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        $this->body = (string) $cuerpo;
        $this->location = $cabeceras['location'] ?? null;
        $this->contentType = $cabeceras['content-type'] ?? '';
        return $this;
    }
}

function crearPdf(string $ruta, string $texto): string
{
    $pdf = new \setasign\Fpdi\Fpdi();
    $pdf->AddPage();
    $pdf->SetFont('Arial', 'B', 16);
    $pdf->Cell(0, 10, $texto);
    $pdf->Output('F', $ruta);
    return $ruta;
}

// ---------------------------------------------------------------------------
// Registro de resultados
// ---------------------------------------------------------------------------

$resultados = [];
function prueba(string $id, string $modulo, string $caso, string $esperado, callable $fn): void
{
    global $resultados;
    $inicio = microtime(true);
    try {
        $obtenido = (string) $fn();
    } catch (Throwable $e) {
        $obtenido = 'ERROR: ' . $e->getMessage();
    }
    $estado = $obtenido === $esperado ? 'PASS' : 'FAIL';
    $resultados[] = compact('id', 'modulo', 'caso', 'esperado', 'obtenido', 'estado') + ['ms' => (microtime(true) - $inicio) * 1000];
    printf("[%s] %-8s %s%s\n", $estado, $id, $caso, $estado === 'FAIL' ? "  ->  esperado «{$esperado}», obtenido «{$obtenido}»" : '');
}

// ---------------------------------------------------------------------------
// 1. Instalación desde cero
// ---------------------------------------------------------------------------

$admin = new PDO("mysql:host={$dbHost};port={$dbPort};charset=utf8mb4", $dbUser, $dbPass, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);
$admin->exec("DROP DATABASE IF EXISTS `{$dbName}`");

prueba('INS-01', 'Instalación', 'Importa database/PROTTOCOL.sql en base vacía', 'Importado', static function () use ($admin, $raiz, $dbName): string {
    $sql = (string) file_get_contents($raiz . '/database/PROTTOCOL.sql');
    $sql = str_replace('catt_prottocol', $dbName, $sql);
    foreach (e2eSepararSql($sql) as $sentencia) {
        $admin->exec($sentencia);
    }
    return 'Importado';
});

$db = new PDO("mysql:host={$dbHost};port={$dbPort};dbname={$dbName};charset=utf8mb4", $dbUser, $dbPass, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);
$uno = static function (string $sql, array $p = []) use ($db): mixed {
    $q = $db->prepare($sql);
    $q->execute($p);
    return $q->fetchColumn();
};

prueba('INS-02', 'Instalación', 'El calendario institucional trae actividades precargadas', 'Con actividades', static fn (): string => (int) $uno('SELECT COUNT(*) FROM calendario') > 0 ? 'Con actividades' : 'Vacío');
prueba('INS-03', 'Instalación', 'Existen departamentos para dar de alta personal', 'Con departamentos', static fn (): string => (int) $uno('SELECT COUNT(*) FROM Academia_Departamento') > 0 ? 'Con departamentos' : 'Sin departamentos');

$entornoServidor = array_merge(getenv(), [
    'DB_HOST' => $dbHost . ';port=' . $dbPort,
    'DB_NAME' => $dbName,
    'DB_USER' => $dbUser,
    'DB_PASS' => $dbPass,
]);

prueba('INS-04', 'Instalación', 'php migrate.php en instalación nueva', 'exit 0', static function () use ($raiz, $entornoServidor): string {
    $p = proc_open([PHP_BINARY, $raiz . '/migrate.php'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $raiz, $entornoServidor);
    stream_get_contents($pipes[1]);
    $err = stream_get_contents($pipes[2]);
    $code = proc_close($p);
    return $code === 0 ? 'exit 0' : 'exit ' . $code . ' ' . trim($err);
});
prueba('INS-05', 'Instalación', 'php database/sembrar_demo_catt.php en instalación nueva', 'exit 0', static function () use ($raiz, $entornoServidor): string {
    $p = proc_open([PHP_BINARY, $raiz . '/database/sembrar_demo_catt.php'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $raiz, $entornoServidor);
    stream_get_contents($pipes[1]);
    $err = stream_get_contents($pipes[2]);
    $code = proc_close($p);
    return $code === 0 ? 'exit 0' : 'exit ' . $code . ' ' . trim($err);
});

// Servidor HTTP embebido
$logServidor = $tmp . DIRECTORY_SEPARATOR . 'servidor.log';
$servidor = proc_open(
    [PHP_BINARY, '-d', 'display_errors=0', '-d', 'log_errors=1', '-d', 'error_log=' . $logServidor, '-S', "127.0.0.1:{$httpPort}", '-t', $raiz . '/public'],
    [1 => ['file', $tmp . '/stdout.log', 'w'], 2 => ['file', $tmp . '/stderr.log', 'w']],
    $pipes,
    $raiz,
    $entornoServidor
);
register_shutdown_function(static function () use ($servidor): void {
    if (is_resource($servidor)) {
        proc_terminate($servidor);
    }
});
for ($i = 0; $i < 50; $i++) {
    $f = @fsockopen('127.0.0.1', $httpPort);
    if ($f) {
        fclose($f);
        break;
    }
    usleep(100000);
}

$pdfProtocolo = crearPdf($tmp . '/protocolo.pdf', 'Protocolo de prueba');
$pdfFirma = crearPdf($tmp . '/firma.pdf', 'Firma autografa');
file_put_contents($tmp . '/firma.txt', 'no soy un pdf');

// ---------------------------------------------------------------------------
// 2. Autenticación y registro
// ---------------------------------------------------------------------------

$adm = new Cliente($base, $tmp, 'admin');
prueba('AUT-01', 'Autenticación', 'Admin de ejemplo inicia sesión (123456789)', 'panelAdmin.php', static fn (): string => (string) $adm->login('admin@prottocol.com.mx', '123456789')->location);
prueba('AUT-02', 'Autenticación', 'Contraseña incorrecta muestra error', 'Rechazado', static function () use ($base, $tmp): string {
    $c = new Cliente($base, $tmp, 'intruso');
    $c->login('admin@prottocol.com.mx', 'incorrecta');
    return $c->location === null && str_contains($c->body, 'no son correctos') ? 'Rechazado' : 'Aceptado';
});

$alumnos = [];
prueba('AUT-03', 'Registro', 'Registro público de 9 estudiantes', '9 creados', static function () use ($base, $tmp, &$alumnos, $uno): string {
    for ($i = 1; $i <= 9; $i++) {
        $c = new Cliente($base, $tmp, 'alumno' . $i);
        $correo = "alumno{$i}@prueba.test";
        $c->post('registro.php', [
            'nombre' => 'Alumno' . $i, 'apellido_paterno' => 'Prueba' . chr(64 + $i), 'apellido_materno' => 'E2E',
            'correo' => $correo, 'noBoleta' => '20266300' . str_pad((string) $i, 2, '0', STR_PAD_LEFT),
            'password' => 'Alumno123', 'confirm_password' => 'Alumno123',
        ]);
        $c->login($correo, 'Alumno123');
        $alumnos[$i] = ['c' => $c, 'id' => (int) $uno('SELECT UserId FROM Usuarios WHERE Email = ?', [$correo])];
    }
    return count(array_filter($alumnos, static fn ($a) => $a['id'] > 0)) . ' creados';
});
prueba('AUT-04', 'Registro', 'Correo duplicado es rechazado', 'Rechazado', static function () use ($base, $tmp): string {
    $c = new Cliente($base, $tmp, 'dup');
    $c->post('registro.php', ['nombre' => 'X', 'apellido_paterno' => 'Y', 'apellido_materno' => 'Z', 'correo' => 'alumno1@prueba.test', 'noBoleta' => '9999999999', 'password' => 'Alumno123', 'confirm_password' => 'Alumno123']);
    return str_contains($c->body, 'ya está registrado') ? 'Rechazado' : 'Aceptado';
});
prueba('AUT-05', 'Control de acceso', 'Estudiante no entra al panel de administración', 'login.php', static fn (): string => (string) $alumnos[1]['c']->get('panelAdmin.php')->location);
prueba('AUT-06', 'Control de acceso', 'Anónimo no entra al panel de alumno', 'login.php', static fn (): string => (string) (new Cliente($base, $tmp, 'anon'))->get('panelAlumno.php')->location);

// ---------------------------------------------------------------------------
// 3. Administración de usuarios
// ---------------------------------------------------------------------------

$crearPersonal = static function (string $clave, string $nombre, array $roles, int $deptId) use ($adm, $uno): int {
    $tok = $adm->token('panelAdmin.php?modal=usuarios');
    $adm->post('panelAdmin.php', [
        'csrf_token' => $tok, 'formulario' => 'alta_usuario', 'nombre' => $nombre, 'apellido_paterno' => 'Docente', 'apellido_materno' => $clave,
        'correo' => strtolower($clave) . '@prueba.test', 'noBoleta' => '', 'numero_empleado' => 'EMP-' . $clave, 'departamento_id' => (string) $deptId,
        'docente_catalogo_id' => '', 'roles' => $roles, 'password' => 'Docente123', 'confirm_password' => 'Docente123',
    ]);
    return (int) $uno('SELECT UserId FROM Usuarios WHERE Email = ?', [strtolower($clave) . '@prueba.test']);
};
$deptId = (int) ($uno('SELECT MIN(DeptId) FROM Academia_Departamento') ?: 0);
prueba('ADM-01', 'Administración', 'Admin da de alta un miembro CATT en instalación limpia', 'Creado', static function () use ($crearPersonal, $deptId): string {
    return $crearPersonal('CATT1', 'Miembro', ['miembroCatt'], max($deptId, 1)) > 0 ? 'Creado' : 'No creado';
});
if ((int) $uno('SELECT COUNT(*) FROM Academia_Departamento') === 0) {
    // Solución temporal para que el resto de los escenarios pueda ejecutarse.
    $db->exec("INSERT INTO Academia (Nombre) VALUES ('Academia de prueba')");
    $db->exec("INSERT INTO Academia_Departamento (Nombre, AcadId) VALUES ('Departamento de prueba', LAST_INSERT_ID())");
    $deptId = (int) $uno('SELECT MIN(DeptId) FROM Academia_Departamento');
    $crearPersonal('CATT1', 'Miembro', ['miembroCatt'], $deptId);
}
$deptId = (int) $uno('SELECT MIN(DeptId) FROM Academia_Departamento');
$ids = [];
prueba('ADM-02', 'Administración', 'Alta de 2 directores, 4 sinodales y 1 profesor de seguimiento', '7 creados', static function () use (&$ids, $crearPersonal, $deptId): string {
    foreach (['D1' => ['director'], 'D2' => ['director'], 'S1' => ['sinodal'], 'S2' => ['sinodal'], 'S3' => ['sinodal'], 'S4' => ['sinodal'], 'P1' => ['profesor_seguimiento']] as $clave => $roles) {
        $ids[$clave] = $crearPersonal($clave, 'Prof' . $clave, $roles, $deptId);
    }
    return count(array_filter($ids)) . ' creados';
});
$ids['CATT1'] = (int) $uno("SELECT UserId FROM Usuarios WHERE Email = 'catt1@prueba.test'");
prueba('ADM-03', 'Administración', 'Admin no puede quitarse su propio rol de administrador', 'Bloqueado', static function () use ($adm, $uno): string {
    $tok = $adm->token('panelAdmin.php?modal=usuarios');
    $adm->post('panelAdmin.php', ['csrf_token' => $tok, 'formulario' => 'actualizar_roles', 'usuario_id' => '1', 'roles_actualizados' => ['miembroCatt']]);
    return (int) $uno("SELECT COUNT(*) FROM Usuario_Roles WHERE UserId = 1 AND Rol = 'admin'") === 1 ? 'Bloqueado' : 'Se quitó';
});
prueba('SEG-CSRF-01', 'Seguridad', 'POST forjado (sin token CSRF) no elimina usuarios', 'Usuario conservado', static function () use ($adm, $alumnos, $uno): string {
    $adm->post('panelAdmin.php', ['formulario' => 'baja_usuario', 'usuario_id' => (string) $alumnos[9]['id']]);
    return (int) $uno('SELECT COUNT(*) FROM Usuarios WHERE UserId = ?', [$alumnos[9]['id']]) === 1 ? 'Usuario conservado' : 'Usuario eliminado';
});
prueba('SEG-CSRF-02', 'Seguridad', 'POST forjado (sin token CSRF) no crea administradores', 'No creado', static function () use ($adm, $uno, $deptId): string {
    $adm->post('panelAdmin.php', ['formulario' => 'alta_usuario', 'nombre' => 'Atacante', 'apellido_paterno' => 'X', 'apellido_materno' => 'Y', 'correo' => 'atacante@prueba.test', 'numero_empleado' => 'EVIL', 'departamento_id' => (string) $deptId, 'roles' => ['admin'], 'password' => 'Atacante123', 'confirm_password' => 'Atacante123']);
    return (int) $uno("SELECT COUNT(*) FROM Usuarios WHERE Email = 'atacante@prueba.test'") === 0 ? 'No creado' : 'Creado';
});

$cuentas = [];
foreach (['CATT1', 'D1', 'D2', 'S1', 'S2', 'S3', 'S4', 'P1'] as $clave) {
    $cuentas[$clave] = new Cliente($base, $tmp, $clave);
    $cuentas[$clave]->login(strtolower($clave) . '@prueba.test', 'Docente123');
}
$catt = $cuentas['CATT1'];
prueba('AUT-07', 'Autenticación', 'Cada rol aterriza en su panel', 'OK', static function () use ($base, $tmp): string {
    $esperado = ['catt1' => 'panelMiembroCatt.php', 'd1' => 'panelProfesor.php', 's1' => 'panelProfesor.php', 'p1' => 'panelProfesor.php'];
    foreach ($esperado as $u => $panel) {
        $c = new Cliente($base, $tmp, 'chk' . $u);
        if ($c->login($u . '@prueba.test', 'Docente123')->location !== $panel) {
            return $u . ' -> ' . $c->location;
        }
    }
    return 'OK';
});

// ---------------------------------------------------------------------------
// 4. Calendario
// ---------------------------------------------------------------------------

prueba('CAL-01', 'Calendario', 'CATT agrega una actividad válida', 'Agregada', static function () use ($catt, $uno): string {
    $tok = $catt->token('calendario.php');
    $catt->post('calendario.php', ['csrf_token' => $tok, 'formulario' => 'actividad', 'fecha' => '2026-12-20', 'fecha_fin' => '', 'actividad' => 'Actividad E2E', 'descripcion' => 'Prueba']);
    return (int) $uno("SELECT COUNT(*) FROM calendario WHERE actividad = 'Actividad E2E'") === 1 ? 'Agregada' : 'No agregada';
});
prueba('CAL-02', 'Calendario', 'POST forjado (sin token CSRF) no agrega actividad', 'Rechazado', static function () use ($catt, $uno): string {
    $catt->post('calendario.php', ['formulario' => 'actividad', 'fecha' => '2026-12-21', 'actividad' => 'Forjada E2E']);
    return (int) $uno("SELECT COUNT(*) FROM calendario WHERE actividad = 'Forjada E2E'") === 0 ? 'Rechazado' : 'Agregada';
});
prueba('CAL-03', 'Calendario', 'Fecha inválida muestra error y no provoca HTTP 500', 'HTTP 200 con error', static function () use ($catt): string {
    $tok = $catt->token('calendario.php');
    $catt->post('calendario.php', ['csrf_token' => $tok, 'formulario' => 'actividad', 'fecha' => 'no-es-fecha', 'actividad' => 'Fecha mala']);
    return $catt->status === 200 && str_contains($catt->body, 'alert-error') ? 'HTTP 200 con error' : 'HTTP ' . $catt->status;
});
prueba('CAL-04', 'Calendario', 'Alumno no puede crear actividades', 'Rechazado', static function () use ($alumnos, $uno): string {
    $c = $alumnos[1]['c'];
    $tok = $c->token('calendario.php');
    $c->post('calendario.php', ['csrf_token' => $tok, 'formulario' => 'actividad', 'fecha' => '2026-12-22', 'actividad' => 'Alumno E2E']);
    return (int) $uno("SELECT COUNT(*) FROM calendario WHERE actividad = 'Alumno E2E'") === 0 ? 'Rechazado' : 'Agregada';
});

// ---------------------------------------------------------------------------
// 5. Protocolo (equipo 1: alumnos 1 y 2, director D1)
// ---------------------------------------------------------------------------

$enviarProtocolo = static function (Cliente $c, string $titulo, array $companeros, array $directores) use ($pdfProtocolo): Cliente {
    $tok = $c->token('tramiteProtocolo.php');
    $campos = ['csrf_token' => $tok, 'titulo' => $titulo, 'descripcion' => 'Descripción ' . $titulo, 'archivo' => new CURLFile($pdfProtocolo, 'application/pdf', 'protocolo.pdf')];
    foreach (array_values($companeros) as $i => $id) {
        $campos["companeros[{$i}]"] = (string) $id;
    }
    foreach (array_values($directores) as $i => $id) {
        $campos["directores[{$i}]"] = (string) $id;
    }
    return $c->post('tramiteProtocolo.php', $campos, true);
};
$equipoDe = static fn (int $alumnoId): int => (int) $uno('SELECT COALESCE(EquipoId, 0) FROM Estudiante WHERE UserId = ?', [$alumnoId]);
$ultimoFormato = static fn (int $equipoId): array => $db->query('SELECT FormatoId, Status FROM Formatos_Subidos WHERE EquipoId = ' . $equipoId . ' ORDER BY FormatoId DESC LIMIT 1')->fetch() ?: ['FormatoId' => 0, 'Status' => '—'];
$autorizar = static function (int $formatoId, array $sinodales) use ($catt): Cliente {
    $tok = $catt->token('panelMiembroCatt.php?modal=revisiones');
    $campos = ['csrf_token' => $tok, 'formulario' => 'autorizar_protocolo', 'formato_id' => (string) $formatoId];
    foreach (array_values($sinodales) as $i => $id) {
        $campos["sinodales[{$i}]"] = (string) $id;
    }
    return $catt->post('panelMiembroCatt.php', $campos);
};
$dictaminar = static function (Cliente $c, int $formatoId, string $dictamen): Cliente {
    $tok = $c->token('evaluarProtocolo.php?formato=' . $formatoId);
    $campos = ['csrf_token' => $tok, 'formato' => (string) $formatoId, 'dictamen' => $dictamen, 'observaciones' => 'Dictamen E2E ' . $dictamen, 'fecha_evaluacion' => date('Y-m-d')];
    for ($n = 1; $n <= 10; $n++) {
        $campos["preguntas[{$n}][respuesta]"] = $dictamen === 'aprobado' ? 'SI' : 'NO';
        $campos["preguntas[{$n}][observaciones]"] = '';
    }
    // Se envía también aunque la página haya redirigido (simula un POST directo).
    return $c->post('evaluarProtocolo.php?formato=' . $formatoId, $campos);
};
$notificaciones = static fn (int $userId, string $titulo): int => (int) $uno('SELECT COUNT(*) FROM notificaciones WHERE usuario_id = ? AND titulo LIKE ?', [$userId, '%' . $titulo . '%']);

prueba('PRO-01', 'Protocolo', 'Alumno envía protocolo con compañero y director', 'Pendiente', static function () use ($enviarProtocolo, $alumnos, $ids, $equipoDe, $ultimoFormato): string {
    $enviarProtocolo($alumnos[1]['c'], 'Sistema E2E Uno', [$alumnos[2]['id']], [$ids['D1']]);
    $equipo = $equipoDe($alumnos[1]['id']);
    return $equipo > 0 && $equipoDe($alumnos[2]['id']) === $equipo ? $ultimoFormato($equipo)['Status'] : 'Sin equipo';
});
$equipo1 = $equipoDe($alumnos[1]['id']);
prueba('PRO-02', 'Protocolo', 'CATT recibe notificación del protocolo nuevo', '1', static fn (): string => (string) $notificaciones($ids['CATT1'], 'Nuevo protocolo'));
prueba('PRO-03', 'Protocolo', 'Alumno ajeno no puede descargar el PDF del protocolo', 'Denegado', static function () use ($alumnos, $ultimoFormato, $equipo1): string {
    $c = $alumnos[3]['c']->get('descargarFormato.php?id=' . $ultimoFormato($equipo1)['FormatoId']);
    return $c->status === 302 && !str_starts_with($c->body, '%PDF') ? 'Denegado' : 'Descargado';
});
prueba('PRO-04', 'Protocolo', 'Integrante del equipo sí descarga su PDF', 'PDF', static fn (): string => str_starts_with($alumnos[2]['c']->get('descargarFormato.php?id=' . $ultimoFormato($equipo1)['FormatoId'])->body, '%PDF') ? 'PDF' : 'Sin PDF');
prueba('PRO-05', 'Protocolo', 'CATT rechaza con observaciones', 'Rechazado', static function () use ($catt, $ultimoFormato, $equipo1): string {
    $tok = $catt->token('panelMiembroCatt.php?modal=revisiones');
    $catt->post('panelMiembroCatt.php', ['csrf_token' => $tok, 'formulario' => 'rechazar_protocolo', 'formato_id' => (string) $ultimoFormato($equipo1)['FormatoId'], 'observaciones_rechazo' => 'Falta cronograma']);
    return $ultimoFormato($equipo1)['Status'];
});
prueba('PRO-06', 'Protocolo', 'Alumnos reciben notificación del rechazo de la CATT', '1', static fn (): string => (string) $notificaciones($alumnos[1]['id'], 'rechaz'));
prueba('PRO-07', 'Protocolo', 'Alumno reenvía protocolo corregido', 'Pendiente', static function () use ($enviarProtocolo, $alumnos, $ultimoFormato, $equipo1): string {
    $enviarProtocolo($alumnos[1]['c'], 'Sistema E2E Uno', [], []);
    return $ultimoFormato($equipo1)['Status'];
});
prueba('PRO-08', 'Protocolo', 'CATT autoriza y asigna 3 sinodales', 'Aprobado/3', static function () use ($autorizar, $ultimoFormato, $equipo1, $ids, $uno): string {
    $autorizar($ultimoFormato($equipo1)['FormatoId'], [$ids['S1'], $ids['S2'], $ids['S3']]);
    return $ultimoFormato($equipo1)['Status'] . '/' . $uno("SELECT COUNT(*) FROM Equipo_Asignacion WHERE EquipoId = ? AND Rol = 'sinodal'", [$equipo1]);
});
prueba('PRO-09', 'Protocolo', 'Los 3 sinodales aprueban: queda AprobadoSinodales', 'AprobadoSinodales', static function () use ($dictaminar, $cuentas, $ultimoFormato, $equipo1): string {
    $f = $ultimoFormato($equipo1)['FormatoId'];
    foreach (['S1', 'S2', 'S3'] as $s) {
        $dictaminar($cuentas[$s], $f, 'aprobado');
    }
    return $ultimoFormato($equipo1)['Status'];
});
prueba('PRO-10', 'Protocolo', 'Un sinodal no puede dictaminar dos veces', '3', static function () use ($dictaminar, $cuentas, $ultimoFormato, $equipo1, $uno): string {
    $f = $ultimoFormato($equipo1)['FormatoId'];
    $dictaminar($cuentas['S1'], $f, 'rechazado');
    return (string) $uno('SELECT COUNT(*) FROM Sinodal_Evaluacion WHERE FormatoId = ?', [$f]);
});
$fechaPresentacion = (new DateTimeImmutable('today'))->modify('+5 days')->format('Y-m-d');
$liberarTT = static function (int $equipoId, string $numero) use ($catt, $ids, $fechaPresentacion): Cliente {
    $tok = $catt->token('panelMiembroCatt.php?modal=numero_tt');
    return $catt->post('panelMiembroCatt.php', ['csrf_token' => $tok, 'formulario' => 'asignar_numero_tt', 'equipo_id' => (string) $equipoId, 'numero_tt' => $numero, 'tipo_tt' => 'TT1', 'profesor_seguimiento_id' => (string) $ids['P1'], 'fecha_presentacion' => $fechaPresentacion]);
};
prueba('PRO-11', 'Protocolo', 'CATT libera el TT con número, tipo, seguimiento y fecha', 'TT-E2E-001', static function () use ($liberarTT, $equipo1, $uno): string {
    $liberarTT($equipo1, 'TT-E2E-001');
    return (string) $uno('SELECT NumeroTT FROM TT WHERE EquipoId = ?', [$equipo1]);
});
$tt1 = (int) $uno('SELECT TT_id FROM TT WHERE EquipoId = ?', [$equipo1]);
prueba('PRO-12', 'Protocolo', 'Alumnos notificados de la liberación del TT', '1', static fn (): string => (string) $notificaciones($alumnos[2]['id'], 'Trabajo Terminal liberado'));

// ---------------------------------------------------------------------------
// 6. Segunda entrega (equipo 2: alumno 3, director D2)
// ---------------------------------------------------------------------------

$enviarProtocolo($alumnos[3]['c'], 'Sistema E2E Dos', [], [$ids['D2']]);
$equipo2 = $equipoDe($alumnos[3]['id']);
$autorizar($ultimoFormato($equipo2)['FormatoId'], [$ids['S2'], $ids['S3'], $ids['S4']]);
prueba('V2-01', 'Protocolo 2a entrega', 'Un rechazo de sinodal pasa a corrección', 'RechazadoSinodales', static function () use ($dictaminar, $cuentas, $ultimoFormato, $equipo2): string {
    $dictaminar($cuentas['S2'], $ultimoFormato($equipo2)['FormatoId'], 'rechazado');
    return $ultimoFormato($equipo2)['Status'];
});
prueba('V2-02', 'Protocolo 2a entrega', 'Segunda entrega va directo a sinodales', 'Aprobado', static function () use ($enviarProtocolo, $alumnos, $ultimoFormato, $equipo2): string {
    $enviarProtocolo($alumnos[3]['c'], 'Sistema E2E Dos', [], []);
    return $ultimoFormato($equipo2)['Status'];
});
prueba('V2-03', 'Protocolo 2a entrega', 'Sinodal que no rechazó no puede dictaminar la 2a entrega', 'Equipo intacto', static function () use ($dictaminar, $cuentas, $ultimoFormato, $equipo2, $uno): string {
    $dictaminar($cuentas['S3'], $ultimoFormato($equipo2)['FormatoId'], 'rechazado');
    return (int) $uno('SELECT COUNT(*) FROM Equipo_TT WHERE EquipoId = ?', [$equipo2]) === 1 ? 'Equipo intacto' : 'Equipo dado de baja';
});
prueba('V2-04', 'Protocolo 2a entrega', 'El sinodal que rechazó aprueba la 2a entrega', 'AprobadoSinodales', static function () use ($dictaminar, $cuentas, $ultimoFormato, $equipo2): string {
    $dictaminar($cuentas['S2'], $ultimoFormato($equipo2)['FormatoId'], 'aprobado');
    return $ultimoFormato($equipo2)['Status'];
});
prueba('V2-05', 'Protocolo 2a entrega', 'Protocolo ya aprobado no admite más dictámenes', 'AprobadoSinodales', static function () use ($dictaminar, $cuentas, $ultimoFormato, $equipo2): string {
    $dictaminar($cuentas['S4'], $ultimoFormato($equipo2)['FormatoId'], 'rechazado');
    return $ultimoFormato($equipo2)['Status'];
});
prueba('V2-06', 'Protocolo 2a entrega', 'Número de TT duplicado es rechazado', 'Sin TT', static function () use ($liberarTT, $equipo2, $uno): string {
    $liberarTT($equipo2, 'TT-E2E-001');
    return (int) $uno('SELECT COUNT(*) FROM TT WHERE EquipoId = ?', [$equipo2]) === 0 ? 'Sin TT' : 'TT duplicado';
});

// ---------------------------------------------------------------------------
// 7. Equipos registrados por la CATT
// ---------------------------------------------------------------------------

$crearEquipoCatt = static function (array $estudiantes, bool $conToken) use ($catt, $ids): Cliente {
    $campos = ['formulario' => 'equipo', 'titulo_equipo' => 'Equipo CATT E2E', 'descripcion_equipo' => 'Registrado por la CATT', 'seguimiento' => (string) $ids['P1']];
    if ($conToken) {
        $campos['csrf_token'] = $catt->token('panelMiembroCatt.php?modal=equipos');
    }
    foreach (array_values($estudiantes) as $i => $id) {
        $campos["estudiantes[{$i}]"] = (string) $id;
    }
    foreach ([$ids['D1'], $ids['D2']] as $i => $id) {
        $campos["directores[{$i}]"] = (string) $id;
    }
    foreach ([$ids['S1'], $ids['S2'], $ids['S3']] as $i => $id) {
        $campos["sinodales[{$i}]"] = (string) $id;
    }
    return $catt->post('panelMiembroCatt.php', $campos);
};
prueba('EQ-01', 'Equipos CATT', 'POST forjado (sin token CSRF) no registra equipos', 'Rechazado', static function () use ($crearEquipoCatt, $alumnos, $equipoDe): string {
    $crearEquipoCatt([$alumnos[5]['id']], false);
    return $equipoDe($alumnos[5]['id']) === 0 ? 'Rechazado' : 'Equipo creado';
});
prueba('EQ-02', 'Equipos CATT', 'CATT registra equipo con 2 directores, 3 sinodales y seguimiento', 'Registrado', static function () use ($crearEquipoCatt, $alumnos, $equipoDe): string {
    $crearEquipoCatt([$alumnos[4]['id']], true);
    return $equipoDe($alumnos[4]['id']) > 0 ? 'Registrado' : 'No registrado';
});
$equipo4 = $equipoDe($alumnos[4]['id']);
prueba('EQ-03', 'Equipos CATT', 'Alumno de equipo registrado por la CATT puede enviar su protocolo', 'Pendiente', static function () use ($enviarProtocolo, $alumnos, $ultimoFormato, $equipo4): string {
    $enviarProtocolo($alumnos[4]['c'], 'Equipo CATT E2E', [], []);
    return $ultimoFormato($equipo4)['Status'];
});
prueba('EQ-04', 'Equipos CATT', 'CATT autoriza conservando los 3 sinodales ya asignados', 'Aprobado/3', static function () use ($autorizar, $ultimoFormato, $equipo4, $uno): string {
    $autorizar($ultimoFormato($equipo4)['FormatoId'], []);
    return $ultimoFormato($equipo4)['Status'] . '/' . $uno("SELECT COUNT(*) FROM Equipo_Asignacion WHERE EquipoId = ? AND Rol = 'sinodal'", [$equipo4]);
});
prueba('EQ-05', 'Equipos CATT', 'Equipo de más de 4 alumnos es rechazado', 'Rechazado', static function () use ($enviarProtocolo, $alumnos, $ids, $equipoDe): string {
    $enviarProtocolo($alumnos[5]['c'], 'Equipo enorme', [$alumnos[6]['id'], $alumnos[7]['id'], $alumnos[8]['id'], $alumnos[9]['id']], [$ids['D1']]);
    return $equipoDe($alumnos[5]['id']) === 0 ? 'Rechazado' : 'Equipo de 5 creado';
});

// ---------------------------------------------------------------------------
// 8. Formulario 1 (TT del equipo 1)
// ---------------------------------------------------------------------------

$firmar = static function (Cliente $c, string $ruta, array $campos, string $archivo) : Cliente {
    $tok = $c->token($ruta);
    return $c->post(preg_replace('/\?.*/', '', $ruta), $campos + ['csrf_token' => $tok, 'firma' => new CURLFile($archivo, 'application/pdf', basename($archivo))], true);
};
prueba('FM1-01', 'Formulario 1', 'Alumno crea solicitud de cambio de título', 'pendiente_firmas/7', static function () use ($alumnos, $tt1, $uno): string {
    $c = $alumnos[1]['c'];
    $tok = $c->token('formulario1.php');
    $c->post('formulario1.php', ['csrf_token' => $tok, 'action' => 'crear', 'tt_id' => (string) $tt1, 'fecha' => date('Y-m-d'), 'movimiento' => 'A', 'nuevo_titulo' => 'Sistema E2E Uno v2']);
    $f = (int) $uno('SELECT MAX(Formulario1Id) FROM Formulario1');
    return $uno('SELECT Estado FROM Formulario1 WHERE Formulario1Id = ?', [$f]) . '/' . $uno('SELECT COUNT(*) FROM Formulario1_Firma WHERE Formulario1Id = ?', [$f]);
});
$f1 = (int) $uno('SELECT MAX(Formulario1Id) FROM Formulario1');
prueba('FM1-02', 'Formulario 1', 'Usuario ajeno no puede consultarlo', 'Denegado', static fn (): string => str_contains($alumnos[3]['c']->get('formulario1.php?id=' . $f1)->body, 'no tienes permiso') ? 'Denegado' : 'Visible');
prueba('FM1-03', 'Formulario 1', 'Firma que no es PDF es rechazada', 'Rechazada', static function () use ($firmar, $alumnos, $f1, $tmp): string {
    $firmar($alumnos[1]['c'], 'formulario1.php?id=' . $f1, ['action' => 'subir_firma', 'formulario_id' => (string) $f1, 'rol' => 'estudiante'], $tmp . '/firma.txt');
    return str_contains($alumnos[1]['c']->body, 'formato PDF') ? 'Rechazada' : 'Aceptada';
});
prueba('FM1-04', 'Formulario 1', 'Firman los 7 actores: pasa a revisión CATT', 'en_revision_catt', static function () use ($firmar, $alumnos, $cuentas, $f1, $pdfFirma, $uno): string {
    $firmantes = [[$alumnos[1]['c'], 'estudiante'], [$alumnos[2]['c'], 'estudiante'], [$cuentas['D1'], 'director'], [$cuentas['S1'], 'sinodal'], [$cuentas['S2'], 'sinodal'], [$cuentas['S3'], 'sinodal'], [$cuentas['P1'], 'profesor_seguimiento']];
    foreach ($firmantes as [$c, $rol]) {
        $firmar($c, 'formulario1.php?id=' . $f1, ['action' => 'subir_firma', 'formulario_id' => (string) $f1, 'rol' => $rol], $pdfFirma);
    }
    return (string) $uno('SELECT Estado FROM Formulario1 WHERE Formulario1Id = ?', [$f1]);
});
prueba('FM1-05', 'Formulario 1', 'CATT recibe aviso de firmas completas', '1', static fn (): string => (string) $notificaciones($ids['CATT1'], 'Formulario 1 listo'));
prueba('FM1-06', 'Formulario 1', 'CATT aprueba y el alumno descarga el PDF final', 'PDF', static function () use ($catt, $alumnos, $f1): string {
    $tok = $catt->token('formulario1.php?id=' . $f1);
    $catt->post('formulario1.php', ['csrf_token' => $tok, 'action' => 'revisar', 'formulario_id' => (string) $f1, 'decision' => 'aprobado', 'observaciones' => '']);
    return str_starts_with($alumnos[1]['c']->get('descargarFormulario1.php?id=' . $f1)->body, '%PDF') ? 'PDF' : 'Sin PDF';
});

// ---------------------------------------------------------------------------
// 9. Acuse del reporte técnico
// ---------------------------------------------------------------------------

prueba('ACU-01', 'Acuse', 'Alumno crea acuse TT-I con 5 firmantes docentes', 'pendiente_firmas/5', static function () use ($alumnos, $tt1, $uno): string {
    $c = $alumnos[1]['c'];
    $tok = $c->token('acuseReporteTecnico.php');
    $c->post('acuseReporteTecnico.php', ['csrf_token' => $tok, 'action' => 'crear', 'tt_id' => (string) $tt1, 'tipo_tt' => 'TT-I']);
    $a = (int) $uno('SELECT MAX(id) FROM acuses_reporte_tecnico');
    return $uno('SELECT estado FROM acuses_reporte_tecnico WHERE id = ?', [$a]) . '/' . $uno('SELECT COUNT(*) FROM acuse_entregas WHERE acuse_id = ?', [$a]);
});
$acuse = (int) $uno('SELECT MAX(id) FROM acuses_reporte_tecnico');
$entregaDe = static fn (string $clave): int => (int) $uno('SELECT id FROM acuse_entregas WHERE acuse_id = ? AND usuario_id = ?', [$acuse, $ids[$clave]]);
prueba('ACU-02', 'Acuse', 'Medio "otro" sin especificar es rechazado', 'Rechazado', static function () use ($firmar, $cuentas, $acuse, $entregaDe, $pdfFirma): string {
    $firmar($cuentas['D1'], 'acuseReporteTecnico.php?id=' . $acuse, ['action' => 'firmar', 'acuse_id' => (string) $acuse, 'entrega_id' => (string) $entregaDe('D1'), 'medio_entrega' => 'otro', 'otro_especificar' => ''], $pdfFirma);
    return str_contains($cuentas['D1']->body, 'Indica el medio') ? 'Rechazado' : 'Aceptado';
});
prueba('ACU-03', 'Acuse', 'Firman los 5 docentes: pasa a revisión CATT', 'en_revision_catt', static function () use ($firmar, $cuentas, $acuse, $entregaDe, $pdfFirma, $uno): string {
    foreach (['D1', 'S1', 'S2', 'S3', 'P1'] as $clave) {
        $firmar($cuentas[$clave], 'acuseReporteTecnico.php?id=' . $acuse, ['action' => 'firmar', 'acuse_id' => (string) $acuse, 'entrega_id' => (string) $entregaDe($clave), 'medio_entrega' => 'correo_electronico', 'otro_especificar' => ''], $pdfFirma);
    }
    return (string) $uno('SELECT estado FROM acuses_reporte_tecnico WHERE id = ?', [$acuse]);
});
prueba('ACU-04', 'Acuse', 'CATT recibe aviso de acuse listo para revisión', '1', static fn (): string => (string) $notificaciones($ids['CATT1'], 'Acuse'));
prueba('ACU-05', 'Acuse', 'CATT aprueba y el alumno descarga el acuse', 'PDF', static function () use ($catt, $alumnos, $acuse): string {
    $tok = $catt->token('acuseReporteTecnico.php?id=' . $acuse);
    $catt->post('acuseReporteTecnico.php', ['csrf_token' => $tok, 'action' => 'revisar', 'acuse_id' => (string) $acuse, 'decision' => 'aprobado', 'observaciones' => '']);
    return str_starts_with($alumnos[2]['c']->get('descargarAcuseReporteTecnico.php?id=' . $acuse)->body, '%PDF') ? 'PDF' : 'Sin PDF';
});

// ---------------------------------------------------------------------------
// 10. Seguimiento de TT
// ---------------------------------------------------------------------------

$p1 = $cuentas['P1'];
prueba('SEG-01', 'Seguimiento', 'Profesor de seguimiento guarda datos generales', 'Guardado', static function () use ($p1, $tt1, $uno): string {
    $tok = $p1->token('seguimientoTT.php?id=' . $tt1);
    $p1->post('seguimientoTT.php', ['csrf_token' => $tok, 'action' => 'guardar_datos', 'tt_id' => (string) $tt1, 'unidad_aprendizaje' => 'Trabajo Terminal I', 'grupo' => '7CM1', 'ciclo_escolar' => '2027-1', 'lugar_reunion' => 'Sala 3']);
    return (int) $uno('SELECT COUNT(*) FROM seguimientos_tt WHERE tt_id = ?', [$tt1]) === 1 ? 'Guardado' : 'No guardado';
});
prueba('SEG-02', 'Seguimiento', 'Alumno no puede modificar datos generales', 'Rechazado', static function () use ($alumnos, $tt1): string {
    $c = $alumnos[1]['c'];
    $tok = $c->token('seguimientoTT.php?id=' . $tt1);
    $c->post('seguimientoTT.php', ['csrf_token' => $tok, 'action' => 'guardar_datos', 'tt_id' => (string) $tt1, 'unidad_aprendizaje' => 'X', 'grupo' => 'X', 'ciclo_escolar' => 'X', 'lugar_reunion' => 'X']);
    return str_contains($c->body, 'Solo el profesor de seguimiento') ? 'Rechazado' : 'Aceptado';
});
$sesion = static function (int $n, string $pct) use ($p1, $tt1): Cliente {
    $tok = $p1->token('seguimientoTT.php?id=' . $tt1);
    return $p1->post('seguimientoTT.php', ['csrf_token' => $tok, 'action' => 'guardar_sesion', 'tt_id' => (string) $tt1, 'numero_sesion' => (string) $n, 'fecha_hora' => date('Y-m-d') . 'T10:00', 'actividades_programadas' => 'Revisión ' . $n, 'porcentaje_avance' => $pct, 'observaciones' => '']);
};
prueba('SEG-03', 'Seguimiento', 'Avance acumulado no puede superar 100%', '1 sesión', static function () use ($sesion, $uno): string {
    $sesion(1, '60');
    $sesion(2, '50');
    return $uno('SELECT COUNT(*) FROM seguimiento_sesiones') . ' sesión';
});
prueba('SEG-04', 'Seguimiento', 'Alumno y profesor firman asistencia; se exporta PDF', 'PDF', static function () use ($firmar, $alumnos, $p1, $tt1, $pdfFirma, $uno): string {
    $s = (int) $uno('SELECT MIN(id) FROM seguimiento_sesiones');
    $firmar($alumnos[1]['c'], 'seguimientoTT.php?id=' . $tt1, ['action' => 'firmar_asistencia', 'tt_id' => (string) $tt1, 'sesion_id' => (string) $s], $pdfFirma);
    $firmar($p1, 'seguimientoTT.php?id=' . $tt1, ['action' => 'firmar_asistencia', 'tt_id' => (string) $tt1, 'sesion_id' => (string) $s], $pdfFirma);
    if ((int) $uno('SELECT COUNT(*) FROM seguimiento_asistencias_alumnos WHERE firma_alumno_png_path IS NOT NULL') !== 1) {
        return 'Firma de alumno no registrada';
    }
    return str_starts_with($p1->get('descargarSeguimientoTT.php?id=' . $tt1)->body, '%PDF') ? 'PDF' : 'Sin PDF';
});
prueba('SEG-05', 'Asignación académica', 'CATT reasigna director y profesor de seguimiento', 'Guardado', static function () use ($catt, $tt1, $ids, $uno, $equipo1): string {
    $tok = $catt->token('panelMiembroCatt.php?modal=asignar_academicos');
    $catt->post('panelMiembroCatt.php', ['csrf_token' => $tok, 'formulario' => 'asignar_academicos', 'tt_id' => (string) $tt1, 'directores[0]' => (string) $ids['D1'], 'directores[1]' => (string) $ids['D2'], 'profesor_seguimiento_id' => (string) $ids['P1']]);
    return (int) $uno("SELECT COUNT(*) FROM Equipo_Asignacion WHERE EquipoId = ? AND Rol = 'director'", [$equipo1]) === 2 ? 'Guardado' : 'No guardado';
});

// ---------------------------------------------------------------------------
// 11. Notificaciones
// ---------------------------------------------------------------------------

prueba('NOT-01', 'Notificaciones', 'Abrir una notificación la marca leída y lleva a su trámite', 'Leída y redirigida', static function () use ($alumnos, $uno): string {
    $id = (int) $uno("SELECT MIN(id) FROM notificaciones WHERE usuario_id = ? AND url_destino LIKE '%?id=%'", [$alumnos[1]['id']]);
    $destino = (string) $uno('SELECT url_destino FROM notificaciones WHERE id = ?', [$id]);
    $c = $alumnos[1]['c']->get('notificaciones_accion.php?action=abrir&id=' . $id);
    if ((int) $uno('SELECT leida FROM notificaciones WHERE id = ?', [$id]) !== 1) {
        return 'No marcada';
    }
    return $c->location === $destino ? 'Leída y redirigida' : 'Redirige a ' . $c->location . ' en vez de ' . $destino;
});
prueba('NOT-04', 'Notificaciones', 'Un destino externo se sustituye por una ruta interna', 'calendario.php', static function () use ($alumnos, $db, $uno): string {
    $db->prepare("INSERT INTO notificaciones (usuario_id, titulo, mensaje, url_destino) VALUES (?, 'Externa', 'Prueba', 'https://evil.example/x')")->execute([$alumnos[1]['id']]);
    $id = (int) $db->lastInsertId();
    return (string) $alumnos[1]['c']->get('notificaciones_accion.php?action=abrir&id=' . $id)->location;
});
prueba('NOT-02', 'Notificaciones', 'No se puede abrir la notificación de otro usuario', 'HTTP 404', static function () use ($alumnos, $ids, $uno): string {
    $id = (int) $uno('SELECT MIN(id) FROM notificaciones WHERE usuario_id = ?', [$ids['CATT1']]);
    return 'HTTP ' . $alumnos[1]['c']->get('notificaciones_accion.php?action=abrir&id=' . $id)->status;
});
prueba('NOT-03', 'Notificaciones', 'Marcar todas sin token CSRF es rechazado', 'HTTP 400', static fn (): string => 'HTTP ' . $alumnos[1]['c']->post('notificaciones_accion.php', ['action' => 'marcar_todas'])->status);

prueba('SEG-XSS-01', 'Seguridad', 'Un nombre malicioso no rompe el confirm() del panel admin', 'Escapado', static function () use ($base, $tmp, $adm): string {
    $c = new Cliente($base, $tmp, 'xss');
    $c->post('registro.php', ['nombre' => "x');alert(1);//", 'apellido_paterno' => 'Xss', 'apellido_materno' => 'Xss', 'correo' => 'xss@prueba.test', 'noBoleta' => '2026639999', 'password' => 'Alumno123', 'confirm_password' => 'Alumno123']);
    $adm->get('panelAdmin.php?modal=usuarios');
    if (!preg_match_all('/onsubmit="([^"]*)"/', $adm->body, $m)) {
        return 'Sin formularios';
    }
    foreach ($m[1] as $js) {
        if (str_contains(html_entity_decode($js, ENT_QUOTES, 'UTF-8'), "');alert(1)")) {
            return 'Inyectable';
        }
    }
    return 'Escapado';
});
prueba('DIC-01', 'Paneles', 'El formulario manual de dictamen no confirma algo que no guarda', 'Sin falso éxito', static function () use ($cuentas): string {
    $c = $cuentas['S1'];
    $tok = $c->token('panelProfesor.php?modal=dictamen');
    $c->post('panelProfesor.php', ['csrf_token' => $tok, 'formulario' => 'dictamen', 'tipo_dictamen' => 'protocolo', 'no_boleta_alumno' => '2026630001', 'resultado' => 'aprobado'])->seguir();
    return str_contains($c->body, 'registrado correctamente') ? 'Falso éxito' : 'Sin falso éxito';
});

// ---------------------------------------------------------------------------
// 12. Recorrido de pantallas por rol (sin errores PHP)
// ---------------------------------------------------------------------------

prueba('UI-01', 'Pantallas', 'Todas las pantallas responden 200/302 sin errores PHP', 'OK', static function () use ($adm, $catt, $alumnos, $cuentas, $base, $tmp, $tt1, $f1, $acuse): string {
    $anon = new Cliente($base, $tmp, 'anon2');
    $rutas = [
        [$anon, ['index.php', 'login.php', 'registro.php', 'calendario.php', 'directorio.php', 'directorio.php?q=garcia']],
        [$adm, ['panelAdmin.php', 'panelAdmin.php?modal=usuarios', 'panelAdmin.php?modal=perfil', 'calendario.php']],
        [$catt, ['panelMiembroCatt.php', 'panelMiembroCatt.php?modal=revisiones', 'panelMiembroCatt.php?modal=numero_tt', 'panelMiembroCatt.php?modal=asignar_academicos', 'panelMiembroCatt.php?modal=equipos', 'panelMiembroCatt.php?modal=perfil', 'formulario1.php', 'acuseReporteTecnico.php', 'seguimientoTT.php', 'seguimientoTT.php?id=' . $tt1, 'calendario.php']],
        [$alumnos[1]['c'], ['panelAlumno.php', 'panelAlumno.php?modal=tramites', 'panelAlumno.php?modal=formatos', 'panelAlumno.php?modal=perfil', 'tramiteProtocolo.php', 'formulario1.php?id=' . $f1, 'acuseReporteTecnico.php?id=' . $acuse, 'seguimientoTT.php?id=' . $tt1]],
        [$cuentas['S1'], ['panelProfesor.php', 'panelProfesor.php?modal=revisiones', 'panelProfesor.php?modal=perfil']],
        [$cuentas['P1'], ['panelProfesor.php', 'seguimientoTT.php', 'formulario1.php']],
    ];
    $fallos = [];
    foreach ($rutas as [$c, $lista]) {
        foreach ($lista as $ruta) {
            $c->get($ruta);
            if (!in_array($c->status, [200, 302], true) || preg_match('/(Fatal error|Warning|Notice|Deprecated|Uncaught)/', $c->body)) {
                $fallos[] = $c->nombre . ':' . $ruta . '(' . $c->status . ')';
            }
        }
    }
    return $fallos ? implode(', ', $fallos) : 'OK';
});
prueba('LOG-01', 'Pantallas', 'El log del servidor no contiene errores PHP', 'Sin errores', static function () use ($logServidor): string {
    $log = is_file($logServidor) ? (string) file_get_contents($logServidor) : '';
    if (!preg_match_all('/PHP (Fatal error|Warning|Notice|Deprecated|Parse error).*$/m', $log, $m)) {
        return 'Sin errores';
    }
    return count($m[0]) . ' errores: ' . mb_substr(trim($m[0][0]), 0, 160);
});

// ---------------------------------------------------------------------------
// Resumen
// ---------------------------------------------------------------------------

proc_terminate($servidor);
$admin->exec("DROP DATABASE IF EXISTS `{$dbName}`");
foreach (glob($tmp . DIRECTORY_SEPARATOR . '*') ?: [] as $archivo) {
    @unlink($archivo);
}
@rmdir($tmp);
foreach (array_diff($listarStorage(), $storageInicial) as $archivo) {
    @unlink($archivo);
}

$pass = count(array_filter($resultados, static fn ($r) => $r['estado'] === 'PASS'));
$fail = count($resultados) - $pass;
echo str_repeat('-', 70), PHP_EOL;
echo "Resumen E2E: {$pass} PASS, {$fail} FAIL, " . count($resultados) . " pruebas.", PHP_EOL;
if ($ruta = getenv('TEST_JSON')) {
    file_put_contents($ruta, json_encode($resultados, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
}
exit($fail === 0 ? 0 : 1);
