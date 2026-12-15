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
use includes\classes\AuthNew;
$auth = new AuthNew($_SESSION['s_logado'], $_SESSION['s_nivel'], 1);
use includes\classes\ConnectPDO;

$conn = ConnectPDO::getInstance();

$post = $_POST;



$exception = "";
$data = [];
$data['success'] = true;
$data['message'] = "";
$data['cod'] = (isset($post['cod']) ? intval($post['cod']) : "");
$data['action'] = $post['action'];

$allowedActions = ["new", "edit", "delete"];
if (empty($data['action']) || !in_array($data['action'], $allowedActions)) {
    $data = [];
    $data['success'] = false; 
    $data['message'] = trans('SOME_ERROR_DONT_PROCEED');
    echo json_encode($data);
    return false;
}

$data['field_id'] = "";
/* Não podem ser excluídos e também não podem ser vinculados a clientes e unidades */
$system_defaults_ids = [1,2];

$data['commitment_type'] = (isset($post['commitment_type']) && !empty($post['commitment_type']) ? intval($post['commitment_type']) : "");
$data['client'] = (isset($post['client']) && !empty($post['client']) ? intval($post['client']) : "");
$data['unit'] = (isset($post['unit']) && !empty($post['unit']) ? intval($post['unit']) : "");

/* Se for informada a unidade, o respetivo cliente será assumido */
if (!empty($data['unit'])) {
    $unitInfo = getUnits($conn, null, $data['unit']);
    $data['client'] = $unitInfo['inst_client'];
}


// $data['html_content'] = (isset($post['html_content']) && !empty($post['html_content']) ? $post['html_content'] : "");
$data['html_content'] = (isset($post['html_content']) && !empty(getPlainText($post['html_content'])) ? sanitizeSafeHtml($post['html_content']) : "");


/* Validações */

