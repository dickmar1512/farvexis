<?php

#[AllowDynamicProperties]
class ResumenBoletaData
{
    public static $sfsBaseDir = '../efact1.3.4';

    public static function getListaSituacion()
    {
        return [
            "01" => "Por Generar XML",
            "02" => "XML Generado",
            "03" => "Enviado y Aceptado SUNAT",
            "04" => "Enviado y Aceptado SUNAT con Obs.",
            "05" => "Rechazado por SUNAT",
            "06" => "Con Errores",
            "07" => "Por Validar XML",
            "08" => "Enviado a SUNAT Por Procesar",
            "09" => "Enviado a SUNAT Procesando",
            "10" => "Rechazado por SUNAT",
            "11" => "Enviado y Aceptado SUNAT",
            "12" => "Enviado y Aceptado SUNAT con Obs."
        ];
    }

    public static function getNombreSituacion($codigo)
    {
        $lista = self::getListaSituacion();
        return isset($lista[$codigo]) ? $lista[$codigo] : 'Pendiente';
    }

    public static function mapEstadoDirectoASitu($estadoSunat)
    {
        switch (strtolower(trim((string)$estadoSunat))) {
            case 'aceptado':
                return '03';
            case 'procesando':
                return '09';
            case 'rechazado':
                return '05';
            case 'pendiente':
                return '01';
            default:
                return '';
        }
    }

    public static function esAceptado($codigo)
    {
        return in_array((string)$codigo, ["03", "04", "11", "12"], true);
    }

    public static function esEnviadoSunat($codigo)
    {
        return in_array((string)$codigo, ["03", "04", "08", "09", "11", "12"], true);
    }

    public static function ensureTables()
    {
        static $checked = false;
        if ($checked) {
            return;
        }
        $con = Database::getCon();
        $chk1 = $con->query("SHOW TABLES LIKE 'resumen_boleta'");
        $chk2 = $con->query("SHOW TABLES LIKE 'resumen_boleta_detalle'");

        if (!$chk1 || $chk1->num_rows === 0) {
            $sql1 = "CREATE TABLE IF NOT EXISTS `resumen_boleta` (
                `id` INT(11) NOT NULL AUTO_INCREMENT,
                `ruc` VARCHAR(15) NOT NULL,
                `identificador` VARCHAR(30) NOT NULL,
                `num_docu` VARCHAR(25) NOT NULL,
                `nom_arch` VARCHAR(60) NOT NULL,
                `fecha_emision` DATE NOT NULL,
                `fecha_resumen` DATE NOT NULL,
                `correlativo` INT(11) NOT NULL,
                `total_boletas` INT(11) NOT NULL DEFAULT 0,
                `total_importe` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
                `ticket` VARCHAR(50) DEFAULT NULL,
                `estado_sunat` VARCHAR(20) NOT NULL DEFAULT 'pendiente',
                `cdr_codigo` VARCHAR(20) DEFAULT NULL,
                `cdr_descripcion` TEXT DEFAULT NULL,
                `codigo_hash` VARCHAR(255) DEFAULT NULL,
                `fecha_envio_sunat` DATETIME DEFAULT NULL,
                `user_id` INT(11) DEFAULT NULL,
                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uk_resumen_identificador` (`identificador`),
                KEY `idx_resumen_fecha_emision` (`fecha_emision`),
                KEY `idx_resumen_fecha_resumen` (`fecha_resumen`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
            $con->query($sql1);
        } else {
            // Asegurar columnas de envío directo SUNAT si la tabla existía sin ellas
            $colsNeeded = [
                'ticket'            => "VARCHAR(50) DEFAULT NULL",
                'estado_sunat'      => "VARCHAR(20) NOT NULL DEFAULT 'pendiente'",
                'cdr_codigo'        => "VARCHAR(20) DEFAULT NULL",
                'cdr_descripcion'   => "TEXT DEFAULT NULL",
                'codigo_hash'       => "VARCHAR(255) DEFAULT NULL",
                'fecha_envio_sunat' => "DATETIME DEFAULT NULL"
            ];
            $existingCols = [];
            $resCols = $con->query("SHOW COLUMNS FROM `resumen_boleta`");
            if ($resCols) {
                while ($c = $resCols->fetch_assoc()) {
                    $existingCols[$c['Field']] = true;
                }
            }
            foreach ($colsNeeded as $colName => $colDef) {
                if (!isset($existingCols[$colName])) {
                    $con->query("ALTER TABLE `resumen_boleta` ADD COLUMN `$colName` $colDef");
                }
            }
        }

        if (!$chk2 || $chk2->num_rows === 0) {
            $sql2 = "CREATE TABLE IF NOT EXISTS `resumen_boleta_detalle` (
                `id` INT(11) NOT NULL AUTO_INCREMENT,
                `resumen_id` INT(11) NOT NULL,
                `boleta_id` INT(11) NOT NULL,
                `sell_id` INT(11) DEFAULT NULL,
                `tipo_doc` VARCHAR(2) NOT NULL DEFAULT '03',
                `serie` VARCHAR(10) NOT NULL,
                `comprobante` VARCHAR(15) NOT NULL,
                `tip_estado` VARCHAR(2) NOT NULL DEFAULT '1',
                `importe` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
                PRIMARY KEY (`id`),
                KEY `idx_rbd_resumen` (`resumen_id`),
                KEY `idx_rbd_boleta` (`boleta_id`),
                KEY `idx_rbd_comp` (`serie`, `comprobante`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
            $con->query($sql2);
        }

        $chk3 = $con->query("SHOW TABLES LIKE 'resumen_boleta_historial'");
        if (!$chk3 || $chk3->num_rows === 0) {
            $sql3 = "CREATE TABLE IF NOT EXISTS `resumen_boleta_historial` (
                `id` INT(11) NOT NULL AUTO_INCREMENT,
                `resumen_id` INT(11) NOT NULL,
                `identificador` VARCHAR(30) NOT NULL,
                `ticket` VARCHAR(50) DEFAULT NULL,
                `estado_sunat` VARCHAR(20) NOT NULL DEFAULT 'pendiente',
                `cdr_codigo` VARCHAR(20) DEFAULT NULL,
                `observacion` TEXT DEFAULT NULL,
                `modo` VARCHAR(15) NOT NULL DEFAULT 'sunat',
                `user_id` INT(11) DEFAULT NULL,
                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                KEY `idx_rbh_resumen` (`resumen_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
            $con->query($sql3);
        }

        $checked = true;
    }

    /**
     * Registra un intento / observación en el historial de un Resumen Diario.
     */
    public static function registrarHistorialIntento($resumenId, $identificador, $ticket, $estadoSunat, $cdrCodigo, $observacion, $modo = 'sunat', $userId = 0)
    {
        self::ensureTables();
        $con = Database::getCon();
        $stmt = $con->prepare(
            "INSERT INTO resumen_boleta_historial
                (resumen_id, identificador, ticket, estado_sunat, cdr_codigo, observacion, modo, user_id, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())"
        );
        if (!$stmt) return;
        $rid = intval($resumenId);
        $uid = intval($userId);
        $stmt->bind_param("issssssi", $rid, $identificador, $ticket, $estadoSunat, $cdrCodigo, $observacion, $modo, $uid);
        $stmt->execute();
        $stmt->close();
    }

