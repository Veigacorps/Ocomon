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
$auth = new AuthNew($_SESSION['s_logado'], $_SESSION['s_nivel'], 2);
use includes\classes\ConnectPDO;

$conn = ConnectPDO::getInstance();

$data = [];
$data['success'] = true;

$data['asset_tag'] = treatArrayKeyValue($_GET, 'asset_tag');
$data['asset_unit'] = treatArrayKeyValue($_GET, 'asset_unit');
$data['except_resource'] = (isset($_GET['except_resource']) && $_GET['except_resource'] == 1 ? 1 : 0);

if (empty($data['asset_tag']) && empty($data['asset_unit'])) {
    $data = [];
    $data['success'] = false;
    echo json_encode($data);
    return false;
}

$asset_info = getAssetBasicInfo($conn, null, $data['asset_tag'], $data['asset_unit'], $data['except_resource']);

$data = $asset_info;
echo json_encode($data);
return true;