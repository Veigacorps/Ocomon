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
$data = [];


$areaAdmin = 0;
if (isset($_SESSION['s_area_admin']) && $_SESSION['s_area_admin'] == '1' && $_SESSION['s_nivel'] != '1') {
    $areaAdmin = 1;
}


$terms = "";
if (isset($post['level']) && $post['level'] == 3) {
    $terms .= "AND sis_atende = 0 ";
} elseif (isset($post['level']) && $post['level'] == 5) {
    $terms = "";
} else {
    $terms .= "AND sis_atende = 1 ";
}

if (isset($post['level']) && $post['level'] == "") {
    $data['']['sistema'] = trans('SEL_LEVEL_FIRST');
    echo json_encode($data);
    return false;
}


$erro = false;
$mensagem = "";


$sql = "SELECT sis_id, sistema FROM sistemas WHERE sis_status = 1 {$terms} "; 
if ($areaAdmin) {
    $sql .= " AND sis_id = :session_s_area ";
}
$sql .= "ORDER BY sistema";
try {
    $res = $conn->prepare($sql);
    if ($areaAdmin) {
        $res->bindParam('session_s_area', $_SESSION['s_area']);
    }
    $res->execute();
}
catch (\Exception $e) {
    logDatabaseError($e, __METHOD__);
    $erro = true;
    $data['']['sistema'] = trans('NO_DATA_AVAILABLE');

    echo json_encode($data);
    return false;
}

foreach ($res->fetchall() as $row) {
    $data[] = $row;
}

echo json_encode($data);