
<?php

require_once __DIR__ . '/../../config/conexion.php';
require_once __DIR__ . '/../../includes/permisos.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// ======================================================
// VALIDAR SESIÓN
// ======================================================

if (empty($_SESSION['usuario_id'])) {
    header('Location: /inventario/login');
    exit;
}

// ======================================================
// VALIDAR PERMISOS
// ======================================================

if (!tienePermiso('caja_villacaro', 'ver')) {
    http_response_code(403);
    exit('No tienes permiso para consultar los soportes.');
}

// ======================================================
// VALIDAR MOVIMIENTO
// ======================================================

$movimientoId = filter_input(INPUT_GET, 'movimiento_id', FILTER_VALIDATE_INT);

if (!$movimientoId || $movimientoId <= 0) {
    header('Location: /inventario/caja-villacaro');
    exit;
}

// ======================================================
// CONSULTAR MOVIMIENTO
// ======================================================

$sqlMovimiento = "
    SELECT
        id,
        tipo,
        valor,
        concepto,
        destino,
        fecha_movimiento,
        estado
    FROM movimientos_caja_villacaro
    WHERE id = ?
    AND caja_id = 1
    LIMIT 1
";

$stmtMovimiento = mysqli_prepare($conexion, $sqlMovimiento);

if (!$stmtMovimiento) {
    exit('No fue posible consultar el movimiento.');
}

mysqli_stmt_bind_param($stmtMovimiento, 'i', $movimientoId);
mysqli_stmt_execute($stmtMovimiento);

$resultadoMovimiento = mysqli_stmt_get_result($stmtMovimiento);
$movimiento = mysqli_fetch_assoc($resultadoMovimiento);

mysqli_stmt_close($stmtMovimiento);

if (!$movimiento) {
    header('Location: /inventario/caja-villacaro');
    exit;
}

// ======================================================
// CONSULTAR SOPORTES
// ======================================================

$sqlSoportes = "
    SELECT
        id,
        nombre_archivo,
        nombre_original,
        tipo_archivo,
        fecha_subida
    FROM soportes_caja_villacaro
    WHERE movimiento_id = ?
    ORDER BY id DESC
";

$stmtSoportes = mysqli_prepare($conexion, $sqlSoportes);

if (!$stmtSoportes) {
    exit('No fue posible consultar los soportes.');
}

mysqli_stmt_bind_param($stmtSoportes, 'i', $movimientoId);
mysqli_stmt_execute($stmtSoportes);

$resultadoSoportes = mysqli_stmt_get_result($stmtSoportes);

$soportes = [];

while ($fila = mysqli_fetch_assoc($resultadoSoportes)) {
    $soportes[] = $fila;
}

mysqli_stmt_close($stmtSoportes);

// ======================================================
// CONFIGURACIÓN
// ======================================================

$baseUrl = '/inventario/';

$tituloMovimiento = $movimiento['tipo'] === 'gasto'
    ? 'Gasto'
    : 'Ingreso';

?>

<?php include __DIR__ . '/../../includes/header.php'; ?>
<?php include __DIR__ . '/../../includes/navbar.php'; ?>

