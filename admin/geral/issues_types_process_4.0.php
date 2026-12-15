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
$exception = "";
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

$data['format_bar'] = $_SESSION['s_formatBarOco'];
$data['problema'] = treatArrayKeyValue($post, 'problema');

$data['area'] = (isset($post['area']) ? $post['area'] : []);
$data['area_default'] = treatArrayKeyValue($post, 'area_default', 'int');
if (!empty($data['area']) && count($data['area']) == 1) {
    $data['area_default'] = $data['area'][0];
}

$data['area'] = array_map('noHtml', $data['area']);


$data['sla'] = treatArrayKeyValue($post, 'sla', 'int');
$data['tipo_1'] = treatArrayKeyValue($post, 'tipo_1', 'int');
$data['tipo_2'] = treatArrayKeyValue($post, 'tipo_2', 'int');
$data['tipo_3'] = treatArrayKeyValue($post, 'tipo_3', 'int');
$data['tipo_4'] = treatArrayKeyValue($post, 'tipo_4', 'int');
$data['tipo_5'] = treatArrayKeyValue($post, 'tipo_5', 'int');
$data['tipo_6'] = treatArrayKeyValue($post, 'tipo_6', 'int');
$data['profile_form'] = treatArrayKeyValue($post, 'profile_form', 'int');


