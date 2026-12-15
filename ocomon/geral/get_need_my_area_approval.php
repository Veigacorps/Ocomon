<?php require_once  __DIR__ . "/" . "../../includes/safe_session.php";
 /* Copyright 2023 Flávio Ribeiro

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
use includes\classes\ConnectPDO;

use OcomonApi\Support\WorkTimeCalculator;
use OcomonApi\Support\TicketTimeService;
use OcomonApi\Support\WorktimeUtils;


$auth = new AuthNew($_SESSION['s_logado'], $_SESSION['s_nivel'], 3, null, 'OR', 1);
$conn = ConnectPDO::getInstance();

$config = getConfig($conn);

$wtUtils = new WorktimeUtils($conn);
$holidays = $wtUtils->getHolidays();

$now = date("Y-m-d H:i:s");

if ($_SESSION['s_area_admin'] != 1 && $_SESSION['s_nivel'] > 2) {
    exit;
}
$userManageableAreas = getManagedAreasByUser($conn, $_SESSION['s_uid']);

$csvAreas = "";
$areasIN = [];
foreach ($userManageableAreas as $mArea) {
    if (strlen((string)$csvAreas) > 0) 
        $csvAreas .= ',';
    $csvAreas .= $mArea['sis_id'];
    $areasIN[] = $mArea['sis_id'];
}
$csvAreas = (empty($csvAreas) ? $_SESSION['s_area'] : $csvAreas);
if (empty($areasIN)) {
    $areasIN[] = $_SESSION['s_area'];
}
$placeholdersAreasIN = implode(',', array_fill(0, count($areasIN), '?'));

$imgsPath = "../../includes/imgs/";
$iconFrozen = "<span class='text-oc-teal' title='" . trans('HNT_TIMER_STOPPED') . "'><i class='fas fa-pause fa-lg'></i></span>";
$iconOutOfWorktime = "<span class='text-oc-teal' title='" . trans('HNT_TIMER_OUT_OF_WORKTIME') . "'><i class='fas fa-pause fa-lg'></i></i></span>";
$iconClosed = "<span class='text-oc-teal' title='" . trans('HNT_TICKET_CLOSED') . "'><i class='fas fa-check fa-lg'></i></span>";
$percLimit = $config['conf_sla_tolerance']; 

// storing  request (ie, get/post) global array to a variable  
$requestData = $_POST;

//FOR ORDER BY
// 1. Definição estrita de colunas (Whitelist)
// O índice deve corresponder ao índice enviado pelo Datatables
$columns = [
    0 => 'o.numero', // Ajustado com alias 
    1 => 'o.numero',
    2 => 'p.problema',
    3 => 'cl.nickname',
    4 => 'setor',
    5 => 's.status'
];

$start  = isset($requestData['start'])  ? (int)$requestData['start']  : 0;
$length = isset($requestData['length']) ? (int)$requestData['length'] : 10;

// 3. Validação de Ordenação (Whitelist)
$orderColumnIndex = $requestData['order'][0]['column'] ?? 1;
$datatablesOrder  = $columns[$orderColumnIndex] ?? 'o.numero'; // Default seguro
$datatablesOrderDir = (isset($requestData['order'][0]['dir']) && strtolower($requestData['order'][0]['dir']) === 'asc') ? 'ASC' : 'DESC';


$doneStatus = $config['conf_status_done'];
$daysToApprove = $config['conf_time_to_close_after_done'];
$onlyBusinessDays = ($config['conf_only_weekdays_to_count_after_done'] ? true : false);

/* Data base para o filtro de chamados que precisam de aprovação e avaliação */
// $dateFrom = ($onlyBusinessDays ? subDaysFromDate(date('Y-m-d H:i:s'), $daysToApprove, true) : subDaysFromDate(date('Y-m-d H:i:s'), $daysToApprove));
$dateFrom = subDaysFromDate(date('Y-m-d H:i:s'), $daysToApprove, $onlyBusinessDays);


