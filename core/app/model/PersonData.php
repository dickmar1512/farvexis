<?php
#[AllowDynamicProperties]
class PersonData
{
	public $tipo_persona;
	public $tipo_documento_id;
	public $numero_documento;
	public $ruc;
	public $name;
	public $lastname;
	public $email1;
	public $ubigeo;
	public $address1;
	public $phone1;
	public $created_at;
	public $company;
	public $password;
	public $status;
	public $image;
	public $kind;
	public $email;
	public $username;
	public $mail;
	public $id;
    public $persona_id; // new field to keep track

	public function PersonData()
	{
		$this->tipo_persona = "";
		$this->tipo_documento_id = 1;
		$this->numero_documento = "";
		$this->ruc = "";
		$this->name = "";
		$this->lastname = "";
		$this->email1 = "";
		$this->phone1 = "";
		$this->image = "";
		$this->company = "";
		$this->password = "";
		$this->created_at = "NOW()";
		$this->id = "";
		$this->ubigeo = "";
		$this->status = 1;
	}

	public function add_client()
	{
        // 1. Determine tipo_documento_id and ruc
        $tipo_doc = 1;
        if (!empty($this->tipo_documento_id)) {
            $tipo_doc = (int)$this->tipo_documento_id;
        } else if (strlen($this->numero_documento) == 11) {
            $tipo_doc = 6;
        }

        $rucClean = trim($this->ruc ?? '');
        if ($tipo_doc == 6 && empty($rucClean)) {
            $rucClean = trim($this->numero_documento);
        }
        $rucVal = !empty($rucClean) ? "'{$rucClean}'" : "NULL";

        $createdAt = ($this->created_at === "NOW()") ? date("Y-m-d H:i:s") : $this->created_at;

        // Insert into persona
        $sqlPersona = "INSERT INTO persona (tipo_documento_id, numero_documento, ruc, nombres, apellido_paterno, apellido_materno, direccion, telefono, email, created_at) ";
        $sqlPersona .= "VALUES ($tipo_doc, '{$this->numero_documento}', $rucVal, '{$this->name}', '{$this->lastname}', '', '{$this->address1}', '{$this->phone1}', '{$this->email1}', '{$createdAt}')";
        
        $res = Executor::doit($sqlPersona);
        $persona_id = $res[1];

        // 2. Insert into cliente
        $sqlCliente = "INSERT INTO cliente (persona_id, tipo_cliente, company, ubigeo, status, kind) ";
        $sqlCliente .= "VALUES ($persona_id, '{$this->tipo_persona}', '{$this->company}', '{$this->ubigeo}', 1, 1)";
        $resCliente = Executor::doit($sqlCliente);
        $cliente_id = $resCliente[1];

        // 3. Keep legacy person table in sync
        $sqlPerson = "INSERT INTO person (id, tipo_persona, numero_documento, ruc, name, lastname, address1, phone1, email1, ubigeo, kind, created_at, status) ";
        $sqlPerson .= "VALUES ($cliente_id, '{$this->tipo_persona}', '{$this->numero_documento}', '$rucClean', '{$this->name}', '{$this->lastname}', '{$this->address1}', '{$this->phone1}', '{$this->email1}', '{$this->ubigeo}', 1, '{$createdAt}', 1) ";
        $sqlPerson .= "ON DUPLICATE KEY UPDATE tipo_persona='{$this->tipo_persona}', numero_documento='{$this->numero_documento}', ruc='$rucClean', name='{$this->name}', lastname='{$this->lastname}', address1='{$this->address1}', phone1='{$this->phone1}', email1='{$this->email1}', ubigeo='{$this->ubigeo}', status=1";
        Executor::doit($sqlPerson);

        return $resCliente;
	}

