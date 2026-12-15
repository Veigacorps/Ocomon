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

$user = treatArrayKeyValue($post, 'user', 'int');

if (!isset($user) || $user == '') {
    $data['']['error'] = trans('MSG_SOMETHING_GOT_WRONG');
    echo json_encode($data);
    return false;
}

/* Se for somente abertura, somente recebe as informações do próprio usuário */
if ($_SESSION['s_nivel'] == 3 && $user != $_SESSION['s_uid']) {

    $author_department = getUserDepartment($conn, $_SESSION['s_uid']);
    $requester_department = getUserDepartment($conn, $user);

    if (empty($author_department) || $author_department != $requester_department) {
        $user = $_SESSION['s_uid'];
    }
}

$userInfo = [];

$userInfo = getUserInfo($conn, (int)$user);
unset($userInfo['password']);
unset($userInfo['hash']);


$userClient = (!empty($userInfo) && !empty($userInfo['user_client']) ? $userInfo['user_client'] : "");
$userDepartment = (!empty($userInfo) && !empty($userInfo['user_department']) ? $userInfo['user_department'] : "");


$unitInfo = [];
$units = [];
$_SESSION['s_requester_department'] = null;
$_SESSION['s_requester_response_time'] = null;
if (!empty($userDepartment)) {
    /* Buscando a unidade com base no departamento do usuário */
    $departmentInfo = getDepartments($conn, null, $userDepartment);

    $_SESSION['s_requester_department'] = (!empty($departmentInfo) && !empty($departmentInfo['loc_id']) ? $departmentInfo['loc_id'] : null);

    $_SESSION['s_requester_response_time'] = (!empty($departmentInfo) && !empty($departmentInfo['slas_tempo']) ? $departmentInfo['slas_tempo'] : null);

    if (!empty($departmentInfo) && !empty($departmentInfo['loc_unit'])) {
        $unitInfo = getUnits($conn, null , $departmentInfo['loc_unit']);
    }
}

$unit = (!empty($unitInfo) && !empty($unitInfo['inst_cod']) ? $unitInfo : []);

$unitByDepartment = (!empty($unit) ? " <small>(" . $unitInfo['inst_nome'] . ")</small>" : "");

if (empty($unit)) {
    /* Buscar pelo cliente do usuário então */
    if (!empty($userClient)) {
        $units = getUnits($conn, null , null, $userClient);
    }

    if (count($units) == 1) {
        $unit = $units[0];
    }
}

$info['unit'] = $unit;
$info['user'] = $userInfo;

$html = "";
$html .= trans('USER_INFO') . "<br /><hr />";
$html .= trans('COL_PHONE') . ": <strong>" . $info['user']['fone'] . "</strong><br />";
$html .= trans('COL_EMAIL') . ": <strong>" . $info['user']['email'] . "</strong><br />";
$html .= trans('CLIENT') . ": <strong>" . $info['user']['nickname'] . "</strong><br />";
$html .= trans('DEPARTMENT') . ": <strong>" . $info['user']['department'] . $unitByDepartment . "</strong><br />";
$html .= trans('REQUESTER_AREA') . ": <strong>" . $info['user']['area_nome'] . "</strong><br />";


$info['html'] = message('info', '', $html, '', '', true, '');

$data = $info;

echo json_encode($data);

return true;