<?php require_once  __DIR__ . "/" . "../../includes/safe_session.php";
/* Copyright 2026 Flávio Ribeiro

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
$auth = new AuthNew($_SESSION['s_logado'], $_SESSION['s_nivel'], 2, null, 'OR', 1);

use includes\classes\ConnectPDO;
$conn = ConnectPDO::getInstance();

use OcomonApi\Support\WorkTimeCalculator;
use OcomonApi\Support\TicketTimeService;
use OcomonApi\Support\WorktimeUtils;


$wtUtils = new WorktimeUtils($conn);
$holidays = $wtUtils->getHolidays();
$now = date('Y-m-d H:i:s');


$isAdmin = $_SESSION['s_nivel'] == 1;


$imgsPath = "../../includes/imgs/";
$iconFrozen = "<span class='text-oc-teal' title='" . trans('HNT_TIMER_STOPPED') . "'><i class='fas fa-pause fa-lg'></i></span>";
$iconOutOfWorktime = "<span class='text-oc-teal' title='" . trans('HNT_TIMER_OUT_OF_WORKTIME') . "'><i class='fas fa-pause fa-lg'></i></i></span>";
$iconTicketClosed = "<span class='text-oc-teal' title='" . trans('HNT_TICKET_CLOSED') . "'><i class='fas fa-check fa-lg'></i></i></span>";
$config = getConfig($conn);
$percLimit = $config['conf_sla_tolerance']; 
$costField = $config['tickets_cost_field'];


$doneStatus = (int)$config['conf_status_done'];
$doneStatusesArray = array_unique([4, 12, $doneStatus]);
$daysToApprove = $config['conf_time_to_close_after_done'];
$onlyBusinessDays = ($config['conf_only_weekdays_to_count_after_done'] ? true : false);

$hoje_start = date('Y-m-d 00:00:00');
$hoje_end = date('Y-m-d 23:59:59');
$mes_start = date('Y-m-01 00:00:00');
$hoje = date('Y-m-d H:i:s');

$post = $_POST;

$hasParam = false;
$ignoreStatus = true;
$dashboardTerms = [];


$render_custom_fields = (isset($post['render_custom_fields']) ? $post['render_custom_fields']: 1);

foreach ($post as $key => $value) {
    if ($value != '') {
        $hasParam = true;
    }
}

if (!$hasParam) {
    echo message('warning', '', trans('CHOOSE_AT_LEAST_ONE_CRITERIA'), '', '' , 1);
    exit;
}

$terms = "";
$sqlParams = [];
$criteria = array();
$criterText = "";
$badgeClass = "badge badge-info p-2 mb-1";
$badgeClassEmptySearch = "badge badge-danger p-2 mb-1";

$rateLabels = ratingLabels();
$rateClasses = ratingClasses();

$slaIndicatorLabel = [];
$slaIndicatorLabel[1] = trans('SMART_NOT_IDENTIFIED');
$slaIndicatorLabel[2] = trans('SMART_IN_SLA');
$slaIndicatorLabel[3] = trans('SMART_IN_SLA_TOLERANCE');
$slaIndicatorLabel[4] = trans('SMART_OUT_SLA');

$textSlaColumn = [
    'gray-circle.svg' => trans('SMART_NOT_IDENTIFIED'),
    'green-circle.svg' => trans('SMART_IN_SLA'),
    'yellow-circle.svg' => trans('SMART_IN_SLA_TOLERANCE'),
    'red-circle.svg' => trans('SMART_OUT_SLA'),
];

$authorizationTypes = [
    0 => '',
    1 => trans('STATUS_WAITING_AUTHORIZATION'),
    2 => trans('STATUS_AUTHORIZED'),
    3 => trans('STATUS_REFUSED')
];


$fromDashboard = (isset($post['app_from']) && $post['app_from'] == "dashboard" ? true : false);
$fromTicketInfo = (isset($post['app_from']) && $post['app_from'] == "ticket_info" ? true : false);


$aliasAreasFilter = (isset($post['is_requester_area']) && $post['is_requester_area'] ? "ua.AREA" : "o.sistema");

$clients_names = "";
if ($fromDashboard) {

    $render_custom_fields = (isset($post['render_custom_fields']) && !empty($post['render_custom_fields']) ? $post['render_custom_fields'] : "");

    $filter_areas = "";
    $areas_names = "";

    $dashAreasFilter = (isset($post['areas_filter']) && !empty($post['areas_filter']) ? $post['areas_filter'] : "");
    $dashAreasFilterArray = explode(",", $dashAreasFilter);
    $dashAreasFilterArray = array_map('intval', $dashAreasFilterArray);
    $dashAreasFilterArray = array_map('trim', $dashAreasFilterArray);
    $dashAreasFilterArray = array_filter($dashAreasFilterArray);

    $dashAreasFilter = implode(",", $dashAreasFilterArray);

    $u_areas = (!empty($dashAreasFilter) ? $dashAreasFilter : $_SESSION['s_uareas']);

    $array_areas_names = getUserAreasNames($conn, $u_areas);

    foreach ($array_areas_names as $area_name) {
        if (strlen((string)$areas_names))
            $areas_names .= ", ";
        $areas_names .= $area_name;
    }


    $filter_clients = (isset($post['clients_filter']) && !empty($post['clients_filter']) ? $post['clients_filter'] : "");

    $filter_clientes_array = explode(",", $filter_clients);
    $filter_clientes_array = array_map('intval', $filter_clientes_array);
    $filter_clientes_array = array_map('trim', $filter_clientes_array);
    $filter_clientes_array = array_filter($filter_clientes_array);

    $filter_clients = implode(",", $filter_clientes_array);

    if (!empty($filter_clients)) {
        $array_clients_names = getClientsNamesByIds($conn, $filter_clients, true);
        foreach ($array_clients_names as $client_name) {
            if (strlen((string)$clients_names))
                $clients_names .= ", ";
            $clients_names .= $client_name;
        }
    }


} else {
    $filter_clients = "";

    $filter_areas = "";
    $areas_names = "";
    if (isAreasIsolated($conn) && $_SESSION['s_nivel'] != 1) {
        /* Visibilidade isolada entre áreas para usuários não admin */
        $u_areas = $_SESSION['s_uareas'];
        $filter_areas = "1";

        $array_areas_names = getUserAreasNames($conn, $u_areas);

        foreach ($array_areas_names as $area_name) {
            if (strlen((string)$areas_names))
                $areas_names .= ", ";
            $areas_names .= $area_name;
        }
    }
}




// dump($post);
if (isset($post['simpleSearch']) && $post['simpleSearch'] == 1 && empty($post['ticket'])) {
    $_SESSION['flash'] = message('warning', '', trans('MSG_FILL_AT_LEAST_ONE_TICKET_NUMBER'), '');
    print "<script>redirect('./simple_search_to_report.php');</script>";
    exit;
}

/* Para os casos da consulta simples por número do chamado */
if (isset($post['ticket']) && !empty($post['ticket'])) {
    $blockParams = [];
    $blockPlaceholders = "";
    
    $ignoreStatus = false;
    
    $maxNumberOfTickets = 30; /* número máximo de ocorrências para a consulta */
    $tmp = explode(',', (string)$post['ticket']);
    
    $treatValues = array_map('intval', $tmp);
    $ticketIN = "";
    $i = 0;
    foreach ($treatValues as $ticketNumber) {
        if ($i < $maxNumberOfTickets) { /* Limitando a quantidade de chamados da consulta */
            if (strlen((string)$ticketIN)) $ticketIN .= ", ";
            $ticketIN .= $ticketNumber;

            $blockParams[] = $ticketNumber;
            $sqlParams[] = $ticketNumber;
        }
        $i++;
    }
    $blockPlaceholders = implode(',', array_fill(0, count($blockParams), '?'));
    $terms .= " AND o.numero IN ({$blockPlaceholders}) ";
    
    $criterText = trans('TICKET_NUMBER') . ": {$ticketIN}<br />";
    $criteria[] = "<span class='{$badgeClass}'>{$criterText}</span>";
}



$blockParams = [];
$blockPlaceholders = "";

if (isset($post['current_month']) && !empty($post['current_month'])) {
    $date_no_time = date('01/m/Y');
    $data_abertura_from = date('Y-m-01') . " 00:00:00";

    $sqlParams[] = $data_abertura_from;


    $terms .= " AND o.oco_real_open_date >= ? ";
    $criterText = trans('SMART_MIN_DATE_OPENING') . ": " . $date_no_time . "<br />";
    $criteria[] = "<span class='{$badgeClass}'>{$criterText}</span>";

} elseif (isset($post['data_abertura_from']) && !empty($post['data_abertura_from'])) {
    $data_abertura_from = noHtml($post['data_abertura_from']);

    if (!isValidDate($data_abertura_from, 'd/m/Y')) {
        $errorFieldMessage = trans('MSG_ERROR_WRONG_FORMATTED') . ": " . trans('SMART_MIN_DATE_OPENING');
        echo message('warning', '', $errorFieldMessage, '', '' , 1);
        exit;
    }

    $data_abertura_from = $data_abertura_from . " 00:00:00";
    $data_abertura_from = dateDB($data_abertura_from);

    $sqlParams[] = $data_abertura_from;

    $terms .= " AND o.oco_real_open_date >= ? ";
    $criterText = trans('SMART_MIN_DATE_OPENING') . ": " . dateScreen($data_abertura_from, 1) . "<br />";
    $criteria[] = "<span class='{$badgeClass}'>{$criterText}</span>";
}

if (isset($post['data_abertura_to']) && !empty($post['data_abertura_to'])) {
    $data_abertura_to = noHtml($post['data_abertura_to']);

    if (!isValidDate($data_abertura_to, 'd/m/Y')) {
        $errorFieldMessage = trans('MSG_ERROR_WRONG_FORMATTED') . ": " . trans('SMART_MAX_DATE_OPENING');
        echo message('warning', '', $errorFieldMessage, '', '' , 1);
        exit;
    }

    $data_abertura_to = $data_abertura_to . " 23:59:59";
    $data_abertura_to = dateDB($data_abertura_to);

    $sqlParams[] = $data_abertura_to;


    $terms .= " AND o.oco_real_open_date <= ? ";
    $criterText = trans('SMART_MAX_DATE_OPENING') . ": " . dateScreen($data_abertura_to,1) . "<br />";
    $criteria[] = "<span class='{$badgeClass}'>{$criterText}</span>";
}

if (isset($post['no_empty_response']) && $post['no_empty_response'] == 1) {
    $terms .= " AND o.data_atendimento IS NOT null ";
    $criterText = trans('SMART_HAS_FIRST_RESPONSE') ."<br />";
    $criteria[] = "<span class='{$badgeClass}'>{$criterText}</span>";

} elseif (isset($post['empty_response']) && $post['empty_response'] == 1) {
    $terms .= " AND o.data_atendimento IS null AND s.stat_painel <> 3 ";
    $criterText = trans('SMART_HASNT_FIRST_RESPONSE') ."<br />";
    $criteria[] = "<span class='{$badgeClass}'>{$criterText}</span>";

} elseif (isset($post['data_atendimento_from']) && !empty($post['data_atendimento_from'])) {
    $data_atendimento_from = noHtml($post['data_atendimento_from']);

    if (!isValidDate($data_atendimento_from, 'd/m/Y')) {
        $errorFieldMessage = trans('MSG_ERROR_WRONG_FORMATTED') . ": " . trans('SMART_MIN_DATE_FIRST_RESPONSE');
        echo message('warning', '', $errorFieldMessage, '', '' , 1);
        exit;
    }

    $data_atendimento_from = $data_atendimento_from . " 00:00:00";
    $data_atendimento_from = dateDB($data_atendimento_from);

    $sqlParams[] = $data_atendimento_from;

    $terms .= " AND o.data_atendimento >= ? ";
    $criterText = trans('SMART_MIN_DATE_FIRST_RESPONSE') . ": " . dateScreen($data_atendimento_from, 1) . "<br />";
    $criteria[] = "<span class='{$badgeClass}'>{$criterText}</span>";
}
if (isset($post['data_atendimento_to']) && !empty($post['data_atendimento_to'])) {
    $data_atendimento_to = noHtml($post['data_atendimento_to']);

    if (!isValidDate($data_atendimento_to, 'd/m/Y')) {
        $errorFieldMessage = trans('MSG_ERROR_WRONG_FORMATTED') . ": " . trans('SMART_MAX_DATE_FIRST_RESPONSE');
        echo message('warning', '', $errorFieldMessage, '', '' , 1);
        exit;
    }

    $data_atendimento_to = $data_atendimento_to . " 23:59:59";
    $data_atendimento_to = dateDB($data_atendimento_to);

    $sqlParams[] = $data_atendimento_to;

    $terms .= " AND o.data_atendimento <= ? ";
    $criterText = trans('SMART_MAX_DATE_FIRST_RESPONSE') . ": " . dateScreen($data_atendimento_to, 1) . "<br />";
    $criteria[] = "<span class='{$badgeClass}'>{$criterText}</span>";
}


