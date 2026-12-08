<?php
class AlertaSistema {
    public static function mostrar($tipo, $titulo, $mensaje, $url_boton = 'index.php', $texto_boton = 'Volver al inicio', $ruta_base = '') {
        $estilos = [
            'exito' => [
                'color' => '#10b981',
                'borde' => 'rgba(16, 185, 129, 0.45)',
                'fondo_badge' => 'rgba(16, 185, 129, 0.14)',
                'icono' => '✓',
                'btn' => '#245285'
            ],
            'error' => [
                'color' => '#ef4444',
                'borde' => 'rgba(239, 68, 68, 0.45)',
                'fondo_badge' => 'rgba(239, 68, 68, 0.14)',
                'icono' => '✕',
                'btn' => '#3b82f6'
            ],
            'advertencia' => [
                'color' => '#f59e0b',
                'borde' => 'rgba(245, 158, 11, 0.45)',
                'fondo_badge' => 'rgba(245, 158, 11, 0.14)',
                'icono' => '!',
                'btn' => '#3b82f6'
            ],
            'info' => [
                'color' => '#38bdf8',
                'borde' => 'rgba(56, 189, 248, 0.45)',
                'fondo_badge' => 'rgba(56, 189, 248, 0.14)',
                'icono' => 'i',
                'btn' => '#245285'
            ]
        ];

        $cfg = $estilos[$tipo] ?? $estilos['info'];
        $logo = htmlspecialchars($ruta_base . 'images/EFB.png');
        $titulo_seguro = htmlspecialchars($titulo);
        $url_segura = htmlspecialchars($url_boton);
        $btn_seguro = htmlspecialchars($texto_boton);

        echo "<!DOCTYPE html>
<html lang='es'>
<head>
    <meta charset='UTF-8'>
    <meta name='viewport' content='width=device-width, initial-scale=1.0'>
    <title>{$titulo_seguro} - EFB</title>
    <link rel='icon' type='image/png' href='{$logo}'>
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body {
            background-color: #0c0c0c;
            color: #ffffff;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            min-height: 100vh;
            display: flex;
            justify-content: center;
            align-items: center;
            padding: 20px;
        }
        .card-efb {
            background-color: #111111;
            border: 1px solid {$cfg['borde']};
            border-radius: 10px;
            padding: 36px 28px;
            max-width: 440px;
            width: 100%;
            text-align: center;
            box-shadow: 0 12px 30px rgba(0, 0, 0, 0.8);
        }
        .logo-efb {
            max-width: 85px;
            height: auto;
            margin-bottom: 14px;
        }
        .badge-efb {
            width: 52px;
            height: 52px;
            border-radius: 50%;
            background-color: {$cfg['fondo_badge']};
            border: 2px solid {$cfg['color']};
            color: {$cfg['color']};
            font-size: 22px;
            font-weight: bold;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 16px auto;
        }
        .titulo-efb {
            color: {$cfg['color']};
            font-size: 21px;
            margin-bottom: 10px;
        }
        .texto-efb {
            color: #cbd5e1;
            font-size: 15px;
            line-height: 1.5;
            margin-bottom: 24px;
        }
        .btn-efb {
            display: block;
            width: 100%;
            padding: 12px 18px;
            background-color: {$cfg['btn']};
            color: #ffffff;
            text-decoration: none;
            border-radius: 6px;
            font-weight: bold;
            font-size: 14px;
            transition: opacity 0.2s ease;
        }
        .btn-efb:hover {
            opacity: 0.9;
        }
    </style>
</head>
<body>
    <div class='card-efb'>
        <img src='{$logo}' alt='Logo EFB' class='logo-efb'>
        <div class='badge-efb'>{$cfg['icono']}</div>
        <h2 class='titulo-efb'>{$titulo_seguro}</h2>
        <p class='texto-efb'>{$mensaje}</p>
        <a href='{$url_segura}' class='btn-efb'>{$btn_seguro}</a>
    </div>
</body>
</html>";
        exit;
    }
}
?>