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

$data['tag_name'] = treatArrayKeyValue($post, 'tag_name');

$data['old_tag'] = (!empty($data['cod']) ? getTagsList($conn, $data['cod'])['tag_name'] : "");


/* Validações */
if ($data['action'] == "new" || $data['action'] == "edit") {

    if (empty($data['tag_name'])) {
        $data = [];
        $data['success'] = false; 
        $data['field_id'] = 'tag_name';
        $data['message'] = message('warning', 'Ooops!', trans('MSG_EMPTY_DATA'),'');
        echo json_encode($data);
        return false;
    }

    if (strlen(trim((string)$data['tag_name'])) < 4) {
        $data = [];
        $data['success'] = false; 
        $data['field_id'] = 'tag_name';
        $data['message'] = message('warning', 'Ooops!', trans('ERROR_MIN_SIZE_OF_TAGNAME'),'');
        echo json_encode($data);
        return false;
    }
}


if ($data['action'] == 'new') {


    $sql = "SELECT tag_name FROM input_tags WHERE trim(tag_name) = trim(:tag_name) ";
    $res = $conn->prepare($sql);
    $res->bindParam(':tag_name', $data['tag_name'], \PDO::PARAM_STR);
    $res->execute();
    if ($res->rowCount()) {
        $data['success'] = false; 
        $data['success'] = false; 
        $data['field_id'] = "tag_name";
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

    $sql = "INSERT INTO input_tags (tag_name) VALUES 
                (trim(:tag_name))";

    try {
        $res = $conn->prepare($sql);
        $res->bindParam(':tag_name', $data['tag_name'], \PDO::PARAM_STR);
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

    $oldTag = trim($data['old_tag']);
    $newTag = trim($data['tag_name']);

    $sql = "SELECT tag_name FROM input_tags WHERE trim(tag_name) = :tag_name AND id <> :cod ";
    
    $res = $conn->prepare($sql);
    $res->bindParam(':tag_name', $newTag, \PDO::PARAM_STR);
    $res->bindParam(':cod', $data['cod'], \PDO::PARAM_INT);
    $res->execute();
    
    if ($res->rowCount()) {
        $data = [];
        $data['success'] = false; 
        $data['field_id'] = "tag_name";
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

    $sql = "UPDATE input_tags SET 
                tag_name = :tag_name
            WHERE id = :data_id";

    try {
        $res = $conn->prepare($sql);
        $res->bindParam(':tag_name', $newTag, \PDO::PARAM_STR);
        $res->bindParam(':data_id', $data['cod'], \PDO::PARAM_INT);
        $res->execute();
        
        $data['success'] = true; 
        $data['message'] = trans('MSG_SUCCESS_EDIT');
        
        
        /* ATualizar as ocorrências que possuem a tag editada */
        $sqlUpdate = "UPDATE ocorrencias 
                        SET oco_tag = REPLACE(oco_tag, :oldTag, :newTag) 
                        WHERE MATCH(oco_tag) AGAINST(:oldTag IN BOOLEAN MODE)";

        try {
            $res = $conn->prepare($sqlUpdate);
            $res->bindParam(':oldTag', $oldTag, \PDO::PARAM_STR);
            $res->bindParam(':newTag', $newTag, \PDO::PARAM_STR);
            $res->execute();
        }
        catch (\Exception $e) {
            logDatabaseError($e, __METHOD__);
        }
        
        $_SESSION['flash'] = message('success', '', $data['message'], ''); // . $exception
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

    $tag = $data['old_tag'];
    $sql = "SELECT * FROM ocorrencias WHERE MATCH(oco_tag) AGAINST(:tag IN BOOLEAN MODE)  ";
    $res = $conn->prepare($sql);
    $res->bindParam(':tag', $tag, \PDO::PARAM_STR);
    $res->execute();
    
    if ($res->rowCount()) {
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


    $sql = "DELETE FROM input_tags WHERE id = :cod";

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