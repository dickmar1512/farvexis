<?php
header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'No autorizado']);
    exit;
}

try {
    $rawInput = file_get_contents('php://input');
    $payload = json_decode($rawInput, true);
    if (!is_array($payload)) {
        $payload = $_POST;
    }

    $items = $payload['items'] ?? [];
    if (is_string($items)) {
        $items = json_decode($items, true) ?: [];
    }

    $modo = isset($payload['modo']) && in_array($payload['modo'], ['sunat', 'sfs'], true)
        ? $payload['modo']
        : 'sunat';

    $resultado = ResumenBoletaData::generarYEnviarResumen($items, $_SESSION['user_id'], $modo);

    if ($modo === 'sfs') {
        $mensaje = 'Archivos planos (.rdi y .trd) generados correctamente en sfs/DATA/.';
    } elseif ($resultado['estado_sunat'] === 'aceptado') {
        $mensaje = 'Resumen Diario enviado y aceptado por SUNAT: ' . ($resultado['cdr_descripcion'] ?: 'OK');
    } elseif ($resultado['estado_sunat'] === 'procesando') {
        $mensaje = 'Resumen Diario enviado a SUNAT (Ticket: ' . $resultado['ticket'] . '). En proceso de validación.';
    } else {
        $mensaje = $resultado['cdr_descripcion'] ?: 'Resumen Diario procesado con observaciones.';
    }

    echo json_encode([
        'success' => true,
        'resumen' => $resultado,
        'message' => $mensaje
    ]);
} catch (Exception $e) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ]);
}
exit;
