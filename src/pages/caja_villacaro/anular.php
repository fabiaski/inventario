
<?php

require_once __DIR__ . '/../../config/conexion.php';
require_once __DIR__ . '/../../includes/permisos.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

header('Content-Type: application/json; charset=utf-8');

function responder($success, $message, $extra = [])
{
    echo json_encode(
        array_merge([
            'success' => $success,
            'message' => $message
        ], $extra),
        JSON_UNESCAPED_UNICODE
    );
    exit;
}

if (empty($_SESSION['usuario_id'])) {
    responder(false, 'La sesión ha expirado. Inicia sesión nuevamente.');
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    responder(false, 'Solicitud no válida.');
}

if (!tienePermiso('caja_villacaro', 'editar')) {
    responder(false, 'No tienes permiso para anular movimientos.');
}

$usuarioId = (int) $_SESSION['usuario_id'];

$id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
$motivo = trim($_POST['motivo'] ?? '');

if (!$id || $id <= 0) {
    responder(false, 'El movimiento seleccionado no es válido.');
}

if ($motivo === '') {
    responder(false, 'Debes indicar el motivo de la anulación.');
}

if (mb_strlen($motivo) > 500) {
    responder(false, 'El motivo no puede superar los 500 caracteres.');
}

mysqli_begin_transaction($conexion);

try {

    // Bloquear la caja.
    $consultaCaja = mysqli_query(
        $conexion,
        "SELECT id
         FROM caja_villacaro
         WHERE id = 1
         FOR UPDATE"
    );

    if (!$consultaCaja || mysqli_num_rows($consultaCaja) === 0) {
        throw new Exception('No se encontró la Caja Villacaro.');
    }

    // Consultar y bloquear el movimiento.
    $stmt = mysqli_prepare(
        $conexion,
        "SELECT *
         FROM movimientos_caja_villacaro
         WHERE id = ?
         FOR UPDATE"
    );

    mysqli_stmt_bind_param($stmt, 'i', $id);
    mysqli_stmt_execute($stmt);

    $resultado = mysqli_stmt_get_result($stmt);
    $movimiento = mysqli_fetch_assoc($resultado);

    mysqli_stmt_close($stmt);

    if (!$movimiento) {
        throw new Exception('El movimiento no existe.');
    }

    if ($movimiento['estado'] !== 'activo') {
        throw new Exception('Este movimiento ya se encuentra anulado.');
    }

    $datosAnteriores = $movimiento;

    // Anular sin eliminar el registro.
    $stmtAnular = mysqli_prepare(
        $conexion,
        "UPDATE movimientos_caja_villacaro
         SET
            estado = 'anulado',
            usuario_anulacion = ?,
            fecha_anulacion = NOW(),
            motivo_anulacion = ?
         WHERE id = ?"
    );

    mysqli_stmt_bind_param(
        $stmtAnular,
        'isi',
        $usuarioId,
        $motivo,
        $id
    );

    if (!mysqli_stmt_execute($stmtAnular)) {
        throw new Exception('No fue posible anular el movimiento.');
    }

    mysqli_stmt_close($stmtAnular);

    $datosNuevos = [
        'estado' => 'anulado',
        'usuario_anulacion' => $usuarioId,
        'motivo_anulacion' => $motivo
    ];

    $jsonAnterior = json_encode($datosAnteriores, JSON_UNESCAPED_UNICODE);
    $jsonNuevo = json_encode($datosNuevos, JSON_UNESCAPED_UNICODE);

    // Guardar historial de anulación.
    $stmtHistorial = mysqli_prepare(
        $conexion,
        "INSERT INTO historial_caja_villacaro
            (movimiento_id, usuario_id, accion, datos_anteriores, datos_nuevos, motivo)
         VALUES (?, ?, 'anulacion', ?, ?, ?)"
    );

    mysqli_stmt_bind_param(
        $stmtHistorial,
        'iisss',
        $id,
        $usuarioId,
        $jsonAnterior,
        $jsonNuevo,
        $motivo
    );

    if (!mysqli_stmt_execute($stmtHistorial)) {
        throw new Exception('No fue posible guardar el historial de anulación.');
    }

    mysqli_stmt_close($stmtHistorial);

    mysqli_commit($conexion);

    responder(true, 'El movimiento fue anulado correctamente.');

} catch (Throwable $e) {

    mysqli_rollback($conexion);

    error_log('Error anular Caja Villacaro: ' . $e->getMessage());

    responder(false, $e->getMessage());
}
