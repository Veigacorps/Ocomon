<?php require_once  __DIR__ . "/" . "../../includes/safe_session.php";
/*     Copyright 2026 Flávio Ribeiro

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
use OcomonApi\Support\WorkTimeCalculator;
use OcomonApi\Support\TicketTimeService;
use OcomonApi\Support\WorktimeUtils;
use includes\classes\AuthNew;

$auth = new AuthNew($_SESSION['s_logado'], $_SESSION['s_nivel'], 2, null, 'OR', 1);

$conn = ConnectPDO::getInstance();
$wtUtils = new WorktimeUtils($conn);
$holidays = $wtUtils->getHolidays();
$now = date('Y-m-d H:i:s');


set_time_limit(300);

$isAdmin = $_SESSION['s_nivel'] == 1;
$exception = "";

$dataPosted = [];
$post = [];

$paramsFilterClients = [];
$paramsFilterAreas = [];

if (isset($_POST)){
    $post = $_POST;
}

$dataPosted['client'] = (isset($post['client']) ? array_map('intval', $post['client']) : []);
$dataPosted['area'] = (isset($post['area']) ? array_map('intval', $post['area']) : []);

/* Se for filtro pelas áreas de destino do chamado (padrão) */
$dataPosted['requester_areas'] = (isset($post['requester_areas']) ? ($post['requester_areas'] == "yes" ? 1 : 0) : 0);
$dataPosted['render_custom_fields'] = (isset($post['render_custom_fields']) ? ($post['render_custom_fields'] == "yes" ? 1 : 0) : 0);

$dataPosted['app_from'] = (isset($post['app_from']) ? (noHtml($post['app_from'])) : "");




/* Filtro de seleção de clientes - formulário no painel de controle */
$filteredClientsString = "";
/* Controle para limitar os resultados com base nos clientes selecionados */
$qry_filter_clients = "";
if (!empty($dataPosted['client'])) {
    $filteredClientsString = implode(',', $dataPosted['client']);
    $paramsFilterClients = $dataPosted['client'];
}
if (!empty($filteredClientsString)) {
    $placeholdersClients = createPlaceholders($paramsFilterClients);
    $qry_filter_clients = " AND o.client IN ({$placeholdersClients}) ";
}



/* Controle para limitar os resultados das consultas às áreas do usuário logado quando a opção estiver habilitada */
$qry_filter_areas = "";
/* Filtro de seleção de áreas - formulário no painel de controle */
$filteredAreasString = "";
if (!empty($dataPosted['area'])) {
    $filteredAreasString = implode(',', $dataPosted['area']);
}


$aliasAreasFilter = ($dataPosted['requester_areas'] ? "ua.AREA" : "o.sistema");

$uareas = $_SESSION['s_uareas'] . ",-1";
$allowedAreas = array_map('intval', explode(',', $uareas));
$placeholderAllowedAreas = createPlaceholders($allowedAreas);
$postedAreas = $dataPosted['area'];
if (empty($filteredAreasString)) {
    if ($isAdmin) {
        $qry_filter_areas = "";
    } else {

        $paramsFilterAreas = $allowedAreas;
        $qry_filter_areas = " AND (" . $aliasAreasFilter . " IN ({$placeholderAllowedAreas}))";
    }
} else {
    if ($isAdmin) {
        $placeholdersAreas = createPlaceholders($postedAreas);
        $paramsFilterAreas = $postedAreas;
        $qry_filter_areas = " AND " . $aliasAreasFilter . " IN ({$placeholdersAreas})";
    } else {
        /* Se não for admin, garantir que apenas as areas do usuário logado sejam usadas */
        $filteredAreasString = implode(',', array_intersect($allowedAreas, $postedAreas));
        $areasValidValues = array_intersect($allowedAreas, $postedAreas);
        $paramsFilterAreas = $areasValidValues;
        $placeholdersValidAreas = createPlaceholders($areasValidValues);
        $qry_filter_areas = " AND " . $aliasAreasFilter . " IN ({$placeholdersValidAreas})";
    }
}


$hoje = date('Y-m-d 00:00:00');
$mes = date('Y-m-01 00:00:00');

