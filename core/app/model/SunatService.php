<?php

use Greenter\Model\Client\Client;
use Greenter\Model\Company\Address;
use Greenter\Model\Company\Company;
use Greenter\Model\Response\CdrResponse;
use Greenter\Model\Sale\Cuota;
use Greenter\Model\Sale\FormaPagos\FormaPagoContado;
use Greenter\Model\Sale\FormaPagos\FormaPagoCredito;
use Greenter\Model\Sale\Invoice;
use Greenter\Model\Sale\Legend;
use Greenter\Model\Sale\Note;
use Greenter\Model\Sale\SaleDetail;
use Greenter\Model\Summary\Summary;
use Greenter\Model\Summary\SummaryDetail;
use Greenter\Model\Voided\Voided;
use Greenter\Model\Voided\VoidedDetail;
use Greenter\See;
use Greenter\Ws\Services\ConsultCdrService;
use Greenter\Ws\Services\SoapClient;
use Greenter\Ws\Services\SunatEndpoints;
use Greenter\XMLSecLibs\Certificate\X509Certificate;
use Greenter\XMLSecLibs\Certificate\X509ContentType;

class SunatService {
    private array $config;
    private array $carpetas;
    private SunatXmlService $xmlHelper;

    public function __construct(?array $config = null) {
        $autoloadPath = __DIR__ . '/../../../vendor/autoload.php';
        if (file_exists($autoloadPath)) {
            require_once $autoloadPath;
        }

        $this->config    = $config ?? SunatConfig::getConfig();
        $this->carpetas  = $this->config['carpetas'];
        $this->xmlHelper = new SunatXmlService($this->config);
        $this->inicializarCarpetas();
    }

    /**
     * Construye e inicializa la instancia de Greenter\See con certificado PEM, endpoint y Clave SOL.
     */
    private function buildSee(): See {
        if (!class_exists(See::class)) {
            throw new Exception("La librería Greenter no está instalada. Ejecute 'composer require greenter/lite'.");
        }
        if (!extension_loaded('soap')) {
            throw new Exception("La extensión PHP 'soap' no está habilitada. Actívela en Laragon (PHP → Extensions → soap) o descomente extension=soap en php.ini y reinicie Apache.");
        }

        $pem = $this->cargarCertificadoPem();

        // Configurar SoapClient robusto para evitar "Error Fetching http headers" con SUNAT
        @ini_set('default_socket_timeout', '120');
        $streamContext = stream_context_create([
            'ssl' => [
                'verify_peer'       => false,
                'verify_peer_name'  => false,
                'allow_self_signed' => true,
            ],
            'http' => [
                'protocol_version' => 1.1,
                'header'           => "Connection: close\r\n",
                'timeout'          => 120,
            ],
        ]);
        $wsClient = new SoapClient('', [
            'trace'              => true,
            'exceptions'         => true,
            'keep_alive'         => false,
            'connection_timeout' => 60,
            'cache_wsdl'         => WSDL_CACHE_NONE,
            'stream_context'     => $streamContext,
        ]);

        $see = new See($wsClient);
        $see->setCertificate($pem);

        $ambiente = strtolower(trim((string)($this->config['ambiente'] ?? 'beta')));
        $endpoint = ($ambiente === 'produccion')
            ? SunatEndpoints::FE_PRODUCCION
            : SunatEndpoints::FE_BETA;
        $see->setService($endpoint);

        $see->setClaveSOL(
            (string)$this->config['ruc'],
            (string)$this->config['usuario_sol'],
            (string)$this->config['clave_sol']
        );

        return $see;
    }

    /**
     * Lee el certificado digital (.pfx o .pem) y lo exporta en formato PEM para Greenter.
     */
    private function cargarCertificadoPem(): string {
        $certPath = $this->config['cert_path'] ?? '';
        if (empty($certPath) || !file_exists($certPath)) {
            throw new Exception("No se encontró el archivo de certificado digital (.pfx / .pem).");
        }

        $raw = file_get_contents($certPath);
        if ($raw === false || $raw === '') {
            throw new Exception("El archivo de certificado digital está vacío o no se puede leer.");
        }

        // Si ya es PEM
        if (stripos($raw, '-----BEGIN') !== false) {
            return $raw;
        }

        $pwd = (string)($this->config['cert_password'] ?? '');
        try {
            $cert = new X509Certificate($raw, $pwd);
            return $cert->export(X509ContentType::PEM);
        } catch (Exception $e) {
            // Intentar auto-detección si es certificado demo conocido
            $candidatos = ['20611985500', '10465785531'];
            if (preg_match('/(\d{11})/', basename($certPath), $mRuc)) {
                array_unshift($candidatos, $mRuc[1]);
            }
            foreach ($candidatos as $candPwd) {
                try {
                    $cert = new X509Certificate($raw, $candPwd);
                    $this->log("GREENTER PFX: Contraseña recuperada automáticamente ({$candPwd})");
                    return $cert->export(X509ContentType::PEM);
                } catch (Exception $ignored) {
                    // continuar
                }
            }
            throw new Exception("No se pudo leer el certificado digital PFX: contraseña incorrecta o archivo dañado. Verifique la contraseña en Configuración.");
        }
    }

