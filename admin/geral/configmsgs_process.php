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
$data['cod'] = treatArrayKeyValue($post, 'cod', 'int');
$data['action'] = treatArrayKeyValue($post, 'action');

$allowedActions = ["edit"];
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


$data['msg_from'] = treatArrayKeyValue($post, 'msg_from');
$data['reply_to'] = treatArrayKeyValue($post, 'reply_to');
$data['subject'] = treatArrayKeyValue($post, 'subject');
$data['body_content'] = (isset($post['body_content']) && !empty(getPlainText($post['body_content'])) ? sanitizeSafeHtml($post['body_content']) : "");
$data['alternative_content'] = treatArrayKeyValue($post, 'alternative_content');


/* Validações */
if ($data['action'] == "edit") {

    if (empty($data['msg_from']) || empty($data['subject']) || empty($data['body_content']) || empty($data['alternative_content'])) {
        $data = [];
        $data['success'] = false; 

        if (empty($data['msg_from'])) {
            $data['field_id'] = 'msg_from';
        } elseif (empty($data['reply_to'])) {
            $data['field_id'] = 'reply_to';
        } elseif (empty($data['subject'])) {
            $data['field_id'] = 'subject';
        } elseif (empty($data['body_content'])) {
            $data['field_id'] = 'body_content';
        } elseif (empty($data['alternative_content'])) {
            $data['field_id'] = 'alternative_content';
        }

        $data['message'] = message('warning', 'Ooops!', trans('MSG_EMPTY_DATA'),'');
        echo json_encode($data);
        return false;
    }

    if (!valida('E-mail', $data['reply_to'], 'MAIL', 1, $screenNotification)) {
        $data = [];
        $data['success'] = false; 
        $data['field_id'] = "reply_to";
        $data['message'] = message('warning', 'Ooops!', $screenNotification,'');
        echo json_encode($data);
        return false;
    }
    
}


if ($data['action'] == 'edit') {

    if (!csrf_verify($post)) {
        $data = [];
        $data['success'] = false; 
        $data['message'] = message('warning', 'Ooops!', trans('FORM_ALREADY_SENT'),'');
    
        echo json_encode($data);
        return false;
    }

    $sql = "UPDATE msgconfig SET 
                msg_fromname = :msg_from, msg_replyto = :reply_to, 
                msg_subject = :subject, msg_body = :body_content, 
                msg_altbody = :alternative_content WHERE msg_cod = :cod";

    try {
        $res = $conn->prepare($sql);
        $res->bindParam(':msg_from', $data['msg_from'], \PDO::PARAM_STR);
        $res->bindParam(':reply_to', $data['reply_to'], \PDO::PARAM_STR);
        $res->bindParam(':subject', $data['subject'], \PDO::PARAM_STR);
        $res->bindParam(':body_content', $data['body_content'], \PDO::PARAM_STR);
        $res->bindParam(':alternative_content', $data['alternative_content'], \PDO::PARAM_STR);
        $res->bindParam(':cod', $data['cod'], \PDO::PARAM_STR);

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
        $data['message'] = trans('MSG_ERR_DATA_UPDATE'); // . ': ' . $e->getMessage()
        $_SESSION['flash'] = message('danger', '', $data['message'], '');
        echo json_encode($data);
        return false;
    }

} 

echo json_encode($data);