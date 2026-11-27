<?php
if (!isset($conexion)) {
    require_once(__DIR__ . "/../../conexion.php");
}

$mensaje_estado = '';
$tipo_alerta = 'info';

// 1. Detectar columnas opcionales en la tabla producto (iva / porcentaje_iva)
$col_iva_prod = null;
$res_cols_prod = $conexion->query("SHOW COLUMNS FROM producto");
if ($res_cols_prod) {
    while ($c = $res_cols_prod->fetch_assoc()) {
        if ($c['Field'] === 'porcentaje_iva') {
            $col_iva_prod = 'porcentaje_iva';
            break;
        }
        if ($c['Field'] === 'iva') {
            $col_iva_prod = 'iva';
        }
    }
    $res_cols_prod->free();
}

// 2. Cargar Categorías desde la BD (detectando nombre de tabla/columnas)
$lista_categorias = [];
foreach (['categoria', 'categorias'] as $tabla_cat) {
    $chk = $conexion->query("SHOW TABLES LIKE '{$tabla_cat}'");
    if ($chk && $chk->num_rows > 0) {
        $cols_c = $conexion->query("SHOW COLUMNS FROM `{$tabla_cat}`");
        $id_col_c = 'id_categoria';
        $nom_col_c = null;
        while ($cc = $cols_c->fetch_assoc()) {
            if (stripos($cc['Field'], 'id_') === 0) $id_col_c = $cc['Field'];
            elseif ($nom_col_c === null && stripos($cc['Type'], 'varchar') !== false) $nom_col_c = $cc['Field'];
        }
        if ($nom_col_c !== null) {
            $q_cat = $conexion->query("SELECT `{$id_col_c}` AS id, `{$nom_col_c}` AS nombre FROM `{$tabla_cat}` ORDER BY `{$nom_col_c}` ASC");
            while ($q_cat && $rc = $q_cat->fetch_assoc()) {
                $lista_categorias[] = $rc;
            }
        }
        break;
    }
}

// 3. Cargar Proveedores desde la BD (detectando nombre de tabla/columnas)
$lista_proveedores = [];
foreach (['proveedor', 'proveedores'] as $tabla_prov) {
    $chk = $conexion->query("SHOW TABLES LIKE '{$tabla_prov}'");
    if ($chk && $chk->num_rows > 0) {
        $cols_p = $conexion->query("SHOW COLUMNS FROM `{$tabla_prov}`");
        $id_col_p = 'id_proveedor';
        $nom_col_p = null;
        while ($cp = $cols_p->fetch_assoc()) {
            if (stripos($cp['Field'], 'id_') === 0) $id_col_p = $cp['Field'];
            elseif ($nom_col_p === null && stripos($cp['Type'], 'varchar') !== false) $nom_col_p = $cp['Field'];
        }
        if ($nom_col_p !== null) {
            $q_prov = $conexion->query("SELECT `{$id_col_p}` AS id, `{$nom_col_p}` AS nombre FROM `{$tabla_prov}` ORDER BY `{$nom_col_p}` ASC");
            while ($q_prov && $rp = $q_prov->fetch_assoc()) {
                $lista_proveedores[] = $rp;
            }
        }
        break;
    }
}