/* Filtro exclusivo para listar chamados em progresso - Dashboard */
if (isset($post['em_progresso']) && !empty($post['em_progresso'])) {
    $terms .= " AND o.status NOT IN (1, 4, 12) AND s.stat_painel in (1) AND o.oco_scheduled = 0 ";
    $criterText = trans('CARDS_IN_PROGRESS') . "<br />";
    $criteria[] = "<span class='{$badgeClass}'>{$criterText}</span>";
}

/* Filtro exclusivo para listar chamados encerrados no mês corrente - Dashboard */
if (isset($post['closed_current_month']) && !empty($post['closed_current_month'])) {
    
    $sqlParams[] = $mes_start;
    $sqlParams[] = $hoje_end;

    $terms .= " AND o.data_fechamento >= ? AND o.data_fechamento <= ? ";
    $criterText = trans('CLOSED_CURRENT_MONTH') . "<br />";
    $criteria[] = "<span class='{$badgeClass}'>{$criterText}</span>";
}

/* Filtro exclusivo para listar a fila aberta de chamados - Dashboard */
if (isset($post['open_queue']) && !empty($post['open_queue'])) {
    $terms .= " AND s.stat_painel in (2) AND o.oco_scheduled = 0 ";
    $criterText = trans('QUEUE_OPEN_FOR_TREAT') . "<br />";
    $criteria[] = "<span class='{$badgeClass}'>{$criterText}</span>";
}

/* Filtro exclusivo para listar chamados agendados - Dashboard */
if (isset($post['scheduled']) && !empty($post['scheduled'])) {
    $terms .= " AND oco_scheduled = 1 ";
    $criterText = trans('QUEUE_SCHEDULED') . "<br />";
    $criteria[] = "<span class='{$badgeClass}'>{$criterText}</span>";
}

/* Filtro exclusivo para listar chamados que estão aguardando avaliação - Dashboard */
if (isset($post['waitingRate']) && !empty($post['waitingRate'])) {
    $dashboardTerms[] = $post['waitingRate'];

    $terms .= " AND tr.ticket IS NOT NULL AND tr.rate IS NULL ";

    $criterText = trans('WAITING_RATE') . "<br />";
    $criteria[] = "<span class='{$badgeClass}'>{$criterText}</span>";
}





if (isset($post['closed']) && $post['closed'] == 1) {
    $terms .= " AND o.data_fechamento IS NOT null ";
    $criterText = trans('CARDS_CLOSED') . "<br />";
    $criteria[] = "<span class='{$badgeClass}'>{$criterText}</span>";

} elseif (isset($post['not_closed']) && $post['not_closed'] == 1) {
    $terms .= " AND s.stat_painel NOT IN (3) AND o.data_fechamento IS null ";
    $criterText = trans('CARDS_NOT_CLOSED') . "<br />";
    $criteria[] = "<span class='{$badgeClass}'>{$criterText}</span>";

} elseif (isset($post['data_fechamento_from']) && !empty($post['data_fechamento_from'])) {
    $data_fechamento_from = noHtml($post['data_fechamento_from']);

    if (!isValidDate($data_fechamento_from, 'd/m/Y')) {
        $errorFieldMessage = trans('MSG_ERROR_WRONG_FORMATTED') . ": " . trans('SMART_MIN_DATE_CLOSURE');
        echo message('warning', '', $errorFieldMessage, '', '' , 1);
        exit;
    }

    $data_fechamento_from = $data_fechamento_from . " 00:00:00";
    $data_fechamento_from = dateDB($data_fechamento_from);

    $sqlParams[] = $data_fechamento_from;

    $terms .= " AND o.data_fechamento >= ? ";
    $criterText = trans('SMART_MIN_DATE_CLOSURE') . ": " . dateScreen($data_fechamento_from, 1) . "<br />";
    $criteria[] = "<span class='{$badgeClass}'>{$criterText}</span>";
}
$data_fechamento_to = "";
if (isset($post['data_fechamento_to']) && !empty($post['data_fechamento_to'])) {

    $data_fechamento_to = noHtml($post['data_fechamento_to']);

    if (!isValidDate($data_fechamento_to, 'd/m/Y')) {
        $errorFieldMessage = trans('MSG_ERROR_WRONG_FORMATTED') . ": " . trans('SMART_MAX_DATE_CLOSURE');
        echo message('warning', '', $errorFieldMessage, '', '' , 1);
        exit;
    }

    $data_fechamento_to = $data_fechamento_to . " 23:59:59";
    $data_fechamento_to = dateDB($data_fechamento_to);

    $sqlParams[] = $data_fechamento_to;

    $terms .= " AND o.data_fechamento <= ? ";
    $criterText = trans('SMART_MAX_DATE_CLOSURE') . ": " . dateScreen($data_fechamento_to, 1) . "<br />";
    $criteria[] = "<span class='{$badgeClass}'>{$criterText}</span>";
}


if (isset($post['auto_close_due_inacticity']) && $post['auto_close_due_inacticity'] == 1) {
    $terms .= " AND te.auto_closed = 1 ";
    $criterText = trans('ONLY_CLOSED_DUE_INACTIVITY') . "<br />";
    $criteria[] = "<span class='{$badgeClass}'>{$criterText}</span>";
}


if (isset($post['no_empty_contact_email']) && $post['no_empty_contact_email'] == 1) {
    $terms .= " AND ( o.contato_email != '' AND o.contato_email IS NOT NULL  ) ";
    $criterText = trans('CONTACT_EMAIL') . ": " . trans('SMART_NOT_EMPTY') . "<br />";
    $criteria[] = "<span class='{$badgeClass}'>{$criterText}</span>";

} elseif (isset($post['no_contact_email']) && $post['no_contact_email'] == 1) {
    $terms .= " AND ( o.contato_email = '' OR o.contato_email IS NULL ) ";
    $criterText = trans('CONTACT_EMAIL') . ": " . trans('SMART_EMPTY') . "<br />";
    $criteria[] = "<span class='{$badgeClass}'>{$criterText}</span>";

} elseif (isset($post['contact_email']) && !empty($post['contact_email'])) {
    
    $sqlParams[] = noHtml($post['contact_email']);
    $terms .= " AND o.contato_email = ? ";
    
    $criterText = trans('CONTACT_EMAIL') . ": " . noHtml($post['contact_email']) . "<br />";
    $criteria[] = "<span class='{$badgeClass}'>{$criterText}</span>";
}





if ($fromDashboard) {

    if (!empty($filter_clients)) {

        $blockParams = [];
        $blockPlaceholders = "";
        $filter_clients_values = explode(",", $filter_clients);
        $blockPlaceholders = implode(",", array_fill(0, count($filter_clients_values), "?"));

        $sqlParams = array_merge($sqlParams, $filter_clients_values);
        // $terms .= " AND o.client in ({$filter_clients}) ";
        $terms .= " AND o.client in ({$blockPlaceholders}) ";
        $criterText = $clients_names;

        $clientLabel = trans('CLIENT');
        
        $criterText = $clientLabel . ": " . $criterText ."<br />";
        $criteria[] = "<span class='{$badgeClass}'>{$criterText}</span>";
    }
    
    
    $criterText = "";

    $blockPlaceholders = "";
    $blockParams = [];

    $areasFilterValues = explode(",", $u_areas);
    $areasFilterValues[] = "-1";
    $blockPlaceholders = implode(",", array_fill(0, count($areasFilterValues), "?"));
    if (empty($post['areas_filter'])) {
        
        if ($isAdmin) {
            $criterText = trans("OCO_SEL_ANY");
        } else {
        
            $sqlParams = array_merge($sqlParams, $areasFilterValues);
            $terms .= " AND " . $aliasAreasFilter . " IN ({$blockPlaceholders}) ";

            $sqlCriter = "SELECT sistema FROM sistemas WHERE sis_id in ({$blockPlaceholders}) ORDER BY sistema";
            $resCriter = $conn->prepare($sqlCriter);
            $resCriter->execute($areasFilterValues);
            foreach ($resCriter->fetchAll() as $rowCriter) {
                if (strlen((string)$criterText)) $criterText .= ", ";
                $criterText .= $rowCriter['sistema'];
            }
            $criterText .= ", " . trans('SMART_EMPTY');
        }
    } else {

        if (!$isAdmin) {
            $sqlParams = array_merge($sqlParams, $areasFilterValues);
            $terms .= " AND " . $aliasAreasFilter . " IN ({$blockPlaceholders}) ";
        } else {

            $areasFilter = (isset($post['areas_filter']) && !empty($post['areas_filter']) ? $post['areas_filter'] : "");
            $areasFilterArray = explode(",", $areasFilter);
            $areasFilterArray = array_map('intval', $areasFilterArray);
            $areasFilterArray = array_map('trim', $areasFilterArray);
            $areasFilterArray = array_filter($areasFilterArray);

            $areasFilter = implode(",", $areasFilterArray);
            $blockPlaceholders = implode(',', array_fill(0, count($areasFilterArray), '?'));
            
            $sqlParams = array_merge($sqlParams, $areasFilterArray);

            $terms .= " AND " . $aliasAreasFilter . " IN ({$blockPlaceholders}) ";
        }

        $sqlCriter = "SELECT sistema FROM sistemas WHERE sis_id in ({$blockPlaceholders}) ORDER BY sistema";
        $resCriter = $conn->prepare($sqlCriter);
        $resCriter->execute($areasFilterValues);
        foreach ($resCriter->fetchAll() as $rowCriter) {
            if (strlen((string)$criterText)) $criterText .= ", ";
            $criterText .= $rowCriter['sistema'];
        }
    }
    

    // $areaLabel = ($_SESSION['s_filter_is_requester_area'] ? trans('REQUESTER_AREA') : trans('SERVICE_AREA'));
    $areaLabel = ($post['is_requester_area'] ? trans('REQUESTER_AREA') : trans('SERVICE_AREA'));
    
    $criterText = $areaLabel . ": " . $criterText ."<br />";
    $criteria[] = "<span class='{$badgeClass}'>{$criterText}</span>";

} else {

    /* Se o isolamento de visibilidade entre áreas estiver habilitado */
    if (!empty($filter_areas)) {

        $uareasValues = explode(',', $u_areas);
        $uareasValues = array_map('intval', $uareasValues);
        $uareasValues = array_map('trim', $uareasValues);
        $uareasValues = array_filter($uareasValues);

        $blockPlaceholders = implode(',', array_fill(0, count($uareasValues), '?'));


        if (isset($post['no_empty_area']) && $post['no_empty_area'] == 1) {
            $terms .= " AND ( o.sistema IN ({$blockPlaceholders}) ) ";

            $sqlParams = array_merge($sqlParams, $uareasValues);
            $criterText = trans('SERVICE_AREA') . ": " . $areas_names . "<br />";
            $criteria[] = "<span class='{$badgeClass}'>{$criterText}</span>";
        
        } elseif (isset($post['no_area']) && $post['no_area'] == 1) {
            $terms .= " AND o.sistema IN (-1, 0) ";
            $criterText = trans('SERVICE_AREA') . ": " . trans('SMART_EMPTY') . "<br />";
            $criteria[] = "<span class='{$badgeClass}'>{$criterText}</span>";
        
        } elseif (isset($post['area']) && !empty($post['area']) && !empty($post['area'][0])) {
            $areaIN = "";
            $blockParams = [];
            foreach ($post['area'] as $area) {
                if (strlen((string)$areaIN)) $areaIN .= ",";
                $areaIN .= (int)$area;

                $blockParams[] = (int)$area;
                $sqlParams[] = (int)$area;
            }

            $blockPlaceholders = implode(',', array_fill(0, count($blockParams), '?'));

            $terms .= " AND o.sistema IN ({$blockPlaceholders}) ";
        
            $criterText = "";
            $sqlCriter = "SELECT sistema FROM sistemas WHERE sis_id in ({$blockPlaceholders}) ORDER BY sistema";
            $resCriter = $conn->prepare($sqlCriter);
            $resCriter->execute($blockParams);
            foreach ($resCriter->fetchAll() as $rowCriter) {
                if (strlen((string)$criterText)) $criterText .= ", ";
                $criterText .= $rowCriter['sistema'];
            }
            $criterText = trans('SERVICE_AREA') . ": " . $criterText ."<br />";
            $criteria[] = "<span class='{$badgeClass}'>{$criterText}</span>";
        } else {
            /* Se nada for informado para a área, então considera apenas as áreas do usuário e chamados sem área definida*/
            
            $blockParams = explode(',', $u_areas);
            $blockParams = array_map('intval', $blockParams);
            $blockParams = array_map('trim', $blockParams);
            $blockParams = array_filter($blockParams);
            
            $blockPlaceholders = implode(',', array_fill(0, count($blockParams), '?'));
            
            $sqlParams = array_merge($sqlParams, $blockParams);
            
            $terms .= " AND o.sistema IN ({$blockPlaceholders}, -1, 0) "; 
            // $terms .= " AND a.sis_id IN ({$u_areas}, -1, 0) "; 
            $criterText = trans('SERVICE_AREA') . ": " . $areas_names . " " . trans('OPERATOR_OR') . " " . trans('SMART_EMPTY') . "<br />";

            $criteria[] = "<span class='{$badgeClass}'>{$criterText}</span>";
        }

    } else

    if (isset($post['no_empty_area']) && $post['no_empty_area'] == 1) {
        $terms .= " AND o.sistema not in (-1, 0) ";
        $criterText = trans('SERVICE_AREA') . ": " . trans('SMART_NOT_EMPTY') . "<br />";
        $criteria[] = "<span class='{$badgeClass}'>{$criterText}</span>";

    } elseif (isset($post['no_area']) && $post['no_area'] == 1) {
        $terms .= " AND o.sistema in (-1, 0) ";
        $criterText = trans('SERVICE_AREA') . ": " . trans('SMART_EMPTY') . "<br />";
        $criteria[] = "<span class='{$badgeClass}'>{$criterText}</span>";

    } elseif (isset($post['area']) && !empty($post['area']) && !empty($post['area'][0])) {

        $areaIN = "";
        $blockParams = [];
        foreach ($post['area'] as $area) {
            if (strlen((string)$areaIN)) $areaIN .= ",";
            $areaIN .= (int)$area;

            $blockParams[] = (int)$area;
            $sqlParams[] = (int)$area;
        }
        $blockPlaceholders = implode(',', array_fill(0, count($blockParams), '?'));
        $terms .= " AND o.sistema IN ({$blockPlaceholders}) ";
        // $terms .= " AND a.sis_id IN ({$areaIN}) ";

        $criterText = "";
        $sqlCriter = "SELECT sistema FROM sistemas WHERE sis_id in ({$blockPlaceholders}) ORDER BY sistema";
        $resCriter = $conn->prepare($sqlCriter);
        $resCriter->execute($blockParams);
        foreach ($resCriter->fetchAll() as $rowCriter) {
            if (strlen((string)$criterText)) $criterText .= ", ";
            $criterText .= $rowCriter['sistema'];
        }
        $criterText = trans('SERVICE_AREA') . ": " . $criterText ."<br />";
        $criteria[] = "<span class='{$badgeClass}'>{$criterText}</span>";
    }

}



