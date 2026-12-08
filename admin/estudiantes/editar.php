<?php
session_start();
if (!isset($_SESSION['rol']) || $_SESSION['rol'] !== 'admin') {
    header("Location: ../../login.php");
    exit; // Sin exit(), el script sigue ejecutándose aunque redirija.
}



require_once '../../conexion.php';

$conexion = $conexion ?? null;
$error = "";
$exito = "";

// Verificar si llega un ID por la URL
if (!isset($_GET['id'])) {
    die(" No se especificó qué estudiante editar.");
}

// Convertir el ID recibido por la URL en un número entero

$id = intval($_GET['id']);

// Obtener únicamente los datos personales del estudiante.
// No consultar inscripciones porque aquí no se modifican.
$sql = "
    SELECT
        estudiantes.id_estudiante,
        estudiantes.id_persona,
        estudiantes.email,
        personas.nombre,
        personas.apellido,
        personas.nacionalidad,
        personas.cedula,
        personas.telefono
        FROM estudiantes
    INNER JOIN personas
        ON estudiantes.id_persona = personas.id_persona
    WHERE estudiantes.id_estudiante = $id
";

$resultado = ejecutarConsulta($conexion, $sql);
$estudiante = mysqli_fetch_assoc($resultado); // Sirve para extraer una fila de resultados,y convertirla en un formato fácil de usar.

if (!$estudiante) {
    die("Estudiante no encontrado.");
}



