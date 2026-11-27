<?php
if (!isset($conexion)) {
    require_once(__DIR__ . "/../../conexion.php");
}

$mensaje_estado = '';
$tipo_alerta = 'info';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['accion_actualizar_fila_inv'])) {
    $id_inv      = (int)($_POST['id_inv'] ?? 0);
    $id_producto = strtoupper(trim((string)($_POST['id_producto'] ?? '')));
    $cant_disp   = (int)($_POST['cantidad_dispo'] ?? -1);
    $cant_min    = (int)($_POST['cantidad_min'] ?? -1);
    $ubicacion   = trim((string)($_POST['ubicacion'] ?? ''));

    if ($id_inv <= 0 || $id_producto === '' || $cant_disp < 0 || $cant_min < 0 || $ubicacion === '') {
        $mensaje_estado = "Verifique que la existencia, el mínimo y la ubicación sean válidos.";
        $tipo_alerta = "warning";
    } else {
        $conexion->begin_transaction();
        try {
            $stmt_inv = $conexion->prepare(
                "UPDATE inventario SET cantidad_dispo = ?, cantidad_min = ?, ubicacion = ? WHERE id_inv = ?"
            );
            $stmt_inv->bind_param("iisi", $cant_disp, $cant_min, $ubicacion, $id_inv);
            if (!$stmt_inv->execute()) {
                throw new Exception("Error al actualizar inventario: " . $stmt_inv->error);
            }
            $stmt_inv->close();

            $stmt_prod = $conexion->prepare("UPDATE producto SET stock = ? WHERE id_producto = ?");
            $stmt_prod->bind_param("is", $cant_disp, $id_producto);
            if (!$stmt_prod->execute()) {
                throw new Exception("Error al sincronizar stock en catálogo: " . $stmt_prod->error);
            }
            $stmt_prod->close();

            $conexion->commit();
            $mensaje_estado = "Existencias y alerta mínima actualizadas para '{$id_producto}'.";
            $tipo_alerta = "success";
        } catch (Throwable $e) {
            $conexion->rollback();
            $mensaje_estado = $e->getMessage();
            $tipo_alerta = "danger";
        }
    }
}

$buscar_inv = trim((string)($_GET['buscar_inv'] ?? ''));
$filtro_estado = trim((string)($_GET['estado_inv'] ?? 'todos'));

$stmt_all = $conexion->prepare(
    "SELECT i.id_inv, i.id_producto, i.cantidad_dispo, i.cantidad_min, i.ubicacion,
            p.nom_produc
     FROM inventario i
     LEFT JOIN producto p ON i.id_producto = p.id_producto
     ORDER BY i.id_inv ASC"
);

$todos_registros = [];
$conteo_critico = 0;
$conteo_por_agotar = 0;
$conteo_optimo = 0;

if ($stmt_all && $stmt_all->execute()) {
    $res_all = $stmt_all->get_result();
    while ($row = $res_all->fetch_assoc()) {
        $disp = (int)$row['cantidad_dispo'];
        $min  = (int)$row['cantidad_min'];

        if ($disp <= $min) {
            $row['estado_stock'] = 'critico';
            $conteo_critico++;
        } elseif ($disp <= ($min + 3)) {
            $row['estado_stock'] = 'por_agotar';
            $conteo_por_agotar++;
        } else {
            $row['estado_stock'] = 'optimo';
            $conteo_optimo++;
        }

        $coincide_busq = true;
        if ($buscar_inv !== '') {
            $needle = mb_strtolower($buscar_inv, 'UTF-8');
            $haystack = mb_strtolower(
                $row['id_producto'] . ' ' . ($row['nom_produc'] ?? '') . ' ' . $row['ubicacion'],
                'UTF-8'
            );
            $coincide_busq = (mb_strpos($haystack, $needle) !== false);
        }

        $coincide_estado = true;
        if ($filtro_estado === 'alerta') {
            $coincide_estado = in_array($row['estado_stock'], ['critico', 'por_agotar'], true);
        } elseif ($filtro_estado === 'optimo') {
            $coincide_estado = ($row['estado_stock'] === 'optimo');
        }

        if ($coincide_busq && $coincide_estado) {
            $todos_registros[] = $row;
        }
    }
    $stmt_all->close();
}
?>

<style>
    .inv-wrap {
        max-height: calc(100vh - 155px);
        overflow-y: auto;
    }
    .inv-input-locked {
        background-color: #f8f9fa !important;
        pointer-events: none;
    }
</style>

