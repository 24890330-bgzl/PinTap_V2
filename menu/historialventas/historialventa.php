<?php
if (!isset($conexion)) {
    require_once(__DIR__ . "/../../conexion.php");
}

// 1. Capturar filtros de fecha y categoría desde GET
$fecha_desde = trim((string)($_GET['desde'] ?? ''));
$fecha_hasta = trim((string)($_GET['hasta'] ?? ''));
$cat_filtro  = trim((string)($_GET['categoria'] ?? ''));

// 2. Cargar categorías reales para el selector desplegable
$categorias_disp = [];
foreach (['categoria', 'categorias'] as $tbl_c) {
    $chk_c = $conexion->query("SHOW TABLES LIKE '{$tbl_c}'");
    if ($chk_c && $chk_c->num_rows > 0) {
        $cols_c = $conexion->query("SHOW COLUMNS FROM `{$tbl_c}`");
        $id_col_c = 'id_categoria';
        $nom_col_c = null;
        while ($cc = $cols_c->fetch_assoc()) {
            if (stripos($cc['Field'], 'id_') === 0) $id_col_c = $cc['Field'];
            elseif ($nom_col_c === null && stripos($cc['Type'], 'varchar') !== false) $nom_col_c = $cc['Field'];
        }
        if ($nom_col_c !== null) {
            $res_c = $conexion->query("SELECT `{$id_col_c}` AS id, `{$nom_col_c}` AS nombre FROM `{$tbl_c}` ORDER BY `{$nom_col_c}` ASC");
            while ($res_c && $rc = $res_c->fetch_assoc()) {
                $categorias_disp[] = $rc;
            }
        }
        $tabla_categoria_real = $tbl_c;
        $col_id_cat_real      = $id_col_c;
        $col_nom_cat_real     = $nom_col_c;
        break;
    }
}

// 3. Construir consulta vinculando venta + detalle_venta + producto + cliente + categoria
$join_categoria = "";
$select_categoria = "'Sin categoría' AS nombre_categoria";
if (!empty($tabla_categoria_real) && !empty($col_nom_cat_real)) {
    $join_categoria = "LEFT JOIN `{$tabla_categoria_real}` cat ON p.id_categoria = cat.`{$col_id_cat_real}`";
    $select_categoria = "COALESCE(cat.`{$col_nom_cat_real}`, 'Sin categoría') AS nombre_categoria";
}

$sql = "SELECT 
            v.id_venta,
            v.fecha,
            COALESCE(c.nombre, v.id_cliente, 'Público General') AS nombre_cliente,
            COALESCE(p.nom_produc, dv.id_producto) AS nombre_producto,
            {$select_categoria},
            dv.cantidad,
            dv.subtotal,
            v.id_metodop
        FROM detalle_venta dv
        INNER JOIN venta v ON dv.id_venta = v.id_venta
        LEFT JOIN producto p ON dv.id_producto = p.id_producto
        LEFT JOIN cliente c ON v.id_cliente = c.id_cliente
        {$join_categoria}
        WHERE 1=1";

$params = [];
$types  = "";

if ($fecha_desde !== '') {
    $sql .= " AND DATE(v.fecha) >= ?";
    $params[] = $fecha_desde;
    $types .= "s";
}
if ($fecha_hasta !== '') {
    $sql .= " AND DATE(v.fecha) <= ?";
    $params[] = $fecha_hasta;
    $types .= "s";
}
if ($cat_filtro !== '') {
    $sql .= " AND p.id_categoria = ?";
    $params[] = $cat_filtro;
    $types .= "s";
}

$sql .= " ORDER BY v.fecha DESC, dv.id_detalle DESC";

$stmt = $conexion->prepare($sql);
if ($stmt && !empty($params)) {
    $stmt->bind_param($types, ...$params);
}

$filas_historial = [];
$ventas_unicas   = [];
$suma_total      = 0.0;

if ($stmt && $stmt->execute()) {
    $res = $stmt->get_result();
    while ($row = $res->fetch_assoc()) {
        $filas_historial[] = $row;
        $ventas_unicas[$row['id_venta']] = true;
        $suma_total += (float)$row['subtotal'];
    }
    $stmt->close();
}

$total_ventas_registradas = count($ventas_unicas);
?>

