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
require __DIR__ . "/" . "../../ocomon/open_tickets_by_email/php-imap/vendor/autoload.php";
require __DIR__ . "/" . "../../includes/classes/ConnectPDO.php";
use includes\classes\ConnectPDO;
$conn = ConnectPDO::getInstance();

// Configura o cabeçalho para retorno JSON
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



$configs = getConfigValues($conn);

define('MAIL_GET_ADDRESS', $configs['MAIL_GET_ADDRESS']);
define('MAIL_GET_IMAP_ADDRESS', $configs['MAIL_GET_IMAP_ADDRESS']);
define('MAIL_GET_PORT', $configs['MAIL_GET_PORT']);
define('MAIL_GET_PASSWORD', getConfigValue($conn, 'MAIL_GET_PASSWORD'));
define('MAIL_GET_CERT', $configs['MAIL_GET_CERT']);
define('IMAP_PROVIDER', $configs['IMAP_PROVIDER']);


require __DIR__ . "/" . "../../api/ocomon_api/app/Support/ImapConnector.php";
use OcomonApi\Support\ImapConnector;


$post = $_POST;

$erro = false;
$exception = "";
$data = [];
$data['success'] = true;
$data['message'] = "";
$data['action'] = $post['action'];
$data['field_id'] = "";


$data['mail_account'] = (isset($post['mail_account']) ? noHtml($post['mail_account']) : "");
$data['imap_address'] = (isset($post['imap_address']) ? noHtml($post['imap_address']) : "");
$data['account_password'] = (isset($post['account_password']) ? $post['account_password'] : "");
$data['mail_port'] = (isset($post['mail_port']) ? noHtml($post['mail_port']) : "");
$data['ssl_cert'] = (isset($post['ssl_cert']) ? ($post['ssl_cert'] == "yes" ? 1 : 0) : 0);
$data['mailbox'] = (isset($post['mailbox']) ? noHtml($post['mailbox']) : "");
$data['move_to'] = (isset($post['move_to']) ? noHtml($post['move_to']) : "");


$data['days_since'] = (isset($post['days_since']) ? noHtml($post['days_since']) : "1");
$data['days_since'] = (int)$data['days_since'];

$data['system_user'] = (isset($post['system_user']) ? noHtml($post['system_user']) : "");

$data['status'] = (isset($post['status']) ? noHtml($post['status']) : "");
$data['opening_channel'] = (isset($post['opening_channel']) ? noHtml($post['opening_channel']) : "");

$data['imap_provider'] = (isset($post['imap_provider']) && !empty($post['imap_provider']) ? $post['imap_provider'] : 0);  
$data['auth_type'] = ($data['imap_provider'] != 0 ? 'oauth' : 'basic');