// 4. Procesar Registro o Actualización de Producto
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['accion_guardar_producto'])) {
    $id_producto  = strtoupper(trim((string)($_POST['prod_codigo'] ?? '')));
    $nom_produc   = trim((string)($_POST['prod_nombre'] ?? ''));
    $descripcion  = trim((string)($_POST['prod_descripcion'] ?? ''));
    $costo_compra = (float)($_POST['prod_costo'] ?? 0);
    $precio_base  = (float)($_POST['prod_precio_base'] ?? 0);
    $aplica_iva   = (($_POST['prod_aplica_iva'] ?? '1') === '1');
    $porc_iva     = $aplica_iva ? (float)($_POST['prod_iva'] ?? 16) : 0.0;
    $stock_ini    = (int)($_POST['prod_stock'] ?? 0);
    $stock_min    = (int)($_POST['prod_stock_min'] ?? 5);
    $ubicacion    = trim((string)($_POST['prod_ubicacion'] ?? 'Almacén General'));

    // Categoría y Proveedor opcionales (NULL si vienen vacíos)
    $raw_cat  = trim((string)($_POST['prod_categoria'] ?? ''));
    $raw_prov = trim((string)($_POST['prod_proveedor'] ?? ''));
    $id_categoria = ($raw_cat !== '') ? $raw_cat : null;
    $id_proveedor = ($raw_prov !== '') ? $raw_prov : null;
    $desc_sql     = ($descripcion !== '') ? $descripcion : null;

    // Precio final con IVA incluido
    $precio_final = round($precio_base * (1 + ($porc_iva / 100)), 2);
    $id_empleado_reg = $_SESSION['id_empleado'] ?? 'A01';

    if ($id_producto === '' || $nom_produc === '' || $precio_base < 0 || $stock_ini < 0) {
        $mensaje_estado = "Por favor complete Código, Nombre, Precio Base y Stock con valores válidos.";
        $tipo_alerta = "warning";
    } else {
        $conexion->begin_transaction();
        try {
            // Verificar si el producto ya existe para hacer UPDATE o INSERT
            $stmt_chk = $conexion->prepare("SELECT id_producto FROM producto WHERE id_producto = ? LIMIT 1");
            $stmt_chk->bind_param("s", $id_producto);
            $stmt_chk->execute();
            $existe = ($stmt_chk->get_result()->num_rows > 0);
            $stmt_chk->close();

            if ($existe) {
                if ($col_iva_prod !== null) {
                    $sql_p = "UPDATE producto 
                              SET nom_produc = ?, descripcion = ?, precio = ?, stock = ?, id_categoria = ?, id_proveedor = ?, `{$col_iva_prod}` = ?
                              WHERE id_producto = ?";
                    $stmt_p = $conexion->prepare($sql_p);
                    $stmt_p->bind_param("ssdissds", $nom_produc, $desc_sql, $precio_final, $stock_ini, $id_categoria, $id_proveedor, $porc_iva, $id_producto);
                } else {
                    $sql_p = "UPDATE producto 
                              SET nom_produc = ?, descripcion = ?, precio = ?, stock = ?, id_categoria = ?, id_proveedor = ?
                              WHERE id_producto = ?";
                    $stmt_p = $conexion->prepare($sql_p);
                    $stmt_p->bind_param("ssdisss", $nom_produc, $desc_sql, $precio_final, $stock_ini, $id_categoria, $id_proveedor, $id_producto);
                }
            } else {
                if ($col_iva_prod !== null) {
                    $sql_p = "INSERT INTO producto (id_producto, nom_produc, descripcion, precio, stock, id_categoria, id_proveedor, `{$col_iva_prod}`)
                              VALUES (?, ?, ?, ?, ?, ?, ?, ?)";
                    $stmt_p = $conexion->prepare($sql_p);
                    $stmt_p->bind_param("sssdisdd", $id_producto, $nom_produc, $desc_sql, $precio_final, $stock_ini, $id_categoria, $id_proveedor, $porc_iva);
                } else {
                    $sql_p = "INSERT INTO producto (id_producto, nom_produc, descripcion, precio, stock, id_categoria, id_proveedor)
                              VALUES (?, ?, ?, ?, ?, ?, ?)";
                    $stmt_p = $conexion->prepare($sql_p);
                    $stmt_p->bind_param("sssdiss", $id_producto, $nom_produc, $desc_sql, $precio_final, $stock_ini, $id_categoria, $id_proveedor);
                }
            }

            if (!$stmt_p->execute()) {
                throw new Exception("Error al guardar producto: " . $stmt_p->error);
            }
            $stmt_p->close();

            // Sincronizar también en tabla inventario
            $stmt_chk_inv = $conexion->prepare("SELECT id_inv FROM inventario WHERE id_producto = ? LIMIT 1");
            $stmt_chk_inv->bind_param("s", $id_producto);
            $stmt_chk_inv->execute();
            $existe_inv = ($stmt_chk_inv->get_result()->num_rows > 0);
            $stmt_chk_inv->close();

            if ($existe_inv) {
                $stmt_inv = $conexion->prepare("UPDATE inventario SET cantidad_dispo = ?, cantidad_min = ?, ubicacion = ? WHERE id_producto = ?");
                $stmt_inv->bind_param("iiss", $stock_ini, $stock_min, $ubicacion, $id_producto);
            } else {
                $stmt_inv = $conexion->prepare("INSERT INTO inventario (id_producto, cantidad_dispo, cantidad_min, ubicacion, id_empleado) VALUES (?, ?, ?, ?, ?)");
                $stmt_inv->bind_param("siiss", $id_producto, $stock_ini, $stock_min, $ubicacion, $id_empleado_reg);
            }
            if (!$stmt_inv->execute()) {
                throw new Exception("Error al sincronizar inventario: " . $stmt_inv->error);
            }
            $stmt_inv->close();

            $conexion->commit();
            $mensaje_estado = $existe
                ? "Producto '{$id_producto}' actualizado correctamente."
                : "Producto '{$id_producto}' registrado y sincronizado en inventario.";
            $tipo_alerta = "success";
        } catch (Throwable $e) {
            $conexion->rollback();
            $mensaje_estado = $e->getMessage();
            $tipo_alerta = "danger";
        }
    }
}

