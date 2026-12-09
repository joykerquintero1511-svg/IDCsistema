    <?php
    session_start();
    require_once('../conexion.php');

    // 1. Recibimos el filtro si existe
    $filtro_nivel = isset($_GET['filtro_nivel']) ? $_GET['filtro_nivel'] : '';

    // Obtener todos los niveles para el filtro.
    $sql_niveles = "SELECT * FROM niveles ORDER BY id_nivel ASC";
    $q_niveles_filtro = mysqli_query($conexion, $sql_niveles);

    // Preparar el selector del nivel siguiente.
    $q_niveles_promocion = false;

    // Buscar el nivel inmediatamente siguiente al seleccionado.
    if (!empty($filtro_nivel)) {

        $id_nivel_actual = intval($filtro_nivel);

        // Obtener el siguiente nivel según el orden académico registrado.
        $sql_siguiente = "SELECT id_nivel, nivel_academico
                        FROM niveles
                        WHERE id_nivel > '$id_nivel_actual'
                        ORDER BY id_nivel ASC
                        LIMIT 1";

        $q_niveles_promocion = mysqli_query($conexion, $sql_siguiente);
    }

    // 3. Solo consultamos si se seleccionó un nivel en el filtro
    $q_estudiantes = false;
    if (!empty($filtro_nivel)) {
        $filtro_seguro = mysqli_real_escape_string($conexion, $filtro_nivel);
        $sql_estudiantes = "SELECT e.id_estudiante, e.id_nivel, p.nombre, p.apellido, p.cedula, n.nivel_academico as nivel_actual
                            FROM estudiantes e
                            INNER JOIN personas p ON e.id_persona = p.id_persona
                            INNER JOIN niveles n ON e.id_nivel = n.id_nivel
                            WHERE e.id_nivel = '$filtro_seguro'
                            ORDER BY p.nombre ASC";
        $q_estudiantes = mysqli_query($conexion, $sql_estudiantes);
        // Guardar únicamente los estudiantes que pueden promoverse.
        $estudiantes_aprobados = array();

        if ($q_estudiantes) {

            while ($estudiante = mysqli_fetch_assoc($q_estudiantes)) {

                $id_estudiante = intval($estudiante['id_estudiante']);
                $id_nivel = intval($estudiante['id_nivel']);

                // Buscar la última inscripción confirmada en este nivel.
                $sql_inscripcion = "SELECT id_periodo
                                FROM inscripciones
                                WHERE id_estudiante = '$id_estudiante'
                                AND id_nivel = '$id_nivel'
                                AND estatus_presencial = 'asistido'
                                ORDER BY id_periodo DESC, id_inscripcion DESC
                                LIMIT 1";

                $resultado_inscripcion = mysqli_query($conexion, $sql_inscripcion);

                if (!$resultado_inscripcion || mysqli_num_rows($resultado_inscripcion) == 0) {
                    continue;
                }

                $inscripcion = mysqli_fetch_assoc($resultado_inscripcion);
                $id_periodo = intval($inscripcion['id_periodo']);

                // Consultar las notas finales del período correspondiente.
                $sql_notas = "SELECT nota_final
                        FROM calificaciones
                        WHERE id_estudiante = '$id_estudiante'
                        AND id_nivel = '$id_nivel'
                        AND id_periodo = '$id_periodo'";

                $resultado_notas = mysqli_query($conexion, $sql_notas);

                if (!$resultado_notas || mysqli_num_rows($resultado_notas) == 0) {
                    continue;
                }

                $aprobado = true;

                // Comprobar que todas las notas finales registradas estén aprobadas.
                while ($nota = mysqli_fetch_assoc($resultado_notas)) {

                    if ($nota['nota_final'] === null || floatval($nota['nota_final']) < 14) {
                        $aprobado = false;
                        break;
                    }
                }

                // Agregar a la lista solamente a los aprobados.
                if ($aprobado) {
                    $estudiantes_aprobados[] = $estudiante;
                }
            }
        }
    }
    ?>
    <!DOCTYPE html>
    <html lang="es">

    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Promover Estudiantes - EFB</title>
        <link rel="icon" type="image/png" href="/IDCsistema/images/EFB.png">
        <link rel="stylesheet" href="/IDCsistema/css/mystyle.css">
        <link rel="stylesheet" href="/IDCsistema/css/movil.css">
    </head>

    <body>



        <!-- Contenedor Principal (Aplica el margen correcto) -->
        <main class="main-content-reporte">

            <div style="margin-bottom: 2rem; background-color: transparent; padding: 15px; border-radius: 8px; text-align: left;">

                <a href="estudiantes/listar.php" style="display: inline-block;
                background: #1d1d1d74;
                color: #2563eb;
                padding: 8px 15px;
                text-decoration: none;
                border-radius: 6px;
                font-weight: bold;
                font-size: 14px;
                border: 1px solid #cbd5e1;
                transition: 0.3s;
                margin-bottom: 20px;"> Volver</a>

                <img src="../images/EFB.png" alt="Logo Escuela de Formación Bíblica" style="
                width: 100px; margin-bottom: 15px; align-items: center; display: block; margin-left: auto; margin-right: auto;">
                <h1 style=" color: #fff bold; text-align: center; ">Promoción de Estudiantes</h1>
                <p style="text-align: center;">Seleccione los Estudiantes que aprobaron y promuevalos al nivel correspondiente</p>
            </div>

            <!-- SECCIÓN 1: FILTRO DE BÚSQUEDA -->
            <div class="promocion-card">
                <form method="GET" action="">
                    <label>🔍 Filtrar lista por nivel actual </label>
                    <select name="filtro_nivel" onchange="this.form.submit()" class="promocion-select" required>
                        <option value="">-- Selecciona el nivel actual a promover --</option>
                        <?php
                        // Mostrar todos los niveles disponibles para filtrar estudiantes.
                        while ($nivel = mysqli_fetch_assoc($q_niveles_filtro)):
                        ?>
                            <option value="<?php echo $nivel['id_nivel']; ?>"
                                <?php if ($filtro_nivel == $nivel['id_nivel']) echo 'selected'; ?>>
                                <?php echo htmlspecialchars($nivel['nivel_academico']); ?>
                            </option>
                        <?php endwhile; ?>
                    </select>
                </form>
            </div>

            <!-- SECCIÓN 2: FORMULARIO DE PROMOCIÓN -->
            <form action="procesar_promocion.php" method="POST" id="form-promocion">

                <div class="promocion-card">
                    <label>¿A qué nivel van a ser promovidos los seleccionados?</label>
                    <!-- Seleccionar el nivel al que serán promovidos -->
                    <select name="id_nivel_nuevo" required class="promocion-select">

                        <!-- Opción inicial del selector -->
                        <option value="" disabled selected>
                            Selecciona el nuevo nivel...
                        </option>

                        <!-- Mostrar únicamente el siguiente nivel -->
                        <?php if ($q_niveles_promocion): ?>

                            <?php while ($nivel = mysqli_fetch_assoc($q_niveles_promocion)): ?>

                                <option value="<?php echo $nivel['id_nivel']; ?>">
                                    <?php echo htmlspecialchars($nivel['nivel_academico']); ?>
                                </option>

                            <?php endwhile; ?>

                        <?php endif; ?>

                    </select>
                </div>

                <div class="promocion-table-wrapper">
                    <table class="promocion-table">
                        <thead>
                            <tr>
                                <th style="text-align: center; width: 110px;">
                                    <label style="cursor: pointer; font-size: 0.85rem; display: inline-flex; align-items: center; gap: 4px;">
                                        <input type="checkbox" id="check-todos" checked class="checkbox-custom">
                                        <span>Todos</span>
                                    </label>
                                </th>
                                <th>Cédula</th>
                                <th>Estudiante</th>
                                <th>Nivel Actual</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($filtro_nivel)): ?>
                                <tr>
                                    <td colspan="4" style="padding: 2.5rem; text-align: center; color: rgba(255,255,255,0.6); font-size: 1rem;">
                                        📌 <strong>Por favor, selecciona un nivel actual en el filtro superior</strong> para visualizar y promover a sus estudiantes.
                                    </td>
                                </tr>
                            <?php elseif (!empty($estudiantes_aprobados)): ?>
                                <?php foreach ($estudiantes_aprobados as $est): ?>
                                    <tr>
                                        <td style="text-align: center;">
                                            <input type="checkbox" name="estudiantes[]" value="<?php echo $est['id_estudiante']; ?>" class="checkbox-custom check-estudiante" checked>
                                        </td>
                                        <td><?php echo htmlspecialchars($est['cedula']); ?></td>
                                        <td><?php echo htmlspecialchars(ucwords(strtolower($est['nombre'] . " " . $est['apellido']))); ?></td>
                                        <td><?php echo htmlspecialchars($est['nivel_actual']); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="4" style="padding: 2rem; text-align: center; color: rgba(255,255,255,0.5);">
                                        No hay estudiantes aprobados disponibles para promover en este nivel.
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>

                <div style="margin: 10px;">
                    <button type="submit" style="display: inline-block;
                background: #2dc122e2;
                color: #ffffff;
                padding: 20px 30px;
                text-decoration: none;
                border-radius: 6px;
                font-weight: bold;
                font-size: 17px;
                font-family:sans-serif;
                border: 1px solid #cbd5e1;
                transition: 0.3s;
                margin-bottom: 20px;">
                        Promover Estudiantes Seleccionados
                    </button>
                </div>
            </form>

        </main>

        <!-- SCRIPT DE SELECCIÓN MASIVA (TODOS / DESSELECCIONAR) -->
        <script>
            document.addEventListener('DOMContentLoaded', function() {
                const checkTodos = document.getElementById('check-todos');
                const checksEstudiantes = document.querySelectorAll('.check-estudiante');
                const formPromocion = document.getElementById('form-promocion');

                if (checkTodos && checksEstudiantes.length > 0) {
                    // Evento para marcar/desmarcar todos desde el checkbox principal
                    checkTodos.addEventListener('change', function() {
                        checksEstudiantes.forEach(chk => {
                            chk.checked = this.checked;
                        });
                    });

                    // Si se desmarca individualmente a un estudiante, se desmarca el checkbox "Todos"
                    checksEstudiantes.forEach(chk => {
                        chk.addEventListener('change', function() {
                            const todosMarcados = Array.from(checksEstudiantes).every(c => c.checked);
                            checkTodos.checked = todosMarcados;
                        });
                    });
                }

                // Validación para evitar enviar el formulario sin seleccionar al menos a un estudiante
                if (formPromocion) {
                    formPromocion.addEventListener('submit', function(e) {
                        const seleccionados = document.querySelectorAll('.check-estudiante:checked');
                        if (seleccionados.length === 0) {
                            e.preventDefault();
                            alert('⚠️ Debes seleccionar al menos un estudiante para promover.');
                        }
                    });
                }
            });
        </script>
    </body>

    </html>