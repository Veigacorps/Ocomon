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
if ($_SESSION['s_nivel'] != 1) {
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

$data['sigla'] = treatArrayKeyValue($post, 'sigla');
$data['subject'] = treatArrayKeyValue($post, 'subject');
$data['body_content'] = (isset($post['body_content']) ? $post['body_content'] : "");



/* Validações */
if ($data['action'] == "new" || $data['action'] == "edit") {

    if (empty($data['sigla']) || empty($data['subject']) || empty($data['body_content'])) {
        
        $fieldId = (empty($data['sigla']) ? 'sigla' : (empty($data['subject']) ? 'subject' : 'body_content'));
        $data = [];
        $data['success'] = false; 
        $data['field_id'] = $fieldId;
        $data['message'] = message('warning', 'Ooops!', trans('MSG_EMPTY_DATA'),'');
        echo json_encode($data);
        return false;
    }
}


if ($data['action'] == 'new') {

    $sql = "SELECT * FROM mail_templates WHERE tpl_sigla = :sigla";

    try {
        $res = $conn->prepare($sql);
        $res->bindParam(':sigla', $data['sigla'], \PDO::PARAM_STR);
        $res->execute();
        if ($res->rowCount() > 0) {
            $data = [];
            $data['success'] = false; 
            $data['field_id'] = "sigla";
            $data['message'] = message('warning', '', trans('MSG_RECORD_EXISTS'), '');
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

    

    if (!csrf_verify($post)) {
        $data = [];
        $data['success'] = false; 
        $data['message'] = message('warning', 'Ooops!', trans('FORM_ALREADY_SENT'),'');
    
        echo json_encode($data);
        return false;
    }

    $sql = "INSERT INTO mail_templates (tpl_sigla, tpl_subject, tpl_msg_html) values 
                (:sigla, :subject, 
                :body_content)";

    try {
        $res = $conn->prepare($sql);
        $res->bindParam(':sigla', $data['sigla'], \PDO::PARAM_STR);
        $res->bindParam(':subject', $data['subject'], \PDO::PARAM_STR);
        $res->bindParam(':body_content', $data['body_content'], \PDO::PARAM_STR);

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

    $sql = "SELECT * FROM mail_templates WHERE tpl_sigla = :sigla AND tpl_cod <> :cod";

    try {
        $res = $conn->prepare($sql);
        $res->bindParam(':sigla', $data['sigla'], \PDO::PARAM_STR);
        $res->bindParam(':cod', $data['cod'], \PDO::PARAM_INT);
        $res->execute();
        if ($res->rowCount() > 0) {
            $data = [];
            $data['success'] = false; 
            $data['field_id'] = "sigla";
            $data['message'] = message('warning', '', trans('MSG_RECORD_EXISTS'), '');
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


    if (!csrf_verify($post)) {
        $data = [];
        $data['success'] = false; 
        $data['message'] = message('warning', 'Ooops!', trans('FORM_ALREADY_SENT'),'');
    
        echo json_encode($data);
        return false;
    }

    $sql = "UPDATE mail_templates SET 
                tpl_sigla = :sigla, tpl_subject = :subject,
                tpl_msg_html = :body_content, tpl_msg_text = null
            WHERE tpl_cod = :cod ";

    try {
        
        $res = $conn->prepare($sql);
        $res->bindParam(':sigla', $data['sigla'], \PDO::PARAM_STR);
        $res->bindParam(':subject', $data['subject'], \PDO::PARAM_STR);
        $res->bindParam(':body_content', $data['body_content'], \PDO::PARAM_STR);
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
        $data["message"] = message('danger', '', trans('MSG_ERR_DATA_UPDATE'), ''); // . $exception
        echo json_encode($data);
        return false;
    }

} elseif ($data['action'] == 'delete') {
    
    if (!csrf_verify($post)) {
        $data = [];
        $data['success'] = false; 
        $data['message'] = message('warning', 'Ooops!', trans('FORM_ALREADY_SENT'),'');
    
        $_SESSION['flash'] = $data['message'];
        echo json_encode($data);
        return false;
    }

    $sql = "DELETE FROM mail_templates WHERE tpl_cod = :cod";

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