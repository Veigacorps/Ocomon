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


$erro = false;
$screenNotification = "";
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
$data['csrf_session_key'] = (isset($post['csrf_session_key']) ? noHtml($post['csrf_session_key']) : "");

$data['table'] = (isset($post['table']) ? noHtml($post['table']) : "");
$allowedTables = ["prob_tipo_1", "prob_tipo_2", "prob_tipo_3", "prob_tipo_4", "prob_tipo_5", "prob_tipo_6"];
if (empty($data['table']) || !in_array($data['table'], $allowedTables)) {
    $data = [];
    $data['success'] = false; 
    $data['message'] = trans('SOME_ERROR_DONT_PROCEED');
    echo json_encode($data);
    return false;
}

$data['collumnID'] = (isset($post['collumnID']) ? noHtml($post['collumnID']) : "");
$allowedColumnIDs = ["probt1_cod", "probt2_cod", "probt3_cod", "probt4_cod", "probt5_cod", "probt6_cod"];
if (empty($data['collumnID']) || !in_array($data['collumnID'], $allowedColumnIDs)) {
    $data = [];
    $data['success'] = false; 
    $data['message'] = trans('SOME_ERROR_DONT_PROCEED');
    echo json_encode($data);
    return false;
}

$data['collumnName'] = (isset($post['collumnName']) ? noHtml($post['collumnName']) : "");
$allowedColumnNames = ["probt1_desc", "probt2_desc", "probt3_desc", "probt4_desc", "probt5_desc", "probt6_desc"];
if (empty($data['collumnName']) || !in_array($data['collumnName'], $allowedColumnNames)) {
    $data = [];
    $data['success'] = false; 
    $data['message'] = trans('SOME_ERROR_DONT_PROCEED');
    echo json_encode($data);
    return false;
}

$data['categoria'] = (isset($post['categoria']) ? noHtml($post['categoria']) : "");

/* Validações */
if ($data['action'] == "new" || $data['action'] == "edit") {

    if (empty($data['categoria'])) {
        $data['success'] = false; 
        $data['field_id'] = "categoria";
        $data['message'] = message('warning', 'Ooops!', trans('MSG_EMPTY_DATA'),'');
        echo json_encode($data);
        return false;
    }
}

if ($data['action'] == 'new') {

    $sql = "SELECT {$data['collumnID']} FROM {$data['table']} WHERE {$data['collumnName']} = :categoria";
    try {
        $res = $conn->prepare($sql);
        $res->bindParam(':categoria', $data['categoria'], PDO::PARAM_STR);
        $res->execute();
        $found = $res->rowCount();

        if ($found) {
            $data = [];
            $data['success'] = false; 
            $data['field_id'] = "categoria";
            $data['message'] = message('warning', 'Ooops!', trans('MSG_RECORD_EXISTS'),'');
            echo json_encode($data);
            return false;
        }
    } catch (\Exception $e) {
        logDatabaseError($e, __METHOD__);
        $data = [];
        $data['success'] = false; 
        $data['message'] = trans('MSG_ERR_SAVE_RECORD');
        $_SESSION['flash'] = message('danger', '', $data['message'], '');
        echo json_encode($data);
        return false;
    }


    if (!csrf_verify($post, $data['csrf_session_key'])) {
        $data['success'] = false; 
        $data['message'] = message('warning', 'Ooops!', trans('FORM_ALREADY_SENT'),'');
    
        echo json_encode($data);
        return false;
    }

    $sql = "INSERT INTO {$data['table']} 
        (
            {$data['collumnName']}
        ) 
        VALUES 
        (
            :categoria
        )";

    try {
        $res = $conn->prepare($sql);
        $res->bindParam(':categoria', $data['categoria'], PDO::PARAM_STR);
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

    $sql = "SELECT {$data['collumnID']} FROM {$data['table']} WHERE {$data['collumnName']} = :categoria AND {$data['collumnID']} <> :cod";
    try {
        $res = $conn->prepare($sql);
        $res->bindParam(':categoria', $data['categoria'], PDO::PARAM_STR);
        $res->bindParam(':cod', $data['cod'], PDO::PARAM_INT);
        $res->execute();
        $found = $res->rowCount();

        if ($found) {
            $data = [];
            $data['success'] = false; 
            $data['field_id'] = "categoria";
            $data['message'] = message('warning', 'Ooops!', trans('MSG_RECORD_EXISTS'),'');
            echo json_encode($data);
            return false;
        }

    } catch (\Exception $e) {
        logDatabaseError($e, __METHOD__);
        $data = [];
        $data['success'] = false; 
        $data['message'] = trans('MSG_ERR_DATA_UPDATE');
        $_SESSION['flash'] = message('danger', '', $data['message'], '');
        echo json_encode($data);
        return false;
    }



    if (!csrf_verify($post, $data['csrf_session_key'])) {
        $data['success'] = false; 
        $data['message'] = message('warning', 'Ooops!', trans('FORM_ALREADY_SENT'),'');
        
        echo json_encode($data);
        return false;
    }

    $sql = "UPDATE {$data['table']} SET 
				{$data['collumnName']} = :categoria 
            WHERE {$data['collumnID']} = :cod";

    try {
        $res = $conn->prepare($sql);
        $res->bindParam(':categoria', $data['categoria'], PDO::PARAM_STR);
        $res->bindParam(':cod', $data['cod'], PDO::PARAM_INT);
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

    $sqlFindPrevention = "SELECT prob_id FROM problemas WHERE {$data['table']} = :cod AND {$data['table']} IS NOT NULL";
    $resFindPrevention = $conn->prepare($sqlFindPrevention);
    $resFindPrevention->bindParam(':cod', $data['cod'], PDO::PARAM_INT);
    $resFindPrevention->execute();
    $foundPrevention = $resFindPrevention->rowCount();

    if ($foundPrevention) {
        $data['success'] = false; 
        $data['message'] = trans('MSG_CANT_DEL');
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

    $sql = "DELETE FROM {$data['table']} WHERE {$data['collumnID']} = :cod";

    try {
        $res = $conn->prepare($sql);
        $res->bindParam(':cod', $data['cod'], PDO::PARAM_INT);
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