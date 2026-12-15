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

$data['channel_name'] = treatArrayKeyValue($post, 'channel_name');
$data['is_default'] = (isset($post['is_default']) ? ($post['is_default'] == "yes" ? 1 : 0) : 0);
$data['only_set_by_system'] = (isset($post['only_set_by_system']) ? ($post['only_set_by_system'] == "yes" ? 1 : 0) : 0);


/* Validações */

if ($data['action'] == "new" || $data['action'] == "edit") {

    if (empty($data['channel_name'])) {
        $data = [];
        $data['success'] = false; 
        $data['field_id'] = "channel_name";
        $data['message'] = message('warning', 'Ooops!', trans('MSG_EMPTY_DATA'),'');
        echo json_encode($data);
        return false;
    }
}


if ($data['is_default'] == 0) {
    
    $terms = ($data['cod'] ? " AND id <> :id " : '');
    
    /* Confere se existe algum canal marcado como padrão - deve existir um */
    $sql = "SELECT id FROM channels WHERE is_default = 1 {$terms} ";
    
    $res = $conn->prepare($sql);
    if ($data['cod']) {
        $res->bindValue(':id', $data['cod']);
    }
    $res->execute();
    if (!$res->rowCount()) {
        /* Se não existe nenhum canal padrão, então esse será a padrão */
        $data['is_default'] = 1;
        $exception .= "<hr>" . trans('MSG_ONE_MUST_BE_DEFAULT');
    }
}

if ($data['action'] == 'new') {

    /* verifica se um registro com esse nome já existe */
    $sql = "SELECT id FROM channels WHERE name = :channel_name ";
    $res = $conn->prepare($sql);
    $res->bindParam(':channel_name', $data['channel_name'], \PDO::PARAM_STR);
    $res->execute();
    if ($res->rowCount()) {
        $data = [];
        $data['success'] = false; 
        $data['field_id'] = "channel_name";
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
        $sqlUpdDefault = "UPDATE channels SET is_default = 0 ";
        try {
            $res = $conn->exec($sqlUpdDefault);
        } catch (\Exception $e) {
            logDatabaseError($e, __METHOD__);
        }
    }
    

    $sql = "INSERT INTO channels 
        (
            name,
            is_default, 
            only_set_by_system
        ) 
        VALUES 
        (
            :channel_name,
            :is_default, 
            :only_set_by_system
        )";

    try {
        $res = $conn->prepare($sql);
        $res->bindValue(':channel_name', $data['channel_name'], \PDO::PARAM_STR);
        $res->bindValue(':is_default', $data['is_default'], \PDO::PARAM_INT);
        $res->bindValue(':only_set_by_system', $data['only_set_by_system'], \PDO::PARAM_INT);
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


    $sql = "SELECT id FROM `channels` WHERE name = :channel_name AND id <> :id ";
    $res = $conn->prepare($sql);
    $res->bindValue(':channel_name', $data['channel_name'], \PDO::PARAM_STR);
    $res->bindValue(':id', $data['cod'], \PDO::PARAM_INT);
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
        $sqlUpdDefault = "UPDATE channels SET is_default = 0 ";
        try {
            $res = $conn->prepare($sqlUpdDefault);
            $res->execute();
        } catch (\Exception $e) {
            logDatabaseError($e, __METHOD__);
        }
    }
    
    $sql = "UPDATE channels SET 
                `name` = :channel_name,
                is_default = :is_default, 
                only_set_by_system = :only_set_by_system
            WHERE id = :id";
    try {
        $res = $conn->prepare($sql);
        $res->bindParam(':channel_name', $data['channel_name'], \PDO::PARAM_STR);
        $res->bindParam(':is_default', $data['is_default'], \PDO::PARAM_INT);
        $res->bindParam(':only_set_by_system', $data['only_set_by_system'], \PDO::PARAM_INT);
        $res->bindParam(':id', $data['cod'], \PDO::PARAM_INT);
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

    $sqlFindPrevention = "SELECT * FROM ocorrencias WHERE oco_channel = :channel_id";
    $resFindPrevention = $conn->prepare($sqlFindPrevention);
    $resFindPrevention->bindValue(':channel_id', $data['cod'], \PDO::PARAM_INT);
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

    $key_name = 'API_TICKET_BY_MAIL_CHANNEL';
    $sqlFindPrevention = "SELECT id FROM config_keys WHERE key_name = :key_name AND key_value = :channel_id";
    $resFindPrevention = $conn->prepare($sqlFindPrevention);
    $resFindPrevention->bindParam(':key_name', $key_name, \PDO::PARAM_STR);
    $resFindPrevention->bindParam(':channel_id', $data['cod'], \PDO::PARAM_INT);
    $resFindPrevention->execute();
    $foundPrevention = $resFindPrevention->rowCount();

    if ($foundPrevention) {
        $data['success'] = false; 
        $data['message'] = trans('MSG_CANT_DEL');
        $_SESSION['flash'] = message('danger', '', $data['message'], '');
        echo json_encode($data);
        return false;
    }


    $sql = "SELECT * FROM channels WHERE is_default = 1 AND id = :id";
    $res = $conn->prepare($sql);
    $res->bindParam(':id', $data['cod'], \PDO::PARAM_INT);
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


    $sql = "DELETE FROM channels WHERE id = :id";

    try {
        $res = $conn->prepare($sql);
        $res->bindParam(':id', $data['cod'], \PDO::PARAM_INT);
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