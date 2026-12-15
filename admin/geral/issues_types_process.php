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



$erro = false;
$screenNotification = "";
$data = [];
$data['success'] = true;
$data['message'] = "";
$data['cod'] = (isset($post['cod']) ? intval($post['cod']) : "");
$data['action'] = $post['action'];
$data['field_id'] = "";

$data['format_bar'] = $_SESSION['s_formatBarOco'];
$data['problema'] = (isset($post['problema']) ? noHtml($post['problema']) : "");
$data['area'] = treatArrayKeyValue($post, 'area', 'int');
$data['sla'] = treatArrayKeyValue($post, 'sla', 'int');
$data['tipo_1'] = treatArrayKeyValue($post, 'tipo_1', 'int');
$data['tipo_2'] = treatArrayKeyValue($post, 'tipo_2', 'int');
$data['tipo_3'] = treatArrayKeyValue($post, 'tipo_3', 'int');

$data['descricao'] = (isset($post['descricao']) && !empty(getPlainText($post['descricao'])) ? $post['descricao'] : null);
if (!empty($data['descricao'])) {
    if (!$data['format_bar']) {
        $data['descricao'] = nl2br(htmlspecialchars($data['descricao'], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    } else {
        $data['descricao'] = sanitizeSafeHtml($data['descricao']);
    }
}



$data['prob_active'] = (isset($post['prob_active']) ? ($post['prob_active'] == "yes" ? 1 : 0) : 0);


/* Validações */
if ($data['action'] == "new" || $data['action'] == "edit") {

    if (empty($data['problema'])) {
        $data['success'] = false; 
        $data['field_id'] = "problema";
        $data['message'] = message('warning', 'Ooops!', trans('MSG_EMPTY_DATA'),'');
        echo json_encode($data);
        return false;
    }
}



if ($data['action'] == 'new') {


    $sql = "SELECT prob_id FROM problemas WHERE problema = :problema ";
    $res = $conn->prepare($sql);
    $res->bindParam(':problema', $data['problema'], \PDO::PARAM_STR);
    $res->execute();
    if ($res->rowCount()) {
        $data['success'] = false; 
        $data['field_id'] = "problema";
        $data['message'] = message('warning', '', trans('MSG_RECORD_EXISTS'), '');
        echo json_encode($data);
        return false;
    }


    if (!csrf_verify($post)) {
        $data['success'] = false; 
        $data['message'] = message('warning', 'Ooops!', trans('FORM_ALREADY_SENT'),'');
    
        echo json_encode($data);
        return false;
    }

    $sql = "INSERT INTO problemas 
        (
            problema, prob_area, prob_sla, prob_tipo_1, prob_tipo_2, prob_tipo_3, prob_descricao
        ) 
        VALUES 
        (
            :problema, :area, :sla, :tipo_1, :tipo_2, :tipo_3, :descricao
        )";

    try {
        $res = $conn->prepare($sql);
        $res->bindParam(':problema', $data['problema'], \PDO::PARAM_STR);
        $res->bindParam(':area', $data['area'], \PDO::PARAM_INT);
        $res->bindParam(':sla', $data['sla'], \PDO::PARAM_INT);
        $res->bindParam(':tipo_1', $data['tipo_1'], \PDO::PARAM_INT);
        $res->bindParam(':tipo_2', $data['tipo_2'], \PDO::PARAM_INT);
        $res->bindParam(':tipo_3', $data['tipo_3'], \PDO::PARAM_INT);
        $res->bindParam(':descricao', $data['descricao'], \PDO::PARAM_STR);
        $res->execute();

        $data['success'] = true; 
        $data['message'] = trans('MSG_SUCCESS_INSERT');
        $_SESSION['flash'] = message('success', '', $data['message'], '');
        echo json_encode($data);
        return false;
    } catch (\Exception $e) {
        logDatabaseError($e, __METHOD__);
        $data['success'] = false; 
        $data['message'] = trans('MSG_ERR_SAVE_RECORD');
        $_SESSION['flash'] = message('danger', '', $data['message'], '');
        echo json_encode($data);
        return false;
    }

} elseif ($data['action'] == 'edit') {

    $sql = "SELECT prob_id FROM problemas WHERE problema = :problema AND prob_id <> :cod ";
    $res = $conn->prepare($sql);
    $res->bindParam(':problema', $data['problema'], \PDO::PARAM_STR);
    $res->bindParam(':cod', $data['cod'], \PDO::PARAM_INT);
    $res->execute();
    if ($res->rowCount()) {
        $data['success'] = false; 
        $data['field_id'] = "problema";
        $data['message'] = message('warning', '', trans('MSG_RECORD_EXISTS'), '');
        echo json_encode($data);
        return false;
    }

    if (!csrf_verify($post)) {
        $data['success'] = false; 
        $data['message'] = message('warning', 'Ooops!', trans('FORM_ALREADY_SENT'),'');
    
        echo json_encode($data);
        return false;
    }

    $sql = "UPDATE problemas SET 
				problema = :problema,
                prob_area = :area,
                prob_sla = :sla,
                prob_tipo_1 = :tipo_1,
                prob_tipo_2 = :tipo_2,
                prob_tipo_3 = :tipo_3,
                prob_descricao = :descricao,
                prob_active = :prob_active
            WHERE prob_id = :cod ";

    try {
        $res = $conn->prepare($sql);
        $res->bindParam(':problema', $data['problema'], \PDO::PARAM_STR);
        $res->bindParam(':area', $data['area'], \PDO::PARAM_INT);
        $res->bindParam(':sla', $data['sla'], \PDO::PARAM_INT);
        $res->bindParam(':tipo_1', $data['tipo_1'], \PDO::PARAM_INT);
        $res->bindParam(':tipo_2', $data['tipo_2'], \PDO::PARAM_INT);
        $res->bindParam(':tipo_3', $data['tipo_3'], \PDO::PARAM_INT);
        $res->bindParam(':descricao', $data['descricao'], \PDO::PARAM_STR);
        $res->bindParam(':prob_active', $data['prob_active'], \PDO::PARAM_INT);
        $res->bindParam(':cod', $data['cod'], \PDO::PARAM_INT);
        $res->execute();

        $data['success'] = true; 
        $data['message'] = trans('MSG_SUCCESS_EDIT');
        $_SESSION['flash'] = message('success', '', $data['message'], '');
        echo json_encode($data);
        return false;
    } catch (\Exception $e) {
        $data['success'] = false; 
        $data['message'] = trans('MSG_ERR_DATA_UPDATE');
        $_SESSION['flash'] = message('danger', '', $data['message'], '');
        echo json_encode($data);
        return false;
    }

} elseif ($data['action'] == 'delete') {


    $sqlFindPrevention = "SELECT numero FROM ocorrencias WHERE problema = :cod ";
    $resFindPrevention = $conn->prepare($sqlFindPrevention);
    $resFindPrevention->bindParam(':cod', $data['cod'], \PDO::PARAM_INT);
    $resFindPrevention->execute();
    $foundPrevention = $resFindPrevention->rowCount();

    if ($foundPrevention) {
        $data['success'] = false; 
        $data['message'] = trans('MSG_CANT_DEL');
        $_SESSION['flash'] = message('danger', '', $data['message'], '');
        echo json_encode($data);
        return false;
    }


    /* CSRF PROTECTION */
    $headers = getallheaders();
    $receivedToken = $headers['X-CSRF-Token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (empty($receivedToken) || $receivedToken !== $_SESSION['csrf_token_ajax']) {
        
        $data = [];
        $data['success'] = false; 
        $data['message'] = message('warning', 'Ooops!', trans('FORM_ALREADY_SENT'),'');

        echo json_encode($data);
        return false;
    }

    $sql = "DELETE FROM problemas WHERE prob_id = '" . $data['cod'] . "'";

    try {
        $conn->exec($sql);
        $data['success'] = true; 
        $data['message'] = trans('OK_DEL');
        $_SESSION['flash'] = message('success', '', $data['message'], '');
        echo json_encode($data);
        return false;
    } catch (\Exception $e) {
        $data['success'] = false; 
        $data['message'] = trans('MSG_ERR_DATA_REMOVE');
        $_SESSION['flash'] = message('danger', '', $data['message'], '');
        echo json_encode($data);
        return false;
    }
    
}

echo json_encode($data);