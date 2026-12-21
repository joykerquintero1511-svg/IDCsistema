    <?php

    require_once '../../conexion.php';

    if (!isset($_GET['id_inscripcion'])) {
        die("No se recibió la inscripción.");
    }

    $id_inscripcion = intval($_GET['id_inscripcion']); // Convierte el dato recibido por URL a número entero.
    $estado = isset($_GET['estado']) ? $_GET['estado'] : "";
    $nivel = isset($_GET['nivel']) ? $_GET['nivel'] : "";
    $anio = isset($_GET['anio']) ? $_GET['anio'] : "";
    $mes = isset($_GET['mes']) ? $_GET['mes'] : "";
    $periodo = isset($_GET['periodo']) ? intval($_GET['periodo']) : "";


    $consulta = "
    SELECT
        inscripciones.id_estudiante,
        personas.cedula,
        personas.nacionalidad,
        personas.nombre,
        personas.apellido,
        personas.genero,
        personas.telefono,
        personas.direccion,
        personas.contacto_emergencia,
        estudiantes.email,
        estudiantes.nivel_instruccion,
        niveles.nivel_academico,
        periodos_academicos.nombre_periodo,
        inscripciones.estado,
        inscripciones.fecha_inscripcion
    FROM inscripciones
    INNER JOIN estudiantes
        ON inscripciones.id_estudiante = estudiantes.id_estudiante
    INNER JOIN personas
        ON estudiantes.id_persona = personas.id_persona
    INNER JOIN niveles
        ON inscripciones.id_nivel = niveles.id_nivel
    LEFT JOIN periodos_academicos
        ON inscripciones.id_periodo = periodos_academicos.id_periodo
    WHERE inscripciones.id_inscripcion = $id_inscripcion
";

    $resultado = $conexion->query($consulta);

    if (!$resultado) {
        die("Error en la consulta: " . $conexion->error);
    }

    $fila = $resultado->fetch_assoc();

    if (!$fila) {
        die("No se encontró información para esta inscripción.");
    }

    // Buscar historial completo de inscripciones del estudiante
    $id_estudiante = $fila['id_estudiante'];

    $consulta_historial = "
    SELECT
        inscripciones.id_inscripcion,
        niveles.nivel_academico,
        periodos_academicos.nombre_periodo,
        inscripciones.fecha_inscripcion,
        inscripciones.estado
    FROM inscripciones
    INNER JOIN niveles
        ON inscripciones.id_nivel = niveles.id_nivel
    LEFT JOIN periodos_academicos
        ON inscripciones.id_periodo = periodos_academicos.id_periodo
    WHERE inscripciones.id_estudiante = $id_estudiante
    ORDER BY inscripciones.estado DESC,
        inscripciones.fecha_inscripcion DESC,
        inscripciones.id_inscripcion DESC