$config = getConfig($conn);
$percLimit = $config['conf_sla_tolerance']; 

$maxAgeToCalc = 1; /* Chamados com tempo de vida maiores de $maxAgeToCalc anos não serão processados para cálculos de tempo nos cards */
$defaultValues = [
    'running' => 1,
    'response' => [
        'time' => 'Nao calculado',
        'seconds' => '0',
    ],
    'solution' => [
        'time' => 'Nao calculado',
        'seconds' => '0'
    ]
];

$calculatorsCache = [];
$totalEmAberto = 0;

$sqlParams = [];
$sqlParams = array_merge($paramsFilterClients, $paramsFilterAreas);

/* Total de chamados em aberto no sistema */
$sqlTotalEmAberto = "SELECT 
                        count(*) AS total 
                    FROM 
                        ocorrencias o, status s, usuarios ua 
                    WHERE 
                        o.aberto_por = ua.user_id AND 
                        s.not_done = 1 AND
                        o.status = s.stat_id AND 
                        o.oco_scheduled = 0 
                        {$qry_filter_clients} 
                        {$qry_filter_areas} ";
try {
    $res = $conn->prepare($sqlTotalEmAberto);
    $res->execute($sqlParams);
    /* final do total em aberto */
    $totalEmAberto = $res->fetch()['total'];
}
catch (\Exception $e) {
    logDatabaseError($e, __METHOD__);
    $erro = true;
}


/* Fila zerada */
$olderTicket = '';
$olderAge = '';
$olderDate = date('Y-m-d H:i:s');

$sqlParams = [];
$sqlParams = array_merge($paramsFilterClients, $paramsFilterAreas, $paramsFilterClients, $paramsFilterAreas);
/* Chamado mais antigo em aberto */
$sql = "SELECT 
            o.oco_real_open_date as data, o.numero 
        FROM 
            ocorrencias o, status s, usuarios ua 
        WHERE 
            o.aberto_por = ua.user_id AND 
            s.not_done = 1 AND
            o.status = s.stat_id AND 
            o.oco_real_open_date = (
                SELECT min(o.oco_real_open_date) 
                FROM 
                    ocorrencias o, status s , usuarios ua 
                WHERE 
                    o.aberto_por = ua.user_id AND
                    s.not_done = 1 AND
                    o.status = s.stat_id 
                    {$qry_filter_clients} 
                    {$qry_filter_areas}
            ) {$qry_filter_clients} {$qry_filter_areas}"; /* {$filter_areas} */
try {
    $res = $conn->prepare($sql);
    $res->execute($sqlParams);
    if ($res->rowCount()) {
        $rowOlder = $res->fetch();
        $olderTicket = $rowOlder['numero'];
        $olderDate = $rowOlder['data'];
        $olderAge = $wtUtils->absoluteTime($rowOlder['data'], date('Y-m-d H:i:s'))['inTime'];
    }
    /* Final do chamado mais antigo em aberto */
}
catch (\Exception $e) {
    logDatabaseError($e, __METHOD__);
    $erro = true;
}


$newerTicket = '';
$newerAge = '';
/* Chamado mais recente em aberto */
$sql = "SELECT 
            o.oco_real_open_date as data, o.numero 
        FROM 
            ocorrencias o, status s, usuarios ua 
        WHERE 
            o.aberto_por = ua.user_id AND 
            s.not_done = 1 AND
            s.stat_ignored <> 1 AND 
            o.oco_real_open_date = (
                    SELECT max(o.oco_real_open_date) 
                    FROM 
                        ocorrencias o, status s, usuarios ua 
                    WHERE 
                        o.aberto_por = ua.user_id AND 
                        s.not_done = 1 AND
                        o.status = s.stat_id 
                        {$qry_filter_clients} 
                        {$qry_filter_areas}
                    ) {$qry_filter_clients} {$qry_filter_areas}";