if ($data['action'] == "new") {

    if (empty($data['commitment_type'])) {
        $data = [];
        $data['success'] = false; 
        $data['field_id'] = "commitment_type";
        $data['message'] = message('warning', 'Ooops!', trans('MSG_EMPTY_DATA'),'');
        echo json_encode($data);
        return false;
    }
    
    /* Não pode ter o campo cliente e o campo unidade vazios ao mesmo tempo */
    if (empty($data['client']) && empty($data['unit'])) {
        $data = [];
        $data['success'] = false; 
        $data['field_id'] = "client";
        $data['message'] = message('warning', 'Ooops!', trans('MSG_SELECT_AT_LEAST_ONE_CLIENT_OR_UNIT'),'');
        echo json_encode($data);
        return false;
    }

    $paramUnit = (!empty($data['unit']) ? $data['unit'] : null);
    $paramClient = (!empty($data['client']) ? $data['client'] : null);

    $findCommitmentModel = getCommitmentModels($conn, null, $paramUnit, $paramClient, $data['commitment_type']);

    if (!empty($findCommitmentModel)) {
        $data = [];
        $data['success'] = false; 
        $data['field_id'] = "client";
        $data['message'] = message('warning', 'Ooops!', trans('MSG_COMMITMENT_MODEL_ALREADY_FOR_THIS_CLIENT_OR_UNIT'),'');
        echo json_encode($data);
        return false;
    }

    if (empty($data['html_content'])) {
        $data = [];
        $data['success'] = false; 
        $data['field_id'] = "html_content";
        $data['message'] = message('warning', 'Ooops!', trans('MSG_EMPTY_DATA'),'');
        echo json_encode($data);
        return false;
    }


    if (!csrf_verify($post)) {
        $data = [];
        $data['success'] = false; 
        $data['message'] = message('warning', 'Ooops!', trans('FORM_ALREADY_SENT'),'');
    
        echo json_encode($data);
        return false;
    }


    $sql = "INSERT INTO
            commitment_models (
                `type`,
                html_content,
                client_id,
                unit_id
            ) VALUES (
                :commitment_type,
                :html_content,
                :client,
                :unit
            )";
    try {
        $res = $conn->prepare($sql);
        $res->bindParam(':commitment_type', $data['commitment_type'], \PDO::PARAM_INT);
        $res->bindParam(':html_content', $data['html_content'], \PDO::PARAM_STR);
        $res->bindParam(':client', $data['client'], \PDO::PARAM_INT);
        $res->bindParam(':unit', $data['unit'], \PDO::PARAM_INT);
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
        $data['message'] = trans('MSG_ERR_SAVE_RECORD');
        $data['message'] = message('danger', '', $data['message'], ''); // . $exception
        echo json_encode($data);
        return false;
    }
} elseif ($data['action'] == 'edit') {

    if (empty($data['cod'])) {
        $data = [];
        $data['success'] = false; 
        $data['field_id'] = "cod";
        $data['message'] = message('warning', 'Ooops!', trans('SOME_ERROR_DONT_PROCEED'),'');
        echo json_encode($data);
        return false;
    }

    if (empty($data['commitment_type'])) {
        $data = [];
        $data['success'] = false; 
        $data['field_id'] = "commitment_type";
        $data['message'] = message('warning', 'Ooops!', trans('MSG_EMPTY_DATA'),'');
        echo json_encode($data);
        return false;
    }


    /* Não pode ter o campo cliente e o campo unidade vazios ao mesmo tempo caso não sejam os registro de sistema */
    if (empty($data['client']) && empty($data['unit']) && !in_array($data['cod'], $system_defaults_ids)) {
        $data = [];
        $data['success'] = false; 
        $data['field_id'] = "client";
        $data['message'] = message('warning', 'Ooops!', trans('MSG_SELECT_AT_LEAST_ONE_CLIENT_OR_UNIT'),'');
        echo json_encode($data);
        return false;
    }

    $paramUnit = (!empty($data['unit']) ? $data['unit'] : null);
    $paramClient = (!empty($data['client']) ? $data['client'] : null);

    $findCommitmentModel = getCommitmentModels($conn, null, $paramUnit, $paramClient, $data['commitment_type']);

    if (!empty($findCommitmentModel) && $findCommitmentModel[0]['id'] != $data['cod']) {
        $data = [];
        $data['success'] = false; 
        $data['field_id'] = "client";
        $data['message'] = message('warning', 'Ooops!', trans('MSG_COMMITMENT_MODEL_ALREADY_FOR_THIS_CLIENT_OR_UNIT'),'');
        echo json_encode($data);
        return false;
    }

    if (empty($data['html_content'])) {
        $data = [];
        $data['success'] = false; 
        $data['field_id'] = "html_content";
        $data['message'] = message('warning', 'Ooops!', trans('MSG_EMPTY_DATA'),'');
        echo json_encode($data);
        return false;
    }


    if (!csrf_verify($post)) {
        $data = [];
        $data['success'] = false; 
        $data['message'] = message('warning', 'Ooops!', trans('FORM_ALREADY_SENT'),'');
    
        echo json_encode($data);
        return false;
    }


    $sql = "UPDATE commitment_models SET 
            `type` = :commitment_type,
            `html_content` = :html_content,
            `client_id` = :client,
            `unit_id` = :unit

            WHERE id = :id";

    try {
        $res = $conn->prepare($sql);
        $res->bindParam(':id', $data['cod'], \PDO::PARAM_INT);
        $res->bindParam(':commitment_type', $data['commitment_type'], \PDO::PARAM_INT);
        $res->bindParam(':html_content', $data['html_content'], \PDO::PARAM_STR);
        $res->bindParam(':client', $data['client'], \PDO::PARAM_INT);
        $res->bindParam(':unit', $data['unit'], \PDO::PARAM_INT);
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

    /* Confere se não é formulário padrão do sistema */
    if (in_array($data['cod'], $system_defaults_ids)) {
        $data = [];
        $data['success'] = false; 
        $data['message'] = trans('MSG_CANT_DEL_SYSTEM_REGISTER');
        $_SESSION['flash'] = message('danger', '', $data['message'], ''); // . $exception
        echo json_encode($data);
        return false;
    }

    if (!csrf_verify($post)) {
        $data = [];
        $data['success'] = false; 
        $data['message'] = message('warning', 'Ooops!', trans('FORM_ALREADY_SENT'),'');
        
        $_SESSION['flash'] = $data['message'];

        echo json_encode($data);
        return false;
    }


    $sql = "DELETE FROM commitment_models WHERE id = :data_id";
    try {
        $res = $conn->prepare($sql);
        $res->bindParam(':data_id', $data['cod'], \PDO::PARAM_INT);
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
        $data['message'] = trans('MSG_ERR_DATA_REMOVE'); //. $exception
        $_SESSION['flash'] = message('danger', '', $data['message'], '');
        echo json_encode($data);
        return false;
    }

}

echo json_encode($data);