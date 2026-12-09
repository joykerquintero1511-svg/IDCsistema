<?php
require_once 'conexion.php';
global $conexion;

$q_inscrip = mysqli_query($conexion, "
    SELECT id_periodo, inscripciones_abiertas
    FROM periodos_academicos
    WHERE estado = 1
    LIMIT 1
");

if (!$q_inscrip) {
    die("Error al consultar el período académico.");
}

$periodo = mysqli_fetch_assoc($q_inscrip);
if (!$periodo || $periodo['inscripciones_abiertas'] == 0) {
    die("
    <body style='background-color: #0c0c0c; margin: 0; display:flex; justify-content:center; align-items:center; height:100vh; font-family:sans-serif;'>
        <div style='background: #111111; padding: 4rem; border-radius: 8px; border: 1px solid rgba(255, 255, 255, 0.08); text-align:center;'>
            <h2 style='color: #ef4444; font-size: 2.5rem; margin-top:0;'>Inscripciones Cerradas 🔒</h2>
            <p style='color: rgba(255, 255, 255, 0.5); font-size: 1.5rem; margin-bottom: 2rem;'>El proceso web de pre-inscripciones no está activo en este momento.</p>
            <a href='index.php' style='display:inline-block; padding: 1rem 2rem; background: #3b82f6; color:white; text-decoration:none; border-radius:4px; font-size: 1.4rem;'>Volver al Inicio</a>
        </div>
    </body>
    ");
}

if ($_SERVER['REQUEST_METHOD'] != 'POST') {
    die("Acceso no permitido. Por favor, envía el formulario desde la página de inscripción.");
}

$nombre = mysqli_real_escape_string($conexion, mb_convert_case(mb_strtolower(trim($_POST['nombre'])), MB_CASE_TITLE, 'UTF-8'));
$apellido = mysqli_real_escape_string($conexion, mb_convert_case(mb_strtolower(trim($_POST['apellidos'])), MB_CASE_TITLE, 'UTF-8'));
$email = mysqli_real_escape_string($conexion, trim($_POST['email']));
$nacionalidad = mysqli_real_escape_string($conexion, $_POST['nacionalidad']);
$cedula = mysqli_real_escape_string($conexion, $_POST['cedula']);
$telefono = mysqli_real_escape_string($conexion, $_POST['telefono']);
$contacto_emergencia = mysqli_real_escape_string($conexion, $_POST['contacto_emergencia']);
$nivel_instruccion = mysqli_real_escape_string($conexion, $_POST['nivel_instruccion']);

// Capturar y validar el nivel académico seleccionado en el formulario
$id_nivel = intval($_POST['id_nivel']);

$fecha_nacimiento = mysqli_real_escape_string($conexion, $_POST['fecha_nacimiento']);
$fecha_registro = date('Y-m-d');
$genero = mysqli_real_escape_string($conexion, $_POST['genero']);
$estado_inscripcion = 1;

// Preparar la dirección
$direccion = trim($_POST['direccion']);
$direccion = preg_replace('/\s+/', ' ', $direccion);
$direccion = mb_strtolower($direccion, 'UTF-8');
$direccion = mb_convert_case($direccion, MB_CASE_TITLE, 'UTF-8');
$direccion = mysqli_real_escape_string($conexion, $direccion);

// Validar campos obligatorios
if (empty($nombre) || empty($apellido) || empty($email) || empty($cedula) || empty($telefono) || empty($direccion) || empty($id_nivel) || empty($nacionalidad) || empty($fecha_nacimiento)) {
    die("Error: Todos los campos son obligatorios.");
}

// =========================================================================
// BLOQUEO DE SEGURIDAD: Impedir correos de profesores o administradores
// =========================================================================
$sql_check_staff = "SELECT id_usuario FROM usuarios 
                    WHERE LOWER(TRIM(email)) = LOWER('$email') 
                    AND rol IN ('profesor', 'admin') 
                    LIMIT 1";
$res_check_staff = mysqli_query($conexion, $sql_check_staff);

if ($res_check_staff && mysqli_num_rows($res_check_staff) > 0) {
    die("
    <body style='background-color: #0c0c0c; margin: 0; display:flex; justify-content:center; align-items:center; height:100vh; font-family:sans-serif;'>
        <div style='background: #111111; padding: 3.5rem; border-radius: 8px; border: 1px solid #ef4444; text-align:center; max-width: 460px;'>
            <h2 style='color: #ef4444; font-size: 2.2rem; margin-top:0;'>🚫 Correo No Permitido</h2>
            <p style='color: #cbd5e1; font-size: 1.4rem; margin-bottom: 2rem;'>El correo electrónico ingresado pertenece a un profesor o administrador y no puede utilizarse para inscribir a un estudiante.</p>
            <a href='inscripcion.php' style='display:inline-block; padding: 1rem 2rem; background: #3b82f6; color:white; text-decoration:none; border-radius:4px; font-size: 1.3rem;'>← Volver al formulario</a>
        </div>
    </body>
    ");
}

// =========================================================================
// PASO 1: LÓGICA INTELIGENTE PARA LA TABLA PERSONAS
// =========================================================================
$sql_buscar_persona = "SELECT id_persona FROM personas WHERE cedula = '$cedula' LIMIT 1";
$res_persona = mysqli_query($conexion, $sql_buscar_persona);

if (mysqli_num_rows($res_persona) > 0) {
    $fila = mysqli_fetch_assoc($res_persona);
    $id_persona = $fila['id_persona'];

    $sql_update_persona = "UPDATE personas SET telefono='$telefono', contacto_emergencia='$contacto_emergencia', direccion='$direccion' WHERE id_persona='$id_persona'";
    mysqli_query($conexion, $sql_update_persona);
} else {
    $sql_persona = "INSERT INTO personas (tipo_documento, cedula, nacionalidad, nombre, apellido, fecha_nacimiento, genero, telefono, contacto_emergencia, direccion) 
                    VALUES ('Cédula', '$cedula', '$nacionalidad', '$nombre', '$apellido', '$fecha_nacimiento', '$genero', '$telefono', '$contacto_emergencia', '$direccion')";
    if (!mysqli_query($conexion, $sql_persona)) {
        die("Error al guardar datos personales: " . mysqli_error($conexion));
    }
    $id_persona = mysqli_insert_id($conexion);
}

// =========================================================================
// PASO 2: LÓGICA INTELIGENTE PARA LA TABLA ESTUDIANTES E INSCRIPCIONES
// =========================================================================
$sql_buscar_est = "SELECT id_estudiante, id_nivel AS nivel_actual FROM estudiantes WHERE id_persona = '$id_persona' LIMIT 1";
$res_est = mysqli_query($conexion, $sql_buscar_est);

$id_periodo_actual = (int) $periodo['id_periodo'];

if (mysqli_num_rows($res_est) > 0) {
    $fila_est = mysqli_fetch_assoc($res_est);
    $id_estudiante = $fila_est['id_estudiante'];
    $nivel_actual_estudiante = (int) $fila_est['nivel_actual'];

    // 1. Validar si ya está inscrito en este mismo período actual
    $sql_verificar_inscripcion = "SELECT id_inscripcion FROM inscripciones 
                                  WHERE id_estudiante = '$id_estudiante' 
                                  AND id_periodo = '$id_periodo_actual' 
                                  LIMIT 1";
    $resultado_verificacion = mysqli_query($conexion, $sql_verificar_inscripcion);

    if (mysqli_num_rows($resultado_verificacion) > 0) {
        die("<div style='background:#0c0c0c; color:white; height:100vh; display:flex; justify-content:center; align-items:center; font-family:sans-serif;'>
                <div style='background:#111; padding:30px; border-radius:8px; border:1px solid #ef4444; text-align:center;'>
                    <h2 style='color:#ef4444;'>⚠️ Acción no permitida</h2>
                    <p style='color:#ccc; font-size:1.2rem;'>Este estudiante ya se encuentra inscrito en el período académico actual.</p>
                    <a href='inscripcion.php' style='color:#3b82f6; text-decoration:none;'>← Volver al formulario</a>
                </div>
             </div>");
    }

    // 2. Validar estrictamente en el backend: 
    // El nivel seleccionado debe ser su nivel actual (promovido) o exactamente el anterior (repetir)
    $nivel_permitido_minimo = $nivel_actual_estudiante - 1;

    if ($id_nivel != $nivel_actual_estudiante && $id_nivel != $nivel_permitido_minimo) {
        die("<div style='background:#0c0c0c; color:white; height:100vh; display:flex; justify-content:center; align-items:center; font-family:sans-serif;'>
                <div style='background:#111; padding:30px; border-radius:8px; border:1px solid #ef4444; text-align:center;'>
                    <h2 style='color:#ef4444;'>🚫 Nivel Académico No Válido</h2>
                    <p style='color:#ccc; font-size:1.2rem;'>No puedes inscribirte en este nivel. Solo puedes cursar tu nivel asignado o repetir el nivel anterior.</p>
                    <a href='inscripcion.php' style='color:#3b82f6; text-decoration:none;'>← Volver al formulario</a>
                </div>
             </div>");
    }

    // Inactivar inscripción anterior e institucionalizar actualización de datos del estudiante
    $sql_inactivar = "UPDATE inscripciones SET estado = 0 WHERE id_estudiante = '$id_estudiante' AND estado = 1";
    mysqli_query($conexion, $sql_inactivar);

    $sql_update_est = "UPDATE estudiantes SET id_nivel='$id_nivel', nivel_instruccion='$nivel_instruccion', email='$email' WHERE id_estudiante='$id_estudiante'";
    mysqli_query($conexion, $sql_update_est);
} else {

    // Estudiante nuevo: buscar el primer nivel académico.
    $sql_primer_nivel = "SELECT id_nivel FROM niveles ORDER BY id_nivel ASC LIMIT 1";
    $resultado_primer_nivel = mysqli_query($conexion, $sql_primer_nivel);

    // Verificar que exista un nivel disponible.
    if (!$resultado_primer_nivel || mysqli_num_rows($resultado_primer_nivel) == 0) {
        die("Error: No hay niveles académicos disponibles.");
    }

    $primer_nivel = mysqli_fetch_assoc($resultado_primer_nivel);

    // Impedir que un estudiante nuevo seleccione un nivel diferente al primero.
    if ($id_nivel != intval($primer_nivel['id_nivel'])) {
        die("Error: Los estudiantes nuevos solamente pueden inscribirse en el primer nivel académico.");
    }

    // Registrar al estudiante en el primer nivel.
    $sql_estudiante = "INSERT INTO estudiantes (id_persona, id_nivel, nivel_instruccion, fecha_registro, email) 
                       VALUES ('$id_persona', '$id_nivel' , '$nivel_instruccion', '$fecha_registro', '$email')";

    if (!mysqli_query($conexion, $sql_estudiante)) {
        die("Error al guardar estudiante: " . mysqli_error($conexion));
    }
    $id_estudiante = mysqli_insert_id($conexion);
}

// =========================================================================
// PASO 3: INSERTAR EN INSCRIPCIONES Y GENERAR QR
// =========================================================================
$token_qr = md5(uniqid(rand(), true));

$sql_inscripcion = "INSERT INTO inscripciones (id_estudiante, id_nivel, id_periodo, fecha_inscripcion, estado, estatus_presencial, token_qr)
    VALUES ('$id_estudiante', '$id_nivel', '$periodo[id_periodo]', NOW(), '$estado_inscripcion', 'pendiente', '$token_qr')";

if (!mysqli_query($conexion, $sql_inscripcion)) {
    die("Error al guardar inscripción: " . mysqli_error($conexion));
}

$url_validacion = "http://localhost/IDCsistema/admin/validar_qr.php?token=" . $token_qr;
$url_qr_codificada = urlencode($url_validacion);
?>

<!DOCTYPE html>
<html lang="es" class="no-js">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Registro Exitoso </title>
    <link rel="stylesheet" href="css/vendor.css">
    <link rel="stylesheet" href="css/styles.css">
    <link rel="icon" href="images/EFB.png" type="image/png">

    <style>
        @media print {
            .no-print {
                display: none !important;
            }

            body {
                background-color: white !important;
            }

            .ticket-caja {
                border: 2px solid black !important;
                background: white !important;
            }

            h2,
            p,
            strong {
                color: black !important;
            }
        }
    </style>
</head>

<body id="top" style="background-color: #0c0c0c; margin: 0; padding: 0;">
    <main class="s-content">
        <section class="container" style="padding: 6rem 0; text-align: center;">
            <div class="row">
                <div class="column xl-12">
                    <div style="margin-bottom: 2rem;" class="no-print">
                        <img src="images/EFB.png" alt="Logo EFB" style="max-width: 130px; width: 100%; height: auto; display: inline-block;">
                    </div>

                    <div class="ticket-caja" style="max-width: 550px; margin: 0 auto; background: #111111; padding: 4rem 3rem; border-radius: 8px; border: 1px solid rgba(255, 255, 255, 0.08);">

                        <div class="no-print" style="width: 60px; height: 60px; background: rgba(59, 113, 168, 0.1); border: 2px solid #3b71a8; color: #3b71a8; border-radius: 50%; display: flex; align-items: center; justify-content: center; margin: 0 auto 1.5rem auto; font-size: 2.5rem; font-weight: bold;">
                            ✓
                        </div>

                        <h2 style="color: #ffffff; font-size: 3rem; margin-bottom: 1rem;">¡Pre-inscripción Exitosa!</h2>
                        <p style="color: rgba(255, 255, 255, 0.7); font-size: 1.6rem; margin-bottom: 2.5rem;">
                            <strong style="color: #ffffff;"><?php echo htmlspecialchars(stripslashes($nombre) . " " . stripslashes($apellido)); ?></strong>, has asegurado tu cupo.
                        </p>

                        <div style="background: rgba(255,255,255,0.03); border: 2px dashed #3b71a8; padding: 2rem; border-radius: 8px; margin-bottom: 2.5rem;">

                            <p style="color: rgba(255, 255, 255, 0.5); font-size: 1.3rem; margin-bottom: 0; line-height: 1.4;">
                                ⚠️ <b>OBLIGATORIO:</b> Deberás presentarte en la puerta el primer día de clases para confirmar tu asistencia Con tu numero de <b>Cedula</b>.
                            </p>
                        </div>

                        <div class="no-print">
                            <a href="index.php" class="btn btn--primary u-fullwidth" style="font-size: 1.3rem; text-transform: uppercase; height: 5rem; line-height: 5rem; background: transparent; border: 1px solid rgba(255,255,255,0.2);">Volver al Inicio</a>
                        </div>
                    </div>
                </div>
            </div>
        </section>
    </main>
</body>

</html>
<?php
mysqli_close($conexion);
?>