	public function add_provider()
	{
		// 1. Insert into persona
        $tipo_doc = 1;
        if(strlen($this->numero_documento) == 11) {
            $tipo_doc = 6;
        }
        $sqlPersona = "INSERT INTO persona (tipo_documento_id, numero_documento, nombres, apellido_paterno, apellido_materno, direccion, telefono, email, created_at) ";
        $sqlPersona .= "VALUES ($tipo_doc, '{$this->numero_documento}', '{$this->name}', '{$this->lastname}', '', '{$this->address1}', '{$this->phone1}', '{$this->email1}', '{$this->created_at}')";
        
        $res = Executor::doit($sqlPersona);
        $persona_id = $res[1];

        // 2. Insert into cliente
        $sqlCliente = "INSERT INTO cliente (persona_id, tipo_cliente, company, ubigeo, status, kind) ";
        $sqlCliente .= "VALUES ($persona_id, '{$this->tipo_persona}', '', '{$this->ubigeo}', 1, 2)";
        
        return Executor::doit($sqlCliente);
	}

	public static function delById($id)
	{
		$sql = "UPDATE cliente c JOIN persona p ON c.persona_id = p.id SET c.status=0 WHERE c.id=$id";
		Executor::doit($sql);
	}
	public function del()
	{
		$sql = "UPDATE cliente SET status = " . intval($this->status) . " WHERE id=" . intval($this->id);
		Executor::doit($sql);
        $sqlLegacy = "UPDATE person SET status = " . intval($this->status) . " WHERE id=" . intval($this->id);
        Executor::doit($sqlLegacy);
	}

	public function update()
	{
		$sql = "UPDATE cliente c JOIN persona p ON c.persona_id = p.id 
                SET p.nombres=\"$this->name\", p.email=\"$this->email1\", p.direccion=\"$this->address1\", p.apellido_paterno=\"$this->lastname\", p.telefono=\"$this->phone1\" 
                WHERE c.id=$this->id";
		Executor::doit($sql);
	}

	public function update_client()
	{
        $tipo_doc = 1;
        if (!empty($this->tipo_documento_id)) {
            $tipo_doc = (int)$this->tipo_documento_id;
        } else if (strlen($this->numero_documento) == 11) {
            $tipo_doc = 6;
        }

        $rucClean = trim($this->ruc ?? '');
        if ($tipo_doc == 6 && empty($rucClean)) {
            $rucClean = trim($this->numero_documento);
        }
        $rucVal = !empty($rucClean) ? "'{$rucClean}'" : "NULL";

		$sql = "UPDATE cliente c JOIN persona p ON c.persona_id = p.id 
                SET p.nombres=\"$this->name\", p.email=\"$this->email1\", p.direccion=\"$this->address1\", 
                    p.apellido_paterno=\"$this->lastname\", p.telefono=\"$this->phone1\", 
                    p.tipo_documento_id=$tipo_doc, p.numero_documento=\"$this->numero_documento\", p.ruc=$rucVal, 
                    c.tipo_cliente=\"$this->tipo_persona\", c.ubigeo=\"$this->ubigeo\" 
                WHERE c.id=$this->id";
		Executor::doit($sql);

        // Also update legacy person table
        $sqlPerson = "UPDATE person SET name=\"$this->name\", email1=\"$this->email1\", address1=\"$this->address1\", 
                      lastname=\"$this->lastname\", phone1=\"$this->phone1\", numero_documento=\"$this->numero_documento\", 
                      ruc=\"$rucClean\", tipo_persona=\"$this->tipo_persona\", ubigeo=\"$this->ubigeo\" WHERE id=$this->id";
        Executor::doit($sqlPerson);
	}

	public function update_provider()
	{
		$sql = "UPDATE cliente c JOIN persona p ON c.persona_id = p.id 
                SET p.nombres=\"$this->name\", p.email=\"$this->email1\", p.direccion=\"$this->address1\", p.apellido_paterno=\"$this->lastname\", p.telefono=\"$this->phone1\", c.ubigeo=\"$this->ubigeo\" 
                WHERE c.id=$this->id";
		Executor::doit($sql);
	}

	public function update_passwd()
	{
	}

