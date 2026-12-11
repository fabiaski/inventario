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
    header('Location: /inventario/calendario');
    exit;
}

$puedeAgregar = tienePermiso('caja_villacaro', 'agregar');
$puedeEditar = tienePermiso('caja_villacaro', 'editar');

// ======================================================
// CONFIGURACIÓN
// ======================================================

$baseUrl = defined('BASE_URL') ? BASE_URL : '/inventario/';

function escapar($valor)
{
    return htmlspecialchars((string)$valor, ENT_QUOTES, 'UTF-8');
}

function formatoDinero($valor)
{
    return '$' . number_format((float)$valor, 0, ',', '.');
}

// ======================================================
// CONSULTAR SALDO DE LA CAJA
// ======================================================

$sqlSaldo = "
    SELECT
        c.id,
        c.nombre,
        c.saldo_inicial,

        COALESCE(SUM(
            CASE
                WHEN m.tipo = 'ingreso'
                AND m.estado = 'activo'
                THEN m.valor
                ELSE 0
            END
        ), 0) AS total_ingresos,

        COALESCE(SUM(
            CASE
                WHEN m.tipo = 'gasto'
                AND m.estado = 'activo'
                THEN m.valor
                ELSE 0
            END
        ), 0) AS total_gastos

    FROM caja_villacaro c

    LEFT JOIN movimientos_caja_villacaro m
        ON m.caja_id = c.id

    WHERE c.id = 1

    GROUP BY c.id, c.nombre, c.saldo_inicial
";

$resultadoSaldo = mysqli_query($conexion, $sqlSaldo);

if (!$resultadoSaldo) {
    die('Error al consultar la caja: ' . escapar(mysqli_error($conexion)));
}

$caja = mysqli_fetch_assoc($resultadoSaldo);

if (!$caja) {
    die('No se encontró la Caja Villacaro. Verifica la estructura SQL.');
}

$totalIngresos = (float)$caja['total_ingresos'];
$totalGastos = (float)$caja['total_gastos'];

$saldoDisponible =
    (float)$caja['saldo_inicial']
    + $totalIngresos
    - $totalGastos;

// ======================================================
// CONSULTAR CANTIDAD DE MOVIMIENTOS ACTIVOS
// ======================================================

$sqlCantidad = "
    SELECT COUNT(*) AS total
    FROM movimientos_caja_villacaro
    WHERE estado = 'activo'
";

$resultadoCantidad = mysqli_query($conexion, $sqlCantidad);

if (!$resultadoCantidad) {
    die('Error al consultar cantidad de movimientos: ' . escapar(mysqli_error($conexion)));
}

$cantidadMovimientos = (int)mysqli_fetch_assoc($resultadoCantidad)['total'];

// ======================================================
// FILTROS
// ======================================================

$buscar = trim($_GET['buscar'] ?? '');
$filtroTipo = $_GET['tipo'] ?? '';
$filtroFecha = $_GET['fecha'] ?? '';

$where = " WHERE 1=1 ";

$buscarSQL = mysqli_real_escape_string($conexion, $buscar);

if ($buscar !== '') {
    $where .= "
        AND (
            m.concepto LIKE '%$buscarSQL%'
            OR m.destino LIKE '%$buscarSQL%'
            OR m.responsable LIKE '%$buscarSQL%'
            OR CAST(m.id AS CHAR) LIKE '%$buscarSQL%'
        )
    ";
}

if (in_array($filtroTipo, ['ingreso', 'gasto'], true)) {
    $tipoSQL = mysqli_real_escape_string($conexion, $filtroTipo);
    $where .= " AND m.tipo = '$tipoSQL' ";
}

if (
    $filtroFecha !== ''
    && preg_match('/^\d{4}-\d{2}-\d{2}$/', $filtroFecha)
) {
    $fechaSQL = mysqli_real_escape_string($conexion, $filtroFecha);
    $where .= " AND DATE(m.fecha_movimiento) = '$fechaSQL' ";
}

// ======================================================
// CONSULTAR MOVIMIENTOS
// ======================================================

