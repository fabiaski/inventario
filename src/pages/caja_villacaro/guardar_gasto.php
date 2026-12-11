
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
// VALIDAR PERMISOS
// ======================================================

if (!tienePermiso('caja_villacaro', 'agregar')) {
    responder(false, 'No tienes permiso para registrar gastos.', 403);
}

// ======================================================
// RECIBIR DATOS
// ======================================================

$valor = trim($_POST['valor'] ?? '');
$concepto = trim($_POST['concepto'] ?? '');
$destino = trim($_POST['destino'] ?? '');
$categoriaId = (int)($_POST['categoria_id'] ?? 0);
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
    responder(false, 'El valor del gasto no es válido.');
}

// ======================================================
// VALIDAR CAMPOS OBLIGATORIOS
// ======================================================

if ($concepto === '') {
    responder(false, 'El concepto del gasto es obligatorio.');
}

if ($destino === '') {
    responder(false, 'Debes indicar para qué se destinó el dinero.');
}

if ($categoriaId <= 0) {
    responder(false, 'Selecciona una categoría válida.');
}

if (mb_strlen($concepto) > 255 || mb_strlen($destino) > 255) {
    responder(false, 'El concepto y el destino no pueden superar los 255 caracteres.');
}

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
    responder(false, 'La fecha del gasto no es válida.');
}

$fechaSQL = $fechaObjeto->format('Y-m-d H:i:s');

// ======================================================
// PREPARAR SOPORTE
// ======================================================

$archivoGuardado = null;
$tieneArchivo = false;

$nombreArchivo = '';
$nombreOriginal = '';
$rutaArchivo = '';
$rutaCompleta = '';
$tipoArchivo = '';

if (isset($_FILES['soporte'])) {

    if ($_FILES['soporte']['error'] === UPLOAD_ERR_NO_FILE) {

        $tieneArchivo = false;

    } elseif ($_FILES['soporte']['error'] !== UPLOAD_ERR_OK) {

        responder(false, 'Ocurrió un error al subir el soporte.');

    } else {

        $tieneArchivo = true;
    }
}

if ($tieneArchivo) {

    $archivo = $_FILES['soporte'];

    // Validar tamaño máximo: 5 MB.

    if ($archivo['size'] <= 0 || $archivo['size'] > 5 * 1024 * 1024) {
        responder(false, 'El soporte no puede superar los 5 MB.');
    }

    if (!is_uploaded_file($archivo['tmp_name'])) {
        responder(false, 'El archivo recibido no es válido.');
    }

    // Validar tipo MIME real.

    $finfo = finfo_open(FILEINFO_MIME_TYPE);

    if (!$finfo) {
        responder(false, 'No fue posible validar el archivo.');
    }

    $mime = finfo_file($finfo, $archivo['tmp_name']);

    finfo_close($finfo);

    $tiposPermitidos = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'application/pdf' => 'pdf'
    ];

    if (!isset($tiposPermitidos[$mime])) {
        responder(false, 'Solo se permiten imágenes JPG, PNG y documentos PDF.');
    }

    $tipoArchivo = $mime;

    $nombreOriginal = mb_substr(
        basename($archivo['name']),
        0,
        255
    );

    $extension = $tiposPermitidos[$mime];

    $nombreArchivo = bin2hex(random_bytes(20)) . '.' . $extension;

    $directorio = __DIR__ . '/soportes';

    // Crear carpeta de soportes si no existe.

    if (
        !is_dir($directorio) &&
        !mkdir($directorio, 0755, true) &&
        !is_dir($directorio)
    ) {
        responder(false, 'No fue posible crear la carpeta de soportes.');
    }

    // Bloquear acceso directo a los archivos.

    $archivoHtaccess = $directorio . '/.htaccess';

    if (!file_exists($archivoHtaccess)) {

        if (file_put_contents($archivoHtaccess, "Require all denied\n") === false) {
            responder(false, 'No fue posible proteger la carpeta de soportes.');
        }
    }

    $rutaCompleta = $directorio . '/' . $nombreArchivo;

    $rutaArchivo = 'soportes/' . $nombreArchivo;
}

// ======================================================
// REGISTRAR GASTO
// ======================================================

$transaccionIniciada = false;

