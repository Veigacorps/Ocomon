<?php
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
require_once "./includes/safe_session.php";
require_once ("includes/classes/ConnectPDO.php");

use OcomonApi\Support\Email;
use includes\classes\ConnectPDO;

$conn = ConnectPDO::getInstance();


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



$screen = getScreenInfo($conn, 1);
if ($screen['conf_user_opencall'] != 1) {
    exit();
}

$post = $_POST;

$erro = false;
$exception = "";
$screenNotification = "";
$mailNotification = "";
$data = [];
$data['success'] = true;
$data['message'] = "";
$data['cod'] = (isset($post['cod']) ? intval($post['cod']) : "");
$data['action'] = $post['action'];
$data['field_id'] = "";

$data['login_name'] = (isset($post['login_name']) ? noHtml($post['login_name']) : "");
$data['password'] = (isset($post['password']) && !empty($post['password']) ? $post['password'] : "");
$data['password2'] = (isset($post['password2']) && !empty($post['password2']) ? $post['password2'] : "");
$data['hash'] = (!empty($data['password']) ? pass_hash($data['password']) : "");
$data['fullname'] = (isset($post['fullname']) ? noHtml($post['fullname']) : "");
$data['email'] = (isset($post['email']) ? noHtml($post['email']) : "");
$data['phone'] = (isset($post['phone']) ? noHtml($post['phone']) : "");


/* Validações */
if (empty($data['login_name']) || empty($data['fullname']) || 
        empty($data['password']) || empty($data['password2']) || 
        empty($data['email']) || empty($data['phone']) ) {

    $data['success'] = false; 

    if (empty($data['login_name'])) {
        $data['field_id'] = 'login_name';
    } elseif (empty($data['fullname'])) {
        $data['field_id'] = 'fullname';
    } elseif (empty($data['email'])) {
        $data['field_id'] = 'email';
    } elseif (empty($data['phone'])) {
        $data['field_id'] = 'phone';
    } elseif (empty($data['password'])) {
        $data['field_id'] = 'password';
    } elseif (empty($data['password2'])) {
        $data['field_id'] = 'password2';
    }

    $fieldId = $data['field_id'];
    $data = [];
    $data['success'] = false; 
    $data['field_id'] = $fieldId;
    
    $data['message'] = message('warning', 'Ooops!', trans('MSG_EMPTY_DATA'),'');
    echo json_encode($data);
    return false;

}

if (!valida('Usuário', $data['login_name'], 'MAIL', 1, $screenNotification) && !valida('Usuário', $data['login_name'], 'USUARIO', 1, $screenNotification)) {
    $data = [];
    $data['success'] = false; 
    $data['field_id'] = "login_name";
    $data['message'] = message('warning', 'Ooops!', $screenNotification,'');
    echo json_encode($data);
    return false;
}

if (!valida('E-mail', $data['email'], 'MAIL', 1, $screenNotification)) {
    $data = [];
    $data['success'] = false; 
    $data['field_id'] = "recipient";
    $data['message'] = message('warning', 'Ooops!', $screenNotification,'');
    echo json_encode($data);
    return false;
}

if ($data['password'] !== $data['password2']) {
    $data = [];
    $data['success'] = false; 
    $data['field_id'] = "password";
    $screenNotification .= trans('PASSWORDS_DOESNT_MATCH');
    $data['message'] = message('warning', 'Ooops!', $screenNotification,'');
    echo json_encode($data);
    return false;
}


$sql = "SELECT login FROM usuarios WHERE login = :user ";
$res = $conn->prepare($sql);
$res->bindParam(':user', $data['login_name']);
$res->execute();
$found = $res->rowCount();

if ($found) {
    $data = [];
    $data['success'] = false; 
    $data['message'] = message('warning', 'Ooops!', trans('USERNAME_ALREADY_EXISTS'),'');
    echo json_encode($data);
    return false;
}


$sql = "SELECT utmp_login FROM utmp_usuarios WHERE utmp_login = :user";
$res = $conn->prepare($sql);
$res->bindParam(':user', $data['login_name']);
$res->execute();
$found = $res->rowCount();

if ($found) {
    $data = [];
    $data['success'] = false; 
    $data['message'] = message('warning', 'Ooops!', trans('USERNAME_ALREADY_TAKEN'),'');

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


$config = getConfig($conn);

$random = random64();
$sql= "INSERT INTO utmp_usuarios 
        (
            utmp_cod, utmp_login, utmp_nome, utmp_email, utmp_phone, utmp_hash, utmp_rand
        ) 
        VALUES 
		(
            null, :login_name, :fullname, :email, :phone, :hash, :rand
        )";

try {
    $res = $conn->prepare($sql);
    $res->bindParam(':login_name', $data['login_name']);
    $res->bindParam(':fullname', $data['fullname']);
    $res->bindParam(':email', $data['email']);
    $res->bindParam(':phone', $data['phone']);
    $res->bindParam(':hash', $data['hash']);
    $res->bindParam(':rand', $random);
    $res->execute();

    $vars = array();
    $vars['%login%'] = $data['login_name'];
    $vars['%usuario%'] = $data['fullname'];
    $vars['%site%'] = "<a href='".$config['conf_ocomon_site']."'>".$config['conf_ocomon_site']."</a>";
    $vars['%linkconfirma%'] = "<a href='".$config['conf_ocomon_site']."/ocomon/geral/confirm_subscription.php?rand=".urlencode($random)."'>".trans('MSG_LINK_CONFIRM_SUBSCRIBE')."</a>";

    $mail = new Email();
    $mail->configureMailer();

    $mailConfig = getMailConfig($conn);
    $event = 'cadastro-usuario';
    $rowmsg = getEventMailConfig($conn, $event);

    $mailSendMethod = 'send';
	if ($mailConfig['mail_queue']) {
		$mailSendMethod = 'queue';
	}

    /* Disparo do e-mail (ou fila no banco) para a área de atendimento */
	$mail->bootstrap(
		transvars($rowmsg['msg_subject'], $vars),
		transvars($rowmsg['msg_body'], $vars),
		$data['email'],
		$data['fullname']
	);

	if (!$mail->{$mailSendMethod}()) {
        error_log('Failed to send email: ' . $mail->message()->getText());
	}

    $data['success'] = true; 
    $data['message'] = trans('USER_SELF_REGISTER_SUCCESS');
    $_SESSION['flash'] = message('success', '', $data['message'], '');
    echo json_encode($data);
    return false;
} catch (\Exception $e) {
    logDatabaseError($e, __METHOD__);
    $data['success'] = false; 
    $data['message'] = trans('MSG_ERR_SAVE_RECORD');
    $_SESSION['flash'] = message('danger', '', $data['message'], ''); //. $exception
    echo json_encode($data);
    return false;
}