    private function buildCompany(): Company {
        $address = (new Address())
            ->setUbigueo((string)($this->config['ubigeo'] ?? '150101'))
            ->setDepartamento((string)($this->config['departamento'] ?? 'LIMA'))
            ->setProvincia((string)($this->config['provincia'] ?? 'LIMA'))
            ->setDistrito((string)($this->config['distrito'] ?? 'LIMA'))
            ->setUrbanizacion((string)($this->config['urbanizacion'] ?? '-'))
            ->setDireccion((string)($this->config['direccion'] ?? '-'))
            ->setCodLocal((string)($this->config['codigo_local_anexo'] ?? '0000'));

        return (new Company())
            ->setRuc((string)$this->config['ruc'])
            ->setRazonSocial((string)$this->config['razon_social'])
            ->setNombreComercial((string)($this->config['nombre_comercial'] ?? $this->config['razon_social']))
            ->setAddress($address);
    }

    private function buildClient(array $cliente): Client {
        $tipoDoc = trim((string)($cliente['tipo_doc'] ?? '1'));
        $numDoc  = trim((string)($cliente['numero_doc'] ?? '00000000'));
        $rzn     = trim((string)($cliente['razon_social'] ?? ''));

        if ($tipoDoc === '' || $tipoDoc === '-') $tipoDoc = '0';
        if ($numDoc === '' || $numDoc === '-') $numDoc = '00000000';
        if ($rzn === '') $rzn = 'CLIENTES VARIOS';

        return (new Client())
            ->setTipoDoc($tipoDoc)
            ->setNumDoc($numDoc)
            ->setRznSocial($rzn);
    }

    /**
     * Enviar comprobante (Factura 01, Boleta 03, Nota de Crédito 07 o Nota de Débito 08) a SUNAT con Greenter.
     */
    public function enviarComprobante(array $comprobante, array $detalles, array $cliente): array {
        $nombre = $this->nombreArchivo($comprobante);
        try {
            $this->guardarDataJson($nombre, $comprobante, $detalles, $cliente);

            if (empty($this->config['cert_path']) || !file_exists($this->config['cert_path'])) {
                $this->log("MODO SIN CERTIFICADO: {$nombre} guardado sin enviar");
                return [
                    'exito'        => false,
                    'codigo'       => 'SIN_CERT',
                    'descripcion'  => 'Comprobante guardado localmente. No se encontró certificado digital para firmar.',
                    'xml_firmado'  => '',
                    'codigo_hash'  => '',
                    'cdr_xml'      => '',
                    'estado_sunat' => 'pendiente',
                ];
            }

            $see = $this->buildSee();
            $doc = $this->buildDocumentoGreenter($comprobante, $detalles, $cliente);

            // Evitar que avisos E_DEPRECATED de PHP 8.x en vendor/greenter contaminen el XML
            $prevErrLevel = error_reporting();
            error_reporting($prevErrLevel & ~E_DEPRECATED & ~E_USER_DEPRECATED);
            try {
                // Generar y guardar XML firmado
                $xmlFirmado = $see->getXmlSigned($doc);
                $hash       = $this->extraerHashDeXml($xmlFirmado);
                $this->guardar($this->carpetas['firma'], $nombre . '.xml', $xmlFirmado);
                $this->guardar($this->carpetas['repo'], $nombre . '.xml', $xmlFirmado);
                $this->log("GREENTER FIRMA: {$nombre}.xml firmado");

                $result = $see->send($doc);
            } finally {
                error_reporting($prevErrLevel);
            }

            if (!$result->isSuccess()) {
                $err  = $result->getError();
                $code = $err ? (string)$err->getCode() : 'ERR';
                $msg  = $err ? (string)$err->getMessage() : 'Error desconocido al enviar a SUNAT con Greenter.';
                $this->log("GREENTER ERROR [{$nombre}]: [{$code}] {$msg}");

                $esRechazo = is_numeric($code) && intval($code) >= 2000 && intval($code) < 4000;
                return [
                    'exito'        => false,
                    'codigo'       => $code,
                    'descripcion'  => $msg,
                    'xml_firmado'  => $xmlFirmado,
                    'codigo_hash'  => $hash,
                    'cdr_xml'      => '',
                    'estado_sunat' => $esRechazo ? 'rechazado' : 'pendiente',
                ];
            }

            $cdrZip = $result->getCdrZip();
            $cdrXml = $this->guardarCdrZip($cdrZip, $nombre);
            $cdr    = $result->getCdrResponse();
            $parsed = $this->interpretarCdrResponse($cdr, $nombre);

            return [
                'exito'        => $parsed['exito'],
                'codigo'       => $parsed['codigo'],
                'descripcion'  => $parsed['descripcion'],
                'xml_firmado'  => $xmlFirmado,
                'codigo_hash'  => $hash,
                'cdr_xml'      => $cdrXml,
                'estado_sunat' => $parsed['estado_sunat'],
            ];
        } catch (Exception $e) {
            $this->log("GREENTER EXCEPTION [{$nombre}]: " . $e->getMessage());
            return [
                'exito'        => false,
                'codigo'       => 'ERR',
                'descripcion'  => $e->getMessage(),
                'xml_firmado'  => $xmlFirmado ?? null,
                'codigo_hash'  => $hash ?? '',
                'cdr_xml'      => null,
                'estado_sunat' => 'pendiente',
            ];
        }
    }