try {
    $res = $conn->prepare($sql);
    $res->execute($sqlParams);
    if ($res->rowCount()) {
        $rowNewer = $res->fetch();
        $newerTicket = $rowNewer['numero'];
        $newerAge = $wtUtils->absoluteTime($rowNewer['data'], date('Y-m-d H:i:s'))['inTime'];
    }
    /* Final do chamado mais recente em aberto */
}
catch (\Exception $e) {
    logDatabaseError($e, __METHOD__);
    $erro = true;
}


$sqlParams = [];
$sqlParams = array_merge($paramsFilterClients, $paramsFilterAreas);

$agendados = 0;
/* Agendados */
$sqlAgendados = "SELECT 
                    count(*) as total 
                FROM 
                    ocorrencias o, usuarios ua, `status` s
                WHERE 
                    o.aberto_por = ua.user_id AND 
                    o.status = s.stat_id AND 
                    s.stat_ignored <> 1 AND
                    o.oco_scheduled = 1 
                    {$qry_filter_clients} 
                    {$qry_filter_areas}
                ";

try {
    $resultAgendados = $conn->prepare($sqlAgendados);
    $resultAgendados->execute($sqlParams);
    $agendados = $resultAgendados->fetch()['total'];
}
catch (\Exception $e) {
    logDatabaseError($e, __METHOD__);
}


/* Aguardando avaliacao */
$waitingRate = 0;
$doneStatus = $config['conf_status_done'];
$daysToApprove = $config['conf_time_to_close_after_done'];
$onlyBusinessDays = ($config['conf_only_weekdays_to_count_after_done'] ? true : false);

$dateFrom = subDaysFromDate(date('Y-m-d H:i:s'), $daysToApprove, $onlyBusinessDays);

$sqlParams = [];
$sqlParams[] = $doneStatus;
$sqlParams[] = $dateFrom;
$sqlParams = array_merge($sqlParams, $paramsFilterClients, $paramsFilterAreas);

$sqlWaitingRate = "SELECT 
            count(*) as total
        FROM 
            usuarios ua, `status` s, ocorrencias o
            LEFT JOIN tickets_rated tr ON tr.ticket = o.numero
        WHERE
            o.aberto_por = ua.user_id AND 
            o.status = s.stat_id AND 
            s.stat_ignored <> 1 AND
            o.`operador` <> o.`aberto_por` AND
            o.`status` = ? AND
            o.`data_fechamento` IS NOT NULL AND
            o.`data_fechamento` >= ? AND
            tr.rate IS NULL
            {$qry_filter_clients} 
            {$qry_filter_areas}
        ";
try {
    $resultWaitingRate = $conn->prepare($sqlWaitingRate);
    $resultWaitingRate->execute($sqlParams);
    $waitingRate = $resultWaitingRate->fetch()['total'];
}
catch (\Exception $e) {
    logDatabaseError($e, __METHOD__);
}



$sqlParams = [];
$sqlParams = array_merge($sqlParams, $paramsFilterClients, $paramsFilterAreas);
/* Fila aberta */
$sqlFilaGeral = "SELECT 
                    count(*) as total 
                FROM 
                    ocorrencias o, status s, usuarios ua 
                WHERE 
                    o.aberto_por = ua.user_id AND 
                    o.status = s.stat_id AND 
                    s.open_queue = 1 AND
                    o.oco_scheduled = 0 
                    {$qry_filter_clients} 
                    {$qry_filter_areas}
                ";
$resultFilaGeral = $conn->prepare($sqlFilaGeral);
$resultFilaGeral->execute($sqlParams);
$filaGeral = $resultFilaGeral->fetch()['total'];
$percFilaGeral = 0;
if ($totalEmAberto) {
    $percFilaGeral = round($filaGeral * 100 / $totalEmAberto, 2);
}


/* Busca geral de ocorrencias em aberto para os cálculos de tempos de resposta  */
$countResponseUndefined = 0;
$countResponseGreen = 0;
$countResponseYellow = 0;
$countResponseRed = 0;

$countSolutionUndefined = 0;
$countSolutionGreen = 0;
$countSolutionYellow = 0;
$countSolutionRed = 0;

$absoluteReponseTime = 0;
$absoluteSolutionTime = 0;
$filteredResponseTime = 0;
$filteredSolutionTime = 0;

$frozenByStatus = 0;
$frozenByWorktime = 0;