$sqlMovimientos = "
    SELECT
        m.id,
        m.tipo,
        m.valor,
        m.categoria_id,
        m.concepto,
        m.destino,
        m.responsable,
        m.usuario_id,
        m.fecha_movimiento,
        m.observaciones,
        m.estado,
        m.fecha_anulacion,
        m.motivo_anulacion,
        cat.nombre AS categoria

    FROM movimientos_caja_villacaro m

    LEFT JOIN categorias_caja_villacaro cat
        ON cat.id = m.categoria_id

    $where

    ORDER BY m.fecha_movimiento DESC, m.id DESC

    LIMIT 100
";

$resultadoMovimientos = mysqli_query($conexion, $sqlMovimientos);

if (!$resultadoMovimientos) {
    die('Error al consultar movimientos: ' . escapar(mysqli_error($conexion)));
}

// ======================================================
// CONSULTAR CATEGORÍAS
// ======================================================

$sqlCategorias = "
    SELECT id, nombre
    FROM categorias_caja_villacaro
    WHERE estado = 'activa'
    ORDER BY nombre ASC
";

$resultadoCategorias = mysqli_query($conexion, $sqlCategorias);

$categorias = [];

if ($resultadoCategorias) {
    while ($categoria = mysqli_fetch_assoc($resultadoCategorias)) {
        $categorias[] = $categoria;
    }
}

?>

<?php require_once __DIR__ . '/../../includes/header.php'; ?>
<?php require_once __DIR__ . '/../../includes/navbar.php'; ?>
<?php require_once __DIR__ . '/../../includes/sidebar.php'; ?>


