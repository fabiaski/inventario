
<?php

require_once __DIR__ . '/../../config/conexion.php';
require_once __DIR__ . '/../../includes/permisos.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

header('Content-Type: application/json; charset=utf-8');

// ======================================================
// RESPUESTA JSON
// ======================================================

function responder($success, $message, $codigo = 200)
{
    http_response_code($codigo);

    echo json_encode([
        'success' => $success,
        'message' => $message
    ], JSON_UNESCAPED_UNICODE);

    exit;
}

// ======================================================
// VALIDAR SESIÓN
// ======================================================

if (empty($_SESSION['usuario_id'])) {
    responder(false, 'La sesión ha expirado. Inicia sesión nuevamente.', 401);
}

$usuarioId = (int) $_SESSION['usuario_id'];

// ======================================================
// VALIDAR MÉTODO
// ======================================================

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    responder(false, 'Método de solicitud no permitido.', 405);
}

// ======================================================
// VALIDAR PERMISO
// ======================================================

if (!tienePermiso('caja_villacaro', 'agregar')) {
    responder(false, 'No tienes permiso para registrar ingresos.', 403);
}

// ======================================================
// RECIBIR DATOS
// ======================================================

$valor = trim($_POST['valor'] ?? '');
$concepto = trim($_POST['concepto'] ?? '');
$responsable = trim($_POST['responsable'] ?? '');
$observaciones = trim($_POST['observaciones'] ?? '');
$fecha = trim($_POST['fecha_movimiento'] ?? '');

// ======================================================
// VALIDAR VALOR
// ======================================================

if ($valor === '' || !is_numeric($valor) || !is_finite((float)$valor)) {
    responder(false, 'Ingresa un valor válido.');
}

$valor = (float)$valor;

if ($valor <= 0 || $valor > 999999999999.99) {
    responder(false, 'El valor del ingreso no es válido.');
}

// ======================================================
// VALIDAR CONCEPTO
// ======================================================

if ($concepto === '') {
    responder(false, 'El concepto del ingreso es obligatorio.');
}

if (mb_strlen($concepto) > 255) {
    responder(false, 'El concepto no puede superar los 255 caracteres.');
}

// ======================================================
// VALIDAR RESPONSABLE Y OBSERVACIONES
// ======================================================

if (mb_strlen($responsable) > 150) {
    responder(false, 'El responsable no puede superar los 150 caracteres.');
}

if (mb_strlen($observaciones) > 1000) {
    responder(false, 'Las observaciones no pueden superar los 1000 caracteres.');
}

// ======================================================
// VALIDAR FECHA
// ======================================================

$fechaObjeto = DateTime::createFromFormat('!Y-m-d\TH:i', $fecha);

if (
    !$fechaObjeto ||
    $fechaObjeto->format('Y-m-d\TH:i') !== $fecha
) {
    responder(false, 'La fecha del ingreso no es válida.');
}

$fechaSQL = $fechaObjeto->format('Y-m-d H:i:s');

// ======================================================
// REGISTRAR INGRESO
// ======================================================

try {

    if (!mysqli_begin_transaction($conexion)) {
        throw new Exception('No fue posible iniciar la transacción.');
    }

    // ==================================================
    // BLOQUEAR CAJA
    // ==================================================

    $sqlCaja = "
        SELECT id, estado
        FROM caja_villacaro
        WHERE id = 1
        FOR UPDATE
    ";

    $resultadoCaja = mysqli_query($conexion, $sqlCaja);

    if (!$resultadoCaja || mysqli_num_rows($resultadoCaja) === 0) {
        throw new Exception('No se encontró la Caja Villacaro.');
    }

    $caja = mysqli_fetch_assoc($resultadoCaja);

    if ($caja['estado'] !== 'activa') {
        throw new Exception('La Caja Villacaro se encuentra inactiva.');
    }

    // ==================================================
    // INSERTAR INGRESO
    // ==================================================

    $sql = "
        INSERT INTO movimientos_caja_villacaro (
            caja_id,
            tipo,
            valor,
            categoria_id,
            concepto,
            destino,
            responsable,
            usuario_id,
            fecha_movimiento,
            observaciones,
            estado
        ) VALUES (
            1,
            'ingreso',
            ?,
            NULL,
            ?,
            NULL,
            ?,
            ?,
            ?,
            ?,
            'activo'
        )
    ";

    $stmt = mysqli_prepare($conexion, $sql);

    if (!$stmt) {
        throw new Exception('Error al preparar el registro del ingreso.');
    }

    mysqli_stmt_bind_param(
        $stmt,
        'dssiss',
        $valor,
        $concepto,
        $responsable,
        $usuarioId,
        $fechaSQL,
        $observaciones
    );

    if (!mysqli_stmt_execute($stmt)) {
        throw new Exception('No fue posible registrar el ingreso.');
    }

    $movimientoId = mysqli_insert_id($conexion);

    mysqli_stmt_close($stmt);

    // ==================================================
    // CONFIRMAR TRANSACCIÓN
    // ==================================================

    if (!mysqli_commit($conexion)) {
        throw new Exception('No fue posible confirmar el registro.');
    }

    responder(
        true,
        'Ingreso registrado correctamente. Número de movimiento: #' . $movimientoId
    );

} catch (Throwable $e) {

    mysqli_rollback($conexion);

    error_log(
        'Error Caja Villacaro - Ingreso: ' . $e->getMessage()
    );

    responder(
        false,
        'Ocurrió un error al registrar el ingreso. Revisa el registro de errores de PHP.'
        ,
        500
    );
}