	public static function getById($id)
	{
		if ($id === null || $id === "" || $id === "NULL" || !is_numeric($id)) {
			return null;
		}
		$id_val = intval($id);
		$sql = "SELECT c.id, c.persona_id, p.tipo_documento_id, p.numero_documento, p.ruc, p.nombres as name, p.apellido_paterno as lastname, p.direccion as address1, p.telefono as phone1, p.email as email1, c.tipo_cliente as tipo_persona, c.ubigeo, p.created_at, c.company, c.kind, c.status 
                FROM cliente c JOIN persona p ON c.persona_id = p.id WHERE c.id=$id_val";
		$query = Executor::doit($sql);
		$found = null;
		$data = new PersonData();
		while ($r = $query[0]->fetch_array()) {
			$data->id = $r['id'];
            $data->persona_id = $r['persona_id'];
            $data->tipo_documento_id = $r['tipo_documento_id'] ?? 1;
			$data->numero_documento = $r['numero_documento'];
			$data->ruc = $r['ruc'] ?? '';
			$data->name = $r['name'];
			$data->lastname = $r['lastname'];
			$data->address1 = $r['address1'];
			$data->phone1 = $r['phone1'];
			$data->email1 = $r['email1'];
			$data->tipo_persona = $r["tipo_persona"];
			$data->ubigeo = $r["ubigeo"];
			$data->created_at = $r['created_at'];
			$data->company = $r['company'];
            $data->kind = $r['kind'];
            $data->status = $r['status'] ?? 1;
			$found = $data;
			break;
		}
		return $found;
	}

	public static function verificar_persona($numero_documento, $kind)
	{
        $con = Database::getCon();
        $doc = $con->real_escape_string(trim($numero_documento));
        if ($doc === '') return null;

		$sql = "SELECT c.id, c.persona_id, p.tipo_documento_id, p.numero_documento, p.ruc, p.nombres as name, p.apellido_paterno as lastname, p.direccion as address1, p.telefono as phone1, p.email as email1, c.tipo_cliente as tipo_persona, c.ubigeo, p.created_at, c.company, c.kind 
                FROM cliente c JOIN persona p ON c.persona_id = p.id 
                WHERE (p.numero_documento = '$doc' OR (p.ruc IS NOT NULL AND p.ruc != '' AND p.ruc = '$doc')) 
                  AND c.kind = $kind LIMIT 1";
		$query = Executor::doit($sql);
		$found = Model::one($query[0], new PersonData());

        // Si no se encontró y el documento es un RUC 10... (persona natural con negocio), buscar por DNI
        if (!$found && strlen($doc) === 11 && substr($doc, 0, 2) === '10') {
            $extractedDni = substr($doc, 2, 8);
            $sqlDni = "SELECT c.id, c.persona_id, p.tipo_documento_id, p.numero_documento, p.ruc, p.nombres as name, p.apellido_paterno as lastname, p.direccion as address1, p.telefono as phone1, p.email as email1, c.tipo_cliente as tipo_persona, c.ubigeo, p.created_at, c.company, c.kind 
                       FROM cliente c JOIN persona p ON c.persona_id = p.id 
                       WHERE p.numero_documento = '$extractedDni' AND c.kind = $kind LIMIT 1";
            $queryDni = Executor::doit($sqlDni);
            $foundByDni = Model::one($queryDni[0], new PersonData());
            if ($foundByDni) {
                $foundByDni->ruc = $doc;
                $foundByDni->update_client();
                return $foundByDni;
            }
        }

        // Si no se encontró y se buscó por DNI (8 dígitos), verificar si algún cliente tiene un RUC que inicia con 10 + DNI
        if (!$found && strlen($doc) === 8) {
            $sqlRucPrefix = "SELECT c.id, c.persona_id, p.tipo_documento_id, p.numero_documento, p.ruc, p.nombres as name, p.apellido_paterno as lastname, p.direccion as address1, p.telefono as phone1, p.email as email1, c.tipo_cliente as tipo_persona, c.ubigeo, p.created_at, c.company, c.kind 
                             FROM cliente c JOIN persona p ON c.persona_id = p.id 
                             WHERE p.ruc LIKE '10{$doc}%' AND c.kind = $kind LIMIT 1";
            $queryRuc = Executor::doit($sqlRucPrefix);
            $foundByRuc = Model::one($queryRuc[0], new PersonData());
            if ($foundByRuc) {
                return $foundByRuc;
            }
        }

		return $found;
	}