// 5. Consultar listado completo de productos junto con sus datos de inventario
$buscar_prod = trim((string)($_GET['buscar_prod'] ?? ''));
if ($buscar_prod !== '') {
    $like = '%' . $buscar_prod . '%';
    $stmt_list = $conexion->prepare(
        "SELECT p.*, i.cantidad_min, i.ubicacion
         FROM producto p
         LEFT JOIN inventario i ON p.id_producto = i.id_producto
         WHERE p.id_producto LIKE ? OR p.nom_produc LIKE ? OR p.descripcion LIKE ?
         ORDER BY p.id_producto ASC"
    );
    $stmt_list->bind_param("sss", $like, $like, $like);
} else {
    $stmt_list = $conexion->prepare(
        "SELECT p.*, i.cantidad_min, i.ubicacion
         FROM producto p
         LEFT JOIN inventario i ON p.id_producto = i.id_producto
         ORDER BY p.id_producto ASC"
    );
}

$productos = [];
if ($stmt_list && $stmt_list->execute()) {
    $res = $stmt_list->get_result();
    while ($fila = $res->fetch_assoc()) {
        $productos[] = $fila;
    }
    $stmt_list->close();
}

// Mapas rápidos para mostrar el nombre de categoría y proveedor en la tabla
$map_cat = [];
foreach ($lista_categorias as $c) $map_cat[(string)$c['id']] = (string)$c['nombre'];
$map_prov = [];
foreach ($lista_proveedores as $pr) $map_prov[(string)$pr['id']] = (string)$pr['nombre'];
?>