    /**
     * Busca si ya existe un resumen NO aceptado para exactamente el mismo grupo de boletas y fecha de emisión.
     */
    private static function findResumenExistentePorGrupo($fechaEmision, array $boletaIds)
    {
        $con = Database::getCon();
        $sorted = array_map('intval', $boletaIds);
        sort($sorted);
        $firmaGrupo = implode(',', $sorted);

        $stmt = $con->prepare(
            "SELECT r.id, r.identificador, r.ticket, r.estado_sunat, r.cdr_codigo, r.cdr_descripcion, r.created_at,
                    GROUP_CONCAT(d.boleta_id ORDER BY d.boleta_id ASC SEPARATOR ',') AS grupo_ids
             FROM resumen_boleta r
             INNER JOIN resumen_boleta_detalle d ON d.resumen_id = r.id
             WHERE r.fecha_emision = ?
             GROUP BY r.id
             HAVING grupo_ids = ?
             ORDER BY r.id DESC
             LIMIT 1"
        );
        if (!$stmt) return null;
        $stmt->bind_param("ss", $fechaEmision, $firmaGrupo);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if ($row && strtolower(trim((string)($row['estado_sunat'] ?? ''))) !== 'aceptado') {
            return $row;
        }
        return null;
    }

    public static function openSfsSqlite()
    {
        $dbPath = self::$sfsBaseDir . '/bd/BDFacturador.db';
        if (file_exists($dbPath) && class_exists('SQLite3')) {
            try {
                return new SQLite3($dbPath, SQLITE3_OPEN_READONLY);
            } catch (Exception $e) {
                error_log("Error SQLite SFS: " . $e->getMessage());
            }
        }
        return null;
    }

    /**
     * Obtiene el siguiente correlativo (entero >= 1) para la fecha de resumen (YYYY-MM-DD),
     * verificando MySQL, storage/, BDFacturador.db y las carpetas de SFS para evitar colisiones.
     */
    public static function getNextCorrelativo($ruc, $fechaResumen)
    {
        self::ensureTables();
        $con = Database::getCon();
        $fechaCompacta = str_replace('-', '', $fechaResumen); // YYYYMMDD
        $maxCorr = 0;

        // 1. Verificar en MySQL
        $stmt = $con->prepare("SELECT MAX(correlativo) AS max_c FROM resumen_boleta WHERE fecha_resumen = ?");
        if ($stmt) {
            $stmt->bind_param("s", $fechaResumen);
            $stmt->execute();
            $res = $stmt->get_result();
            if ($row = $res->fetch_assoc()) {
                $maxCorr = max($maxCorr, intval($row['max_c']));
            }
            $stmt->close();
        }

        // 2. Verificar en BDFacturador.db si existe
        $sqlite = self::openSfsSqlite();
        if ($sqlite) {
            $like1 = $sqlite->escapeString('RC-' . $fechaCompacta . '-%');
            $like2 = $sqlite->escapeString($fechaCompacta . '-%');
            $res = $sqlite->query("SELECT NUM_DOCU FROM DOCUMENTO WHERE TIP_DOCU = 'RC' AND (NUM_DOCU LIKE '$like1' OR NUM_DOCU LIKE '$like2')");
            if ($res) {
                while ($row = $res->fetchArray(SQLITE3_ASSOC)) {
                    $parts = explode('-', $row['NUM_DOCU']);
                    if (count($parts) >= 2) {
                        $maxCorr = max($maxCorr, intval(end($parts)));
                    }
                }
            }
            $sqlite->close();
        }

        // 3. Verificar en carpetas de storage/ (envío directo) y SFS
        $dirs = [
            'storage/FIRMA',
            'storage/ENVIO',
            'storage/RPTA',
            'storage/PARSE',
            self::$sfsBaseDir . '/sunat_archivos/sfs/DATA',
            self::$sfsBaseDir . '/sunat_archivos/sfs/FIRMA',
            self::$sfsBaseDir . '/sunat_archivos/sfs/ENVIO',
            self::$sfsBaseDir . '/sunat_archivos/sfs/RPTA',
            self::$sfsBaseDir . '/data_ori'
        ];
        $pattern = '/' . preg_quote($ruc . '-RC-' . $fechaCompacta . '-', '/') . '(\d+)/i';
        foreach ($dirs as $dir) {
            if (!is_dir($dir)) continue;
            $files = glob($dir . '/*-RC-' . $fechaCompacta . '-*');
            if ($files) {
                foreach ($files as $f) {
                    if (preg_match($pattern, basename($f), $m)) {
                        $maxCorr = max($maxCorr, intval($m[1]));
                    }
                }
            }
        }

        return $maxCorr + 1;
    }

    /**
     * Busca un documento RC en BDFacturador.db tolerando NUM_DOCU con o sin prefijo 'RC-' y NOM_ARCH.
     */
    public static function findSfsResumenDoc($sqlite, $identificador, $numDocu = '', $nomArch = '')
    {
        if (!$sqlite) return null;
        $conds = [];
        if ($identificador !== '') {
            $conds[] = "NUM_DOCU = '" . $sqlite->escapeString($identificador) . "'";
        }
        if ($numDocu !== '' && $numDocu !== $identificador) {
            $conds[] = "NUM_DOCU = '" . $sqlite->escapeString($numDocu) . "'";
        }
        if ($nomArch !== '') {
            $conds[] = "NOM_ARCH = '" . $sqlite->escapeString($nomArch) . "'";
        }
        if (empty($conds)) return null;
        $q = $sqlite->query("SELECT * FROM DOCUMENTO WHERE TIP_DOCU = 'RC' AND (" . implode(' OR ', $conds) . ") LIMIT 1");
        if ($q && ($doc = $q->fetchArray(SQLITE3_ASSOC))) {
            return $doc;
        }
        return null;
    }