<div class="main-panel">

    <div class="content-wrapper">

        <!-- ==========================================
             ENCABEZADO
        =========================================== -->

        <div class="page-header">

            <div>
                <h3 class="page-title">
                    <i class="mdi mdi-cash-multiple text-success"></i>
                    Caja Villacaro
                </h3>

                <p class="text-muted mb-0">
                    Control de ingresos, gastos y dinero disponible.
                </p>
            </div>

        </div>


        <!-- ==========================================
             TARJETAS DE RESUMEN
        =========================================== -->

        <div class="row">

            <!-- SALDO -->

            <div class="col-md-6 col-xl-3 grid-margin stretch-card">

                <div class="card">
                    <div class="card-body">

                        <div class="d-flex justify-content-between">

                            <div>
                                <p class="text-muted mb-2">Saldo disponible</p>

                                <h3 class="font-weight-bold text-success">
                                    <?= formatoDinero($saldoDisponible) ?>
                                </h3>
                            </div>

                            <div class="icon icon-box-success">
                                <span class="mdi mdi-wallet mdi-36px"></span>
                            </div>

                        </div>

                    </div>
                </div>

            </div>


            <!-- INGRESOS -->

            <div class="col-md-6 col-xl-3 grid-margin stretch-card">

                <div class="card">
                    <div class="card-body">

                        <div class="d-flex justify-content-between">

                            <div>
                                <p class="text-muted mb-2">Total ingresos</p>

                                <h3 class="font-weight-bold text-primary">
                                    <?= formatoDinero($totalIngresos) ?>
                                </h3>
                            </div>

                            <div class="icon icon-box-primary">
                                <span class="mdi mdi-arrow-down-bold mdi-36px"></span>
                            </div>

                        </div>

                    </div>
                </div>

            </div>


            <!-- GASTOS -->

            <div class="col-md-6 col-xl-3 grid-margin stretch-card">

                <div class="card">
                    <div class="card-body">

                        <div class="d-flex justify-content-between">

                            <div>
                                <p class="text-muted mb-2">Total gastos</p>

                                <h3 class="font-weight-bold text-danger">
                                    <?= formatoDinero($totalGastos) ?>
                                </h3>
                            </div>

                            <div class="icon icon-box-danger">
                                <span class="mdi mdi-arrow-up-bold mdi-36px"></span>
                            </div>

                        </div>

                    </div>
                </div>

            </div>


            <!-- MOVIMIENTOS -->

            <div class="col-md-6 col-xl-3 grid-margin stretch-card">

                <div class="card">
                    <div class="card-body">

                        <div class="d-flex justify-content-between">

                            <div>
                                <p class="text-muted mb-2">Movimientos activos</p>

                                <h3 class="font-weight-bold">
                                    <?= $cantidadMovimientos ?>
                                </h3>
                            </div>

                            <div class="icon icon-box-info">
                                <span class="mdi mdi-clipboard-list mdi-36px"></span>
                            </div>

                        </div>

                    </div>
                </div>

            </div>

        </div>


        <!-- ==========================================
             BOTONES DE ACCIONES
        =========================================== -->

        <?php if ($puedeAgregar): ?>

        <div class="row mb-4">

            <div class="col-md-6 mb-2">

                <button type="button" class="btn btn-success btn-lg btn-block" data-bs-toggle="modal"
                    data-bs-target="#modalIngreso">

                    <i class="mdi mdi-plus-circle"></i>
                    Registrar ingreso

                </button>

            </div>

            <div class="col-md-6 mb-2">

                <button type="button" class="btn btn-danger btn-lg btn-block" data-bs-toggle="modal"
                    data-bs-target="#modalGasto">

                    <i class="mdi mdi-minus-circle"></i>
                    Registrar gasto

                </button>

            </div>

        </div>

        <?php endif; ?>


        <!-- ==========================================
             HISTORIAL DE MOVIMIENTOS
        =========================================== -->

        <div class="card">

            <div class="card-body">

                <div class="d-flex justify-content-between align-items-center flex-wrap mb-4">

                    <div>
                        <h4 class="card-title mb-1">
                            Historial de movimientos
                        </h4>

                        <p class="text-muted mb-0">
                            Consulta los ingresos y gastos registrados.
                        </p>
                    </div>

                </div>


                <!-- FILTROS -->

                <form method="GET" class="mb-4">

                    <div class="row">

                        <div class="col-md-5 mb-2">

                            <input type="text" name="buscar" class="form-control"
                                placeholder="Buscar concepto, destino o responsable..." value="<?= escapar($buscar) ?>">

                        </div>

                        <div class="col-md-3 mb-2">

                            <select name="tipo" class="form-control">

                                <option value="">Todos los movimientos</option>

                                <option value="ingreso" <?= $filtroTipo === 'ingreso' ? 'selected' : '' ?>>
                                    Ingresos
                                </option>

                                <option value="gasto" <?= $filtroTipo === 'gasto' ? 'selected' : '' ?>>
                                    Gastos
                                </option>

                            </select>

                        </div>

                        <div class="col-md-2 mb-2">

                            <input type="date" name="fecha" class="form-control" value="<?= escapar($filtroFecha) ?>">

                        </div>

                        <div class="col-md-2 mb-2">

                            <button type="submit" class="btn btn-primary btn-block">
                                <i class="mdi mdi-magnify"></i>
                                Buscar
                            </button>

                        </div>

                    </div>

                </form>


                <!-- TABLA -->

                <div class="table-responsive">

                    <table class="table table-hover">

                        <thead>
                            <tr>
                                <th>#</th>
                                <th>Fecha</th>
                                <th>Tipo</th>
                                <th>Concepto</th>
                                <th>Destino</th>
                                <th>Responsable</th>
                                <th>Valor</th>
                                <th>Estado</th>
                                <th>Acciones</th>
                            </tr>
                        </thead>

                        <tbody>

                            <?php if (mysqli_num_rows($resultadoMovimientos) > 0): ?>

                            <?php while ($movimiento = mysqli_fetch_assoc($resultadoMovimientos)): ?>

                            <tr>

                                <td><?= (int)$movimiento['id'] ?></td>

                                <td>
                                    <?= date('d/m/Y H:i', strtotime($movimiento['fecha_movimiento'])) ?>
                                </td>

                                <td>

                                    <?php if ($movimiento['tipo'] === 'ingreso'): ?>

                                    <span class="badge badge-success">Ingreso</span>

                                    <?php else: ?>

                                    <span class="badge badge-danger">Gasto</span>

                                    <?php endif; ?>

                                </td>

                                <td>

                                    <?= escapar($movimiento['concepto']) ?>

                                    <?php if (!empty($movimiento['categoria'])): ?>
                                    <br>
                                    <small class="text-muted">
                                        <?= escapar($movimiento['categoria']) ?>
                                    </small>
                                    <?php endif; ?>

                                </td>

                                <td>
                                    <?= escapar($movimiento['destino'] ?: 'No aplica') ?>
                                </td>

                                <td>
                                    <?= escapar($movimiento['responsable'] ?: 'No especificado') ?>
                                </td>

                                <td class="font-weight-bold">

                                    <?php if ($movimiento['tipo'] === 'ingreso'): ?>

                                    <span class="text-success">
                                        + <?= formatoDinero($movimiento['valor']) ?>
                                    </span>

                                    <?php else: ?>

                                    <span class="text-danger">
                                        - <?= formatoDinero($movimiento['valor']) ?>
                                    </span>

                                    <?php endif; ?>

                                </td>

                                <td>

                                    <?php if ($movimiento['estado'] === 'activo'): ?>

                                    <span class="badge badge-success">Activo</span>

                                    <?php else: ?>

                                    <span class="badge badge-secondary">Anulado</span>

                                    <?php endif; ?>

                                </td>

                                <td>

                                    <button type="button" class="btn btn-sm btn-info btn-detalle" data-bs-toggle="modal"
                                        data-bs-target="#modalDetalle"
                                        data-movimiento='<?= escapar(json_encode($movimiento, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP)) ?>'>

                                        <i class="mdi mdi-eye"></i>

                                    </button>

                                    <?php if ($puedeEditar && $movimiento['estado'] === 'activo'): ?>

                                    <button type="button" class="btn btn-sm btn-warning btn-editar"
                                        data-bs-toggle="modal" data-bs-target="#modalEditar"
                                        data-movimiento='<?= escapar(json_encode($movimiento, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP)) ?>'>

                                        <i class="mdi mdi-pencil"></i>

                                    </button>

                                    <button type="button" class="btn btn-sm btn-danger btn-anular"
                                        data-id="<?= (int)$movimiento['id'] ?>"
                                        data-concepto="<?= escapar($movimiento['concepto']) ?>" data-bs-toggle="modal"
                                        data-bs-target="#modalAnular">

                                        <i class="mdi mdi-close-circle"></i>

                                    </button>

                                    <?php endif; ?>

                                </td>

                            </tr>

                            <?php endwhile; ?>

                            <?php else: ?>

                            <tr>
                                <td colspan="9" class="text-center py-5">

                                    <i class="mdi mdi-cash-remove mdi-48px text-muted"></i>

                                    <h5 class="mt-2">
                                        No hay movimientos registrados
                                    </h5>

                                    <p class="text-muted mb-0">
                                        Los ingresos y gastos aparecerán aquí.
                                    </p>

                                </td>
                            </tr>

                            <?php endif; ?>

                        </tbody>

                    </table>

                </div>

                <div class="mt-3 text-muted">
                    Se muestran máximo 100 movimientos por consulta.
                </div>

            </div>

        </div>

    </div>

