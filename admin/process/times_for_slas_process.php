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


function fromUnitsToMinutes (int $value, ?string $type = null) {
	if ($type == 'hour') {
		return round($value * 60);
	} elseif ($type == 'day') {
		return round($value * 1440);
	}
	return $value;
}


$exception = "";
$screenNotification = "";
$data = [];
$data['success'] = true;
$data['message'] = "";
$data['cod'] = treatArrayKeyValue($post, 'cod', 'int');
$data['action'] = treatArrayKeyValue($post, 'action');

$allowedActions = ["new", "edit", "delete"];
if (empty($data['action']) || !in_array($data['action'], $allowedActions)) {
    $data = [];
    $data['success'] = false; 
    $data['message'] = trans('SOME_ERROR_DONT_PROCEED');
    echo json_encode($data);
    return false;
}

$actionsWithId = ["edit", "delete"];
if (in_array($data['action'], $actionsWithId)) {
    if (empty($data['cod'])) {
        $data = [];
        $data['success'] = false; 
        $data['message'] = trans('SOME_ERROR_DONT_PROCEED');
        echo json_encode($data);
        return false;
    }
}

$data['field_id'] = "";
$data['csrf_session_key'] = (isset($post['csrf_session_key']) ? $post['csrf_session_key'] : "");


/* Validações */
if ($data['action'] == "new" || $data['action'] == "edit") {

    $possibleUnits = ["min", "hour", "day"];
    $data['unit_for_view'] = treatArrayKeyValue($post, 'unit_for_view');
    if (!in_array($data['unit_for_view'], $possibleUnits)) {
        $data = [];
        $data['success'] = false; 
        $data['field_id'] = "time_value";
        $data['message'] = trans('MSG_EMPTY_DATA');
        echo json_encode($data);
        return false;
    }

    $data['time_value'] = treatArrayKeyValue($post, 'time_value', 'int');
    if (empty($data['time_value'])) {
        $data = [];
        $data['success'] = false; 
        $data['field_id'] = "unit_for_view";
        $data['message'] = trans('MSG_EMPTY_DATA');
        echo json_encode($data);
        return false;
    }

    $data['time_value'] = fromUnitsToMinutes($data['time_value'], $data['unit_for_view']);
}


