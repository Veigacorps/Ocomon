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


$config = getConfig($conn);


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
$data['csrf_session_key'] = (isset($post['csrf_session_key']) ? $post['csrf_session_key'] : "");


$data['model_name'] = treatArrayKeyValue($post, 'model_name');
$data['manufacturer'] = treatArrayKeyValue($post, 'manufacturer', 'int');
$data['type'] = treatArrayKeyValue($post, 'type', 'int');

$data['model_capacity'] = treatArrayKeyValue($post, 'model_capacity');
$data['model_capacity'] = (!empty($data['model_capacity']) ? str_replace(",", ".", $data['model_capacity']) : null);

$data['capacity_sufix'] = treatArrayKeyValue($post, 'capacity_sufix');


/* Checagem de preenchimento dos campos obrigatórios*/
if ($data['action'] == "new" || $data['action'] == "edit") {

    if (empty($data['type'])) {
        $data['success'] = false; 
        $data['field_id'] = "type";
    } elseif (empty($data['manufacturer'])) {
        $data['success'] = false; 
        $data['field_id'] = "manufacturer";
    } elseif (empty($data['model_name'])) {
        $data['success'] = false; 
        $data['field_id'] = "model_name";
    } 

    if ($data['success'] == false) {
        $data['message'] = message('warning', '', trans('MSG_EMPTY_DATA'), '');
        echo json_encode($data);
        return false;
    }

    if (!empty($data['model_capacity']) && !filter_var($data['model_capacity'], FILTER_VALIDATE_FLOAT)) {
        $data['success'] = false; 
        $data['field_id'] = "model_capacity";
        $data['message'] = message('warning', '', trans('MSG_ERROR_WRONG_FORMATTED'), '');
        echo json_encode($data);
        return false;
    }
}