/* Checagem de preenchimento dos campos obrigatórios para a testagem*/
if ($data['action'] == "edit") {

    if ($data['mail_account'] == "") {
        $data['success'] = false; 
        $data['field_id'] = "mail_account";
    } elseif ($data['account_password'] == "" && $data['auth_type'] == 'basic') {
        $data['success'] = false; 
        $data['field_id'] = "account_password";

        $data['message'] = message('warning', '', trans('TEST_CONNECTION_NEED_PASS'), '');
        echo json_encode($data);
        return false;
    } elseif ($data['imap_address'] == "") {
        $data['success'] = false; 
        $data['field_id'] = "imap_address";
    } elseif ($data['mail_port'] == "") {
        $data['success'] = false; 
        $data['field_id'] = "mail_port";
    } elseif ($data['mailbox'] == "") {
        $data['success'] = false; 
        $data['field_id'] = "mailbox";
    } elseif ($data['move_to'] == "") {
        $data['success'] = false; 
        $data['field_id'] = "move_to";
    } elseif ($data['system_user'] == "") {
        $data['success'] = false; 
        $data['field_id'] = "system_user";
    } elseif ($data['status'] == "") {
        $data['success'] = false; 
        $data['field_id'] = "status";
    } elseif ($data['opening_channel'] == "") {
        $data['success'] = false; 
        $data['field_id'] = "opening_channel";
    } 

    
    if ($data['success'] == false) {
        $data['message'] = message('warning', '', trans('MSG_EMPTY_DATA'), '');
        echo json_encode($data);
        return false;
    }


    if (!filter_var($data['mail_account'], FILTER_VALIDATE_EMAIL)) {
        /* FILTER_VALIDATE_DOMAIN */
        $data['success'] = false; 
        $data['field_id'] = "mail_account";
        $data['message'] = message('warning', '', trans('WRONG_FORMATTED_URL'), '');
        echo json_encode($data);
        return false;
    }

    if (!filter_var($data['imap_address'], FILTER_VALIDATE_DOMAIN)) {
        /* FILTER_VALIDATE_DOMAIN */
        $data['success'] = false; 
        $data['field_id'] = "imap_address";
        $data['message'] = message('warning', '', trans('WRONG_FORMATTED_URL'), '');
        echo json_encode($data);
        return false;
    }
    
    if (!filter_var($data['mail_port'], FILTER_VALIDATE_INT)) {
        /* FILTER_VALIDATE_DOMAIN */
        $data['success'] = false; 
        $data['field_id'] = "mail_port";
        $data['message'] = message('warning', '', trans('MSG_ERROR_WRONG_FORMATTED'), '');
        echo json_encode($data);
        return false;
    }

    if (!filter_var($data['days_since'], FILTER_VALIDATE_INT) || $data['days_since'] < 1 || $data['days_since'] > 5) {
        /* FILTER_VALIDATE_DOMAIN */
        $data['success'] = false; 
        $data['field_id'] = "days_since";
        $data['message'] = message('warning', '', trans('ERROR_RANGE_DAYS_SINCE_TO_FETCH'), '');
        echo json_encode($data);
        return false;
    }

}
// $configs = getConfigValues($conn);

define('IMAP_OAUTH_TENANT_ID', $configs['IMAP_OAUTH_TENANT_ID']);
define('IMAP_OAUTH_CLIENT_ID', $configs['IMAP_OAUTH_CLIENT_ID']);
define('IMAP_OAUTH_CLIENT_SECRET', $configs['IMAP_OAUTH_CLIENT_SECRET']);
define('IMAP_OAUTH_REFRESH_TOKEN', $configs['IMAP_OAUTH_REFRESH_TOKEN']);

$options = [
    'CONNECTION_TEST' => true,
    'MAIL_GET_CERT' => $data['ssl_cert'],
    'MAIL_GET_AUTH_TYPE' => $data['auth_type'],
    'MAIL_GET_PASSWORD' => $data['account_password'],
    'IMAP_PROVIDER' => $data['imap_provider'],
    'MAIL_GET_IMAP_ADDRESS' => $data['imap_address'],
    'MAIL_GET_PORT' => $data['mail_port'],
    'MAIL_GET_ADDRESS' => $data['mail_account']
];


$interpolate = [
    'IMAP_ADDRESS' => $data['imap_address']
];

try {

    $connector = new ImapConnector();
    $client = $connector->connect($options); 
    
    $data = [];
    $data['success'] = true;
    $data['message'] = message('success', 'Yeaap!', trans('CONNECTION_SUCCESS', '', 0, $interpolate), '');
    echo json_encode($data);
    return true;
    
} catch (\Exception $e) {
    error_log('Error trying to connect to IMAP server: ' . $e->getMessage());
    $data = [];
    $data['success'] = false;
    $data['message'] = message('warning', '', trans('CONNECTION_ERROR'), '', '');
    echo json_encode($data);
    return;
} finally {
    // Garante o fechamento da conexão (opcional)
    if (isset($client) && $client->isConnected()) {
        $client->disconnect();
    }
}
