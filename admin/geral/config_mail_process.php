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


$config = getMailConfig($conn);



$erro = false;
$screenNotification = "";
$exception = "";
$data = [];
$data['success'] = true;
$data['message'] = "";
$data['action'] = treatArrayKeyValue($post, 'action');

$allowedActions = ["edit"];
if (empty($data['action']) || !in_array($data['action'], $allowedActions)) {
    $data = [];
    $data['success'] = false; 
    $data['message'] = trans('SOME_ERROR_DONT_PROCEED');
    echo json_encode($data);
    return false;
}

$data['field_id'] = "";


$data['mail_send'] = (isset($post['mail_send']) ? ($post['mail_send'] == "yes" ? 1 : 0) : 0);
$data['mail_queue'] = (isset($post['mail_queue']) ? ($post['mail_queue'] == "yes" ? 1 : 0) : 0);
$data['mail_is_smtp'] = (isset($post['mail_is_smtp']) ? ($post['mail_is_smtp'] == "yes" ? 1 : 0) : 0);
$data['mail_host'] = treatArrayKeyValue($post, 'mail_host');
$data['smtp_port'] = treatArrayKeyValue($post, 'smtp_port', 'int');
$data['smtp_secure'] = treatArrayKeyValue($post, 'smtp_secure') ?? "";
$data['need_authentication'] = (isset($post['need_authentication']) ? ($post['need_authentication'] == "yes" ? 1 : 0) : 0);
$data['smtp_user'] = treatArrayKeyValue($post, 'smtp_user');
$data['smtp_pass'] = (isset($post['smtp_pass']) ? $post['smtp_pass'] : "");
$data['address_from'] = treatArrayKeyValue($post, 'address_from');
$data['address_from_name'] = treatArrayKeyValue($post, 'address_from_name');
$data['html_content'] = (isset($post['html_content']) ? ($post['html_content'] == "yes" ? 1 : 0) : 0);




$data['smtp_provider'] = (isset($post['smtp_provider']) && !empty($post['smtp_provider']) ? noHtml($post['smtp_provider']) : 0);
$data['mail_send_auth_type'] = ($data['smtp_provider'] != 0 ? 'oauth' : 'basic');

if ($data['smtp_provider'] != 0) {
    
    $smtp_client_id = getConfigValue($conn, 'SMTP_OAUTH_CLIENT_ID');
    $smtp_client_secret = getConfigValue($conn, 'SMTP_OAUTH_CLIENT_SECRET');
    $smtp_oauth_refresh_token = getConfigValue($conn, 'SMTP_OAUTH_REFRESH_TOKEN');
    
    if (empty($smtp_client_id) || empty($smtp_client_secret) || empty($smtp_oauth_refresh_token)) {
        $data = [];
        $data['success'] = false; 
        $data['field_id'] = "smtp_provider";
        $data['message'] = message('warning', '', trans('MSG_NEED_TOKEN_TO_TEST'), '');
        echo json_encode($data);
        return false;
    }
}

