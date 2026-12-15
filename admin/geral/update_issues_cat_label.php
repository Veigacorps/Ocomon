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

$post = $_POST;
$config = getConfig($conn);

$data = [];
$data['success'] = true;
$data['message'] = "";
$data['field_id'] = "";
$data['action'] = treatArrayKeyValue($post, 'action');

if (empty($data['action']) || $data['action'] != "edit") {
    $data = [];
    $data['success'] = false; 
    $data['message_raw'] = trans('SOME_ERROR_DONT_PROCEED');
    $data['message'] = message('warning', 'Ooops!', $data['message_raw'],'');
    echo json_encode($data);
    return false;
}

$data['cat_table'] = treatArrayKeyValue($post, 'cat_table');
$data['cat_label'] = treatArrayKeyValue($post, 'cat_label');

if (empty($data['cat_table']) || empty($data['cat_label'])) {
    $data = [];
    $data['success'] = false;
    $data['field_id'] = 'cat_label'; 
    $data['message_raw'] = trans('MSG_EMPTY_DATA');
    $data['message'] = message('warning', 'Ooops!', $data['message_raw'],'');
    echo json_encode($data);
    return false;
}

$tableSufix = (int)substr($data['cat_table'], -1);
$allowedTableSufixes = [1, 2, 3, 4, 5, 6];
if (!in_array($tableSufix, $allowedTableSufixes)) {
    $data = [];
    $data['success'] = false; 
    $data['message_raw'] = trans('SOME_ERROR_DONT_PROCEED');
    $data['message'] = message('warning', 'Ooops!', $data['message_raw'],'');
    echo json_encode($data);
    return false;
}

$currentLabels = [
    1 => mb_strtolower($config['conf_prob_tipo_1']),
    2 => mb_strtolower($config['conf_prob_tipo_2']),
    3 => mb_strtolower($config['conf_prob_tipo_3']),
    4 => mb_strtolower($config['conf_prob_tipo_4']),
    5 => mb_strtolower($config['conf_prob_tipo_5']),
    6 => mb_strtolower($config['conf_prob_tipo_6'])
];

$currentLabels[$tableSufix] = mb_strtolower($data['cat_label']);

if (count(array_unique($currentLabels)) != count($currentLabels)) {
    $data = [];
    $data['success'] = false; 
    $data['field_id'] = 'cat_label'; 
    $data['message_raw'] = trans('MSG_RECORD_EXISTS');
    $data['message'] = message('warning', 'Ooops!', trans('MSG_RECORD_EXISTS'), '');
    echo json_encode($data);
    return false;
}

/* CSRF PROTECTION */
$headers = getallheaders();
$receivedToken = $headers['X-CSRF-Token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
if (empty($receivedToken) || $receivedToken !== $_SESSION['csrf_token_ajax']) {
    
    $data = [];
    $data['success'] = false; 
    $data['message_raw'] = message('warning', 'Ooops!', trans('FORM_ALREADY_SENT'),'');
    $data['message'] = message('warning', 'Ooops!', $data['message_raw'],'');

    echo json_encode($data);
    return false;
}

$sql = "UPDATE config 
        SET 
            conf_prob_tipo_{$tableSufix}  = :cat_label
        ";
try {
    $res = $conn->prepare($sql);
    $res->bindParam(':cat_label', $data['cat_label']);
    $res->execute();
}
catch (\Exception $e) {
    logDatabaseError($e, __METHOD__);

    $data['success'] = false;
    $data['message'] = message('warning', '', trans('MSG_SOMETHING_GOT_WRONG'), '');
    echo json_encode($data);
    return false;
}



$data['message'] = message('success', '', trans('MSG_SUCCESS_EDIT'), '', '');
echo json_encode($data);
return true;