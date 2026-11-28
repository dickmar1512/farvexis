<?php
$mysqli = Database::getCon();
$sucursal_origen_id = $_SESSION['sucursal_id'] ?? 1;
$sucursalObj = SucursalData::getById($sucursal_origen_id);
$codLocalEmisor = $sucursalObj ? $sucursalObj->codigo : '0000';
$serie_traspaso = ComprobanteCorrelativoData::getSerieDefecto('75', $codLocalEmisor);

$q_t = $mysqli->query("SELECT ultimo_numero FROM comprobante_correlativo WHERE sucursal_id=$sucursal_origen_id AND tipo_comprobante='75' AND serie='$serie_traspaso'");
if($q_t && $row_t = $q_t->fetch_assoc()){
    $COMPROBANTE_T = str_pad($row_t['ultimo_numero'] + 1, 8, '0', STR_PAD_LEFT);
} else {
    $COMPROBANTE_T = '00000001';
}

$usuario = UserData::getById($_SESSION["user_id"]);
?>
<style>
/* CSS para hacer el formulario más compacto con cards */
.compact-form { font-size: 13px; }
.compact-form .form-control { padding: 4px 8px; font-size: 12px; height: auto; min-height: 28px; }
.compact-form .form-group { margin-bottom: 8px; }
.compact-form label { font-size: 11px; font-weight: 600; margin-bottom: 2px; color: #555; }
.compact-form .btn { padding: 4px 12px; font-size: 12px; }
.compact-form .card { border: 1px solid #dee2e6; border-radius: 6px; box-shadow: 0 1px 3px rgba(0,0,0,0.1); }
.compact-form .card-header { background-color: #f8f9fa; padding: 8px 12px; border-bottom: 1px solid #dee2e6; }
.compact-form .card-header h6 { margin: 0; font-size: 13px; font-weight: 600; color: #495057; }
.compact-form .card-body { padding: 12px; }
.compact-form .table td, .compact-form .table th { padding: 4px 6px; font-size: 11px; vertical-align: middle; }
.compact-form .breadcrumb { padding: 4px 8px; margin-bottom: 8px; font-size: 12px; }
.compact-form .content-header h1 { font-size: 20px; margin: 0; }
</style>

<div class="compact-form">
    <!-- Content Header -->
    <div class="content-header">
        <div class="container-fluid">
            <div class="row mb-1">
                <div class="col-sm-6">
                    <h1 class="m-0"><i class='fas fa-exchange-alt'></i> Nuevo Traspaso</h1>
                </div>
                <div class="col-sm-6">
                    <ol class="breadcrumb float-sm-right">
                        <li class="breadcrumb-item"><a href="./?view=traspasos">Traspasos</a></li>
                        <li class="breadcrumb-item active">Nuevo</li>
                    </ol>
                </div>
            </div>
        </div>
    </div>

    <!-- Main content -->
    <section class="content">
        <div class="container-fluid">
            <div class="card">
                <div class="card-body">

                    <!-- Información del Traspaso -->
                    <div class="row mb-3">
                        <div class="col-md-12">
                            <div class="card">
                                <div class="card-header"><h6><i class="fa fa-info-circle"></i> Información del Traspaso</h6></div>
                                <div class="card-body">
                                    <div class="row">
                                        <div class="col-md-3">
                                            <div class="form-group">
                                                <label>SERIE - NÚMERO:</label>
                                                <input type="text" class="form-control form-control-sm font-weight-bold text-primary" value="<?php echo $serie_traspaso.' - '.$COMPROBANTE_T; ?>" readonly>
                                            </div>
                                        </div>
                                        <div class="col-md-3">
                                            <div class="form-group">
                                                <label>ALMACÉN ORIGEN:</label>
                                                <input type="text" class="form-control form-control-sm font-weight-bold" value="<?php echo $sucursalObj ? $sucursalObj->nombre : ''; ?>" readonly>
                                            </div>
                                        </div>
                                        <div class="col-md-3">
                                            <div class="form-group">
                                                <label>USUARIO:</label>
                                                <input type="text" class="form-control form-control-sm" value="<?php echo $usuario->name.' '.$usuario->lastname; ?>" readonly>
                                            </div>
                                        </div>
                                        <div class="col-md-3">
                                            <div class="form-group">
                                                <label>FECHA:</label>
                                                <input type="text" class="form-control form-control-sm" value="<?php echo date("d/m/Y H:i"); ?>" readonly>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Botón Agregar Item Centralizado -->
                    <div class="row mb-3">
                        <div class="col-12">
                            <button type="button" class="btn btn-success btn-lg btn-block py-2" id="btnAgregarItemCentral_Traspaso" style="font-size: 16px; background-color: #28a745; color: white;">
                                <i class="fa fa-plus-circle"></i> AGREGAR PRODUCTO (F1)
                            </button>
                        </div>
                    </div>

                    <!-- Contenedor del Carrito -->
                    <div class="card mt-2">
                        <div class="card-header"><h6><i class="fa fa-shopping-cart"></i> Detalle del Traspaso</h6></div>
                        <div class="card-body p-0">
                            <div id="traspaso-cart-container">
                                <?php include "core/app/action/traspaso_cart_table-action.php"; ?>
                            </div>
                        </div>
                    </div>

                </div>
            </div>
        </div>
    </section>
</div>

<!-- Modal Buscar Producto -->
<div class="modal fade" id="modalBuscarProductoTraspaso" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-xl" role="document">
        <div class="modal-content compact-form">
            <div class="modal-header bg-primary text-white py-2">
                <h6 class="modal-title m-0"><i class="fa fa-search"></i> Buscar Producto para Traspasar</h6>
                <button type="button" class="close text-white" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
            </div>
            <div class="modal-body py-3">
                <form id="searchTraspasoForm" autocomplete="off" class="mb-3">
                    <div class="input-group">
                        <div class="input-group-prepend">
                            <span class="input-group-text"><i class="fas fa-barcode"></i></span>
                        </div>
                        <input type="text" id="product_code_traspaso" name="product" class="form-control" placeholder="Escriba el nombre o código para buscar..." autofocus>
                        <div class="input-group-append">
                            <button class="btn btn-primary" type="submit"><i class="fas fa-search"></i> Buscar</button>
                        </div>
                    </div>
                </form>
                <div id="search-results-traspaso" style="max-height: 450px; overflow-y: auto;"></div>
            </div>
        </div>
    </div>
</div>

<script>
$(document).ready(function() {
    $('#btnAgregarItemCentral_Traspaso').click(function() {
        $('#modalBuscarProductoTraspaso').modal('show');
    });

    $('#modalBuscarProductoTraspaso').on('shown.bs.modal', function () {
        $('#product_code_traspaso').focus();
    });

    $(document).keydown(function(e) {
        if(e.which == 112) { // F1
            e.preventDefault();
            $('#btnAgregarItemCentral_Traspaso').click();
        }
    });

    $('#searchTraspasoForm').submit(function(e) {
        e.preventDefault();
        var p = $("#product_code_traspaso").val();
        if(p == "") { return; }
        $.get("./?action=searchproduct_traspaso", { product: p }, function(data) {
            $("#search-results-traspaso").html(data);
        });
    });
});
</script>