    /**
     * Obtiene boletas de una fecha de emisión con su estado SUNAT (directo y/o SFS) y último resumen asociado.
     */
    public static function getBoletasPorFecha($fechaEmision)
    {
        self::ensureTables();
        $con = Database::getCon();

        $stmt = $con->prepare(
            "SELECT bol.id AS boleta_id, bol.RUC, bol.TIPO, bol.SERIE, bol.COMPROBANTE, bol.EXTRA1 AS sell_id,
                    cab.fecEmision, cab.horEmision, cab.tipDocUsuario, cab.numDocUsuario, cab.rznSocialUsuario,
                    cab.tipMoneda, cab.sumTotTributos, cab.sumTotValVenta, cab.sumPrecioVenta,
                    cab.sumDescTotal, cab.sumOtrosCargos, cab.sumImpVenta,
                    s.estado AS sell_estado, s.total AS sell_total,
                    s.estado_sunat AS sell_estado_sunat, s.fecha_envio_sunat AS sell_fecha_envio_sunat,
                    s.cdr_descripcion AS sell_cdr_descripcion
             FROM cab
             INNER JOIN boleta bol ON cab.ID_TIPO_DOC = bol.id
             LEFT JOIN sell s ON s.id = bol.EXTRA1
             WHERE cab.TIPO_DOC = 3 AND cab.fecEmision = ?
             ORDER BY bol.SERIE ASC, bol.COMPROBANTE ASC"
        );
        $stmt->bind_param("s", $fechaEmision);
        $stmt->execute();
        $res = $stmt->get_result();

        $boletas = [];
        while ($row = $res->fetch_assoc()) {
            $boletas[] = $row;
        }
        $stmt->close();

        // Mapear último resumen enviado por cada boleta_id
        $resumenesPorBoleta = [];
        if (!empty($boletas)) {
            $ids = array_map(function ($b) { return intval($b['boleta_id']); }, $boletas);
            $idList = implode(',', $ids);
            $qRes = $con->query(
                "SELECT d.boleta_id, d.tip_estado, r.identificador, r.num_docu, r.nom_arch,
                        r.fecha_resumen, r.created_at, r.ticket, r.estado_sunat, r.cdr_descripcion
                 FROM resumen_boleta_detalle d
                 INNER JOIN resumen_boleta r ON r.id = d.resumen_id
                 WHERE d.boleta_id IN ($idList)
                 ORDER BY r.id DESC"
            );
            if ($qRes) {
                while ($rr = $qRes->fetch_assoc()) {
                    $bid = intval($rr['boleta_id']);
                    if (!isset($resumenesPorBoleta[$bid])) {
                        $resumenesPorBoleta[$bid] = $rr;
                    }
                }
            }
        }

        // Consultar estados directos + fallback SQLite SFS
        $sqlite = self::openSfsSqlite();
        foreach ($boletas as &$b) {
            $numDoc = $b['SERIE'] . '-' . $b['COMPROBANTE'];
            $b['comprobante_completo'] = $numDoc;
            $b['ind_situ'] = '';
            $b['estado_sfs'] = 'Pendiente de envío';
            $b['des_obse'] = '';
            $b['fec_envi'] = '-';

            $estadoDirecto = strtolower(trim((string)($b['sell_estado_sunat'] ?? '')));
            if ($estadoDirecto === 'aceptado') {
                $b['ind_situ'] = '03';
                $b['estado_sfs'] = 'Enviado y Aceptado SUNAT';
                $b['des_obse'] = trim((string)($b['sell_cdr_descripcion'] ?? ''));
                $b['fec_envi'] = !empty($b['sell_fecha_envio_sunat']) ? $b['sell_fecha_envio_sunat'] : '-';
            } elseif ($estadoDirecto === 'rechazado') {
                $b['ind_situ'] = '05';
                $b['estado_sfs'] = 'Rechazado por SUNAT';
                $b['des_obse'] = trim((string)($b['sell_cdr_descripcion'] ?? ''));
                $b['fec_envi'] = !empty($b['sell_fecha_envio_sunat']) ? $b['sell_fecha_envio_sunat'] : '-';
            } elseif ($estadoDirecto === 'pendiente') {
                $b['ind_situ'] = '01';
                $b['estado_sfs'] = 'Pendiente de envío';
                $b['des_obse'] = trim((string)($b['sell_cdr_descripcion'] ?? ''));
            } elseif ($sqlite) {
                $esc = $sqlite->escapeString($numDoc);
                $q = $sqlite->query("SELECT IND_SITU, DES_OBSE, FEC_ENVI, NOM_ARCH FROM DOCUMENTO WHERE TIP_DOCU = '03' AND NUM_DOCU = '$esc' LIMIT 1");
                if ($q && ($doc = $q->fetchArray(SQLITE3_ASSOC))) {
                    $b['ind_situ'] = $doc['IND_SITU'] ?? '';
                    $b['estado_sfs'] = self::getNombreSituacion($b['ind_situ']);
                    $b['des_obse'] = trim((string)($doc['DES_OBSE'] ?? ''));
                    $b['fec_envi'] = !empty($doc['FEC_ENVI']) ? $doc['FEC_ENVI'] : '-';
                }
            }

            // Verificar si tiene nota de crédito
            $nota = NotData::getByIdComprobado($numDoc);
            $b['nota_credito'] = ($nota && $nota->TIPO_DOC == 7) ? ($nota->SERIE . '-' . $nota->COMPROBANTE) : '';

            // Verificar último resumen diario asociado (primero estado directo en MySQL, luego SFS)
            $bid = intval($b['boleta_id']);
            $b['resumen_id_doc'] = '';
            $b['resumen_estado_sfs'] = '';
            $b['resumen_ind_situ'] = '';
            $b['resumen_tip_estado'] = '';
            if (isset($resumenesPorBoleta[$bid])) {
                $rb = $resumenesPorBoleta[$bid];
                $b['resumen_id_doc'] = $rb['identificador'];
                $b['resumen_tip_estado'] = $rb['tip_estado'];

                $rcEstadoDirecto = strtolower(trim((string)($rb['estado_sunat'] ?? '')));
                if ($rcEstadoDirecto !== '' && $rcEstadoDirecto !== 'pendiente') {
                    $b['resumen_ind_situ'] = self::mapEstadoDirectoASitu($rcEstadoDirecto);
                    $b['resumen_estado_sfs'] = self::getNombreSituacion($b['resumen_ind_situ']);
                } elseif ($sqlite) {
                    $docRc = self::findSfsResumenDoc($sqlite, $rb['identificador'], $rb['num_docu'], $rb['nom_arch']);
                    if ($docRc) {
                        $b['resumen_ind_situ'] = $docRc['IND_SITU'] ?? '';
                        $b['resumen_estado_sfs'] = self::getNombreSituacion($b['resumen_ind_situ']);
                    } else {
                        $b['resumen_estado_sfs'] = !empty($rb['ticket']) ? 'En proceso SUNAT' : 'Pendiente';
                    }
                } else {
                    $b['resumen_estado_sfs'] = !empty($rb['ticket']) ? 'En proceso SUNAT' : 'Pendiente';
                }
            }

            $enviadoIndiv = self::esEnviadoSunat($b['ind_situ']);
            $enviadoRc    = self::esEnviadoSunat($b['resumen_ind_situ']);
            $b['ya_enviado_sunat'] = ($enviadoIndiv || $enviadoRc);
            $b['motivo_bloqueo'] = $enviadoIndiv
                ? ('Ya fue enviada a SUNAT de manera individual (' . $b['estado_sfs'] . ')')
                : ($enviadoRc ? ('Ya fue enviada a SUNAT mediante ' . $b['resumen_id_doc'] . ' (' . $b['resumen_estado_sfs'] . ')') : '');
            $b['pendiente_envio'] = !$b['ya_enviado_sunat'];
        }
        unset($b);

        if ($sqlite) {
            $sqlite->close();
        }

        return $boletas;
    }

