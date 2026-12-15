<?php require_once  __DIR__ . "/" . "../../includes/safe_session.php";
/*      Copyright 2026 Flávio Ribeiro

        This file is part of OCOMON.

        OCOMON is free software; you can redistribute it and/or modify
        it under the terms of the GNU General Public License as published by
        the Free Software Foundation; either version 3 of the License, or
        (at your option) any later version.
        OCOMON is distributed in the hope that it will be useful,
        but WITHOUT ANY WARRANTY; without even the implied warranty of
        MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
        GNU General Public License for more details.

        You should have received a copy of the GNU General Public License
        along with Foobar; if not, write to the Free Software
        Foundation, Inc., 59 Temple Place, Suite 330, Boston, MA  02111-1307  USA
*/
header('Content-Type: application/json; charset=utf-8');
if (!isset($_SESSION['s_logado']) || $_SESSION['s_logado'] == 0) {
    $_SESSION['session_expired'] = 1;
    echo "<script>top.window.location = '../../index.php'</script>";
    exit;
}

/* CSRF PROTECTION */
$receivedToken = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
if (empty($receivedToken) || !hash_equals($_SESSION['csrf_token_ajax'], $receivedToken)) {
    http_response_code(403);
    
    $data = [];
    $data['success'] = false; 
    $data['message'] = message('warning', 'Ooops!', trans('FORM_ALREADY_SENT'), '');

    echo json_encode($data);
    return false;
}

require_once __DIR__ . "/" . "../../includes/classes/ConnectPDO.php";

use includes\classes\ConnectPDO;

$conn = ConnectPDO::getInstance();

use includes\classes\AuthNew;
$auth = new AuthNew($_SESSION['s_logado'], $_SESSION['s_nivel'], 2, null, 'OR', 2);

$post = $_POST;


$exception = "";
$screenNotification = "";
$data = [];
$data['success'] = true;
$data['message'] = "";

$data['cod'] = treatArrayKeyValue($post, 'cod', 'int');
$data['action'] = treatArrayKeyValue($post, 'action');

$allowedActions = ["new", "edit", "delete"];
if (empty($data['action']) || !in_array($data['action'], $allowedActions)) {
    $data = [];
    $data['success'] = false; 
    $data['message'] = trans('SOME_ERROR_DONT_PROCEED');
    echo json_encode($data);
    return false;
}

$actionsWithId = ["edit", "delete"];
if (in_array($data['action'], $actionsWithId)) {
    if (empty($data['cod'])) {
        $data = [];
        $data['success'] = false; 
        $data['message'] = trans('SOME_ERROR_DONT_PROCEED');
        echo json_encode($data);
        return false;
    }
}

$data['field_id'] = "";


$data['software_name'] = treatArrayKeyValue($post, 'software_name');
$data['software_version'] = treatArrayKeyValue($post, 'software_version');
$data['manufacture'] = treatArrayKeyValue($post, 'manufacture', 'int');
$data['category'] = treatArrayKeyValue($post, 'category', 'int');
$data['license_type'] = treatArrayKeyValue($post, 'license_type', 'int');
$data['amount'] = treatArrayKeyValue($post, 'amount', 'int');
$data['supplier'] = treatArrayKeyValue($post, 'supplier', 'int');
$data['invoice_number'] = treatArrayKeyValue($post, 'invoice_number');

/* Checagem de preenchimento dos campos obrigatórios*/
if ($data['action'] == "new" || $data['action'] == "edit") {

    if (empty($data['software_name'])) {
        $data['success'] = false; 
        $data['field_id'] = "software_name";
    } elseif (empty($data['software_version'])) {
        $data['success'] = false; 
        $data['field_id'] = "software_version";
    } elseif (empty($data['manufacture'])) {
        $data['success'] = false; 
        $data['field_id'] = "manufacture";
    } elseif (empty($data['category'])) {
        $data['success'] = false; 
        $data['field_id'] = "category";
    } elseif (empty($data['license_type'])) {
        $data['success'] = false; 
        $data['field_id'] = "license_type";
    }

    if ($data['success'] == false) {
        $data['message'] = message('warning', '', trans('MSG_EMPTY_DATA'), '');
        echo json_encode($data);
        return false;
    }
}