/* Processamento */
if ($data['action'] == "new") {

    $sql = "SELECT * FROM modelos_itens WHERE mdit_desc = :model_name AND 
			    mdit_desc_capacidade = :model_capacity ";
    
    $res = $conn->prepare($sql);
    $res->bindValue(':model_name', $data['model_name']);
    $res->bindValue(':model_capacity', $data['model_capacity']);
    $res->execute();
    if ($res->rowCount()) {
        $data['success'] = false; 
        $data['field_id'] = "model_name";
        $data['message'] = message('warning', '', trans('MSG_RECORD_EXISTS'), '');
        echo json_encode($data);
        return false;
    }

    /* Verificação de CSRF */
    if (!csrf_verify($post, $data['csrf_session_key'])) {
        $data['success'] = false; 
        $data['message'] = message('warning', 'Ooops!', trans('FORM_ALREADY_SENT'),'');
        echo json_encode($data);
        return false;
    }

	$sql = "INSERT INTO modelos_itens 
        (
            mdit_tipo, mdit_manufacturer, mdit_desc, mdit_desc_capacidade, mdit_sufixo
        )
		VALUES 
        (
            :type, :manufacturer, :model_name, :model_capacity, :capacity_sufix
        )";
		
    try {
        $res = $conn->prepare($sql);
        $res->bindParam(':type', $data['type'], \PDO::PARAM_INT);
        $res->bindParam(':manufacturer', $data['manufacturer'], \PDO::PARAM_INT);
        $res->bindParam(':model_name', $data['model_name'], \PDO::PARAM_STR);
        $res->bindParam(':model_capacity', $data['model_capacity']);
        $res->bindParam(':capacity_sufix', $data['capacity_sufix'], \PDO::PARAM_STR);
        $res->execute();
        $data['success'] = true; 
        $data['message'] = trans('MSG_SUCCESS_INSERT');
        
    } catch (\Exception $e) {
        logDatabaseError($e, __METHOD__);
        $data['success'] = false; 
        $data['message'] = trans('MSG_ERR_SAVE_RECORD');
        $_SESSION['flash'] = message('danger', '', $data['message'], '');
        echo json_encode($data);
        return false;
    }

} elseif ($data['action'] == 'edit') {

    $sql = "SELECT * FROM modelos_itens WHERE mdit_desc = :model_name AND 
					mdit_desc_capacidade = :model_capacity AND mdit_cod <> :cod ";
    
    $res = $conn->prepare($sql);
    $res->bindValue(':model_name', $data['model_name']);
    $res->bindValue(':model_capacity', $data['model_capacity']);
    $res->bindValue(':cod', $data['cod']);
    $res->execute();
    if ($res->rowCount()) {
        $data['success'] = false; 
        $data['field_id'] = "model_name";
        $data['message'] = message('warning', '', trans('MSG_RECORD_EXISTS'), '');
        echo json_encode($data);
        return false;
    }

    if (!csrf_verify($post, $data['csrf_session_key'])) {
        $data['success'] = false; 
        $data['message'] = message('warning', 'Ooops!', trans('FORM_ALREADY_SENT'),'');
    
        echo json_encode($data);
        return false;
    }

    $sql = "UPDATE modelos_itens SET 
    
                mdit_manufacturer = :manufacturer
                mdit_fabricante = NULL, 
                mdit_desc = :model_name
                mdit_desc_capacidade = :model_capacity,
                mdit_sufixo = :capacity_sufix,
                mdit_tipo = :type
            WHERE 
                mdit_cod = :cod ";
            
    try {
        $res = $conn->prepare($sql);
        $res->bindValue(':manufacturer', $data['manufacturer']);
        $res->bindValue(':model_name', $data['model_name']);
        $res->bindValue(':model_capacity', $data['model_capacity']);
        $res->bindValue(':capacity_sufix', $data['capacity_sufix']);
        $res->bindValue(':type', $data['type']);
        $res->bindValue(':cod', $data['cod']);
        $res->execute();

        $data['success'] = true; 
        $data['message'] = trans('MSG_SUCCESS_EDIT');

    } catch (\Exception $e) {
        logDatabaseError($e, __METHOD__);
        $data['success'] = false; 
        $data['message'] = trans('MSG_ERR_DATA_UPDATE');
        $_SESSION['flash'] = message('danger', 'Ooops!', $data['message'], '');
        echo json_encode($data);
        return false;
    }
} elseif ($data['action'] == 'delete') {


    /* Confere se há impedimentos para excluir o registro */

    /* Preciso verificar os impedimentos */
    // $sql = "SELECT * FROM equipamentos WHERE comp_marca = '" . $data['cod'] . "' ";
    // $res = $conn->query($sql);
    // if ($res->rowCount()) {
    //     $data['success'] = false; 
    //     $data['message'] = trans('MSG_CANT_DEL');
    //     $_SESSION['flash'] = message('danger', '', $data['message'] . $exception, '');
    //     echo json_encode($data);
    //     return false;
    // }

    /* Por enquanto nenhum registro está sendo excluido - falta realizar todas as consistências antes e remover também os registros de histórico */
    $data['success'] = false; 
    $data['message'] = trans('MSG_DATA_REMOVE_NOT_IMPLEMENTED');
    $_SESSION['flash'] = message('danger', '', $data['message'], '');
    echo json_encode($data);
    return false;
    /* Sem restrições para excluir o registro */
    $sql = "DELETE FROM modelos_itens WHERE mdit_cod = '" . $data['cod'] . "'";

    try {
        $conn->exec($sql);
        $data['success'] = true; 
        $data['message'] = trans('OK_DEL');

        $_SESSION['flash'] = message('success', '', $data['message'] . $exception, '');
        echo json_encode($data);
        return false;
    } catch (\Exception $e) {
        $exception .= "<hr>" . $e->getMessage() . "<hr>";
        $data['success'] = false; 
        $data['message'] = trans('MSG_ERR_DATA_REMOVE');
        $_SESSION['flash'] = message('danger', '', $data['message'] . $exception, '');
        echo json_encode($data);
        return false;
    }
}



$_SESSION['flash'] = message('success', '', $data['message'] . $exception, '');
echo json_encode($data);
return false;