    /**
     * Sincroniza la tabla `sell` cuando un Resumen Diario (RC) es aceptado por SUNAT.
     */
    public static function sincronizarVentasResumen($resumenId, $identificador)
    {
        $con = Database::getCon();
        $stmt = $con->prepare("SELECT sell_id, tip_estado FROM resumen_boleta_detalle WHERE resumen_id = ?");
        if (!$stmt) return;
        $rid = intval($resumenId);
        $stmt->bind_param("i", $rid);
        $stmt->execute();
        $res = $stmt->get_result();
        $detalles = [];
        while ($row = $res->fetch_assoc()) {
            $detalles[] = $row;
        }
        $stmt->close();

        foreach ($detalles as $d) {
            $sellId = intval($d['sell_id'] ?? 0);
            if ($sellId <= 0) continue;
            if ($d['tip_estado'] === '3') {
                $desc = "ANULADO mediante Resumen Diario ($identificador)";
                $uStmt = $con->prepare("UPDATE sell SET estado = 0, estado_sunat = 'aceptado', cdr_codigo = '0', cdr_descripcion = ?, fecha_envio_sunat = NOW() WHERE id = ?");
                if ($uStmt) {
                    $uStmt->bind_param("si", $desc, $sellId);
                    $uStmt->execute();
                    $uStmt->close();
                }
            } else {
                $desc = "Aceptado mediante Resumen Diario ($identificador)";
                $uStmt = $con->prepare("UPDATE sell SET estado_sunat = 'aceptado', cdr_codigo = '0', cdr_descripcion = ?, fecha_envio_sunat = NOW() WHERE id = ?");
                if ($uStmt) {
                    $uStmt->bind_param("si", $desc, $sellId);
                    $uStmt->execute();
                    $uStmt->close();
                }
            }
        }
    }