</div>


<!-- =====================================================
     MODAL: REGISTRAR INGRESO
===================================================== -->

<div class="modal fade" id="modalIngreso" tabindex="-1">

    <div class="modal-dialog modal-lg modal-dialog-centered">

        <div class="modal-content">

            <form id="formIngreso" action="<?= $baseUrl ?>caja-villacaro/guardar-ingreso" method="POST">

                <div class="modal-header">

                    <h5 class="modal-title">
                        <i class="mdi mdi-plus-circle text-success"></i>
                        Registrar ingreso de dinero
                    </h5>

                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>

                </div>

                <div class="modal-body">

                    <div class="alert alert-success">
                        Este registro aumentará el saldo disponible de la caja.
                    </div>

                    <div class="row">

                        <div class="col-md-6 mb-3">

                            <label class="form-label">Valor del ingreso *</label>

                            <input type="number" name="valor" class="form-control" min="0.01" step="0.01" required>

                        </div>

                        <div class="col-md-6 mb-3">

                            <label class="form-label">Fecha del ingreso *</label>

                            <input type="datetime-local" name="fecha_movimiento" class="form-control"
                                value="<?= date('Y-m-d\TH:i') ?>" required>

                        </div>

                        <div class="col-md-12 mb-3">

                            <label class="form-label">Concepto del ingreso *</label>

                            <input type="text" name="concepto" class="form-control" maxlength="255"
                                placeholder="Ejemplo: Dinero entregado para caja menor" required>

                        </div>

                        <div class="col-md-6 mb-3">

                            <label class="form-label">Persona que entrega</label>

                            <input type="text" name="responsable" class="form-control" maxlength="150"
                                placeholder="Nombre de quien entrega el dinero">

                        </div>

                        <div class="col-md-6 mb-3">

                            <label class="form-label">Observaciones</label>

                            <input type="text" name="observaciones" class="form-control" maxlength="1000"
                                placeholder="Información adicional">

                        </div>

                    </div>

                </div>

                <div class="modal-footer">

                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">
                        Cancelar
                    </button>

                    <button type="submit" class="btn btn-success">
                        <i class="mdi mdi-content-save"></i>
                        Guardar ingreso
                    </button>

                </div>

            </form>

        </div>

    </div>