    /**
     * Construye el objeto Invoice o Note de Greenter a partir de los arreglos de Farvexis.
     */
    private function buildDocumentoGreenter(array $c, array $detalles, array $cliente) {
        $tipoDoc    = (string)$c['tipo_doc'];
        $moneda     = (string)($c['moneda'] ?? 'PEN');
        $company    = $this->buildCompany();
        $clientObj  = $this->buildClient($cliente);
        $tzLima     = new DateTimeZone('America/Lima');
        $fechaEmi   = new DateTime(($c['fecha_emision'] ?? date('Y-m-d')) . ' ' . ($c['hora_emision'] ?? date('H:i:s')), $tzLima);

        $gravado    = round((float)($c['subtotal_gravado'] ?? 0), 2);
        $exonerado  = round((float)($c['subtotal_exonerado'] ?? 0), 2);
        $inafecto   = round((float)($c['subtotal_inafecto'] ?? 0), 2);
        $gratuito   = round((float)($c['subtotal_gratuito'] ?? 0), 2);
        $igvTotal   = round((float)($c['igv_total'] ?? 0), 2);
        $total      = round((float)($c['total'] ?? 0), 2);
        $valorVenta = round($gravado + $exonerado + $inafecto, 2);

        $items = [];
        $igvPct = (float)($this->config['igv_porcentaje'] ?? 18);

        foreach ($detalles as $d) {
            $q        = (float)($d['cantidad'] ?? 1);
            $igvTipo  = (string)($d['igv_tipo'] ?? '20');
            $valUnit  = (float)($d['precio_unitario'] ?? 0);
            $precCon  = (float)($d['precio_con_igv'] ?? $valUnit);
            $valVenta = round((float)($d['valor_venta'] ?? ($q * $valUnit)), 2);
            $igvItem  = round((float)($d['igv_monto'] ?? 0), 2);
            $esGrat   = !in_array($igvTipo, ['10', '20', '30'], true);

            $item = (new SaleDetail())
                ->setCodProducto((string)($d['codigo'] ?? $d['codigo_producto'] ?? 'PROD'))
                ->setUnidad((string)($d['unidad_medida'] ?? 'NIU'))
                ->setCantidad($q)
                ->setDescripcion((string)($d['descripcion'] ?? 'PRODUCTO'))
                ->setMtoBaseIgv($valVenta)
                ->setPorcentajeIgv($igvTipo === '10' ? $igvPct : 0.00)
                ->setIgv($igvItem)
                ->setTipAfeIgv($igvTipo)
                ->setTotalImpuestos($igvItem)
                ->setMtoValorVenta($valVenta);

            if ($esGrat) {
                $item->setMtoValorUnitario(0.00)
                     ->setMtoValorGratuito($precCon > 0 ? $precCon : $valUnit)
                     ->setMtoPrecioUnitario(0.00);
            } else {
                $item->setMtoValorUnitario($valUnit)
                     ->setMtoPrecioUnitario($precCon);
            }

            $items[] = $item;
        }

        $legends = [
            (new Legend())
                ->setCode('1000')
                ->setValue($this->xmlHelper->numeroALetras($total, $moneda))
        ];
        if ($gratuito > 0) {
            $legends[] = (new Legend())
                ->setCode('1002')
                ->setValue('TRANSFERENCIA GRATUITA DE UN BIEN Y/O SERVICIO PRESTADO GRATUITAMENTE');
        }

        if ($tipoDoc === '07' || $tipoDoc === '08') {
            $refDoc  = (string)($c['documento_referencia'] ?? '');
            $refTipo = (strpos($refDoc, 'F') === 0) ? '01' : '03';
            $note = (new Note())
                ->setUblVersion('2.1')
                ->setTipoDoc($tipoDoc)
                ->setSerie((string)$c['serie'])
                ->setCorrelativo(str_pad((string)(int)$c['correlativo'], 8, '0', STR_PAD_LEFT))
                ->setFechaEmision($fechaEmi)
                ->setTipDocAfectado($refTipo)
                ->setNumDocfectado($refDoc)
                ->setCodMotivo((string)($c['nota_motivo'] ?? '01'))
                ->setDesMotivo((string)($c['nota_sustento'] ?? ($tipoDoc === '07' ? 'Anulación de la operación' : 'Aumento en el valor')))
                ->setTipoMoneda($moneda)
                ->setCompany($company)
                ->setClient($clientObj)
                ->setMtoIGV($igvTotal)
                ->setTotalImpuestos($igvTotal)
                ->setMtoImpVenta($total)
                ->setDetails($items)
                ->setLegends($legends);
            if ($gravado > 0) $note->setMtoOperGravadas($gravado);
            if ($exonerado > 0) $note->setMtoOperExoneradas($exonerado);
            if ($inafecto > 0) $note->setMtoOperInafectas($inafecto);
            if ($gratuito > 0) {
                $note->setMtoOperGratuitas($gratuito);
                $note->setMtoIGVGratuitas(0.00);
            }
            return $note;
        }

        $invoice = (new Invoice())
            ->setUblVersion('2.1')
            ->setTipoOperacion('0101')
            ->setTipoDoc($tipoDoc)
            ->setSerie((string)$c['serie'])
            ->setCorrelativo(str_pad((string)(int)$c['correlativo'], 8, '0', STR_PAD_LEFT))
            ->setFechaEmision($fechaEmi)
            ->setTipoMoneda($moneda)
            ->setCompany($company)
            ->setClient($clientObj)
            ->setMtoIGV($igvTotal)
            ->setTotalImpuestos($igvTotal)
            ->setValorVenta($valorVenta)
            ->setSubTotal($total)
            ->setMtoImpVenta($total)
            ->setDetails($items)
            ->setLegends($legends);

        if ($gravado > 0) $invoice->setMtoOperGravadas($gravado);
        if ($exonerado > 0) $invoice->setMtoOperExoneradas($exonerado);
        if ($inafecto > 0) $invoice->setMtoOperInafectas($inafecto);
        if ($gratuito > 0) {
            $invoice->setMtoOperGratuitas($gratuito);
            $invoice->setMtoIGVGratuitas(0.00);
        }

        $condPago = strtoupper((string)($c['condicion_pago'] ?? 'CONTADO'));
        if ($condPago === 'CREDITO') {
            $invoice->setFormaPago(new FormaPagoCredito($total));
            $cuotasCfg = $c['cuotas'] ?? [];
            $cuotasObj = [];
            if (!empty($cuotasCfg) && is_array($cuotasCfg)) {
                foreach ($cuotasCfg as $qData) {
                    $fecCuota = $qData['fecha_pago'] ?? ($qData['fecha_vencimiento'] ?? date('Y-m-d', strtotime('+30 days')));
                    $cuotasObj[] = (new Cuota())
                        ->setMoneda($moneda)
                        ->setMonto(round((float)($qData['monto'] ?? $total), 2))
                        ->setFechaPago(new DateTime($fecCuota, $tzLima));
                }
            } else {
                $cuotasObj[] = (new Cuota())
                    ->setMoneda($moneda)
                    ->setMonto($total)
                    ->setFechaPago(new DateTime(date('Y-m-d', strtotime('+30 days')), $tzLima));
            }
            $invoice->setCuotas($cuotasObj);
        } else {
            $invoice->setFormaPago(new FormaPagoContado());
        }

        return $invoice;
    }