/* Filtro por Área Solicitante */
if (isset($post['requester_area']) && !empty($post['requester_area'])) {
    $criterText = "";

    $requesterArea = array_map('intval', $post['requester_area']);

    $blockPlaceholders = implode(',', array_fill(0, count($requesterArea), '?'));
    
    $sqlParams = array_merge($sqlParams, $requesterArea);
    // $requesterAreaIN = implode(",", $requesterArea);
    $terms .= " AND asol.sis_id IN ({$blockPlaceholders}) ";

    $requestAreas = getAreas($conn, 0, 1, null, $requesterArea);
    $arrayCriterRequestAreasNames = [];
    foreach ($requestAreas as $requestArea) {
        $arrayCriterRequestAreasNames[] = $requestArea['sistema'];
    }
    
    $criterText = trans('REQUESTER_AREA') . ": " . implode(", ", $arrayCriterRequestAreasNames) ."<br />";
    $criteria[] = "<span class='{$badgeClass}'>{$criterText}</span>";
}



/* Filtro por Cliente */
if (isset($post['no_empty_client']) && $post['no_empty_client'] == 1) {
    $terms .= " AND ( o.client IS NOT NULL ) ";
    $criterText = trans('CLIENT') . ": " . trans('SMART_NOT_EMPTY') . "<br />";
    $criteria[] = "<span class='{$badgeClass}'>{$criterText}</span>";

} elseif (isset($post['no_client']) && $post['no_client'] == 1) {
    $terms .= " AND ( o.client IS NULL) ";
    $criterText = trans('CLIENT') . ": " . trans('SMART_EMPTY') . "<br />";
    $criteria[] = "<span class='{$badgeClass}'>{$criterText}</span>";

} elseif (isset($post['client']) && !empty($post['client'])) {
    $clientIN = "";
    $blockParams = [];
    foreach ($post['client'] as $client) {
        if (strlen((string)$clientIN)) $clientIN .= ",";
        $clientIN .= (int)$client;

        $blockParams[] = (int)$client;
        $sqlParams[] = (int)$client;
    }
    $blockPlaceholders = implode(',', array_fill(0, count($blockParams), '?'));
    $terms .= " AND o.client IN ({$blockPlaceholders}) ";

    $criterText = "";
    $sqlCriter = "SELECT nickname FROM clients WHERE id in ({$blockPlaceholders}) ORDER BY nickname";
    $resCriter = $conn->prepare($sqlCriter);
    $resCriter->execute($blockParams);
    foreach ($resCriter->fetchAll() as $rowCriter) {
        if (strlen((string)$criterText)) $criterText .= ", ";
        $criterText .= $rowCriter['nickname'];
    }
    $criterText = trans('CLIENT') . ": " . $criterText ."<br />";
    $criteria[] = "<span class='{$badgeClass}'>{$criterText}</span>";
}




/* Filtro por tipo de solicitação */
if (isset($post['no_empty_problema']) && $post['no_empty_problema'] == 1) {
    $terms .= " AND ( o.problema != '-1' AND o.problema != '0' ) ";
    $criterText = trans('ISSUE_TYPE') . ": " . trans('SMART_NOT_EMPTY') . "<br />";
    $criteria[] = "<span class='{$badgeClass}'>{$criterText}</span>";

} elseif (isset($post['no_problema']) && $post['no_problema'] == 1) {
    $terms .= " AND ( o.problema = '-1' OR o.problema = '0') ";
    $criterText = trans('ISSUE_TYPE') . ": " . trans('SMART_EMPTY') . "<br />";
    $criteria[] = "<span class='{$badgeClass}'>{$criterText}</span>";

} elseif (isset($post['problema']) && !empty($post['problema'])) {
    $probIN = "";
    $blockParams = [];
    foreach ($post['problema'] as $problema) {
        if (strlen((string)$probIN)) $probIN .= ",";
        $probIN .= (int)$problema;

        $blockParams[] = (int)$problema;
        $sqlParams[] = (int)$problema;
    }
    $blockPlaceholders = implode(',', array_fill(0, count($blockParams), '?'));
    $terms .= " AND o.problema IN ({$blockPlaceholders}) ";

    $criterText = "";
    $sqlCriter = "SELECT problema FROM problemas WHERE prob_id in ({$blockPlaceholders}) ORDER BY problema";
    $resCriter = $conn->prepare($sqlCriter);
    $resCriter->execute($blockParams);
    foreach ($resCriter->fetchAll() as $rowCriter) {
        if (strlen((string)$criterText)) $criterText .= ", ";
        $criterText .= $rowCriter['problema'];
    }
    $criterText = trans('ISSUE_TYPE') . ": " . $criterText ."<br />";
    $criteria[] = "<span class='{$badgeClass}'>{$criterText}</span>";
}


/* Unidades */
if (isset($post['no_empty_unidade']) && $post['no_empty_unidade'] == 1) {
    $terms .= " AND ( o.instituicao != '-1' AND o.instituicao != '0' AND o.instituicao IS NOT NULL ) ";
    $criterText = trans('COL_UNIT') . ": " . trans('SMART_NOT_EMPTY') . "<br />";
    $criteria[] = "<span class='{$badgeClass}'>{$criterText}</span>";

} elseif (isset($post['no_unidade']) && $post['no_unidade'] == 1) {
    $terms .= " AND ( o.instituicao = '-1' OR o.instituicao = '0' OR o.instituicao IS NULL ) ";
    $criterText = trans('COL_UNIT') . ": " . trans('SMART_EMPTY') . "<br />";
    $criteria[] = "<span class='{$badgeClass}'>{$criterText}</span>";

} elseif (isset($post['unidade']) && !empty($post['unidade'])) {
    $unitIN = "";
    $blockParams = [];
    if (is_array($post['unidade'])) {
        foreach ($post['unidade'] as $unidade) {
            if (strlen((string)$unitIN)) $unitIN .= ",";
            $unitIN .= (int)$unidade;

            $blockParams[] = (int)$unidade;
            $sqlParams[] = (int)$unidade;
        }
    } else {
        $unitIN = $post['unidade'];
        $blockParams[] = $post['unidade'];
        $sqlParams[] = $post['unidade'];
    }

    $blockPlaceholders = implode(',', array_fill(0, count($blockParams), '?'));
    $terms .= " AND o.instituicao IN ({$blockPlaceholders}) ";

    $criterText = "";
    $sqlCriter = "SELECT inst_nome FROM instituicao WHERE inst_cod in ({$blockPlaceholders}) ORDER BY inst_nome";
    $resCriter = $conn->prepare($sqlCriter);
    $resCriter->execute($blockParams);
    foreach ($resCriter->fetchAll() as $rowCriter) {
        if (strlen((string)$criterText)) $criterText .= ", ";
        $criterText .= $rowCriter['inst_nome'];
    }
    $criterText = trans('COL_UNIT') . ": " . $criterText ."<br />";
    $criteria[] = "<span class='{$badgeClass}'>{$criterText}</span>";
}



if (isset($post['no_empty_etiqueta']) && $post['no_empty_etiqueta'] == 1) {
    $terms .= " AND ( o.equipamento != '-1' AND o.equipamento != '0' AND o.equipamento IS NOT NULL AND o.equipamento != '' ) ";
    $criterText = trans('ASSET_TAG') . ": " . trans('SMART_NOT_EMPTY') . "<br />";
    $criteria[] = "<span class='{$badgeClass}'>{$criterText}</span>";

} elseif (isset($post['no_etiqueta']) && $post['no_etiqueta'] == 1) {
    $terms .= " AND ( o.equipamento = '-1' OR o.equipamento = '0' OR o.equipamento IS NULL OR o.equipamento = '' ) ";
    $criterText = trans('ASSET_TAG') . ": " . trans('SMART_EMPTY') . "<br />";
    $criteria[] = "<span class='{$badgeClass}'>{$criterText}</span>";

} elseif (isset($post['etiqueta']) && !empty($post['etiqueta'])) {
    
    $tmp = explode(',', (string)$post['etiqueta']);
    $treatValues = array_map('noHtml', $tmp);
    $tagIN = "";
    $blockParams = [];
    foreach ($treatValues as $tag) {
        if (strlen((string)$tagIN)) $tagIN .= ", ";
        $tag = trim($tag);
        $tagIN .= "'{$tag}'";

        $blockParams[] = $tag;
        $sqlParams[] = $tag;
    }
    $blockPlaceholders = implode(',', array_fill(0, count($blockParams), '?'));
    $terms .= " AND o.equipamento IN ({$blockPlaceholders}) ";
    
    $criterText = trans('ASSET_TAG') . ": {$tagIN}<br />";
    $criteria[] = "<span class='{$badgeClass}'>{$criterText}</span>";
}


if (isset($post['no_empty_departamento']) && $post['no_empty_departamento'] == 1) {
    $terms .= " AND ( o.local != '-1' AND o.local != '0' AND o.local IS NOT NULL AND o.local != '') ";
    $criterText = trans('DEPARTMENT') . ": " . trans('SMART_NOT_EMPTY') . "<br />";
    $criteria[] = "<span class='{$badgeClass}'>{$criterText}</span>";

} elseif (isset($post['no_departamento']) && $post['no_departamento'] == 1) {
    $terms .= " AND ( o.local = '-1' OR o.local = '0' OR o.local IS NULL OR o.local = '' ) ";
    $criterText = trans('DEPARTMENT') . ": " . trans('SMART_EMPTY') . "<br />";
    $criteria[] = "<span class='{$badgeClass}'>{$criterText}</span>";

} elseif (isset($post['departamento']) && !empty($post['departamento'])) {
    $localIN = "";
    $blockParams = [];
    foreach ($post['departamento'] as $departamento) {
        if (strlen((string)$localIN)) $localIN .= ",";
        $localIN .= (int)$departamento;

        $blockParams[] = (int)$departamento;
        $sqlParams[] = (int)$departamento;
    }
    $blockPlaceholders = implode(',', array_fill(0, count($blockParams), '?'));
    $terms .= " AND o.local IN ({$blockPlaceholders}) ";

    $criterText = "";
    $sqlCriter = "SELECT local FROM localizacao WHERE loc_id in ({$blockPlaceholders}) ORDER BY local";
    $resCriter = $conn->prepare($sqlCriter);
    $resCriter->execute($blockParams);
    foreach ($resCriter->fetchAll() as $rowCriter) {
        if (strlen((string)$criterText)) $criterText .= ", ";
        $criterText .= $rowCriter['local'];
    }
    $criterText = trans('DEPARTMENT') . ": " . $criterText ."<br />";
    $criteria[] = "<span class='{$badgeClass}'>{$criterText}</span>";
}


