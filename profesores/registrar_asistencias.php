<?php
// 1. Conexión y sesión
include('../session-start.php');
require_once '../conexion.php';

// Validar que sea profesor
if (!isset($_SESSION['rol']) || $_SESSION['rol'] !== 'profesor') {
    header("Location: ../login.php");
    exit();
}

$id_usuario = intval($_SESSION['id_usuario']);
$mensaje = "";
$tipo_mensaje = "";

// ==========================================
// 2. OBTENER LOS NIVELES AUTORIZADOS DEL PROFESOR
// ==========================================
$sql_niveles = "
    SELECT niveles.id_nivel, niveles.nivel_academico
    FROM niveles
    INNER JOIN profesor_nivel
        ON niveles.id_nivel = profesor_nivel.id_nivel
    INNER JOIN profesores
        ON profesor_nivel.id_profesor = profesores.id_profesor
    INNER JOIN periodos_academicos
        ON profesor_nivel.id_periodo = periodos_academicos.id_periodo
    WHERE profesores.id_usuario = '$id_usuario'
    AND periodos_academicos.estado = 1
    ORDER BY niveles.id_nivel ASC
";
$resultado_niveles = mysqli_query($conexion, $sql_niveles);

$niveles_permitidos = [];
if ($resultado_niveles) {
    while ($row_niv = mysqli_fetch_assoc($resultado_niveles)) {
        $id_n = intval($row_niv['id_nivel']);
        $niveles_permitidos[$id_n] = $row_niv['nivel_academico'];
    }
}

// Capturamos el nivel seleccionado por GET
$nivel_seleccionado = (isset($_GET['nivel']) && $_GET['nivel'] !== '') ? intval($_GET['nivel']) : 0;

// Validar que el nivel seleccionado pertenezca a este profesor
if ($nivel_seleccionado > 0 && !array_key_exists($nivel_seleccionado, $niveles_permitidos)) {
    $nivel_seleccionado = 0;
}

// ==========================================
// 3. LÓGICA DE GUARDADO (MÉTODO POST)
// ==========================================
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['guardar_asistencia'])) {
    $fecha_clase = trim($_POST['fecha_clase'] ?? '');
    $asistencias = $_POST['asistencia'] ?? [];
    $observaciones = $_POST['observaciones'] ?? [];

    $nivel_formulario = isset($_POST['id_nivel']) && $_POST['id_nivel'] !== ''
        ? intval($_POST['id_nivel'])
        : $nivel_seleccionado;

    // Obtener el período académico activo.
    $sql_periodo = "SELECT id_periodo
                FROM periodos_academicos
                WHERE estado = 1
                LIMIT 1";

    $resultado_periodo = mysqli_query($conexion, $sql_periodo);

    $id_periodo_asistencia = ($resultado_periodo && mysqli_num_rows($resultado_periodo) > 0)
        ? (int) mysqli_fetch_assoc($resultado_periodo)['id_periodo']
        : 0;

    // Validación de seguridad estricta en el POST
    if ($nivel_formulario <= 0 || !array_key_exists($nivel_formulario, $niveles_permitidos)) {
        $mensaje = "No tienes autorización para registrar asistencia en este nivel.";
        $tipo_mensaje = "error";
    } elseif ($id_periodo_asistencia <= 0) {
        $mensaje = "No existe un período académico activo.";
        $tipo_mensaje = "error";
    } elseif (empty($fecha_clase)) {
        $mensaje = "Seleccione una fecha válida.";
        $tipo_mensaje = "error";
    } elseif (empty($asistencias) || !is_array($asistencias)) {
        $mensaje = "No hay datos de asistencia para guardar.";
        $tipo_mensaje = "error";
    } else {
        mysqli_autocommit($conexion, FALSE);
        $error_flag = false;
        $detalle_error = "";

        $sql_insert = "INSERT INTO asistencia
               (id_estudiante, id_nivel, id_periodo, fecha, estado, observaciones)
               VALUES (?, ?, ?, ?, ?, ?)
               ON DUPLICATE KEY UPDATE
                   estado = VALUES(estado),
                   observaciones = VALUES(observaciones)";
        $stmt = mysqli_prepare($conexion, $sql_insert);

        if ($stmt) {
            foreach ($asistencias as $id_alumno => $estado) {
                $id_alumno_int = intval($id_alumno);
                $estado_limpio = trim($estado);
                $obs = isset($observaciones[$id_alumno]) ? trim($observaciones[$id_alumno]) : "";

                if ($id_alumno_int <= 0 || !in_array($estado_limpio, ['Presente', 'Ausente', 'Justificado'])) {
                    $error_flag = true;
                    $detalle_error = "Estado de asistencia no válido.";
                    break;
                }

                mysqli_stmt_bind_param(
                    $stmt,
                    "iiisss",
                    $id_alumno,
                    $nivel_formulario,
                    $id_periodo_asistencia,
                    $fecha_clase,
                    $estado,
                    $obs
                );

                if (!mysqli_stmt_execute($stmt)) {
                    $error_flag = true;
                    $detalle_error = mysqli_stmt_error($stmt);
                    break;
                }
            }
            mysqli_stmt_close($stmt);
        } else {
            $error_flag = true;
            $detalle_error = mysqli_error($conexion);
        }

        if (!$error_flag) {
            mysqli_commit($conexion);
            $mensaje = "Asistencia registrada correctamente para la fecha: " . date('d-m-Y', strtotime($fecha_clase));
            $tipo_mensaje = "success";
            $nivel_seleccionado = $nivel_formulario;
        } else {
            mysqli_rollback($conexion);
            $mensaje = "Error al guardar en la base de datos: " . htmlspecialchars($detalle_error);
            $tipo_mensaje = "error";
        }
        mysqli_autocommit($conexion, TRUE);
    }
}

