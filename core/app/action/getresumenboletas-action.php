<?php
header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'No autorizado']);
    exit;
}

try {
    $fecha = isset($_GET['fecha']) && $_GET['fecha'] !== '' ? trim($_GET['fecha']) : date('Y-m-d');
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha)) {
        $dt = DateTime::createFromFormat('d/m/Y', $fecha);
        $fecha = $dt ? $dt->format('Y-m-d') : date('Y-m-d');
    }

    $boletas = ResumenBoletaData::getBoletasPorFecha($fecha);
    $historial = ResumenBoletaData::getHistorialResumenes(25);

    // Calcular días transcurridos desde fecha de emisión
    $dtEmi = new DateTime($fecha);
    $dtHoy = new DateTime(date('Y-m-d'));
    $diasTranscurridos = (int)$dtEmi->diff($dtHoy)->format('%r%a');

    echo json_encode([
        'success'            => true,
        'fecha'              => $fecha,
        'dias_transcurridos' => $diasTranscurridos,
        'boletas'            => $boletas,
        'historial'          => $historial
    ]);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ]);
}
exit;
