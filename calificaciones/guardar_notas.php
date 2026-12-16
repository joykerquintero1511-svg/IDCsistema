<?php
require_once '../conexion.php';

session_start();

if (
    !isset($_SESSION['rol']) ||
    ($_SESSION['rol'] !== 'profesor' && $_SESSION['rol'] !== 'admin')
) {
    header("Location: ../login.php");
    exit();
}

if ($_SERVER['REQUEST_METHOD'] != 'POST') {
    die("Acceso no permitido");
}

$id_nivel = intval($_POST['id_nivel']);

// Quitar espacios y puntos finales del nombre de la evaluación.
$evaluacion = trim($_POST['evaluacion']);
$evaluacion = rtrim($evaluacion, " .");

// Proteger el nombre de la evaluación para las consultas SQL.
$evaluacion_sql = mysqli_real_escape_string($conexion, $evaluacion);

// Comprobar que el profesor tenga asignado el nivel donde registrará las notas.
if ($_SESSION['rol'] === 'profesor') {

    $id_usuario = intval($_SESSION['id_usuario']);

    // Comprobar que el profesor tenga asignado el nivel
    // específicamente durante el período académico activo.
    $sql_permiso = "
    SELECT profesor_nivel.id_nivel
    FROM profesor_nivel
    INNER JOIN profesores
        ON profesor_nivel.id_profesor = profesores.id_profesor
    INNER JOIN periodos_academicos
        ON profesor_nivel.id_periodo = periodos_academicos.id_periodo
    WHERE profesores.id_usuario = '$id_usuario'
    AND profesor_nivel.id_nivel = '$id_nivel'
    AND periodos_academicos.estado = 1
    LIMIT 1
";

    $resultado_permiso = mysqli_query($conexion, $sql_permiso);

    if (!$resultado_permiso || mysqli_num_rows($resultado_permiso) == 0) {
        die("No tienes permiso para registrar notas en este nivel.");
    }
}

// Buscar el período académico activo definido por el administrador.
$sql_periodo = "
SELECT id_periodo
FROM periodos_academicos
WHERE estado = 1
LIMIT 1
";

$resultado_periodo = mysqli_query($conexion, $sql_periodo);

if (!$resultado_periodo) {
    die("Error al consultar el período académico.");
}

if (mysqli_num_rows($resultado_periodo) == 0) {
    die("No hay un período académico activo.");
}

$fila_periodo = mysqli_fetch_assoc($resultado_periodo);
$id_periodo_activo = intval($fila_periodo['id_periodo']);

// Preparar la dirección para regresar al formulario.
$url_regreso = "index.php?id_nivel=" . $id_nivel .
    "&evaluacion=" . urlencode($evaluacion);

// Comprobar si el administrador cambió el período académico.
if (
    !isset($_POST['id_periodo']) ||
    intval($_POST['id_periodo']) !== $id_periodo_activo
) {
    header("Location: " . $url_regreso . "&error=periodo_cambiado");
    exit();
}

// Evitar guardar calificaciones sin un nombre de registro.
if ($evaluacion === "") {
    die("Debe indicar el nombre del registro de calificación.");
}

// Comprobar si la evaluación seleccionada ya existe.
$sql_evaluacion_existente = "
SELECT id_calificacion
FROM calificaciones
WHERE id_nivel = '$id_nivel'
AND id_periodo = '$id_periodo_activo'
AND TRIM(TRAILING '.' FROM TRIM(evaluacion)) = '$evaluacion_sql'
LIMIT 1
";

$resultado_evaluacion_existente = mysqli_query($conexion, $sql_evaluacion_existente);

if (!$resultado_evaluacion_existente) {
    die("Error al verificar la evaluación existente.");
}

// Si la evaluación no existe, comprobar si ya hay otra.
if (mysqli_num_rows($resultado_evaluacion_existente) == 0) {

    $sql_otra_evaluacion = "
    SELECT id_calificacion
    FROM calificaciones
    WHERE id_nivel = '$id_nivel'
    AND id_periodo = '$id_periodo_activo'
    LIMIT 1
";

    $resultado_otra_evaluacion = mysqli_query($conexion, $sql_otra_evaluacion);

    if (!$resultado_otra_evaluacion) {
        die("Error al verificar los registros de calificación.");
    }

    if (mysqli_num_rows($resultado_otra_evaluacion) > 0) {
        header("Location: " . $url_regreso . "&error=evaluacion_unica");
        exit();
    }
}

// Capturar y proteger las descripciones de las actividades.
$descripcion_nota_1 = mysqli_real_escape_string($conexion, trim($_POST['descripcion_nota_1'] ?? ''));
$descripcion_nota_2 = mysqli_real_escape_string($conexion, trim($_POST['descripcion_nota_2'] ?? ''));

$notas_1 = isset($_POST['nota_1']) ? $_POST['nota_1'] : [];
$notas_2 = isset($_POST['nota_2']) ? $_POST['nota_2'] : [];
$notas_finales = isset($_POST['nota_final']) ? $_POST['nota_final'] : [];
$observaciones = isset($_POST['observacion']) ? $_POST['observacion'] : [];

if (!is_array($notas_1) || count($notas_1) == 0) {
    header("Location: " . $url_regreso . "&error=sin_estudiantes");
    exit();
}

$calificaciones_guardadas = 0;

mysqli_begin_transaction($conexion);