if (isset($post['end_user_only']) && $post['end_user_only'] == 1) {
    $terms .= " AND ua.nivel = '3' ";
    $criterText = trans('SMART_OPENING_USER_TYPE') . ": " . trans('SMART_ONLY_BY_ENDUSER') . "<br />";
    $criteria[] = "<span class='{$badgeClass}'>{$criterText}</span>";

} elseif (isset($post['no_end_user']) && $post['no_end_user'] == 1) {
    $terms .= " AND ua.nivel in (1,2) ";
    $criterText = trans('SMART_OPENING_USER_TYPE') . ": " . trans('SMART_ONLY_BY_TECHNITIANS') . "<br />";
    $criteria[] = "<span class='{$badgeClass}'>{$criterText}</span>";

} elseif (isset($post['aberto_por']) && !empty($post['aberto_por'])) {
    $abertoPorIN = "";
    $blockParams = [];
    foreach ($post['aberto_por'] as $aberto_por) {
        if (strlen((string)$abertoPorIN)) $abertoPorIN .= ",";
        $abertoPorIN .= (int)$aberto_por;

        $blockParams[] = (int)$aberto_por;
        $sqlParams[] = (int)$aberto_por;
    }
    $blockPlaceholders = implode(',', array_fill(0, count($blockParams), '?'));
    $terms .= " AND o.aberto_por IN ({$blockPlaceholders}) ";

    $criterText = "";
    $sqlCriter = "SELECT nome FROM usuarios WHERE user_id in ({$blockPlaceholders}) ORDER BY nome";
    $resCriter = $conn->prepare($sqlCriter);
    $resCriter->execute($blockParams);
    foreach ($resCriter->fetchAll() as $rowCriter) {
        if (strlen((string)$criterText)) $criterText .= ", ";
        $criterText .= $rowCriter['nome'];
    }
    $criterText = trans('REQUESTER') . ": " . $criterText ."<br />";
    $criteria[] = "<span class='{$badgeClass}'>{$criterText}</span>";
}


if (isset($post['operator']) && !empty($post['operator'])) {
    $dashboardTerms[] = $post['operator'];
    $operatorIN = "";
    $blockParams = [];
    foreach ($post['operator'] as $operator) {
        if (strlen((string)$operatorIN)) $operatorIN .= ",";
        $operatorIN .= (int)$operator;

        $blockParams[] = (int)$operator;
        // $sqlParams[] = (int)$operator;
    }
    $blockPlaceholders = implode(',', array_fill(0, count($blockParams), '?'));

    $criterText = "";
    $sqlCriter = "SELECT nome FROM usuarios WHERE user_id in ({$blockPlaceholders}) ORDER BY nome";
    $resCriter = $conn->prepare($sqlCriter);
    $resCriter->execute($blockParams);
    foreach ($resCriter->fetchAll() as $rowCriter) {
        if (strlen((string)$criterText)) $criterText .= ", ";
        $criterText .= $rowCriter['nome'];
    }
    $criterText = trans('SMART_OPERATOR') . ": " . $criterText ."<br />";
    $criteria[] = "<span class='{$badgeClass}'>{$criterText}</span>";
}


if (isset($post['prioridade']) && !empty($post['prioridade'])) {
    $prioridadeIN = "";
    $blockParams = [];
    foreach ($post['prioridade'] as $prioridade) {
        if (strlen((string)$prioridadeIN)) $prioridadeIN .= ",";
        $prioridadeIN .= (int)$prioridade;

        $blockParams[] = (int)$prioridade;
        $sqlParams[] = (int)$prioridade;
    }
    $blockPlaceholders = implode(',', array_fill(0, count($blockParams), '?'));
    $terms .= " AND o.oco_prior IN ({$blockPlaceholders}) ";

    $criterText = "";
    $sqlCriter = "SELECT pr_desc FROM prior_atend WHERE pr_cod in ({$blockPlaceholders}) ORDER BY pr_desc";
    $resCriter = $conn->prepare($sqlCriter);
    $resCriter->execute($blockParams);
    foreach ($resCriter->fetchAll() as $rowCriter) {
        if (strlen((string)$criterText)) $criterText .= ", ";
        $criterText .= $rowCriter['pr_desc'];
    }
    $criterText = trans('COL_PRIORITY') . ": " . $criterText ."<br />";
    $criteria[] = "<span class='{$badgeClass}'>{$criterText}</span>";
}

/* Status do chamado */
$ignoreFreezeStatusesArray = array_unique([4, 12, $doneStatus]);
$ignoreFreezeStatuses = implode(',', $ignoreFreezeStatusesArray);

if (isset($post['time_freeze_status_only']) && $post['time_freeze_status_only'] == 1) {
    $terms .= " AND s.stat_time_freeze = 1 AND s.stat_id NOT IN ({$ignoreFreezeStatuses}) "; /* desconsidera os status fixos de encerramento e cancelamento */
    $criterText = trans('SMART_NOT_CLOSED_PAUSED_STATUS') . "<br />";
    $criteria[] = "<span class='{$badgeClass}'>{$criterText}</span>";

} elseif (isset($post['no_time_freeze_status']) && $post['no_time_freeze_status'] == 1) {
    $terms .= " AND s.stat_time_freeze = 0 AND s.stat_id NOT IN {$ignoreFreezeStatuses}) ";
    $criterText = trans('SMART_NOT_CLOSED_RUNNING_STATUS') . "<br />";
    $criteria[] = "<span class='{$badgeClass}'>{$criterText}</span>";

} elseif (isset($post['status']) && !empty($post['status'])) {
    $ignoreStatus = false;
    $statusIN = "";
    $blockParams = [];
    foreach ($post['status'] as $status) {
        if (strlen((string)$statusIN)) $statusIN .= ",";
        $statusIN .= (int)$status;

        $blockParams[] = (int)$status;
        $sqlParams[] = (int)$status;
    }
    $blockPlaceholders = implode(',', array_fill(0, count($blockParams), '?'));
    $terms .= " AND o.status IN ({$blockPlaceholders}) ";

    $criterText = "";
    $sqlCriter = "SELECT status FROM status WHERE stat_id in ({$blockPlaceholders}) ORDER BY status";
    $resCriter = $conn->prepare($sqlCriter);
    $resCriter->execute($blockParams);
    foreach ($resCriter->fetchAll() as $rowCriter) {
        if (strlen((string)$criterText)) $criterText .= ", ";
        $criterText .= $rowCriter['status'];
    }
    $criterText = trans('COL_STATUS') . ": " . $criterText ."<br />";
    $criteria[] = "<span class='{$badgeClass}'>{$criterText}</span>";
}



$limitToHavingCost = false;
/* Filtro por status de autorização do atendimento */
if (isset($post['totalCostNotRejected']) && $post['totalCostNotRejected'] == 1) {
    $terms .= " AND ( o.authorization_status <> 3 OR o.authorization_status IS NULL ) ";
    $criterText = trans('AUTHORIZATION_STATUS') . ": " . trans('WITHOUT_AUTHORIZATION_REFUSE') . "<br />";
    $criteria[] = "<span class='{$badgeClass}'>{$criterText}</span>";

    $limitToHavingCost = true;

} elseif (isset($post['totalCostRejected']) && $post['totalCostRejected'] == 1) {
    $terms .= " AND o.authorization_status = 3 ";
    $criterText = trans('AUTHORIZATION_STATUS') . ": " . trans('WITH_AUTHORIZATION_REFUSED') . "<br />";
    $criteria[] = "<span class='{$badgeClass}'>{$criterText}</span>";

    $limitToHavingCost = true;

} elseif (isset($post['no_empty_authorization_status']) && $post['no_empty_authorization_status'] == 1) {
    $terms .= " AND ( o.authorization_status IS NOT NULL ) ";
    $criterText = trans('AUTHORIZATION_STATUS') . ": " . trans('SMART_NOT_EMPTY') . "<br />";
    $criteria[] = "<span class='{$badgeClass}'>{$criterText}</span>";

    $limitToHavingCost = true;

} elseif (isset($post['no_authorization_status']) && $post['no_authorization_status'] == 1) {
    $terms .= " AND ( o.authorization_status IS NULL) ";
    $criterText = trans('AUTHORIZATION_STATUS') . ": " . trans('SMART_EMPTY') . "<br />";
    $criteria[] = "<span class='{$badgeClass}'>{$criterText}</span>";

    $limitToHavingCost = true;

} elseif (isset($post['authorization_status']) && !empty($post['authorization_status'])) {
    
    $criterText = "";

    $treatedAuthorizationStatus = array_map('intval', $post['authorization_status']);
    
    $authorizationIn = "";
    $blockParams = [];
    foreach ($treatedAuthorizationStatus as $authorization_status) {
        if (strlen((string)$authorizationIn)) $authorizationIn .= ",";
        $authorizationIn .= $authorization_status;

        $blockParams[] = $authorization_status;
        $sqlParams[] = $authorization_status;

        if (strlen((string)$criterText)) $criterText .= ", ";
        $criterText .= $authorizationTypes[$authorization_status];
    }
    $blockPlaceholders = implode(',', array_fill(0, count($blockParams), '?'));
    $terms .= " AND o.authorization_status IN ({$blockPlaceholders}) ";

    $criterText = trans('AUTHORIZATION_STATUS') . ": " . $criterText ."<br />";
    $criteria[] = "<span class='{$badgeClass}'>{$criterText}</span>";

    $limitToHavingCost = true;
}

if ($limitToHavingCost && $fromDashboard) {
    /* Se a consulta for a partir do dashboard, Limitará os resultados a apenas chamados que tenham custo definido */
    $costFieldInfo = getCustomFields($conn, $costField);
    $post['no_empty_' . $costFieldInfo['field_name']] = 1;
}


/* Exibição dos critérios para Avaliação do chamado */
if (isset($post['no_empty_rate']) && !empty($post['no_empty_rate'])) {

    $criterText = trans('SMART_ONLY_RATED') . "<br />";
    $criteria[] = "<span class='{$badgeClass}'>{$criterText}</span>";
    $terms .= " ";
} elseif (isset($post['no_rate']) && !empty($post['no_rate'])) {

    $criterText = trans('SMART_ONLY_NOT_RATED') . "<br />";
    $criteria[] = "<span class='{$badgeClass}'>{$criterText}</span>";
    $terms .= " ";
} elseif (isset($post['rate']) && !empty($post['rate'])) {
    $criterText = "";
    foreach ($post['rate'] as $res) {
        
        if (array_key_exists($res, $rateLabels)) {
            if (strlen((string)$criterText)) $criterText .= ", ";
            $criterText .= $rateLabels[$res];
        }
        
    }

    $criterText = trans('SERVICE_RATE') . ": " . $criterText ."<br />";
    $criteria[] = "<span class='{$badgeClass}'>{$criterText}</span>";
    $terms .= " ";
} 




/* Exibição dos critérios sobre filtro de recursos */
if (isset($post['no_empty_resources']) && !empty($post['no_empty_resources'])) {

    $criterText = trans('SMART_ONLY_WITH_RESOURCES') . "<br />";
    $criteria[] = "<span class='{$badgeClass}'>{$criterText}</span>";
    $terms .= " ";
} elseif (isset($post['no_resources']) && !empty($post['no_resources'])) {

    $criterText = trans('SMART_ONLY_WITHOUT_RESOURCES') . "<br />";
    $criteria[] = "<span class='{$badgeClass}'>{$criterText}</span>";
    $terms .= " ";
} elseif (isset($post['resources']) && !empty($post['resources'])) {
    $criterText = "";

    $treatedPostResources = array_map('intval', $post['resources']);
    foreach ($treatedPostResources as $res) {
        if (strlen((string)$criterText)) $criterText .= ", ";

        $modelInfo = getAssetsModels($conn, $res);
        $modelText = $modelInfo['tipo'] . ' ' . $modelInfo['fabricante'] . ' ' . $modelInfo['modelo'];
        $criterText .= $modelText;
    }

    $criterText = trans('RESOURCES') . ": " . $criterText ."<br />";
    $criteria[] = "<span class='{$badgeClass}'>{$criterText}</span>";
    $terms .= " ";
} 




if (isset($post['response_sla']) && !empty($post['response_sla'])) {
    $criterText = "";

    $treatedPostResponseSla = array_map('intval', $post['response_sla']);

    foreach ($treatedPostResponseSla as $res) {
        
        if (array_key_exists($res, $slaIndicatorLabel)) {
            if (strlen((string)$criterText)) $criterText .= ", ";
            $criterText .= $slaIndicatorLabel[$res];
        }
    }

    $criterText = trans('RESPONSE_SLA') . ": " . $criterText ."<br />";
    $criteria[] = "<span class='{$badgeClass}'>{$criterText}</span>";
    $terms .= " ";
} 
if (isset($post['solution_sla']) && !empty($post['solution_sla'])) {
    $criterText = "";

    $treatedPostSolutionSla = array_map('intval', $post['solution_sla']);

    foreach ($treatedPostSolutionSla as $res) {
        
        if (array_key_exists($res, $slaIndicatorLabel)) {
            if (strlen((string)$criterText)) $criterText .= ", ";
            $criterText .= $slaIndicatorLabel[$res];
        }
        
    }

    $criterText = trans('SOLUTION_SLA') . ": " . $criterText ."<br />";
    $criteria[] = "<span class='{$badgeClass}'>{$criterText}</span>";
    $terms .= " ";
} 