	public static function getAll()
	{
		$sql = "SELECT c.id, c.persona_id, p.tipo_documento_id, p.numero_documento, p.ruc, p.nombres as name, p.apellido_paterno as lastname, p.direccion as address1, p.telefono as phone1, p.email as email1, c.tipo_cliente as tipo_persona, c.ubigeo, p.created_at, c.company, c.kind 
                FROM cliente c JOIN persona p ON c.persona_id = p.id";
		$query = Executor::doit($sql);
		$array = array();
		$cnt = 0;
		while ($r = $query[0]->fetch_array()) {
			$array[$cnt] = new PersonData();
			$array[$cnt]->id = $r['id'];
			$array[$cnt]->persona_id = $r['persona_id'];
			$array[$cnt]->tipo_documento_id = $r['tipo_documento_id'] ?? 1;
			$array[$cnt]->numero_documento = $r['numero_documento'];
			$array[$cnt]->ruc = $r['ruc'] ?? '';
			$array[$cnt]->name = $r['name'];
			$array[$cnt]->lastname = $r['lastname'];
			$array[$cnt]->email = $r['email1'];
			$array[$cnt]->phone1 = $r['phone1'];
			$array[$cnt]->address1 = $r['address1'];
			$array[$cnt]->created_at = $r['created_at'];
			$cnt++;
		}
		return $array;
	}

	public static function getClients()
	{
		$sql = "SELECT c.id, c.persona_id, p.tipo_documento_id, p.numero_documento, p.ruc, p.nombres as name, p.apellido_paterno as lastname, p.direccion as address1, p.telefono as phone1, p.email as email1, c.tipo_cliente as tipo_persona, c.ubigeo, p.created_at, c.company, c.kind, IFNULL(c.status, 1) as status 
                FROM cliente c JOIN persona p ON c.persona_id = p.id WHERE c.kind=1 ORDER BY TRIM(CONCAT(p.apellido_paterno, ' ', p.nombres))";

		$query = Executor::doit($sql);
		$array = array();
		$cnt = 0;
		while ($r = $query[0]->fetch_array()) {
			$array[$cnt] = new PersonData();
			$array[$cnt]->id = $r['id'];
			$array[$cnt]->persona_id = $r['persona_id'];
			$array[$cnt]->tipo_documento_id = $r['tipo_documento_id'] ?? 1;
			$array[$cnt]->name = $r['name'];
			$array[$cnt]->numero_documento = $r['numero_documento'];
			$array[$cnt]->ruc = $r['ruc'] ?? '';
			$array[$cnt]->lastname = $r['lastname'];
			$array[$cnt]->email1 = $r['email1'];
			$array[$cnt]->phone1 = $r['phone1'];
			$array[$cnt]->company = $r['company'];
			$array[$cnt]->address1 = $r['address1'];
			$array[$cnt]->tipo_persona = $r['tipo_persona'];
			$array[$cnt]->ubigeo = $r['ubigeo'];
			$array[$cnt]->created_at = $r['created_at'];
			$array[$cnt]->status = $r['status'];
			$cnt++;
		}
		return $array;
	}

	public static function getProviders()
	{
		$sql = "SELECT c.id, c.persona_id, p.tipo_documento_id, p.numero_documento, p.ruc, p.nombres as name, p.apellido_paterno as lastname, p.direccion as address1, p.telefono as phone1, p.email as email1, c.tipo_cliente as tipo_persona, c.ubigeo, p.created_at, c.company, c.kind, IFNULL(c.status, 1) as status 
                FROM cliente c JOIN persona p ON c.persona_id = p.id WHERE c.kind=2 ORDER BY p.nombres, p.apellido_paterno";
		$query = Executor::doit($sql);
		$array = array();
		$cnt = 0;
		while ($r = $query[0]->fetch_array()) {
			$array[$cnt] = new PersonData();
			$array[$cnt]->id = $r['id'];
			$array[$cnt]->persona_id = $r['persona_id'];
			$array[$cnt]->tipo_documento_id = $r['tipo_documento_id'] ?? 1;
			$array[$cnt]->numero_documento = $r['numero_documento'];
			$array[$cnt]->ruc = $r['ruc'] ?? '';
			$array[$cnt]->name = $r['name'];
			$array[$cnt]->lastname = $r['lastname'];
			$array[$cnt]->email1 = $r['email1'];
			$array[$cnt]->phone1 = $r['phone1'];
			$array[$cnt]->address1 = $r['address1'];
			$array[$cnt]->ubigeo = $r['ubigeo'];
			$array[$cnt]->kind = $r['kind'];
			$array[$cnt]->created_at = $r['created_at'];
			$array[$cnt]->status = $r['status'];
			$cnt++;
		}
		return $array;
	}

