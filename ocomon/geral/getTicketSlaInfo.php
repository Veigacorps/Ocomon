<?php require_once  __DIR__ . "/" . "../../includes/safe_session.php";
/*  Copyright 2026 Flávio Ribeiro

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

$numero = treatArrayKeyValue($_POST, 'numero', 'int');
if (empty($numero)) {
    exit();
}

$event = treatArrayKeyValue($_POST, 'event');

$imgsPath = "../../includes/imgs/";
$iconFrozen = "<span class='text-oc-teal' title='" . trans('HNT_TIMER_STOPPED') . "'><i class='fas fa-pause fa-lg'></i></span>";
$iconOutOfWorktime = "<span class='text-oc-teal' title='" . trans('HNT_TIMER_OUT_OF_WORKTIME') . "'><i class='fas fa-pause fa-lg'></i></i></span>";
$iconClosed = "<span class='text-oc-teal' title='" . trans('HNT_TICKET_CLOSED') . "'><i class='fas fa-check fa-lg'></i></span>";
$percLimit = $config['conf_sla_tolerance']; 

/** @var array $QRY */
$sql = $QRY["ocorrencias_full_ini"]. "WHERE o.numero = :numero";
try {
    $resultSQL = $conn->prepare($sql);
    $resultSQL->execute(array(':numero' => $numero));
}
catch (\Exception $e) {
    // pdoDebug(DEBUG_MODE, $e);
    logDatabaseError($e, __FUNCTION__);
    return false;
}
$row = $resultSQL->fetch();


    $referenceDate = (!empty($row['oco_real_open_date']) ? $row['oco_real_open_date'] : $row['data_abertura']);
    $dataAtendimento = $row['data_atendimento']; //data da primeira resposta ao chamado
    
    /* Para obter o tempo de solução a partir da primeira resposta */
    $dataAtendimentoOrAgendada = (!empty($row['data_atendimento']) ? $row['data_atendimento'] : (!empty($row['oco_scheduled_to']) ? $row['oco_scheduled_to'] : $referenceDate)); 
    
    $dataFechamento = $row['data_fechamento'] ?? $now;

    $profileCod = $wtUtils->getProfileCod($_SESSION['s_wt_areas'], $row['numero']);
    $worktimeProfile = $wtUtils->getWorktimeData($profileCod);

    // Instancia a calculadora de horas úteis
    $calculator = new WorkTimeCalculator($worktimeProfile, $holidays);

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

    $responseResult = $wtUtils->getSlaResult($ticketTimeInfo['response']['seconds'], $percLimit, $row['sla_resposta_tempo']);
    $solutionResult = $wtUtils->getSlaResult($ticketTimeInfo['solution']['seconds'], $percLimit, $row['sla_solucao_tempo']);
    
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

$data = array();

$formattedResponseTime = (!empty($row['sla_resposta_tempo']) ? slaTimeFormatter($row['sla_resposta_tempo']) . " (" . trans('FILTERED_TIME') . ")" : trans('NOT_DEFINED'));
$formattedSolutionTime = (!empty($row['sla_solucao_tempo']) ? slaTimeFormatter($row['sla_solucao_tempo']) . " (" . trans('FILTERED_TIME') . ")" : trans('NOT_DEFINED'));

// $data['sla_resposta'] = $row['sla_resposta'] ?? trans('MSG_NOT_DEFINED'); 
// $data['sla_solucao'] = $row['sla_solucao'] ?? trans('MSG_NOT_DEFINED'); 
$data['sla_resposta'] = $formattedResponseTime;
$data['sla_solucao'] = $formattedSolutionTime;

$responseInHours = "";
if (!empty($row['sla_resposta_tempo']) && $row['sla_resposta_tempo'] > 60)
    $responseInHours = round($row['sla_resposta_tempo'] / 60, 2) . " " . trans('FILTERED_HOURS'); else
    $responseInHours = trans('FILTERED_TIME');

$solutionInHours = "";
if (!empty($row['sla_solucao_tempo']) && $row['sla_solucao_tempo'] > 60)
    $solutionInHours = round($row['sla_solucao_tempo'] / 60, 2) . " " . trans('FILTERED_HOURS'); else
    $solutionInHours = trans('FILTERED_TIME');

$data['sla_resposta_in_hours'] = $responseInHours;
$data['sla_solucao_in_hours'] = $solutionInHours; 

$data['sla_response_result'] = $responseResult;
$data['sla_solution_result'] = $solutionResult;
$data['setor'] = $row['setor'];
$data['problema'] = $row['problema'];

$data['filter_time'] = "<img height='20' src='" . $imgsPath . "" . $ledSlaSolucao . "' title='" . trans('HNT_SOLUTION_LED') . "'>&nbsp;" . $colTVNew;
$data['response_time'] = "<img height='20' src='" . $imgsPath . "" . $ledSlaResposta . "' title='" . trans('HNT_RESPONSE_LED') . "'>&nbsp;" . $ticketTimeInfo['response']['time'];


$data['solution_filtered_time'] = $ticketTimeInfo['solution']['time'];
$data['solution_filtered_seconds'] = $ticketTimeInfo['solution']['seconds'];

$data['abs_response_time'] = $wtUtils->absoluteTime($referenceDate, (!empty($dataAtendimento) ? $dataAtendimento : date('Y-m-d H:i:s')))['inTime'];
$data['abs_solution_time'] = $wtUtils->absoluteTime($referenceDate, (!empty($dataFechamento) ? $dataFechamento : date('Y-m-d H:i:s')))['inTime'];


$data['abs_service_time'] = $wtUtils->absoluteTime((!empty($dataAtendimento) ? $dataAtendimento : $referenceDate), (!empty($dataFechamento) ? $dataFechamento : date('Y-m-d H:i:s')))['inTime'];


$data['solution_from_response_seconds'] = $ticketTimeInfo['solution']['seconds'] - $ticketTimeInfo['response']['seconds'];

if ($data['solution_from_response_seconds'] != 0) {
    $data['solution_from_response_time'] = secToTime($data['solution_from_response_seconds'])['verbose'];
} else {
    $data['solution_from_response_time'] = $data['solution_filtered_time'];
}

$data['event'] = $event;

echo json_encode($data);
