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

$data['database'] = DB_CCUSTO;
$data['table'] = TB_CCUSTO;
$data['table_id'] = CCUSTO_ID;
$data['table_cost_number'] = CCUSTO_COD;
$data['table_cost_description'] = CCUSTO_DESC;

$data['costcenter_name'] = (isset($post['costcenter_name']) ? noHtml($post['costcenter_name']) : "");
$data['costcenter_number'] = (isset($post['costcenter_number']) ? noHtml($post['costcenter_number']) : "");
$data['client'] = (isset($post['client']) ? (int)$post['client'] : null);


/* Validações */
if ($data['action'] == "new" || $data['action'] == "edit") {

    if (empty($data['costcenter_name'])) {
        $data['success'] = false; 
        $data['field_id'] = "costcenter_name";
    } elseif (empty($data['costcenter_number'])) {
        $data['success'] = false; 
        $data['field_id'] = "costcenter_number";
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
}

if ($data['action'] == 'new') {

    $terms = (!empty($data['client']) ? " client = :client " :  " client IS NULL ");

    /* verifica se um registro com esse nome ou código já existe */
    $sql = "SELECT * FROM `" . $data['database'] . "`." . $data['table'] . " WHERE (" . $data['table_cost_description'] . " = :costcenter_name OR  " . $data['table_cost_number'] . " = :costcenter_number) AND {$terms}";
    $res = $conn->prepare($sql);
    $res->bindValue(':costcenter_name', $data['costcenter_name']);
    $res->bindValue(':costcenter_number', $data['costcenter_number']);
    if (!empty($data['client'])) {
        $res->bindValue(':client', $data['client']);
    }
    $res->execute();
    
    
    if ($res->rowCount()) {
        $data = [];
        $data['success'] = false; 
        $data['field_id'] = "costcenter_name";
        $data['message'] = message('warning', '', trans('MSG_RECORD_NAME_OR_CODE_EXISTS'), '');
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

    $sql = "INSERT INTO `" . $data['database'] . "`." . $data['table'] . " 
        (
            " . $data['table_cost_description'] . ", 
            " . $data['table_cost_number'] . ",
            client 
        ) 
        VALUES 
        (
            :costcenter_name, 
            :costcenter_number,
            :client
        )";

    try {
        $res = $conn->prepare($sql);
        $res->bindParam(':costcenter_name', $data['costcenter_name'], \PDO::PARAM_STR);
        $res->bindParam(':costcenter_number', $data['costcenter_number'], \PDO::PARAM_STR);
        
        if (!empty($data['client'])) {
            $res->bindParam(':client', $data['client'], \PDO::PARAM_INT);
        } else {
            $res->bindValue(':client', null, \PDO::PARAM_NULL);
        }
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
        $data['message'] = trans('MSG_ERR_SAVE_RECORD'); //. $exception
        $_SESSION['flash'] = message('danger', '', $data['message'], '');
        echo json_encode($data);
        return false;
    }

} elseif ($data['action'] == 'edit') {

    $terms = (!empty($data['client']) ? " client = :client " :  " client IS NULL ");

    /* verifica se um registro com esse nome já existe para outro código */
    $sql = "SELECT * FROM `" . $data['database'] . "`." . $data['table'] . " WHERE (" . $data['table_cost_description'] . " = :costcenter_name OR  " . $data['table_cost_number'] . " = :costcenter_number) AND " . $data['table_id'] . " <> :cod AND {$terms}";
    $res = $conn->prepare($sql);
    $res->bindParam(':cod', $data['cod'], \PDO::PARAM_INT);
    $res->bindParam(':costcenter_name', $data['costcenter_name'], \PDO::PARAM_STR);
    $res->bindParam(':costcenter_number', $data['costcenter_number'], \PDO::PARAM_STR);
    if (!empty($data['client'])) {
        $res->bindParam(':client', $data['client'], \PDO::PARAM_INT);
    }
    $res->execute();

    if ($res->rowCount()) {
        $data = [];
        $data['success'] = false; 
        $data['field_id'] = "costcenter_name";
        $data['message'] = message('warning', '', trans('MSG_RECORD_NAME_OR_CODE_EXISTS'), '');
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

    $sql = "UPDATE `" . $data['database'] . "`." . $data['table'] . " SET 
				" . $data['table_cost_description'] . " =  :costcenter_name,
                " . $data['table_cost_number'] . " = :costcenter_number,
                client = :client
            WHERE " . $data['table_id'] . " = :cod";
    try {
        $res = $conn->prepare($sql);
        $res->bindParam(':cod', $data['cod'], \PDO::PARAM_INT);
        $res->bindParam(':costcenter_name', $data['costcenter_name'], \PDO::PARAM_STR);
        $res->bindParam(':costcenter_number', $data['costcenter_number'], \PDO::PARAM_STR);
        
        if (!empty($data['client'])) {
            $res->bindParam(':client', $data['client'], \PDO::PARAM_INT);
        } else {
            $res->bindValue(':client', null, \PDO::PARAM_NULL);
        }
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
        $data['message'] = trans('MSG_ERR_DATA_UPDATE'); // . $exception
        $_SESSION['flash'] = message('danger', '', $data['message'], '');
        echo json_encode($data);
        return false;
    }

} elseif ($data['action'] == 'delete') {

    $sqlFindPrevention = "SELECT C.*, E.* FROM equipamentos E, `" . $data['database'] . "`." . $data['table'] . " C WHERE E.comp_ccusto = C." . $data['table_cost_number'] . " and C." . $data['table_cost_number'] . " = :costcenter_number";

    $resFindPrevention = $conn->prepare($sqlFindPrevention);
    $resFindPrevention->bindParam(':costcenter_number', $data['cod'], \PDO::PARAM_INT);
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
    
        $_SESSION['flash'] = $data['message'];
        echo json_encode($data);
        return false;
    }

    $sql = "DELETE FROM `" . $data['database'] . "`." . $data['table'] . " WHERE " . $data['table_id'] . " = :cod";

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