/* Processamento */
if ($data['action'] == "new") {


    $sql = "SELECT soft_cod FROM softwares 
            WHERE soft_desc = :software_name AND soft_fab = :manufacture  
            AND soft_versao = :software_version 
    ";

    $res = $conn->prepare($sql);
    $res->bindParam(':software_name', $data['software_name'], \PDO::PARAM_STR);
    $res->bindParam(':software_version', $data['software_version'], \PDO::PARAM_STR);
    $res->bindParam(':manufacture', $data['manufacture'], \PDO::PARAM_INT);
    $res->execute();
    if ($res->rowCount()) {
        $data['success'] = false; 
        $data['field_id'] = "software_name";
        $data['message'] = message('warning', '', trans('MSG_RECORD_EXISTS'), '');
        echo json_encode($data);
        return false;
    }

    /* Verificação de CSRF */
    if (!csrf_verify($post)) {
        $data['success'] = false; 
        $data['message'] = message('warning', 'Ooops!', trans('FORM_ALREADY_SENT'),'');
        echo json_encode($data);
        return false;
    }

	$sql = "INSERT INTO softwares 
        (
            soft_desc, soft_versao, soft_fab, soft_cat, soft_tipo_lic, soft_qtd_lic, soft_forn, soft_nf
        )
		VALUES 
        (
            :software_name, 
            :software_version,
            :manufacture, 
            :category,
            :license_type,
            :amount,
            :supplier,
            :invoice_number
        )";
		
    try {
        $res = $conn->prepare($sql);

        $res->bindParam(':software_name', $data['software_name'], \PDO::PARAM_STR);
        $res->bindParam(':software_version', $data['software_version'], \PDO::PARAM_STR);
        $res->bindParam(':manufacture', $data['manufacture'], \PDO::PARAM_INT);
        $res->bindParam(':category', $data['category'], \PDO::PARAM_INT);
        $res->bindParam(':license_type', $data['license_type'], \PDO::PARAM_INT);
        $res->bindParam(':amount', $data['amount'], \PDO::PARAM_INT);
        $res->bindParam(':supplier', $data['supplier'], \PDO::PARAM_INT);
        $res->bindParam(':invoice_number', $data['invoice_number'], \PDO::PARAM_STR);
        
        $res->execute();
        $data['success'] = true; 
        $data['message'] = trans('MSG_SUCCESS_INSERT');
        
    } catch (\Exception $e) {
        pdoDebug(DEBUG_MODE, $e);
        logDatabaseError($e, __METHOD__);
        $data['success'] = false; 
        $data['message'] = trans('MSG_ERR_SAVE_RECORD');
        $_SESSION['flash'] = message('danger', '', $data['message'], '');
        echo json_encode($data);
        return false;
    }

} elseif ($data['action'] == 'edit') {

    $sql = "SELECT soft_cod FROM softwares 
            WHERE soft_desc = :software_name AND soft_fab = :manufacture  
            AND soft_versao = :software_version AND soft_cod <> :cod
    ";
    
    $res = $conn->prepare($sql);
    $res->bindParam(':software_name', $data['software_name'], \PDO::PARAM_STR);
    $res->bindParam(':manufacture', $data['manufacture'], \PDO::PARAM_INT);
    $res->bindParam(':software_version', $data['software_version'], \PDO::PARAM_STR);
    $res->bindParam(':cod', $data['cod'], \PDO::PARAM_INT);
    $res->execute();
    if ($res->rowCount()) {
        $data['success'] = false; 
        $data['field_id'] = "software_name";
        $data['message'] = message('warning', '', trans('MSG_RECORD_EXISTS'), '');
        echo json_encode($data);
        return false;
    }

    if (!csrf_verify($post)) {
        $data['success'] = false; 
        $data['message'] = message('warning', 'Ooops!', trans('FORM_ALREADY_SENT'),'');
    
        echo json_encode($data);
        return false;
    }

    $sql = "UPDATE softwares SET 
    
                soft_desc = :software_name, 
                soft_versao = :software_version,
                soft_fab = :manufacture, 
                soft_cat = :category, 
                soft_tipo_lic = :license_type, 
                soft_qtd_lic = :amount, 
                soft_forn = :supplier, 
                soft_nf = :invoice_number 
            WHERE 
                soft_cod = :cod";
            
    try {
        $res = $conn->prepare($sql);

        $res->bindParam(':software_name', $data['software_name'], \PDO::PARAM_STR);
        $res->bindParam(':software_version', $data['software_version'], \PDO::PARAM_STR);
        $res->bindParam(':manufacture', $data['manufacture'], \PDO::PARAM_INT);
        $res->bindParam(':category', $data['category'], \PDO::PARAM_INT);
        $res->bindParam(':license_type', $data['license_type'], \PDO::PARAM_INT);
        $res->bindParam(':amount', $data['amount'], \PDO::PARAM_INT);
        $res->bindParam(':supplier', $data['supplier'], \PDO::PARAM_INT);
        $res->bindParam(':invoice_number', $data['invoice_number'], \PDO::PARAM_STR);
        $res->bindParam(':cod', $data['cod'], \PDO::PARAM_INT);
        
        $res->execute();

        $data['success'] = true; 
        $data['message'] = trans('MSG_SUCCESS_EDIT');

    } catch (\Exception $e) {
        pdoDebug(DEBUG_MODE, $e, $sql);
        logDatabaseError($e, __METHOD__);
        $data['success'] = false; 
        $data['message'] = trans('MSG_ERR_DATA_UPDATE');
        $_SESSION['flash'] = message('danger', 'Ooops!', $data['message'], '');
        echo json_encode($data);
        return false;
    }
} elseif ($data['action'] == 'delete') {


    /* Confere se há impedimentos para excluir o registro */
    $sql = "SELECT * FROM hw_sw WHERE hws_sw_cod = :cod ";
    $res = $conn->prepare($sql);
    $res->bindParam(':cod', $data['cod'], \PDO::PARAM_INT);
    $res->execute();
    if ($res->rowCount()) {
        $data['success'] = false; 
        $data['message'] = trans('MSG_CANT_DEL');
        $_SESSION['flash'] = message('danger', '', $data['message'], '');
        echo json_encode($data);
        return false;
    }

    $sql = "SELECT * FROM sw_padrao WHERE swp_sw_cod = :cod ";
    $res = $conn->prepare($sql);
    $res->bindParam(':cod', $data['cod'], \PDO::PARAM_INT);
    $res->execute();
    if ($res->rowCount()) {
        $data['success'] = false; 
        $data['message'] = trans('MSG_CANT_DEL');
        $_SESSION['flash'] = message('danger', '', $data['message'], '');
        echo json_encode($data);
        return false;
    }

    
    /* CSRF PROTECTION */
    $headers = getallheaders();
    $receivedToken = $headers['X-CSRF-Token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (empty($receivedToken) || $receivedToken !== $_SESSION['csrf_token_ajax']) {
        $data = [];
        $data['success'] = false; 
        $data['message'] = message('warning', 'Ooops!', trans('FORM_ALREADY_SENT'),'');

        echo json_encode($data);
        return false;
    }


    /* Sem restrições para excluir o registro */
    $sql = "DELETE FROM softwares WHERE soft_cod = :cod";

    try {
        $res = $conn->prepare($sql);
        $res->bindParam(':cod', $data['cod'], \PDO::PARAM_INT);
        $res->execute();
        $data['success'] = true; 
        $data['message'] = trans('OK_DEL');

        $_SESSION['flash'] = message('success', '', $data['message'], '');
        echo json_encode($data);
        return false;
    } catch (\Exception $e) {
        logDatabaseError($e, __METHOD__);
        $exception .= "<hr>" . $e->getMessage() . "<hr>";
        $data['success'] = false; 
        $data['message'] = trans('MSG_ERR_DATA_REMOVE');
        $_SESSION['flash'] = message('danger', '', $data['message'], '');
        echo json_encode($data);
        return false;
    }
}

$_SESSION['flash'] = message('success', '', $data['message'], '');
echo json_encode($data);
return false;