$data['descricao'] = (isset($post['descricao']) && !empty(getPlainText($post['descricao'])) ? $post['descricao'] : null);
if (!empty($data['descricao'])) {
    if (!$data['format_bar']) {
        $data['descricao'] = nl2br(htmlspecialchars($data['descricao'], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    } else {
        $data['descricao'] = sanitizeSafeHtml($data['descricao']);
    }
}


$data['prob_active'] = (isset($post['prob_active']) ? ($post['prob_active'] == "yes" ? 1 : 0) : 0);
$data['need_authorization'] = (isset($post['need_authorization']) ? ($post['need_authorization'] == "yes" ? 1 : 0) : 0);
$data['card_in_costdash'] = (isset($post['card_in_costdash']) ? ($post['card_in_costdash'] == "yes" ? 1 : 0) : 0);


$config = getConfig($conn);
if (empty($config['tickets_cost_field'])) {
	$data['need_authorization'] = 0;
    $data['card_in_costdash'] = 0;
}


/* Validações */
if ($data['action'] == "new" || $data['action'] == "edit") {

    if (empty($data['problema'])) {
        $data = [];
        $data['success'] = false; 
        $data['field_id'] = "problema";
        $data['message'] = message('warning', 'Ooops!', trans('MSG_EMPTY_DATA'),'');
        echo json_encode($data);
        return false;
    }

    if (count($data['area']) > 1 && empty($data['area_default'])) {
        $data = [];
        $data['success'] = false; 
        $data['field_id'] = "area_default";
        $data['message'] = message('warning', 'Ooops!', trans('NEED_DEFINE_ONE_AREA_AS_DEFAULT'),'');
        echo json_encode($data);
        return false;
    }
}



if ($data['action'] == 'new') {


    $sql = "SELECT prob_id FROM problemas WHERE problema = :problema ";
    $res = $conn->prepare($sql);
    $res->bindParam("problema", $data['problema'], \PDO::PARAM_STR);
    $res->execute();
    if ($res->rowCount()) {
        $data = [];
        $data['success'] = false; 
        $data['field_id'] = "problema";
        $data['message'] = message('warning', '', trans('MSG_RECORD_EXISTS'), '');
        echo json_encode($data);
        return false;
    }
    
    if (!csrf_verify($post)) {
        $data = [];
        $data['success'] = false; 
        $data['message'] = message('warning', 'Ooops!', trans('FORM_ALREADY_SENT'),'');
    
        echo json_encode($data);
        return false;
    }


    $sql = "INSERT INTO problemas 
        (
            problema, 
            prob_area, 
            prob_sla, 
            prob_tipo_1, 
            prob_tipo_2, 
            prob_tipo_3, 
            prob_tipo_4, 
            prob_tipo_5, 
            prob_tipo_6, 
            prob_profile_form, prob_descricao, prob_area_default,
            need_authorization,
            card_in_costdash
        ) 
        VALUES 
        (
           :problema,
           NULL,
           :sla,
           :tipo_1,
           :tipo_2,
           :tipo_3,
           :tipo_4,
           :tipo_5,
           :tipo_6,
           :profile_form,
           :descricao,
           :area_default,
           :need_authorization,
           :card_in_costdash
        )";

    try {
        $res = $conn->prepare($sql);
        $res->bindParam("problema", $data['problema']);
        $res->bindParam("sla", $data['sla']);
        $res->bindParam("tipo_1", $data['tipo_1']);
        $res->bindParam("tipo_2", $data['tipo_2']);
        $res->bindParam("tipo_3", $data['tipo_3']);
        $res->bindParam("tipo_4", $data['tipo_4']);
        $res->bindParam("tipo_5", $data['tipo_5']);
        $res->bindParam("tipo_6", $data['tipo_6']);
        $res->bindParam("profile_form", $data['profile_form']);
        $res->bindParam("descricao", $data['descricao']);
        $res->bindParam("area_default", $data['area_default']);
        $res->bindParam("need_authorization", $data['need_authorization']);
        $res->bindParam("card_in_costdash", $data['card_in_costdash']);
        $res->execute();

        $issueId = $conn->lastInsertId();
        $data['success'] = true; 


        if (!empty($data['area'])) {
            foreach ($data['area'] as $area) {
                $sql = "INSERT INTO areas_x_issues
                        (
                            area_id, 
                            prob_id, 
                            old_prob_id
                        )
                        VALUES 
                        (
                            :area,
                            :issue,
                            NULL
                        )
                ";
                try {
                    $res = $conn->prepare($sql);
                    $res->bindParam("area", $area, \PDO::PARAM_INT);
                    $res->bindParam("issue", $issueId, \PDO::PARAM_INT);
                    $res->execute();
                }
                catch (\Exception $e) {
                    logDatabaseError($e, __METHOD__);
                }
            }
        } else {
            $sql = "INSERT INTO areas_x_issues 
                    (
                        area_id, 
                        prob_id, 
                        old_prob_id
                    )
                    VALUES 
                    (
                        NULL, 
                        :issue,
                        NULL
                    )
            ";
            try {
                $res = $conn->prepare($sql);
                $res->bindParam("issue", $issueId, \PDO::PARAM_INT);
                $res->execute();
            }
            catch (\Exception $e) {
                logDatabaseError($e, __METHOD__);
            }
        }


        $data['message'] = trans('MSG_SUCCESS_INSERT');
        $_SESSION['flash'] = message('success', '', $data['message'], '');
        echo json_encode($data);
        return false;
    } catch (\Exception $e) {
        logDatabaseError($e, __METHOD__);
        $data = [];
        $data['success'] = false; 
        $data['message'] = trans('MSG_ERR_SAVE_RECORD');
        $_SESSION['flash'] = message('danger', '', $data['message'], '');
        echo json_encode($data);
        return false;
    }

} elseif ($data['action'] == 'edit') {

    $sql = "SELECT prob_id FROM problemas WHERE problema = :problema AND prob_id <> :cod LIMIT 1";
    $res = $conn->prepare($sql);
    $res->bindParam(':problema', $data['problema'], \PDO::PARAM_STR);
    $res->bindParam(':cod', $data['cod'], \PDO::PARAM_INT);
    $res->execute();
    if ($res->rowCount()) {
        $data = [];
        $data['success'] = false; 
        $data['field_id'] = "problema";
        $data['message'] = message('warning', '', trans('MSG_RECORD_EXISTS'), '');
        echo json_encode($data);
        return false;
    }
    
    
    if (!csrf_verify($post)) {
        $data = [];
        $data['success'] = false; 
        $data['message'] = message('warning', 'Ooops!', trans('FORM_ALREADY_SENT'),'');
    
        echo json_encode($data);
        return false;
    }

    $sql = "UPDATE problemas SET 
				problema = :problema, 
				prob_area = NULL, 
				prob_sla = :sla,  
				prob_tipo_1 = :tipo_1, 
				prob_tipo_2 = :tipo_2, 
				prob_tipo_3 = :tipo_3,  
				prob_tipo_4 = :tipo_4,  
				prob_tipo_5 = :tipo_5,  
				prob_tipo_6 = :tipo_6,  
				prob_profile_form = :profile_form,  
				prob_descricao = :descricao, 
				prob_active = :prob_active, 
				prob_area_default = :area_default,
				need_authorization = :need_authorization, 
				card_in_costdash = :card_in_costdash 
            WHERE prob_id = :cod";


    try {
        $res = $conn->prepare($sql);
        $res->bindParam(':problema', $data['problema'], \PDO::PARAM_STR);
        $res->bindParam(':sla', $data['sla'], \PDO::PARAM_INT);
        $res->bindParam(':tipo_1', $data['tipo_1'], \PDO::PARAM_INT);
        $res->bindParam(':tipo_2', $data['tipo_2'], \PDO::PARAM_INT);
        $res->bindParam(':tipo_3', $data['tipo_3'], \PDO::PARAM_INT);
        $res->bindParam(':tipo_4', $data['tipo_4'], \PDO::PARAM_INT);
        $res->bindParam(':tipo_5', $data['tipo_5'], \PDO::PARAM_INT);
        $res->bindParam(':tipo_6', $data['tipo_6'], \PDO::PARAM_INT);
        $res->bindParam(':profile_form', $data['profile_form'], \PDO::PARAM_INT);
        $res->bindParam(':descricao', $data['descricao'], \PDO::PARAM_STR);
        $res->bindParam(':prob_active', $data['prob_active'], \PDO::PARAM_INT);
        $res->bindParam(':area_default', $data['area_default'], \PDO::PARAM_INT);
        $res->bindParam(':need_authorization', $data['need_authorization'], \PDO::PARAM_INT);
        $res->bindParam(':card_in_costdash', $data['card_in_costdash'], \PDO::PARAM_INT);
        $res->bindParam(':cod', $data['cod'], \PDO::PARAM_INT);
        $res->execute();

        $data['success'] = true;

        $sql = "DELETE FROM areas_x_issues WHERE prob_id = :cod";
        try {
            $res = $conn->prepare($sql);
            $res->bindParam(':cod', $data['cod'], \PDO::PARAM_INT);
            $res->execute();
            

            if (!empty($data['area'])) {
                foreach ($data['area'] as $area) {
                    $sql = "INSERT INTO areas_x_issues
                            (
                                area_id, 
                                prob_id, 
                                old_prob_id
                            )
                            VALUES 
                            (
                                :area,
                                :issue,
                                NULL
                            )
                    ";
                    try {
                        $res = $conn->prepare($sql);
                        $res->bindParam("area", $area, \PDO::PARAM_INT);
                        $res->bindParam("issue", $data['cod'], \PDO::PARAM_INT);
                        $res->execute();
                    } catch (\Exception $e) {
                        logDatabaseError($e, __METHOD__);
                    }
                }
            } else {
                $sql = "INSERT INTO areas_x_issues 
                        (
                            area_id, 
                            prob_id, 
                            old_prob_id
                        )
                        VALUES 
                        (
                            NULL, 
                            :issue,
                            NULL
                        )
                ";
                try {
                    $res = $conn->prepare($sql);
                    $res->bindParam("issue", $data['cod'], \PDO::PARAM_INT);
                    $res->execute();
                } catch (\Exception $e) {
                    logDatabaseError($e, __METHOD__);
                }
            }
        } catch (\Exception $e) {
            logDatabaseError($e, __METHOD__);
        }


        $data['message'] = trans('MSG_SUCCESS_EDIT');
        $_SESSION['flash'] = message('success', '', $data['message'], '');  
        echo json_encode($data);
        return false;
    } catch (\Exception $e) {
        logDatabaseError($e, __METHOD__);
        $data = [];
        $data['success'] = false; 
        $data['message'] = trans('MSG_ERR_DATA_UPDATE');
        $_SESSION['flash'] = message('danger', '', $data['message'], '');
        echo json_encode($data);
        return false;
    }

} elseif ($data['action'] == 'delete') {


    $sqlFindPrevention = "SELECT numero FROM ocorrencias WHERE problema = :cod";
    $resFindPrevention = $conn->prepare($sqlFindPrevention);
    $resFindPrevention->bindParam(':cod', $data['cod'], \PDO::PARAM_INT);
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

    if (!csrf_verify($post)) {
        $data = [];
        $data['success'] = false; 
        $data['message'] = message('warning', 'Ooops!', trans('FORM_ALREADY_SENT'),'');
        
        $_SESSION['flash'] = $data['message'];
        echo json_encode($data);
        return false;
    }

    $sql = "DELETE FROM problemas WHERE prob_id = :cod";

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
        $_SESSION['flash'] = message('danger', '', $data['message'], '');
        echo json_encode($data);
        return false;
    }
    
}

echo json_encode($data);