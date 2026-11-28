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

    $resumenId = intval($payload['resumen_id'] ?? ($_GET['resumen_id'] ?? 0));
    if ($resumenId <= 0) {
        throw new Exception('ID de resumen inválido.');
    }

    $resultado = ResumenBoletaData::consultarTicketResumen($resumenId);

    echo json_encode([
        'success'   => true,
        'resultado' => $resultado,
        'message'   => $resultado['cdr_descripcion'] ?: 'Estado del ticket actualizado.'
    ]);
} catch (Exception $e) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ]);
}
exit;