<div class="inv-wrap">
    <div class="row g-2 mb-2">
        <div class="col-md-4">
            <a href="menuinicio.php?modulo=inventario&estado_inv=alerta" class="text-decoration-none">
                <div class="card p-2 px-3 shadow-sm border-start border-4 border-danger bg-white h-100">
                    <span class="small text-muted fw-bold">En Stock Mínimo / Crítico</span>
                    <div class="d-flex justify-content-between align-items-center">
                        <strong class="fs-5 text-danger"><?php echo $conteo_critico; ?></strong>
                        <span class="badge bg-danger">Requiere surtido</span>
                    </div>
                </div>
            </a>
        </div>
        <div class="col-md-4">
            <a href="menuinicio.php?modulo=inventario&estado_inv=alerta" class="text-decoration-none">
                <div class="card p-2 px-3 shadow-sm border-start border-4 border-warning bg-white h-100">
                    <span class="small text-muted fw-bold">Próximos a Llegar al Mínimo</span>
                    <div class="d-flex justify-content-between align-items-center">
                        <strong class="fs-5 text-warning"><?php echo $conteo_por_agotar; ?></strong>
                        <span class="badge bg-warning text-dark">Vigilar stock</span>
                    </div>
                </div>
            </a>
        </div>
        <div class="col-md-4">
            <a href="menuinicio.php?modulo=inventario&estado_inv=optimo" class="text-decoration-none">
                <div class="card p-2 px-3 shadow-sm border-start border-4 border-success bg-white h-100">
                    <span class="small text-muted fw-bold">Existencia Óptima</span>
                    <div class="d-flex justify-content-between align-items-center">
                        <strong class="fs-5 text-success"><?php echo $conteo_optimo; ?></strong>
                        <span class="badge bg-success">Stock saludable</span>
                    </div>
                </div>
            </a>
        </div>
    </div>

    <div class="card p-3 shadow-sm bg-white">
        <div class="d-flex justify-content-between align-items-center mb-2 border-bottom pb-2 flex-wrap gap-2">
            <div>
                <h6 class="fw-bold text-dark m-0">Monitor de Existencias y Alertas de Stock Mínimo</h6>
                <small class="text-muted">Presiona <strong>Editar</strong> en una fila para modificar y luego <strong>Aplicar</strong> para guardar</small>
            </div>
            <div class="d-flex gap-2 flex-wrap">
                <a href="menuinicio.php?modulo=inventario&estado_inv=todos" class="btn btn-sm <?php echo $filtro_estado === 'todos' ? 'btn-dark' : 'btn-outline-dark'; ?>">Todos</a>
                <a href="menuinicio.php?modulo=inventario&estado_inv=alerta" class="btn btn-sm <?php echo $filtro_estado === 'alerta' ? 'btn-danger' : 'btn-outline-danger'; ?>">Solo Alertas</a>
                <form method="GET" action="menuinicio.php" class="d-flex gap-2">
                    <input type="hidden" name="modulo" value="inventario">
                    <input type="hidden" name="estado_inv" value="<?php echo htmlspecialchars($filtro_estado, ENT_QUOTES, 'UTF-8'); ?>">
                    <label for="buscar_inv" class="visually-hidden">Buscar en inventario</label>
                    <input
                        type="text"
                        id="buscar_inv"
                        name="buscar_inv"
                        class="form-control form-control-sm"
                        placeholder="Buscar código, producto..."
                        value="<?php echo htmlspecialchars($buscar_inv, ENT_QUOTES, 'UTF-8'); ?>"
                    >
                    <button type="submit" class="btn btn-sm btn-primary">Buscar</button>
                </form>
            </div>
        </div>

        <?php if ($mensaje_estado !== ''): ?>
            <div class="alert alert-<?php echo htmlspecialchars($tipo_alerta, ENT_QUOTES, 'UTF-8'); ?> py-1 px-2 small mb-2" role="alert">
                <?php echo htmlspecialchars($mensaje_estado, ENT_QUOTES, 'UTF-8'); ?>
            </div>
        <?php endif; ?>

