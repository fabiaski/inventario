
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
    responder(false, 'No tienes permiso para editar movimientos.');
}

$usuarioId = (int) $_SESSION['usuario_id'];

$id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
$valor = filter_input(INPUT_POST, 'valor', FILTER_VALIDATE_FLOAT);

$categoriaId = isset($_POST['categoria_id']) && $_POST['categoria_id'] !== ''
    ? filter_var($_POST['categoria_id'], FILTER_VALIDATE_INT)
    : null;

$concepto = trim($_POST['concepto'] ?? '');
$destino = trim($_POST['destino'] ?? '');
$responsable = trim($_POST['responsable'] ?? '');
$observaciones = trim($_POST['observaciones'] ?? '');
$fechaMovimiento = trim($_POST['fecha_movimiento'] ?? '');

if (!$id || $id <= 0) {
    responder(false, 'El movimiento seleccionado no es válido.');
}

if ($valor === false || $valor <= 0) {
    responder(false, 'Ingresa un valor válido mayor que cero.');
}

if ($valor > 999999999999.99) {
    responder(false, 'El valor ingresado supera el límite permitido.');
}

if ($concepto === '') {
    responder(false, 'El concepto es obligatorio.');
}

if (mb_strlen($concepto) > 255) {
    responder(false, 'El concepto no puede superar los 255 caracteres.');
}

if (mb_strlen($responsable) > 150 || mb_strlen($destino) > 255) {
    responder(false, 'El responsable o destino supera la longitud permitida.');
}

if (mb_strlen($observaciones) > 1000) {
    responder(false, 'Las observaciones no pueden superar los 1000 caracteres.');
}

// Normalizar fecha recibida desde input datetime-local.
$fechaMovimiento = str_replace('T', ' ', $fechaMovimiento);

$fechaValida = DateTime::createFromFormat('Y-m-d H:i', $fechaMovimiento);

if (!$fechaValida || $fechaValida->format('Y-m-d H:i') !== $fechaMovimiento) {
    responder(false, 'La fecha del movimiento no es válida.');
}

$fechaMovimiento .= ':00';

mysqli_begin_transaction($conexion);

try {

    // Bloquear la caja para evitar modificaciones simultáneas.
    $consultaCaja = mysqli_query(
        $conexion,
        "SELECT id, saldo_inicial, estado
         FROM caja_villacaro
         WHERE id = 1
         FOR UPDATE"
    );

    if (!$consultaCaja || mysqli_num_rows($consultaCaja) === 0) {
        throw new Exception('No se encontró la Caja Villacaro.');
    }

    $caja = mysqli_fetch_assoc($consultaCaja);

    if ($caja['estado'] !== 'activa') {
        throw new Exception('La caja se encuentra inactiva.');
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
        throw new Exception('No se puede editar un movimiento anulado.');
    }

    $tipo = $movimiento['tipo'];

    // Validar categoría para los gastos.
    if ($tipo === 'gasto') {

        if (!$categoriaId || $categoriaId <= 0) {
            throw new Exception('Selecciona una categoría válida.');
        }

        $stmtCategoria = mysqli_prepare(
            $conexion,
            "SELECT id
             FROM categorias_caja_villacaro
             WHERE id = ? AND estado = 'activa'"
        );

        mysqli_stmt_bind_param($stmtCategoria, 'i', $categoriaId);
        mysqli_stmt_execute($stmtCategoria);

        $resultadoCategoria = mysqli_stmt_get_result($stmtCategoria);
        $categoria = mysqli_fetch_assoc($resultadoCategoria);

        mysqli_stmt_close($stmtCategoria);

        if (!$categoria) {
            throw new Exception('La categoría seleccionada no está disponible.');
        }

        if ($destino === '') {
            throw new Exception('El destino del gasto es obligatorio.');
        }

    } else {
        $categoriaId = null;
        $destino = '';
    }

    // Comprobar saldo excluyendo el movimiento que se está editando.
    if ($tipo === 'gasto') {

        $stmtSaldo = mysqli_prepare(
            $conexion,
            "SELECT
                COALESCE(SUM(CASE WHEN tipo = 'ingreso' THEN valor ELSE 0 END), 0)
                -
                COALESCE(SUM(CASE WHEN tipo = 'gasto' THEN valor ELSE 0 END), 0)
                AS saldo
             FROM movimientos_caja_villacaro
             WHERE estado = 'activo'
             AND id <> ?"
        );

        mysqli_stmt_bind_param($stmtSaldo, 'i', $id);
        mysqli_stmt_execute($stmtSaldo);

        $resultadoSaldo = mysqli_stmt_get_result($stmtSaldo);
        $datosSaldo = mysqli_fetch_assoc($resultadoSaldo);

        mysqli_stmt_close($stmtSaldo);

        $saldoDisponible = (float) $caja['saldo_inicial']
            + (float) $datosSaldo['saldo'];

        if ($valor > $saldoDisponible) {
            throw new Exception(
                'El valor del gasto supera el saldo disponible de la caja.'
            );
        }
    }

    $datosAnteriores = $movimiento;

    // Actualizar movimiento.
    $stmtActualizar = mysqli_prepare(
        $conexion,
        "UPDATE movimientos_caja_villacaro
         SET
            valor = ?,
            categoria_id = ?,
            concepto = ?,
            destino = ?,
            responsable = ?,
            observaciones = ?,
            fecha_movimiento = ?,
            usuario_actualizacion = ?,
            fecha_actualizacion = NOW()
         WHERE id = ?"
    );

    mysqli_stmt_bind_param(
        $stmtActualizar,
        'disssssii',
        $valor,
        $categoriaId,
        $concepto,
        $destino,
        $responsable,
        $observaciones,
        $fechaMovimiento,
        $usuarioId,
        $id
    );

    if (!mysqli_stmt_execute($stmtActualizar)) {
        throw new Exception('No fue posible actualizar el movimiento.');
    }

    mysqli_stmt_close($stmtActualizar);

    $datosNuevos = [
        'tipo' => $tipo,
        'valor' => $valor,
        'categoria_id' => $categoriaId,
        'concepto' => $concepto,
        'destino' => $destino,
        'responsable' => $responsable,
        'observaciones' => $observaciones,
        'fecha_movimiento' => $fechaMovimiento
    ];

    $jsonAnterior = json_encode($datosAnteriores, JSON_UNESCAPED_UNICODE);
    $jsonNuevo = json_encode($datosNuevos, JSON_UNESCAPED_UNICODE);

    // Guardar historial de edición.
    $stmtHistorial = mysqli_prepare(
        $conexion,
        "INSERT INTO historial_caja_villacaro
            (movimiento_id, usuario_id, accion, datos_anteriores, datos_nuevos, motivo)
         VALUES (?, ?, 'edicion', ?, ?, ?)"
    );

    $motivo = 'Edición del movimiento';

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
        throw new Exception('No fue posible guardar el historial.');
    }

    mysqli_stmt_close($stmtHistorial);

    mysqli_commit($conexion);

    responder(true, 'El movimiento fue actualizado correctamente.');

} catch (Throwable $e) {

    mysqli_rollback($conexion);

    error_log('Error actualizar Caja Villacaro: ' . $e->getMessage());

    responder(false, $e->getMessage());
}