// ==========================================
// 4. CONSULTA DE ESTUDIANTES FILTRADA POR NIVEL AUTORIZADO
// ==========================================
$resultado_estudiantes = null;
if ($nivel_seleccionado > 0) {
    $sql_estudiantes = "
        SELECT estudiantes.id_estudiante,
               personas.nombre,
               personas.apellido,
               personas.cedula
        FROM inscripciones
        INNER JOIN estudiantes
            ON inscripciones.id_estudiante = estudiantes.id_estudiante
        INNER JOIN personas
            ON estudiantes.id_persona = personas.id_persona
        INNER JOIN periodos_academicos
            ON inscripciones.id_periodo = periodos_academicos.id_periodo
        WHERE inscripciones.id_nivel = '$nivel_seleccionado'
        AND inscripciones.estado = 1
        AND periodos_academicos.estado = 1
        ORDER BY personas.apellido ASC
    ";

    $resultado_estudiantes = mysqli_query($conexion, $sql_estudiantes);
}
?>

<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <title>Control de Asistencias</title>
    <link rel="icon" type="image/png" href="../images/EFB.png">
    <style>
        /* MANTENEMOS TU DISEÑO EXACTAMENTE IGUAL */
        :root {
            --bg-dark: #0f172a;
            --card-dark: #1e293b;
            --accent: #3b82f6;
            --text-primary: #f1f5f9;
            --text-secondary: #94a3b8;
            --success: #22c55e;
            --error: #ef4444;
        }

        body {
            font-family: 'Segoe UI', sans-serif;
            background-color: var(--bg-dark);
            color: var(--text-primary);
            margin: 0;
        }

        header {
            background-color: #020617;
            padding: 15px 40px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            border-bottom: 1px solid #334155;
            position: sticky;
            top: 0;
            z-index: 100;
        }

        .logo-container {
            display: flex;
            align-items: center;
            gap: 15px;
        }

        .logo-container img {
            height: 50px;
            border-radius: 5px;
        }

        .logo-container span {
            font-size: 20px;
            font-weight: bold;
            letter-spacing: 1px;
        }

        .container {
            max-width: 1000px;
            margin: 40px auto;
            padding: 0 20px;
        }

        .card {
            background: var(--card-dark);
            border-radius: 12px;
            padding: 30px;
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.3);
            border: 1px solid #334155;
        }

        h2 {
            margin-top: 0;
            color: var(--accent);
            font-size: 28px;
        }

        .form-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 25px;
        }

        input[type="date"],
        select {
            background: rgba(255, 255, 255, 0.05);
            border: 1px solid rgba(255, 255, 255, 0.1);
            color: white;
            padding: 10px 15px;
            border-radius: 6px;
            font-size: 16px;
            outline: none;
            height: 45px;
        }

        select {
            cursor: pointer;
            width: 100%;
            max-width: 400px;
        }

        select:focus {
            border-color: var(--accent);
        }

        table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 20px;
            background: #0f172a;
            border-radius: 8px;
            overflow: hidden;
        }

        th {
            background: #334155;
            color: var(--text-primary);
            padding: 15px;
            text-align: left;
            text-transform: uppercase;
            font-size: 13px;
        }

        td {
            padding: 15px;
            border-bottom: 1px solid #1e293b;
            color: var(--text-secondary);
        }

        tr:hover {
            background: #1e293b;
        }

        .status-options {
            display: flex;
            gap: 15px;
        }

        .status-options label {
            font-size: 15px;
            cursor: pointer;
            display: flex;
            align-items: center;
            gap: 5px;
            color: var(--text-primary);
        }

        input[type="text"] {
            background: #1e293b;
            border: 1px solid #334155;
            color: white;
            padding: 10px;
            border-radius: 4px;
            width: 100%;
            box-sizing: border-box;
        }

        .btn-save {
            background: var(--accent);
            color: white;
            border: none;
            padding: 15px;
            border-radius: 8px;
            width: 100%;
            font-size: 18px;
            font-weight: bold;
            cursor: pointer;
            margin-top: 30px;
            transition: 0.3s;
        }

        .btn-save:hover {
            background: #2563eb;
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(59, 130, 246, 0.4);
        }

        .alert {
            padding: 15px;
            border-radius: 8px;
            margin-bottom: 20px;
            font-weight: bold;
            text-align: center;
        }

        .alert-success {
            background: rgba(34, 197, 94, 0.2);
            border: 1px solid var(--success);
            color: var(--success);
        }

        .alert-error {
            background: rgba(239, 68, 68, 0.2);
            border: 1px solid var(--error);
            color: var(--error);
        }

        .empty-state {
            text-align: center;
            padding: 40px;
            color: var(--text-secondary);
            font-size: 16px;
            border: 1px dashed #334155;
            border-radius: 8px;
            margin-top: 20px;
        }
    </style>