<div class="table-responsive" style="max-height: calc(100vh - 355px); overflow-y: auto; overflow-x: hidden; border: 1px solid #dee2e6; border-radius: 4px;">
    <table class="table table-bordered table-hover align-middle small mb-0">
                <thead class="table-light sticky-top" style="z-index: 1;">
                    <tr>
                        <th scope="col">Código</th>
                        <th scope="col">Producto</th>
                        <th scope="col">Semáforo Stock</th>
                        <th scope="col" style="width: 95px;">Disponible</th>
                        <th scope="col" style="width: 110px;">Stock Mínimo</th>
                        <th scope="col" style="width: 165px;">Ubicación</th>
                        <th scope="col" class="text-center" style="width: 140px;">Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($todos_registros)): ?>
                        <tr>
                            <td colspan="7" class="text-center text-muted py-2">No hay productos con ese filtro.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($todos_registros as $row): ?>
                            <?php
                            $id_i    = (int)$row['id_inv'];
                            $id_p    = htmlspecialchars((string)$row['id_producto'], ENT_QUOTES, 'UTF-8');
                            $nom_p   = htmlspecialchars((string)($row['nom_produc'] ?? '-'), ENT_QUOTES, 'UTF-8');
                            $disp_i  = (int)$row['cantidad_dispo'];
                            $min_i   = (int)$row['cantidad_min'];
                            $ub_i    = htmlspecialchars((string)$row['ubicacion'], ENT_QUOTES, 'UTF-8');
                            $est     = $row['estado_stock'];
                            $form_id = "form_inv_" . $id_i;
                            $row_id  = "fila_inv_" . $id_i;

                            $clase_fila = ($est === 'critico') ? 'table-danger' : (($est === 'por_agotar') ? 'table-warning' : '');
                            ?>
                            <tr id="<?php echo $row_id; ?>" class="<?php echo $clase_fila; ?>">
                                <td><code><?php echo $id_p; ?></code></td>
                                <td class="fw-semibold"><?php echo $nom_p; ?></td>
                                <td>
                                    <?php if ($est === 'critico'): ?>
                                        <span class="badge bg-danger">En mínimo</span>
                                    <?php elseif ($est === 'por_agotar'): ?>
                                        <span class="badge bg-warning text-dark">Por llegar</span>
                                    <?php else: ?>
                                        <span class="badge bg-success">Óptimo</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <form id="<?php echo $form_id; ?>" method="POST" class="d-none">
                                        <input type="hidden" name="id_inv" value="<?php echo $id_i; ?>">
                                        <input type="hidden" name="id_producto" value="<?php echo $id_p; ?>">
                                    </form>
                                    <label for="disp_<?php echo $id_i; ?>" class="visually-hidden">Disponible <?php echo $id_p; ?></label>
                                    <input type="number" min="0" id="disp_<?php echo $id_i; ?>" name="cantidad_dispo" form="<?php echo $form_id; ?>" class="form-control form-control-sm py-0 px-1 inv-editable inv-input-locked" value="<?php echo $disp_i; ?>" readonly required>
                                </td>
                                <td>
                                    <label for="min_<?php echo $id_i; ?>" class="visually-hidden">Mínimo <?php echo $id_p; ?></label>
                                    <input type="number" min="0" id="min_<?php echo $id_i; ?>" name="cantidad_min" form="<?php echo $form_id; ?>" class="form-control form-control-sm py-0 px-1 inv-editable inv-input-locked" value="<?php echo $min_i; ?>" readonly required>
                                </td>
                                <td>
                                    <label for="ubic_<?php echo $id_i; ?>" class="visually-hidden">Ubicación <?php echo $id_p; ?></label>
                                    <input type="text" id="ubic_<?php echo $id_i; ?>" name="ubicacion" form="<?php echo $form_id; ?>" class="form-control form-control-sm py-0 px-1 inv-editable inv-input-locked" value="<?php echo $ub_i; ?>" readonly required>
                                </td>
                                <td class="text-center">
                                    <div class="d-flex justify-content-center gap-1">
                                        <button type="button" class="btn btn-sm btn-outline-secondary py-0 px-2" onclick="habilitarEdicionInv(<?php echo $id_i; ?>, this)">Editar</button>
                                        <button type="submit" id="btn_aplicar_<?php echo $id_i; ?>" name="accion_actualizar_fila_inv" value="1" form="<?php echo $form_id; ?>" class="btn btn-sm btn-primary py-0 px-2 d-none">Aplicar</button>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<script>
function habilitarEdicionInv(idFila, btnEditar) {
    const fila = document.getElementById("fila_inv_" + idFila);
    if (!fila) return;

    const inputs = fila.querySelectorAll(".inv-editable");
    inputs.forEach(function (inp) {
        inp.removeAttribute("readonly");
        inp.classList.remove("inv-input-locked");
    });

    if (inputs.length > 0) {
        inputs[0].focus();
    }

    const btnAplicar = document.getElementById("btn_aplicar_" + idFila);
    if (btnAplicar) {
        btnAplicar.classList.remove("d-none");
    }

    if (btnEditar) {
        btnEditar.classList.add("d-none");
    }
}
</script>