$percResponseUndefined = 0;
$percResponseGreen = 0;
$percResponseYellow = 0;
$percResponseRed = 0;
$percSolutionUndefined = 0;
$percSolutionGreen = 0;
$percSolutionYellow = 0;
$percSolutionRed = 0;
$avgAbsoluteResponseTime = 0;
$avgAbsoluteSolutionTime = 0;
$avgFilteredResponseTime = 0;
$avgFilteredSolutionTime = 0;



$sqlParams = [];
$sqlParams[] = $olderDate;
$sqlParams = array_merge($sqlParams, $paramsFilterClients, $paramsFilterAreas);

/** @var array $QRY */
$sql = $QRY["tickets_in_queues"] . " AND 
            not_done = 1 AND 
            oco_real_open_date >= ?  
            {$qry_filter_clients} 
            {$qry_filter_areas}";
$res = $conn->prepare($sql);
$res->execute($sqlParams);
$countRecords = $res->rowCount();
foreach ($res->fetchAll() as $row) {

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

    if (!olderThan($referenceDate, $maxAgeToCalc)) {
        // Processa o chamado
        $ticketTimeInfo = $timeService->getTicketTimeInfo(
            $row['numero'], 
            $referenceDate, 
            $dataAtendimento, 
            $dataFechamento, 
            $row['status_cod']
        );
    } else {
        $ticketTimeInfo = $defaultValues;
    }
    
    /* Retorna os leds indicativos (bolinhas) para os tempos de resposta e solução */
    $ledSlaResposta = $wtUtils->showLedSLA($ticketTimeInfo['response']['seconds'], $percLimit, $row['sla_resposta_tempo']);
    $ledSlaSolucao = $wtUtils->showLedSLA($ticketTimeInfo['solution']['seconds'], $percLimit, $row['sla_solucao_tempo']);

    $isRunning = $ticketTimeInfo['running'];
    $isWorkingHours = $calculator->isWorkingHours();
    
    if ($timeService->isStatusFreeze($row['status_cod'])) {
        /* Pausado em função do status */
        $frozenByStatus ++;
    } elseif (!$isRunning) {
        /* Pausado em função da jornada de trabalho */
        $frozenByWorktime ++;
    }

    $slaResponseResult = $wtUtils->getSlaResult($ticketTimeInfo['response']['seconds'], $percLimit, $row['sla_resposta_tempo']);
    
    if ($slaResponseResult == 1) {
        $countResponseUndefined ++;
    } elseif ($slaResponseResult == 2) {
        $countResponseGreen ++;
    } elseif ($slaResponseResult == 3) {
        $countResponseYellow ++;
    } elseif ($slaResponseResult == 4) {
        $countResponseRed ++;
    }

    $slaSolutionResult = $wtUtils->getSlaResult($ticketTimeInfo['solution']['seconds'], $percLimit, $row['sla_solucao_tempo']);

    if ($slaSolutionResult == 1) {
        $countSolutionUndefined ++;
    } elseif ($slaSolutionResult == 2) {
        $countSolutionGreen ++;
    } elseif ($slaSolutionResult == 3) {
        $countSolutionYellow ++;
    } elseif ($slaSolutionResult == 4) {
        $countSolutionRed ++;
    }

    $absoluteReponseTime += $wtUtils->absoluteTime($referenceDate, (!empty($dataAtendimento) ? $dataAtendimento : $now))['inSeconds'];
    $absoluteSolutionTime += $wtUtils->absoluteTime($referenceDate, $now)['inSeconds'];

    $filteredResponseTime += $ticketTimeInfo['response']['seconds'];
    $filteredSolutionTime += $ticketTimeInfo['solution']['seconds'];

}
/* Variáveis sobre os chamados em aberto no sistema */
if ($countRecords) {
    $percResponseUndefined = round($countResponseUndefined * 100 / $countRecords,2);
    $percResponseGreen = round($countResponseGreen * 100 / $countRecords,2);
    $percResponseYellow = round($countResponseYellow * 100 / $countRecords,2);
    $percResponseRed = round($countResponseRed * 100 / $countRecords,2);
    $percSolutionUndefined = round($countSolutionUndefined * 100 / $countRecords,2);
    $percSolutionGreen = round($countSolutionGreen * 100 / $countRecords,2);
    $percSolutionYellow = round($countSolutionYellow * 100 / $countRecords,2);
    $percSolutionRed = round($countSolutionRed * 100 / $countRecords,2);
    $avgAbsoluteResponseTime = secToTime(floor($absoluteReponseTime/$countRecords))['verbose'];
    $avgAbsoluteSolutionTime = secToTime(floor($absoluteSolutionTime/$countRecords))['verbose'];
    $avgFilteredResponseTime = secToTime(floor($filteredResponseTime/$countRecords))['verbose'];
    $avgFilteredSolutionTime = secToTime(floor($filteredSolutionTime/$countRecords))['verbose'];
}