<div class="card p-4 shadow-sm bg-white border border-primary mb-4">
    <div class="d-flex justify-content-between align-items-center mb-1 flex-wrap gap-2">
        <div>
            <h5 class="fw-bold text-dark m-0" id="titulo_form_prod">Registro y Edición de Productos, Utilidad e IVA</h5>
            <small class="text-muted">16% de IVA por defecto (ajustable); selecciona un producto de la tabla inferior para editarlo o completarlo</small>
        </div>
        <span class="badge bg-primary" id="badge_modo_prod">Modo: Nuevo Producto</span>
    </div>

    <?php if ($mensaje_estado !== ''): ?>
        <div class="alert alert-<?php echo htmlspecialchars($tipo_alerta, ENT_QUOTES, 'UTF-8'); ?> py-2 small mt-2 mb-2">
            <?php echo htmlspecialchars($mensaje_estado, ENT_QUOTES, 'UTF-8'); ?>
        </div>
    <?php endif; ?>

    <form method="POST" id="formProductos" class="mt-2">
        <div class="row g-3">
            <!-- Fila 1: Código, Nombre y Descripción -->
            <div class="col-md-3">
                <label for="prod_codigo" class="form-label fw-bold small">Código del Producto: *</label>
                <input type="text" id="prod_codigo" name="prod_codigo" class="form-control text-uppercase" placeholder="Ej. PIN-55" required>
            </div>

            <div class="col-md-4">
                <label for="prod_nombre" class="form-label fw-bold small">Nombre del Producto: *</label>
                <input type="text" id="prod_nombre" name="prod_nombre" class="form-control" placeholder="Ej. Pintura Esmalte Secado Rápido 4L" required>
            </div>

            <div class="col-md-5">
                <label for="prod_descripcion" class="form-label fw-bold small">Descripción:</label>
                <input type="text" id="prod_descripcion" name="prod_descripcion" class="form-control" placeholder="Ej. Galón de esmalte brillante para metal y madera">
            </div>

            <!-- Fila 2: Categoría y Proveedor (Opcionales) -->
            <div class="col-md-6">
                <label for="prod_categoria" class="form-label fw-bold small">Categoría (Opcional):</label>
                <select id="prod_categoria" name="prod_categoria" class="form-select">
                    <option value="">-- Sin categoría / Elegir después --</option>
                    <?php foreach ($lista_categorias as $cat): ?>
                        <option value="<?php echo htmlspecialchars((string)$cat['id'], ENT_QUOTES, 'UTF-8'); ?>">
                            <?php echo htmlspecialchars((string)$cat['nombre'], ENT_QUOTES, 'UTF-8'); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="col-md-6">
                <label for="prod_proveedor" class="form-label fw-bold small">Proveedor (Opcional):</label>
                <select id="prod_proveedor" name="prod_proveedor" class="form-select">
                    <option value="">-- Sin proveedor / Elegir después --</option>
                    <?php foreach ($lista_proveedores as $prov): ?>
                        <option value="<?php echo htmlspecialchars((string)$prov['id'], ENT_QUOTES, 'UTF-8'); ?>">
                            <?php echo htmlspecialchars((string)$prov['nombre'], ENT_QUOTES, 'UTF-8'); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <!-- Fila 3: Costo, Precio Base, IVA -->
            <div class="col-md-3">
                <label for="prod_costo" class="form-label fw-bold small">Costo de Compra ($): *</label>
                <input type="number" step="0.01" min="0" id="prod_costo" name="prod_costo" class="form-control" placeholder="Ej. 180.00" oninput="calcularPrecioUtilidad()" required>
            </div>

            <div class="col-md-3">
                <label for="prod_precio_base" class="form-label fw-bold small">Precio Base ($): *</label>
                <input type="number" step="0.01" min="0" id="prod_precio_base" name="prod_precio_base" class="form-control" placeholder="Ej. 250.00" oninput="calcularPrecioUtilidad()" required>
            </div>

            <div class="col-md-3">
                <label for="prod_aplica_iva" class="form-label fw-bold small">¿Aplica IVA? *</label>
                <select id="prod_aplica_iva" name="prod_aplica_iva" class="form-select" onchange="toggleIvaProducto()">
                    <option value="1" selected>Sí (IVA ajustable)</option>
                    <option value="0">No (0% IVA)</option>
                </select>
            </div>

            <div class="col-md-3">
                <label for="prod_iva" class="form-label fw-bold small">% de IVA:</label>
                <input type="number" step="0.01" min="0" max="100" id="prod_iva" name="prod_iva" class="form-control" value="16" oninput="calcularPrecioUtilidad()">
            </div>

            <!-- Fila 4: Stock, Mínimo, Ubicación -->
            <div class="col-md-4">
                <label for="prod_stock" class="form-label fw-bold small">Stock Actual / Inicial: *</label>
                <input type="number" min="0" id="prod_stock" name="prod_stock" class="form-control" value="10" required>
            </div>

            <div class="col-md-4">
                <label for="prod_stock_min" class="form-label fw-bold small">Stock Mínimo Alerta: *</label>
                <input type="number" min="0" id="prod_stock_min" name="prod_stock_min" class="form-control" value="5" required>
            </div>

            <div class="col-md-4">
                <label for="prod_ubicacion" class="form-label fw-bold small">Ubicación en Almacén: *</label>
                <input type="text" id="prod_ubicacion" name="prod_ubicacion" class="form-control" value="Almacén General" required>
            </div>

            <!-- Cajas informativas de Precio Final y Utilidad -->
            <div class="col-md-6">
                <div class="p-2 px-3 bg-light border rounded d-flex justify-content-between align-items-center">
                    <span class="small text-muted">Precio Final Mostrador (IVA incluido)</span>
                    <strong class="text-success fs-5" id="lbl_precio_final_prod">$0.00</strong>
                </div>
            </div>

            <div class="col-md-6">
                <div class="p-2 px-3 bg-light border rounded d-flex justify-content-between align-items-center">
                    <span class="small text-muted">Utilidad Estimada (Precio Final - Costo)</span>
                    <strong class="text-primary fs-5" id="lbl_utilidad_prod">$0.00</strong>
                </div>
            </div>
        </div>

        <div class="mt-3 d-flex gap-2">
            <button type="submit" name="accion_guardar_producto" value="1" id="btn_submit_prod" class="btn btn-primary fw-bold px-4">Registrar Producto</button>
            <button type="button" class="btn btn-outline-secondary fw-bold px-4" onclick="resetearFormularioProducto()">Limpiar / Nuevo</button>
        </div>
    </form>
