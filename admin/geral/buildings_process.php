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

$data['building_name'] = (isset($post['building_name']) ? noHtml($post['building_name']) : "");
$data['unit'] = (isset($post['unit']) && !empty($post['unit']) ? (int)$post['unit'] : null);


/* Validações */
if ($data['action'] == "new" || $data['action'] == "edit") {

    if (empty($data['building_name'])) {
        $data['success'] = false; 
        $data['field_id'] = "building_name";
    }

    if ($data['success'] == false) {
        $data = [];
        $data['success'] = false; 
        $data['message'] = message('warning', 'Ooops!', trans('MSG_EMPTY_DATA'),'');
        echo json_encode($data);
        return false;
    }
}

if ($data['action'] == 'new') {

    $terms = (!empty($data['unit']) ? " pred_unit = :unit " :  " pred_unit IS NULL ");

    /* verifica se um registro com esse nome já existe para a unidade informada */
    $sql = "SELECT pred_cod FROM predios WHERE pred_desc = :building_name AND {$terms} ";
    $res = $conn->prepare($sql);
    $res->bindParam(':building_name', $data['building_name'], PDO::PARAM_STR);
    if (!empty($data['unit'])) {
        $res->bindParam(':unit', $data['unit'], PDO::PARAM_INT);
    }
    $res->execute();
    if ($res->rowCount()) {
        $data = [];
        $data['success'] = false; 
        $data['field_id'] = "building_name";
        $data['message'] = message('warning', '', trans('MSG_RECORD_EXISTS_SAME_UNIT'), '');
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

    $sql = "INSERT INTO predios 
        (
            pred_desc, pred_unit
        ) 
        VALUES 
        (
            :building_name, :unit
        )";

    try {
        $stmt = $conn->prepare($sql);
        $stmt->bindParam(':building_name', $data['building_name'], PDO::PARAM_STR);
        if (!empty($data['unit'])) {
            $stmt->bindParam(':unit', $data['unit'], PDO::PARAM_INT);
        } else {
            $stmt->bindParam(':unit', $data['unit'], PDO::PARAM_NULL);
        }
        $stmt->execute();
        $data['success'] = true; 
        $data['message'] = trans('MSG_SUCCESS_INSERT');
        $_SESSION['flash'] = message('success', '', $data['message'], '');
        echo json_encode($data);
        return false;
    } catch (\Exception $e) {
        logDatabaseError($e, __METHOD__);
        $data = [];
        $data['success'] = false; 
        $data['message'] = trans('MSG_ERR_SAVE_RECORD'); /* . $exception */
        $_SESSION['flash'] = message('danger', '', $data['message'], '');
        echo json_encode($data);
        return false;
    }

} elseif ($data['action'] == 'edit') {

    $terms = (!empty($data['unit']) ? " pred_unit = :unit " :  " pred_unit IS NULL ");

    /* verifica se um registro com esse nome e unidade já existe para outro código */
    $sql = "SELECT pred_cod FROM predios WHERE pred_desc = :building_name AND pred_cod <> :cod AND {$terms}";
    $res = $conn->prepare($sql);
    $res->bindParam(':building_name', $data['building_name'], PDO::PARAM_STR);
    $res->bindParam(':cod', $data['cod'], PDO::PARAM_INT);
    if (!empty($data['unit'])) {
        $res->bindParam(':unit', $data['unit'], PDO::PARAM_INT);
    }
    $res->execute();
    
    if ($res->rowCount()) {
        $data = [];
        $data['success'] = false; 
        $data['field_id'] = "building_name";
        $data['message'] = message('warning', '', trans('MSG_RECORD_EXISTS_SAME_UNIT'), '');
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

    $sql = "UPDATE predios SET 
				pred_desc = :building_name,
                pred_unit = :unit 
            WHERE pred_cod = :cod";

    try {
        $res = $conn->prepare($sql);
        $res->bindParam(':building_name', $data['building_name'], PDO::PARAM_STR);
        if (!empty($data['unit'])) {
            $res->bindParam(':unit', $data['unit'], PDO::PARAM_INT);
        } else {
            $res->bindParam(':unit', $data['unit'], PDO::PARAM_NULL);
        }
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
        $data['message'] = trans('MSG_ERR_DATA_UPDATE') . $exception;
        $_SESSION['flash'] = message('danger', '', $data['message'], '');
        echo json_encode($data);
        return false;
    }

} elseif ($data['action'] == 'delete') {


    $sqlFindPrevention = "SELECT loc_id FROM localizacao WHERE loc_predio = :predio";
    $resFindPrevention = $conn->prepare($sqlFindPrevention);
    $resFindPrevention->bindParam(':predio', $data['cod'], PDO::PARAM_INT);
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

    if (!csrf_verify($post)) {
        
        $data = [];
        $data['success'] = false; 
        $data['message'] = message('warning', 'Ooops!', trans('FORM_ALREADY_SENT'),'');
    
        echo json_encode($data);
        return false;
    }

    $sql = "DELETE FROM predios WHERE pred_cod = :cod";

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
        $_SESSION['flash'] = message('danger', '', $data['message'], ''); /*  . $exception */
        echo json_encode($data);
        return false;
    }
    
}

echo json_encode($data);