    /**
     * Enviar Nota de Crédito o Débito con Greenter.
     */
    public function enviarNota(array $comprobante, array $detalles, array $cliente): array {
        return $this->enviarComprobante($comprobante, $detalles, $cliente);
    }

    /**
     * Enviar Resumen Diario de Boletas (RC) a SUNAT usando Greenter\Model\Summary\Summary.
     */
    public function enviarResumen(array $resumen, array $lineas): array {
        $nombre = $this->config['ruc'] . '-' . $resumen['identificador'];
        try {
            if (empty($this->config['cert_path']) || !file_exists($this->config['cert_path'])) {
                $this->log("MODO SIN CERTIFICADO RC: {$nombre} no enviado");
                return [
                    'exito'        => false,
                    'codigo'       => 'SIN_CERT',
                    'descripcion'  => 'Resumen no enviado. No se encontró certificado digital (.pfx / .pem) para firmar.',
                    'ticket'       => '',
                    'codigo_hash'  => '',
                    'estado_sunat' => 'pendiente',
                ];
            }

            $see = $this->buildSee();

            $parts = explode('-', (string)$resumen['identificador']);
            $correlativo = count($parts) >= 3 ? end($parts) : '001';

            $details = [];
            foreach ($lineas as $l) {
                $tipDocCli = trim((string)($l['tip_doc_usuario'] ?? ''));
                $numDocCli = trim((string)($l['num_doc_usuario'] ?? ''));
                if ($tipDocCli === '' || $tipDocCli === '-') $tipDocCli = '0';
                if ($numDocCli === '' || $numDocCli === '-') $numDocCli = '00000000';

                $det = (new SummaryDetail())
                    ->setTipoDoc((string)($l['tipo_doc'] ?? '03'))
                    ->setSerieNro((string)$l['serie_numero'])
                    ->setEstado((string)($l['tip_estado'] ?? '1'))
                    ->setClienteTipo($tipDocCli)
                    ->setClienteNro($numDocCli)
                    ->setTotal(round((float)($l['tot_imp_cpe'] ?? 0), 2))
                    ->setPorcentajeIgv((float)($this->config['igv_porcentaje'] ?? 18))
                    ->setMtoIGV(round((float)($l['mto_igv'] ?? 0), 2));

                if ((float)($l['tot_val_gravado'] ?? 0) > 0) $det->setMtoOperGravadas(round((float)$l['tot_val_gravado'], 2));
                if ((float)($l['tot_val_exonerado'] ?? 0) > 0) $det->setMtoOperExoneradas(round((float)$l['tot_val_exonerado'], 2));
                if ((float)($l['tot_val_inafecto'] ?? 0) > 0) $det->setMtoOperInafectas(round((float)$l['tot_val_inafecto'], 2));
                if ((float)($l['tot_val_exportado'] ?? 0) > 0) $det->setMtoOperExportacion(round((float)$l['tot_val_exportado'], 2));
                if ((float)($l['tot_val_gratuito'] ?? 0) > 0) $det->setMtoOperGratuitas(round((float)$l['tot_val_gratuito'], 2));
                if ((float)($l['tot_otro_cargo'] ?? 0) > 0) $det->setMtoOtrosCargos(round((float)$l['tot_otro_cargo'], 2));

                if (!empty($l['otros_tributos']) && is_array($l['otros_tributos'])) {
                    foreach ($l['otros_tributos'] as $ot) {
                        $ide = (string)($ot['ide'] ?? '');
                        $mto = round((float)($ot['mto'] ?? 0), 2);
                        if ($mto <= 0) continue;
                        if ($ide === '2000') {
                            $det->setMtoISC($mto);
                        } elseif ($ide === '7152') {
                            $det->setMtoIcbper($mto);
                        } elseif ($ide === '9999') {
                            $det->setMtoOtrosTributos($mto);
                        }
                    }
                }

                $details[] = $det;
            }

            $tzLima = new DateTimeZone('America/Lima');
            $summary = (new Summary())
                ->setFecGeneracion(new DateTime((string)$resumen['fecha_emision'] . ' 12:00:00', $tzLima))
                ->setFecResumen(new DateTime((string)$resumen['fecha_resumen'] . ' 12:00:00', $tzLima))
                ->setCorrelativo((string)$correlativo)
                ->setCompany($this->buildCompany())
                ->setDetails($details);

            // Evitar que avisos E_DEPRECATED de PHP 8.x contaminen el XML
            $prevErrLevel = error_reporting();
            error_reporting($prevErrLevel & ~E_DEPRECATED & ~E_USER_DEPRECATED);
            try {
                // Generar y guardar XML firmado con Greenter
                $xmlFirmado = $see->getXmlSigned($summary);
                $hash       = $this->extraerHashDeXml($xmlFirmado);
                $this->guardar($this->carpetas['firma'], $nombre . '.xml', $xmlFirmado);
                $this->guardar($this->carpetas['repo'], $nombre . '.xml', $xmlFirmado);
                $this->log("GREENTER FIRMA RC: {$nombre}.xml firmado");

                // Enviar a SUNAT (sendSummary)
                $res = $see->send($summary);
            } finally {
                error_reporting($prevErrLevel);
            }
            if (!$res->isSuccess()) {
                $err  = $res->getError();
                $code = $err ? (string)$err->getCode() : 'ERR';
                $msg  = $err ? (string)$err->getMessage() : 'Error al enviar Resumen Diario con Greenter.';
                $this->log("GREENTER ERROR RC [{$nombre}]: [{$code}] {$msg}");

                return [
                    'exito'        => false,
                    'codigo'       => $code,
                    'descripcion'  => $msg,
                    'ticket'       => '',
                    'codigo_hash'  => $hash,
                    'estado_sunat' => 'pendiente',
                ];
            }

            $ticket = (string)$res->getTicket();
            $this->log("GREENTER RC TICKET [{$nombre}]: {$ticket}");

            // Consultar estado del ticket inmediatamente
            try {
                $statusRes = $this->consultarTicket($ticket, $nombre);
                $statusRes['codigo_hash'] = $hash;
                $statusRes['ticket']      = $ticket;
                return $statusRes;
            } catch (Exception $eStatus) {
                $this->log("GREENTER RC TICKET PENDIENTE [{$nombre}] ({$ticket}): " . $eStatus->getMessage());
                return [
                    'exito'        => false,
                    'codigo'       => '98',
                    'descripcion'  => 'Resumen enviado a SUNAT vía Greenter (Ticket: ' . $ticket . '). En proceso de validación; consulte el ticket en unos segundos.',
                    'ticket'       => $ticket,
                    'codigo_hash'  => $hash,
                    'estado_sunat' => 'procesando',
                ];
            }
        } catch (Exception $e) {
            $this->log("GREENTER EXCEPTION RC [{$nombre}]: " . $e->getMessage());
            return [
                'exito'        => false,
                'codigo'       => 'ERR',
                'descripcion'  => $e->getMessage(),
                'ticket'       => '',
                'codigo_hash'  => $hash ?? '',
                'estado_sunat' => 'pendiente',
            ];
        }
    }