/* Canais de solicitação - Opening Channels */
if (isset($post['open_channels_only']) && !empty($post['open_channels_only'])) {
    $channels = getChannels($conn, null, 'open');
    $channelIN = "";
    $blockParams = [];
    foreach ($channels as $channel) {
        if (strlen((string)$channelIN)) $channelIN .= ",";
        $channelIN .= $channel['id'];

        $blockParams[] = (int)$channel['id'];
        $sqlParams[] = (int)$channel['id'];
    }
    $blockPlaceholders = implode(',', array_fill(0, count($blockParams), '?'));

    $terms .= " AND o.oco_channel IN ({$blockPlaceholders}) ";

    $criterText = trans('SMART_ONLY_OPEN_CHANNELS');
    $criterText = trans('OPENING_CHANNEL') . ": " . $criterText ."<br />";
    $criteria[] = "<span class='{$badgeClass}'>{$criterText}</span>";

} elseif (isset($post['system_channels_only']) && !empty($post['system_channels_only'])) { 
    $channels = getChannels($conn, null, 'restrict');
    $channelIN = "";
    $blockParams = [];
    foreach ($channels as $channel) {
        if (strlen((string)$channelIN)) $channelIN .= ",";
        $channelIN .= $channel['id'];

        $blockParams[] = (int)$channel['id'];
        $sqlParams[] = (int)$channel['id'];
    }
    $blockPlaceholders = implode(',', array_fill(0, count($blockParams), '?'));

    $terms .= " AND o.oco_channel IN ({$blockPlaceholders}) ";

    $criterText = trans('SMART_ONLY_SYSTEM_CHANNELS');
    $criterText = trans('OPENING_CHANNEL') . ": " . $criterText ."<br />";
    $criteria[] = "<span class='{$badgeClass}'>{$criterText}</span>";

} elseif (isset($post['channel']) && !empty($post['channel'])) {
    $channelIN = "";
    $blockParams = [];

    $treatedPostChannels = array_map('intval', $post['channel']);

    foreach ($treatedPostChannels as $channel) {
        if (strlen((string)$channelIN)) $channelIN .= ",";
        $channelIN .= $channel;

        $blockParams[] = (int)$channel;
        $sqlParams[] = (int)$channel;
    }
    $blockPlaceholders = implode(',', array_fill(0, count($blockParams), '?'));
    $terms .= " AND o.oco_channel IN ({$blockPlaceholders}) ";

    $criterText = "";
    $sqlCriter = "SELECT name FROM channels WHERE id in ({$blockPlaceholders}) ORDER BY name";
    $resCriter = $conn->prepare($sqlCriter);
    $resCriter->execute($blockParams);
    foreach ($resCriter->fetchAll() as $rowCriter) {
        if (strlen((string)$criterText)) $criterText .= ", ";
        $criterText .= $rowCriter['name'];
    }
    $criterText = trans('OPENING_CHANNEL') . ": " . $criterText ."<br />";
    $criteria[] = "<span class='{$badgeClass}'>{$criterText}</span>";
}



$tagTerms = "";
$includedTags = [];
$excludedTags = [];
$searchAgainst = [];
/* Tags obrigatórias */
if (isset($post['has_tags']) && !empty($post['has_tags'])) {
    $input_tagsIN = "";
    $criterText = "";

    $mustHave = '';
    $mustHaveText = '('. trans('AT_LEAST_TAGS') .')';

    
    if (isset($post['must_have_tags']) && !empty($post['must_have_tags'])) {
        $mustHave = '+';
        $mustHaveText = '('. trans('MUST_HAVE_TAGS') .')';
    }
    
    if (!is_array($post['has_tags'])) {
        $singleTag = noHtml($post['has_tags']);

        $includedTags[] = $singleTag;
        
        $input_tagsIN .= "+\"$singleTag\"";
        $criterText .= $singleTag;
    } else {

        $treatedPostHastags = array_map('noHtml', $post['has_tags']);

        foreach ($treatedPostHastags as $input_tag) {

            $includedTags[] = $input_tag;


            if (strlen((string)$input_tagsIN)) $input_tagsIN .= " ";
            $input_tagsIN .= "{$mustHave}\"$input_tag\"";
    
            if (strlen((string)$criterText)) $criterText .= ", ";
            $criterText .= $input_tag;
        }
    }
    
    /* Tags de inclusão */
    foreach ($includedTags as $includedTag) {
        $cleanIncludedTag = str_replace('"', '', $includedTag);
        
        if (isset($post['must_have_tags']) && !empty($post['must_have_tags'])) {
            $searchAgainst[] = '+"' . $cleanIncludedTag . '"';
        } else {
            $searchAgainst[] = '"' . $cleanIncludedTag . '"';
        }
    }

    $tagTerms .= $input_tagsIN;

    $criterText = trans('INPUT_TAGS') . " {$mustHaveText}: " . $criterText ."<br />";
    $criteria[] = "<span class='{$badgeClass}'>{$criterText}</span>";


    /* Tags de exclusão - Só será aplicada se existir o filtro de tag obrigatória*/
    if (isset($post['exclude_tags']) && !empty($post['exclude_tags'])) {
        $input_tagsIN = "";
        $criterText = "";

        $treatedPostExcludetags = array_map('noHtml', $post['exclude_tags']);

        foreach ($treatedPostExcludetags as $input_tag) {

            $excludedTags[] = $input_tag;

            if (strlen((string)$input_tagsIN)) $input_tagsIN .= " ";
            $input_tagsIN .= "-\"$input_tag\"";

            if (strlen((string)$criterText)) $criterText .= ", ";
            $criterText .= $input_tag;
        }
        $tagTerms .= " " . $input_tagsIN;


        // Tags de exclusão
        foreach ($excludedTags as $excludedTag) {
            $cleanExcludedTag = str_replace('"', '', $excludedTag);
            $searchAgainst[] = '-"' . $cleanExcludedTag . '"';
        }

        $criterText = trans('INPUT_TAGS_EXCLUDED') . ": " . $criterText ."<br />";
        $criteria[] = "<span class='{$badgeClass}'>{$criterText}</span>";
    }
}
if (count($includedTags) > 0) {

    $stringAgainst = implode(' ', $searchAgainst);
    $sqlParams[] = $stringAgainst;

    $terms .= " AND MATCH(oco_tag) AGAINST(? IN BOOLEAN MODE)";
    if ($fromTicketInfo) {
        /* Se for a partir de um chamado, mostrar Apenas dos últimos 6 meses */
        $criteria[] = "<span class='{$badgeClass}'>". trans('LAST_6_MONTHS') ."</span>";
        
        $sqlParams[] = $hoje;
        $terms .= " AND o.data_abertura >= DATE_SUB(?, INTERVAL 6 MONTH) ";
    }
}



if (isset($post['only_relatives']) && !empty($post['only_relatives'])) {

    $criterText = trans('SMART_ONLY_WITH_TICKETS_REFERENCED') . "<br />";
    $criteria[] = "<span class='{$badgeClass}'>{$criterText}</span>";
    $terms .= " ";
} elseif (isset($post['no_relatives']) && !empty($post['no_relatives'])) {

    $criterText = trans('SMART_ONLY_WITHOUT_TICKETS_REFERENCED') . "<br />";
    $criteria[] = "<span class='{$badgeClass}'>{$criterText}</span>";
    $terms .= " ";
} 


if (isset($post['never_rejected']) && !empty($post['never_rejected'])) {

    $criterText = trans('NEVER_REJECTED') . "<br />";
    $criteria[] = "<span class='{$badgeClass}'>{$criterText}</span>";
    $terms .= " ";
} elseif (isset($post['has_been_rejected']) && !empty($post['has_been_rejected'])) {

    $criterText = trans('HAS_BEEN_REJECTED') . "<br />";
    $criteria[] = "<span class='{$badgeClass}'>{$criterText}</span>";
    $terms .= " ";
} 


if (isset($post['only_attachments']) && !empty($post['only_attachments'])) {

    $criterText = trans('ONLY_TICKETS_WITH_ATTACHMENTS') . "<br />";
    $criteria[] = "<span class='{$badgeClass}'>{$criterText}</span>";
    $terms .= " ";
} elseif (isset($post['no_attachments']) && !empty($post['no_attachments'])) {

    $criterText = trans('ONLY_TICKETS_WITHOUT_ATTACHMENTS') . "<br />";
    $criteria[] = "<span class='{$badgeClass}'>{$criterText}</span>";
    $terms .= " ";
} 




/* Controle para evitar consultas sem critérios relevantes fora do dashboard */
if (empty(trim($terms)) && empty($dashboardTerms)) {
    $criterText = trans('SMART_WITHOUT_SEARCH_CRITERIA') . "<br />";
    $criteria[] = "<span class='{$badgeClassEmptySearch}'>{$criterText}</span>";

    /* Não permito a busca de ocorrencias sem ao menos um critério dentro dos campos oficiais */
    echo message('warning', '', trans('CHOOSE_AT_LEAST_ONE_CRITERIA'), '', '' , 1);
    exit;

}



/**
 * Consulta no banco a partir de todos os critérios diretos
 */
/** @var array<string, string> $QRY */
// global $QRY; // Opcional, mas útil se você estiver dentro do escopo de uma função/método
if ($ignoreStatus) {
    $sql = $QRY["ocorrencias_full_ini"] . " WHERE stat_ignored <> 1 {$terms} ORDER BY numero";
} else {
    $sql = $QRY["ocorrencias_full_ini"] . " WHERE 1 = 1 {$terms} ORDER BY numero";
}

// dump($sql);
// var_dump($sqlParams);

$sqlResult = $conn->prepare($sql);
$sqlResult->execute($sqlParams);
$totalFiltered = $sqlResult->rowCount();



/**
 * Campos personalizados
 * Tipos de campos possíveis:
 * ["date", "datetime", "select", "select_multi", "number", "text", "textarea", "checkbox"]
 * 
 * Até o momento esses são os campos permitidos e tratados:
 * ["date", "datetime", "select", "select_multi", "number", "text", "textarea", "checkbox"]
 */

$custom_fields = [];
$custom_fields_full = [];
if ($render_custom_fields) {
    $types = ["date", "datetime", "select", "select_multi", "number", "text", "textarea", "checkbox"];
    $custom_fields = getCustomFields($conn, null, 'ocorrencias', $types, 1); /* Apenas campos customizados ativos e que podem ser pesquisados */
    $custom_fields_full = getCustomFields($conn, null, 'ocorrencias', null, 1); /* Para montar a tabela de exibição, todos os campos ativos sao utilizados */
}

/* Montagem dos Critérios dos campos personalizados preenchidos */
$emptyPrefix = "no_";
$notEmptyPrefix = "no_empty_";
$minDatePrefix = "min_";
$maxDatePrefix = "max_";
$minNumberPrefix = "minNum_";
$maxNumberPrefix = "maxNum_";
$noRenderPrefix = "norender_";
$dontRender = [];

/** Armazenarei aqui os valores a serem checados por cada chamado */
$customTerms = [];

