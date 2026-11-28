<?php
header('Content-Type: application/json');

$sd = $_GET["sd"] ?? '';
$ed = $_GET["ed"] ?? '';
$userId = $_GET["userId"] ?? 0;

if(empty($sd) || empty($ed)){
    echo json_encode(["success" => false, "message" => "Puede ser que no seleccionó un rango de fechas, o el rango seleccionado es incorrecto."]);
    exit;
}

$operations = SellData::getAllByDateOpProductos($sd, $ed, 2, $userId);
$admin = UserData::getById($_SESSION["user_id"])->is_admin;

$data = [];
$total = 0;
$tc = 0;
$i = 1;

foreach($operations as $operation){
    $usuario = UserData::getById($operation->user_id);
    
    // Solución al Warning: Si el producto es null, price_in será 0
    $objProd = ProductData::getById($operation->product_id);
    $price_in = $objProd ? $objProd->price_in : 0;
    
    $tc += $operation->q * $price_in;
    $importe = $operation->q * $operation->prec_alt;
    $total += $importe;

    $data[] = [
        "index" => $i++,
        "q" => $operation->q,
        "prod" => $operation->prod,
        "prec_alt" => number_format($operation->prec_alt, 2, '.', ','),
        "importe" => number_format($importe, 2, '.', ','),
        "created_at" => $operation->created_at,
        "comprobante" => $operation->serie . "-" . $operation->comprobante,
        "usuario" => $usuario ? $usuario->username : "Desconocido"
    ];
}

$response = [
    "success" => true,
    "data" => $data,
    "total" => number_format($total, 2, '.', ','),
    "is_admin" => $admin == 1,
    "tc" => number_format($tc, 2, '.', ','),
    "ganancia" => number_format($total - $tc, 2, '.', ',')
];

echo json_encode($response);
?>
