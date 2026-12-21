
        <?php
        require_once '../../session-start.php';
        require_once '../../conexion.php';

        // Solo el administrador puede reiniciar recorridos.
        if (!isset($_SESSION['rol']) || $_SESSION['rol'] !== 'admin') {
            http_response_code(403);
            exit('No tienes permiso para realizar esta acción.');
        }

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            http_response_code(405);
            exit('Solicitud no permitida.');
        }

        $id_estudiante = filter_input(INPUT_POST, 'id_estudiante', FILTER_VALIDATE_INT);
        $id_nivel_nuevo = filter_input(INPUT_POST, 'id_nivel_nuevo', FILTER_VALIDATE_INT);

        if (!$id_estudiante || !$id_nivel_nuevo) {
            exit('Los datos recibidos no son válidos.');
        }

        try {
            $conexion->begin_transaction();

            // Comprobar y bloquear el registro del estudiante.
            $consulta = $conexion->prepare(
                "SELECT id_nivel
                FROM estudiantes
                WHERE id_estudiante = ?
                FOR UPDATE"
            );
            $consulta->bind_param('i', $id_estudiante);
            $consulta->execute();
            $estudiante = $consulta->get_result()->fetch_assoc();
            $consulta->close();

            if (!$estudiante) {
                throw new Exception('El estudiante no existe.');
            }

            // Mantener la regla de reiniciar a un nivel anterior.
            if ($id_nivel_nuevo >= (int)$estudiante['id_nivel']) {
                throw new Exception(
                    'Debes seleccionar un nivel anterior al actual.'
                );
            }

            // Comprobar que el nivel de destino existe.
            $consulta = $conexion->prepare(
                "SELECT id_nivel
                FROM niveles
                WHERE id_nivel = ?"
            );
            $consulta->bind_param('i', $id_nivel_nuevo);
            $consulta->execute();
            $nivel = $consulta->get_result()->fetch_assoc();
            $consulta->close();

            if (!$nivel) {
                throw new Exception('El nivel seleccionado no existe.');
            }

            // Obtener el período académico activo.
            $resultado = $conexion->query(
                "SELECT id_periodo
                FROM periodos_academicos
                WHERE estado = 1
                LIMIT 1"
            );

            $periodo = $resultado->fetch_assoc();

            if (!$periodo) {
                throw new Exception('No existe un período académico activo.');
            }

            $id_periodo = (int)$periodo['id_periodo'];

            // 1. Eliminar todas las calificaciones anteriores.
            $consulta = $conexion->prepare(
                "DELETE FROM calificaciones
                WHERE id_estudiante = ?"
            );
            $consulta->bind_param('i', $id_estudiante);
            $consulta->execute();
            $consulta->close();

            // 2. Eliminar todas las asistencias anteriores.
            $consulta = $conexion->prepare(
                "DELETE FROM asistencia
                WHERE id_estudiante = ?"
            );
            $consulta->bind_param('i', $id_estudiante);
            $consulta->execute();
            $consulta->close();

            // 3. Eliminar todas las inscripciones anteriores.
            $consulta = $conexion->prepare(
                "DELETE FROM inscripciones
                WHERE id_estudiante = ?"
            );
            $consulta->bind_param('i', $id_estudiante);
            $consulta->execute();
            $consulta->close();

            // 4. Actualizar el nivel del estudiante.
            $consulta = $conexion->prepare(
                "UPDATE estudiantes
                SET id_nivel = ?
                WHERE id_estudiante = ?"
            );
            $consulta->bind_param(
                'ii',
                $id_nivel_nuevo,
                $id_estudiante
            );
            $consulta->execute();
            $consulta->close();

            // 5. Crear una inscripción nueva en el período activo.
            $token_qr = bin2hex(random_bytes(16));

            $consulta = $conexion->prepare(
                "INSERT INTO inscripciones
            (id_estudiante, id_nivel, id_periodo,
            fecha_inscripcion, estado,
            estatus_presencial, token_qr)
            VALUES (?, ?, ?, NOW(), 1, 'asistido', ?)"
            );


            $consulta->bind_param(
                'iiis',
                $id_estudiante,
                $id_nivel_nuevo,
                $id_periodo,
                $token_qr
            );
            $consulta->execute();

            $id_inscripcion_nueva = $conexion->insert_id;
            $consulta->close();

            // Confirmar únicamente cuando todo haya funcionado.
            $conexion->commit();

            header("Location: detalle_estudiante.php?id_inscripcion=" . $id_inscripcion_nueva);
            exit;
        } catch (Throwable $error) {
            $conexion->rollback();
            error_log('Error al reiniciar recorrido: ' . $error->getMessage());

            http_response_code(500);
            exit('No se pudo completar el reinicio académico. '
                . 'No se aplicaron cambios. Revisa el registro de errores.');
        }
