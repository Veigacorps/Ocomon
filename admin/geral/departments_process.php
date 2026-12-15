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

$data['department'] = treatArrayKeyValue($post, 'department');
$data['unit'] = treatArrayKeyValue($post, 'unit', 'int');
$data['department_status'] = treatArrayKeyValue($post, 'department_status', 'int');
$data['building'] = treatArrayKeyValue($post, 'building', 'int');
$data['rectory'] = treatArrayKeyValue($post, 'rectory', 'int');
$data['net_domain'] = treatArrayKeyValue($post, 'net_domain', 'int');
$data['response_level'] = treatArrayKeyValue($post, 'response_level', 'int');

/* Validações */
if ($data['action'] == "new" || $data['action'] == "edit") {

    if (empty($data['department'])) {
        $data = [];
        $data['success'] = false; 
        $data['field_id'] = 'department';
        $data['message'] = message('warning', 'Ooops!', trans('MSG_EMPTY_DATA'),'');
        echo json_encode($data);
        return false;
    }
}




if ($data['action'] == 'new') {

    $terms = (!empty($data['unit']) ? " AND loc_unit = :unit " : " AND loc_unit IS NULL ");
    
    $sql = "SELECT loc_id FROM localizacao WHERE `local` = :department {$terms} ";
    $res = $conn->prepare($sql);
    $res->bindParam(':department', $data['department'], PDO::PARAM_STR);
    if (!empty($data['unit'])) {
        $res->bindParam(':unit', $data['unit'], PDO::PARAM_INT);
    }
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

    $sql = "INSERT INTO 
                localizacao 
                (
                    `local`, 
                    loc_reitoria, 
                    loc_prior, 
                    loc_dominio, 
                    loc_predio, 
                    loc_unit
                ) 
                VALUES 
                (
                    :department, 
                    :rectory, 
                    :priority, 
                    :net_domain, 
                    :building, 
                    :unit
                )
    ";

    try {
        $res = $conn->prepare($sql);
        $res->bindParam(':department', $data['department'], PDO::PARAM_STR);
        $res->bindParam(':rectory', $data['rectory'], PDO::PARAM_INT);
        $res->bindParam(':priority', $data['response_level'], PDO::PARAM_INT);
        $res->bindParam(':net_domain', $data['net_domain'], PDO::PARAM_INT);
        $res->bindParam(':building', $data['building'], PDO::PARAM_INT);
        $res->bindParam(':unit', $data['unit'], PDO::PARAM_INT);
        
        $res->execute();
        $data['success'] = true; 
        $data['message'] = trans('MSG_SUCCESS_INSERT');

        $_SESSION['flash'] = message('success', '', $data['message'] . $exception, '');
        echo json_encode($data);
        return false;
    } catch (\Exception $e) {
        logDatabaseError($e, __METHOD__);
        $data['success'] = false; 
        $data['message'] = trans('MSG_ERR_SAVE_RECORD');
        $_SESSION['flash'] = message('danger', '', $data['message'] . $exception, '');
        echo json_encode($data);
        return false;
    }

} elseif ($data['action'] == 'edit') {


    $terms = (!empty($data['unit']) ? " AND loc_unit = :unit " : " AND loc_unit IS NULL ");

    $sql = "SELECT loc_id FROM localizacao WHERE `local` = :department {$terms} AND loc_id <> :loc_id ";
    $res = $conn->prepare($sql);
    $res->bindParam(':department', $data['department'], PDO::PARAM_STR);
    if (!empty($data['unit'])) {
        $res->bindParam(':unit', $data['unit'], PDO::PARAM_INT);
    }
    $res->bindParam(':loc_id', $data['cod'], PDO::PARAM_INT);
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


    $sql = "UPDATE localizacao SET 
                `local` = :department, 
                loc_reitoria = :rectory, 
                loc_prior = :priority, 
                loc_dominio = :net_domain, 
                loc_predio = :building, 
                loc_unit = :unit
            WHERE 
                loc_id = :loc_id";
    try {
        $res = $conn->prepare($sql);
        $res->bindParam(':department', $data['department'], PDO::PARAM_STR);
        $res->bindParam(':rectory', $data['rectory'], PDO::PARAM_INT);
        $res->bindParam(':priority', $data['response_level'], PDO::PARAM_INT);
        $res->bindParam(':net_domain', $data['net_domain'], PDO::PARAM_INT);
        $res->bindParam(':building', $data['building'], PDO::PARAM_INT);
        $res->bindParam(':unit', $data['unit'], PDO::PARAM_INT);
        $res->bindParam(':loc_id', $data['cod'], PDO::PARAM_INT);
        $res->execute();
        $data['success'] = true; 
        $data['message'] = trans('MSG_SUCCESS_EDIT');

        $_SESSION['flash'] = message('success', '', $data['message'], ''); //. $exception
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


    
    /* Confere na tabela de ocorrências se a área está associada */
    $sql = "SELECT numero FROM ocorrencias WHERE `local` = :department";    
    $res = $conn->prepare($sql);
    $res->bindParam(':department', $data['cod'], PDO::PARAM_INT);
    $res->execute();
    if ($res->rowCount()) {
        $data = [];
        $data['success'] = false; 
        $data['message'] = trans('MSG_CANT_DEL');
        $_SESSION['flash'] = message('danger', '', $data['message'] . $exception, '');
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

    /* Sem restrições para excluir o departamento */
    $sql = "DELETE FROM localizacao WHERE loc_id = :loc_id";

    try {
        $res = $conn->prepare($sql);
        $res->bindParam(':loc_id', $data['cod'], PDO::PARAM_INT);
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