    /**
     * Genera y envía un Resumen Diario (RC) vía SunatService (SOAP directo, por defecto)
     * o genera planos .rdi/.trd para SFS ($modo = 'sfs').
     *
     * @param array  $items  Arreglo de ['boleta_id' => int, 'tip_estado' => '1'|'2'|'3']
     * @param int    $userId
     * @param string $modo   'sunat' (envío directo SOAP) | 'sfs' (solo archivos planos .rdi/.trd)
     * @return array
     */
    public static function generarYEnviarResumen(array $items, $userId = 0, $modo = 'sunat')
    {
        self::ensureTables();

        if (empty($items)) {
            throw new Exception("Debe seleccionar al menos una boleta para generar el Resumen Diario.");
        }
        if (count($items) > 500) {
            throw new Exception("SUNAT permite un máximo de 500 comprobantes por Resumen Diario.");
        }

        $con = Database::getCon();
        $empresa = EmpresaData::getDatos();
        if (!$empresa || empty($empresa->Emp_Ruc)) {
            throw new Exception("No se encontraron los datos de la empresa (RUC).");
        }
        $ruc = trim($empresa->Emp_Ruc);

        // Cargar y validar cada boleta
        $registros = [];
        $fechaEmisionUnica = null;
        $totalImporte = 0.0;
        $sqliteVal = self::openSfsSqlite();

        try {
            foreach ($items as $it) {
                $boletaId = intval($it['boleta_id'] ?? 0);
                $tipEstado = trim((string)($it['tip_estado'] ?? '1'));
                if (!in_array($tipEstado, ['1', '2', '3'], true)) {
                    $tipEstado = '1';
                }
                if ($boletaId <= 0) {
                    continue;
                }

                $stmt = $con->prepare(
                    "SELECT bol.id AS boleta_id, bol.SERIE, bol.COMPROBANTE, bol.EXTRA1 AS sell_id,
                            cab.fecEmision, cab.tipDocUsuario, cab.numDocUsuario, cab.tipMoneda,
                            cab.sumTotTributos, cab.sumTotValVenta, cab.sumPrecioVenta,
                            cab.sumOtrosCargos, cab.sumImpVenta,
                            s.estado_sunat AS sell_estado_sunat
                     FROM boleta bol
                     INNER JOIN cab ON cab.ID_TIPO_DOC = bol.id AND cab.TIPO_DOC = 3
                     LEFT JOIN sell s ON s.id = bol.EXTRA1
                     WHERE bol.id = ? LIMIT 1"
                );
                $stmt->bind_param("i", $boletaId);
                $stmt->execute();
                $row = $stmt->get_result()->fetch_assoc();
                $stmt->close();

                if (!$row) {
                    throw new Exception("No se encontró la boleta con ID $boletaId en la base de datos.");
                }

                // Validar que la boleta no haya sido ya enviada a SUNAT (directo, individual SFS o por RC)
                $numCompFull = trim($row['SERIE']) . '-' . trim($row['COMPROBANTE']);
                if (strtolower(trim((string)($row['sell_estado_sunat'] ?? ''))) === 'aceptado') {
                    throw new Exception("La boleta $numCompFull ya fue enviada y aceptada por SUNAT de manera individual y no puede incluirse en el Resumen Diario.");
                }

                $ultRc = self::getUltimoResumenPorComprobante(trim($row['SERIE']), trim($row['COMPROBANTE']));
                if ($ultRc) {
                    $rcSituDirecto = self::mapEstadoDirectoASitu($ultRc['estado_sunat'] ?? '');
                    if (self::esEnviadoSunat($rcSituDirecto)) {
                        throw new Exception("La boleta $numCompFull ya fue enviada a SUNAT mediante {$ultRc['identificador']} (" . self::getNombreSituacion($rcSituDirecto) . ") y no puede volver a enviarse.");
                    }
                    if ($sqliteVal) {
                        $docRc = self::findSfsResumenDoc($sqliteVal, $ultRc['identificador'], $ultRc['num_docu'], $ultRc['nom_arch']);
                        if ($docRc && self::esEnviadoSunat($docRc['IND_SITU'] ?? '')) {
                            throw new Exception("La boleta $numCompFull ya fue enviada a SUNAT mediante {$ultRc['identificador']} (" . self::getNombreSituacion($docRc['IND_SITU']) . ") y no puede volver a enviarse.");
                        }
                    }
                }

                if ($sqliteVal) {
                    $escComp = $sqliteVal->escapeString($numCompFull);
                    $qInd = $sqliteVal->query("SELECT IND_SITU FROM DOCUMENTO WHERE TIP_DOCU = '03' AND NUM_DOCU = '$escComp' LIMIT 1");
                    if ($qInd && ($docInd = $qInd->fetchArray(SQLITE3_ASSOC))) {
                        if (self::esEnviadoSunat($docInd['IND_SITU'] ?? '')) {
                            throw new Exception("La boleta $numCompFull ya fue enviada a SUNAT de manera individual (" . self::getNombreSituacion($docInd['IND_SITU']) . ") y no puede incluirse en el Resumen Diario.");
                        }
                    }
                }

                if ($fechaEmisionUnica === null) {
                    $fechaEmisionUnica = $row['fecEmision'];
                } elseif ($fechaEmisionUnica !== $row['fecEmision']) {
                    throw new Exception("Todas las boletas de un Resumen Diario deben tener la misma fecha de emisión ($fechaEmisionUnica vs {$row['fecEmision']}).");
                }

                // Obtener tributos de la boleta desde tabla tri
                $stmtTri = $con->prepare("SELECT ideTributo, nomTributo, codTipTributo, mtoBaseImponible, mtoTributo FROM tri WHERE TIPO_DOC = 3 AND ID_TIPO_DOC = ?");
                $stmtTri->bind_param("i", $boletaId);
                $stmtTri->execute();
                $resTri = $stmtTri->get_result();
                $tributos = [];
                while ($t = $resTri->fetch_assoc()) {
                    $tributos[] = $t;
                }
                $stmtTri->close();

                $row['tributos'] = $tributos;
                $row['tip_estado'] = $tipEstado;
                $registros[] = $row;
                $totalImporte += floatval($row['sumImpVenta'] ?: $row['sumPrecioVenta']);
            }
        } finally {
            if ($sqliteVal) {
                $sqliteVal->close();
            }
        }

        if (empty($registros)) {
            throw new Exception("No se encontraron boletas válidas para procesar.");
        }

        $fechaResumen  = date('Y-m-d');
        $fechaCompacta = date('Ymd');
        $correlativo   = self::getNextCorrelativo($ruc, $fechaResumen);
        $corrStr       = str_pad((string)$correlativo, 3, '0', STR_PAD_LEFT);

        $identificador = 'RC-' . $fechaCompacta . '-' . $corrStr;
        $numDocu       = $identificador;
        $nomArch       = $ruc . '-' . $identificador;

        $rdiLines = [];
        $trdLines = [];
        $lineasXml = [];
        $linea = 0;

        foreach ($registros as $reg) {
            $linea++;
            $totValGrabado   = 0.0;
            $totValExonerado = 0.0;
            $totValInafecto  = 0.0;
            $totValExportado = 0.0;
            $totValGratuito  = 0.0;

            $baseIgv = 0.0;
            $mtoIgv  = 0.0;
            $otrosTributosTrd = [];

            foreach ($reg['tributos'] as $t) {
                $ide  = trim((string)$t['ideTributo']);
                $base = floatval($t['mtoBaseImponible']);
                $mto  = floatval($t['mtoTributo']);

                switch ($ide) {
                    case '1000': // IGV (Gravado)
                        $totValGrabado += $base;
                        $baseIgv += $base;
                        $mtoIgv  += $mto;
                        break;
                    case '9997': // EXO (Exonerado)
                        $totValExonerado += $base;
                        break;
                    case '9998': // INA (Inafecto)
                        $totValInafecto += $base;
                        break;
                    case '9995': // EXP (Exportación)
                        $totValExportado += $base;
                        break;
                    case '9996': // GRA (Gratuito)
                        $totValGratuito += $base;
                        break;
                    case '2000': // ISC
                    case '9999': // OTROS
                    case '7152': // ICBPER
                        if ($mto > 0) {
                            $otrosTributosTrd[$ide] = [
                                'ide'  => $ide,
                                'nom'  => trim((string)$t['nomTributo']),
                                'cod'  => trim((string)$t['codTipTributo']),
                                'base' => ($otrosTributosTrd[$ide]['base'] ?? 0.0) + $base,
                                'mto'  => ($otrosTributosTrd[$ide]['mto'] ?? 0.0) + $mto,
                            ];
                        }
                        break;
                }
            }

            $totOtroCargo = floatval($reg['sumOtrosCargos'] ?? 0);
            $totImpCpe    = floatval($reg['sumImpVenta'] ?: $reg['sumPrecioVenta']);

            if (empty($reg['tributos'])) {
                $valVenta = floatval($reg['sumTotValVenta'] ?: $totImpCpe);
                $totTrib  = floatval($reg['sumTotTributos'] ?? 0);
                if ($totTrib > 0) {
                    $totValGrabado = $valVenta;
                    $baseIgv = $valVenta;
                    $mtoIgv  = $totTrib;
                } else {
                    $totValExonerado = $valVenta;
                }
            }

            $tipDocUsuario = trim((string)($reg['tipDocUsuario'] ?? ''));
            $numDocUsuario = trim((string)($reg['numDocUsuario'] ?? ''));
            if ($tipDocUsuario === '') $tipDocUsuario = '-';
            if ($numDocUsuario === '') $numDocUsuario = '-';

            $moneda = trim((string)($reg['tipMoneda'] ?? 'PEN'));
            if ($moneda === '') $moneda = 'PEN';

            $idDocResumen = trim($reg['SERIE']) . '-' . str_pad(trim($reg['COMPROBANTE']), 8, '0', STR_PAD_LEFT);

            $lineasXml[] = [
                'tipo_doc'          => '03',
                'serie_numero'      => $idDocResumen,
                'tip_doc_usuario'   => $tipDocUsuario,
                'num_doc_usuario'   => $numDocUsuario,
                'tip_estado'        => $reg['tip_estado'],
                'moneda'            => $moneda,
                'tot_imp_cpe'       => $totImpCpe,
                'tot_val_gravado'   => $totValGrabado,
                'tot_val_exonerado' => $totValExonerado,
                'tot_val_inafecto'  => $totValInafecto,
                'tot_val_exportado' => $totValExportado,
                'tot_val_gratuito'  => $totValGratuito,
                'tot_otro_cargo'    => $totOtroCargo,
                'mto_igv'           => $mtoIgv,
                'otros_tributos'    => array_values($otrosTributosTrd),
            ];

            // Planos SFS (.rdi / .trd)
            $colsRdi = [
                $fechaEmisionUnica,
                $fechaResumen,
                '03',
                $idDocResumen,
                $tipDocUsuario,
                $numDocUsuario,
                $moneda,
                number_format($totValGrabado, 2, '.', ''),
                number_format($totValExonerado, 2, '.', ''),
                number_format($totValInafecto, 2, '.', ''),
                number_format($totValExportado, 2, '.', ''),
                number_format($totValGratuito, 2, '.', ''),
                number_format($totOtroCargo, 2, '.', ''),
                number_format($totImpCpe, 2, '.', ''),
                '',
                '',
                '',
                '',
                '0.00',
                '0.00',
                '0.00',
                '0.00',
                $reg['tip_estado']
            ];
            $rdiLines[] = implode('|', $colsRdi) . '|';

            $trdLines[] = implode('|', [
                $linea,
                '1000',
                'IGV',
                'VAT',
                number_format($baseIgv, 2, '.', ''),
                number_format($mtoIgv, 2, '.', '')
            ]) . '|';

            foreach ($otrosTributosTrd as $ot) {
                $trdLines[] = implode('|', [
                    $linea,
                    $ot['ide'],
                    $ot['nom'],
                    $ot['cod'],
                    number_format($ot['base'], 2, '.', ''),
                    number_format($ot['mto'], 2, '.', '')
                ]) . '|';
            }
        }

        $ticket          = null;
        $estadoSunat     = 'pendiente';
        $cdrCodigo       = null;
        $cdrDescripcion  = null;
        $codigoHash      = null;
        $fechaEnvioSunat = null;
        $archivos        = [];

        if ($modo === 'sfs') {
            $dataDir = self::$sfsBaseDir . '/sunat_archivos/sfs/DATA/';
            if (!is_dir($dataDir)) {
                throw new Exception("No se encontró la carpeta DATA del Facturador SUNAT ($dataDir).");
            }
            $rdiPath = $dataDir . $nomArch . '.rdi';
            $trdPath = $dataDir . $nomArch . '.trd';
            if (file_put_contents($rdiPath, implode("\r\n", $rdiLines) . "\r\n", LOCK_EX) === false) {
                throw new Exception("No se pudo escribir el archivo $rdiPath");
            }
            if (file_put_contents($trdPath, implode("\r\n", $trdLines) . "\r\n", LOCK_EX) === false) {
                throw new Exception("No se pudo escribir el archivo $trdPath");
            }
            $archivos = [$nomArch . '.rdi', $nomArch . '.trd'];
            $cdrDescripcion = 'Archivos planos generados en sfs/DATA/';
        } else {
            // Envío directo a SUNAT mediante SunatService (XML UBL 2.0 + firma .pfx + SOAP sendSummary + getStatus)
            $sunatService = new SunatService();
            $resSunat = $sunatService->enviarResumen([
                'identificador' => $identificador,
                'fecha_emision' => $fechaEmisionUnica,
                'fecha_resumen' => $fechaResumen,
            ], $lineasXml);

            $ticket          = !empty($resSunat['ticket']) ? $resSunat['ticket'] : null;
            $estadoSunat     = $resSunat['estado_sunat'] ?? 'pendiente';
            $cdrCodigo       = isset($resSunat['codigo']) ? (string)$resSunat['codigo'] : null;
            $cdrDescripcion  = $resSunat['descripcion'] ?? null;
            $codigoHash      = !empty($resSunat['codigo_hash']) ? $resSunat['codigo_hash'] : null;
            $fechaEnvioSunat = date('Y-m-d H:i:s');
            $archivos        = [$nomArch . '.xml'];
            if (file_exists('storage/RPTA/R-' . $nomArch . '.zip')) {
                $archivos[] = 'R-' . $nomArch . '.zip';
            }
        }

        // Registrar en MySQL (si ya existe un resumen pendiente/rechazado del mismo grupo de boletas, actualizarlo y guardar historial)
        $totalBoletas = count($registros);
        $uid = intval($userId);
        $boletaIdsGrupo = array_map(function ($r) { return intval($r['boleta_id']); }, $registros);
        $existente = self::findResumenExistentePorGrupo($fechaEmisionUnica, $boletaIdsGrupo);

        if ($existente) {
            $resumenId = intval($existente['id']);
            // Si aún no tiene entradas en historial, respaldar el estado previo antes de actualizar
            $chkHist = $con->query("SELECT COUNT(*) AS cnt FROM resumen_boleta_historial WHERE resumen_id = $resumenId");
            $cntHist = ($chkHist && ($rh = $chkHist->fetch_assoc())) ? intval($rh['cnt']) : 0;
            if ($cntHist === 0) {
                self::registrarHistorialIntento(
                    $resumenId,
                    $existente['identificador'],
                    $existente['ticket'] ?? null,
                    $existente['estado_sunat'] ?? 'pendiente',
                    $existente['cdr_codigo'] ?? null,
                    $existente['cdr_descripcion'] ?? '',
                    'sunat',
                    $uid
                );
            }

            $stmtUpd = $con->prepare(
                "UPDATE resumen_boleta
                 SET ruc = ?, identificador = ?, num_docu = ?, nom_arch = ?, fecha_resumen = ?,
                     correlativo = ?, total_boletas = ?, total_importe = ?, ticket = ?,
                     estado_sunat = ?, cdr_codigo = ?, cdr_descripcion = ?, codigo_hash = ?,
                     fecha_envio_sunat = ?, user_id = ?
                 WHERE id = ?"
            );
            $stmtUpd->bind_param(
                "sssssiidssssssii",
                $ruc,
                $identificador,
                $numDocu,
                $nomArch,
                $fechaResumen,
                $correlativo,
                $totalBoletas,
                $totalImporte,
                $ticket,
                $estadoSunat,
                $cdrCodigo,
                $cdrDescripcion,
                $codigoHash,
                $fechaEnvioSunat,
                $uid,
                $resumenId
            );
            $stmtUpd->execute();
            $stmtUpd->close();

            // Actualizar tip_estado en detalle si cambió
            $stmtUpdDet = $con->prepare("UPDATE resumen_boleta_detalle SET tip_estado = ? WHERE resumen_id = ? AND boleta_id = ?");
            foreach ($registros as $reg) {
                $bid = intval($reg['boleta_id']);
                $stmtUpdDet->bind_param("sii", $reg['tip_estado'], $resumenId, $bid);
                $stmtUpdDet->execute();
            }
            $stmtUpdDet->close();
        } else {
            $stmtIns = $con->prepare(
                "INSERT INTO resumen_boleta
                    (ruc, identificador, num_docu, nom_arch, fecha_emision, fecha_resumen, correlativo,
                     total_boletas, total_importe, ticket, estado_sunat, cdr_codigo, cdr_descripcion,
                     codigo_hash, fecha_envio_sunat, user_id, created_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())"
            );
            $stmtIns->bind_param(
                "ssssssiidssssssi",
                $ruc,
                $identificador,
                $numDocu,
                $nomArch,
                $fechaEmisionUnica,
                $fechaResumen,
                $correlativo,
                $totalBoletas,
                $totalImporte,
                $ticket,
                $estadoSunat,
                $cdrCodigo,
                $cdrDescripcion,
                $codigoHash,
                $fechaEnvioSunat,
                $uid
            );
            $stmtIns->execute();
            $resumenId = $stmtIns->insert_id;
            $stmtIns->close();

            $stmtDet = $con->prepare(
                "INSERT INTO resumen_boleta_detalle (resumen_id, boleta_id, sell_id, tipo_doc, serie, comprobante, tip_estado, importe)
                 VALUES (?, ?, ?, '03', ?, ?, ?, ?)"
            );
            foreach ($registros as $reg) {
                $bid = intval($reg['boleta_id']);
                $sid = intval($reg['sell_id']);
                $imp = floatval($reg['sumImpVenta'] ?: $reg['sumPrecioVenta']);
                $stmtDet->bind_param("iiisssd", $resumenId, $bid, $sid, $reg['SERIE'], $reg['COMPROBANTE'], $reg['tip_estado'], $imp);
                $stmtDet->execute();
            }
            $stmtDet->close();
        }

        // Registrar este intento en el historial de observaciones
        self::registrarHistorialIntento(
            $resumenId,
            $identificador,
            $ticket,
            $estadoSunat,
            $cdrCodigo,
            $cdrDescripcion,
            $modo,
            $uid
        );

        // Si SUNAT ya aceptó el resumen, sincronizar el estado en `sell`
        if ($estadoSunat === 'aceptado') {
            self::sincronizarVentasResumen($resumenId, $identificador);
        }

        return [
            'resumen_id'      => $resumenId,
            'modo'            => $modo,
            'ruc'             => $ruc,
            'identificador'   => $identificador,
            'num_docu'        => $numDocu,
            'nom_arch'        => $nomArch,
            'fecha_emision'   => $fechaEmisionUnica,
            'fecha_resumen'   => $fechaResumen,
            'total_boletas'   => $totalBoletas,
            'total_importe'   => number_format($totalImporte, 2, '.', ''),
            'ticket'          => $ticket ?? '',
            'estado_sunat'    => $estadoSunat,
            'cdr_codigo'      => $cdrCodigo ?? '',
            'cdr_descripcion' => $cdrDescripcion ?? '',
            'archivos'        => $archivos
        ];
    }