<div class="container-fluid py-2">
    <h4 class="fw-bold text-dark mb-3">Historial de ventas</h4>

    <!-- Filtros -->
    <form method="GET" action="menuinicio.php" class="card p-3 shadow-sm bg-white mb-3">
        <input type="hidden" name="modulo" value="historial">
        <div class="row g-3 align-items-end">
            <div class="col-md-3">
                <label class="form-label small text-muted mb-1">Desde</label>
                <input type="date" name="desde" class="form-control form-control-sm" value="<?php echo htmlspecialchars($fecha_desde, ENT_QUOTES, 'UTF-8'); ?>">
            </div>
            <div class="col-md-3">
                <label class="form-label small text-muted mb-1">Hasta</label>
                <input type="date" name="hasta" class="form-control form-control-sm" value="<?php echo htmlspecialchars($fecha_hasta, ENT_QUOTES, 'UTF-8'); ?>">
            </div>
            <div class="col-md-4">
                <label class="form-label small text-muted mb-1">Categoría</label>
                <select name="categoria" class="form-select form-select-sm">
                    <option value="">Todas las categorías</option>
                    <?php foreach ($categorias_disp as $cat): ?>
                        <option value="<?php echo htmlspecialchars((string)$cat['id'], ENT_QUOTES, 'UTF-8'); ?>" <?php echo ($cat_filtro === (string)$cat['id']) ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars((string)$cat['nombre'], ENT_QUOTES, 'UTF-8'); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2 d-flex gap-2">
                <button type="submit" class="btn btn-primary btn-sm fw-bold w-100">Filtrar</button>
                <a href="menuinicio.php?modulo=historial" class="btn btn-outline-secondary btn-sm">Limpiar</a>
            </div>
        </div>
    </form>

    <!-- Tarjetas de Resumen Reales -->
    <div class="row g-3 mb-3">
        <div class="col-md-6">
            <div class="card p-3 shadow-sm bg-white">
                <small class="text-muted">Ventas registradas</small>
                <h2 class="fw-bold text-dark m-0 mt-1"><?php echo $total_ventas_registradas; ?></h2>
            </div>
        </div>
        <div class="col-md-6">
            <div class="card p-3 shadow-sm bg-white">
                <small class="text-muted">Total de ventas</small>
                <h2 class="fw-bold text-dark m-0 mt-1">$<?php echo number_format($suma_total, 2); ?></h2>
            </div>
        </div>
    </div>

    <!-- Tabla Detalle de Ventas Real -->
    <div class="card p-3 shadow-sm bg-white">
        <div class="d-flex justify-content-between align-items-center mb-2">
            <h6 class="fw-bold text-dark m-0">Detalle de ventas</h6>
            <small class="text-muted"><?php echo count($filas_historial); ?> registros</small>
        </div>

        <div class="table-responsive" style="max-height: calc(100vh - 380px); overflow-y: auto;">
            <table class="table table-hover align-middle small mb-0">
                <thead class="table-light sticky-top">
                    <tr>
                        <th>Folio</th>
                        <th>Fecha</th>
                        <th>Cliente</th>
                        <th>Producto</th>
                        <th>Categoría</th>
                        <th class="text-center">Cant.</th>
                        <th class="text-end">Total</th>
                        <th class="text-center">Estado</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($filas_historial)): ?>
                        <tr>
                            <td colspan="8" class="text-center text-muted py-4">No hay ventas registradas en este rango.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($filas_historial as $f): ?>
                            <?php
                            $folio = 'VT-' . str_pad((string)$f['id_venta'], 4, '0', STR_PAD_LEFT);
                            $fecha_fmt = date('d/m/Y H:i', strtotime($f['fecha']));
                            $estado_txt = !empty($f['id_metodop']) ? 'Pagada' : 'Pendiente';
                            $badge_cls  = !empty($f['id_metodop']) ? 'bg-success' : 'bg-warning text-dark';
                            ?>
                            <tr>
                                <td class="fw-bold"><?php echo htmlspecialchars($folio, ENT_QUOTES, 'UTF-8'); ?></td>
                                <td><?php echo htmlspecialchars($fecha_fmt, ENT_QUOTES, 'UTF-8'); ?></td>
                                <td><?php echo htmlspecialchars($f['nombre_cliente'], ENT_QUOTES, 'UTF-8'); ?></td>
                                <td><?php echo htmlspecialchars($f['nombre_producto'], ENT_QUOTES, 'UTF-8'); ?></td>
                                <td><?php echo htmlspecialchars($f['nombre_categoria'], ENT_QUOTES, 'UTF-8'); ?></td>
                                <td class="text-center"><?php echo (int)$f['cantidad']; ?></td>
                                <td class="text-end fw-bold">$<?php echo number_format((float)$f['subtotal'], 2); ?></td>
                                <td class="text-center">
                                    <span class="badge <?php echo $badge_cls; ?>"><?php echo $estado_txt; ?></span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>