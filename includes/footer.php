<?php
// includes/footer.php
// Pie de página común y script mínimo para menú hamburguesa en PSM Móvil (< 768px).
?>
</main>
<footer class="pie-pagina">
    <div class="contenedor pie-contenido">
        <p><strong>MokaHome</strong> · Cafetería artesanal &amp; servicio a domicilio</p>
        <p class="pie-sub">Desarrollado con enfoque MDE/MDD/MDA por DevSystems</p>
    </div>
</footer>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const btn = document.getElementById('btnMenuMovil');
    const nav = document.getElementById('menuNavegacion');
    if (btn && nav) {
        btn.addEventListener('click', function () {
            const abierto = nav.classList.toggle('abierto');
            btn.setAttribute('aria-expanded', abierto ? 'true' : 'false');
        });
    }
});
</script>
</body>
</html>