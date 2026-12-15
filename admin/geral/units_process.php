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
if ($_SESSION['s_nivel'] != 1) {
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

$data['csrf_session_key'] = (isset($post['csrf_session_key']) ? $post['csrf_session_key'] : "");
$data['field_id'] = "";
$data['cep_mask'] = "^\d{5}-\d{3}$";

$data['unit_name'] = treatArrayKeyValue($post, 'unit_name');
$data['unit_client'] = treatArrayKeyValue($post, 'unit_client');
$data['unit_status'] = (isset($post['unit_status']) ? ($post['unit_status'] == "yes" ? 1 : 0) : 1);

$data['unit_cep'] = treatArrayKeyValue($post, 'unit_cep');
$data['unit_street'] = treatArrayKeyValue($post, 'unit_street');
$data['unit_neighborhood'] = treatArrayKeyValue($post, 'unit_neighborhood');
$data['unit_city'] = treatArrayKeyValue($post, 'unit_city');
$data['unit_state'] = treatArrayKeyValue($post, 'unit_state');
$data['unit_address_number'] = treatArrayKeyValue($post, 'unit_address_number');
$data['unit_address_complement'] = treatArrayKeyValue($post, 'unit_address_complement');
$data['unit_obs'] = treatArrayKeyValue($post, 'unit_obs');

if (!empty($data['unit_cep']) && !preg_match('/' . $data['cep_mask'] . '/i', (string)$data['unit_cep'])) {
    $data = [];
    $data['success'] = false; 
    $data['field_id'] = "unit_cep";

    $data['message'] = message('warning', 'Ooops!', trans('BAD_FIELD_FORMAT'),'');
    echo json_encode($data);
    return false;
}

$data['unit_cep'] = (!empty($data['unit_cep']) ? str_replace("-", "", $data['unit_cep']) : "");


/* Validações */
if ($data['action'] == "new" || $data['action'] == "edit") {

    if (empty($data['unit_name'])) {
        $data = [];
        $data['success'] = false; 
        $data['field_id'] = "unit_name";
        $data['message'] = message('warning', 'Ooops!', trans('MSG_EMPTY_DATA'),'');
        echo json_encode($data);
        return false;
    }
}

if ($data['action'] == 'new') {

    /* verifica se um registro com esse nome já existe para o mesmo cliente */
    $sql = "SELECT inst_cod FROM instituicao WHERE inst_nome = :unit_name AND inst_client = :unit_client";
    $res = $conn->prepare($sql);
    $res->bindParam(':unit_name', $data['unit_name'], \PDO::PARAM_STR);
    $res->bindParam(':unit_client', $data['unit_client'], \PDO::PARAM_INT);
    $res->execute();
    if ($res->rowCount()) {
        $data = [];
        $data['success'] = false; 
        $data['field_id'] = "unit_name";
        $data['message'] = message('warning', '', trans('MSG_RECORD_EXISTS'), '');
        echo json_encode($data);
        return false;
    }


    if (!csrf_verify($post, $data['csrf_session_key'])) {
        $data = [];
        $data['success'] = false; 
        $data['message'] = message('warning', 'Ooops!', trans('FORM_ALREADY_SENT'),'');
    
        echo json_encode($data);
        return false;
    }

    $sql = "INSERT INTO instituicao 
        (
            inst_nome, 
            inst_status,
            inst_client,
            addr_cep,
            addr_street,
            addr_neighborhood,
            addr_city,
            addr_uf,
            addr_number,
            addr_complement,
            observation
        ) 
        VALUES 
        (
            :unit_name, 
            :unit_status,
            :unit_client,
            :unit_cep,
            :unit_street,
            :unit_neighborhood,
            :unit_city,
            :unit_state,
            :unit_address_number,
            :unit_address_complement,
            :unit_obs
        )";

    try {
        $conn->prepare($sql);
        $res = $conn->prepare($sql);
        $res->bindParam(':unit_name', $data['unit_name'], \PDO::PARAM_STR);
        $res->bindParam(':unit_status', $data['unit_status'], \PDO::PARAM_INT);
        $res->bindParam(':unit_client', $data['unit_client'], \PDO::PARAM_INT);
        $res->bindParam(':unit_cep', $data['unit_cep'], \PDO::PARAM_STR);
        $res->bindParam(':unit_street', $data['unit_street'], \PDO::PARAM_STR);
        $res->bindParam(':unit_neighborhood', $data['unit_neighborhood'], \PDO::PARAM_STR);
        $res->bindParam(':unit_city', $data['unit_city'], \PDO::PARAM_STR);
        $res->bindParam(':unit_state', $data['unit_state'], \PDO::PARAM_STR);
        $res->bindParam(':unit_address_number', $data['unit_address_number'], \PDO::PARAM_STR);
        $res->bindParam(':unit_address_complement', $data['unit_address_complement'], \PDO::PARAM_STR);
        $res->bindParam(':unit_obs', $data['unit_obs'], \PDO::PARAM_STR);
        $res->execute();
        
        $data['success'] = true; 
        $data['message'] = trans('MSG_SUCCESS_INSERT');
        $_SESSION['flash'] = message('success', '', $data['message'], '');
        echo json_encode($data);
        return false;
    } catch (\Exception $e) {
        logDatabaseError($e, __METHOD__);
        $data = [];
        $data['success'] = false; 
        $data['message'] = trans('MSG_ERR_SAVE_RECORD'); // . $exception
        $_SESSION['flash'] = message('danger', '', $data['message'], '');
        echo json_encode($data);
        return false;
    }

} elseif ($data['action'] == 'edit') {

    /* verifica se um registro com esse nome já existe para outro código do mesmo cliente */
    $sql = "SELECT inst_cod FROM instituicao WHERE inst_nome = :unit_name AND inst_client = :unit_client  AND inst_cod <> :cod";
    $res = $conn->prepare($sql);
    $res->bindParam(':unit_name', $data['unit_name'], \PDO::PARAM_STR);
    $res->bindParam(':unit_client', $data['unit_client'], \PDO::PARAM_INT);
    $res->bindParam(':cod', $data['cod'], \PDO::PARAM_INT);
    $res->execute();

    if ($res->rowCount()) {
        $data = [];
        $data['success'] = false; 
        $data['field_id'] = "unit_name";
        $data['message'] = message('warning', '', trans('MSG_RECORD_EXISTS'), '');
        echo json_encode($data);
        return false;
    }

    if (!csrf_verify($post, $data['csrf_session_key'])) {
        $data = [];
        $data['success'] = false; 
        $data['message'] = message('warning', 'Ooops!', trans('FORM_ALREADY_SENT'),'');
    
        echo json_encode($data);
        return false;
    }

    $sql = "UPDATE instituicao SET 
                inst_nome = :unit_name, 
                inst_status = :unit_status, 
                inst_client = :unit_client,
                addr_cep = :unit_cep,
                addr_street = :unit_street,
                addr_neighborhood = :unit_neighborhood,
                addr_city = :unit_city,
                addr_uf = :unit_state,
                addr_number = :unit_address_number,
                addr_complement = :unit_address_complement,
                observation = :unit_obs
				
            WHERE inst_cod = :cod";

    try {
        $res = $conn->prepare($sql);
        $res->bindParam(':unit_name', $data['unit_name'], \PDO::PARAM_STR);
        $res->bindParam(':unit_status', $data['unit_status'], \PDO::PARAM_INT);
        $res->bindParam(':unit_client', $data['unit_client'], \PDO::PARAM_INT);
        $res->bindParam(':unit_cep', $data['unit_cep'], \PDO::PARAM_STR);
        $res->bindParam(':unit_street', $data['unit_street'], \PDO::PARAM_STR);
        $res->bindParam(':unit_neighborhood', $data['unit_neighborhood'], \PDO::PARAM_STR);
        $res->bindParam(':unit_city', $data['unit_city'], \PDO::PARAM_STR);
        $res->bindParam(':unit_state', $data['unit_state'], \PDO::PARAM_STR);
        $res->bindParam(':unit_address_number', $data['unit_address_number'], \PDO::PARAM_STR); 
        $res->bindParam(':unit_address_complement', $data['unit_address_complement'], \PDO::PARAM_STR); 
        $res->bindParam(':unit_obs', $data['unit_obs'], \PDO::PARAM_STR); 
        $res->bindParam(':cod', $data['cod'], \PDO::PARAM_INT);
        $res->execute();
        
        $data['success'] = true; 
        $data['message'] = trans('MSG_SUCCESS_EDIT');
        $_SESSION['flash'] = message('success', '', $data['message'], '');
        echo json_encode($data);
        return false;
    } catch (\Exception $e) {
        logDatabaseError($e, __METHOD__);
        $data = [];
        $data['success'] = false; 
        $data['message'] = trans('MSG_ERR_DATA_UPDATE'); //. $exception
        $_SESSION['flash'] = message('danger', '', $data['message'], '');
        echo json_encode($data);
        return false;
    }

} elseif ($data['action'] == 'delete') {


    $sqlFindPrevention = "SELECT comp_cod FROM equipamentos WHERE comp_inst = :unit_cod";
    $resFindPrevention = $conn->prepare($sqlFindPrevention);
    $resFindPrevention->bindParam(':unit_cod', $data['cod'], \PDO::PARAM_INT);
    $resFindPrevention->execute();
    $foundPrevention = $resFindPrevention->rowCount();

    if ($foundPrevention) {
        $data = [];
        $data['success'] = false; 
        $data['message'] = trans('MSG_CANT_DEL');
        $_SESSION['flash'] = message('danger', '', $data['message'], '');
        echo json_encode($data);
        return false;
    }

    $sqlFindPrevention = "SELECT numero FROM ocorrencias WHERE instituicao = :unit_cod";
    $resFindPrevention = $conn->prepare($sqlFindPrevention);
    $resFindPrevention->bindParam(':unit_cod', $data['cod'], \PDO::PARAM_INT);
    $resFindPrevention->execute();
    $foundPrevention = $resFindPrevention->rowCount();

    if ($foundPrevention) {
        $data = [];
        $data['success'] = false; 
        $data['message'] = trans('MSG_CANT_DEL');
        $_SESSION['flash'] = message('danger', '', $data['message'], '');
        echo json_encode($data);
        return false;
    }

    $sqlFindPrevention = "SELECT base_unit FROM clients WHERE base_unit = :unit_cod";
    $resFindPrevention = $conn->prepare($sqlFindPrevention);
    $resFindPrevention->bindParam(':unit_cod', $data['cod'], \PDO::PARAM_INT);
    $resFindPrevention->execute();
    $foundPrevention = $resFindPrevention->rowCount();

    if ($foundPrevention) {
        $data = [];
        $data['success'] = false; 
        $data['message'] = trans('CANT_DEL_BASE_UNIT');
        $_SESSION['flash'] = message('danger', '', $data['message'], '');
        echo json_encode($data);
        return false;
    }

    if (!csrf_verify($post, $data['csrf_session_key'])) {
        $data = [];
        $data['success'] = false; 
        $data['message'] = message('warning', 'Ooops!', trans('FORM_ALREADY_SENT'),'');

        $_SESSION['flash'] = $data['message'];
    
        echo json_encode($data);
        return false;
    }

    $sql = "DELETE FROM instituicao WHERE inst_cod = :cod";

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
        $data = [];
        $data['success'] = false; 
        $data['message'] = trans('MSG_ERR_DATA_REMOVE');
        $_SESSION['flash'] = message('danger', '', $data['message'], ''); // . $exception
        echo json_encode($data);
        return false;
    }
    
}

echo json_encode($data);