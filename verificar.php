<?php
require_once("conexion.php");
require_once("mensaje_sistema.php");

if (isset($_GET['token']) && trim($_GET['token']) !== '') {
    $token = mysqli_real_escape_string($conexion, trim($_GET['token']));
    
    // Buscamos si existe un usuario con ese token
    $query = "SELECT id_usuario, token_expiracion, verificado FROM usuarios WHERE token = '$token' LIMIT 1";
    $resultado = mysqli_query($conexion, $query);

    if ($resultado && mysqli_num_rows($resultado) > 0) {
        $row = mysqli_fetch_assoc($resultado);
        
        // 1. Si ya estaba verificado antes
        if ($row['verificado'] == 1) {
            AlertaSistema::mostrar(
                'info',
                'Cuenta ya verificada',
                'Tu cuenta ya había sido verificada anteriormente. Puedes acceder directamente con tus credenciales.',
                'login.php',
                'Ir al Login'
            );
        }

        // 2. Validar si el token expiró (comparando con la fecha actual)
        $fecha_actual = date("Y-m-d H:i:s");
        if ($fecha_actual > $row['token_expiracion']) {
            AlertaSistema::mostrar(
                'advertencia',
                'Enlace expirado',
                'El enlace de verificación ha caducado (dura 24 horas por seguridad). Por favor, regístrate nuevamente.',
                'registro_usuarios.php',
                'Registrarse de nuevo'
            );
        }

        // 3. Si todo está perfecto, activamos la cuenta y borramos el token usado
        $id_usuario = intval($row['id_usuario']);
        $update = "UPDATE usuarios SET verificado = 1, token = NULL, token_expiracion = NULL WHERE id_usuario = $id_usuario";
        
        if (mysqli_query($conexion, $update)) {
            AlertaSistema::mostrar(
                'exito',
                '¡Correo verificado con éxito!',
                'Tu cuenta ha sido activada correctamente en la Escuela de Formación Bíblica.',
                'login.php',
                'Iniciar Sesión'
            );
        } else {
            AlertaSistema::mostrar(
                'error',
                'Error en el sistema',
                'Ocurrió un problema al activar tu cuenta en la base de datos. Inténtalo más tarde.',
                'index.php',
                'Volver al Inicio'
            );
        }

    } else {
        // 4. Token inexistente o ya consumido
        AlertaSistema::mostrar(
            'error',
            'Enlace inválido o utilizado',
            'Este token de verificación no es válido o ya fue utilizado anteriormente.',
            'login.php',
            'Ir al Login'
        );
    }
} else {
    // 5. Acceso directo sin parámetro ?token=
    AlertaSistema::mostrar(
        'error',
        'Token no proporcionado',
        'No se recibió ningún código de verificación en el enlace.',
        'index.php',
        'Volver al Inicio'
    );
}
?>