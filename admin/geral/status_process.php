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



$screenNotification = "";
$exception = "";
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
/* Status que não devem ser excluidos */
$data['system_status'] = [1,2,4,7,12];
/* Status que não podem ser marcados como ignored */
$data['cant_ignore'] = [1,2,4,7];

$data['status'] = treatArrayKeyValue($post, 'status');
$data['categoria'] = treatArrayKeyValue($post, 'categoria', 'int');
$data['painel'] = treatArrayKeyValue($post, 'painel', 'int');


$data['bgcolor'] = (isset($post['bgcolor']) && !empty($post['bgcolor']) ? noHtml($post['bgcolor']) : "#FFFFFF");
$data['textcolor'] = (isset($post['textcolor']) && !empty($post['textcolor']) ? noHtml($post['textcolor']) : "#212529");


$data['time_freeze'] = (isset($post['time_freeze']) ? ($post['time_freeze'] == "yes" ? 1 : 0) : 0);
$data['time_freeze'] = ($data['painel'] == '3' || $data['cod'] == '4' ? 1 : $data['time_freeze']);

$data['ignored'] = (isset($post['ignored']) ? ($post['ignored'] == "yes" ? 1 : 0) : 0);
if ($data['ignored'] == 1) {
    $data['time_freeze'] = 1;
}



/* Validações */
if ($data['action'] == "new") {

    if (empty($data['status'])) {
        $data['success'] = false; 
        $data['field_id'] = "status";
    } elseif (empty($data['categoria'])) {
        $data['success'] = false; 
        $data['field_id'] = "categoria";
    }  elseif (empty($data['painel'])) {
        $data['success'] = false; 
        $data['field_id'] = "painel";
    }
}

if ($data['action'] == "edit") {

    if (empty($data['status'])) {
        $data['success'] = false; 
        $data['field_id'] = "status";
    }
}

if ($data['success'] == false) {
    $fieldId = $data['field_id'];
    $data = [];
    $data['success'] = false; 
    $data['field_id'] = $fieldId;
    $data['message'] = message('warning', 'Ooops!', trans('MSG_EMPTY_DATA'),'');
    echo json_encode($data);
    return false;
}