</div>


<!-- =====================================================
     MODAL: REGISTRAR GASTO
===================================================== -->

<div class="modal fade" id="modalGasto" tabindex="-1">

    <div class="modal-dialog modal-lg modal-dialog-centered">

        <div class="modal-content">

            <form id="formGasto" action="<?= $baseUrl ?>caja-villacaro/guardar-gasto" method="POST"
                enctype="multipart/form-data">

                <div class="modal-header">

                    <h5 class="modal-title">
                        <i class="mdi mdi-minus-circle text-danger"></i>
                        Registrar gasto de caja menor
                    </h5>

                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>

                </div>

                <div class="modal-body">

                    <div class="alert alert-info">

                        Saldo disponible:
                        <strong><?= formatoDinero($saldoDisponible) ?></strong>

                    </div>

                    <div class="row">

                        <div class="col-md-6 mb-3">

                            <label class="form-label">Valor del gasto *</label>

                            <input type="number" name="valor" class="form-control" min="0.01"
                                max="<?= max(0, $saldoDisponible) ?>" step="0.01" required>

                        </div>

                        <div class="col-md-6 mb-3">

                            <label class="form-label">Fecha del gasto *</label>

                            <input type="datetime-local" name="fecha_movimiento" class="form-control"
                                value="<?= date('Y-m-d\TH:i') ?>" required>

                        </div>

                        <div class="col-md-12 mb-3">

                            <label class="form-label">¿Para qué se utilizó el dinero? *</label>

                            <input type="text" name="destino" class="form-control" maxlength="255"
                                placeholder="Ejemplo: Compra de materiales para oficina" required>

                        </div>

                        <div class="col-md-6 mb-3">

                            <label class="form-label">Concepto del gasto *</label>

                            <input type="text" name="concepto" class="form-control" maxlength="255"
                                placeholder="Ejemplo: Compra de papelería" required>

                        </div>

                        <div class="col-md-6 mb-3">

                            <label class="form-label">Categoría *</label>

                            <select name="categoria_id" class="form-control" required>

                                <option value="">Seleccionar categoría</option>

                                <?php foreach ($categorias as $categoria): ?>

                                <option value="<?= (int)$categoria['id'] ?>">
                                    <?= escapar($categoria['nombre']) ?>
                                </option>

                                <?php endforeach; ?>

                            </select>

                        </div>

                        <div class="col-md-6 mb-3">

                            <label class="form-label">Persona responsable</label>

                            <input type="text" name="responsable" class="form-control" maxlength="150"
                                placeholder="Persona que realizó el gasto">

                        </div>

                        <div class="col-md-6 mb-3">

                            <label class="form-label">Observaciones</label>

                            <input type="text" name="observaciones" class="form-control" maxlength="1000"
                                placeholder="Información adicional">

                        </div>

                        <div class="col-md-12 mb-3">

                            <label class="form-label">Soporte del gasto</label>

                            <input type="file" name="soporte" class="form-control" accept=".jpg,.jpeg,.png,.pdf">

                            <small class="text-muted">
                                Se permitirá adjuntar facturas, recibos o fotografías.
                            </small>

                        </div>

                    </div>

                </div>

                <div class="modal-footer">

                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">
                        Cancelar
                    </button>

                    <button type="submit" class="btn btn-danger">
                        <i class="mdi mdi-content-save"></i>
                        Registrar gasto
                    </button>

                </div>

            </form>

        </div>

    </div>

