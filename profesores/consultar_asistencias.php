    <?php
    require_once '../session-start.php';
    require_once '../conexion.php';

    // Permitir únicamente profesores y administradores.
    if (
        !isset($_SESSION['rol']) ||
        ($_SESSION['rol'] !== 'profesor' && $_SESSION['rol'] !== 'admin')
    ) {
        header("Location: ../login.php");
        exit();
    }

    // Obtener el período académico activo.
    $sql_periodo = "SELECT id_periodo, nombre_periodo
                    FROM periodos_academicos
                    WHERE estado = 1
                    LIMIT 1";

    $resultado_periodo = mysqli_query($conexion, $sql_periodo);

    if (!$resultado_periodo || mysqli_num_rows($resultado_periodo) == 0) {
        die("No existe un período académico activo.");
    }

    $periodo = mysqli_fetch_assoc($resultado_periodo);
    $id_periodo = intval($periodo['id_periodo']);

    // Obtener el nivel seleccionado.

    $id_nivel = isset($_GET['nivel']) ? intval($_GET['nivel']) : 0;

    // Si el administrador entra sin seleccionar un nivel,
    // mostrar automáticamente el primero disponible.
    if ($id_nivel <= 0 && $_SESSION['rol'] === 'admin') {
        $sql_primer_nivel = "SELECT id_nivel
                         FROM niveles
                         ORDER BY id_nivel ASC
                         LIMIT 1";

        $resultado_primer_nivel = mysqli_query($conexion, $sql_primer_nivel);

        if (
            $resultado_primer_nivel &&
            mysqli_num_rows($resultado_primer_nivel) > 0
        ) {

            $primer_nivel = mysqli_fetch_assoc($resultado_primer_nivel);
            $id_nivel = (int) $primer_nivel['id_nivel'];
        }
    }

    // Obtener la fecha seleccionada.
    $fecha = isset($_GET['fecha']) ? trim($_GET['fecha']) : '';

    if ($fecha !== '') {
        $fecha_valida = DateTime::createFromFormat('!Y-m-d', $fecha);

        if (!$fecha_valida || $fecha_valida->format('Y-m-d') !== $fecha) {
            die("La fecha seleccionada no es válida.");
        }
    }

    if ($id_nivel <= 0) {
        die("Debe seleccionar un nivel académico.");
    }
    // Obtener los niveles disponibles según el rol.
    if ($_SESSION['rol'] === 'admin') {
        $sql_niveles = "SELECT id_nivel, nivel_academico
                    FROM niveles
                    ORDER BY id_nivel ASC";
    } else {
        $id_usuario = intval($_SESSION['id_usuario']);

        $sql_niveles = "SELECT DISTINCT niveles.id_nivel, niveles.nivel_academico
                    FROM niveles
                    INNER JOIN profesor_nivel
                        ON niveles.id_nivel = profesor_nivel.id_nivel
                    INNER JOIN profesores
                        ON profesor_nivel.id_profesor = profesores.id_profesor
                    WHERE profesores.id_usuario = '$id_usuario'
                    AND profesor_nivel.id_periodo = '$id_periodo'
                    ORDER BY niveles.id_nivel ASC";
    }

    $resultado_niveles = mysqli_query($conexion, $sql_niveles);

    if (!$resultado_niveles) {
        die("Error al consultar los niveles disponibles.");
    }

    // Verificar que el nivel exista.
    $sql_nivel = "SELECT nivel_academico
                FROM niveles
                WHERE id_nivel = '$id_nivel'
                LIMIT 1";

    $resultado_nivel = mysqli_query($conexion, $sql_nivel);

    if (!$resultado_nivel || mysqli_num_rows($resultado_nivel) == 0) {
        die("El nivel seleccionado no existe.");
    }

    $nivel = mysqli_fetch_assoc($resultado_nivel);

    // Verificar los permisos del profesor.
    if ($_SESSION['rol'] === 'profesor') {

        $id_usuario = intval($_SESSION['id_usuario']);

        $sql_permiso = "SELECT profesor_nivel.id_nivel
                        FROM profesor_nivel
                        INNER JOIN profesores
                            ON profesor_nivel.id_profesor = profesores.id_profesor
                        WHERE profesores.id_usuario = '$id_usuario'
                        AND profesor_nivel.id_nivel = '$id_nivel'
                        AND profesor_nivel.id_periodo = '$id_periodo'
                        LIMIT 1";

        $resultado_permiso = mysqli_query($conexion, $sql_permiso);

        if (!$resultado_permiso || mysqli_num_rows($resultado_permiso) == 0) {
            die("No tienes permiso para consultar este nivel.");
        }
    }

    // Consultar las asistencias guardadas para los estudiantes
    // Filtro opcional por nombre, apellido o cédula.
    $buscar_estudiante = trim($_GET['estudiante'] ?? '');
    $buscar_estudiante_sql = mysqli_real_escape_string($conexion, $buscar_estudiante);

    $filtro_estudiante = '';

    if ($buscar_estudiante !== '') {
        $filtro_estudiante = " AND (
        personas.nombre LIKE '%$buscar_estudiante_sql%'
        OR personas.apellido LIKE '%$buscar_estudiante_sql%'
        OR personas.cedula LIKE '%$buscar_estudiante_sql%'
    )";
    }

    $filtro_fecha = '';

    if ($fecha !== '') {
        $filtro_fecha = " AND asistencia.fecha = '$fecha'";
    }
    // inscritos en el nivel y período seleccionados.
    $sql_asistencias = "SELECT
                        personas.nombre,
                        personas.apellido,
                        personas.cedula,
                        asistencia.fecha,
                        asistencia.estado,
                        asistencia.observaciones
                        FROM asistencia
                        INNER JOIN estudiantes
                            ON asistencia.id_estudiante = estudiantes.id_estudiante
                        INNER JOIN personas
                            ON estudiantes.id_persona = personas.id_persona
                        WHERE asistencia.id_nivel = '$id_nivel'
                       AND asistencia.id_periodo = '$id_periodo'
                       $filtro_fecha
                       $filtro_estudiante
                       ORDER BY asistencia.fecha DESC, personas.apellido, personas.nombre";

    $resultado_asistencias = mysqli_query($conexion, $sql_asistencias);

    if (!$resultado_asistencias) {
        die("Error al consultar las asistencias.");
    }
    ?>

    <!DOCTYPE html>
    <html lang="es">

    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Consultar Asistencias - EFB</title>

        <style>
            body {
                background: #0b1423;
                color: white;
                font-family: Arial, sans-serif;
                margin: 0;
                padding: 30px 15px;
            }

            .contenedor {
                max-width: 950px;
                margin: auto;
                background: #17263a;
                padding: 25px;
                border-radius: 12px;
            }

            h2 {
                color: #ffffff;
                text-align: center;
            }

            .datos {
                color: #cbd5e1;
                line-height: 1.8;
            }

            input,
            button {
                padding: 12px;
                border-radius: 6px;
                border: none;
            }

            button {
                background: #008cff;
                color: white;
                cursor: pointer;
                font-weight: bold;
            }

            table {
                width: 100%;
                border-collapse: collapse;
                margin-top: 25px;
            }

            th,
            td {
                padding: 12px;
                border-bottom: 1px solid #334155;
                text-align: left;
            }

            th {
                background: #243b53;
            }

            .tabla {
                overflow-x: auto;
            }

            a {
                color: #60a5fa;
                text-decoration: none;
            }
        </style>
    </head>

    <body>
        <div class="contenedor">

            <h2>Consulta de Asistencias</h2>

            <div class="datos">
                <strong>Período:</strong>
                <?php echo htmlspecialchars($periodo['nombre_periodo']); ?>
                <br>

                <strong>Nivel:</strong>
                <?php echo htmlspecialchars($nivel['nivel_academico']); ?>
            </div>

            <!-- Seleccionar los filtros de asistencia. -->
            <form method="GET"
                style="margin-top:20px; display:flex; flex-wrap:wrap;
             align-items:flex-end; gap:10px;">

                <!-- Nivel académico -->
                <div style="display:flex; flex-direction:column; gap:6px; flex:1 1 190px; min-width:0;">
                    <label for="nivel" style="font-size:12px;">Nivel académico</label>

                    <select name="nivel" id="nivel" required
                        style="width:100%; padding:9px; border-radius:6px; box-sizing:border-box;">

                        <?php while ($opcion = mysqli_fetch_assoc($resultado_niveles)) { ?>
                            <option value="<?php echo $opcion['id_nivel']; ?>"
                                <?php if ($opcion['id_nivel'] == $id_nivel) echo 'selected'; ?>>
                                <?php echo htmlspecialchars($opcion['nivel_academico']); ?>
                            </option>
                        <?php } ?>

                    </select>
                </div>

                <!-- Fecha -->
                <div style="display:flex; flex-direction:column; gap:6px; flex:0 1 145px; min-width:0;">
                    <label for="fecha" style="font-size:12px;">Fecha de asistencia</label>

                    <input type="date" id="fecha" name="fecha"
                        value="<?php echo htmlspecialchars($fecha); ?>"
                        style="width:100%; padding:9px; box-sizing:border-box;">
                </div>

                <!-- Buscar estudiante -->
                <div style="display:flex; flex-direction:column; gap:6px; flex:1 1 175px; min-width:0;">
                    <label for="estudiante" style="font-size:12px;">Buscar estudiante</label>

                    <input type="text" id="estudiante" name="estudiante"
                        placeholder="Nombre, apellido o cédula"
                        value="<?php echo htmlspecialchars($buscar_estudiante); ?>"
                        style="width:100%; padding:9px; box-sizing:border-box;">
                </div>

                <!-- Consultar -->
                <button type="submit"
                    style="padding:9px 14px; font-size:12px; white-space:nowrap;">
                    Consultar
                </button>

            </form>

            <!-- Descargar PDF -->
            <div style="text-align:right; margin-top:12px;">
                <a href="pdf_asistencias.php?nivel=<?php echo $id_nivel; ?>&fecha=<?php echo urlencode($fecha); ?>&estudiante=<?php echo urlencode($buscar_estudiante); ?>"
                    target="_blank"
                    style="display:inline-block; padding:8px 12px;
              background:#008cff; color:white; border-radius:6px;
              font-size:12px; font-weight:bold; text-decoration:none;">
                    Descargar PDF
                </a>
            </div>
            <div class="tabla">
                <table>
                    <thead>
                        <tr>
                            <th>Estudiante</th>
                            <th>Cédula</th>
                            <th>Fecha</th>
                            <th>Estado</th>
                            <th>Observación</th>
                        </tr>
                    </thead>

                    <tbody>
                        <?php if (mysqli_num_rows($resultado_asistencias) > 0) { ?>

                            <?php while ($fila = mysqli_fetch_assoc($resultado_asistencias)) { ?>
                                <tr>
                                    <td><?php
                                        echo htmlspecialchars(
                                            mb_convert_case(
                                                mb_strtolower($fila['apellido'] . ', ' . $fila['nombre'], 'UTF-8'),
                                                MB_CASE_TITLE,
                                                'UTF-8'
                                            )
                                        );
                                        ?></td>

                                    <td>
                                        <?php echo htmlspecialchars($fila['cedula']); ?>
                                    </td>

                                    <td><?php echo date('d/m/Y', strtotime($fila['fecha'])); ?></td>

                                    <td>
                                        <?php echo htmlspecialchars($fila['estado']); ?>
                                    </td>

                                    <td>
                                        <?php
                                        // Mostrar la observación con la primera letra en mayúscula.
                                        $observacion = trim($fila['observaciones'] ?? '');

                                        if ($observacion != '') {
                                            $observacion = mb_strtoupper(mb_substr($observacion, 0, 1, 'UTF-8'), 'UTF-8')
                                                . mb_substr($observacion, 1, null, 'UTF-8');
                                        }

                                        echo htmlspecialchars($observacion);
                                        ?>
                                    </td>
                                </tr>
                            <?php } ?>

                        <?php } else { ?>
                            <tr>
                                <td colspan="5" style="text-align:center;">
                                    No hay asistencias registradas para los filtros seleccionados.
                                </td>
                            </tr>
                        <?php } ?>
                    </tbody>
                </table>
            </div>

            <p style="margin-top:25px;">
                <?php if ($_SESSION['rol'] === 'admin') { ?>
                    <a href="../admin/estudiantes/listar.php">
                        ← Volver a Gestión de Estudiantes
                    </a>
                <?php } else { ?>
                    <a href="registrar_asistencias.php?nivel=<?php echo $id_nivel; ?>">
                        ← Volver al Control de Asistencias
                    </a>
                <?php } ?>
            </p>

        </div>
    </body>

    </html>