	public static function getLike($q)
	{
        $con = Database::getCon();
        $escapedQ = $con->real_escape_string($q);
		$sql = "SELECT c.id, c.persona_id, p.tipo_documento_id, p.numero_documento, p.ruc, p.nombres as name, p.apellido_paterno as lastname, p.direccion as address1, p.telefono as phone1, p.email as email1, c.tipo_cliente as tipo_persona, c.ubigeo, p.created_at, c.company, c.kind 
                FROM cliente c JOIN persona p ON c.persona_id = p.id WHERE p.nombres LIKE '%$escapedQ%' OR p.apellido_paterno LIKE '%$escapedQ%' OR p.numero_documento LIKE '%$escapedQ%' OR p.ruc LIKE '%$escapedQ%'";
		$query = Executor::doit($sql);
		$array = array();
		$cnt = 0;
		while ($r = $query[0]->fetch_array()) {
			$array[$cnt] = new PersonData();
			$array[$cnt]->id = $r['id'];
			$array[$cnt]->name = $r['name'];
			$array[$cnt]->mail = $r['email1'];
			$array[$cnt]->created_at = $r['created_at'];
			$cnt++;
		}
		return $array;
	}

	public static function datosbyDocumento($numDocUsuario, $tipo)
	{
        $con = Database::getCon();
        $doc = $con->real_escape_string(trim($numDocUsuario));
        if ($doc === '') return null;

        $conditions = ["(p.numero_documento = '$doc' OR (p.ruc IS NOT NULL AND p.ruc != '' AND p.ruc = '$doc'))"];

        // Si ingresa RUC de 11 dígitos que empieza con 10, incluir búsqueda por el DNI de 8 dígitos
        if (strlen($doc) === 11 && substr($doc, 0, 2) === '10') {
            $extractedDni = substr($doc, 2, 8);
            $conditions[] = "p.numero_documento = '$extractedDni'";
        }

        // Si ingresa DNI de 8 dígitos, incluir coincidencia por RUC que empiece con 10 + DNI
        if (strlen($doc) === 8) {
            $conditions[] = "p.ruc LIKE '10{$doc}%'";
        }

        $whereClause = "(" . implode(" OR ", $conditions) . ") AND c.kind = 1";

		$sql = "SELECT c.id, c.persona_id, p.tipo_documento_id, p.numero_documento, p.ruc, 
                       TRIM(CONCAT(IFNULL(p.nombres,''), ' ', IFNULL(p.apellido_paterno,''))) as name, 
                       p.direccion as address1, c.ubigeo
				FROM cliente c JOIN persona p ON c.persona_id = p.id
				WHERE $whereClause LIMIT 1";
		$query = Executor::doit($sql);
		$found = null;
		$data = new PersonData();
		while ($r = $query[0]->fetch_array()) {
			$data->id = $r['id'];
			$data->persona_id = $r['persona_id'];
			$data->tipo_documento_id = $r['tipo_documento_id'] ?? 1;
			$data->numero_documento = $r['numero_documento'];
			$data->ruc = $r['ruc'] ?? '';
			$data->name = $r['name'];
			$data->address1 = $r['address1'];
			$data->ubigeo = $r['ubigeo'];
			$found = $data;
			break;
		}

		return $found;
	}
}
?>