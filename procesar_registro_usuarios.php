<?php
require_once("conexion.php");
require_once("mailer.php");
require_once("mensaje_sistema.php");

if ($_SERVER["REQUEST_METHOD"] == "POST") {

    // 1. CAPTURA Y SANITIZACIÓN DE DATOS
    // Preparar el nombre para guardarlo en la base de datos (Formato Nombre Propio)
    $nombre = trim($_POST['nombre'] ?? '');
    $nombre = preg_replace('/\s+/', ' ', $nombre);
    $nombre = mb_convert_case(mb_strtolower($nombre, 'UTF-8'), MB_CASE_TITLE, 'UTF-8');
    $nombre = mysqli_real_escape_string($conexion, $nombre);

    // Preparar el correo
    $email_raw = strtolower(trim($_POST['email'] ?? ''));

    if (!filter_var($email_raw, FILTER_VALIDATE_EMAIL)) {
        AlertaSistema::mostrar(
            'error',
            'Correo Inválido',
            'El formato del correo electrónico ingresado no es válido. Por favor, verifícalo e inténtalo nuevamente.',
            'registro_usuarios.php',
            'Volver al Registro'
        );
    }

    $email = mysqli_real_escape_string($conexion, $email_raw);
    
    $password_plana = $_POST['password'] ?? '';
    $rol = $_POST['rol'] ?? '';
    $codigo = isset($_POST['codigo_autorizacion']) ? $_POST['codigo_autorizacion'] : '';
    $id_nivel = (isset($_POST['id_nivel']) && !empty($_POST['id_nivel'])) ? intval($_POST['id_nivel']) : null;

    // 2. SEGURIDAD (Solo para Profesores y Admin)
    $clave_secreta_profesor = "TITO_2_7-8";
    $clave_secreta_admin = "1PEDRO_4_10";

    if ($rol == 'profesor' && $codigo !== $clave_secreta_profesor) {
        AlertaSistema::mostrar(
            'error',
            'Acceso Denegado',
            'La Clave de Autorización para el rol de Profesor es incorrecta.',
            'registro_usuarios.php',
            'Volver al Registro'
        );
    } elseif ($rol == 'admin' && $codigo !== $clave_secreta_admin) {
        AlertaSistema::mostrar(
            'error',
            'Acceso Denegado',
            'La Clave de Autorización para el rol de Administrador es incorrecta.',
            'registro_usuarios.php',
            'Volver al Registro'
        );
    }

    // 3. VERIFICAR DUPLICADOS EN USUARIOS
    $check_email = mysqli_query($conexion, "SELECT id_usuario FROM usuarios WHERE email = '$email' LIMIT 1");
    if ($check_email && mysqli_num_rows($check_email) > 0) {
        AlertaSistema::mostrar(
            'advertencia',
            'Correo ya Registrado',
            'Este correo electrónico ya posee una cuenta activa o pendiente en el sistema. Intenta iniciar sesión.',
            'login.php',
            'Ir al Login'
        );
    }

    // VERIFICAR QUE EL ESTUDIANTE SE ENCUENTRE PREVIAMENTE INSCRITO
    if ($rol === 'estudiante' || $rol === 'alumno') {
        $sql_buscar_estudiante = "
            SELECT id_estudiante
            FROM estudiantes
            WHERE email = '$email'
            LIMIT 1
        ";

        $resultado_estudiante = mysqli_query($conexion, $sql_buscar_estudiante);

        if (!$resultado_estudiante || mysqli_num_rows($resultado_estudiante) == 0) {
            AlertaSistema::mostrar(
                'advertencia',
                'Inscripción Requerida',
                'No existe una inscripción asociada a este correo electrónico. Primero debes completar el proceso de inscripción en la escuela.',
                'inscripcion.php',
                'Ir a Inscripciones'
            );
        }
    }

    // 4. ENCRIPTACIÓN DE CONTRASEÑA
    $password_hash = password_hash($password_plana, PASSWORD_BCRYPT);

    // GENERACIÓN DE TOKEN Y EXPIRACIÓN
    $token = bin2hex(random_bytes(32)); // Token criptográfico único
    $token_expiracion = date("Y-m-d H:i:s", strtotime("+24 hours")); // Expira en 24h

    // 5. INSERCIÓN EN LA TABLA USUARIOS
    $sql = "INSERT INTO usuarios (usuario, email, contraseña, rol, estado, verificado, token, token_expiracion) 
            VALUES ('$nombre', '$email', '$password_hash', '$rol', 'activo', 0, '$token', '$token_expiracion')";

    if (mysqli_query($conexion, $sql)) {
        $nuevo_id = mysqli_insert_id($conexion); // Guardamos el ID insertado

        // 6. REGISTRO ESPECÍFICO SEGÚN EL ROL
        if ($rol === 'profesor') {
            $partes_nombre = explode(' ', trim($nombre), 2);
            $primer_nombre = mysqli_real_escape_string($conexion, $partes_nombre[0]);
            $apellido = isset($partes_nombre[1]) ? mysqli_real_escape_string($conexion, $partes_nombre[1]) : '';

            $val_nivel = $id_nivel ? $id_nivel : "NULL";

            $sql_prof = "
                INSERT INTO profesores (nombre, apellido, id_usuario, id_nivel)
                VALUES ('$primer_nombre', '$apellido', '$nuevo_id', $val_nivel)
            ";

            mysqli_query($conexion, $sql_prof);

            if ($id_nivel) {
                $id_prof_insertado = mysqli_insert_id($conexion);
                @mysqli_query($conexion, "INSERT INTO profesor_nivel (id_profesor, id_nivel) VALUES ($id_prof_insertado, $id_nivel)");
            }
        }

        // 7. DISPARAR EL CORREO DE VERIFICACIÓN
        $enlace = "http://localhost/IDCsistema/verificar.php?token=" . $token;
        
        $asunto = "Verifica tu cuenta - Escuela de Formación Bíblica";
        $cuerpo = "
            <div style='font-family: Arial, sans-serif; color: #333; padding: 20px; max-width: 600px; margin: auto; border: 1px solid #eee; border-radius: 8px;'>
                <h2 style='color: #0b2545; text-align: center;'>¡Bienvenido a la Escuela de Formación Bíblica! 🎓</h2>
                <p>Hola <strong>$nombre</strong>,</p>
                <p>Nos alegra mucho tu registro en nuestro sistema. Para completar tu acceso y activar tu cuenta, por favor haz clic en el siguiente botón:</p>
                <p style='text-align: center; margin: 30px 0;'>
                    <a href='$enlace' style='background-color: #0b2545; color: #ffffff; padding: 12px 25px; text-decoration: none; border-radius: 5px; font-weight: bold; display: inline-block;'>Verificar Mi Correo</a>
                </p>
                <p>Si el botón no funciona, copia y pega el siguiente enlace en tu navegador:</p>
                <p><a href='$enlace' style='color: #0066cc;'>$enlace</a></p>
                <hr style='border: none; border-top: 1px solid #ddd; margin: 20px 0;'>
                <p style='font-size: 12px; color: #777;'>Este enlace expirará en 24 horas por razones de seguridad. Si no solicitaste esta cuenta, puedes ignorar este correo.</p>
            </div>
        ";

        // Envío mediante la función validada de mailer.php
        $correo_enviado = enviarCorreo($email_raw, $asunto, $cuerpo);
        $email_mostrar = htmlspecialchars($email_raw);

        if ($correo_enviado === true) {
            AlertaSistema::mostrar(
                'exito',
                '¡Registro Exitoso!',
                "Hemos enviado un correo de verificación a <strong>{$email_mostrar}</strong>. Por favor revisa tu bandeja de entrada o spam para activar tu cuenta.",
                'login.php',
                'Ir al Login'
            );
        } else {
            AlertaSistema::mostrar(
                'advertencia',
                'Registro Guardado con Observación',
                'Tu usuario se creó correctamente, pero no pudimos enviar el correo de activación automáticamente. Contacta a la administración.',
                'login.php',
                'Ir al Login'
            );
        }

    } else {
        AlertaSistema::mostrar(
            'error',
            'Error al Registrar Usuario',
            'Ocurrió un problema técnico al guardar tu cuenta en la base de datos. Inténtalo nuevamente.',
            'registro_usuarios.php',
            'Volver al Registro'
        );
    }
} else {
    AlertaSistema::mostrar(
        'error',
        'Acceso No Permitido',
        'No puedes acceder directamente a este archivo sin enviar el formulario de registro.',
        'registro_usuarios.php',
        'Ir al Registro'
    );
}
?>