$sql = "SELECT 
            o.numero
        FROM 
            usuarios ua, 
            ocorrencias o, 
            tickets_rated tr
        WHERE
            o.numero = tr.ticket AND
            o.`aberto_por` = ua.user_id AND 
            ua.`AREA` IN ({$placeholdersAreasIN}) AND
            o.`operador` <> o.`aberto_por` AND
            o.`status` = ? AND
            o.`data_fechamento` IS NOT NULL AND
            o.`data_fechamento` > ? AND
            tr.rate IS NULL";

$params = $areasIN;
$params[] = $doneStatus;
$params[] = $dateFrom;

$res = $conn->prepare($sql);
$res->execute($params);
$tickets = [];
$ticketsIN = [];
if ($res->rowCount()) {
    foreach ($res->fetchAll() as $rowTicket) {
        $tickets[] = $rowTicket['numero'];
        $ticketsIN[] = $rowTicket['numero'];
    }
}
$ticketsIN[] = -1;

$searchIn = (!empty($tickets) ? implode(",", $tickets) : "-1");
$placeholdersTicketsIN = implode(',', array_fill(0, count($ticketsIN), '?'));
$params = [];
$params = $ticketsIN;


// getting total number records without any search
/** @var array $QRY */
$sql = $QRY["tickets_in_queues_count"] . " AND 
            stat_ignored <> 1 AND 
            o.numero IN ({$placeholdersTicketsIN}) 
            ";

$sqlResult = $conn->prepare($sql);
$sqlResult->execute($params);
$totalData = $sqlResult->fetchColumn();
$totalFiltered = $totalData;  // when there is no search parameter then total number rows = total number filtered rows.


$sql = $QRY["tickets_in_queues"] . " AND 
            stat_ignored <> 1 AND 
            o.numero IN ({$placeholdersTicketsIN})   ";

$searchTerm = null;
$placeholdersSearchValues = [];
if ( !empty($requestData['search']['value']) ) {

    $searchTerm = '%' .noHtml($requestData['search']['value'] ). '%';
    
    $sql.=" AND ( p.problema LIKE ? ";  
	$sql.=" OR cl.nickname LIKE ? ";
	$sql.=" OR a.sistema LIKE ? ";
	$sql.=" OR o.contato LIKE ? ";
	$sql.=" OR l.local LIKE ? ";
	$sql.=" OR s.status LIKE ? ";
	$sql.=" OR o.numero LIKE ? )";

    $placeholdersSearchValues = [$searchTerm, $searchTerm, $searchTerm, $searchTerm, $searchTerm, $searchTerm, $searchTerm];
}

if ($searchTerm) {
    $resFilter = $conn->prepare($sql);
    
    $params = array_merge($params, $placeholdersSearchValues);
    $params = array_filter($params);
    $resFilter->execute($params);
    $totalFiltered = $resFilter->rowCount();
}

// 4. Adição Segura de Order e Limit
// Como $datatablesOrder vem da nossa Whitelist e $start/$length são (int), é seguro concatenar
$sql .= " ORDER BY {$datatablesOrder} {$datatablesOrderDir} LIMIT {$start}, {$length}";

$sqlResult = $conn->prepare($sql);
$sqlResult->execute($params);

$data = array();
$calculatorsCache = [];

