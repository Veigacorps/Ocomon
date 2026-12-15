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

require_once __DIR__ . "/" . "../../includes/classes/ConnectPDO.php";
require_once __DIR__ . "/" . "../../includes/components/html2text-master/vendor/autoload.php";

use includes\classes\ConnectPDO;

$conn = ConnectPDO::getInstance();


/* Configurações globais */
$config = getConfig($conn);

$authorInfo = getUserInfo($conn, $_SESSION['s_uid']);
/* Informações sobre a área solicitante - área do usuário logado */
// $areaInfo = getAreaInfo($conn, $_SESSION['s_area']);
$areaInfo = getAreaInfo($conn, $authorInfo['area_id']);

$pre_filters_string = "";

$_SESSION['s_issue_type_solution_time'] = null;

/* Checa se há configuração de pré-filtros na área solicitante e caso não exista consulta também na configuração global */
if (!empty($areaInfo['use_own_config_cat_chain'] && $areaInfo['use_own_config_cat_chain'])) {
	$pre_filters_string = (!empty($areaInfo['sis_cat_chain_at_opening']) ? $areaInfo['sis_cat_chain_at_opening'] : "");
} elseif (!empty($config['conf_cat_chain_at_opening'])) {
	$pre_filters_string = $config['conf_cat_chain_at_opening'];
}


