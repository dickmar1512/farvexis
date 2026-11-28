<?php
$fechaInicial = isset($_GET['fecha']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['fecha'])
    ? $_GET['fecha']
    : date('Y-m-d');
$boletaPreselect = isset($_GET['boleta']) ? intval($_GET['boleta']) : 0;
$sellPreselect = isset($_GET['sell']) ? intval($_GET['sell']) : 0;
?>

<!-- Content Header -->
<div class="content-header">
    <div class="container-fluid">
        <div class="row mb-2">
            <div class="col-sm-7">
                <h1 class="m-0 text-dark">
                    <i class="fas fa-layer-group mr-2 text-primary"></i>
                    Resumen Diario de Boletas (RC - SUNAT)
                </h1>
            </div>
            <div class="col-sm-5">
                <ol class="breadcrumb float-sm-right">
                    <li class="breadcrumb-item"><a href="./?view=home">Inicio</a></li>
                    <li class="breadcrumb-item"><a href="./?view=sells">Registro de Ventas</a></li>
                    <li class="breadcrumb-item active">Resumen Diario Boletas</li>
                </ol>
            </div>
        </div>
    </div>
</div>

<section class="content">
    <div class="container-fluid">

        <!-- Filtros -->
        <div class="card card-primary card-outline shadow-sm">
            <div class="card-header py-2 d-flex justify-content-between align-items-center">
                <h3 class="card-title text-bold">
                    <i class="fas fa-calendar-day mr-1"></i> Seleccionar Fecha de Emisión de Boletas
                </h3>
                <div class="ml-auto">
                    <span class="badge badge-primary px-2 py-1">
                        <i class="fas fa-cloud-upload-alt mr-1"></i> Envío Directo SUNAT (Greenter)
                    </span>
                </div>
            </div>
            <div class="card-body py-3">
                <form id="formFiltroResumen" class="row align-items-end">
                    <div class="col-md-3">
                        <label class="small text-muted mb-1">Fecha de Emisión (ReferenceDate)</label>
                        <input type="date" id="fechaEmision" name="fecha" class="form-control form-control-sm" value="<?php echo htmlspecialchars($fechaInicial); ?>" required>
                    </div>
                    <div class="col-md-3">
                        <label class="small text-muted mb-1">Mostrar</label>
                        <select id="filtroVista" class="form-control form-control-sm">
                            <option value="todas">Todas las boletas</option>
                            <option value="pendientes">Solo pendientes / con error</option>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="small text-muted mb-1">Operación SUNAT masiva (Catálogo 19)</label>
                        <select id="estadoMasivo" class="form-control form-control-sm">
                            <option value="1" selected>1 - Adicionar (Enviar boleta)</option>
                            <option value="2">2 - Modificar</option>
                            <option value="3">3 - Anular</option>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <button type="submit" class="btn btn-primary btn-sm btn-block">
                            <i class="fas fa-search mr-1"></i> Consultar
                        </button>
                    </div>
                </form>

                <div id="alertaPlazo" class="alert alert-warning mt-3 mb-0 py-2 px-3 small" style="display:none;">
                    <i class="fas fa-exclamation-triangle mr-1"></i>
                    <span id="alertaPlazoTexto"></span>
                </div>
            </div>
        </div>

        <!-- Tabla de Boletas de la Fecha -->
        <div class="card card-success card-outline shadow-sm">
            <div class="card-header py-2 d-flex flex-wrap justify-content-between align-items-center">
                <h3 class="card-title text-bold">
                    <i class="fas fa-receipt mr-1"></i> Boletas emitidas el <span id="lblFechaActual"><?php echo date('d/m/Y', strtotime($fechaInicial)); ?></span>
                </h3>
                <div class="ml-auto d-flex align-items-center" style="gap: 8px;">
                    <span class="badge badge-info px-2 py-1" id="badgeResumenSel">0 seleccionadas | S/ 0.00</span>
                    <button type="button" id="btnEnviarSunat" class="btn btn-success btn-sm" disabled>
                        <i class="fas fa-paper-plane mr-1"></i> Enviar Resumen a SUNAT
                    </button>
                    <button type="button" id="btnGenerarPlanosSfs" class="btn btn-outline-secondary btn-sm" disabled title="Generar únicamente archivos planos .rdi/.trd para SFS">
                        <i class="fas fa-file-alt mr-1"></i> Planos SFS
                    </button>
                </div>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-sm table-hover table-bordered mb-0" id="tablaBoletasResumen">
                        <thead class="thead-dark text-nowrap small">
                            <tr>
                                <th class="text-center" style="width: 38px;">
                                    <input type="checkbox" id="chkAllBoletas" title="Seleccionar / deseleccionar todas las visibles">
                                </th>
                                <th>Comprobante</th>
                                <th>Hora</th>
                                <th>Doc. Cliente</th>
                                <th>Cliente</th>
                                <th class="text-right">Importe</th>
                                <th>Estado Individual SUNAT</th>
                                <th>Último Resumen (RC)</th>
                                <th style="width: 155px;">Condición SUNAT</th>
                                <th class="text-center" style="width: 55px;">Ver</th>
                            </tr>
                        </thead>
                        <tbody id="tbodyBoletasResumen">
                            <tr>
                                <td colspan="10" class="text-center py-4 text-muted">
                                    <i class="fas fa-spinner fa-spin mr-1"></i> Cargando boletas...
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
            <div class="card-footer bg-light py-2 small text-muted">
                <i class="fas fa-info-circle mr-1 text-info"></i>
                <b>Enviar Resumen a SUNAT</b> utiliza la librería <b>Greenter</b> para generar el XML <code>SummaryDocuments</code> (UBL 2.0), firmarlo con su certificado digital (<code>.pfx</code>), enviarlo a SUNAT (<code>sendSummary</code>) y consultar el ticket automáticamente para descargar el CDR.
            </div>
        </div>

        <!-- Historial de Resúmenes Diarios (RC) -->
        <div class="card card-info card-outline shadow-sm">
            <div class="card-header py-2 d-flex justify-content-between align-items-center">
                <h3 class="card-title text-bold">
                    <i class="fas fa-history mr-1"></i> Historial de Resúmenes Diarios Generados (RC)
                </h3>
                <button type="button" class="btn btn-outline-primary btn-xs ml-auto" onclick="cargarBoletasResumen()">
                    <i class="fas fa-redo mr-1"></i> Recargar estados
                </button>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-sm table-striped table-bordered mb-0" id="tablaHistorialRc">
                        <thead class="bg-secondary text-white small text-nowrap">
                            <tr>
                                <th>Identificador RC</th>
                                <th class="text-center">Fec. Emisión</th>
                                <th class="text-center">Fec. Resumen</th>
                                <th class="text-center">Cant.</th>
                                <th class="text-right">Total</th>
                                <th>Boletas Incluidas</th>
                                <th>Ticket SUNAT</th>
                                <th>Estado SUNAT</th>
                                <th>Observación / CDR</th>
                                <th class="text-center">Acciones</th>
                            </tr>
                        </thead>
                        <tbody id="tbodyHistorialRc">
                            <tr>
                                <td colspan="10" class="text-center py-3 text-muted">Cargando historial...</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

    </div>