if ($data['action'] == 'new') {

    $sql = "SELECT stat_id FROM `status` WHERE `status` = :status";
    $res = $conn->prepare($sql);
    $res->bindParam(':status', $data['status'], \PDO::PARAM_STR);
    $res->execute();
    if ($res->rowCount()) {
        $data = [];
        $data['success'] = false; 
        $data['field_id'] = "status";
        $data['message'] = message('warning', '', trans('MSG_RECORD_EXISTS'), '');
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
                status 
                (
                    status, 
                    stat_cat, 
                    stat_painel, 
                    stat_time_freeze, 
                    stat_ignored,
                    bgcolor,
                    textcolor
                ) 
                VALUES 
                (
                    :status,
                    :stat_cat,
                    :stat_painel,
                    :stat_time_freeze,
                    :stat_ignored,
                    :bgcolor,
                    :textcolor
                )";
    try {

        $res = $conn->prepare($sql);
        $res->bindParam(':status', $data['status'], \PDO::PARAM_STR);
        $res->bindParam(':stat_cat', $data['categoria'], \PDO::PARAM_INT);
        $res->bindParam(':stat_painel', $data['painel'], \PDO::PARAM_INT);
        $res->bindParam(':stat_time_freeze', $data['time_freeze'], \PDO::PARAM_INT);
        $res->bindParam(':stat_ignored', $data['ignored'], \PDO::PARAM_INT);
        $res->bindParam(':bgcolor', $data['bgcolor'], \PDO::PARAM_STR);
        $res->bindParam(':textcolor', $data['textcolor'], \PDO::PARAM_STR);
        $res->execute();
        
        $data['success'] = true; 
        $data['message'] = trans('MSG_SUCCESS_INSERT');

        $_SESSION['flash'] = message('success', '', $data['message'], ''); // . $exception
        echo json_encode($data);
        return false;
    } catch (\Exception $e) {
        logDatabaseError($e, __METHOD__);
        $data = [];
        $data['success'] = false; 
        $data['message'] = trans('MSG_ERR_SAVE_RECORD');
        $_SESSION['flash'] = message('danger', '', $data['message'], ''); // . $exception
        echo json_encode($data);
        return false;
    }

} elseif ($data['action'] == 'edit') {


    $sql = "SELECT stat_id FROM `status` WHERE status = :status AND stat_id <> :stat_id";
    $res = $conn->prepare($sql);
    $res->bindParam(':status', $data['status'], \PDO::PARAM_STR);
    $res->bindParam(':stat_id', $data['cod'], \PDO::PARAM_INT);
    $res->execute();
    if ($res->rowCount()) {
        $data = [];
        $data['success'] = false; 
        $data['field_id'] = "area";
        $data['message'] = message('warning', '', trans('MSG_RECORD_EXISTS'), '');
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

    $params = [];
    $terms = "";
    if (!empty($data['categoria'])) {
        $terms .= "stat_cat = :stat_cat, ";
        $params['stat_cat'] = $data['categoria'];
    }
    if (!empty($data['painel'])) {
        $terms .= "stat_painel = :stat_painel, ";
        $params['stat_painel'] = $data['painel'];
    }

    if (!in_array($data['cod'], $data['cant_ignore'])) {
        $terms .= " stat_ignored = :stat_ignored, ";
        $params['stat_ignored'] = $data['ignored'];
    }

    $sql = "UPDATE status SET 
                status = :status,
                {$terms}
                stat_time_freeze = :stat_time_freeze,
                bgcolor = :bgcolor,
                textcolor = :textcolor
                
            WHERE stat_id = :stat_id";

    $params['status'] = $data['status'];
    $params['stat_time_freeze'] = $data['time_freeze'];
    $params['stat_id'] = $data['cod'];
    $params['bgcolor'] = $data['bgcolor'];
    $params['textcolor'] = $data['textcolor'];

    try {

        $res = $conn->prepare($sql);
        $res->execute($params);
        
        $data['success'] = true; 
        $data['message'] = trans('MSG_SUCCESS_EDIT');

        $_SESSION['flash'] = message('success', '', $data['message'] . $exception, ''); // . $exception
        echo json_encode($data);
        return false;
    } catch (\Exception $e) {
        logDatabaseError($e, __METHOD__);
        $data = [];
        $data['success'] = false; 
        $data['message'] = trans('MSG_ERR_DATA_UPDATE');
        $_SESSION['flash'] = message('danger', '', $data['message'], ''); // . $exception
        echo json_encode($data);
        return false;
    }

} elseif ($data['action'] == 'delete') {

   
    /* Confere se não é status de sistema */
    if (in_array($data['cod'], $data['system_status'])) {
        $data = [];
        $data['success'] = false; 
        $data['message'] = trans('MSG_CANT_DEL_SYSTEM_REGISTER');
        $_SESSION['flash'] = message('danger', '', $data['message'], ''); // . $exception
        echo json_encode($data);
        return false;
    }


    /* Confere na tabela de ocorrências se a área está associada */
    $sql = "SELECT numero FROM ocorrencias WHERE status = :status";
    $res = $conn->prepare($sql);
    $res->bindParam(':status', $data['cod'], \PDO::PARAM_INT);
    $res->execute();
    if ($res->rowCount()) {
        $data = [];
        $data['success'] = false; 
        $data['message'] = trans('MSG_CANT_DEL');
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


    /* Sem restrições para excluir a área */
    $sql = "DELETE FROM status WHERE stat_id = :stat_id";

    try {
        $res = $conn->prepare($sql);
        $res->bindParam(':stat_id', $data['cod'], \PDO::PARAM_INT);
        $res->execute();    
        
        $data['success'] = true; 
        $data['message'] = trans('OK_DEL');

        $_SESSION['flash'] = message('success', '', $data['message'], ''); // . $exception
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