/* final das variáveis sobre os chamados em aberto no sistema */


$data = array();

/* Variáveis para as listagens vindas a partir dos cards */

$data['olderTicket'] = $olderTicket;
$data['olderTicketFilter']["ticket"] = $olderTicket;

$data['olderAge'] = truncateTime($olderAge, 2);
$data['newerTicket'] = $newerTicket;
$data['newerTicketFilter']["ticket"] = $newerTicket;
$data['newerAge'] = truncateTime($newerAge, 2);


$data['filaGeral'] = $filaGeral;
$data['filaGeralFilter']["open_queue"] = 1;
$data['filaGeralFilter']["app_from"] = $dataPosted['app_from'];
$data['filaGeralFilter']["is_requester_area"] = $dataPosted['requester_areas'];
$data['filaGeralFilter']["areas_filter"] = $filteredAreasString;
$data['filaGeralFilter']["clients_filter"] = $filteredClientsString;
$data['filaGeralFilter']["render_custom_fields"] = $dataPosted['render_custom_fields'];


$data['agendados'] = $agendados;
$data['agendadosFilter']["scheduled"] = 1;
$data['agendadosFilter']["app_from"] = $dataPosted['app_from'];
$data['agendadosFilter']["is_requester_area"] = $dataPosted['requester_areas'];
$data['agendadosFilter']["areas_filter"] = $filteredAreasString;
$data['agendadosFilter']["clients_filter"] = $filteredClientsString;
$data['agendadosFilter']["render_custom_fields"] = $dataPosted['render_custom_fields'];


$data['waitingRate'] = $waitingRate;
$data['waitingRateFilter']["waitingRate"] = 1;
$data['waitingRateFilter']["app_from"] = $dataPosted['app_from'];
$data['waitingRateFilter']["is_requester_area"] = $dataPosted['requester_areas'];
$data['waitingRateFilter']["areas_filter"] = $filteredAreasString;
$data['waitingRateFilter']["clients_filter"] = $filteredClientsString;
$data['waitingRateFilter']["render_custom_fields"] = $dataPosted['render_custom_fields'];

$data['percFilaGeral'] = $percFilaGeral;
$data['frozenByStatus'] = $frozenByStatus;
$data['frozenByStatusFilter']["time_freeze_status_only"] = 1;
$data['frozenByStatusFilter']["app_from"] = $dataPosted['app_from'];
$data['frozenByStatusFilter']["is_requester_area"] = $dataPosted['requester_areas'];
$data['frozenByStatusFilter']["areas_filter"] = $filteredAreasString;
$data['frozenByStatusFilter']["clients_filter"] = $filteredClientsString;
$data['frozenByStatusFilter']["render_custom_fields"] = $dataPosted['render_custom_fields'];

$data['frozenByWorktime'] = $frozenByWorktime;

