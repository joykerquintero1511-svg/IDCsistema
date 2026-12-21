
    <?php
    require_once '../session-start.php';
    require_once '../conexion.php';
    require_once '../vendor/autoload.php';

    use Dompdf\Dompdf;
    use Dompdf\Options;

    // Permitir únicamente profesores y administradores.
    if (
        !isset($_SESSION['rol']) ||
        !in_array($_SESSION['rol'], ['profesor', 'admin'], true)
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
    $id_periodo = (int) $periodo['id_periodo'];

    // Recibir los filtros de la consulta.
    $id_nivel = isset($_GET['nivel']) ? (int) $_GET['nivel'] : 0;
    $fecha = trim($_GET['fecha'] ?? '');
    $buscar_estudiante = trim($_GET['estudiante'] ?? '');

    if ($id_nivel <= 0) {
        die("Debe seleccionar un nivel académico.");
    }

    // Validar la fecha cuando se haya seleccionado.
    if ($fecha !== '') {
        $fecha_valida = DateTime::createFromFormat('!Y-m-d', $fecha);

        if (!$fecha_valida || $fecha_valida->format('Y-m-d') !== $fecha) {
            die("La fecha seleccionada no es válida.");
        }
    }

    // Obtener el nombre del nivel.
    $stmt_nivel = mysqli_prepare(
        $conexion,
        "SELECT nivel_academico
        FROM niveles
        WHERE id_nivel = ?
        LIMIT 1"
    );

    mysqli_stmt_bind_param($stmt_nivel, "i", $id_nivel);
    mysqli_stmt_execute($stmt_nivel);

    $resultado_nivel = mysqli_stmt_get_result($stmt_nivel);
    $nivel = mysqli_fetch_assoc($resultado_nivel);

    mysqli_stmt_close($stmt_nivel);

    if (!$nivel) {
        die("El nivel seleccionado no existe.");
    }

    // Verificar los permisos del profesor.
    if ($_SESSION['rol'] === 'profesor') {
        $id_usuario = (int) $_SESSION['id_usuario'];

        $sql_permiso = "SELECT pn.id_nivel
                        FROM profesor_nivel pn
                        INNER JOIN profesores p
                            ON pn.id_profesor = p.id_profesor
                        WHERE p.id_usuario = ?
                        AND pn.id_nivel = ?
                        AND pn.id_periodo = ?
                        LIMIT 1";

        $stmt_permiso = mysqli_prepare($conexion, $sql_permiso);

        mysqli_stmt_bind_param(
            $stmt_permiso,
            "iii",
            $id_usuario,
            $id_nivel,
            $id_periodo
        );

        mysqli_stmt_execute($stmt_permiso);
        mysqli_stmt_store_result($stmt_permiso);

        $tiene_permiso = mysqli_stmt_num_rows($stmt_permiso) > 0;

        mysqli_stmt_close($stmt_permiso);

        if (!$tiene_permiso) {
            die("No tienes permiso para exportar las asistencias de este nivel.");
        }
    }

    // Consultar las asistencias del nivel y período.
    $sql_asistencias = "SELECT
                            pe.nombre,
                            pe.apellido,
                            pe.cedula,
                            a.fecha,
                            a.estado,
                            a.observaciones
                        FROM asistencia a
                        INNER JOIN estudiantes e
                            ON a.id_estudiante = e.id_estudiante
                        INNER JOIN personas pe
                            ON e.id_persona = pe.id_persona
                        WHERE a.id_nivel = ?
                        AND a.id_periodo = ?";

    $tipos = "ii";
    $parametros = [$id_nivel, $id_periodo];

    // Filtro opcional por fecha.
    if ($fecha !== '') {
        $sql_asistencias .= " AND a.fecha = ?";
        $tipos .= "s";
        $parametros[] = $fecha;
    }

    // Filtro opcional por estudiante.
    if ($buscar_estudiante !== '') {
        $sql_asistencias .= " AND (
            pe.nombre LIKE ?
            OR pe.apellido LIKE ?
            OR pe.cedula LIKE ?
        )";

        $busqueda = '%' . $buscar_estudiante . '%';

        $tipos .= "sss";
        $parametros[] = $busqueda;
        $parametros[] = $busqueda;
        $parametros[] = $busqueda;
    }

    $sql_asistencias .= "
        ORDER BY a.fecha DESC, pe.apellido, pe.nombre
    ";

    $stmt_asistencias = mysqli_prepare($conexion, $sql_asistencias);

    if (!$stmt_asistencias) {
        die("Error al preparar el reporte de asistencias.");
    }

    mysqli_stmt_bind_param(
        $stmt_asistencias,
        $tipos,
        ...$parametros
    );

    mysqli_stmt_execute($stmt_asistencias);

    $resultado_asistencias = mysqli_stmt_get_result($stmt_asistencias);

    if (!$resultado_asistencias) {
        die("Error al consultar las asistencias.");
    }

    // Escapar texto para HTML.
    function texto_pdf($valor)
    {
        return htmlspecialchars(
            (string) $valor,
            ENT_QUOTES,
            'UTF-8'
        );
    }

    // Mostrar nombres y apellidos con mayúsculas iniciales.
    function nombre_pdf($valor)
    {
        return mb_convert_case(
            mb_strtolower((string) $valor, 'UTF-8'),
            MB_CASE_TITLE,
            'UTF-8'
        );
    }

    // Mostrar la primera letra de las observaciones en mayúscula.
    function observacion_pdf($valor)
    {
        $texto = trim((string) $valor);

        if ($texto === '') {
            return '—';
        }

        return mb_strtoupper(
            mb_substr($texto, 0, 1, 'UTF-8'),
            'UTF-8'
        ) . mb_substr($texto, 1, null, 'UTF-8');
    }

    // Logo institucional del encabezado.
    $ruta_logo = realpath('../certificados/images/marca_agua_logo.png');

    $logo_base64 = '';

    if ($ruta_logo !== false) {
        $tipo_logo = pathinfo($ruta_logo, PATHINFO_EXTENSION);
        $datos_logo = file_get_contents($ruta_logo);

        $logo_base64 = 'data:image/' . $tipo_logo . ';base64,'
            . base64_encode($datos_logo);
    }

    // Imagen institucional para la marca de agua.
    $ruta_marca_agua = realpath('../certificados/images/marca_logo3.png');

    // Obtener el nombre completo cuando se filtra por estudiante.
    $nombre_estudiante_reporte = 'Todos los estudiantes';

    if ($buscar_estudiante !== '') {
        $sql_nombre = "SELECT DISTINCT pe.nombre, pe.apellido,pe.cedula 
                   FROM asistencia a
                   INNER JOIN estudiantes e
                       ON a.id_estudiante = e.id_estudiante
                   INNER JOIN personas pe
                       ON e.id_persona = pe.id_persona
                   WHERE a.id_nivel = ?
                     AND a.id_periodo = ?
                     AND (
                         pe.nombre LIKE ?
                         OR pe.apellido LIKE ?
                         OR pe.cedula LIKE ?
                     )";

        $tipos_nombre = "iisss";
        $busqueda_nombre = '%' . $buscar_estudiante . '%';

        if ($fecha !== '') {
            $sql_nombre .= " AND a.fecha = ?";
            $tipos_nombre .= "s";
        }

        $sql_nombre .= " LIMIT 2";

        $stmt_nombre = mysqli_prepare($conexion, $sql_nombre);

        if (!$stmt_nombre) {
            die("Error al consultar el nombre del estudiante.");
        }

        if ($fecha !== '') {
            mysqli_stmt_bind_param(
                $stmt_nombre,
                $tipos_nombre,
                $id_nivel,
                $id_periodo,
                $busqueda_nombre,
                $busqueda_nombre,
                $busqueda_nombre,
                $fecha
            );
        } else {
            mysqli_stmt_bind_param(
                $stmt_nombre,
                $tipos_nombre,
                $id_nivel,
                $id_periodo,
                $busqueda_nombre,
                $busqueda_nombre,
                $busqueda_nombre
            );
        }

        mysqli_stmt_execute($stmt_nombre);
        $resultado_nombre = mysqli_stmt_get_result($stmt_nombre);

        if (mysqli_num_rows($resultado_nombre) === 1) {
            $estudiante_encontrado = mysqli_fetch_assoc($resultado_nombre);

            $nombre_estudiante_reporte = nombre_pdf(
                $estudiante_encontrado['nombre'] . ' ' .
                    $estudiante_encontrado['apellido']
            );
        } elseif (mysqli_num_rows($resultado_nombre) > 1) {
            $nombre_estudiante_reporte = 'Varios estudiantes';
        } else {
            $nombre_estudiante_reporte = 'Sin coincidencias';
        }

        mysqli_stmt_close($stmt_nombre);
    }
    // Construir el documento con el diseño institucional.
    $html = '
    <!DOCTYPE html>
    <html lang="es">
    <head>
    <meta charset="UTF-8">

    <style>
    @page {
        margin: 200px 30px 50px 30px;
    }

        body {
            font-family: "DejaVu Sans", sans-serif;
            font-size: 10px;
            color: #333;
        }

        table {
        width: 100%;
        border-collapse: collapse;
        table-layout: fixed;
        margin-top: 0;
    }

    thead {
        display: table-header-group;
    }

    tbody {
        display: table-row-group;
    }

    tr {
        page-break-inside: avoid;
    }

    th, td {
        border: 1px solid #b8c4cc;
        padding: 9px 8px;
        text-align: center;
        vertical-align: middle;
        overflow-wrap: break-word;
    }

    th {
        background-color: #eeeeee;
        color: #222;
        font-weight: bold;
        text-transform: uppercase;
        font-size: 10px;
    }

        .logo {
            width: 55px;
            height: auto;
            margin-bottom: 2px;
        }

        .encabezado {
            position: fixed;
            top: -155px;
            left: 0;
            right: 0;
            text-align: center;
            border-bottom: none;
            padding-bottom: 0;
    }

        .iglesia {
            font-family: "Times New Roman", serif;
            font-size: 13px;
            font-weight: bold;
            color: #005f91;
            letter-spacing: 1px;
            margin-bottom: 3px;
        }

        .encabezado h1 {
            margin: 0;
            font-size: 15px;
            text-transform: uppercase;
            color: #222;
            letter-spacing: 1px;
        }

        .encabezado h2 {
            margin: 5px 0 0 0;
            font-size: 11px;
            font-weight: normal;
            color: #555;
        }

        .info-seccion {
        position: fixed;
        top: -92px;
        left: 0;
        right: 0;
        border-left: 3px solid #006da8;
        padding: 3px 8px;
    }

        .info-seccion p {
            margin: 3px 0;
            font-size: 9px;
            color: #333;
        }

        .pie-pagina {
            position: fixed;
            bottom: -40px;
            left: 0;
            right: 0;
            text-align: center;
            border-top: 1px solid #006da8;
            padding-top: 7px;
            font-size: 10px;
            color: #777;
        }
    </style>
    </head>

    <body>

    <div class="encabezado">
        <img src="' . $logo_base64 . '" class="logo">

        <div class="iglesia">IGLESIA DIOS EN CASA</div>

        <h1>ESCUELA DE FORMACIÓN BÍBLICA</h1>

        <h2>Reporte de Asistencias</h2>
    </div>

    <div class="info-seccion">
        <p><strong>Período Académico:</strong> ' .
        texto_pdf($periodo['nombre_periodo']) . '</p>

        <p><strong>Nivel Académico:</strong> ' .
        texto_pdf($nivel['nivel_academico']) . '</p>

        <p><strong>Fecha de asistencia:</strong> ' .
        ($fecha !== ''
            ? date('d/m/Y', strtotime($fecha))
            : 'Todas las fechas') . '</p>

        <p><strong>Estudiante:</strong> ' .
        texto_pdf($nombre_estudiante_reporte) . '</p>
        
        <p><strong>Fecha del reporte:</strong> ' .
        date('d/m/Y') . '</p>
    </div>

    <table>
    <thead>
    <tr>
        <th style="width:25%;">Estudiante</th>
        <th style="width:14%;">Cédula</th>
        <th style="width:15%;">Fecha</th>
        <th style="width:16%;">Estado</th>
        <th style="width:30%;">Observación</th>
    </tr>
    </thead>
    <tbody>
    ';

    // Agregar las asistencias al PDF.
    $total_registros = 0;

    while ($fila = mysqli_fetch_assoc($resultado_asistencias)) {
        $total_registros++;

        $nombre_completo = nombre_pdf(
            $fila['nombre'] . ' ' . $fila['apellido']
        );

        $fecha_asistencia = date(
            'd/m/Y',
            strtotime($fila['fecha'])
        );

        $html .= '
        <tr>
            <td>' . texto_pdf($nombre_completo) . '</td>
            <td>' . texto_pdf($fila['cedula']) . '</td>
            <td>' . $fecha_asistencia . '</td>
            <td>' . texto_pdf($fila['estado']) . '</td>
            <td>' . texto_pdf(
            observacion_pdf($fila['observaciones'])
        ) . '</td>
        </tr>';
    }

    mysqli_stmt_close($stmt_asistencias);

    // Mensaje cuando no existen registros.
    if ($total_registros === 0) {
        $html .= '
        <tr>
            <td colspan="5" style="text-align:center;">
                No hay asistencias registradas para los filtros seleccionados.
            </td>
        </tr>';
    }

    // Cerrar el documento.
    $html .= '
    </tbody>
    </table>

    <p style="font-size:9px; margin-top:12px;">
        <strong>Total de registros de asistencia:</strong> ' .
        $total_registros . '
    </p>

    <div class="pie-pagina">
        Escuela de Formación Bíblica &nbsp; | &nbsp; Iglesia Dios en Casa
    </div>

    </body>
    </html>
    ';

    // Generar PDF con Dompdf.
    $options = new Options();
    $options->set('defaultFont', 'DejaVu Sans');

    $dompdf = new Dompdf($options);
    $dompdf->loadHtml($html, 'UTF-8');
    $dompdf->setPaper('A4', 'landscape');
    $dompdf->render();

    // Colocar la marca de agua institucional en todas las páginas.
    if ($ruta_marca_agua !== false) {
        $medidas = getimagesize($ruta_marca_agua);

        if ($medidas !== false) {
            $ancho = 375;
            $alto = $ancho * $medidas[1] / $medidas[0];

            $canvas = $dompdf->getCanvas();

            $canvas->page_script(
                function ($pagina, $total, $canvas, $fontMetrics)
                use ($ruta_marca_agua, $ancho, $alto) {

                    $x = ($canvas->get_width() - $ancho) / 2;
                    $y = ($canvas->get_height() - $alto) / 2;

                    $canvas->set_opacity(0.085);
                    $canvas->image(
                        $ruta_marca_agua,
                        $x,
                        $y,
                        $ancho,
                        $alto
                    );
                    $canvas->set_opacity(1);
                }
            );
        }
    }

    // Mostrar el PDF en el navegador.
    $dompdf->stream(
        'reporte_asistencias_nivel_' . $id_nivel . '.pdf',
        ['Attachment' => false]
    );

    exit();