foreach ($sqlResult->fetchAll() as $row){
    $nestedData = array(); 
    
    /* CHECAGEM DE SUB-CHAMADOS */
    $sqlSubCall = "select * from ocodeps where dep_pai = :numero or dep_filho = :numero";
    $execSubCall = $conn->prepare($sqlSubCall);
    $execSubCall->bindParam(':numero', $row['numero']);
    $execSubCall->execute();
    $regSub = $execSubCall->rowCount();
    if ($regSub > 0) {
        #É CHAMADO PAI?
        $sqlSubCall = "select * from ocodeps where dep_pai = :numero";
        $execSubCall = $conn->prepare($sqlSubCall);
        $execSubCall->bindParam(':numero', $row['numero']);
        $execSubCall->execute();
        $regSub = $execSubCall->rowCount();
        $comDeps = false;
        foreach ($execSubCall->fetchAll() as $rowSubPai) {
            $sqlStatus = "select o.*, s.* from ocorrencias o, `status` s  where o.numero = :numero and o.`status`=s.stat_id and s.stat_painel not in (3) ";
            $execStatus = $conn->prepare($sqlStatus);
            $execStatus->bindParam(':numero', $rowSubPai['dep_filho']);
            $execStatus->execute();
            $regStatus = $execStatus->rowCount();
            if ($regStatus > 0) {
                $comDeps = true;
            }
        }
            
        if ($comDeps) {
            $imgSub = "<img src='" . $imgsPath . "sub-ticket-red.svg' class='mb-1' height='10' title='" . trans('TICKET_WITH_RESTRICTIVE_RELATIONS') . "'>";
        } else {
            $imgSub = "<img src='" . $imgsPath . "sub-ticket-green.svg' class='mb-1' height='10' title='" . trans('TICKET_WITH_OPEN_RELATIONS') . "'>";
        }
    } else {
        $imgSub = "";
    }
    /* FINAL DA CHEGAGEM DE SUB-CHAMADOS */

    /* CHECAGEM DE ANEXOS */
    $qryImg = "select * from imagens where img_oco = :numero";
    $execImg = $conn->prepare($qryImg);
    $execImg->bindParam(':numero', $row['numero']);
    $execImg->execute();
    $regImg =  $execImg->rowCount();
    if ($regImg != 0) {
        $linkImg = "<a onClick=\"javascript:popup_wide('listFiles.php?COD=" . (int)$row['numero'] . "')\"><img src='../../includes/icons/attach2.png'></a>";
    } else {
        $linkImg = "";
    }
    /* FINAL DA CHECAGEM DE ANEXOS */


    /* DESCRIÇÃO DO CHAMADO */
    $texto = getCleanHtmlText($row['descricao'], $row['is_purified']);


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

    $renderTicketStatus = "<span class='btn btn-sm text-wrap' style='color: " . $row['textcolor'] . "; background-color: " . ($row['bgcolor'] ?? '#FFFFFF') . "'>" . $row['chamado_status'] . "</span>";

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
    
    $isRunning = $ticketTimeInfo['running'];
    $isWorkingHours = $calculator->isWorkingHours();

    $colTVNew = $ticketTimeInfo['solution']['time'];
    if (!empty($row['data_fechamento'])) {
        $colTVNew = $iconClosed . "&nbsp;" . $colTVNew;
    } elseif (!$isRunning && $isWorkingHours) {
        $colTVNew = $iconFrozen . "&nbsp;" . $colTVNew;
    } elseif (!$isRunning && !$isWorkingHours) {
        $colTVNew = $iconOutOfWorktime . "&nbsp;" . $colTVNew;
    }
    /* Final do trecho sobre o tempo filtrado */

    $tags = "<br/>" .strToTags($row['oco_tag'], 3);

    $lastEntryNotification = '';
    $lastEntry = getLastEntry($conn, $row['numero']);
    if (!empty($lastEntry['numero'])) {
        $responsible = getUserInfo($conn, $lastEntry['responsavel']);
        $dateLastEntry = dateScreen($lastEntry['data']);
        $title = ($responsible['nome'] ?? '');
        $content =  $lastEntry['assentamento'] . '<hr>' . $dateLastEntry;
        if ($lastEntry['responsavel'] == $row['aberto_por_cod']) {
            /* Assentamento realizado pelo solicitante */
            $lastEntryNotification = "<span class='badge badge-warning ticket-interaction p-2 mb-2' data-content='{$content}' title='{$title}'><i class='fas fa-user-edit fs-16 text-secondary'></i></span><br/>";
        } else {
            /* Se o assentamento tiver sido feito por um operador */
            $lastEntryNotification = "<span class='badge badge-info ticket-interaction p-2 mb-2' data-content='{$content}' title='{$title}'><i class='fas fa-check fs-16 text-white'></i></span><br/>";
        }
    } else {
        /* Sem nenhum assentamento */
        $lastEntryNotification = '<span class="badge badge-danger ticket-interaction p-2 mb-2" title="'.trans('NO_INTERACTION_YET').'"><i class="fas fa-clock fs-16 text-white"></i></span><br/>';
    }

/*     $ticketRate = getTicketRate($conn, $row['numero']);
    $isDone = ($config['conf_status_done'] == $row['status_cod'] ? true : false);
    $isRequester = ($_SESSION['s_uid'] == $row['aberto_por_cod'] ? true : false);
    
    $ratedInfo = getRatedInfo($conn, $row['numero']);
    $isRejected = (!empty($ratedInfo) && empty($ratedInfo['rate']) && !$isDone);
    $renderedRate = renderRate($ticketRate, $isDone, $isRequester, $isRejected); */

    /** Dias passados desde a conclusao do atendimento */
    $daysFromDone = daysFromDate($dataFechamento);
    /** Dias restantes para a aprovação e avaliacao */
    $remainingDays = $daysToApprove  - $daysFromDone;
    /** Data limite para a aprovação e avaliação do chamado */
    // $deadlineToApprove = dateScreen(addDaysToDate($dataFechamento, $daysToApprove), 0, 'd/m/Y H:i');
    $deadlineToApprove = dateScreen(addDaysToDate($dataFechamento, $daysToApprove, $onlyBusinessDays), 0, 'd/m/Y H:i');

    
    $nestedData[] = ""; /* reservado para o botao de expandir e esconder quando responsivo */
    $nestedData[] = $lastEntryNotification . "{$imgSub}&nbsp;<b>" . $row['numero'] . "</b><br/>" . $row['area'];
	$nestedData[] = $linkImg."&nbsp;".$row['problema'] . $tags;
    $nestedData[] = "<b>" . $row['contato'] . "</br><br/>" . $row['telefone'];
    $nestedData[] = "<b>" . $row['setor'] . "</b><br/>" . $texto;
    $nestedData[] = $renderTicketStatus;
    $nestedData[] = $colTVNew;
    $nestedData[] = $deadlineToApprove;
    // $nestedData[] = $remainingDays . '&nbsp;' . ($remainingDays > 1 ? trans('DAYS') : trans('DAY'));
    // $nestedData[] = "<i class='fas fa-calendar-alt text-oc-teal fa-lg mb-1'></i>&nbsp;" . dateScreen($row['oco_scheduled_to']);
    // $nestedData[] = "<span class='btn btn-sm ' style='color: " . $cor_font . "; background-color: " . $COR . "'>" . $row['pr_descricao'] . "</span>";
    $nestedData[] = "<img height='20' src='" . $imgsPath . "" . $ledSlaResposta . "' title='" . trans('HNT_RESPONSE_LED') . "'>&nbsp;<img height='20' src='" . $imgsPath . "" . $ledSlaSolucao . "' title='" . trans('HNT_SOLUTION_LED') . "'>";
    $nestedData['DT_RowId'] = 'id_' . $row['numero']; //DT_RowId é reservado
    
	$data[] = $nestedData;
}

/* MENSAGEM QUE SERÁ EXIBIDA EM CASO DE NENHUM REGISTRO ENCONTRADO */
// $customMessage = message('secondary','', trans('OCO_NOT_PENDING_TO_USER'),'','',true);

$json_data = array(
    "draw"            => intval( $requestData['draw'] ),   // for every request/draw by clientside , they send a number as a parameter, when they recieve a response/data they first check the draw number, so we are sending same number in draw. 
    "recordsTotal"    => intval( $totalData ),  // total number of records
    "recordsFiltered" => intval( $totalFiltered ), // total number of records after searching, if there is no searching then totalFiltered = totalData
    // "customMessage"   => $customMessage,
    "data"            => $data   // total data array
    );

echo json_encode($json_data);  // send data as json format

?>