    /**
     * Consultar el estado de un ticket de Resumen Diario (RC) o Baja (RA) en SUNAT con Greenter.
     */
    public function consultarTicket(string $ticket, string $nombre): array {
        $prevErrLevel = error_reporting();
        error_reporting($prevErrLevel & ~E_DEPRECATED & ~E_USER_DEPRECATED);
        try {
            $result = null;
            for ($intento = 1; $intento <= 2; $intento++) {
                $see    = $this->buildSee();
                $result = $see->getStatus($ticket);
                if ($result->isSuccess()) {
                    break;
                }
                $errMsg = $result->getError() ? (string)$result->getError()->getMessage() : '';
                if ($intento < 2 && stripos($errMsg, 'Error Fetching http headers') !== false) {
                    $this->log("GREENTER getStatus [{$ticket}]: Reintentando por Error Fetching http headers...");
                    usleep(800000);
                    continue;
                }
                break;
            }
        } finally {
            error_reporting($prevErrLevel);
        }

        if (!$result->isSuccess()) {
            $err  = $result->getError();
            $code = $err ? (string)$err->getCode() : 'ERR';
            $msg  = $err ? (string)$err->getMessage() : 'Error al consultar ticket en SUNAT.';
            $this->log("GREENTER getStatus [{$ticket}]: [{$code}] {$msg}");

            // Código 98 = En proceso
            if ($code === '98' || stripos($msg, 'proceso') !== false) {
                return [
                    'exito'        => false,
                    'codigo'       => '98',
                    'descripcion'  => 'SUNAT aún está procesando el Resumen Diario (código 98). Intente consultar nuevamente en unos segundos.',
                    'ticket'       => $ticket,
                    'estado_sunat' => 'procesando',
                ];
            }

            // Si SUNAT devolvió CDR de rechazo (código 99)
            $cdrZip = $result->getCdrZip();
            if (!empty($cdrZip)) {
                $cdrXml = $this->guardarCdrZip($cdrZip, $nombre);
                $cdr    = $result->getCdrResponse();
                if ($cdr) {
                    $parsed = $this->interpretarCdrResponse($cdr, $nombre);
                    $parsed['ticket']  = $ticket;
                    $parsed['cdr_xml'] = $cdrXml;
                    return $parsed;
                }
            }

            return [
                'exito'        => false,
                'codigo'       => $code,
                'descripcion'  => $msg,
                'ticket'       => $ticket,
                'estado_sunat' => ($code === '99' || (is_numeric($code) && intval($code) >= 2000 && intval($code) < 4000)) ? 'rechazado' : 'procesando',
            ];
        }

        $cdrZip = $result->getCdrZip();
        $cdrXml = $this->guardarCdrZip($cdrZip, $nombre);
        $cdr    = $result->getCdrResponse();
        $parsed = $this->interpretarCdrResponse($cdr, $nombre);

        return [
            'exito'        => $parsed['exito'],
            'codigo'       => $parsed['codigo'],
            'descripcion'  => $parsed['descripcion'],
            'ticket'       => $ticket,
            'cdr_xml'      => $cdrXml,
            'estado_sunat' => $parsed['estado_sunat'],
        ];
    }