try {

    foreach ($notas_1 as $id_estudiante => $nota_1) {

        $nota_1 = ($nota_1 === "") ? null : $nota_1;

        if (isset($notas_2[$id_estudiante])) {
            $nota_2 = ($notas_2[$id_estudiante] === "") ? null : $notas_2[$id_estudiante];
        } else {
            $nota_2 = null;
        }

        if (isset($notas_finales[$id_estudiante])) {
            $nota_final = ($notas_finales[$id_estudiante] === "") ? null : $notas_finales[$id_estudiante];
        } else {
            $nota_final = null;
        }

        $observacion = isset($observaciones[$id_estudiante]) ? trim($observaciones[$id_estudiante]) : "";

        // Si toda la fila está vacía, ignorar este estudiante
        if ($nota_1 === null && $nota_2 === null && $nota_final === null && $observacion === "") {
            continue;
        }

        $id_estudiante = intval($id_estudiante);

        // Comprobar que el estudiante esté inscrito en el nivel y período activo
        // Y que haya confirmado su inscripción presencialmente (no pendiente).
        $sql_inscripcion = "
        SELECT id_inscripcion
        FROM inscripciones
        WHERE id_estudiante = '$id_estudiante'
        AND id_nivel = '$id_nivel'
        AND id_periodo = '$id_periodo_activo'
        AND estado = 1
        AND estatus_presencial = 'confirmado'
        LIMIT 1
    ";

        $resultado_inscripcion = mysqli_query($conexion, $sql_inscripcion);

        if (!$resultado_inscripcion) {
            throw new Exception("Error al verificar la inscripción.");
        }

        if (mysqli_num_rows($resultado_inscripcion) == 0) {
            throw new Exception("inscripcion_inactiva");
        }

        $observacion = mysqli_real_escape_string($conexion, $observacion);

        if ($nota_1 !== null && (!is_numeric($nota_1) || $nota_1 < 0 || $nota_1 > 20)) {
            throw new Exception("error_guardado");
        }

        if ($nota_2 !== null && (!is_numeric($nota_2) || $nota_2 < 0 || $nota_2 > 20)) {
            throw new Exception("error_guardado");
        }

        if ($nota_final !== null && (!is_numeric($nota_final) || $nota_final < 0 || $nota_final > 20)) {
            throw new Exception("error_guardado");
        }

        $valor_nota_1 = ($nota_1 === null) ? "NULL" : "'" . mysqli_real_escape_string($conexion, $nota_1) . "'";
        $valor_nota_2 = ($nota_2 === null) ? "NULL" : "'" . mysqli_real_escape_string($conexion, $nota_2) . "'";
        $valor_nota_final = ($nota_final === null) ? "NULL" : "'" . mysqli_real_escape_string($conexion, $nota_final) . "'";

        $sql_buscar = "
        SELECT id_calificacion
        FROM calificaciones
        WHERE id_estudiante = '$id_estudiante'
        AND id_nivel = '$id_nivel'
        AND id_periodo = '$id_periodo_activo'
        AND TRIM(TRAILING '.' FROM TRIM(evaluacion)) = '$evaluacion_sql'
        LIMIT 1
    ";

        $resultado_buscar = mysqli_query($conexion, $sql_buscar);

        if (!$resultado_buscar) {
            throw new Exception("error_guardado");
        }

        if (mysqli_num_rows($resultado_buscar) > 0) {

            $fila_calificacion = mysqli_fetch_assoc($resultado_buscar);
            $id_calificacion = intval($fila_calificacion['id_calificacion']);

            $sql_guardar = "
                UPDATE calificaciones
                SET descripcion_nota_1 = '$descripcion_nota_1',
                    descripcion_nota_2 = '$descripcion_nota_2',
                    nota_1 = $valor_nota_1,
                    nota_2 = $valor_nota_2,
                    nota_final = $valor_nota_final,
                    observacion = '$observacion'
                WHERE id_calificacion = '$id_calificacion'
            ";
        } else {

            $sql_guardar = "
            INSERT INTO calificaciones
            (id_estudiante, id_nivel, id_periodo, evaluacion, descripcion_nota_1, descripcion_nota_2, nota_1, nota_2, nota_final, observacion)
            VALUES
            ('$id_estudiante',
            '$id_nivel',
            '$id_periodo_activo',
            '$evaluacion_sql',
            '$descripcion_nota_1',
            '$descripcion_nota_2',
            $valor_nota_1,
            $valor_nota_2,
            $valor_nota_final,
            '$observacion')
        ";
        }

        $resultado_guardar = mysqli_query($conexion, $sql_guardar);

        if (!$resultado_guardar) {
            throw new Exception("error_guardado");
        }

        $calificaciones_guardadas++;
    }

    if ($calificaciones_guardadas == 0) {
        throw new Exception("sin_calificaciones");
    }

    mysqli_commit($conexion);

    header("Location: index.php?guardado=1");
    exit();
} catch (Throwable $error) {

    mysqli_rollback($conexion);

    $mensaje_error = $error->getMessage();

    if ($mensaje_error == "inscripcion_inactiva") {
        header("Location: " . $url_regreso . "&error=inscripcion_inactiva");
        exit();
    }

    if ($mensaje_error == "sin_calificaciones") {
        header("Location: " . $url_regreso . "&error=sin_calificaciones");
        exit();
    }

    header("Location: " . $url_regreso . "&error=error_guardado");
    exit();
}