/* Bloco para identificação dos critérios de pesquisa sobre campos customizados */
foreach ($custom_fields as $cfield) {
    $criterText = "";
    
    /* Ver os campos que não devem ser renderizados */
    if (isset($post[$noRenderPrefix . $cfield['field_name']]) && $post[$noRenderPrefix . $cfield['field_name']] == 1) {
        $dontRender[] = $cfield['id'];
    }
    
    if (isset($post[$notEmptyPrefix . $cfield['field_name']]) && $post[$notEmptyPrefix . $cfield['field_name']] == 1) {
        /* Qualquer valor não vazio */
        $criterText = $cfield['field_label'] . ": " . trans('SMART_NOT_EMPTY') . "<br />";
        $criteria[] = "<span class='{$badgeClass}'>{$criterText}</span>";

        /* id - operador - valor de comparacao */
        $customTerms[$cfield['id']]['!='][] = '';

    } elseif (isset($post[$emptyPrefix . $cfield['field_name']]) && $post[$emptyPrefix . $cfield['field_name']] == 1) {
        /* Valor obrigatiamente vazio */
        $criterText = $cfield['field_label'] . ": " . trans('SMART_EMPTY') . "<br />";
        $criteria[] = "<span class='{$badgeClass}'>{$criterText}</span>";

        /* id - operador - valor de comparacao */
        $customTerms[$cfield['id']]['=='][] = '';

    } elseif (isset($post[$cfield['field_name']]) && !empty($post[$cfield['field_name']])) {
        /* Valor informado */
        
        if ($cfield['field_type'] == 'select' || $cfield['field_type'] == 'select_multi') {
            $fieldIN = [];
            foreach ($post[$cfield['field_name']] as $fieldValue) {
                
                $fieldValue = noHtml($fieldValue);
                
                $fieldIN[] = getCustomFieldValue($conn, $fieldValue);
            
                /* id - operador - valor de comparacao */
                $customTerms[$cfield['id']]['IN'][] = $fieldValue;
            }

        } else {
            /* Ver tratamento para cada tipo de campo - Datas não entram nesse laço */
            $fieldIN = noHtml($post[$cfield['field_name']]);

            /* id - operador - valor de comparacao */
            // $customTerms[$cfield['id']]['=='][] = $fieldIN;

            /* Operador de comparação direta '===' */
            $customTerms[$cfield['id']]['==='][] = $fieldIN;
        }

        $criterText = (is_array($fieldIN) ? implode(", ", $fieldIN) : $fieldIN);

        $criterText = $cfield['field_label'] . ": " . $criterText ."<br />";
        $criteria[] = "<span class='{$badgeClass}'>{$criterText}</span>";

    } elseif (isset($post[$minDatePrefix . $cfield['field_name']]) && !empty($post[$minDatePrefix . $cfield['field_name']])) {
        /* Se tiver data mínima selecionada - Campos do tipo date ou datetime' */
        $criterText = noHtml($post[$minDatePrefix . $cfield['field_name']]);
        $criterText = $cfield['field_label'] . " (" . trans('MIN_DATE') . "): " . $criterText ."<br />";
        $criterText2 = "";


        /* id - operador - valor de comparacao */
        $customTerms[$cfield['id']]['<='][] = noHtml($post[$minDatePrefix . $cfield['field_name']]);
        
        
        /* Tem data final? */
        if (isset($post[$maxDatePrefix . $cfield['field_name']]) && !empty($post[$maxDatePrefix . $cfield['field_name']])) {
            $criterText2 = noHtml($post[$maxDatePrefix . $cfield['field_name']]);

            $criterText2 = $cfield['field_label'] . " (" . trans('MAX_DATE') . "): " . $criterText2 ."<br />";

            /* id - operador - valor de comparacao */
            $customTerms[$cfield['id']]['>='][] = noHtml($post[$maxDatePrefix . $cfield['field_name']]);
        }

        $criteria[] = "<span class='{$badgeClass}'>{$criterText}</span>";
        $criteria[] = "<span class='{$badgeClass}'>{$criterText2}</span>";
    } elseif (isset($post[$maxDatePrefix . $cfield['field_name']]) && !empty($post[$maxDatePrefix . $cfield['field_name']])) {
        /* Se tiver data máxima selecionada mas não tiver data mínima  */
        $criterText = noHtml($post[$maxDatePrefix . $cfield['field_name']]);
        $criterText = $cfield['field_label'] . " (" . trans('MAX_DATE') . "): " . $criterText ."<br />";
        $criterText2 = "";
        
        $criteria[] = "<span class='{$badgeClass}'>{$criterText}</span>";

        /* id - operador - valor de comparacao */
        $customTerms[$cfield['id']]['>='][] = noHtml($post[$maxDatePrefix . $cfield['field_name']]);
    
    
    }  elseif (isset($post[$minNumberPrefix . $cfield['field_name']]) && !empty($post[$minNumberPrefix . $cfield['field_name']])) {
        /* Se tiver data mínima selecionada - Campos do tipo date ou datetime' */
        $criterText = noHtml($post[$minNumberPrefix . $cfield['field_name']]);
        $criterText = $cfield['field_label'] . " (" . trans('MIN_VALUE') . "): " . $criterText ."<br />";
        $criterText2 = "";


        /* id - operador - valor de comparacao */
        $customTerms[$cfield['id']]['<='][] = noHtml($post[$minNumberPrefix . $cfield['field_name']]);
        
        
        /* Tem limite final? */
        if (isset($post[$maxNumberPrefix . $cfield['field_name']]) && !empty($post[$maxNumberPrefix . $cfield['field_name']])) {
            $criterText2 = noHtml($post[$maxNumberPrefix . $cfield['field_name']]);

            $criterText2 = $cfield['field_label'] . " (" . trans('MAX_VALUE') . "): " . $criterText2 ."<br />";

            /* id - operador - valor de comparacao */
            $customTerms[$cfield['id']]['>='][] = noHtml($post[$maxNumberPrefix . $cfield['field_name']]);
        }

        $criteria[] = "<span class='{$badgeClass}'>{$criterText}</span>";
        $criteria[] = "<span class='{$badgeClass}'>{$criterText2}</span>";

    } elseif (isset($post[$maxNumberPrefix . $cfield['field_name']]) && !empty($post[$maxNumberPrefix . $cfield['field_name']])) {
        /* Se tiver data máxima selecionada mas não tiver data mínima  */
        $criterText = noHtml($post[$maxNumberPrefix . $cfield['field_name']]);
        $criterText = $cfield['field_label'] . " (" . trans('MAX_VALUE') . "): " . $criterText ."<br />";
        $criterText2 = "";
        
        $criteria[] = "<span class='{$badgeClass}'>{$criterText}</span>";

        /* id - operador - valor de comparacao */
        $customTerms[$cfield['id']]['>='][] = noHtml($post[$maxNumberPrefix . $cfield['field_name']]);
    } 
}
/* Final da montagem dos critérios sobre os campos personalizados preenchidos */



$criterios = "";

?>
    <!-- <div class="row">
        <div class="col-12">Foram encontrados <span class="bold"><?= $totalFiltered; ?></span> registros de acordo com os seguintes <span class="bold">critérios de pesquisa:</span></div>
    </div> -->
    <div id="table_info"></div>
    <div id="div_criterios" class="row p-4">
        <div class="col-10">
            <?php
            foreach ($criteria as $badge) {
                // echo $badge . "&nbsp;";
                $criterios .= $badge . "&nbsp;";
            }
            ?> 
        </div>
        
    </div>
    <div class="display-buttons"></div>


    <div class="double-scroll">
        <table id="table_tickets_queue" class="stripe hover order-column row-border" border="0" cellspacing="0" width="100%">
            <thead>
                <tr class="header">
                    <td class='line'><?= trans('NUMBER_ABBREVIATE'); ?></td>
                    <td class='line client'><?= trans('CLIENT'); ?></td>
                    <td class='line area_solicitante'><?= trans('REQUESTER_AREA'); ?></td>
                    <td class='line area'><?= trans('SERVICE_AREA'); ?></td>
                    <td class='line problema'><?= trans('ISSUE_TYPE'); ?></td>
                    <td class='line aberto_por'><?= trans('REQUESTER'); ?></td>
                    <td class='line canal'><?= trans('CHANNEL'); ?></td>
                    <td class='line contato'><?= trans('CONTACT'); ?></td>
                    <td class='line contato_email'><?= trans('CONTACT_EMAIL'); ?></td>
                    <td class='line telefone'><?= trans('COL_PHONE'); ?></td>
                    <td class='line departamento'><?= trans('DEPARTMENT'); ?></td>
                    <!-- truncate_flag truncate -->
                    <td class='line descricao truncate_flag truncate' style='max-width:15% !important; '><?= trans('DESCRIPTION'); ?></td>

                    <td class='line comentario truncate_flag truncate' style='max-width:15% !important; '><?= trans('LAST_TICKET_ENTRY'); ?></td>
                    <td class='line data_comentario truncate_flag truncate'><?= trans('LAST_TICKET_ENTRY_DATE'); ?></td>
                    
                    <td class='line resources'><?= trans('RESOURCES'); ?></td>
                    <td class='line tech_description truncate_flag truncate' style='max-width:15% !important; '><?= trans('TXT_DESC_TEC_PROB'); ?></td>
                    <td class='line solution truncate_flag truncate' style='max-width:15% !important; '><?= trans('SOLUTION'); ?></td>
                    <td class='line funcionarios'><?= trans('WORKERS'); ?></td>

                    <td class='line data_abertura'><?= trans('OPENING_DATE'); ?></td>
                    <td class='line agendado'><?= trans('IS_SCHEDULED'); ?></td>
                    <td class='line agendado_para'><?= trans('FIELD_SCHEDULE_TO'); ?></td>
                    <td class='line data_atendimento'><?= trans('FIRST_RESPONSE'); ?></td>
                    <td class='line data_fechamento'><?= trans('FIELD_DATE_CLOSING'); ?></td>
                    <td class='line unidade'><?= trans('COL_UNIT'); ?></td>
                    <td class='line etiqueta'><?= trans('ASSET_TAG'); ?></td>
                    <td class='line status'><?= trans('COL_STATUS'); ?></td>
                    <td class='line authorization_status'><?= trans('AUTHORIZATION_STATUS'); ?></td>
                    
                    <td class='line tempo_absoluto'><?= trans('ABSOLUTE_TIME'); ?></td>
                    <td class='line tempo_absoluto_em_horas'><?= trans('ABSOLUTE_TIME_IN_HOURS_FRACTION'); ?></td>
                    
                    <td class='line tempo'><?= trans('FILTERED_TIME'); ?></td> <!-- Tempo de solução útil -->
                    <td class='line tempo_em_horas'><?= trans('FILTERED_TIME_IN_HOURS_FRACTION'); ?></td> <!-- Tempo de solução útil em horas -->
                    
                    <td class='line duracao_abs' title="<?= trans('ABS_SERVICE_TIME'); ?>" data-toggle="popover" data-placement="top" data-trigger="hover"><?= trans('COL_SERVICE_TIME_ABS'); ?></td>
                    <td class='line duracao_abs_em_horas' title="<?= trans('ABS_SERVICE_TIME_IN_HOURS_FRACTION'); ?>" data-toggle="popover" data-placement="top" data-trigger="hover"><?= trans('ABS_SERVICE_TIME_IN_HOURS_FRACTION'); ?></td>
                    
                    <td class='line duracao_filtrado' title="<?= trans('SERVICE_TIME'); ?>" data-toggle="popover" data-placement="top" data-trigger="hover"><?= trans('COL_SERVICE_TIME_FILTERED'); ?></td>
                    <td class='line duracao_filtrado_em_horas' title="<?= trans('SERVICE_TIME_IN_HOURS_FRACTION'); ?>" data-toggle="popover" data-placement="top" data-trigger="hover"><?= trans('SERVICE_TIME_IN_HOURS_FRACTION'); ?></td>
                    
                    
                    
                    <td class='line prioridade'><?= trans('OCO_PRIORITY'); ?></td>
                    <td class='line rate'><?= trans('SERVICE_RATE'); ?></td>
                    <td class='line rejeicao'><?= trans('REJECTED_COUNT'); ?></td>
                    <td class='line sla'><?= trans('COL_SLAS'); ?></td>
                    <td class='line sla_resposta'><?= trans('CARDS_RESPONSE_SLA'); ?></td>
                    <td class='line sla_solucao'><?= trans('CARDS_SOLUTION_SLA'); ?></td>
                    <td class='line input_tags'><?= trans('INPUT_TAGS'); ?></td>

                    <?php
                        /* Campos customizados */
                        foreach ($custom_fields_full as $cfield) {

                            if (!in_array($cfield['id'], $dontRender)) {
                            ?>
                                <td class="line custom_field <?= noHtml($cfield['field_name']); ?>"><?= noHtml($cfield['field_label']); ?></td>
                            <?php
                            }
                        }
                    ?>
                </tr>
            </thead>
       
<?php

/** 
 * Iteração sobre os chamados 
 * */