    /**
     * Comunicación de baja (anulación) usando Greenter\Model\Voided\Voided.
     */
    public function enviarBaja(string $serie, int $correlativo, string $tipoDoc, string $motivo): array {
        $ruc    = (string)$this->config['ruc'];
        $corr   = '001';
        $nombre = "{$ruc}-RA-" . date('Ymd') . "-{$corr}";

        try {
            $see = $this->buildSee();

            $detail = (new VoidedDetail())
                ->setTipoDoc($tipoDoc)
                ->setSerie($serie)
                ->setCorrelativo((string)$correlativo)
                ->setDesMotivoBaja($motivo);

            $tzLima = new DateTimeZone('America/Lima');
            $voided = (new Voided())
                ->setCorrelativo($corr)
                ->setFecGeneracion(new DateTime('now', $tzLima))
                ->setFecComunicacion(new DateTime('now', $tzLima))
                ->setCompany($this->buildCompany())
                ->setDetails([$detail]);

            $xmlFirmado = $see->getXmlSigned($voided);
            $this->guardar($this->carpetas['firma'], $nombre . '.xml', $xmlFirmado);

            $res = $see->send($voided);
            if (!$res->isSuccess()) {
                $err = $res->getError();
                throw new Exception($err ? ($err->getCode() . ' - ' . $err->getMessage()) : 'Error enviando baja.');
            }

            $ticket = (string)$res->getTicket();
            $this->log("GREENTER BAJA enviada: {$serie}-{$correlativo} (Ticket: {$ticket})");
            return ['exito' => true, 'ticket' => $ticket, 'descripcion' => 'Baja enviada correctamente. Ticket: ' . $ticket];
        } catch (Exception $e) {
            $this->log("GREENTER ERROR BAJA [{$nombre}]: " . $e->getMessage());
            return ['exito' => false, 'descripcion' => $e->getMessage()];
        }
    }

