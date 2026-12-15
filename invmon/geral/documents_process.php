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
$now = date('Y-m-d H:i:s');

$config = getConfig($conn);

$exception = "";
$screenNotification = "";
$data = [];
$data['success'] = true;
$data['message'] = "";
$data['cod'] = (isset($post['cod']) ? intval($post['cod']) : "");
$data['numero'] = (isset($post['numero']) ? intval($post['numero']) : "");
$data['action'] = $post['action'];
$data['field_id'] = "";


$data['document_name'] = treatArrayKeyValue($post, 'document_name');
$data['document_quantity'] = treatArrayKeyValue($post, 'document_quantity', 'int');
$data['document_box'] = treatArrayKeyValue($post, 'document_box');
$data['related_model'] = treatArrayKeyValue($post, 'related_model', 'int');
$data['aditional_info'] = treatArrayKeyValue($post, 'aditional_info');


/* Checagem de preenchimento dos campos obrigatórios*/
if ($data['action'] == "new" || $data['action'] == "edit") {

    if (empty($data['document_name'])) {
        $data['success'] = false; 
        $data['field_id'] = "document_name";
    } elseif (empty($data['document_quantity'])) {
        $data['success'] = false; 
        $data['field_id'] = "document_quantity";
    } elseif (empty($data['aditional_info'])) {
        $data['success'] = false; 
        $data['field_id'] = "aditional_info";
    } 

    if ($data['success'] == false) {
        $data['message'] = message('warning', '', trans('MSG_EMPTY_DATA'), '');
        echo json_encode($data);
        return false;
    }

    if (!filter_var($data['document_quantity'], FILTER_VALIDATE_INT)) {
        $data['success'] = false; 
        $data['field_id'] = "document_quantity";
        $data['message'] = message('warning', '', trans('MSG_ERROR_WRONG_FORMATTED'), '');
        echo json_encode($data);
        return false;
    }
}


/* Processamento */
if ($data['action'] == "new") {

    $sql = "SELECT * FROM materiais WHERE mat_nome = :document_name ";
    
    $res = $conn->prepare($sql);
    $res->execute(array(":document_name" => $data['document_name']));
    if ($res->rowCount()) {
        $data['success'] = false; 
        $data['field_id'] = "document_name";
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

	$sql = "INSERT INTO materiais 
        (
            mat_nome, mat_qtd, mat_caixa, mat_modelo_equip, mat_obs, mat_data
        )
		VALUES 
        (
            :document_name, :document_quantity, :document_box, :related_model, :aditional_info, :date
        )";
		
    try {
        $res = $conn->prepare($sql);
        $res->bindParam(':document_name', $data['document_name'], \PDO::PARAM_STR);
        $res->bindParam(':document_quantity', $data['document_quantity'], \PDO::PARAM_INT);
        $res->bindParam(':document_box', $data['document_box'], \PDO::PARAM_STR);
        $res->bindParam(':related_model', $data['related_model'], \PDO::PARAM_INT);
        $res->bindParam(':aditional_info', $data['aditional_info'], \PDO::PARAM_STR);
        $res->bindParam(':date', $now, \PDO::PARAM_STR);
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

    $sql = "SELECT * FROM materiais WHERE mat_nome = :document_name AND mat_cod <> :cod ";
    
    $res = $conn->prepare($sql);
    $res->execute(array(":document_name" => $data['document_name'], ":cod" => $data['cod']));
    if ($res->rowCount()) {
        $data['success'] = false; 
        $data['field_id'] = "model_name";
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

    $sql = "UPDATE materiais SET 
    
                mat_nome = :document_name, 
                mat_qtd = :document_quantity,
                mat_caixa = :document_box,
                mat_modelo_equip = :related_model,
                mat_obs = :aditional_info
            WHERE 
                mat_cod = :cod ";
            
    try {
        $res = $conn->prepare($sql);
        $res->bindParam(':document_name', $data['document_name'], \PDO::PARAM_STR);
        $res->bindParam(':document_quantity', $data['document_quantity'], \PDO::PARAM_INT);
        $res->bindParam(':document_box', $data['document_box'], \PDO::PARAM_STR);
        $res->bindParam(':related_model', $data['related_model'], \PDO::PARAM_INT);
        $res->bindParam(':aditional_info', $data['aditional_info'], \PDO::PARAM_STR);
        $res->bindParam(':cod', $data['cod'], \PDO::PARAM_INT);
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
    $sql = "DELETE FROM materiais WHERE mat_cod = :cod ";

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