/* SLA de Resposta */
$data['percResponseUndefined'] = $percResponseUndefined;
$data['percResponseGreen'] = $percResponseGreen;
$data['percResponseYellow'] = $percResponseYellow;
$data['percResponseRed'] = $percResponseRed;
/* SLA de Solução */
$data['percSolutionUndefined'] = $percSolutionUndefined;
$data['percSolutionGreen'] = $percSolutionGreen;
$data['percSolutionYellow'] = $percSolutionYellow;
$data['percSolutionRed'] = $percSolutionRed;
/* Média absoluta de resposta e solução para chamados em aberto */
$data['openAvgAbsResponseTime'] = truncateTime($avgAbsoluteResponseTime, 2);
$data['openAvgAbsSolutionTime'] = truncateTime($avgAbsoluteSolutionTime, 2);
/* Média filtrada (considera o tempo filtrado) de resposta e solução para chamados em aberto */
$data['openAvgFilteredResponseTime'] = truncateTime($avgFilteredResponseTime, 2);
$data['openAvgFilteredSolutionTime'] = truncateTime($avgFilteredSolutionTime, 2);
/* Final das info dos chamados em aberto */



/* Busca geral de ocorrencias concluúdas para os cálculos de tempos de solução  */
$countResponseUndefined = 0;
$countResponseGreen = 0;
$countResponseYellow = 0;
$countResponseRed = 0;

$countSolutionUndefined = 0;
$countSolutionGreen = 0;
$countSolutionYellow = 0;
$countSolutionRed = 0;

$absoluteReponseTime = 0;
$absoluteSolutionTime = 0;

$percResponseUndefined = 0;
$percResponseGreen = 0;
$percResponseYellow = 0;
$percResponseRed = 0;
$percSolutionUndefined = 0;
$percSolutionGreen = 0;
$percSolutionYellow = 0;
$percSolutionRed = 0;
$avgAbsoluteResponseTime = 0;
$avgAbsoluteSolutionTime = 0;


$sqlParams = [];
$sqlParams = array_merge($sqlParams, $paramsFilterClients, $paramsFilterAreas);

$sql = $QRY["ocorrencias_full_ini"] . " WHERE stat_ignored <> 1 AND o.status = 4 AND o.data_fechamento >= '" . date('Y-m-01 00:00:00') . "' {$qry_filter_clients}  {$qry_filter_areas}"; /* apenas encerrados no mês corrente */
$res = $conn->prepare($sql);
$res->execute($sqlParams);
$countRecords = $res->rowCount();
foreach ($res->fetchAll() as $row) {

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

    if (!olderThan($referenceDate, $maxAgeToCalc)) {
        // Processa o chamado
        $ticketTimeInfo = $timeService->getTicketTimeInfo(
            $row['numero'], 
            $referenceDate, 
            $dataAtendimento, 
            $dataFechamento, 
            $row['status_cod']
        );
    } else {
        $ticketTimeInfo = $defaultValues;
    }

    /* Retorna os leds indicativos (bolinhas) para os tempos de resposta e solução */
    $ledSlaResposta = $wtUtils->showLedSLA($ticketTimeInfo['response']['seconds'], $percLimit, $row['sla_resposta_tempo']);
    $ledSlaSolucao = $wtUtils->showLedSLA($ticketTimeInfo['solution']['seconds'], $percLimit, $row['sla_solucao_tempo']);

    $isRunning = $ticketTimeInfo['running'];
    $isWorkingHours = $calculator->isWorkingHours();

    
    $slaResponseResult = $wtUtils->getSlaResult($ticketTimeInfo['response']['seconds'], $percLimit, $row['sla_resposta_tempo']);
    
    if ($slaResponseResult == 1) {
        $countResponseUndefined ++;
    } elseif ($slaResponseResult == 2) {
        $countResponseGreen ++;
    } elseif ($slaResponseResult == 3) {
        $countResponseYellow ++;
    } elseif ($slaResponseResult == 4) {
        $countResponseRed ++;
    }

    $slaSolutionResult = $wtUtils->getSlaResult($ticketTimeInfo['solution']['seconds'], $percLimit, $row['sla_solucao_tempo']);

    if ($slaSolutionResult == 1) {
        $countSolutionUndefined ++;
    } elseif ($slaSolutionResult == 2) {
        $countSolutionGreen ++;
    } elseif ($slaSolutionResult == 3) {
        $countSolutionYellow ++;
    } elseif ($slaSolutionResult == 4) {
        $countSolutionRed ++;
    }

    $absoluteReponseTime += $wtUtils->absoluteTime($referenceDate, (!empty($dataAtendimento) ? $dataAtendimento : $now))['inSeconds'];
    $absoluteSolutionTime += $wtUtils->absoluteTime($referenceDate, $now)['inSeconds'];

}
/* Variáveis sobre os chamados encerrados no mês corrente */
if ($countRecords) {
    $percResponseUndefined = round($countResponseUndefined * 100 / $countRecords,2);
    $percResponseGreen = round($countResponseGreen * 100 / $countRecords,2);
    $percResponseYellow = round($countResponseYellow * 100 / $countRecords,2);
    $percResponseRed = round($countResponseRed * 100 / $countRecords,2);
    $percSolutionUndefined = round($countSolutionUndefined * 100 / $countRecords,2);
    $percSolutionGreen = round($countSolutionGreen * 100 / $countRecords,2);
    $percSolutionYellow = round($countSolutionYellow * 100 / $countRecords,2);
    $percSolutionRed = round($countSolutionRed * 100 / $countRecords,2);
    $avgAbsoluteResponseTime = secToTime(floor($absoluteReponseTime/$countRecords))['verbose'];
    $avgAbsoluteSolutionTime = secToTime(floor($absoluteSolutionTime/$countRecords))['verbose'];
}