    /**
     * Compatibilidad con llamada SFS directa.
     */
    public static function generarArchivosResumen(array $items, $userId = 0)
    {
        return self::generarYEnviarResumen($items, $userId, 'sfs');
    }

    /**
     * Consulta en SUNAT el ticket de un Resumen Diario enviado vía SunatService (SOAP getStatus)
     * y actualiza `resumen_boleta` y `sell` cuando es aceptado.
     */
    public static function consultarTicketResumen($resumenId)
    {
        self::ensureTables();
        $con = Database::getCon();
        $rid = intval($resumenId);

        $stmt = $con->prepare("SELECT * FROM resumen_boleta WHERE id = ? LIMIT 1");
        $stmt->bind_param("i", $rid);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$row) {
            throw new Exception("No se encontró el Resumen Diario con ID $rid.");
        }
        if (empty($row['ticket'])) {
            throw new Exception("El resumen {$row['identificador']} no tiene un número de ticket SUNAT asociado.");
        }

        $sunatService = new SunatService();
        $res = $sunatService->consultarTicket($row['ticket'], $row['nom_arch']);

        $estadoSunat    = $res['estado_sunat'] ?? 'procesando';
        $cdrCodigo      = isset($res['codigo']) ? (string)$res['codigo'] : null;
        $cdrDescripcion = $res['descripcion'] ?? null;