</section>

<style>
    #tablaBoletasResumen td, #tablaBoletasResumen th,
    #tablaHistorialRc td, #tablaHistorialRc th {
        vertical-align: middle;
    }
    .row-error-sfs {
        background-color: #fff0f0 !important;
    }
    .row-aceptado-sfs {
        background-color: #f2fbf4 !important;
    }
    .obse-text {
        max-width: 260px;
        white-space: normal;
        font-size: 11px;
        line-height: 1.25;
    }
</style>

<script>
(function() {
    let boletasData = [];
    let historialData = [];
    const boletaPreselect = <?php echo intval($boletaPreselect); ?>;
    const sellPreselect = <?php echo intval($sellPreselect); ?>;
    let primeraCarga = true;

    function escHtml(str) {
        return String(str === null || str === undefined ? '' : str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    function formatFechaDisplay(isoDate) {
        if (!isoDate || !/^\d{4}-\d{2}-\d{2}$/.test(isoDate)) return isoDate || '-';
        const p = isoDate.split('-');
        return p[2] + '/' + p[1] + '/' + p[0];
    }

    function badgeEstadoSfs(indSitu, texto) {
        if (['03', '04', '11', '12'].includes(indSitu)) {
            return '<span class="badge badge-success">' + escHtml(texto) + '</span>';
        }
        if (['05', '06', '10'].includes(indSitu)) {
            return '<span class="badge badge-danger">' + escHtml(texto) + '</span>';
        }
        if (['01', '02', '07', '08', '09'].includes(indSitu)) {
            return '<span class="badge badge-warning">' + escHtml(texto) + '</span>';
        }
        return '<span class="badge badge-secondary">' + escHtml(texto || 'Pendiente') + '</span>';
    }

    function actualizarResumenSeleccion() {
        let count = 0;
        let total = 0;
        $('.chk-boleta:not(:disabled):checked').each(function() {
            count++;
            total += parseFloat($(this).data('importe') || 0);
        });
        $('#badgeResumenSel').text(count + ' seleccionada' + (count === 1 ? '' : 's') + ' | S/ ' + total.toFixed(2));
        $('#btnEnviarSunat, #btnGenerarPlanosSfs').prop('disabled', count === 0);
    }

    function renderBoletas() {
        const filtro = $('#filtroVista').val();
        const estadoDefault = $('#estadoMasivo').val();
        const tbody = $('#tbodyBoletasResumen');
        tbody.empty();

        const visibles = boletasData.filter(function(b) {
            if (filtro === 'pendientes') {
                return b.pendiente_envio;
            }
            return true;
        });

        if (visibles.length === 0) {
            tbody.html('<tr><td colspan="10" class="text-center py-4 text-muted"><i class="fas fa-info-circle mr-1"></i> No se encontraron boletas para los criterios seleccionados.</td></tr>');
            $('#chkAllBoletas').prop('checked', false).prop('disabled', true);
            actualizarResumenSeleccion();
            return;
        }

        visibles.forEach(function(b) {
            const importe = parseFloat(b.sumImpVenta || b.sumPrecioVenta || 0);
            const bloqueado = !!b.ya_enviado_sunat;
            let rowClass = '';
            if (['05', '06', '10'].includes(b.ind_situ) && !bloqueado) {
                rowClass = 'row-error-sfs';
            } else if (bloqueado) {
                rowClass = 'row-aceptado-sfs';
            }

            let checked = false;
            if (!bloqueado) {
                if (primeraCarga && boletaPreselect > 0) {
                    checked = (parseInt(b.boleta_id, 10) === boletaPreselect);
                } else if (primeraCarga && sellPreselect > 0) {
                    checked = (parseInt(b.sell_id, 10) === sellPreselect);
                } else {
                    checked = !!b.pendiente_envio;
                }
            }

            const obseHtml = (b.des_obse && b.des_obse !== '-')
                ? '<div class="obse-text text-danger mt-1">' + escHtml(b.des_obse) + '</div>'
                : '';

            let rcHtml = '<span class="text-muted small">-</span>';
            if (b.resumen_id_doc) {
                rcHtml = '<div class="font-weight-bold small">' + escHtml(b.resumen_id_doc) + '</div>' +
                         badgeEstadoSfs(b.resumen_ind_situ, b.resumen_estado_sfs);
            }

            const ncBadge = b.nota_credito
                ? ' <span class="badge badge-danger" title="Tiene Nota de Crédito">' + escHtml(b.nota_credito) + '</span>'
                : '';

            const chkAttrs = bloqueado
                ? ' disabled title="' + escHtml(b.motivo_bloqueo || 'Ya fue enviada a SUNAT') + '"'
                : (checked ? ' checked' : '');
            const selDisabled = bloqueado ? ' disabled' : '';

            const tr = '<tr class="' + rowClass + ' small">' +
                '<td class="text-center">' +
                    '<input type="checkbox" class="chk-boleta" value="' + b.boleta_id + '" data-importe="' + importe.toFixed(2) + '"' + chkAttrs + '>' +
                '</td>' +
                '<td class="font-weight-bold text-nowrap">' + escHtml(b.comprobante_completo) + ncBadge + '</td>' +
                '<td class="text-nowrap">' + escHtml(b.horEmision || '-') + '</td>' +
                '<td><span class="badge badge-light border">' + escHtml(b.numDocUsuario || '-') + '</span></td>' +
                '<td>' + escHtml(b.rznSocialUsuario || 'Cliente General') + '</td>' +
                '<td class="text-right font-weight-bold text-nowrap">S/ ' + importe.toFixed(2) + '</td>' +
                '<td>' + badgeEstadoSfs(b.ind_situ, b.estado_sfs) + obseHtml + '</td>' +
                '<td>' + rcHtml + '</td>' +
                '<td>' +
                    '<select class="form-control form-control-sm sel-condicion" data-boleta-id="' + b.boleta_id + '"' + selDisabled + '>' +
                        '<option value="1"' + (estadoDefault === '1' ? ' selected' : '') + '>1 - Adicionar</option>' +
                        '<option value="2"' + (estadoDefault === '2' ? ' selected' : '') + '>2 - Modificar</option>' +
                        '<option value="3"' + (estadoDefault === '3' ? ' selected' : '') + '>3 - Anular</option>' +
                    '</select>' +
                '</td>' +
                '<td class="text-center">' +
                    '<a href="./?view=onesell&id=' + b.sell_id + '&tipodoc=3" target="_blank" class="btn btn-xs btn-default" title="Ver Boleta">' +
                        '<i class="fas fa-eye"></i>' +
                    '</a>' +
                '</td>' +
            '</tr>';
            tbody.append(tr);
        });

        primeraCarga = false;
        const totalHabilitadas = $('.chk-boleta:not(:disabled)').length;
        const totalChecked     = $('.chk-boleta:not(:disabled):checked').length;
        $('#chkAllBoletas')
            .prop('disabled', totalHabilitadas === 0)
            .prop('checked', totalHabilitadas > 0 && totalHabilitadas === totalChecked);
        actualizarResumenSeleccion();
    }

    function renderHistorial(historial) {
        historialData = historial || [];
        const tbody = $('#tbodyHistorialRc');
        tbody.empty();

        if (!historial || historial.length === 0) {
            tbody.html('<tr><td colspan="10" class="text-center py-3 text-muted">Aún no se han generado Resúmenes Diarios (RC).</td></tr>');
            return;
        }

        historial.forEach(function(h, idx) {
            const obse = (h.des_obse && h.des_obse !== '-') ? escHtml(h.des_obse) : '<span class="text-muted">-</span>';
            const totalIntentos = parseInt(h.total_intentos || (h.intentos ? h.intentos.length : 0), 10);
            const btnHistorial = totalIntentos > 1
                ? '<div class="mt-1"><button type="button" class="btn btn-xs btn-outline-info" onclick="verHistorialObservaciones(' + idx + ')"><i class="fas fa-history mr-1"></i>Ver historial (' + totalIntentos + ')</button></div>'
                : '';
            const ticketHtml = h.ticket ? '<code class="small">' + escHtml(h.ticket) + '</code>' : '<span class="text-muted">-</span>';

            let acciones = '';
            if (h.puede_consultar_ticket && h.id > 0) {
                acciones += '<button type="button" class="btn btn-xs btn-warning mr-1" onclick="consultarTicketResumen(' + h.id + ')" title="Consultar estado del ticket en SUNAT"><i class="fas fa-sync-alt"></i> Ticket</button>';
            }
            if (h.xml_url) {
                acciones += '<a href="' + escHtml(h.xml_url) + '" download="' + escHtml(h.xml_name) + '" class="btn btn-xs btn-default mr-1" title="Descargar XML"><i class="fas fa-download"></i> XML</a>';
            }
            if (h.cdr_url) {
                acciones += '<a href="' + escHtml(h.cdr_url) + '" download="' + escHtml(h.cdr_name) + '" class="btn btn-xs btn-success" title="Descargar CDR"><i class="fas fa-download"></i> CDR</a>';
            }

            const tr = '<tr class="small">' +
                '<td class="font-weight-bold text-nowrap">' + escHtml(h.identificador) + '</td>' +
                '<td class="text-center text-nowrap">' + escHtml(formatFechaDisplay(h.fecha_emision)) + '</td>' +
                '<td class="text-center text-nowrap">' + escHtml(formatFechaDisplay(h.fecha_resumen)) + '</td>' +
                '<td class="text-center">' + escHtml(h.total_boletas) + '</td>' +
                '<td class="text-right text-nowrap">' + (h.total_importe !== '-' ? 'S/ ' + escHtml(h.total_importe) : '-') + '</td>' +
                '<td class="obse-text">' + escHtml(h.boletas_lista) + '</td>' +
                '<td class="text-nowrap">' + ticketHtml + '</td>' +
                '<td>' + badgeEstadoSfs(h.ind_situ, h.estado_sfs) +
                    (h.fec_envi && h.fec_envi !== '-' ? '<div class="text-muted" style="font-size:10px;">Envío: ' + escHtml(h.fec_envi) + '</div>' : '') +
                '</td>' +
                '<td class="obse-text">' + obse + btnHistorial + '</td>' +
                '<td class="text-center text-nowrap">' + (acciones || '<span class="text-muted">-</span>') + '</td>' +
            '</tr>';
            tbody.append(tr);
        });
    }

    window.verHistorialObservaciones = function(idx) {
        const item = historialData[idx];
        if (!item || !item.intentos || !item.intentos.length) return;

        let rowsHtml = '';
        item.intentos.forEach(function(it, i) {
            rowsHtml += '<tr>' +
                '<td class="text-center">' + (item.intentos.length - i) + '</td>' +
                '<td class="text-nowrap"><b>' + escHtml(it.identificador || '-') + '</b></td>' +
                '<td class="text-nowrap">' + escHtml(it.fecha || '-') + '</td>' +
                '<td class="text-nowrap">' + (it.ticket ? '<code>' + escHtml(it.ticket) + '</code>' : '-') + '</td>' +
                '<td class="text-nowrap"><span class="badge badge-secondary">' + escHtml(it.estado_sunat || '-') + '</span></td>' +
                '<td class="text-left" style="white-space:normal;">' + escHtml(it.observacion || '-') + '</td>' +
            '</tr>';
        });

        Swal.fire({
            title: 'Historial de envíos y observaciones',
            html: '<div class="text-left small mb-2"><b>Boletas:</b> ' + escHtml(item.boletas_lista) + '</div>' +
                  '<div class="table-responsive" style="max-height:340px;">' +
                      '<table class="table table-sm table-bordered table-striped small mb-0">' +
                          '<thead class="thead-dark"><tr><th>#</th><th>Identificador</th><th>Fecha</th><th>Ticket</th><th>Estado</th><th>Observación SUNAT</th></tr></thead>' +
                          '<tbody>' + rowsHtml + '</tbody>' +
                      '</table>' +
                  '</div>',
            width: 820,
            confirmButtonText: 'Cerrar'
        });
    };

    window.cargarBoletasResumen = function() {
        const fecha = $('#fechaEmision').val();
        $('#lblFechaActual').text(formatFechaDisplay(fecha));
        $('#tbodyBoletasResumen').html('<tr><td colspan="10" class="text-center py-4 text-muted"><i class="fas fa-spinner fa-spin mr-1"></i> Consultando boletas y estados SUNAT...</td></tr>');

        $.ajax({
            url: './?action=getresumenboletas',
            type: 'GET',
            dataType: 'json',
            data: { fecha: fecha },
            success: function(resp) {
                if (!resp.success) {
                    Swal.fire('Error', resp.message || 'No se pudieron cargar las boletas', 'error');
                    return;
                }
                boletasData = resp.boletas || [];
                const dias = parseInt(resp.dias_transcurridos || 0, 10);
                if (dias > 7) {
                    $('#alertaPlazoTexto').html('La fecha de emisión seleccionada tiene <b>' + dias + ' días</b> de antigüedad. El plazo regular de SUNAT para envío de Resumen Diario es de hasta 7 días calendario.');
                    $('#alertaPlazo').show();
                } else if (dias > 5) {
                    $('#alertaPlazoTexto').html('La fecha de emisión tiene <b>' + dias + ' días</b> (más de 5 días: requiere envío mediante <b>Resumen Diario</b>). Aún estás dentro del plazo de 7 días calendario de SUNAT.');
                    $('#alertaPlazo').show();
                } else {
                    $('#alertaPlazo').hide();
                }

                renderBoletas();
                renderHistorial(resp.historial || []);
            },
            error: function() {
                Swal.fire('Error', 'Error de comunicación al consultar las boletas.', 'error');
            }
        });
    };

    window.consultarTicketResumen = function(resumenId) {
        Swal.fire({
            title: 'Consultando ticket en SUNAT...',
            allowOutsideClick: false,
            didOpen: function() { Swal.showLoading(); }
        });

        $.ajax({
            url: './?action=consultarticketresumen',
            type: 'POST',
            contentType: 'application/json; charset=utf-8',
            dataType: 'json',
            data: JSON.stringify({ resumen_id: resumenId }),
            success: function(resp) {
                if (!resp.success) {
                    Swal.fire('Error', resp.message || 'No se pudo consultar el ticket.', 'error');
                    return;
                }
                const r = resp.resultado;
                const icon = r.estado_sunat === 'aceptado' ? 'success' : (r.estado_sunat === 'procesando' ? 'info' : 'warning');
                Swal.fire({
                    title: r.estado_sunat === 'aceptado' ? 'Resumen Aceptado por SUNAT' : 'Estado del Ticket SUNAT',
                    html: '<div class="text-left small">' +
                        '<p class="mb-1"><b>Identificador:</b> ' + escHtml(r.identificador) + '</p>' +
                        '<p class="mb-1"><b>Ticket:</b> <code>' + escHtml(r.ticket) + '</code></p>' +
                        '<p class="mb-1"><b>Código:</b> ' + escHtml(r.cdr_codigo || '-') + '</p>' +
                        '<p class="mb-0"><b>Descripción:</b> ' + escHtml(r.cdr_descripcion || '-') + '</p>' +
                    '</div>',
                    icon: icon,
                    confirmButtonText: 'Aceptar'
                });
                cargarBoletasResumen();
            },
            error: function(xhr) {
                const msg = (xhr.responseJSON && xhr.responseJSON.message) ? xhr.responseJSON.message : 'Error al consultar el ticket en SUNAT.';
                Swal.fire('Error', msg, 'error');
            }
        });
    };

    function procesarResumen(modo) {
        const items = [];
        $('.chk-boleta:not(:disabled):checked').each(function() {
            const bid = parseInt($(this).val(), 10);
            const tipEstado = $('.sel-condicion[data-boleta-id="' + bid + '"]').val() || '1';
            items.push({ boleta_id: bid, tip_estado: tipEstado });
        });

        if (items.length === 0) {
            Swal.fire('Atención', 'Seleccione al menos una boleta.', 'warning');
            return;
        }

        const esDirecto = (modo === 'sunat');
        Swal.fire({
            title: esDirecto ? '¿Enviar Resumen Diario a SUNAT?' : '¿Generar archivos planos SFS?',
            text: esDirecto
                ? ('Se generará, firmará y enviará el Resumen Diario con ' + items.length + ' boleta(s) de la fecha ' + formatFechaDisplay($('#fechaEmision').val()) + ' directamente a SUNAT.')
                : ('Se incluirán ' + items.length + ' boleta(s) de la fecha ' + formatFechaDisplay($('#fechaEmision').val()) + ' y se crearán los archivos .rdi y .trd en sfs/DATA/.'),
            icon: 'question',
            showCancelButton: true,
            confirmButtonColor: '#28a745',
            cancelButtonColor: '#6c757d',
            confirmButtonText: esDirecto ? 'Sí, enviar a SUNAT' : 'Sí, generar planos',
            cancelButtonText: 'Cancelar'
        }).then(function(result) {
            if (!result.isConfirmed) return;

            Swal.fire({
                title: esDirecto ? 'Enviando Resumen a SUNAT...' : 'Generando archivos planos...',
                text: esDirecto ? 'Firmando XML SummaryDocuments y enviando vía SOAP...' : 'Creando archivos .rdi y .trd en sfs/DATA/...',
                allowOutsideClick: false,
                didOpen: function() { Swal.showLoading(); }
            });

            $.ajax({
                url: './?action=generarresumenboleta',
                type: 'POST',
                contentType: 'application/json; charset=utf-8',
                dataType: 'json',
                data: JSON.stringify({ items: items, modo: modo }),
                success: function(resp) {
                    if (!resp.success) {
                        Swal.fire('Error', resp.message || 'Error al procesar el resumen.', 'error');
                        return;
                    }
                    const r = resp.resumen;
                    let icon = 'success';
                    let title = 'Resumen Diario procesado';
                    if (esDirecto) {
                        if (r.estado_sunat === 'aceptado') {
                            title = 'Resumen Aceptado por SUNAT';
                            icon = 'success';
                        } else if (r.estado_sunat === 'procesando') {
                            title = 'Resumen Enviado (En Proceso)';
                            icon = 'info';
                        } else {
                            title = 'Resumen con Observaciones';
                            icon = 'warning';
                        }
                    } else {
                        title = 'Archivos planos SFS generados';
                    }

                    let html = '<div class="text-left small">' +
                        '<p class="mb-1"><b>Identificador:</b> ' + escHtml(r.identificador) + '</p>' +
                        '<p class="mb-1"><b>Boletas:</b> ' + r.total_boletas + ' | <b>Total:</b> S/ ' + escHtml(r.total_importe) + '</p>';
                    if (r.ticket) {
                        html += '<p class="mb-1"><b>Ticket SUNAT:</b> <code>' + escHtml(r.ticket) + '</code></p>';
                    }
                    if (r.cdr_descripcion) {
                        html += '<p class="mb-2"><b>Respuesta SUNAT:</b> ' + escHtml(r.cdr_descripcion) + '</p>';
                    }
                    if (r.archivos && r.archivos.length) {
                        html += '<p class="mb-0"><b>Archivos:</b><br><code>' + escHtml(r.archivos.join('</code><br><code>')) + '</code></p>';
                    }
                    html += '</div>';

                    Swal.fire({
                        title: title,
                        html: html,
                        icon: icon,
                        confirmButtonText: 'Entendido'
                    });
                    cargarBoletasResumen();
                },
                error: function(xhr) {
                    const msg = (xhr.responseJSON && xhr.responseJSON.message) ? xhr.responseJSON.message : 'Error al procesar el Resumen Diario.';
                    Swal.fire('Error', msg, 'error');
                }
            });
        });
    }

    $(document).ready(function() {
        $('#formFiltroResumen').on('submit', function(e) {
            e.preventDefault();
            cargarBoletasResumen();
        });

        $('#filtroVista').on('change', function() {
            renderBoletas();
        });

        $('#estadoMasivo').on('change', function() {
            const val = $(this).val();
            $('.sel-condicion:not(:disabled)').val(val);
        });

        $('#chkAllBoletas').on('change', function() {
            $('.chk-boleta:not(:disabled)').prop('checked', $(this).is(':checked'));
            actualizarResumenSeleccion();
        });

        $(document).on('change', '.chk-boleta', function() {
            const total = $('.chk-boleta:not(:disabled)').length;
            const checked = $('.chk-boleta:not(:disabled):checked').length;
            $('#chkAllBoletas').prop('checked', total > 0 && total === checked);
            actualizarResumenSeleccion();
        });

        $('#btnEnviarSunat').on('click', function() { procesarResumen('sunat'); });
        $('#btnGenerarPlanosSfs').on('click', function() { procesarResumen('sfs'); });

        cargarBoletasResumen();
    });
})();
</script>