/* final das variáveis sobre os chamados encerrados no mês corrente */



/* SLA de Resposta - chamados encerrados no mês corrente */
$data['percDoneResponseUndefined'] = $percResponseUndefined;
$data['percDoneResponseGreen'] = $percResponseGreen;
$data['percDoneResponseYellow'] = $percResponseYellow;
$data['percDoneResponseRed'] = $percResponseRed;
/* SLA de Solução - encerrados */
$data['percDoneSolutionUndefined'] = $percSolutionUndefined;
$data['percDoneSolutionGreen'] = $percSolutionGreen;
$data['percDoneSolutionYellow'] = $percSolutionYellow;
$data['percDoneSolutionRed'] = $percSolutionRed;
/* Média absoluta de resposta e solução para chamados encerrados */
$data['doneAvgAbsResponseTime'] = $avgAbsoluteResponseTime;
$data['doneAvgAbsSolutionTime'] = $avgAbsoluteSolutionTime;
/* Final das info dos chamados encerrados no mês corrente */




/* Busca geral de ocorrencias concluídas na data atual para os cálculos de tempos de solução  */
$countResponseUndefined = 0;
$countResponseGreen = 0;
$countResponseYellow = 0;
$countResponseRed = 0;

$countSolutionUndefined = 0;
$countSolutionGreen = 0;
$countSolutionYellow = 0;
$countSolutionRed = 0;

$absoluteReponseTime = 0;
$absoluteSolutionTime = 0;

$percResponseUndefined = 0;
$percResponseGreen = 0;
$percResponseYellow = 0;
$percResponseRed = 0;
$percSolutionUndefined = 0;
$percSolutionGreen = 0;
$percSolutionYellow = 0;
$percSolutionRed = 0;
$avgAbsoluteResponseTime = 0;
$avgAbsoluteSolutionTime = 0;

$sqlParams = [];
$sqlParams = array_merge($sqlParams, $paramsFilterClients, $paramsFilterAreas);