$calculatorsCache = [];
foreach ($sqlResult->fetchAll() as $row){

    $absoluteTime = 0;
    $absoluteTimeInFractionHours = 0;
    $colTVNew = '';
    $absServiceTime = 0;
    $absServiceTimeInFractionHours = 0;
    $solution_from_response_time = 0;
    $filteredSolutionFromResponseInFractionHours = 0;
    $ticketTimeInfo = [];
    $ledSlaResposta = '';
    $ledSlaSolucao = '';
    $texto = '';

    $nestedData = array(); 
    $showRecord = true;
    $resourcesList = '';
    
    
    /* Operadores - Responsável e Auxiliares (se existirem) */
    $workers = getTicketWorkers($conn, $row['numero']);
    $listWorkers = '<li>'.$row['nome'].'</li>';
    if (!empty($workers)) {
        $listWorkers = "";
        foreach ($workers as $worker) {
            $listWorkers .= '<li>' . $worker['nome'] . '</li>';
        }
    }

    if (isset($post['operator']) && !empty($post['operator']) && !empty($workers)) {
        $showRecord = false;

        $treatedPostOperators = array_map('intval', $post['operator']);

        foreach ($treatedPostOperators as $operator) {
            if (in_array($operator, array_column($workers, 'user_id'))) {
                $showRecord = true;
                break;
            }
        }
    } elseif (isset($post['operator']) && !empty($post['operator'])) {
        $showRecord = false;

        $treatedPostOperators = array_map('intval', $post['operator']);
        
        if (in_array($row['operador_cod'], $treatedPostOperators)) {
            $showRecord = true;
        }
    }


    if ($showRecord) {
        /* Sobre a avaliação dos chamados */
        if (isset($post['no_empty_rate']) && !empty($post['no_empty_rate'])) {
            $showRecord = isRated($conn, $row['numero']);
        }

        if (isset($post['no_rate']) && !empty($post['no_rate'])) {
            $showRecord = !isRated($conn, $row['numero']);
        }

        if (isset($post['rate']) && !empty($post['rate'])) {
            $showRecord = false;

            $treatedPostRate = array_map('noHtml', $post['rate']);


            foreach ($treatedPostRate as $res) {
                $rate = getTicketRate($conn, $row['numero']);
                if ($rate && $rate == $res) {
                    $showRecord = true;
                    break;
                }
            }
        } 
    }


    if ($showRecord) {
        /* Sobre recursos alocados no chamado */
        if (isset($post['no_empty_resources']) && !empty($post['no_empty_resources'])) {
            $showRecord = hasResources($conn, $row['numero']);
        }

        if (isset($post['no_resources']) && !empty($post['no_resources'])) {
            $showRecord = !hasResources($conn, $row['numero']);
        }

        if (isset($post['resources']) && !empty($post['resources'])) {
            $showRecord = false;

            $treatedPostResources = array_map('intval', $post['resources']);
            
            if (hasResources($conn, $row['numero'], $treatedPostResources)) {
                $showRecord = true;
            }
        } 
    }



    /* Caso o filtro seja por chamados aguardando aprovação */
    if ($showRecord && isset($post['waitingRate']) && $post['waitingRate'] == 1) {

        $dateFrom = subDaysFromDate(date('Y-m-d H:i:s'), $daysToApprove, $onlyBusinessDays);
        
        $showRecord = isWaitingRate($conn, $row['numero'], $doneStatus, $dateFrom);
    }


    /* Filtro por rejeitados: nunca rejeitados */
    if ($showRecord && isset($post['never_rejected']) && $post['never_rejected'] == 1) {
        $showRecord = !hasBeenRejected($conn, $row['numero']);
    }

    /* Filtro por rejeitados: já rejeitados */
    if ($showRecord && isset($post['has_been_rejected']) && $post['has_been_rejected'] == 1) {
        $showRecord = hasBeenRejected($conn, $row['numero']);
    }


    if ($showRecord) {

        /* CHECAGEM DE SUB-CHAMADOS */
        $sqlSubCall = "SELECT * FROM ocodeps WHERE dep_pai = :ticket or dep_filho = :ticket";
        $execSubCall = $conn->prepare($sqlSubCall);
        $execSubCall->execute(array(':ticket' => $row['numero']));
        $regSub = $execSubCall->rowCount();
        if ($regSub > 0) {

            if (isset($post['no_relatives']) && $post['no_relatives'] == 1) {
                $showRecord = false;
            }

            #É CHAMADO PAI?
            $sqlSubCall = "SELECT * FROM ocodeps WHERE dep_pai = :ticket";
            $execSubCall = $conn->prepare($sqlSubCall);
            $execSubCall->execute(array(':ticket' => $row['numero']));
            $regSub = $execSubCall->rowCount();


            $comDeps = false;
            foreach ($execSubCall->fetchAll() as $rowSubPai) {
                $sqlStatus = "SELECT o.*, s.* FROM ocorrencias o, `status` s  WHERE o.numero = :ticket and o.`status`=s.stat_id and s.stat_painel not in (3) ";
                $execStatus = $conn->prepare($sqlStatus);
                $execStatus->execute(array(':ticket' => $rowSubPai['dep_filho']));
                $regStatus = $execStatus->rowCount();
                if ($regStatus > 0) {
                    $comDeps = true;
                }
            }
            if ($comDeps) {
                $imgSub = "<img src='" . $imgsPath . "sub-ticket-red.svg' class='mb-1' height='10' data-title='" . trans('TICKET_WITH_RESTRICTIVE_RELATIONS') . "'>";
            } else {
                $imgSub = "<img src='" . $imgsPath . "sub-ticket-green.svg' class='mb-1' height='10' data-title='" . trans('TICKET_WITH_OPEN_RELATIONS') . "'>";
            }
        } else {
            if (isset($post['only_relatives']) && $post['only_relatives'] == 1) {
                $showRecord = false;
            }
            $imgSub = "";
        }
        /* FINAL DA CHEGAGEM DE SUB-CHAMADOS */
    }

    
    if ($showRecord) {
        /* CHECAGEM DE ANEXOS */
        $qryImg = "select * from imagens where img_oco = :ticket";
        $execImg = $conn->prepare($qryImg);
        $execImg->execute(array(':ticket' => $row['numero']));
        $regImg =  $execImg->rowCount();
        
        if ($regImg != 0) {
            
            if ($showRecord) {
                if (isset($post['no_attachments']) && !empty($post['no_attachments'])) {
                    $showRecord = false;
                }
            }
            
            $linkImg = "<a onClick=\"javascript:popup_wide('listFiles.php?COD=" . (int)$row['numero'] . "')\"><img src='../../includes/icons/attach2.png'></a>";
            // $linkImg = "<a onClick=\"javascript:popup_wide('listFiles.php?COD=" . $row['numero'] . "')\"><i class='fas fa-paperclip'></i></a>";
        } else {

            if ($showRecord) {
                if (isset($post['only_attachments']) && !empty($post['only_attachments'])) {
                    $showRecord = false;
                }
            }

            $linkImg = "";
        }
        /* FINAL DA CHECAGEM DE ANEXOS */
    }



    if ($showRecord) {


        /* DESCRIÇÃO DO CHAMADO */
        // $texto = trim(noHtml($row['descricao']));
        // $texto = wordwrap($texto, 65, "\n", true);
        
        // $texto = trim(noHtml($row['descricao']));
        // $texto = wordwrap($texto, 110, "\n", true);
        // $texto = "<pre>" . (new \Html2Text\Html2Text($texto))->getText() . "</pre>";

        // $texto = $row['descricao'];
        // $texto = getPlainText($texto);
        // $texto = wordwrap($texto, 110, "\n", true);
        // $texto = nl2br($texto);

        $texto = getPlainText(getCleanHtmlText($row['descricao'], $row['is_purified']));



        /* COR DO BADGE DA PRIORIDADE */
        if (!isset($row['cor'])) {
            $COR = '#CCCCCC';
        } else {
            $COR = $row['cor'];
        }

        $cor_font = "#000000";
        if (isset($row['cor_fonte']) && !empty($row['cor_fonte'])) {
            $cor_font = $row['cor_fonte'];
        }


        $referenceDate = (!empty($row['oco_real_open_date']) ? $row['oco_real_open_date'] : $row['data_abertura']);
        $dataAtendimento = $row['data_atendimento']; //data da primeira resposta ao chamado
        $dataFechamento = $row['data_fechamento'] ?? $now;

        $profileCod = $wtUtils->getProfileCod($_SESSION['s_wt_areas'], $row['numero']);
        
        // OTIMIZAÇÃO: Só busca do banco e instancia a calculadora se for um perfil novo
        if (!isset($calculatorsCache[$profileCod])) {
            $worktimeProfile = $wtUtils->getWorktimeData($profileCod);
            $calculatorsCache[$profileCod] = new WorkTimeCalculator($worktimeProfile, $holidays);
        }
        // Pega a calculadora de horas uteis correta para este ticket diretamente do cache
        $calculator = $calculatorsCache[$profileCod];

        // Instancia o serviço de tempo
        $timeService = new TicketTimeService($conn, $calculator);

        // Processa o chamado
        $ticketTimeInfo = $timeService->getTicketTimeInfo(
            $row['numero'], 
            $referenceDate, 
            $dataAtendimento, 
            $dataFechamento, 
            $row['status_cod']
        );


        /* Retorna os leds indicativos (bolinhas) para os tempos de resposta e solução */
        $ledSlaResposta = $wtUtils->showLedSLA($ticketTimeInfo['response']['seconds'], $percLimit, $row['sla_resposta_tempo']);
        $ledSlaSolucao = $wtUtils->showLedSLA($ticketTimeInfo['solution']['seconds'], $percLimit, $row['sla_solucao_tempo']);

        /* Texto sobre os SLAs - para serem imprimíveis */
        $textSlaResposta = $textSlaColumn[$ledSlaResposta];
        $textSlaSolucao = $textSlaColumn[$ledSlaSolucao];

        $isRunning = $ticketTimeInfo['running'];
        $isWorkingHours = $calculator->isWorkingHours();

        $colTVNew = $ticketTimeInfo['solution']['time'];
        // if (!empty($row['data_fechamento'])) {
        //     $colTVNew = $iconTicketClosed . "&nbsp;" . $colTVNew;
        // } elseif (!$isRunning && $isWorkingHours) {
        //     $colTVNew = $iconFrozen . "&nbsp;" . $colTVNew;
        // } elseif (!$isRunning && !$isWorkingHours) {
        //     $colTVNew = $iconOutOfWorktime . "&nbsp;" . $colTVNew;
        // }
        $colTVNew = $ticketTimeInfo['solution']['time'];
        if (in_array($row['status_cod'], $doneStatusesArray)) {
            $colTVNew = $iconTicketClosed . "&nbsp;" . $colTVNew;
        } elseif ($timeService->isStatusFreeze($row['status_cod'])) {
            $colTVNew = $iconFrozen . "&nbsp;" . $colTVNew;
        } elseif (!$isRunning) {
            $colTVNew = $iconOutOfWorktime . "&nbsp;" . $colTVNew;
        }

        
        /* Checagem sobre o filtro de SLAs */
        // $showRecord = true;
        $responseResult = $wtUtils->getSlaResult($ticketTimeInfo['response']['seconds'], $percLimit, $row['sla_resposta_tempo']);
        $solutionResult = $wtUtils->getSlaResult($ticketTimeInfo['solution']['seconds'], $percLimit, $row['sla_solucao_tempo']);
        
        
        $absoluteTimeData = $wtUtils->absoluteTime($referenceDate, (!empty($dataFechamento) ? $dataFechamento : date('Y-m-d H:i:s')));
        $absoluteTime = $absoluteTimeData['inTime'];
        $absoluteTimeInFractionHours = getFractionalHours($absoluteTimeData['inSeconds']);
        
        
        
        
        // $absServiceTimeData = $wtUtils->absoluteTime((!empty($dataAtendimento) ? $dataAtendimento : $referenceDate), (!empty($dataFechamento) ? $dataFechamento : date('Y-m-d H:i:s')));
        $absServiceTimeData = $wtUtils->absoluteTime((!empty($dataAtendimento) ? $dataAtendimento : $now), (!empty($dataFechamento) ? $dataFechamento : $now));
        $absServiceTime = $absServiceTimeData['inTime'];

        $absServiceTimeInFractionHours = getFractionalHours($absServiceTimeData['inSeconds']);

        /* Mudança de entendimento para casos em que não há primeira resposta - considerar zerado */
        // $solution_from_response_seconds = $ticketTimeInfo['solution']['seconds'] - $ticketTimeInfo['response']['seconds'];
        $solution_from_response_seconds = (!empty($dataAtendimento) ? $ticketTimeInfo['solution']['seconds'] - $ticketTimeInfo['response']['seconds'] : 0);
        
        $filteredSolutionFromResponseInFractionHours = getFractionalHours($solution_from_response_seconds);

        if ($solution_from_response_seconds != 0) {
            $solution_from_response_time = secToTime($solution_from_response_seconds)['verbose'];
        } else {
            // $solution_from_response_time = $ticketTimeInfo['solution']['time'];
            $solution_from_response_time = "0s";
        }

    }

    /** 
     * Processamento para consulta sobre os campos personalizados
    */
    if ($showRecord && count($customTerms)) {
        foreach ($customTerms as $id => $op) {

            $isNumber = false;
            $isDate = false;
            $ticketFieldValues = getTicketCustomFields($conn, $row['numero'], $id);
            if ($ticketFieldValues['field_type'] == 'date') {
                /* campo de data */
                $isDate = true;
            } elseif ($ticketFieldValues['field_type'] == 'number') {
                /* campo numérico */
                $isNumber = true;
            }
            $ticketFieldValue = $ticketFieldValues['field_value_idx'];

            
            foreach ($op as $operation => $values) {

                if ($showRecord) {

                    $foundOne = false;
                    foreach ($values as $value) {

                        if ($operation == "!=" && $showRecord) {
                            /* não vazio */
                            $showRecord = (!empty($ticketFieldValue));

                        } elseif ($operation == "==" && $showRecord) {
                            /* vazio */
                            $showRecord = (empty($ticketFieldValue));

                        } elseif ($operation == "===" && $showRecord) {
                            /* Campos de comparação direta do valor - Tipo texto*/
                            $showRecord = ($ticketFieldValue == $value);

                        } elseif ($operation == "IN") {
                            /* valor do post */

                            $expMultiValues = (!empty($ticketFieldValue) ? explode(',', (string)$ticketFieldValue) : []);
                            foreach ($expMultiValues as $SepValue) {
                                if ($SepValue == $value) {
                                    $foundOne = true;
                                }
                            }

                            $showRecord = $foundOne;
                            
                        } elseif ($operation == "<=" && $showRecord) {
                            /* A data pesquisada tem que ser menor ou igual à data gravada */

                            if ($isNumber) {
                                if (!empty($ticketFieldValue)) {
                                    $baseValue = "";

                                    if (filter_var($value, FILTER_VALIDATE_INT)) {
                                        $baseValue = $value;
                                    } else {
                                        $showRecord = false;
                                    }

                                    if (!($baseValue <= $ticketFieldValue)) {
                                        $showRecord = false;
                                    }
                                } else {
                                    $showRecord = false;
                                }
                            } elseif ($isDate) {
                                if (!empty($ticketFieldValue)) {
                                    $baseDate = "";
                                    if (isValidDate($value, "d/m/Y")) {
                                        $baseDate = dateDB($value);
                                    } else {
                                        $showRecord = false;
                                    }

                                    if (!(strtotime($baseDate) <= strtotime($ticketFieldValue))) {
                                        $showRecord = false;
                                    }
                                } else {
                                    $showRecord = false;
                                }
                            } else {
                                /* datetime */
                                if (!empty($ticketFieldValue)) {
                                    $baseDate = "";
                                    if (isValidDate($value, "d/m/Y H:i")) {
                                        $baseDate = dateDB($value);
                                    } else {
                                        $showRecord = false;
                                    }

                                    if (!(strtotime((string)$baseDate) <= strtotime((string)$ticketFieldValue))) {
                                        $showRecord = false;
                                    }
                                } else {
                                    $showRecord = false;
                                }
                            }
                            
                            
                            
                        } elseif ($operation == ">=" && $showRecord) {
                            
                            if ($isNumber) {
                                if (!empty($ticketFieldValue)) {
                                    $baseValue = "";

                                    if (filter_var($value, FILTER_VALIDATE_INT)) {
                                        $baseValue = $value;
                                    } else {
                                        $showRecord = false;
                                    }

                                    if (!($baseValue >= $ticketFieldValue)) {
                                        $showRecord = false;
                                    }
                                } else {
                                    $showRecord = false;
                                }
                            }
                            
                            
                            /* A data pesquisada tem que ser maior ou igual à data gravada */
                            elseif ($isDate) {
                                if (!empty($ticketFieldValue)) {
                                    $baseDate = "";
                                    if (isValidDate($value, "d/m/Y")) {
                                        $baseDate = dateDB($value . " 23:59:59");
                                    } else {
                                        $showRecord = false;
                                    }

                                    if (!(strtotime((string)$baseDate) >= strtotime((string)$ticketFieldValue))) {
                                        $showRecord = false;
                                    }
                                } else {
                                    $showRecord = false;
                                }
                            } else {
                                /* Datetime */
                                if (!empty($ticketFieldValue)) {
                                    $baseDate = "";
                                    if (isValidDate($value, "d/m/Y H:i")) {
                                        $baseDate = dateDB($value);
                                    } else {
                                        $showRecord = false;
                                    }

                                    if (!(strtotime((string)$baseDate) >= strtotime((string)$ticketFieldValue))) {
                                        $showRecord = false;
                                    }
                                } else {
                                    $showRecord = false;
                                }
                            }
                            
                        }
                    }
                }
            }
        }
    }
    /** Final do processamento sobre consulta por campos personalizados */



    if ($showRecord) {
        if (isset($post['response_sla']) && !empty($post['response_sla'])) {
            $showRecord = false;

            $treatedPostResponseSla = array_map('intval', $post['response_sla']);

            foreach ($treatedPostResponseSla as $res) {

                if ($res == $responseResult )
                    $showRecord = true;
            }
        }
    }
    

    if ($showRecord) {
        if (isset($post['solution_sla']) && !empty($post['solution_sla'])) {
            $showRecord = false;
            
            $treatedPostSolutionSla = array_map('intval', $post['solution_sla']);

            foreach ($treatedPostSolutionSla as $res) {
                if ($res == $solutionResult )
                    $showRecord = true;
            }
        } 
    }
    
    if ($showRecord) {
        // Recursos do chamado
        $resources = getResourcesFromTicket($conn, $row['numero']);
        $resources_info = [];
        if (!empty($resources)) {
            foreach ($resources as $resource) {
                $modelInfo = getAssetsModels($conn, $resource['model_id'], null, null, 1, ['t.tipo_nome']);
                
                $resources_info[$resource['model_id']]['model_id'][] = $resource['model_id'];
                $resources_info[$resource['model_id']]['modelo_full'][] = $modelInfo['tipo'] . ' ' . $modelInfo['fabricante'] . ' ' . $modelInfo['modelo'];
                $resources_info[$resource['model_id']]['categoria'][] = $modelInfo['cat_name'];
                $resources_info[$resource['model_id']]['amount'][] = $resource['amount'];
                $resources_info[$resource['model_id']]['unitary_price'][] = $resource['unitary_price'];
            }
        
            foreach ($resources_info as $key => $value) {
                $resources_info[$key]['model_id'] = implode(', ', $resources_info[$key]['model_id']);
                $resources_info[$key]['modelo_full'] = implode(', ', $resources_info[$key]['modelo_full']);
                $resources_info[$key]['categoria'] = implode(', ', $resources_info[$key]['categoria']);
                $resources_info[$key]['amount'] = implode(', ', $resources_info[$key]['amount']);
                $resources_info[$key]['unitary_price'] = implode(', ', $resources_info[$key]['unitary_price']);
            }

            $resources_info = arraySortByColumn($resources_info, 'modelo_full');

            /* Recursos do chamado em lista */
            if (!empty($resources_info)) {
                foreach ($resources_info as $resInfo) {
                    $resourcesList .= '<li class="list-resources">' . $resInfo['modelo_full'] . ' (' . $resInfo['amount'] . ')</li>';
                }
            }
        }
    }
    

    if ($showRecord) {

        $array_solution = [];
        $tech_description = "";
        $solution = "";
        // if ($row['status_cod'] == 4) {
        if (!empty($row['data_fechamento'])) {
            $array_solution = getSolutionInfo($conn, $row['numero']);
            if (!empty($array_solution)) {
                $tech_description = $array_solution['problema'];
                $solution = $array_solution['solucao'];
            }
        }

        $tags = strToTags($row['oco_tag'], 3);

        $channel = ($row['oco_channel'] ? getChannels($conn, $row['oco_channel'])['name'] : '');

        $rateKey = getTicketRate($conn, $row['numero']);
        // $ticketRate = ($rateKey ? '<span class="badge text-white '.$rateClasses[$rateKey].'">'.$rateLabels[$rateKey].'</span>' : "");
        $isDone = ($config['conf_status_done'] == $row['status_cod'] ? true : false);
        $isRequester = ($_SESSION['s_uid'] == $row['aberto_por_cod'] ? true : false);
        $ratedInfo = getRatedInfo($conn, $row['numero']);
        // $isRejected = (!empty($ratedInfo) && empty($ratedInfo['rate']) && !$isDone);
        $isRejected = isRejected($conn, $row['numero']);

        $renderedRate = renderRate($rateKey, $isDone, $isRequester, $isRejected);

        $rejected_count = getRejectedCount($conn, $row['numero']);
        $col_rejected_count = ($rejected_count > 0 ? "<b>" . $rejected_count . "</b>": '');

        $lastEntryData = getLastEntry($conn, $row['numero']);
        $lastEntryText = $lastEntryData['assentamento'];
        $lastEntryDate = $lastEntryData['data'];

        ?>
        <tr>
            <td class="line" data-sort="<?= $row['numero']; ?>"><span class="pointer" onClick="openTicketInfo('<?= $row['numero']; ?>')"><?= "{$imgSub}&nbsp;<b>" . $row['numero'] . "</b>"; ?></span></td>
            <td class="line"><?= "<b>" . $row['nickname'] . "</b>"; ?></td>
            <td class="line"><?= "<b>" . $row['area_solicitante'] . "</b>"; ?></td>
            <td class="line"><?= "<b>" . $row['area'] . "</b>"; ?></td>
            <td class="line"><?= $linkImg."&nbsp;".$row['problema']; ?></td>
            <td class="line"><?= "<b>" . $row['aberto_por'] . "</b>"; ?></td>
            <td class="line"><?= "<b>" . $channel . "</b>"; ?></td>
            <td class="line"><?= "<b>" . $row['contato'] . "</b>"; ?></td>
            <td class="line"><?= "<b>" . $row['contato_email'] . "</b>"; ?></td>
            <td class="line"><?= "<b>" . $row['telefone'] . "</b>"; ?></td>
            <td class="line"><?= "<b>" . $row['setor'] . "</b>"; ?></td>
            <td class="line"><?= nl2br($texto); ?></td>
            <td class="line"><?= $lastEntryText; ?></td>
            <td class="line" data-sort="<?= $lastEntryDate; ?>"><?= dateScreen($lastEntryDate); ?></td>
            <td class="line"><?= $resourcesList; ?></td>
            <td class="line"><?= $tech_description; ?></td>
            <td class="line"><?= $solution; ?></td>
            <td class="line"><?= "<b>" . $listWorkers . "</b>"; ?></td>
            <?php
                $mydate = strtotime((string)$row['oco_real_open_date']);
            ?>
            <td class="line" data-sort="<?= $mydate; ?>"><?= "<b>" . dateScreen($row['oco_real_open_date']) . "</>"; ?></td>
            <td class="line"><?= "<b>" . transbool($row['oco_scheduled']) . "</>"; ?></td>
            <td class="line" data-sort="<?= $row['oco_scheduled_to']; ?>"><?= "<b>" . dateScreen($row['oco_scheduled_to']) . "</b>"; ?></td>
            <td class="line" data-sort="<?= $row['data_atendimento']; ?>"><?= "<b>" . dateScreen($row['data_atendimento']) . "</b>"; ?></td>
            <td class="line" data-sort="<?= $row['data_fechamento']; ?>"><?= "<b>" . dateScreen($row['data_fechamento']) . "</b>"; ?></td>
            <td class="line"><?= "<b>" . $row['unidade'] . "</b>"; ?></td>
            <td class="line"><?= "<b>" . $row['etiqueta'] . "</b>"; ?></td>
            <td class="line"><?= "<b>" . $row['chamado_status'] . "</b>"; ?></td>
            <td class="line"><?= "<b>" . $authorizationTypes[$row['authorization_status'] ?? 0] . "</b>"; ?></td>
            
            
            <!-- Tempos de solução, resposta e atendimento -->
            <td class="line"><?= $absoluteTime; ?></td>
            <td class="line"><?= $absoluteTimeInFractionHours; ?></td>
            
            <td class="line" data-sort="<?= $ticketTimeInfo['solution']['seconds']; ?>"><?= $colTVNew; ?></td>
            <td class="line"><?= $ticketTimeInfo['solution']['fractional_hours']; ?></td>
            
            <td class="line"><?= $absServiceTime; ?></td>
            <td class="line"><?= $absServiceTimeInFractionHours; ?></td>
            
            <td class="line"><?= $solution_from_response_time; ?></td>
            <td class="line"><?= $filteredSolutionFromResponseInFractionHours; ?></td>
            <!-- Final dos tempos de solução, resposta e atendimento -->


            <td class="line" data-sort="<?= $row['pr_atendimento']; ?>"><?= "<span class='badge p-2' style='color: " . $cor_font . "; background-color: " . $COR . "'>" . $row['pr_descricao'] . "</span>"; ?></td>
            <td class="line"><?= $renderedRate; ?></td>
            <td class="line"><?= $col_rejected_count; ?></td>
            <td class="line"><?= "<img height='20' src='" . $imgsPath . "" . $ledSlaResposta . "' title='" . trans('HNT_RESPONSE_LED') . "'>&nbsp;<img height='20' src='" . $imgsPath . "" . $ledSlaSolucao . "' title='" . trans('HNT_SOLUTION_LED') . "'>"; ?></td>
            <td class="line"><?= $textSlaResposta; ?></td>
            <td class="line"><?= $textSlaSolucao; ?></td>
            <td class="line"><?= $tags; ?></td>

            <?php
                /* Valores do Campos customizados */
                foreach ($custom_fields_full as $cfield) {

                    if (!in_array($cfield['id'], $dontRender)) {
                    
                        $cfield_values = getTicketCustomFields($conn, $row['numero'], $cfield['id']);

                        $showField = $cfield_values['field_value'];

                        if ($cfield['field_type'] == 'date') {
                            $showField = dateScreen($cfield_values['field_value'], 1);
                        } elseif ($cfield['field_type'] == 'datetime') {
                            $showField = dateScreen($cfield_values['field_value'], 0, "d/m/Y H:i");
                        }
                        ?>
                        <td class="line custom_field">
                            <?= $showField; ?>
                        </td>
                        <?php
                    }
                }
            ?>
            
        </tr>
        <?php
    } else {
        $totalFiltered--;   
    }
}
?>
        </table>
        <div class="d-none" id="table_info_hidden">
            <div class="row"> <!-- d-none -->
                <div class="col-12"><?= trans('WERE_FOUND'); ?> <span class="bold"><?= $totalFiltered; ?></span> <?= trans('POSSIBLE_RECORDS_ACORDING_TO_FOLLOW'); ?> <span class="bold"><?= trans('SMART_SEARCH_CRITERIA'); ?>:</span></div>
            </div>
            <div class="row p-2 mt-2" id="divCriterios">
                <div class="col-10">
                    <?= $criterios; ?>
                </div>
            </div>

        </div>

    </div>
