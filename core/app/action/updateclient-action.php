<?php
header('Content-Type: application/json');
// Recibir y decodificar los datos JSON
$data = json_decode(file_get_contents("php://input"), true);

if (!empty($data)) {
    $tipo = $data["optTipoPersona"] ?? 3;
    $clientId = intval($data["client_id"] ?? 0);

    if ($clientId <= 0) {
        echo json_encode(["success" => false, "message" => "ID de cliente inválido"]);
        exit;
    }

    $client = new PersonData();
    $client->id = $clientId;

    if ($tipo == 3) {
        $client->tipo_documento_id = isset($data["tipo_documento_id"]) ? (int)$data["tipo_documento_id"] : 1;
        $client->numero_documento = trim($data["dni"] ?? $data["numero_documento"] ?? "");
        $client->ruc = trim($data["ruc"] ?? "");
        $client->name = trim($data["name"] ?? "");
        $client->lastname = trim($data["lastname"] ?? "");
    } else {
        $client->tipo_documento_id = 6;
        $client->numero_documento = trim($data["ruc"] ?? "");
        $client->ruc = trim($data["ruc"] ?? "");
        $client->name = trim($data["razon_social"] ?? "");
        $client->lastname = "";
    }

    if (empty($client->numero_documento)) {
        echo json_encode(["success" => false, "message" => "El número de documento es obligatorio"]);
        exit;
    }

    // Validar si otro cliente ya tiene este documento
    $existDoc = PersonData::verificar_persona($client->numero_documento, 1);
    if ($existDoc != null && (int)$existDoc->id !== $clientId) {
        echo json_encode(["success" => false, "message" => "Ya existe otro cliente con el documento " . $client->numero_documento]);
        exit;
    }

    // Validar si otro cliente ya tiene este RUC opcional
    if (!empty($client->ruc) && $client->ruc !== $client->numero_documento) {
        $existRuc = PersonData::verificar_persona($client->ruc, 1);
        if ($existRuc != null && (int)$existRuc->id !== $clientId) {
            echo json_encode(["success" => false, "message" => "Ya existe otro cliente con el RUC " . $client->ruc]);
            exit;
        }
    }
    
    $client->company = "";
    $client->address1 = trim($data["address1"] ?? "");
    $client->ubigeo = trim($data["ubigeo"] ?? "");
    $client->email1 = trim($data["email1"] ?? "");
    $client->phone1 = trim($data["phone1"] ?? "");
    $client->tipo_persona = $tipo;

    $client->update_client();
    
    echo json_encode(["success" => true]);
    exit;
}

echo json_encode(["success" => false, "message" => "No se recibieron datos"]);
exit;

?>