    /**
     * Consultar CDR por número de comprobante usando Greenter ConsultCdrService.
     */
    public function consultarCdr(string $ruc, string $tipoDoc, string $serie, int $correlativo): array {
        try {
            if (!extension_loaded('soap')) {
                throw new Exception("La extensión PHP 'soap' no está habilitada.");
            }
            $soapClient = new SoapClient(SunatEndpoints::FE_CONSULTA_CDR);
            $soapClient->setCredentials($ruc . $this->config['usuario_sol'], $this->config['clave_sol']);

            $service = new ConsultCdrService();
            $service->setClient($soapClient);

            $result = $service->getStatusCdr($ruc, $tipoDoc, $serie, $correlativo);
            if (!$result->isSuccess()) {
                $err = $result->getError();
                return ['exito' => false, 'descripcion' => $err ? $err->getMessage() : 'Error al consultar CDR.'];
            }

            $nombre = "{$ruc}-{$tipoDoc}-{$serie}-" . str_pad((string)$correlativo, 8, '0', STR_PAD_LEFT);
            if ($result->getCdrZip()) {
                $this->guardarCdrZip($result->getCdrZip(), $nombre);
            }
            $cdr    = $result->getCdrResponse();
            $parsed = $this->interpretarCdrResponse($cdr, $nombre);
            return [
                'exito'       => $parsed['exito'],
                'codigo'      => $parsed['codigo'],
                'descripcion' => $parsed['descripcion'],
            ];
        } catch (Exception $e) {
            return ['exito' => false, 'descripcion' => $e->getMessage()];
        }
    }