</div>

<!-- Tabla Corrediza de Productos -->
<div class="card p-4 shadow-sm bg-white">
    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
        <div>
            <h5 class="fw-bold text-dark m-0">Catálogo de Productos y Precios Finales</h5>
            <small class="text-muted">Total de productos: <strong><?php echo count($productos); ?></strong> (haz clic en <strong>Editar</strong> para completar descripción, categoría o proveedor)</small>
        </div>
        <form method="GET" action="menuinicio.php" class="d-flex gap-2">
    <input type="hidden" name="modulo" value="productos">
    <label for="buscar_prod" class="visually-hidden">Buscar producto</label>
    <input type="text" id="buscar_prod" name="buscar_prod" class="form-control form-control-sm" placeholder="Buscar código, nombre o desc..." value="<?php echo htmlspecialchars($buscar_prod, ENT_QUOTES, 'UTF-8'); ?>">
    <button type="submit" class="btn btn-sm btn-secondary">Filtrar</button>
</form>
    </div>

    <div class="table-responsive" style="max-height: 320px; overflow-y: auto; border: 1px solid #dee2e6; border-radius: 4px;">
        <table class="table table-bordered table-hover align-middle small mb-0">
            <thead class="table-dark sticky-top" style="z-index: 1;">
                <tr>
                    <th>Código</th>
                    <th>Producto</th>
                    <th>Descripción</th>
                    <th>Categoría</th>
                    <th>Proveedor</th>
                    <th>Precio Final</th>
                    <th>Stock</th>
                    <th class="text-center">Acción</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($productos)): ?>
                    <tr><td colspan="8" class="text-center text-muted py-3">No se encontraron productos.</td></tr>
                <?php else: ?>
                    <?php foreach ($productos as $p): ?>
                        <?php
                        $cod  = (string)$p['id_producto'];
                        $nom  = (string)$p['nom_produc'];
                        $desc = (string)($p['descripcion'] ?? '');
                        $cat_id  = (string)($p['id_categoria'] ?? '');
                        $prov_id = (string)($p['id_proveedor'] ?? '');
                        $cat_txt  = ($cat_id !== '' && isset($map_cat[$cat_id])) ? $map_cat[$cat_id] : ($cat_id !== '' ? $cat_id : 'Sin asignar');
                        $prov_txt = ($prov_id !== '' && isset($map_prov[$prov_id])) ? $map_prov[$prov_id] : ($prov_id !== '' ? $prov_id : 'Sin asignar');
                        $prec = (float)($p['precio'] ?? 0);
                        $stk  = (int)($p['stock'] ?? 0);
                        $min  = (int)($p['cantidad_min'] ?? 5);
                        $ubi  = (string)($p['ubicacion'] ?? 'Almacén General');
                        $iva_val = ($col_iva_prod !== null && isset($p[$col_iva_prod])) ? (float)$p[$col_iva_prod] : 16.0;

                        $datos_json = htmlspecialchars(json_encode([
                            'codigo'      => $cod,
                            'nombre'      => $nom,
                            'descripcion' => $desc,
                            'categoria'   => $cat_id,
                            'proveedor'   => $prov_id,
                            'precio'      => $prec,
                            'stock'       => $stk,
                            'minimo'      => $min,
                            'ubicacion'   => $ubi,
                            'iva'         => $iva_val
                        ]), ENT_QUOTES, 'UTF-8');
                        ?>
                        <tr>
                            <td><code class="fw-bold text-primary"><?php echo htmlspecialchars($cod, ENT_QUOTES, 'UTF-8'); ?></code></td>
                            <td class="fw-bold"><?php echo htmlspecialchars($nom, ENT_QUOTES, 'UTF-8'); ?></td>
                            <td class="text-muted"><?php echo $desc !== '' ? htmlspecialchars($desc, ENT_QUOTES, 'UTF-8') : '<em>Sin descripción</em>'; ?></td>
                            <td>
                                <span class="badge <?php echo $cat_id !== '' ? 'bg-info text-dark' : 'bg-light text-muted border'; ?>">
                                    <?php echo htmlspecialchars($cat_txt, ENT_QUOTES, 'UTF-8'); ?>
                                </span>
                            </td>
                            <td>
                                <span class="badge <?php echo $prov_id !== '' ? 'bg-secondary' : 'bg-light text-muted border'; ?>">
                                    <?php echo htmlspecialchars($prov_txt, ENT_QUOTES, 'UTF-8'); ?>
                                </span>
                            </td>
                            <td class="fw-bold text-success">$<?php echo number_format($prec, 2); ?></td>
                            <td><?php echo $stk; ?> unids</td>
                            <td class="text-center">
                                <button type="button" class="btn btn-sm btn-outline-primary py-0 px-2" onclick='cargarProductoParaEditar(<?php echo $datos_json; ?>)'>
                                    Editar
                                </button>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<script>