/* Checagem de preenchimento dos campos obrigatórios*/
if ($data['action'] == "edit") {

    if (empty($data['mail_host'])) {
        $data['success'] = false; 
        $data['field_id'] = "mail_host";
    } elseif (empty($data['smtp_port'])) {
        $data['success'] = false; 
        $data['field_id'] = "smtp_port";
    } elseif ($data['need_authentication'] == 1 && empty($data['smtp_user'])) {
        $data['success'] = false; 
        $data['field_id'] = "smtp_user";
    } elseif ($data['need_authentication'] == 1 && empty($data['smtp_pass']) && $data['smtp_provider'] == 0) {
        $data['success'] = false; 
        $data['field_id'] = "smtp_pass";
    } elseif (empty($data['address_from'])) {
        $data['success'] = false; 
        $data['field_id'] = "address_from";
    } elseif (empty($data['address_from_name'])) {
        $data['success'] = false; 
        $data['field_id'] = "address_from_name";
    }

    
    if ($data['success'] == false) {
        $fieldId = $data['field_id'];
        $data = [];
        $data['success'] = false; 
        $data['field_id'] = $fieldId;
        $data['message'] = message('warning', '', trans('MSG_EMPTY_DATA'), '');
        echo json_encode($data);
        return false;
    }

    if (!filter_var($data['mail_host'], FILTER_VALIDATE_DOMAIN)) {
        /* FILTER_VALIDATE_DOMAIN */
        $data = [];
        $data['success'] = false; 
        $data['field_id'] = "mail_host";
        $data['message'] = message('warning', '', trans('WRONG_FORMATTED_URL'), '');
        echo json_encode($data);
        return false;
    }
    
    if (!filter_var($data['smtp_port'], FILTER_VALIDATE_INT)) {
        /* FILTER_VALIDATE_DOMAIN */
        $data = [];
        $data['success'] = false; 
        $data['field_id'] = "smtp_port";
        $data['message'] = message('warning', '', trans('MSG_ERROR_WRONG_FORMATTED'), '');
        echo json_encode($data);
        return false;
    }

    if (!filter_var($data['address_from'], FILTER_VALIDATE_EMAIL)) {
        $data = [];
        $data['success'] = false; 
        $data['field_id'] = "address_from";
        $data['message'] = message('warning', '', trans('WRONG_FORMATTED_URL'), '');
        echo json_encode($data);
        return false;
    }

}


/* Processamento */
if ($data['action'] == "edit") {

    /* Verificação de CSRF */
    if (!csrf_verify($post)) {
        $data = [];
        $data['success'] = false; 
        $data['message'] = message('warning', 'Ooops!', trans('FORM_ALREADY_SENT'),'');
        echo json_encode($data);
        return false;
    }

    $sql = "UPDATE mailconfig SET 
                mail_issmtp = :mail_is_smtp, 
                mail_host = :mail_host, 
                mail_port = :smtp_port, 
                mail_secure = :smtp_secure, 
                mail_isauth = :need_authentication, 
                mail_user = :smtp_user, 
                mail_pass = :smtp_pass, 
                mail_from = :address_from, 
                mail_from_name = :address_from_name, 
                mail_ishtml = :html_content, 
                mail_send = :mail_send,
                mail_queue = :mail_queue
                WHERE mail_cod = 1
                ";
		
    try {
        $res = $conn->prepare($sql);
        $res->bindParam(':mail_is_smtp', $data['mail_is_smtp'], \PDO::PARAM_INT);
        $res->bindParam(':mail_host', $data['mail_host'], \PDO::PARAM_STR);
        $res->bindParam(':smtp_port', $data['smtp_port'], \PDO::PARAM_INT);
        $res->bindParam(':smtp_secure', $data['smtp_secure'], \PDO::PARAM_STR);
        $res->bindParam(':need_authentication', $data['need_authentication'], \PDO::PARAM_INT);
        $res->bindParam(':smtp_user', $data['smtp_user'], \PDO::PARAM_STR);
        $res->bindParam(':smtp_pass', $data['smtp_pass'], \PDO::PARAM_STR);
        $res->bindParam(':address_from', $data['address_from'], \PDO::PARAM_STR);
        $res->bindParam(':address_from_name', $data['address_from_name'], \PDO::PARAM_STR);
        $res->bindParam(':html_content', $data['html_content'], \PDO::PARAM_INT);
        $res->bindParam(':mail_send', $data['mail_send'], \PDO::PARAM_INT);
        $res->bindParam(':mail_queue', $data['mail_queue'], \PDO::PARAM_INT);  
        $res->execute();

        $data['success'] = true; 
        $data['message'] = trans('MSG_SUCCESS_EDIT');

        setConfigValue($conn, 'SMTP_PROVIDER', $data['smtp_provider']);
        setConfigValue($conn, 'MAIL_SEND_AUTH_TYPE', $data['mail_send_auth_type']);

        
    } catch (\Exception $e) {
        logDatabaseError($e, __METHOD__);
        $data = [];
        $data['success'] = false; 
        $data['message'] = trans('MSG_ERR_SAVE_RECORD'); // . exception
        $_SESSION['flash'] = message('danger', '', $data['message'], '');
        echo json_encode($data);
        return false;
    }

} 

$_SESSION['flash'] = message('success', '', $data['message'], '');
echo json_encode($data);
return false;
