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

$data['level_name'] = treatArrayKeyValue($post, 'level_name');
$data['level'] = treatArrayKeyValue($post, 'level', 'int');
$data['priority_color'] = treatArrayKeyValue($post, 'priority_color');
$data['priority_font_color'] = treatArrayKeyValue($post, 'priority_font_color');
$data['is_default'] = (isset($post['is_default']) ? ($post['is_default'] == "yes" ? 1 : 0) : 0);



/* Validações */
if ($data['action'] == "new" || $data['action'] == "edit") {

    if (empty($data['level_name'])) {
        $data['success'] = false; 
        $data['field_id'] = 'level_name';
    } elseif (empty($data['level'])) {
        $data['success'] = false; 
        $data['field_id'] = 'level';
    } elseif (empty($data['priority_color'])) {
        $data['success'] = false; 
        $data['field_id'] = 'priority_color';
    } elseif (empty($data['priority_font_color'])) {
        $data['success'] = false; 
        $data['field_id'] = 'priority_font_color';
    }

    if ($data['success'] == false ) {
        $fieldId = $data['field_id'];
        $data = [];
        $data['success'] = false;
        $data['field_id'] = $fieldId;
        $data['message'] = message('warning', 'Ooops!', trans('MSG_EMPTY_DATA'),'');
        echo json_encode($data);
        return false;
    }

    if ($data['is_default'] == 0) {

        $terms = ($data['cod'] ? " AND pr_cod <> :cod" : '');
        /* Confere se existe alguma prioridade marcada como padrão */
        $sql = "SELECT pr_cod FROM prior_atend WHERE pr_default = 1 {$terms} ";
        $res = $conn->prepare($sql);
        if (isset($data['cod'])) {
            $res->bindParam(':cod', $data['cod'], \PDO::PARAM_INT);
        }
        $res->execute();
        if (!$res->rowCount()) {
            /* Se não existe nenhuma prioridade padrão, então essa será a padrão */
            $data['is_default'] = 1;
            $exception .= "<hr>" . trans('MSG_ONE_MUST_BE_DEFAULT');
        }
    }
}


if ($data['action'] == 'new') {


    $sql = "SELECT * FROM prior_atend WHERE pr_desc = :level_name";
    $res = $conn->prepare($sql);
    $res->bindParam(':level_name', $data['level_name'], \PDO::PARAM_STR);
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

    if ($data['is_default']) {
        $sqlUpdDefault = "UPDATE prior_atend SET pr_default = 0 ";
        try {
            $res = $conn->prepare($sqlUpdDefault);
            $res->execute();
        } catch (\Exception $e) {
            logDatabaseError($e, __METHOD__);
        }
    }
    

    $sql = "INSERT INTO prior_atend 
                (
                    pr_nivel, pr_default, pr_desc, pr_color, pr_font_color
                ) 
                VALUES 
                (
                    :level, :is_default, :level_name, :priority_color, :priority_font_color
                )";

    try {
        $res = $conn->prepare($sql);
        $res->bindParam(':level', $data['level'], \PDO::PARAM_INT);
        $res->bindParam(':is_default', $data['is_default'], \PDO::PARAM_INT);
        $res->bindParam(':level_name', $data['level_name'], \PDO::PARAM_STR);
        $res->bindParam(':priority_color', $data['priority_color'], \PDO::PARAM_STR);
        $res->bindParam(':priority_font_color', $data['priority_font_color'], \PDO::PARAM_STR);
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
        $_SESSION['flash'] = message('danger', '', $data['message'], ''); 
        echo json_encode($data);
        return false;
    }

} elseif ($data['action'] == 'edit') {

    $sql = "SELECT pr_cod FROM prior_atend WHERE pr_desc = :level_name AND pr_cod <> :cod";
    $res = $conn->prepare($sql);
    $res->bindParam(':level_name', $data['level_name'], \PDO::PARAM_STR);
    $res->bindParam(':cod', $data['cod'], \PDO::PARAM_INT);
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

    if ($data['is_default']) {
        $sqlUpdDefault = "UPDATE prior_atend SET pr_default = 0 ";
        try {
            $res = $conn->prepare($sqlUpdDefault);
            $res->execute();
        } catch (\Exception $e) {
            logDatabaseError($e, __METHOD__);
        }
    }
    


    $sql = "UPDATE prior_atend SET 
                pr_nivel = :level, 
                pr_default = :is_default, 
                pr_desc = :level_name, 
                pr_color = :priority_color, 
                pr_font_color = :priority_font_color
            WHERE pr_cod = :cod";

    try {
        $res = $conn->prepare($sql);
        $res->bindParam(':level', $data['level'], \PDO::PARAM_INT);
        $res->bindParam(':is_default', $data['is_default'], \PDO::PARAM_INT);
        $res->bindParam(':level_name', $data['level_name'], \PDO::PARAM_STR);
        $res->bindParam(':priority_color', $data['priority_color'], \PDO::PARAM_STR);
        $res->bindParam(':priority_font_color', $data['priority_font_color'], \PDO::PARAM_STR);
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
        $data['message'] = trans('MSG_ERR_DATA_UPDATE');
        $_SESSION['flash'] = message('danger', '', $data['message'], ''); 
        echo json_encode($data);
        return false;
    }

} elseif ($data['action'] == 'delete') {


    $sql = "SELECT * FROM ocorrencias WHERE oco_prior = :cod";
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

    $sql = "SELECT * FROM prior_atend WHERE pr_default = 1 AND pr_cod = :cod";
    $res = $conn->prepare($sql);
    $res->bindParam(':cod', $data['cod'], \PDO::PARAM_INT);
    $res->execute();
    if ($res->rowCount()) {
        $data = [];
        $data['success'] = false; 
        $data['message'] = trans('MSG_CANT_DEL_DEFAULT');
        $_SESSION['flash'] = message('danger', '', $data['message'], '');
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

    $sql = "DELETE FROM prior_atend WHERE pr_cod = :cod";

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
        $_SESSION['flash'] = message('danger', '', $data['message'], '');
        echo json_encode($data);
        return false;
    }
    
}

echo json_encode($data);