function toggleIvaProducto() {
    const sel = document.getElementById("prod_aplica_iva");
    const inp = document.getElementById("prod_iva");
    if (sel.value === "1") {
        inp.readOnly = false;
        if (Number.parseFloat(inp.value) <= 0) inp.value = "16";
    } else {
        inp.value = "0";
        inp.readOnly = true;
    }
    calcularPrecioUtilidad();
}

function calcularPrecioUtilidad() {
    const costo = Number.parseFloat(document.getElementById("prod_costo").value) || 0;
    const base  = Number.parseFloat(document.getElementById("prod_precio_base").value) || 0;
    const iva   = Number.parseFloat(document.getElementById("prod_iva").value) || 0;

    const finalConIva = base * (1 + (iva / 100));
    const utilidad    = finalConIva - costo;

    document.getElementById("lbl_precio_final_prod").innerText = "$" + finalConIva.toFixed(2);
    document.getElementById("lbl_utilidad_prod").innerText = "$" + utilidad.toFixed(2);
}

function cargarProductoParaEditar(prod) {
    document.getElementById("prod_codigo").value = prod.codigo;
    document.getElementById("prod_codigo").readOnly = true;
    document.getElementById("prod_nombre").value = prod.nombre;
    document.getElementById("prod_descripcion").value = prod.descripcion || "";
    document.getElementById("prod_categoria").value = prod.categoria || "";
    document.getElementById("prod_proveedor").value = prod.proveedor || "";

    const ivaNum = Number.parseFloat(prod.iva) || 0;
    document.getElementById("prod_aplica_iva").value = ivaNum > 0 ? "1" : "0";
    document.getElementById("prod_iva").value = ivaNum;
    document.getElementById("prod_iva").readOnly = (ivaNum <= 0);

    // Calcular precio base aproximado a partir del precio final guardado
    const precioFinal = Number.parseFloat(prod.precio) || 0;
    const precioBase = ivaNum > 0 ? (precioFinal / (1 + (ivaNum / 100))) : precioFinal;
    document.getElementById("prod_precio_base").value = precioBase.toFixed(2);
    document.getElementById("prod_costo").value = "0.00";

    document.getElementById("prod_stock").value = prod.stock;
    document.getElementById("prod_stock_min").value = prod.minimo;
    document.getElementById("prod_ubicacion").value = prod.ubicacion || "Almacén General";

    document.getElementById("badge_modo_prod").className = "badge bg-warning text-dark";
    document.getElementById("badge_modo_prod").innerText = "Editando: " + prod.codigo;
    document.getElementById("btn_submit_prod").className = "btn btn-warning fw-bold px-4";
    document.getElementById("btn_submit_prod").innerText = "Guardar Cambios";

    calcularPrecioUtilidad();
    window.scrollTo({ top: 0, behavior: "smooth" });
}

function resetearFormularioProducto() {
    document.getElementById("formProductos").reset();
    document.getElementById("prod_codigo").readOnly = false;
    document.getElementById("prod_iva").readOnly = false;
    document.getElementById("prod_iva").value = "16";
    document.getElementById("badge_modo_prod").className = "badge bg-primary";
    document.getElementById("badge_modo_prod").innerText = "Modo: Nuevo Producto";
    document.getElementById("btn_submit_prod").className = "btn btn-primary fw-bold px-4";
    document.getElementById("btn_submit_prod").innerText = "Registrar Producto";
    calcularPrecioUtilidad();
}
</script>
