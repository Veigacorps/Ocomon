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
require_once __DIR__ . "/" . "../../includes/classes/ConnectPDO.php";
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

/* Prevenção de SSRF: Blocklist de IPs Críticos */
$blacklisted_ips = [
    '127.0.0.1',       // Loopback IPv4 (Evita ataques a serviços locais do container)
    '::1',             // Loopback IPv6
    '169.254.169.254', // AWS IMDS e outros (Endpoint de Metadados da Nuvem)
    '0.0.0.0'          // Usado em alguns bypasses para apontar para localhost
];

/* Prevenção de SSRF: Restrição de Portas */
// Permite apenas portas SMTP padrão (25, 465, 587) e portas de dev/relay se aplicável (ex: 1025)
$allowed_smtp_ports = [25, 465, 587]; 

use OcomonApi\Support\Email;

$post = $_POST;

$erro = false;
$exception = "";
$data = [];
$data['success'] = true;
$data['message'] = "";
$data['action'] = $post['action'];
$data['field_id'] = "";


$data['mail_send'] = (isset($post['mail_send']) ? ($post['mail_send'] == "yes" ? 1 : 0) : 0);
$data['mail_queue'] = (isset($post['mail_queue']) ? ($post['mail_queue'] == "yes" ? 1 : 0) : 0);
$data['mail_is_smtp'] = (isset($post['mail_is_smtp']) ? ($post['mail_is_smtp'] == "yes" ? 1 : 0) : 0);
$data['mail_host'] = treatArrayKeyValue($post, 'mail_host');
$data['smtp_port'] = treatArrayKeyValue($post, 'smtp_port', 'int');
$data['smtp_secure'] = (isset($post['smtp_secure']) ? noHtml($post['smtp_secure']) : "");
$data['need_authentication'] = (isset($post['need_authentication']) ? ($post['need_authentication'] == "yes" ? 1 : 0) : 0);
$data['smtp_user'] = treatArrayKeyValue($post, 'smtp_user');
$data['smtp_pass'] = (isset($post['smtp_pass']) ? $post['smtp_pass'] : "");
$data['address_from'] = treatArrayKeyValue($post, 'address_from');

//$data['address_from_name'] = treatArrayKeyValue($post, 'address_from_name');
$data['address_from_name'] = 'OcoMon - Test Email'; //Para testes não é necessário o nome do remetente

$data['html_content'] = (isset($post['html_content']) ? ($post['html_content'] == "yes" ? 1 : 0) : 0);

$data['smtp_provider'] = treatArrayKeyValue($post, 'smtp_provider', 'noHtml', [-1]); //pode receber o '0'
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


/* Checagem de preenchimento dos campos obrigatórios para a testagem*/
if (empty($data['mail_host'])) {
    $data['success'] = false; 
    $data['field_id'] = "mail_host";
} elseif (empty($data['smtp_port'])) {
    $data['success'] = false; 
    $data['field_id'] = "smtp_port";
} elseif ($data['need_authentication'] == 1 && empty($data['smtp_user'])) {
    $data['success'] = false; 
    $data['field_id'] = "smtp_user";
} elseif ($data['need_authentication'] == 1 && empty($data['smtp_pass'])  && empty($data['smtp_provider'])) {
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
    
    unset($data['smtp_pass']);
    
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


if (in_array($data['mail_host'], $blacklisted_ips)) {
    $data = [];
    $data['success'] = false; 
    $data['field_id'] = "mail_host";
    $data['message'] = message('warning', '', 'This IP address is not allowed by security policies', '');
    echo json_encode($data);
    return false;
}

if (!in_array((int)$data['smtp_port'], $allowed_smtp_ports)) {
    $response = [
        'success' => false,
        'field_id' => 'smtp_port',
        'message' => message('warning', '', 'Network port not allowed for sending emails', '') 
    ];
    echo json_encode($response);
    return false;
}


$user = getUsers($conn, $_SESSION['s_uid']);
$userMail = $user['email'];
$userName = $user['nome'];

/* Disparo de e-mail de testes */

// A configuração do PHPMailer está no método configureMailer().
$mail = new Email();

// Essa etapa configura a conexão, autenticação, e renova o token OAuth se necessário.
$mail->configureMailer(
    $data['need_authentication'],
    $data['mail_host'],
    $data['smtp_port'],
    $data['smtp_user'],
    $data['smtp_pass'],
    $data['smtp_secure'],
    $data['smtp_provider']
);

$mail->bootstrap(
    trans('SUCCESS_MAIL_SETTINGS'),
    trans('SUCCESS_MAIL_SETTINGS_BODY'),
    $userMail,
    $userName
);

/* Limitar o número de caracteres do address_from_name para o teste*/
if (strlen($data['address_from_name']) > 20) {
    $data['address_from_name'] = substr($data['address_from_name'], 0, 18) . '...';
}


if (!$mail->sendTest($data['address_from'], $data['address_from_name'])) {
    error_log('Test Email Error: ' . $mail->message()->getText());
    $data = [];
    $exception .= "<hr>" . trans('TEST_EMAIL_NOT_SENT') . "<hr>" . $mail->message()->getText();
    $data['success'] = false;
    $data['message'] = message('danger', '', trans('CONNECTION_ERROR') . $exception, '');
    echo json_encode($data);
    return false;
    
}

$sentTo = "<hr>" . trans('TEST_MAIL_SENT_TO') . ": " . $userMail;
$data = [];
$data['success'] = true;
$data['message'] = message('success', 'Yeaap!', trans('SUCCESS_MAIL_SETTINGS') . $sentTo, '');
echo json_encode($data);
return true;