    private function interpretarCdrResponse(?CdrResponse $cdr, string $nombre): array {
        if (!$cdr) {
            return [
                'exito'        => false,
                'codigo'       => 'ERR',
                'descripcion'  => 'SUNAT no devolvió detalle CDR.',
                'estado_sunat' => 'pendiente',
            ];
        }

        $code = (string)$cdr->getCode();
        $desc = (string)$cdr->getDescription();
        $notes = $cdr->getNotes();
        if (!empty($notes)) {
            $desc .= ' | Obs: ' . implode('; ', $notes);
        }

        $esAceptado  = ($code === '0' || $code === '0000' || (is_numeric($code) && intval($code) >= 4000));
        $estadoSunat = $esAceptado ? 'aceptado' : 'rechazado';

        $this->log("GREENTER RPTA [{$nombre}]: Código={$code} - {$desc}");
        return [
            'exito'        => $esAceptado,
            'codigo'       => $code,
            'descripcion'  => $desc,
            'estado_sunat' => $estadoSunat,
        ];
    }

    private function guardarCdrZip(?string $cdrZipBytes, string $nombre): string {
        if (empty($cdrZipBytes)) {
            return '';
        }
        $this->guardar($this->carpetas['rpta'], 'R-' . $nombre . '.zip', $cdrZipBytes);

        $cdrXml = '';
        $tmpZip = tempnam(sys_get_temp_dir(), 'cdr_') . '.zip';
        file_put_contents($tmpZip, $cdrZipBytes);
        $zip = new ZipArchive();
        if ($zip->open($tmpZip) === true) {
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $fn = $zip->getNameIndex($i);
                if (str_ends_with(strtolower($fn), '.xml')) {
                    $cdrXml = (string)$zip->getFromIndex($i);
                    break;
                }
            }
            $zip->close();
        }
        @unlink($tmpZip);

        if ($cdrXml !== '') {
            $this->guardar($this->carpetas['rpta'], 'R-' . $nombre . '.xml', $cdrXml);
        }
        return $cdrXml;
    }

    private function extraerHashDeXml(string $xml): string {
        if (preg_match('/<ds:DigestValue[^>]*>(.*?)<\/ds:DigestValue>/si', $xml, $m)) {
            return trim($m[1]);
        }
        if (preg_match('/<DigestValue[^>]*>(.*?)<\/DigestValue>/si', $xml, $m)) {
            return trim($m[1]);
        }
        return '';
    }

    private function nombreArchivo(array $comprobante): string {
        return $this->config['ruc']
            . '-' . $comprobante['tipo_doc']
            . '-' . $comprobante['serie']
            . '-' . str_pad((string)$comprobante['correlativo'], 8, '0', STR_PAD_LEFT);
    }

    private function guardar(string $dir, string $archivo, string $contenido): void {
        if (!is_dir($dir)) mkdir($dir, 0755, true);
        file_put_contents($dir . $archivo, $contenido);
    }

    private function inicializarCarpetas(): void {
        foreach ($this->carpetas as $ruta) {
            if (!is_dir($ruta)) {
                mkdir($ruta, 0755, true);
            }
        }
    }

    private function guardarDataJson(string $nombre, array $comprobante, array $detalles, array $cliente): void {
        $carpetaData = $this->carpetas['data'];
        if (!is_dir($carpetaData)) mkdir($carpetaData, 0755, true);

        $snapshot = [
            '_id'       => $comprobante['id'] ?? null,
            '_nombre'   => $nombre,
            '_generado' => date('Y-m-d H:i:s'),
            '_motor'    => 'greenter/lite',
            '_ambiente' => $this->config['ambiente'],
            'emisor'    => [
                'ruc'          => $this->config['ruc'],
                'razon_social' => $this->config['razon_social'],
                'direccion'    => $this->config['direccion'],
                'ubigeo'       => $this->config['ubigeo'],
            ],
            'cliente'     => $cliente,
            'comprobante' => $comprobante,
            'items'       => $detalles,
        ];

        file_put_contents(
            $carpetaData . $nombre . '.json',
            json_encode($snapshot, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)
        );
    }

    private function log(string $msg): void {
        $dir = $this->carpetas['logs'];
        if (!is_dir($dir)) mkdir($dir, 0755, true);
        $file = $dir . 'sunat_' . date('Y-m') . '.log';
        file_put_contents($file, '[' . date('Y-m-d H:i:s') . '] ' . $msg . PHP_EOL, FILE_APPEND | LOCK_EX);
    }
}