</div>


<!-- =====================================================
     MODAL: VER DETALLE
===================================================== -->

<div class="modal fade" id="modalDetalle" tabindex="-1">

    <div class="modal-dialog modal-lg modal-dialog-centered">

        <div class="modal-content">

            <div class="modal-header">

                <h5 class="modal-title">
                    Detalle del movimiento
                </h5>

                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>

            </div>

            <div class="modal-body">

                <div class="row">

                    <div class="col-md-6 mb-3">
                        <strong>Movimiento:</strong>
                        <p id="detalleId"></p>
                    </div>

                    <div class="col-md-6 mb-3">
                        <strong>Tipo:</strong>
                        <p id="detalleTipo"></p>
                    </div>

                    <div class="col-md-6 mb-3">
                        <strong>Fecha:</strong>
                        <p id="detalleFecha"></p>
                    </div>

                    <div class="col-md-6 mb-3">
                        <strong>Valor:</strong>
                        <p id="detalleValor"></p>
                    </div>

                    <div class="col-md-12 mb-3">
                        <strong>Concepto:</strong>
                        <p id="detalleConcepto"></p>
                    </div>

                    <div class="col-md-12 mb-3">
                        <strong>Destino:</strong>
                        <p id="detalleDestino"></p>
                    </div>

                    <div class="col-md-6 mb-3">
                        <strong>Categoría:</strong>
                        <p id="detalleCategoria"></p>
                    </div>

                    <div class="col-md-6 mb-3">
                        <strong>Responsable:</strong>
                        <p id="detalleResponsable"></p>
                    </div>

                    <div class="col-md-12 mb-3">
                        <strong>Observaciones:</strong>
                        <p id="detalleObservaciones"></p>
                    </div>

                    <div class="col-md-12 mb-3">
                        <strong>Usuario que registró:</strong>
                        <p id="detalleUsuario"></p>
                    </div>

                    <div class="col-md-12 mb-3" id="detalleAnulacionContenedor" style="display:none;">

                        <div class="alert alert-danger">

                            <strong>Movimiento anulado</strong>

                            <p id="detalleMotivoAnulacion" class="mb-0"></p>

                        </div>

                    </div>

                </div>

            </div>

            <div class="modal-footer">

                <button type="button" class="btn btn-light" data-bs-dismiss="modal">
                    Cerrar
                </button>

            </div>

        </div>

    </div>

</div>


<!-- =====================================================
     MODAL: EDITAR MOVIMIENTO
===================================================== -->