";

    $resultado_historial = $conexion->query($consulta_historial);

    if (!$resultado_historial) {
        die("Error en la consulta del historial: " . $conexion->error);
    }

    ?>

    <!DOCTYPE html>
    <html lang="es">

    <head>
        <meta charset="UTF-8">
        <title>Detalle del Estudiante</title>

        <link rel="icon" href="../../images/EFB.png" type="image/png">


        <style>
            * {
                box-sizing: border-box;
            }

            body {
                font-family: 'Segoe UI', Arial, sans-serif;
                background: #eef1f5;
                color: #1e293b;
                margin: 0;
                padding: 20px 16px;
            }

            .detalle-card {
                background: #ffffff;
                border: 1px solid #dce4ef;
                border-radius: 14px;
                padding: 24px 30px;
                max-width: 1200px;
                margin: 0 auto;
                box-shadow: 0 8px 28px rgba(20, 45, 80, 0.07);
            }

            h1 {
                color: #123866;
                font-size: 27px;
                margin: 0 0 30px;
                padding-bottom: 20px;
                border-bottom: 2px solid #e7edf5;
            }

            h2 {
                color: #123866;
                font-size: 19px;
                margin: 30px 0 18px;
            }

            .dato {
                display: flex;
                align-items: flex-start;
                gap: 16px;
                padding: 11px 14px;
                margin-bottom: 3px;
                border-bottom: 1px solid #edf1f6;
                border-radius: 5px;
            }

            .dato:nth-of-type(even) {
                background: #f8fafd;
            }

            .etiqueta {
                width: 225px;
                flex-shrink: 0;
                font-size: 14px;
                font-weight: 600;
                color: #244a76;
            }

            .valor {
                flex: 1;
                font-size: 14px;
                color: #253447;
                overflow-wrap: anywhere;
            }

            table {
                width: 100%;
                border-collapse: collapse;
                font-size: 14px;
            }

            thead {
                background: #174675;
                color: #ffffff;
            }

            th {
                font-weight: 600;
            }

            th,
            td {
                padding: 13px 12px !important;
            }

            tbody tr:nth-child(even) {
                background: #f5f8fc;
            }

            tbody tr:hover {
                background: #edf4fd;
            }

            .btn-reiniciar,
            .btn-volver {
                display: inline-block;
                margin-top: 18px;
                padding: 12px 18px;
                border-radius: 7px;
                text-decoration: none;
                font-size: 13px;
                font-weight: 600;
                transition: background 0.2s ease;
            }

            .btn-reiniciar {
                background: #0878e8;
                color: #ffffff;
            }

            .btn-reiniciar:hover {
                background: #005cba;
            }

            .btn-volver {
                background: #243447;
                color: #ffffff;
                margin-left: 8px;
            }

            .btn-volver:hover {
                background: #142235;
            }

            @media (max-width: 650px) {
                body {
                    padding: 15px 10px;
                }

                .detalle-card {
                    padding: 22px 16px;
                }

                .dato {
                    flex-direction: column;
                    gap: 5px;
                }

                .etiqueta {
                    width: 100%;
                }

                .btn-reiniciar,
                .btn-volver {
                    margin-left: 0;
                    width: 100%;
                    text-align: center;
                }
            }


            /* Tema oscuro institucional EFB */

            body {
                background: #071725;
                color: #e8f1f8;
            }

            .detalle-card {
                background: #10283e;
                border: 1px solid #1e3d55;
                box-shadow: 0 8px 28px rgba(0, 0, 0, 0.18);
            }

            h1,
            h2 {
                color: #ffffff;
            }

            h1 {
                border-bottom-color: #29465c;
            }

            .dato {
                border-bottom-color: #29465c;
            }

            .dato:nth-of-type(even) {
                background: #163249;
            }

            .etiqueta {
                color: #b8d4e8;
            }

            .valor {
                color: #ffffff;
            }

            table {
                color: #e8f1f8;
            }

            thead {
                background: #1c4058;
                color: #ffffff;
            }

            th,
            td {
                border-bottom: 1px solid #29465c;
            }

            tbody tr:nth-child(even) {
                background: #163249;
            }

            tbody tr:hover {
                background: #20425d;
            }

            .btn-reiniciar {
                background: #008cff;
                color: #ffffff;
            }

            .btn-reiniciar:hover {
                background: #0072d4;
            }

            .btn-volver {
                background: #243d52;
                color: #ffffff;
            }

            .btn-volver:hover {
                background: #31536e;
            }


            /* Secciones de información */

            .titulo-seccion {
                color: #ffffff;
                font-size: 18px;
                font-weight: 600;
                margin: 28px 0 16px;
                padding-bottom: 10px;
                border-bottom: 1px solid #29465c;
            }

            .datos-grid {
                display: grid;
                grid-template-columns: repeat(3, minmax(0, 1fr));
                gap: 8px 14px;
            }

            @media (max-width: 900px) {
                .datos-grid {
                    grid-template-columns: repeat(2, minmax(0, 1fr));
                }
            }

            .datos-grid .dato {
                display: flex;
                flex-direction: column;
                gap: 5px;
                padding: 8px 12px;
                margin: 0;
                background: #163249;
                border: 1px solid #29465c;
                border-radius: 7px;
            }

            .datos-grid .etiqueta {
                width: 100%;
                font-size: 12px;
                color: #a9bfd2;
            }

            .datos-grid .valor {
                font-size: 14px;
                color: #ffffff;
            }

            @media (max-width: 650px) {
                .datos-grid {
                    grid-template-columns: 1fr;
                }
            }


            /* AJUSTES FINALES - FICHA DEL ESTUDIANTE */


            body {
                padding: 12px 16px;
            }

            .detalle-card {
                width: 100%;
                max-width: 1200px;
                margin: 0 auto;
                padding: 12px 22px;
            }

            .detalle-card h1 {
                font-size: 24px;
                margin: 0 0 8px;
                padding-bottom: 8px;
            }

            .titulo-seccion {
                font-size: 17px;
                margin: 10px 0 6px;
                padding-bottom: 6px;
            }

            .datos-grid {
                display: grid;
                grid-template-columns: repeat(3, minmax(0, 1fr));
                gap: 5px 12px;
            }

            .datos-grid .dato {
                padding: 5px 10px;
                gap: 3px;
                min-height: 0;
            }


            .datos-grid .etiqueta {
                font-size: 12px;
            }

            .datos-grid .valor {
                font-size: 13px;
            }

            .detalle-card table {
                font-size: 12px;
            }

            .detalle-card th,
            .detalle-card td {
                padding: 8px 10px !important;
            }

            .btn-reiniciar,
            .btn-volver {
                margin-top: 12px;
                padding: 9px 14px;
            }

            @media (max-width: 900px) {
                .datos-grid {
                    grid-template-columns: repeat(2, minmax(0, 1fr));
                }
            }

            @media (max-width: 650px) {
                .detalle-card {
                    padding: 16px 12px;
                }

                .datos-grid {
                    grid-template-columns: 1fr;
                }
            }
        </style>

    </head>

    <body>

        <div class="detalle-card">

            <h1>Detalle del Estudiante</h1>

            <h2 class="titulo-seccion">Datos personales</h2>
            <div class="datos-grid">

                <div class="dato">
                    <div class="etiqueta">Período académico:</div>
                    <div class="valor">
                        <?php
                        if (!empty($fila['nombre_periodo'])) {
                            echo htmlspecialchars($fila['nombre_periodo']);
                        } else {
                            echo "Sin período registrado";
                        }
                        ?>
                    </div>
                </div>

                <div class="dato">
                    <div class="etiqueta">Nacionalidad:</div>
                    <div class="valor"><?php echo htmlspecialchars($fila['nacionalidad']); ?></div>
                </div>

                <!-- Mostrar la cédula del estudiante -->
                <div class="dato">
                    <div class="etiqueta">Cédula:</div>
                    <div class="valor"><?php echo htmlspecialchars($fila['cedula']); ?></div>
                </div>

                <div class="dato">
                    <div class="etiqueta">Nombre:</div>
                    <div class="valor"><?php echo htmlspecialchars(ucwords(strtolower($fila['nombre']))); ?></div>
                </div>

                <div class="dato">
                    <div class="etiqueta">Apellido:</div>
                    <div class="valor"><?php echo htmlspecialchars(ucwords(strtolower($fila['apellido']))); ?></div>
                </div>

                <div class="dato">
                    <div class="etiqueta">Género:</div>
                    <div class="valor">
                        <?php
                        if (!empty($fila['genero'])) {
                            echo htmlspecialchars($fila['genero']);
                        } else {
                            echo "No registrado";
                        }
                        ?>
                    </div>
                </div>

                <div class="dato">
                    <div class="etiqueta">Teléfono:</div>
                    <div class="valor">
                        <?php
                        if (!empty($fila['telefono'])) {
                            echo htmlspecialchars($fila['telefono']);
                        } else {
                            echo "No registrado";
                        }
                        ?>
                    </div>
                </div>

                <div class="dato">
                    <div class="etiqueta">Dirección:</div>
                    <div class="valor">
                        <?php
                        if (!empty($fila['direccion'])) {
                            echo htmlspecialchars($fila['direccion']);
                        } else {
                            echo "No registrada";
                        }
                        ?>
                    </div>
                </div>

                <div class="dato">
                    <div class="etiqueta">Contacto emergencia:</div>
                    <div class="valor">
                        <?php
                        if (!empty($fila['contacto_emergencia'])) {
                            echo htmlspecialchars($fila['contacto_emergencia']);
                        } else {
                            echo "No registrado";
                        }
                        ?>
                    </div>
                </div>

                <div class="dato">
                    <div class="etiqueta">Correo:</div>
                    <div class="valor">
                        <?php
                        if (!empty($fila['email'])) {
                            echo htmlspecialchars($fila['email']);
                        } else {
                            echo "No registrado";
                        }
                        ?>
                    </div>
                </div>
            </div>

            <h2 class="titulo-seccion">Información académica</h2>

            <div class="datos-grid">
                <div class="dato">
                    <div class="etiqueta">Nivel de instrucción:</div>
                    <div class="valor">
                        <?php
                        if (!empty($fila['nivel_instruccion'])) {
                            echo htmlspecialchars($fila['nivel_instruccion']);
                        } else {
                            echo "No registrado";
                        }
                        ?>
                    </div>
                </div>

                <div class="dato">
                    <div class="etiqueta">Fecha de inscripción:</div>
                    <div class="valor"><?php echo htmlspecialchars($fila['fecha_inscripcion']); ?></div>
                </div>

                <div class="dato">
                    <div class="etiqueta">Nivel académico:</div>
                    <div class="valor"><?php echo htmlspecialchars($fila['nivel_academico']); ?></div>
                </div>

                <div class="dato">
                    <div class="etiqueta">Estado:</div>
                    <div class="valor">
                        <?php
                        if ($fila['estado'] == 1) {
                            echo "<span style='color:gold;font-weight:bold;'>Activo</span>";
                        } else {
                            echo "<span style='color:red;font-weight:bold;'>Inactivo</span>";
                        }
                        ?>
                    </div>
                </div>
            </div>

            <h2 class="titulo-seccion">Historial académico</h2>

            <?php if ($resultado_historial->num_rows > 0): ?>

                <div style="overflow-x: auto;">
                    <table style="width: 100%; border-collapse: collapse;">

                        <thead>
                            <tr>
                                <th style="text-align: left; padding: 12px; border-bottom: 2px solid #eaeaea;">
                                    Nivel
                                </th>
                                <th style="text-align: left; padding: 12px; border-bottom: 2px solid #eaeaea;">
                                    Período académico
                                </th>
                                <th style="text-align: left; padding: 12px; border-bottom: 2px solid #eaeaea;">
                                    Fecha de inscripción
                                </th>
                                <th style="text-align: left; padding: 12px; border-bottom: 2px solid #eaeaea;">
                                    Estado
                                </th>
                            </tr>
                        </thead>

                        <tbody>

                            <?php while ($historial = $resultado_historial->fetch_assoc()): ?>

                                <tr>
                                    <td style="padding: 12px; border-bottom: 1px solid #eeeeee;">
                                        <?php echo htmlspecialchars($historial['nivel_academico']); ?>
                                    </td>

                                    <td style="padding: 12px; border-bottom: 1px solid #eeeeee;">
                                        <?php
                                        if (!empty($historial['nombre_periodo'])) {
                                            echo htmlspecialchars($historial['nombre_periodo']);
                                        } else {
                                            echo "Sin período registrado";
                                        }
                                        ?>
                                    </td>

                                    <td style="padding: 12px; border-bottom: 1px solid #eeeeee;">
                                        <?php echo htmlspecialchars($historial['fecha_inscripcion']); ?>
                                    </td>

                                    <td style="padding: 12px; border-bottom: 1px solid #eeeeee;">

                                        <?php if ($historial['estado'] == 1): ?>

                                            <span style="color: gold; font-weight: bold;">
                                                Activo
                                            </span>

                                        <?php else: ?>

                                            <span style="color: red; font-weight: bold;">
                                                Inactivo
                                            </span>

                                        <?php endif; ?>

                                    </td>

                                </tr>

                            <?php endwhile; ?>

                        </tbody>

                    </table>
                </div>

            <?php else: ?>

                <p>No hay historial académico registrado.</p>

            <?php endif; ?>
            <br>

            <a href="reiniciar_historial.php?id_estudiante=<?php echo $fila['id_estudiante']; ?>&id_inscripcion=<?php echo $id_inscripcion; ?>" class="btn-reiniciar">
                ↻ Reiniciar recorrido académico
            </a>

            <a href="reporte_estudiantes.php?estado=<?php echo $estado; ?>&nivel=<?php echo urlencode($nivel); ?>&anio=<?php echo $anio; ?>&mes=<?php echo $mes; ?>&periodo=<?php echo $periodo; ?>" class="btn-volver">
                ← Volver al reporte
            </a>

        </div>

    </body>

    </html>