try {

    // ==================================================
    // INICIAR TRANSACCIÓN
    // ==================================================

    if (!mysqli_begin_transaction($conexion)) {
        throw new Exception('No fue posible iniciar la operación.');
    }

    $transaccionIniciada = true;

    // ==================================================
    // BLOQUEAR CAJA Y CONSULTAR SALDO INICIAL
    // ==================================================

    $sqlCaja = "
        SELECT id, estado, saldo_inicial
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

    $saldoInicial = (float)$caja['saldo_inicial'];

    // ==================================================
    // VALIDAR CATEGORÍA
    // ==================================================

    $sqlCategoria = "
        SELECT id
        FROM categorias_caja_villacaro
        WHERE id = ?
        AND estado = 'activa'
    ";

    $stmtCategoria = mysqli_prepare($conexion, $sqlCategoria);

    if (!$stmtCategoria) {
        throw new Exception('Error al consultar la categoría.');
    }

    mysqli_stmt_bind_param($stmtCategoria, 'i', $categoriaId);

    if (!mysqli_stmt_execute($stmtCategoria)) {
        throw new Exception('No fue posible validar la categoría.');
    }

    mysqli_stmt_store_result($stmtCategoria);

    if (mysqli_stmt_num_rows($stmtCategoria) === 0) {
        mysqli_stmt_close($stmtCategoria);
        throw new Exception('La categoría seleccionada no existe o está inactiva.');
    }

    mysqli_stmt_close($stmtCategoria);

    // ==================================================
    // CALCULAR SALDO ACTUAL
    // ==================================================

    $sqlSaldo = "
        SELECT
            COALESCE(
                SUM(
                    CASE
                        WHEN tipo = 'ingreso' THEN valor
                        WHEN tipo = 'gasto' THEN -valor
                        ELSE 0
                    END
                ),
                0
            ) AS saldo
        FROM movimientos_caja_villacaro
        WHERE caja_id = 1
        AND estado = 'activo'
    ";

    $resultadoSaldo = mysqli_query($conexion, $sqlSaldo);

    if (!$resultadoSaldo) {
        throw new Exception('No fue posible calcular el saldo disponible.');
    }

    $datosSaldo = mysqli_fetch_assoc($resultadoSaldo);

    $saldoDisponible = $saldoInicial + (float)$datosSaldo['saldo'];

    // ==================================================
    // VALIDAR DINERO DISPONIBLE
    // ==================================================

    if ($valor > $saldoDisponible) {

        throw new Exception(
            'Saldo insuficiente. Disponible: $' .
            number_format($saldoDisponible, 0, ',', '.') .
            '. Valor solicitado: $' .
            number_format($valor, 0, ',', '.')
        );
    }

    // ==================================================
    // INSERTAR GASTO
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
            'gasto',
            ?,
            ?,
            ?,
            ?,
            ?,
            ?,
            ?,
            ?,
            'activo'
        )
    ";

    $stmt = mysqli_prepare($conexion, $sql);

    if (!$stmt) {
        throw new Exception('Error al preparar el registro del gasto.');
    }

    mysqli_stmt_bind_param(
        $stmt,
        'disssiss',
        $valor,
        $categoriaId,
        $concepto,
        $destino,
        $responsable,
        $usuarioId,
        $fechaSQL,
        $observaciones
    );

    if (!mysqli_stmt_execute($stmt)) {
        mysqli_stmt_close($stmt);
        throw new Exception('No fue posible registrar el gasto.');
    }

    $movimientoId = mysqli_insert_id($conexion);

    mysqli_stmt_close($stmt);

    // ==================================================
    // GUARDAR SOPORTE
    // ==================================================

    if ($tieneArchivo) {

        if (!move_uploaded_file(
            $_FILES['soporte']['tmp_name'],
            $rutaCompleta
        )) {
            throw new Exception('No fue posible guardar el soporte.');
        }

        $archivoGuardado = $rutaCompleta;

        $sqlSoporte = "
            INSERT INTO soportes_caja_villacaro (
                movimiento_id,
                nombre_archivo,
                nombre_original,
                ruta_archivo,
                tipo_archivo,
                usuario_id
            ) VALUES (?, ?, ?, ?, ?, ?)
        ";

        $stmtSoporte = mysqli_prepare($conexion, $sqlSoporte);

        if (!$stmtSoporte) {
            throw new Exception('Error al preparar el registro del soporte.');
        }

        mysqli_stmt_bind_param(
            $stmtSoporte,
            'issssi',
            $movimientoId,
            $nombreArchivo,
            $nombreOriginal,
            $rutaArchivo,
            $tipoArchivo,
            $usuarioId
        );

        if (!mysqli_stmt_execute($stmtSoporte)) {
            mysqli_stmt_close($stmtSoporte);
            throw new Exception('No fue posible registrar el soporte.');
        }

        mysqli_stmt_close($stmtSoporte);
    }

    // ==================================================
    // CONFIRMAR TRANSACCIÓN
    // ==================================================

    if (!mysqli_commit($conexion)) {
        throw new Exception('No fue posible confirmar el registro del gasto.');
    }

    $transaccionIniciada = false;

    responder(
        true,
        'Gasto registrado correctamente. Número de movimiento: #' . $movimientoId
    );

} catch (Throwable $e) {

    // Revertir operación.

    if ($transaccionIniciada) {
        mysqli_rollback($conexion);
    }

    // Eliminar soporte si alcanzó a guardarse.

    if (
        $archivoGuardado !== null &&
        file_exists($archivoGuardado)
    ) {
        unlink($archivoGuardado);
    }

    error_log(
        'Error Caja Villacaro - Gasto: ' . $e->getMessage()
    );

    responder(
        false,
        $e->getMessage(),
        500
    );
}