<div class="modal fade" id="modalEditar" tabindex="-1">

    <div class="modal-dialog modal-lg modal-dialog-centered">

        <div class="modal-content">

            <form id="formEditar" action="<?= $baseUrl ?>caja-villacaro/actualizar" method="POST">

                <div class="modal-header">

                    <h5 class="modal-title">
                        Editar movimiento
                    </h5>

                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>

                </div>

                <div class="modal-body">

                    <input type="hidden" name="id" id="editarId">

                    <div class="alert alert-warning">
                        Las modificaciones quedarán registradas en el historial de cambios.
                    </div>

                    <div class="mb-3">

                        <label class="form-label">Concepto *</label>

                        <input type="text" name="concepto" id="editarConcepto" class="form-control" maxlength="255"
                            required>

                    </div>

                    <div class="mb-3" id="editarDestinoContenedor">

                        <label class="form-label">Destino del dinero *</label>

                        <input type="text" name="destino" id="editarDestino" class="form-control" maxlength="255">

                    </div>

                    <div class="mb-3">

                        <label class="form-label">Valor *</label>

                        <input type="number" name="valor" id="editarValor" class="form-control" min="0.01" step="0.01"
                            required>

                    </div>

                    <div class="mb-3">

                        <label class="form-label">Fecha del movimiento *</label>

                        <input type="datetime-local" name="fecha_movimiento" id="editarFecha" class="form-control"
                            required>

                    </div>

                    <div class="mb-3" id="editarCategoriaContenedor">

                        <label class="form-label">Categoría *</label>

                        <select name="categoria_id" id="editarCategoria" class="form-control">

                            <option value="">Seleccionar categoría</option>

                            <?php foreach ($categorias as $categoria): ?>

                            <option value="<?= (int)$categoria['id'] ?>">
                                <?= escapar($categoria['nombre']) ?>
                            </option>

                            <?php endforeach; ?>

                        </select>

                    </div>

                    <div class="mb-3">

                        <label class="form-label">Responsable</label>

                        <input type="text" name="responsable" id="editarResponsable" class="form-control"
                            maxlength="150">

                    </div>

                    <div class="mb-3">

                        <label class="form-label">Observaciones</label>

                        <textarea name="observaciones" id="editarObservaciones" class="form-control" maxlength="1000"
                            rows="3"></textarea>

                    </div>

                </div>

                <div class="modal-footer">

                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">
                        Cancelar
                    </button>

                    <button type="submit" class="btn btn-primary">
                        <i class="mdi mdi-content-save"></i>
                        Guardar cambios
                    </button>

                </div>

            </form>

        </div>

    </div>

</div>


<!-- =====================================================
     MODAL: ANULAR MOVIMIENTO
===================================================== -->

