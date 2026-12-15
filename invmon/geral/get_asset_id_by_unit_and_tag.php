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

use includes\classes\ConnectPDO;

$conn = ConnectPDO::getInstance();

$post = $_POST;

$datapost = [];
$data = [];
$data['success'] = true;
$data['message'] = "";


$datapost['asset_unit'] = treatArrayKeyValue($post, 'asset_unit', 'int');
$datapost['asset_tag'] = treatArrayKeyValue($post, 'asset_tag', 'int');

if (empty($datapost['asset_unit']) || empty($datapost['asset_tag'])) {
    
    $data['success'] = false;
    $data['message'] =  message('warning', 'Ooops', trans('MSG_EMPTY_DATA'), '', '');
    
    echo json_encode($data);
    return;
}

$terms = "";
$allowedUnits = [];
if (!empty($_SESSION['s_allowed_units'])) {
    $allowedUnits = explode(",", $_SESSION['s_allowed_units']);
    $placeholdersUnits = implode(',', array_fill(0, count($allowedUnits), '?'));
    $terms = " AND comp_inst IN ({$placeholdersUnits})";
}

$sql = "SELECT comp_cod FROM equipamentos WHERE comp_inv = ? AND comp_inst = ? {$terms}";

$blockparams = [];
$blockparams[] = $datapost['asset_tag'];
$blockparams[] = $datapost['asset_unit'];
if (!empty($allowedUnits)) {
    $blockparams = $allowedUnits;
}

try {
    $stmt = $conn->prepare($sql);
    $stmt->execute($blockparams);
    $stmt->execute();

    if ($stmt->rowCount()) {
        
        $result = $stmt->fetch();
        $data['asset_id'] = $result['comp_cod'];
    } else {
        $data['asset_id'] = "";
        $data['message'] = message('warning', 'Ooops', trans('NO_RESULTS_FOUND_LIMITED_BY_PERMISSIONS'), '', '');
    }


} catch (\Exception $e) {
    logDatabaseError($e, __METHOD__);
    $data['success'] = false;
    $data['asset_id'] = "";
    $data['message'] = message('danger', 'Ooops', trans('FETCH_ERROR'), '', '');
}

echo json_encode($data);