$totalPreFilters = 0;
$pre_filters_array = [];
if (!empty($pre_filters_string)) {
	$pre_filters_array = explode(',', $pre_filters_string);
	$totalPreFilters = count($pre_filters_array);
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

$post = $_POST;

$erro = false;
$screenNotification = "";
$exception = "";
$data = [];
$data['success'] = true;
$data['message'] = "";
$data['info_messages'] = [];
$data['field_id'] = "";

$data['issue_type'] = treatArrayKeyValue($post, 'issue_type', 'int');
$data['params'] = (isset($post['params']) ? noHtml($post['params']) : "");

$paramPrefix = "amp;";
if (isset($data['params']) && !empty($data['params'])) {
	$data['params'] = str_replace($paramPrefix, "", $data['params']);
}

$data['profile_id'] = "";
$data['prob_descricao'] = "";
$data['area_to_open'] = "";

/* Validações */
if ($totalPreFilters) {
    foreach ($pre_filters_array as $key => $filterSufix) {
        if (empty($post['filter_' . $filterSufix])) {
            $data = [];
            $data['success'] = false; 
            $data['field_id'] = 'filter_' . $filterSufix;
            $data['message'] = message('warning', 'Ooops!', trans('MUST_FILL_ALL_CATEGORIES_FILTERS'),'');
            echo json_encode($data);
            return false;
        }
    }
}



if (empty($data['issue_type'])) {
    $data = [];
    $data['success'] = false; 
    $data['field_id'] = "issue_type";
    $data['message'] = message('warning', 'Ooops!', trans('MSG_EMPTY_DATA'),'');
    echo json_encode($data);
    return false;
}

$areaToOpen = [];
$possibleAreasToOpen = [];
$arrayAreaDynamic = getAreaInDynamicMode($conn, $data['issue_type'], $_SESSION['s_area'], $_SESSION['s_uareas']);

$possibleAreasToOpen = $arrayAreaDynamic['common_areas_btw_issue_and_user'];
$areaToOpen = $arrayAreaDynamic['area_receiver'];
if ($arrayAreaDynamic['many_options']) {
    // $areaToOpen = $arrayAreaDynamic['common_areas_btw_issue_and_user'];
}

$areaToOpenInfo = getAreaInfo($conn, $areaToOpen[0]);
$data['area_to_open'] = $areaToOpenInfo['area_name'];


$script = "";
$hasScript = issueHasScript($conn, $data['issue_type']);
$enduser = issueHasEnduserScript($conn, $data['issue_type']);

if (($_SESSION['s_nivel'] < 3 && $hasScript) || ($enduser)) {
    $script = "<a onClick=\"popup('../../admin/geral/scripts_documentation.php?action=endview&prob=".$data['issue_type']."')\">".trans('TIPS')."</a>";
    $script = "<span id='tip' data-value='" . $data['issue_type'] . "' class='tip-class'>".trans('TIPS')."</span>";
}

try {
    //p.prob_sla
    $sql = "SELECT 
            p.prob_descricao,
            p.prob_profile_form,
            p.need_authorization,
            sla.slas_tempo 
        FROM 
            problemas p
            LEFT JOIN sla_solucao sla on sla.slas_cod = p.prob_sla 
        WHERE 
            prob_id = :issue_type";

    $res = $conn->prepare($sql);
    $res->bindParam(':issue_type', $data['issue_type'], \PDO::PARAM_INT);
    $res->execute();
    if ($res->rowCount()) {
        
        $row = $res->fetch();

        $formattedResponseTime = '<hr><i class="fas fa-clock"></i>&nbsp;'. trans('EXPECTED_RESPONSE_TIME'). ': '.(isset($_SESSION['s_requester_response_time']) && !empty($_SESSION['s_requester_response_time']) ? '<strong>' . slaTimeFormatter($_SESSION['s_requester_response_time']) . " (" . trans('FILTERED_TIME') . ")</strong>" : trans('NOT_DEFINED'));

        $_SESSION['s_issue_type_solution_time'] = (!empty($row['slas_tempo']) ? $row['slas_tempo'] : null);
        $formattedSolutionTime = '<i class="fas fa-clock"></i>&nbsp;'. trans('EXPECTED_SOLUTION_TIME'). ': '.(!empty($row['slas_tempo']) ? '<strong>' . slaTimeFormatter($row['slas_tempo']) . " (" . trans('FILTERED_TIME') . ")</strong>" : trans('NOT_DEFINED'));
        
        $data['profile_id'] = ($row['prob_profile_form'] ?? getDefaultScreenProfile($conn));
        $data['prob_descricao'] = $row['prob_descricao'];
        $data['need_authorization'] = $row['need_authorization'];
        $mainIconClass = '';
        $mainIconClass = 'fas fa-info-circle';
        $beforeScriptIcon = '<hr>';
        $beforeAuthorizationIcon = '<hr>';
        $descriptionPrefix = trans('TYPE_OF_ISSUE_DESCRIPTION') . ':<br/>';
        if (!empty($row['prob_descricao'])) {
            $row['prob_descricao'] = $descriptionPrefix . $row['prob_descricao'];
        } else {
            $row['prob_descricao'] = $descriptionPrefix . trans('NO_INFO_AVAILABLE');
        }

        $textNeedAuthorization = '';
        $needAuthorizationIcon = '';
        $scriptIcon = '';
        if (!empty($data['need_authorization']) && $data['need_authorization'] != 0) {
            $textNeedAuthorization = trans('MSG_ISSUE_TYPE_NEEDS_AUTHORIZATION');
            $mainIconClass = (!empty($mainIconClass) ? $mainIconClass : 'fas fa-info-circle');

            $needAuthorizationIcon = $beforeAuthorizationIcon . ($mainIconClass == 'fas fa-info-circle' ? '' : "<i class='fas fa-info-circle'></i>&nbsp;");
        }

        if (!empty($script)) {
            $mainIconClass = (!empty($mainIconClass) ? $mainIconClass : 'fas fa-hand-point-right');
            $scriptIcon = $beforeScriptIcon . ($mainIconClass == 'fas fa-hand-point-right' ? '' : "<i class='fas fa-hand-point-right'></i>&nbsp;");
        }
        
        $data['info_messages'][] = $row['prob_descricao'];
        $data['info_messages'][] = $formattedResponseTime;
        $data['info_messages'][] = $formattedSolutionTime;
        $data['info_messages'][] = $needAuthorizationIcon . $textNeedAuthorization;
        $data['info_messages'][] = $scriptIcon . $script;

        $fullMessageText = implode("<br/>", array_filter($data['info_messages']));

        $data['description'] = '';
        if (!empty($fullMessageText)) {
            $data['description'] = message('info', '', $fullMessageText, '', '', true, $mainIconClass, 'tip', $data['issue_type'], 'tip-class');
        }

    }
}
catch (\Exception $e) {
    logDatabaseError($e, __METHOD__);
}



echo json_encode($data);