$sql = $QRY["ocorrencias_full_ini"] . " WHERE stat_ignored <> 1 AND o.status = 4 AND o.data_fechamento >= '" . date('Y-m-d 00:00:00') . "' {$qry_filter_clients}  {$qry_filter_areas}"; /* apenas encerrados na data corrente corrente */
$res = $conn->prepare($sql);
$res->execute($sqlParams);
$countRecords = $res->rowCount();
foreach ($res->fetchAll() as $row) {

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

    /* Realiza todas as checagens necessárias para retornar os tempos de resposta e solução para o chamado */
    if (!olderThan($referenceDate, $maxAgeToCalc)) {
        // Processa o chamado
        $ticketTimeInfo = $timeService->getTicketTimeInfo(
            $row['numero'], 
            $referenceDate, 
            $dataAtendimento, 
            $dataFechamento, 
            $row['status_cod']
        );
    } else {
        $ticketTimeInfo = $defaultValues;
    }
    

    /* Retorna os leds indicativos (bolinhas) para os tempos de resposta e solução */
    /* Retorna os leds indicativos (bolinhas) para os tempos de resposta e solução */
    $ledSlaResposta = $wtUtils->showLedSLA($ticketTimeInfo['response']['seconds'], $percLimit, $row['sla_resposta_tempo']);
    $ledSlaSolucao = $wtUtils->showLedSLA($ticketTimeInfo['solution']['seconds'], $percLimit, $row['sla_solucao_tempo']);

    $isRunning = $ticketTimeInfo['running'];
    $isWorkingHours = $calculator->isWorkingHours();

    
    $slaResponseResult = $wtUtils->getSlaResult($ticketTimeInfo['response']['seconds'], $percLimit, $row['sla_resposta_tempo']);
    
    if ($slaResponseResult == 1) {
        $countResponseUndefined ++;
    } elseif ($slaResponseResult == 2) {
        $countResponseGreen ++;
    } elseif ($slaResponseResult == 3) {
        $countResponseYellow ++;
    } elseif ($slaResponseResult == 4) {
        $countResponseRed ++;
    }

    $slaSolutionResult = $wtUtils->getSlaResult($ticketTimeInfo['solution']['seconds'], $percLimit, $row['sla_solucao_tempo']);

    if ($slaSolutionResult == 1) {
        $countSolutionUndefined ++;
    } elseif ($slaSolutionResult == 2) {
        $countSolutionGreen ++;
    } elseif ($slaSolutionResult == 3) {
        $countSolutionYellow ++;
    } elseif ($slaSolutionResult == 4) {
        $countSolutionRed ++;
    }

    $absoluteReponseTime += $wtUtils->absoluteTime($referenceDate, (!empty($dataAtendimento) ? $dataAtendimento : $now))['inSeconds'];

    $absoluteSolutionTime += $wtUtils->absoluteTime($referenceDate, $now)['inSeconds'];

}
/* Variáveis sobre os chamados encerrados na data corrente */
if ($countRecords) {
    $percResponseUndefined = round($countResponseUndefined * 100 / $countRecords,2);
    $percResponseGreen = round($countResponseGreen * 100 / $countRecords,2);
    $percResponseYellow = round($countResponseYellow * 100 / $countRecords,2);
    $percResponseRed = round($countResponseRed * 100 / $countRecords,2);
    $percSolutionUndefined = round($countSolutionUndefined * 100 / $countRecords,2);
    $percSolutionGreen = round($countSolutionGreen * 100 / $countRecords,2);
    $percSolutionYellow = round($countSolutionYellow * 100 / $countRecords,2);
    $percSolutionRed = round($countSolutionRed * 100 / $countRecords,2);
    $avgAbsoluteResponseTime = secToTime(floor($absoluteReponseTime/$countRecords))['verbose'];
    $avgAbsoluteSolutionTime = secToTime(floor($absoluteSolutionTime/$countRecords))['verbose'];
}

/* final das variáveis sobre os chamados encerrados na data corrente */



/* SLA de Resposta - chamados encerrados na data corrente */
$data['percDoneTodayResponseUndefined'] = $percResponseUndefined;
$data['percDoneTodayResponseGreen'] = $percResponseGreen;
$data['percDoneTodayResponseYellow'] = $percResponseYellow;
$data['percDoneTodayResponseRed'] = $percResponseRed;
/* SLA de Solução - encerrados */
$data['percDoneTodaySolutionUndefined'] = $percSolutionUndefined;
$data['percDoneTodaySolutionGreen'] = $percSolutionGreen;
$data['percDoneTodaySolutionYellow'] = $percSolutionYellow;
$data['percDoneTodaySolutionRed'] = $percSolutionRed;
/* Média absoluta de resposta e solução para chamados encerrados */
$data['doneTodayAvgAbsResponseTime'] = $avgAbsoluteResponseTime;
$data['doneTodayAvgAbsSolutionTime'] = $avgAbsoluteSolutionTime;
/* Final das info dos chamados encerrados na data corrente */




echo json_encode($data);