<div class="container-fluid page-body-wrapper">

    <?php include __DIR__ . '/../../includes/sidebar.php'; ?>

    <div class="main-panel">

        <div class="content-wrapper">

            <!-- ENCABEZADO -->

            <div class="row">
                <div class="col-md-12 grid-margin">

                    <div class="d-flex justify-content-between align-items-center">

                        <div>
                            <h3 class="font-weight-bold">
                                Soportes del movimiento
                            </h3>

                            <h6 class="font-weight-normal mb-0 text-muted">
                                Consulta de documentos adjuntos de Caja Villacaro.
                            </h6>
                        </div>

                        <div>
                            <a href="<?= $baseUrl ?>caja-villacaro"
                               class="btn btn-light btn-sm">

                                <i class="mdi mdi-arrow-left"></i>
                                Volver a Caja Villacaro

                            </a>
                        </div>

                    </div>

                </div>
            </div>

            <!-- INFORMACIÓN DEL MOVIMIENTO -->

            <div class="row">

                <div class="col-md-12 grid-margin stretch-card">

                    <div class="card">

                        <div class="card-body">

                            <h4 class="card-title">
                                Información del movimiento
                            </h4>

                            <div class="row">

                                <div class="col-md-3 mb-3">
                                    <small class="text-muted">
                                        Número de movimiento
                                    </small>

                                    <h5>
                                        #<?= (int)$movimiento['id'] ?>
                                    </h5>
                                </div>

                                <div class="col-md-3 mb-3">
                                    <small class="text-muted">
                                        Tipo
                                    </small>

                                    <h5>
                                        <span class="badge <?= $movimiento['tipo'] === 'gasto' ? 'badge-danger' : 'badge-success' ?>">
                                            <?= htmlspecialchars(ucfirst($tituloMovimiento)) ?>
                                        </span>
                                    </h5>
                                </div>

                                <div class="col-md-3 mb-3">
                                    <small class="text-muted">
                                        Valor
                                    </small>

                                    <h5>
                                        $<?= number_format((float)$movimiento['valor'], 0, ',', '.') ?>
                                    </h5>
                                </div>

                                <div class="col-md-3 mb-3">
                                    <small class="text-muted">
                                        Estado
                                    </small>

                                    <h5>
                                        <span class="badge <?= $movimiento['estado'] === 'activo' ? 'badge-success' : 'badge-secondary' ?>">
                                            <?= htmlspecialchars(ucfirst($movimiento['estado'])) ?>
                                        </span>
                                    </h5>
                                </div>

                                <div class="col-md-6 mb-3">
                                    <small class="text-muted">
                                        Concepto
                                    </small>

                                    <p>
                                        <?= htmlspecialchars($movimiento['concepto']) ?>
                                    </p>
                                </div>

                                <div class="col-md-6 mb-3">
                                    <small class="text-muted">
                                        Destino
                                    </small>

                                    <p>
                                        <?= htmlspecialchars($movimiento['destino'] ?: 'No aplica') ?>
                                    </p>
                                </div>

                                <div class="col-md-6">
                                    <small class="text-muted">
                                        Fecha del movimiento
                                    </small>

                                    <p>
                                        <?= date('d/m/Y h:i A', strtotime($movimiento['fecha_movimiento'])) ?>
                                    </p>
                                </div>

                            </div>

                        </div>

                    </div>

                </div>

            </div>

            <!-- LISTADO DE SOPORTES -->

            <div class="row">

                <div class="col-md-12 grid-margin stretch-card">

                    <div class="card">

                        <div class="card-body">

                            <div class="d-flex justify-content-between align-items-center mb-4">

                                <h4 class="card-title mb-0">
                                    Documentos adjuntos
                                </h4>

                                <span class="badge badge-primary">
                                    <?= count($soportes) ?> soporte(s)
                                </span>

                            </div>

                            <?php if (empty($soportes)): ?>

                                <div class="alert alert-info">
                                    <i class="mdi mdi-information-outline"></i>

                                    Este movimiento no tiene soportes adjuntos.
                                </div>

                            <?php else: ?>

                                <div class="table-responsive">

                                    <table class="table table-hover">

                                        <thead>
                                            <tr>
                                                <th>#</th>
                                                <th>Documento</th>
                                                <th>Tipo</th>
                                                <th>Fecha de subida</th>
                                                <th class="text-center">Acciones</th>
                                            </tr>
                                        </thead>

                                        <tbody>

                                            <?php foreach ($soportes as $index => $soporte): ?>

                                                <tr>

                                                    <td>
                                                        <?= $index + 1 ?>
                                                    </td>

                                                    <td>

                                                        <i class="mdi <?= $soporte['tipo_archivo'] === 'application/pdf' ? 'mdi-file-pdf-box text-danger' : 'mdi-file-image text-primary' ?> mdi-24px"></i>

                                                        <?= htmlspecialchars($soporte['nombre_original']) ?>

                                                    </td>

                                                    <td>

                                                        <?php if ($soporte['tipo_archivo'] === 'application/pdf'): ?>

                                                            <span class="badge badge-danger">
                                                                PDF
                                                            </span>

                                                        <?php elseif ($soporte['tipo_archivo'] === 'image/png'): ?>

                                                            <span class="badge badge-primary">
                                                                PNG
                                                            </span>

                                                        <?php else: ?>

                                                            <span class="badge badge-info">
                                                                JPG
                                                            </span>

                                                        <?php endif; ?>

                                                    </td>

                                                    <td>
                                                        <?= date('d/m/Y h:i A', strtotime($soporte['fecha_subida'])) ?>
                                                    </td>

                                                    <td class="text-center">

                                                        <a href="<?= $baseUrl ?>caja-villacaro/ver-soporte?id=<?= (int)$soporte['id'] ?>"
                                                           target="_blank"
                                                           rel="noopener noreferrer"
                                                           class="btn btn-sm btn-outline-primary">

                                                            <i class="mdi mdi-eye"></i>
                                                            Visualizar

                                                        </a>

                                                    </td>

                                                </tr>

                                            <?php endforeach; ?>

                                        </tbody>

                                    </table>

                                </div>

                            <?php endif; ?>

                        </div>

                    </div>

                </div>

            </div>

        </div>

        <?php include __DIR__ . '/../../includes/footer.php'; ?>

    </div>

</div>

<?php include __DIR__ . '/../../includes/scripts.php'; ?>
                                                            