<div class="modal fade" id="modalAnular" tabindex="-1">

    <div class="modal-dialog modal-dialog-centered">

        <div class="modal-content">

            <form id="formAnular" action="<?= $baseUrl ?>caja-villacaro/anular" method="POST">

                <div class="modal-header">

                    <h5 class="modal-title text-danger">
                        Anular movimiento
                    </h5>

                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>

                </div>

                <div class="modal-body">

                    <input type="hidden" name="id" id="anularId">

                    <div class="alert alert-warning">

                        Esta acción dejará de afectar el saldo disponible.
                        El movimiento permanecerá en el historial.

                    </div>

                    <p>
                        ¿Estás seguro de que deseas anular:
                        <strong id="anularConcepto"></strong>?
                    </p>

                    <div class="mb-3">

                        <label class="form-label">
                            Motivo de anulación *
                        </label>

                        <textarea name="motivo" class="form-control" rows="3" maxlength="500" required
                            placeholder="Explica por qué se anula este movimiento..."></textarea>

                    </div>

                </div>

                <div class="modal-footer">

                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">
                        Cancelar
                    </button>

                    <button type="submit" class="btn btn-danger">
                        <i class="mdi mdi-close-circle"></i>
                        Confirmar anulación
                    </button>

                </div>

            </form>

        </div>

        <script>
        // ======================================================
        // MOSTRAR DETALLE
        // ======================================================

        document.querySelectorAll('.btn-detalle').forEach(function(boton) {

            boton.addEventListener('click', function() {

                const m = JSON.parse(this.dataset.movimiento);

                document.getElementById('detalleId').textContent = '#' + m.id;

                document.getElementById('detalleTipo').textContent =
                    m.tipo === 'ingreso' ? 'Ingreso' : 'Gasto';

                document.getElementById('detalleFecha').textContent = m.fecha_movimiento;

                document.getElementById('detalleValor').textContent =
                    '$' + Number(m.valor).toLocaleString('es-CO');

                document.getElementById('detalleConcepto').textContent = m.concepto || '-';

                document.getElementById('detalleDestino').textContent = m.destino || 'No aplica';

                document.getElementById('detalleCategoria').textContent =
                    m.categoria || 'Sin categoría';

                document.getElementById('detalleResponsable').textContent =
                    m.responsable || 'No especificado';

                document.getElementById('detalleObservaciones').textContent =
                    m.observaciones || 'Sin observaciones';

                document.getElementById('detalleUsuario').textContent =
                    m.usuario_id || 'No disponible';

                const anulacion = document.getElementById('detalleAnulacionContenedor');

                if (m.estado === 'anulado') {

                    anulacion.style.display = 'block';

                    document.getElementById('detalleMotivoAnulacion').textContent =
                        m.motivo_anulacion || 'Sin motivo registrado';

                } else {

                    anulacion.style.display = 'none';

                }

            });

        });


        // ======================================================
        // CARGAR DATOS PARA EDITAR
        // ======================================================

        document.querySelectorAll('.btn-editar').forEach(function(boton) {

            boton.addEventListener('click', function() {

                const m = JSON.parse(this.dataset.movimiento);

                document.getElementById('editarId').value = m.id;

                document.getElementById('editarConcepto').value = m.concepto || '';

                document.getElementById('editarDestino').value = m.destino || '';

                document.getElementById('editarValor').value = m.valor;

                document.getElementById('editarFecha').value =
                    m.fecha_movimiento ?
                    m.fecha_movimiento.replace(' ', 'T').substring(0, 16) :
                    '';

                document.getElementById('editarCategoria').value = m.categoria_id || '';

                document.getElementById('editarResponsable').value = m.responsable || '';

                document.getElementById('editarObservaciones').value = m.observaciones || '';

                const esGasto = m.tipo === 'gasto';

                document.getElementById('editarDestinoContenedor').style.display =
                    esGasto ? 'block' : 'none';

                document.getElementById('editarCategoriaContenedor').style.display =
                    esGasto ? 'block' : 'none';

                document.getElementById('editarDestino').required = esGasto;

                document.getElementById('editarCategoria').required = esGasto;

            });

        });


        // ======================================================
        // CARGAR DATOS PARA ANULAR
        // ======================================================

        document.querySelectorAll('.btn-anular').forEach(function(boton) {

            boton.addEventListener('click', function() {

                document.getElementById('anularId').value = this.dataset.id;

                document.getElementById('anularConcepto').textContent =
                    this.dataset.concepto;

            });

        });


        // ======================================================
        // ENVÍO AJAX DE FORMULARIOS
        // ======================================================

        function enviarFormulario(formulario) {

            formulario.addEventListener('submit', async function(e) {

                e.preventDefault();

                if (!formulario.reportValidity()) {
                    return;
                }

                const boton = formulario.querySelector('[type="submit"]');

                const textoOriginal = boton.innerHTML;

                boton.disabled = true;

                boton.innerHTML = 'Procesando...';

                try {

                    const respuesta = await fetch(formulario.action, {
                        method: 'POST',
                        body: new FormData(formulario),
                        headers: {
                            'X-Requested-With': 'XMLHttpRequest'
                        }
                    });

                    const resultado = await respuesta.json();

                    if (!respuesta.ok || !resultado.success) {
                        throw new Error(
                            resultado.message || 'No fue posible completar la operación.'
                        );
                    }

                    alert(resultado.message || 'Operación realizada correctamente.');

                    window.location.reload();

                } catch (error) {

                    alert(error.message || 'Error al procesar la solicitud.');

                    boton.disabled = false;

                    boton.innerHTML = textoOriginal;

                }

            });

        }


        [
            'formIngreso',
            'formGasto',
            'formEditar',
            'formAnular'
        ].forEach(function(id) {

            const formulario = document.getElementById(id);

            if (formulario) {
                enviarFormulario(formulario);
            }

        });
        </script>

    

  
    <?php require_once __DIR__ . '/../../includes/scripts.php'; ?>