if ($data['action'] == 'new') {

    /* verifica se um registro com esse tempo já existe */
    $sql = "SELECT slas_cod FROM sla_solucao WHERE slas_tempo = :time_value";
    $res = $conn->prepare($sql);
    $res->bindParam(':time_value', $data['time_value'], \PDO::PARAM_INT);
    $res->execute();

    if ($res->rowCount()) {
        $data = [];
        $data['success'] = false; 
        $data['field_id'] = "time_value";
        $data['message'] = message('warning', '', trans('MSG_TIME_ALREADY_EXISTS'), '');
        echo json_encode($data);
        return false;
    }


    if (!csrf_verify($post, $data['csrf_session_key'])) {

        $data = [];
        $data['success'] = false; 
        $data['message'] = message('warning', 'Ooops!', trans('FORM_ALREADY_SENT'),'');
    
        echo json_encode($data);
        return false;
    }

    $sql = "INSERT INTO sla_solucao 
        (
            slas_tempo, 
            unit_for_view
        ) 
        VALUES 
        (
            :slas_tempo,
            :unit_for_view
        )";

    try {
        $res = $conn->prepare($sql);
        $res->bindParam(':slas_tempo', $data['time_value'], \PDO::PARAM_INT);
        $res->bindParam(':unit_for_view', $data['unit_for_view'], \PDO::PARAM_STR);
        $res->execute();

        $data['success'] = true; 
        $data['message'] = trans('MSG_SUCCESS_INSERT');
        $_SESSION['flash'] = message('success', '', $data['message'], '');
        echo json_encode($data);
        return false;
    } catch (\Exception $e) {
        logDatabaseError($e, __METHOD__);
        $data = [];
        $data['success'] = false; 
        $data['message'] = trans('MSG_ERR_SAVE_RECORD'); //. $exception
        $_SESSION['flash'] = message('danger', '', $data['message'], '');
        echo json_encode($data);
        return false;
    }

} elseif ($data['action'] == 'edit') {

    /* verifica se um registro com esse nome já existe para outro código */
    $sql = "SELECT slas_cod FROM sla_solucao WHERE slas_tempo = :time_value AND slas_cod <> :cod";
    $res = $conn->prepare($sql);
    $res->bindParam(':time_value', $data['time_value'], \PDO::PARAM_INT);
    $res->bindParam(':cod', $data['cod'], \PDO::PARAM_STR);
    $res->execute();
    if ($res->rowCount()) {
        $data = [];
        $data['success'] = false; 
        $data['field_id'] = "time_value";
        $data['message'] = message('warning', '', trans('MSG_TIME_ALREADY_EXISTS'), '');
        echo json_encode($data);
        return false;
    }

    if (!csrf_verify($post, $data['csrf_session_key'])) {

        $data = [];
        $data['success'] = false; 
        $data['message'] = message('warning', 'Ooops!', trans('FORM_ALREADY_SENT'),'');
    
        echo json_encode($data);
        return false;
    }

    $sql = "UPDATE sla_solucao SET 
				slas_tempo = :time_value, 
				unit_for_view = :unit_for_view 
            WHERE slas_cod = :cod";
    try {
        $res = $conn->prepare($sql);
        $res->bindParam(':time_value', $data['time_value'], \PDO::PARAM_INT);
        $res->bindParam(':unit_for_view', $data['unit_for_view'], \PDO::PARAM_STR);
        $res->bindParam(':cod', $data['cod'], \PDO::PARAM_INT);
        $res->execute();
        $data['success'] = true; 
        $data['message'] = trans('MSG_SUCCESS_EDIT');
        $_SESSION['flash'] = message('success', '', $data['message'], '');
        echo json_encode($data);
        return false;
    } catch (\Exception $e) {
        logDatabaseError($e, __METHOD__);
        $data = [];
        $data['success'] = false; 
        $data['message'] = trans('MSG_ERR_DATA_UPDATE'); // . $exception;
        $_SESSION['flash'] = message('danger', '', $data['message'], '');
        echo json_encode($data);
        return false;
    }

} elseif ($data['action'] == 'delete') {

    /* Checa se há algum tipo de solicitação com esse SLA */
    $sqlFindPrevention = "SELECT prob_id FROM problemas WHERE `prob_sla` = :cod";
    $resFindPrevention = $conn->prepare($sqlFindPrevention);
    $resFindPrevention->bindParam(':cod', $data['cod'], PDO::PARAM_INT);
    $resFindPrevention->execute();
    $foundPrevention = $resFindPrevention->rowCount();

    if ($foundPrevention) {
        $data = [];
        $data['success'] = false; 
        $data['message'] = trans('MSG_CANT_DEL');
        $_SESSION['flash'] = message('danger', '', $data['message'], '');
        echo json_encode($data);
        return false;
    }

    /* Checa se há algum tipo de prioridade com esse SLA - As prioridades são vinculadas aos departamentos para o SLA de resposta */
    $sqlFindPrevention = "SELECT prior_cod FROM prioridades WHERE `prior_sla` = :cod";
    $resFindPrevention = $conn->prepare($sqlFindPrevention);
    $resFindPrevention->bindParam(':cod', $data['cod'], PDO::PARAM_INT);
    $resFindPrevention->execute();
    $foundPrevention = $resFindPrevention->rowCount();

    if ($foundPrevention) {
        $data = [];
        $data['success'] = false; 
        $data['message'] = trans('MSG_CANT_DEL');
        $_SESSION['flash'] = message('danger', '', $data['message'], '');
        echo json_encode($data);
        return false;
    }
    
    if (!csrf_verify($post, $data['csrf_session_key'])) {

        $data = [];
        $data['success'] = false; 
        $data['message'] = message('warning', 'Ooops!', trans('FORM_ALREADY_SENT'),'');
    
        $_SESSION['flash'] = $data['message'];
        echo json_encode($data);
        return false;
    }

    $sql = "DELETE FROM sla_solucao WHERE slas_cod = :cod";
    try {
        $res = $conn->prepare($sql);
        $res->bindParam(':cod', $data['cod'], \PDO::PARAM_INT);
        $res->execute();
        
        $data['success'] = true; 
        $data['message'] = trans('OK_DEL');
        $_SESSION['flash'] = message('success', '', $data['message'], '');
        echo json_encode($data);
        return false;
    } catch (\Exception $e) {
        logDatabaseError($e, __METHOD__);
        $data = [];
        $data['success'] = false; 
        $data['message'] = trans('MSG_ERR_DATA_REMOVE');
        $_SESSION['flash'] = message('danger', '', $data['message'], ''); // . $exception
        echo json_encode($data);
        return false;
    }
    
}

echo json_encode($data);