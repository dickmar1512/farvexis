<!-- Content Header (Page header) -->
<div class="content-header">
	<div class="container-fluid">
		<div class="row mb-2">
			<div class="col-sm-6">
				<h1 class="m-0"><i class='fa fa-cart-plus'></i> Reporte de venta  x producto </h1>
			</div><!-- /.col -->
			<div class="col-sm-6">
				<ol class="breadcrumb float-sm-right">
					<li class="breadcrumb-item"><a href="#">Ventas</a></li>
					<li class="breadcrumb-item active">Reportes de Ventas x Producto</li>
				</ol>
			</div><!-- /.col -->
		</div><!-- /.row -->
	</div><!-- /.container-fluid -->
</div>
<!-- /.content-header -->
<section class="content">
	<div class="container-fluid">
		<div class="card card-default">
			<div class="card-header">			
				<div class="row" style="display: flex; justify-content: center;">
					<div class="col-md-8">
						<form>
							<input type="hidden" name="view" value="sellreportsProducts">
							<div class="row">
								<div class="col-md-3">
									<input type="date" name="sd"
										value="<?php if (isset($_GET["sd"])) {
											echo $_GET["sd"];
										} else {
											echo date("Y-m-d");
										} ?>"
										class="form-control">
								</div>
								<div class="col-md-3">
									<input type="date" name="ed"
										value="<?php if (isset($_GET["ed"])) {
											echo $_GET["ed"];
										} else {
											echo date("Y-m-d");
										} ?>"
										class="form-control">
								</div>
								<?php
								$usuario = UserData::getAll();
								?>
								<div class="col-md-2">
									<select name="userId" class="form-control">
										<option value="0">:: TODOS ::</option>
										<?php
										foreach ($usuario as $user) {
											?>
											<option value="<?php echo $user->id ?>"><?php echo $user->username ?></option>
											<?php
										}
										?>
									</select>
								</div>
								<div class="col-md-3">
									<input type="submit" class="btn btn-success btn-block" value="Procesar">
								</div>
							</div>
						</form>
					</div>
				</div>
			</div>
			<!-- /.card-header -->
			<div class="card-body">
				<div class="row" style="display: flex; justify-content: center;">
					<div class="col-md-10">
                        <div id="loading" style="display: none; text-align: center; padding: 20px;">
                            <i class="fas fa-spinner fa-spin fa-2x"></i> Procesando...
                        </div>
                        <div id="error-message" class="jumbotron" style="display: none;">
                            <h2 id="error-title"></h2>
                            <p id="error-text"></p>
                        </div>
                        
                        <div id="results-container" style="display: none;">
                            <table class="table table-bordered table-hover" id="sellrepro">
                                <thead class="thead-dark">
                                    <tr>
                                        <th>#</th>
                                        <th>Cantidad</th>
                                        <th>Producto</th>
                                        <th>P.Unit.</th>
                                        <th>Importe</th>
                                        <th>Fecha</th>
                                        <th>Comprobante</th>
                                        <th>Usuario</th>
                                    </tr>
                                </thead>
                                <tbody></tbody>
                            </table>
                            <table class="table table-bordered table-hover mt-3" id="totals-table">
                                <tbody>
                                    <tr>
                                        <th colspan="3" style="text-align: right;">Total de ventas :</th>
                                        <th id="total-ventas"></th>
                                    </tr>
                                    <tr class="admin-only" style="display: none;">
                                        <th colspan="3" style="text-align: right;">Total de capital :</th>
                                        <th id="total-capital"></th>
                                    </tr>
                                    <tr class="admin-only" style="display: none;">
                                        <th colspan="3" style="text-align: right;">Total de Ganancia :</th>
                                        <th id="total-ganancia"></th>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
					</div>
				</div>
			</div>					

<script>
$(document).ready(function() {
    $('form').on('submit', function(e) {
        e.preventDefault();
        
        const sd = $('input[name="sd"]').val();
        const ed = $('input[name="ed"]').val();
        const userId = $('select[name="userId"]').val();
        
        $('#results-container').hide();
        $('#error-message').hide();
        $('#loading').show();
        
        if ($.fn.DataTable.isDataTable('#sellrepro')) {
            $('#sellrepro').DataTable().destroy();
        }
        
        $.get('./?action=sellreportsproducts_ajax', { sd: sd, ed: ed, userId: userId }, function(response) {
            $('#loading').hide();
            
            if (!response.success) {
                $('#error-title').text('Error o Fechas Incorrectas');
                $('#error-text').text(response.message || 'El rango seleccionado es incorrecto.');
                $('#error-message').show();
                return;
            }
            
            if (response.data.length === 0) {
                $('#error-title').text('No hay operaciones');
                $('#error-text').text('El rango de fechas seleccionado no proporcionó ningún resultado de operaciones.');
                $('#error-message').show();
                return;
            }
            
            let tbody = '';
            response.data.forEach(function(row) {
                tbody += `<tr>
                    <td>${row.index}</td>
                    <td>${row.q}</td>
                    <td>${row.prod}</td>
                    <td>${row.prec_alt}</td>
                    <td>${row.importe}</td>
                    <td>${row.created_at}</td>
                    <td>${row.comprobante}</td>
                    <td>${row.usuario}</td>
                </tr>`;
            });
            
            $('#sellrepro tbody').html(tbody);
            
            $('#total-ventas').text(response.total);
            if(response.is_admin) {
                $('.admin-only').show();
                $('#total-capital').text(response.tc);
                $('#total-ganancia').text(response.ganancia);
            } else {
                $('.admin-only').hide();
            }
            
            $('#results-container').show();
            
            $('#sellrepro').DataTable({
                "language": {
                    "url": "//cdn.datatables.net/plug-ins/1.10.24/i18n/Spanish.json"
                }
            });
        }, 'json').fail(function() {
            $('#loading').hide();
            $('#error-title').text('Error del servidor');
            $('#error-text').text('No se pudo completar la petición.');
            $('#error-message').show();
        });
    });
    
    // Automatically trigger submission if dates are present in URL on first load
    const urlParams = new URLSearchParams(window.location.search);
    if(urlParams.get('sd') && urlParams.get('ed')) {
        $('form').submit();
    }
});
</script>					
	<br><br>
</section>