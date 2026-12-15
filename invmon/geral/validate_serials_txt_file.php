<?php require_once  __DIR__ . "/" . "../../includes/safe_session.php";
/*  Copyright 2026 Flávio Ribeiro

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

use includes\classes\ConnectPDO;

$conn = ConnectPDO::getInstance();

use includes\classes\AuthNew;
$auth = new AuthNew($_SESSION['s_logado'], $_SESSION['s_nivel'], 2, null, 'OR', 2);
$exception = "";
$now = date('Y-m-d H:i:s');
$data = [];
$data['success'] = true;

$maxAmountEachTime = getConfigValue($conn, 'MAX_AMOUNT_BATCH_ASSETS_RECORD');
if (!isset($maxAmountEachTime)) {
    setConfigValue($conn, 'MAX_AMOUNT_BATCH_ASSETS_RECORD', 500);
    $maxAmountEachTime = getConfigValue($conn, 'MAX_AMOUNT_BATCH_ASSETS_RECORD');
}


$maxFileSize = 10 * 1024;


$post = $_POST;
$files = $_FILES;

/* Validar se o asset_amount é um número */
if (!isset($post['asset_amount']) || empty($post['asset_amount']) || !filter_var($post['asset_amount'], FILTER_VALIDATE_INT) || $post['asset_amount'] <= 0) {
    $data['success'] = false; 
    $data['field_id'] = 'asset_amount';
    $data['message'] = message('warning', 'Ooops!', trans('MSG_ERROR_WRONG_VALUE'),'');
    echo json_encode($data);
    return false;
}
$data['asset_amount'] = ($post['asset_amount'] > $maxAmountEachTime ? $maxAmountEachTime : (int)$post['asset_amount']);


$has_file = isset($files['serials_txt_file']) && !empty($files['serials_txt_file']['name']);


if (!$has_file) {
    $data['success'] = false; 
    $data['message'] = message('warning', 'Ooops!', trans('CHECK_FILLED_DATA'),'');

    echo json_encode($data);
    return false;
}

$file_type = $files['serials_txt_file']['type'];
$file_tmp_name = $files['serials_txt_file']['tmp_name'];
$file_size = $files['serials_txt_file']['size'];


/* Apenas arquivos de texto são permitidos */
$allowedTypes = "text\/(plain|csv)"; 

if (!preg_match("/^" . $allowedTypes . "$/i", $file_type)) {
    $data = [];
    $data['success'] = false; 
    $data['message'] = message('warning', 'Ooops!', trans('FILETYPE_NOT_ALLOWED'),'');

    echo json_encode($data);
    return false;
}

if ($file_size > $maxFileSize) {
    $data = [];
    $data['success'] = false; 
    $data['message'] = message('warning', 'Ooops!', trans('FILE_TOO_HEAVY'),'');

    echo json_encode($data);
    return false;
}


$data['fileContent'] = file_get_contents($files['serials_txt_file']['tmp_name']);

$serials = explode(",", $data['fileContent']);
$serials = array_map("trim", $serials);
$serials = array_map("noHtml", $serials);
$serials = array_unique($serials);

if (count($serials) != $data['asset_amount']) {
    $data = [];
    $data['success'] = false; 
    $data['message'] = message('warning', 'Ooops!', trans('NUMBER_OF_SERIALS_DOESNT_MATCH_FILE'),'');
    echo json_encode($data);
    return false;
}


$data = [];
$data['fileContent'] = implode(",", $serials);
$data['fileContent'] = str_replace(' ', '', $data['fileContent']);

$data['success'] = true; 
$data['message'] = trans('SERIALS_TXT_FILE_SUCCESSFULLY_LOADED');
$data['message'] = message('success', '', $data['message'], '');

echo json_encode($data);
return true;