// Procesar el formulario cuando se envía.
if ($_SERVER['REQUEST_METHOD'] == 'POST') {

    // Recibir los datos del formulario.
    $nombre = trim($_POST['nombre'] ?? '');
    $apellido = trim($_POST['apellido'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $telefono = trim($_POST['telefono'] ?? '');
    $nacionalidad = trim($_POST['nacionalidad'] ?? '');
    $cedula = trim($_POST['cedula'] ?? '');

    // Verificar que los datos obligatorios estén completos.
    if (
        $nombre == '' ||
        $apellido == '' ||
        $cedula == '' ||
        ($nacionalidad != 'V' && $nacionalidad != 'E')
    ) {
        $error = "Complete correctamente los datos obligatorios.";
    } elseif (!ctype_digit($cedula)) {

        // La cédula solamente puede contener números.
        $error = "La cédula debe contener únicamente números.";
    } else {

        // Comprobar que otra persona no tenga esa cédula.
        $sql_verificar = "SELECT id_persona
                         FROM personas
                         WHERE cedula = ?
                         AND id_persona != ?
                         LIMIT 1";

        $verificar = mysqli_prepare($conexion, $sql_verificar);

        $id_persona = $estudiante['id_persona'];

        mysqli_stmt_bind_param(
            $verificar,
            "si",
            $cedula,
            $id_persona
        );

        mysqli_stmt_execute($verificar);
        mysqli_stmt_store_result($verificar);

        if (mysqli_stmt_num_rows($verificar) > 0) {

            // La cédula pertenece a otra persona.
            $error = "La cédula ingresada pertenece a otra persona registrada en el sistema.";
        } else {

            // Iniciar una transacción para guardar los cambios juntos.
            mysqli_begin_transaction($conexion);

            try {

                // Actualizar los datos personales.
                $sql_personas = "UPDATE personas
                                 SET nombre = ?,
                                     apellido = ?,
                                     telefono = ?,
                                     nacionalidad = ?,
                                     cedula = ?
                                 WHERE id_persona = ?";

                $actualizar_persona = mysqli_prepare($conexion, $sql_personas);

                mysqli_stmt_bind_param(
                    $actualizar_persona,
                    "sssssi",
                    $nombre,
                    $apellido,
                    $telefono,
                    $nacionalidad,
                    $cedula,
                    $id_persona
                );

                if (!mysqli_stmt_execute($actualizar_persona)) {
                    throw new Exception("Error al actualizar los datos personales.");
                }

                // Actualizar el correo del estudiante.
                $sql_estudiantes = "UPDATE estudiantes
                                    SET email = ?
                                    WHERE id_estudiante = ?";

                $actualizar_estudiante = mysqli_prepare($conexion, $sql_estudiantes);

                mysqli_stmt_bind_param(
                    $actualizar_estudiante,
                    "si",
                    $email,
                    $id
                );

                if (!mysqli_stmt_execute($actualizar_estudiante)) {
                    throw new Exception("Error al actualizar el correo.");
                }

                // Confirmar los cambios.
                mysqli_commit($conexion);

                $exito = "Estudiante actualizado correctamente.";

                // Actualizar los datos mostrados en el formulario.
                $estudiante['nombre'] = $nombre;
                $estudiante['apellido'] = $apellido;
                $estudiante['email'] = $email;
                $estudiante['telefono'] = $telefono;
                $estudiante['nacionalidad'] = $nacionalidad;
                $estudiante['cedula'] = $cedula;

                mysqli_stmt_close($actualizar_persona);
                mysqli_stmt_close($actualizar_estudiante);
            } catch (Throwable $e) {

                // Deshacer los cambios si ocurre un error.
                mysqli_rollback($conexion);

                $error = "No fue posible actualizar los datos del estudiante.";
            }
        }

        mysqli_stmt_close($verificar);
    }
}
?>

<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <title>Editar Estudiante</title>
    <link rel="icon" type="image/png" href="../../images/EFB.png">
    <style>
        /* --- CONFIGURACIÓN BASE DEL FONDO --- */
        body {
            background-color: #0c0c0c;
            margin: 0;
            padding: 0;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }

        .main-content {
            margin-left: 260px;
            /* Ancho de tu barra lateral */
            width: calc(100% - 260px);
            box-sizing: border-box;
            padding: 2.5rem;
            color: #ffffff;
            min-height: 100vh;
        }

        /* --- HEADER DEL FORMULARIO (IGUAL A AGREGAR.PHP) --- */
        .header-container {
            display: flex;
            align-items: center;
            gap: 1rem;
            margin-bottom: 2rem;
            /* Espacio limpio antes de la tarjeta */
        }

        .header-logo {
            width: 45px;
            height: auto;
        }

        .header-title {
            font-size: 1.8rem;
            font-weight: 600;
            color: #ffffff;
            margin: 0;
            /* Quitamos márgenes por defecto para que alinee perfecto */
        }

        /* --- TARJETA DEL FORMULARIO --- */
        .form-card {
            background-color: #111111;
            padding: 2.5rem;
            border-radius: 8px;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.3);
            max-width: 550px;
        }

        /* --- DISEÑO DE LOS INPUTS Y SELECTS --- */
        .formulario-input {
            width: 100%;
            background-color: #161616;
            border: 1px solid rgba(255, 255, 255, 0.08);
            border-radius: 6px;
            padding: 0.8rem 1rem;
            color: #ffffff;
            font-size: 0.95rem;
            box-sizing: border-box;
            display: block;
            margin-bottom: 1.2rem;
            /* Adiós a los <br> manuales */
            transition: border-color 0.3s, box-shadow 0.3s;
        }

        .formulario-input:focus {
            border-color: #3a7bc8;
            outline: none;
            box-shadow: 0 0 0 3px rgba(58, 123, 200, 0.2);
        }

        /* --- BOTONES DE ACCIÓN --- */
        .boton-input {
            background-color: #3a7bc8;
            color: #ffffff;
            border: none;
            padding: 0.8rem 1.8rem;
            border-radius: 6px;
            font-size: 0.95rem;
            font-weight: 600;
            cursor: pointer;
            transition: background-color 0.2s;
            margin-right: 1rem;
        }

        .boton-input:hover {
            background-color: #2b5f9e;
        }

        .boton-volver {
            color: #888888;
            text-decoration: none;
            font-size: 0.95rem;
            font-weight: 500;
            transition: color 0.2s;
        }

        .boton-volver:hover {
            color: #ff5555;
        }
    </style>


</head>

<body>

    <main class="main-content">

        <div class="background-titulo">
            <div class="header-container">
                <img src="../../images/EFB.png" alt="Logo Escuela de Formación Bíblica" class="header-logo">
                <h1 class="header-title">Editar Estudiante</h1>
            </div>
        </div>
        <!-- Tarjeta contenedora del formulario -->
        <div class="form-card">
            <form method="POST">

                <!-- Agregamos class="formulario-input" a cada campo y quitamos los <br> intermedios -->
                <!-- Nacionalidad del estudiante -->
                <select name="nacionalidad" class="formulario-input" required>
                    <option value="V" <?php if ($estudiante['nacionalidad'] == 'V') {
                                            echo 'selected';
                                        } ?>>Venezolano (V)</option>
                    <option value="E" <?php if ($estudiante['nacionalidad'] == 'E') {
                                            echo 'selected';
                                        } ?>>Extranjero (E)</option>
                </select>

                <!-- Cédula del estudiante -->
                <input type="text" name="cedula" class="formulario-input"
                    placeholder="Cédula de identidad"
                    value="<?php echo htmlspecialchars($estudiante['cedula']); ?>"
                    inputmode="numeric" required>

                <input type="text" name="nombre" class="formulario-input" placeholder="Nombres" value="<?php echo htmlspecialchars($estudiante['nombre']); ?>">

                <input type="text" name="apellido" class="formulario-input" placeholder="Apellido" value="<?php echo htmlspecialchars($estudiante['apellido']); ?>">

                <input type="text" name="email" class="formulario-input" placeholder="Correo Electrónico" value="<?php echo htmlspecialchars($estudiante['email']); ?>">

                <input type="text" name="telefono" class="formulario-input" placeholder="Teléfono" value="<?php echo htmlspecialchars($estudiante['telefono']); ?>">

                <!-- Botonera Final -->
                <button type="submit" class="boton-input">Guardar Cambios</button>
                <a href="listar.php" class="boton-volver">Volver</a>

            </form>
        </div>

    </main>

    <!-- Librería para mostrar alertas personalizadas -->
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

    <script>
        // Mostrar un mensaje si ocurre algún error.
        <?php if (!empty($error)) { ?>
            Swal.fire({
                title: 'No se pudieron guardar los cambios',
                text: <?php echo json_encode($error); ?>,
                icon: 'error',
                background: '#111827',
                color: '#ffffff',
                confirmButtonText: 'Entendido',
                confirmButtonColor: '#3a7bc8'
            });
        <?php } ?>

        // Mostrar un mensaje cuando se guardan los cambios.
        <?php if (!empty($exito)) { ?>
            Swal.fire({
                title: '¡Datos actualizados!',
                text: <?php echo json_encode($exito); ?>,
                icon: 'success',
                background: '#111827',
                color: '#ffffff',
                confirmButtonText: 'Aceptar',
                confirmButtonColor: '#3a7bc8'
            });
        <?php } ?>
    </script>


</body>

</html>