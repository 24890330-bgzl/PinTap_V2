<?php
$rol_actual = isset($_SESSION['rol']) ? $_SESSION['rol'] : 'Vendedor';
$modulo_actual = $modulo ?? 'inicio';
$rol_seguro_js = htmlspecialchars($rol_actual, ENT_QUOTES, 'UTF-8');
?>
<div class="sidebar shadow-sm">
    <h6 class="fw-bold text-uppercase text-muted px-2 mb-3 small">Navegación</h6>
    <div class="nav flex-column">
        <a href="menuinicio.php?modulo=inicio" class="nav-link <?php echo ($modulo_actual == 'inicio') ? 'active' : ''; ?>">Inicio</a>
        <a href="menuinicio.php?modulo=ventas" class="nav-link <?php echo ($modulo_actual == 'ventas') ? 'active' : ''; ?>">Iniciar Ventas</a>

        <?php if ($rol_actual == 'Vendedor'): ?>
            <!-- El Vendedor estándar tiene restringidos estos módulos -->
            <a href="#" class="nav-link" onclick="alertaPermisos('Pedidos WhatsApp'); return false;">Pedidos WhatsApp</a>
            <a href="#" class="nav-link" onclick="alertaPermisos('Inventario'); return false;">Inventario</a>
            <a href="#" class="nav-link" onclick="alertaPermisos('Productos'); return false;">Productos</a>
            <a href="#" class="nav-link" onclick="alertaPermisos('Historial de Ventas'); return false;">Historial de Ventas</a>
            <a href="#" class="nav-link" onclick="alertaPermisos('Reportes Contabilidad'); return false;">Reportes Contabilidad</a>
            <a href="#" class="nav-link" onclick="alertaPermisos('Configuración'); return false;">Configuración</a>

        <?php elseif ($rol_actual == 'Vendedor Pro'): ?>
            <!-- El Vendedor Pro puede ver WhatsApp, Inventario, Productos e Historial -->
            <a href="menuinicio.php?modulo=whatsapp" class="nav-link <?php echo ($modulo_actual == 'whatsapp') ? 'active' : ''; ?>">Pedidos WhatsApp</a>
            <a href="menuinicio.php?modulo=inventario" class="nav-link <?php echo ($modulo_actual == 'inventario') ? 'active' : ''; ?>">Inventario</a>
            <a href="menuinicio.php?modulo=productos" class="nav-link <?php echo ($modulo_actual == 'productos') ? 'active' : ''; ?>">Productos</a>
            <a href="menuinicio.php?modulo=historial" class="nav-link <?php echo ($modulo_actual == 'historial') ? 'active' : ''; ?>">Historial de Ventas</a>
            <a href="#" class="nav-link" onclick="alertaPermisos('Reportes Contabilidad'); return false;">Reportes Contabilidad</a>
            <a href="#" class="nav-link" onclick="alertaPermisos('Configuración'); return false;">Configuración</a>

        <?php elseif ($rol_actual == 'Contabilidad'): ?>
            <!-- Contabilidad ve historial y reportes, pero no ventas, inventario ni productos -->
            <a href="#" class="nav-link" onclick="alertaPermisos('Pedidos WhatsApp'); return false;">Pedidos WhatsApp</a>
            <a href="#" class="nav-link" onclick="alertaPermisos('Inventario'); return false;">Inventario</a>
            <a href="#" class="nav-link" onclick="alertaPermisos('Productos'); return false;">Productos</a>
            <a href="menuinicio.php?modulo=historial" class="nav-link <?php echo ($modulo_actual == 'historial') ? 'active' : ''; ?>">Historial de Ventas</a>
            <a href="menuinicio.php?modulo=reportes" class="nav-link <?php echo ($modulo_actual == 'reportes') ? 'active' : ''; ?>">Reportes Contabilidad</a>
            <a href="#" class="nav-link" onclick="alertaPermisos('Configuración'); return false;">Configuración</a>

        <?php else: ?>
            <!-- Administrador u otro rol con acceso total -->
            <a href="menuinicio.php?modulo=whatsapp" class="nav-link <?php echo ($modulo_actual == 'whatsapp') ? 'active' : ''; ?>">Pedidos WhatsApp</a>
            <a href="menuinicio.php?modulo=inventario" class="nav-link <?php echo ($modulo_actual == 'inventario') ? 'active' : ''; ?>">Inventario</a>
            <a href="menuinicio.php?modulo=productos" class="nav-link <?php echo ($modulo_actual == 'productos') ? 'active' : ''; ?>">Productos</a>
            <a href="menuinicio.php?modulo=historial" class="nav-link <?php echo ($modulo_actual == 'historial') ? 'active' : ''; ?>">Historial de Ventas</a>
            <a href="menuinicio.php?modulo=reportes" class="nav-link <?php echo ($modulo_actual == 'reportes') ? 'active' : ''; ?>">Reportes Contabilidad</a>
            <a href="menuinicio.php?modulo=configuracion" class="nav-link <?php echo ($modulo_actual == 'configuracion') ? 'active' : ''; ?>">Configuración</a>
        <?php endif; ?>

        <a href="../login.php" class="nav-link text-danger mt-4">Cerrar Sesión</a>
    </div>
</div>

<script>
function alertaPermisos(moduloNombre) {
    alert("Usuario con rol: <?php echo $rol_seguro_js; ?>\nRequiere permisos superiores para acceder a: " + moduloNombre);
}
</script>