</head>

<body>

    <header>
        <div class="logo-container">
            <img src="../images/EFB.png" alt="Logo">
            <span>Control de Asistencias</span>
        </div>
    </header>

    <div class="container">
        <div class="card">

            <?php if (!empty($mensaje)): ?>
                <div class="alert alert-<?php echo htmlspecialchars($tipo_mensaje); ?>">
                    <?php echo $mensaje; ?>
                </div>
            <?php endif; ?>

            <!-- SECCIÓN DE FILTRO CON EL ESTILO ORIGINAL -->
            <div class="promocion-card">
                <form method="GET" action="">
                    <select name="nivel" onchange="this.form.submit()" class="promocion-select" required>
                        <option value="" style="color: white; background-color: #1e293b; padding: 10px; border-radius: 6px;">-- Seleccione un nivel --</option>
                        <?php foreach ($niveles_permitidos as $id_n => $nombre_n): ?>
                            <option value="<?php echo $id_n; ?>" <?php if ($nivel_seleccionado === $id_n) echo 'selected'; ?> style="color: white; background-color: #1e293b; padding: 10px; border-radius: 6px;">
                                <?php echo htmlspecialchars($nombre_n); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </form>
            </div>

            <?php if ($nivel_seleccionado > 0): ?>

                <form action="registrar_asistencias.php?nivel=<?php echo $nivel_seleccionado; ?>" method="POST">
                    <input type="hidden" name="id_nivel" value="<?php echo $nivel_seleccionado; ?>">

                    <div class="form-header">
                        <h2>Lista de Estudiantes</h2>
                        <div>
                            <label style="margin-right: 10px;">Fecha de la clase:</label>
                            <input type="date" name="fecha_clase" value="<?php echo date('Y-m-d'); ?>" required>
                        </div>
                    </div>

                    <table>
                        <thead>
                            <tr>
                                <th>Estudiante</th>
                                <th>Cédula</th>
                                <th>Estatus</th>
                                <th>Observación</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if ($resultado_estudiantes && mysqli_num_rows($resultado_estudiantes) > 0): ?>
                                <?php while ($row = mysqli_fetch_assoc($resultado_estudiantes)): ?>
                                    <tr>
                                        <td style="color:white; font-weight:bold;">
                                            <?php echo htmlspecialchars($row['apellido']) . ", " . htmlspecialchars($row['nombre']); ?>
                                        </td>
                                        <td><?php echo htmlspecialchars($row['cedula']); ?></td>
                                        <td>
                                            <div class="status-options">
                                                <label><input type="radio" name="asistencia[<?php echo $row['id_estudiante']; ?>]" value="Presente" checked> P</label>
                                                <label><input type="radio" name="asistencia[<?php echo $row['id_estudiante']; ?>]" value="Ausente"> A</label>
                                                <label><input type="radio" name="asistencia[<?php echo $row['id_estudiante']; ?>]" value="Justificado"> J</label>
                                            </div>
                                        </td>
                                        <td>
                                            <input type="text" name="observaciones[<?php echo $row['id_estudiante']; ?>]" placeholder="Ej: Llegó tarde...">
                                        </td>
                                    </tr>
                                <?php endwhile; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="4" style="text-align: center; padding: 30px;">
                                        No hay estudiantes inscritos actualmente en este nivel.
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                    <button type="submit" name="guardar_asistencia" class="btn-save">
                        Guardar Lista de Asistencia
                    </button>
                </form>

                <!-- Consultar las asistencias registradas en la base de datos. -->
                <a href="consultar_asistencias.php?nivel=<?php echo $nivel_seleccionado; ?>"
                    style="display: block; text-align: center; margin-top: 15px;
                    padding: 15px; background: #334155; color: white;
                    border-radius: 8px; text-decoration: none;
                    font-weight: bold;">
                    Consultar Asistencias
                </a>

                </form>

            <?php else: ?>
                <div class="empty-state">
                    👈 Por favor, seleccione un nivel en el menú desplegable superior para cargar la lista de estudiantes.
                </div>
            <?php endif; ?>

        </div>
    </div>
    <a href="index.php" style="display: block; text-align: center; margin-top: 5px;
            padding: 5px 10px 10px 10px; color: var(--accent); text-decoration: none; font-weight: bold;">&#8592; Volver</a>
    <?php include '../script-seguridad.php'; ?>
</body>

</html>