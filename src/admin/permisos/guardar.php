
<?php

session_start();

// ==========================================================
// VALIDAR SESIÓN
// ==========================================================

if (!isset($_SESSION['usuario_id'])) {
    header('Location: /inventario/login');
    exit;
}

require_once __DIR__ . '/../../config/conexion.php';

// ==========================================================
// VALIDAR MÉTODO
// ==========================================================

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: /inventario/permisos');
    exit;
}

// ==========================================================
// DATOS
// ==========================================================

$usuarioId = (int) ($_POST['usuario_id'] ?? 0);
$permisos = $_POST['permisos'] ?? [];

// ==========================================================
// VALIDAR USUARIO
// ==========================================================

if ($usuarioId <= 0 || $usuarioId === 1) {
    header('Location: /inventario/permisos?error=usuario');
    exit;
}

// ==========================================================
// CONSULTAR USUARIO
// ==========================================================

$sqlUsuario = "
    SELECT
        id,
        nombre,
        apellido
    FROM usuarios
    WHERE id = ?
      AND id <> 1
    LIMIT 1
";

$stmtUsuario = $conexion->prepare($sqlUsuario);

if (!$stmtUsuario) {
    header('Location: /inventario/permisos?error=datos');
    exit;
}

$stmtUsuario->bind_param('i', $usuarioId);
$stmtUsuario->execute();

$resultadoUsuario = $stmtUsuario->get_result();
$usuario = $resultadoUsuario->fetch_assoc();

$stmtUsuario->close();

if (!$usuario) {
    header('Location: /inventario/permisos?error=usuario');
    exit;
}

// ==========================================================
// LIMPIAR PERMISOS RECIBIDOS
// ==========================================================

$permisosLimpios = [];

if (is_array($permisos)) {

    foreach ($permisos as $permisoId) {

        $permisoId = (int) $permisoId;

        if ($permisoId > 0) {
            $permisosLimpios[$permisoId] = $permisoId;
        }
    }
}

$permisosLimpios = array_values($permisosLimpios);

// ==========================================================
// INICIAR TRANSACCIÓN
// ==========================================================

$conexion->begin_transaction();

try {

    // ======================================================
    // CONSULTAR PERMISOS INTERNOS DEL USUARIO
    // ======================================================

    $sqlInternos = "
        SELECT up.permiso_id
        FROM usuario_permisos up
        INNER JOIN permisos p
            ON p.id = up.permiso_id
        WHERE up.usuario_id = ?
          AND p.modulo IN (
              'usuarios',
              'permisos',
              'actividad'
          )
    ";

    $stmtInternos = $conexion->prepare($sqlInternos);

    if (!$stmtInternos) {
        throw new Exception('No se pudieron consultar los permisos internos.');
    }

    $stmtInternos->bind_param('i', $usuarioId);
    $stmtInternos->execute();

    $resultadoInternos = $stmtInternos->get_result();

    $permisosInternos = [];

    while ($fila = $resultadoInternos->fetch_assoc()) {
        $permisosInternos[] = (int) $fila['permiso_id'];
    }

    $stmtInternos->close();

    // ======================================================
    // VALIDAR PERMISOS RECIBIDOS
    // Solo aceptar permisos de módulos permitidos
    // ======================================================

    $permisosValidos = [];

    if (!empty($permisosLimpios)) {

        $placeholders = implode(
            ',',
            array_fill(0, count($permisosLimpios), '?')
        );

        $tipos = str_repeat('i', count($permisosLimpios));

        $sqlValidar = "
            SELECT id
            FROM permisos
            WHERE id IN ($placeholders)
              AND modulo NOT IN (
                  'usuarios',
                  'permisos',
                  'actividad'
              )
        ";

        $stmtValidar = $conexion->prepare($sqlValidar);

        if (!$stmtValidar) {
            throw new Exception('No se pudieron validar los permisos.');
        }

        $stmtValidar->bind_param($tipos, ...$permisosLimpios);
        $stmtValidar->execute();

        $resultadoValidar = $stmtValidar->get_result();

        while ($fila = $resultadoValidar->fetch_assoc()) {
            $permisosValidos[] = (int) $fila['id'];
        }

        $stmtValidar->close();
    }

    // ======================================================
    // CONSERVAR PERMISOS INTERNOS
    // ======================================================

    $permisosFinales = array_unique(
        array_merge($permisosValidos, $permisosInternos)
    );

    // ======================================================
    // ELIMINAR PERMISOS ANTERIORES
    // ======================================================

    $sqlEliminar = "
        DELETE FROM usuario_permisos
        WHERE usuario_id = ?
    ";

    $stmtEliminar = $conexion->prepare($sqlEliminar);

    if (!$stmtEliminar) {
        throw new Exception('No se pudo preparar la eliminación.');
    }

    $stmtEliminar->bind_param('i', $usuarioId);

    if (!$stmtEliminar->execute()) {
        throw new Exception('No se pudieron eliminar los permisos anteriores.');
    }

    $stmtEliminar->close();

    // ======================================================
    // INSERTAR PERMISOS
    // ======================================================

    if (!empty($permisosFinales)) {

        $sqlInsertar = "
            INSERT INTO usuario_permisos (
                usuario_id,
                permiso_id
            )
            VALUES (?, ?)
        ";

        $stmtInsertar = $conexion->prepare($sqlInsertar);

        if (!$stmtInsertar) {
            throw new Exception('No se pudo preparar la inserción.');
        }

        foreach ($permisosFinales as $permisoId) {

            $stmtInsertar->bind_param(
                'ii',
                $usuarioId,
                $permisoId
            );

            if (!$stmtInsertar->execute()) {
                throw new Exception('No se pudo guardar uno de los permisos.');
            }
        }

        $stmtInsertar->close();
    }

    // ======================================================
    // REGISTRAR ACTIVIDAD
    // ======================================================

    $nombreCompleto = trim(
        $usuario['nombre'] . ' ' . $usuario['apellido']
    );

    $descripcion =
        'Actualizó los permisos del usuario "' .
        $nombreCompleto .
        '"';

    $usuarioActualId = (int) $_SESSION['usuario_id'];
    $ip = $_SERVER['REMOTE_ADDR'] ?? null;

    $sqlActividad = "
        INSERT INTO actividad (
            usuario_id,
            modulo,
            accion,
            descripcion,
            referencia_id,
            ip
        )
        VALUES (
            ?,
            'permisos',
            'editar',
            ?,
            ?,
            ?
        )
    ";

    $stmtActividad = $conexion->prepare($sqlActividad);

    if (!$stmtActividad) {
        throw new Exception('No se pudo registrar la actividad.');
    }

    $stmtActividad->bind_param(
        'isis',
        $usuarioActualId,
        $descripcion,
        $usuarioId,
        $ip
    );

    if (!$stmtActividad->execute()) {
        throw new Exception('No se pudo registrar la actividad.');
    }

    $stmtActividad->close();

    // ======================================================
    // CONFIRMAR
    // ======================================================

    $conexion->commit();

    header('Location: /inventario/permisos?mensaje=guardado');
    exit;

} catch (Throwable $e) {

    // ======================================================
    // DESHACER CAMBIOS
    // ======================================================

    $conexion->rollback();

    error_log('Error al guardar permisos: ' . $e->getMessage());

    header('Location: /inventario/permisos?error=datos');
    exit;
}