        $uStmt = $con->prepare(
            "UPDATE resumen_boleta
             SET estado_sunat = ?, cdr_codigo = ?, cdr_descripcion = ?, fecha_envio_sunat = COALESCE(fecha_envio_sunat, NOW())
             WHERE id = ?"
        );
        if ($uStmt) {
            $uStmt->bind_param("sssi", $estadoSunat, $cdrCodigo, $cdrDescripcion, $rid);
            $uStmt->execute();
            $uStmt->close();
        }

        // Registrar consulta de ticket en historial de observaciones
        self::registrarHistorialIntento(
            $rid,
            $row['identificador'],
            $row['ticket'],
            $estadoSunat,
            $cdrCodigo,
            $cdrDescripcion,
            'ticket',
            intval($_SESSION['user_id'] ?? 0)
        );

        if ($estadoSunat === 'aceptado') {
            self::sincronizarVentasResumen($rid, $row['identificador']);
        }

        $cdrPath = 'storage/RPTA/R-' . $row['nom_arch'] . '.zip';
        return [
            'resumen_id'      => $rid,
            'identificador'   => $row['identificador'],
            'ticket'          => $row['ticket'],
            'exito'           => ($estadoSunat === 'aceptado'),
            'estado_sunat'    => $estadoSunat,
            'cdr_codigo'      => $cdrCodigo ?? '',
            'cdr_descripcion' => $cdrDescripcion ?? '',
            'cdr_url'         => file_exists($cdrPath) ? $cdrPath : ''
        ];
    }

    /**
     * Obtiene el historial de Resúmenes Diarios (RC) combinando MySQL (envío directo) y BDFacturador.db (SFS).
     */
    public static function getHistorialResumenes($limit = 30)
    {
        self::ensureTables();
        $con = Database::getCon();
        $sqlite = self::openSfsSqlite();

        $historial = [];
        $vistos = [];

        $limitInt = max(1, intval($limit));
        $q = $con->query(
            "SELECT r.*, u.username,
                    GROUP_CONCAT(CONCAT(d.serie, '-', d.comprobante) ORDER BY d.id SEPARATOR ', ') AS boletas_lista
             FROM resumen_boleta r
             LEFT JOIN user u ON u.id = r.user_id
             LEFT JOIN resumen_boleta_detalle d ON d.resumen_id = r.id
             GROUP BY r.id
             ORDER BY r.id DESC
             LIMIT $limitInt"
        );

        $rutaXMLSfs = self::$sfsBaseDir . '/sunat_archivos/sfs/FIRMA';
        $rutaCDRSfs = self::$sfsBaseDir . '/sunat_archivos/sfs/RPTA';

        // Cargar historial de intentos por resumen_id
        $intentosPorResumen = [];
        $qHist = $con->query(
            "SELECT h.resumen_id, h.identificador, h.ticket, h.estado_sunat, h.cdr_codigo,
                    h.observacion, h.modo, h.created_at
             FROM resumen_boleta_historial h
             ORDER BY h.id DESC"
        );
        if ($qHist) {
            while ($hRow = $qHist->fetch_assoc()) {
                $ridH = intval($hRow['resumen_id']);
                $intentosPorResumen[$ridH][] = [
                    'identificador' => $hRow['identificador'],
                    'ticket'        => $hRow['ticket'] ?? '',
                    'estado_sunat'  => $hRow['estado_sunat'] ?? '',
                    'cdr_codigo'    => $hRow['cdr_codigo'] ?? '',
                    'observacion'   => trim((string)($hRow['observacion'] ?? '')),
                    'modo'          => $hRow['modo'] ?? 'sunat',
                    'fecha'         => $hRow['created_at'] ?? '-'
                ];
            }
        }

        // Agrupar por fecha_emision + boletas_lista para mostrar UNA sola fila por grupo de comprobantes
        $gruposIndex = [];

        if ($q) {
            while ($row = $q->fetch_assoc()) {
                $rid = intval($row['id']);
                $identificador = $row['identificador'];
                $numDocu = $row['num_docu'];
                $nomArch = $row['nom_arch'];
                $ticket  = trim((string)($row['ticket'] ?? ''));

                $vistos[$identificador] = true;
                $vistos[$numDocu] = true;
                $vistos[$nomArch] = true;

                $estadoDirecto = strtolower(trim((string)($row['estado_sunat'] ?? '')));
                $indSitu = '';
                $desObse = trim((string)($row['cdr_descripcion'] ?? ''));
                $fecGene = '-';
                $fecEnvi = !empty($row['fecha_envio_sunat']) ? $row['fecha_envio_sunat'] : '-';

                if ($estadoDirecto !== '' && ($ticket !== '' || in_array($estadoDirecto, ['aceptado', 'rechazado', 'procesando'], true))) {
                    $indSitu = self::mapEstadoDirectoASitu($estadoDirecto);
                } elseif ($sqlite) {
                    $doc = self::findSfsResumenDoc($sqlite, $identificador, $numDocu, $nomArch);
                    if ($doc) {
                        $indSitu = $doc['IND_SITU'] ?? '';
                        $desObse = trim((string)($doc['DES_OBSE'] ?? $desObse));
                        $fecGene = !empty($doc['FEC_GENE']) ? $doc['FEC_GENE'] : '-';
                        $fecEnvi = !empty($doc['FEC_ENVI']) ? $doc['FEC_ENVI'] : $fecEnvi;
                        if (!empty($doc['NUM_DOCU'])) $vistos[$doc['NUM_DOCU']] = true;
                        if (!empty($doc['NOM_ARCH'])) {
                            $nomArch = $doc['NOM_ARCH'];
                            $vistos[$nomArch] = true;
                        }
                    }
                }

                // Intentos registrados para esta fila
                $intentosFila = $intentosPorResumen[$rid] ?? [];
                if (empty($intentosFila)) {
                    $intentosFila[] = [
                        'identificador' => $identificador,
                        'ticket'        => $ticket,
                        'estado_sunat'  => $estadoDirecto ?: 'pendiente',
                        'cdr_codigo'    => $row['cdr_codigo'] ?? '',
                        'observacion'   => $desObse !== '' ? $desObse : 'Sin observaciones',
                        'modo'          => $ticket !== '' ? 'sunat' : 'sfs',
                        'fecha'         => $fecEnvi !== '-' ? $fecEnvi : ($row['created_at'] ?? '-')
                    ];
                }

                $boletasLista = trim((string)($row['boletas_lista'] ?? ''));
                $claveGrupo = ($boletasLista !== '') ? ($row['fecha_emision'] . '|' . $boletasLista) : ('id:' . $rid);

                // Si ya existe en el listado un envío más reciente del mismo grupo, solo anexar sus intentos al historial
                if (isset($gruposIndex[$claveGrupo])) {
                    $idx = $gruposIndex[$claveGrupo];
                    foreach ($intentosFila as $itH) {
                        $historial[$idx]['intentos'][] = $itH;
                    }
                    $historial[$idx]['total_intentos'] = count($historial[$idx]['intentos']);
                    continue;
                }

                // Buscar XML y CDR primero en storage/ (envío directo) y luego en SFS
                $xmlFile = $nomArch . '.xml';
                $xmlUrl  = '';
                if (file_exists('storage/FIRMA/' . $xmlFile)) {
                    $xmlUrl = 'storage/FIRMA/' . $xmlFile;
                } elseif (file_exists($rutaXMLSfs . '/' . $xmlFile)) {
                    $xmlUrl = $rutaXMLSfs . '/' . $xmlFile;
                }

                $cdrFileDirecto = 'R-' . $nomArch . '.zip';
                $cdrFileSfs     = 'R' . $nomArch . '.zip';
                $cdrUrl         = '';
                $cdrName        = $cdrFileDirecto;
                if (file_exists('storage/RPTA/' . $cdrFileDirecto)) {
                    $cdrUrl  = 'storage/RPTA/' . $cdrFileDirecto;
                    $cdrName = $cdrFileDirecto;
                } elseif (file_exists($rutaCDRSfs . '/' . $cdrFileSfs)) {
                    $cdrUrl  = $rutaCDRSfs . '/' . $cdrFileSfs;
                    $cdrName = $cdrFileSfs;
                }

                $aceptado = self::esAceptado($indSitu);
                $estadoTexto = $indSitu !== '' ? self::getNombreSituacion($indSitu) : 'Pendiente';

                $gruposIndex[$claveGrupo] = count($historial);
                $historial[] = [
                    'id'                    => $rid,
                    'ruc'                   => $row['ruc'],
                    'identificador'         => $identificador,
                    'num_docu'              => $numDocu,
                    'nom_arch'              => $nomArch,
                    'ticket'                => $ticket,
                    'fecha_emision'         => $row['fecha_emision'],
                    'fecha_resumen'         => $row['fecha_resumen'],
                    'total_boletas'         => intval($row['total_boletas']),
                    'total_importe'         => number_format(floatval($row['total_importe']), 2, '.', ''),
                    'boletas_lista'         => $boletasLista,
                    'usuario'               => $row['username'] ?? '-',
                    'ind_situ'              => $indSitu,
                    'estado_sunat'          => $estadoDirecto,
                    'estado_sfs'            => $estadoTexto,
                    'des_obse'              => $desObse,
                    'fec_gene'              => $fecGene,
                    'fec_envi'              => $fecEnvi,
                    'xml_url'               => $xmlUrl,
                    'xml_name'              => $xmlFile,
                    'cdr_url'               => $cdrUrl,
                    'cdr_name'              => $cdrName,
                    'aceptado'              => $aceptado,
                    'puede_consultar_ticket'=> ($ticket !== '' && !$aceptado),
                    'intentos'              => $intentosFila,
                    'total_intentos'        => count($intentosFila)
                ];
            }
        }

        // También agregar RCs que existan en BDFacturador.db aunque no se hayan creado desde Farvexis
        if ($sqlite) {
            $qExtra = $sqlite->query("SELECT * FROM DOCUMENTO WHERE TIP_DOCU = 'RC' ORDER BY FEC_CARG DESC LIMIT $limitInt");
            if ($qExtra) {
                while ($doc = $qExtra->fetchArray(SQLITE3_ASSOC)) {
                    $numDocu = $doc['NUM_DOCU'] ?? '';
                    $nomArch = $doc['NOM_ARCH'] ?? '';
                    if ($numDocu === '' && $nomArch === '') continue;
                    $identificador = (strpos($numDocu, 'RC-') === 0) ? $numDocu : ('RC-' . $numDocu);
                    if (isset($vistos[$numDocu]) || isset($vistos[$identificador]) || ($nomArch !== '' && isset($vistos[$nomArch]))) {
                        continue;
                    }
                    $indSitu = $doc['IND_SITU'] ?? '';
                    $xmlFile = $nomArch . '.xml';
                    $cdrFile = 'R' . $nomArch . '.zip';
                    $historial[] = [
                        'id'                    => 0,
                        'ruc'                   => $doc['NUM_RUC'] ?? '',
                        'identificador'         => $identificador,
                        'num_docu'              => $numDocu,
                        'nom_arch'              => $nomArch,
                        'ticket'                => '',
                        'fecha_emision'         => '-',
                        'fecha_resumen'         => $doc['FEC_CARG'] ?? '-',
                        'total_boletas'         => 0,
                        'total_importe'         => '-',
                        'boletas_lista'         => '(Externo SFS)',
                        'usuario'               => '-',
                        'ind_situ'              => $indSitu,
                        'estado_sunat'          => '',
                        'estado_sfs'            => self::getNombreSituacion($indSitu),
                        'des_obse'              => trim((string)($doc['DES_OBSE'] ?? '')),
                        'fec_gene'              => !empty($doc['FEC_GENE']) ? $doc['FEC_GENE'] : '-',
                        'fec_envi'              => !empty($doc['FEC_ENVI']) ? $doc['FEC_ENVI'] : '-',
                        'xml_url'               => file_exists($rutaXMLSfs . '/' . $xmlFile) ? ($rutaXMLSfs . '/' . $xmlFile) : '',
                        'xml_name'              => $xmlFile,
                        'cdr_url'               => file_exists($rutaCDRSfs . '/' . $cdrFile) ? ($rutaCDRSfs . '/' . $cdrFile) : '',
                        'cdr_name'              => $cdrFile,
                        'aceptado'              => self::esAceptado($indSitu),
                        'puede_consultar_ticket'=> false
                    ];
                }
            }
            $sqlite->close();
        }

        return $historial;
    }

    /**
     * Busca el último Resumen Diario registrado para una serie-comprobante (usado en getSells-action.php).
     */
    public static function getUltimoResumenPorComprobante($serie, $comprobante)
    {
        $con = Database::getCon();
        static $tableChecked = false;
        if (!$tableChecked) {
            self::ensureTables();
            $tableChecked = true;
        }
        $stmt = $con->prepare(
            "SELECT r.identificador, r.num_docu, r.nom_arch, r.ticket, r.estado_sunat,
                    r.fecha_envio_sunat, r.cdr_descripcion, d.tip_estado
             FROM resumen_boleta_detalle d
             INNER JOIN resumen_boleta r ON r.id = d.resumen_id
             WHERE d.serie = ? AND d.comprobante = ?
             ORDER BY r.id DESC
             LIMIT 1"
        );
        if (!$stmt) return null;
        $stmt->bind_param("ss", $serie, $comprobante);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $row ?: null;
    }
}
