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
$auth = new AuthNew($_SESSION['s_logado'], $_SESSION['s_nivel'], 2, null, 'OR', 1);

use OcomonApi\Support\WorkTimeCalculator;
use OcomonApi\Support\WorktimeUtils;
use includes\classes\ConnectPDO;

$conn = ConnectPDO::getInstance();

$wtUtils = new WorktimeUtils($conn);
$holidays = $wtUtils->getHolidays();
$now = date('Y-m-d H:i:s');

$isAdmin = $_SESSION['s_nivel'] == 1;

$exception = "";
$criteria = [];
$criteriaText = "";
$arrayCaption = [];
$caption = "";
$data = [];
$data['success'] = true;
$data['message'] = "";
$data['total'] = 0;
$data['generate_chart'] = 1;
$uareas = explode(',', (string)$_SESSION['s_uareas']);
$terms = "";

$hora_inicio = ' 00:00:00';
$hora_fim = ' 23:59:59';
$post = $_POST;


$data['client'] = treatArrayKeyValue($_POST, 'client', 'int');
$data['area'] = treatArrayKeyValue($_POST, 'area', 'int');
$data['startDate'] = treatArrayKeyValue($_POST, 'd_ini');
$data['endDate'] = treatArrayKeyValue($_POST, 'd_fim');
$data['action'] = treatArrayKeyValue($_POST, 'action');
$data['context'] = treatArrayKeyValue($_POST, 'state', 'int') ?? 1;
$data['treater'] = treatArrayKeyValue($_POST, 'treater', 'int');



/** 
* Bloco de filtro de clientes
*/
$clientParams = [];
$sqlFilterClient = "";
$clientName = "";
$arrayCaption['client'] = trans('FILTERED_CLIENT') . ": " . trans('NONE_FILTER');
if ($data['client']) {
    $clientParams[] = $data['client'];
    $sqlFilterClient = " AND o.client = ? ";
    $clientName = getClients($conn, $data['client'])['nickname'];
    $arrayCaption['client'] = trans('FILTERED_CLIENT') . ":<b>{$clientName}</b>";
}
/** Final do bloco de filtro de clientes */


/**
* Áreas de atendimento
*/
$sqlFilterAreas = "";
$areas_names = "";
$u_areas = "";
$arrayCaption['areas'] = trans('FILTERED_AREA') . ":<b>" . trans('NONE_FILTER') . "</b>";

$userAreas = explode(',', $_SESSION['s_uareas']);
$areasParams = [];
$areaFilter = buildAreaFilter($data['area'], $userAreas, $isAdmin, "o", "sistema");
if (!$areaFilter['authorized']) {
    echo message('danger', 'Ooops!', trans('SOME_ERROR_DONT_PROCEED'), '');
    return false;
}
/* Atribui os resultados validados para a injeção na query final via PDO */
$sqlFilterAreas = $areaFilter['sql'];
$areasParams  = $areaFilter['params'];

if (!$isAdmin) {
    $array_areas_names = getUserAreasNames($conn, $_SESSION['s_uareas']);
    $areas_names = implode(', ', $array_areas_names);
}

$areaName = "";
if ($data['area']) {
    $areaName = getAreaInfo($conn, $data['area'])['area_name'];
    $arrayCaption['areas'] = trans('FILTERED_AREA') . ":<b>{$areaName}</b>";
} else {
    $arrayCaption['areas'] = (!$isAdmin ? trans('FILTERED_AREA') . ": <b>[" . $areas_names . "]</b>" : $arrayCaption['areas']);
}
/** Final do bloco referente às áreas de atendimento */


/**
 * Bloco para tratadores / operadores
 */
$treaterParams = [];
$sqlFilterTreater = "";
$treaterName = "";
$arrayCaption['treater'] = trans('WORKER') . ": " . trans('NONE_FILTER');
if ($data['treater']) {
    $treaterParams[] = $data['treater'];
    $sqlFilterTreater = " AND u.user_id = ? ";
    $treaterName = getUserInfo($conn, $data['treater'])['nome'];
    $arrayCaption['treater'] = trans('WORKER') . ":<b>{$treaterName}</b>";
}
/** Final do bloco para tratadores / operadores */


/**
 * Bloco referente aos contextos sobre as datas
 */
$labelsByContexts = [
    1 => trans('STATE_OPEN_CLOSE_IN_SEARCH_RANGE'),
    2 => trans('STATE_OPEN_IN_SEARCH_RANGE'),
    3 => trans('STATE_OPEN_IN_SEARCH_RANGE_CLOSE_ANY_TIME'),
    4 => trans('STATE_OPEN_ANY_TIME_CLOSE_IN_SEARCH_RANGE'),
    5 => trans('STATE_JUST_OPEN_IN_SEARCH_RANGE')
];

$sqlDateContext = [
    1 => " AND o.data_abertura >= ? AND o.data_abertura <= ? 
            AND o.data_fechamento IS NOT NULL 
            AND o.data_fechamento >= ? AND o.data_fechamento <= ? ",
    2 => " AND o.data_abertura >= ? AND o.data_abertura <= ? 
            AND (o.data_fechamento >= ? OR o.data_fechamento IS NULL) ",
    3 => " AND o.data_abertura >= ? AND o.data_abertura <= ? 
            AND o.data_fechamento IS NOT NULL ",
    4 => " AND o.data_fechamento >= ? AND o.data_fechamento <= ? ",
    5 => " AND o.data_abertura >= ? AND o.data_abertura <= ? "
];


if (empty($data['startDate']) || empty($data['endDate'])) {
    $data = [];
    $data['success'] = false;
    $data['field_id'] = "d_ini";
    $data['message'] = trans('MSG_CHECK_PERIOD');
    $data['message'] = message('warning', 'Ooops!', $data['message'], '', '');
    echo json_encode($data);
    return false;
}

if (!isValidDate($data['startDate'], 'd/m/Y') || !isValidDate($data['endDate'], 'd/m/Y')) {

    $data = [];
    $data['success'] = false; 
    $data['field_id'] = "d_ini";
    $data['message'] = trans('BAD_FIELD_FORMAT');

    $data['message'] = message('warning', 'Ooops!', $data['message'], '', '');
    echo json_encode($data);
    return false;
}

$d_ini = $data['startDate'] . $hora_inicio;
$d_ini = dateDB($d_ini);

$d_fim = $data['endDate'] . $hora_fim;
$d_fim = dateDB($d_fim);

if ($d_ini > $d_fim) {
    $data = [];
    $data['success'] = false; 
    $data['field_id'] = "d_ini";
    $data['message'] = trans('MSG_COMPARE_DATE');

    $data['message'] = message('warning', 'Ooops!', $data['message'], '', '');
    echo json_encode($data);
    return false;
}

$dateParams[] = $d_ini;
$dateParams[] = $d_fim;

$dateContextParams = [
    1 => [$d_ini, $d_fim, $d_ini, $d_fim],
    2 => [$d_ini, $d_fim, $d_fim],
    3 => [$d_ini, $d_fim],
    4 => [$d_ini, $d_fim],
    5 => [$d_ini, $d_fim]
];

$_SESSION['s_rep_filters']['d_ini'] = $_POST['d_ini'];
$_SESSION['s_rep_filters']['d_fim'] = $_POST['d_fim'];
$_SESSION['s_rep_filters']['client'] = $data['client'] ?? "";
$_SESSION['s_rep_filters']['area'] = $data['area'] ?? "";
$_SESSION['s_rep_filters']['state'] = $data['context'] ?? 1;


// $termsTotal = "";
$chart_title_sufix = '_chart_title';
$chart_1_prefix = 'chart_01';
$chart_2_prefix = 'chart_02';
$chart_3_prefix = 'chart_03';
$chart_4_prefix = 'chart_04';
$chart_5_prefix = 'chart_05';


/* Período */
$arrayCaption['range'] = trans('RANGE_FROM_TO') . ':&nbsp;<b>' . $data['startDate'] . ' - ' . $data['endDate'] . '</b>';

/* Contexto */
$arrayCaption['context'] = trans('CONTEXT') . ':&nbsp;<b>' . $labelsByContexts[$data['context']] . '</b>';

/* Montagem do texto dos critérios */
$caption = implode(' | ', $arrayCaption);
$data['criteria'] = $caption;
/* Final da montagem dos critérios */


/* Agrupada pelos operadores */
$data['table_1'] = [];
/* Agrupada pelos operadores e pelos clientes */
$data['table_2'] = [];
/* Agrupada pelos operadores e pelas áreas de atendimento */
$data['table_3'] = [];
/* Dados baseados na fila direta */
$data['table_4'] = [];

$data['tickets'] = [];

$workers = [];

$blockParams = array_merge($clientParams, $areasParams, $treaterParams, $dateContextParams[$data['context']]);
$sql = "SELECT
            u.user_id, u.nome,
            COALESCE (SUM(tts.full_seconds), 0) as seconds,
            COALESCE (CONCAT
                        (
                            SUM(tts.hours),
                            ':',
                            FLOOR(SUM(tts.minutes)),
                            ':',
                            SUM(tts.seconds)
                        ), '00:00:00') as concated_time
        FROM
            tickets_treaters_stages tts,
            usuarios u,
            sistemas a,
            ocorrencias o
            LEFT JOIN clients cl ON cl.id = o.client
        WHERE
            tts.treater_id = u.user_id AND
            tts.ticket = o.numero AND
            o.sistema = a.sis_id AND
            o.data_fechamento IS NOT NULL 
            {$sqlFilterClient}
            {$sqlFilterAreas}
            {$sqlFilterTreater}
            {$sqlDateContext[$data['context']]}
        GROUP BY
            u.user_id, u.nome
        ORDER BY
            seconds DESC
    ";

    try {
        $res = $conn->prepare($sql);
        $res->execute($blockParams);
        if ($res->rowCount()) {
            $data['table_1'] = $res->fetchAll();
        }
    } catch (PDOException $e) {
        logDatabaseError($e, __FILE__);
        $data = [];
        $data['success'] = false;
        $data['message'] = trans('SOME_ERROR_DONT_PROCEED');
        echo message('danger', 'Ooops!', $data['message'], '');
        echo json_encode($data);
        return;
    }

    $totalProvided = count($data['table_1']);

    $data['table_1']['totalProvided'] = $totalProvided;
    $data['table_1']['title'] = trans('TREATING_TIMES');
    $data['table_1']['totalInSeconds'] = array_sum(array_column($data['table_1'], 'seconds'));
    $data['table_1']['total'] = secToTime($data['table_1']['totalInSeconds'])['verbose'];






/* Tabela 2 - agrupamento por cliente atendido */
$sql = "SELECT
            u.user_id, u.nome, cl.id as client_id, 
            COALESCE (cl.nickname, 'N/A') as client_name,
            COALESCE (SUM(tts.full_seconds), 0) as seconds,
            COALESCE (CONCAT
                        (
                            SUM(tts.hours),
                            ':',
                            FLOOR(SUM(tts.minutes)),
                            ':',
                            SUM(tts.seconds)
                        ), '00:00:00') as concated_time
        FROM
            tickets_treaters_stages tts,
            usuarios u,
            sistemas a,
            ocorrencias o
            LEFT JOIN clients cl ON cl.id = o.client
        WHERE
            tts.treater_id = u.user_id AND
            tts.ticket = o.numero AND
            o.sistema = a.sis_id AND
            o.data_fechamento IS NOT NULL 
            {$sqlFilterClient}
            {$sqlFilterAreas}
            {$sqlFilterTreater}
            {$sqlDateContext[$data['context']]}
        GROUP BY
            u.user_id, u.nome, cl.id, cl.nickname
        ORDER BY
            seconds DESC
    ";

    try {
        $res = $conn->prepare($sql);
        $res->execute($blockParams);
        if ($res->rowCount()) {
            $data['table_2'] = $res->fetchAll();
        }
    } catch (PDOException $e) {
        logDatabaseError($e, __FILE__);
        $data = [];
        $data['success'] = false;
        $data['message'] = trans('SOME_ERROR_DONT_PROCEED');
        echo message('danger', 'Ooops!', $data['message'], '');
        echo json_encode($data);
        return;
    }

    $data['table_2']['title'] = trans('TREATING_TIMES_X_CLIENT');
    $data['table_2']['totalInSeconds'] = array_sum(array_column($data['table_2'], 'seconds'));
    $data['table_2']['total'] = secToTime($data['table_2']['totalInSeconds'])['verbose'];



/* Tabela 3 - agrupamento por área de atendimento */
$sql = "SELECT
            u.user_id, u.nome, a.sis_id, a.sistema,
            COALESCE (SUM(tts.full_seconds), 0) as seconds,
            COALESCE (CONCAT
                        (
                            SUM(tts.hours),
                            ':',
                            FLOOR(SUM(tts.minutes)),
                            ':',
                            SUM(tts.seconds)
                        ), '00:00:00') as concated_time
        FROM
            tickets_treaters_stages tts,
            usuarios u,
            sistemas a,
            ocorrencias o
            LEFT JOIN clients cl ON cl.id = o.client
        WHERE
            tts.treater_id = u.user_id AND
            tts.ticket = o.numero AND
            o.sistema = a.sis_id AND
            o.data_fechamento IS NOT NULL 
            {$sqlFilterClient}
            {$sqlFilterAreas}
            {$sqlFilterTreater}
            {$sqlDateContext[$data['context']]}
        GROUP BY
            u.user_id, u.nome, a.sis_id, a.sistema
        ORDER BY
            seconds DESC
    ";

    try {
        $res = $conn->prepare($sql);
        $res->execute($blockParams);
        if ($res->rowCount()) {
            $data['table_3'] = $res->fetchAll();
        }
    } catch (PDOException $e) {
        logDatabaseError($e, __FILE__);
        $data = [];
        $data['success'] = false;
        $data['message'] = trans('SOME_ERROR_DONT_PROCEED');
        echo message('danger', 'Ooops!', $data['message'], '');
        echo json_encode($data);
        return;
    }

    $data['table_3']['title'] = trans('TREATING_TIMES_X_SERVICE_AREAS');
    $data['table_3']['totalInSeconds'] = array_sum(array_column($data['table_3'], 'seconds'));
    $data['table_3']['total'] = secToTime($data['table_3']['totalInSeconds'])['verbose'];




/* Tabela 4 - Agora os dados são obtidos de forma automática com base no tempo em que cada chamado
esteve na fila direta de atendimento de cada operador */

$sql = "SELECT
            ts.ticket
        FROM 
            tickets_stages ts,
            status st,
            usuarios u,
            sistemas a,
            ocorrencias o
            LEFT JOIN clients cl ON cl.id = o.client
        WHERE 
            ts.status_id = st.stat_id AND
            ts.treater_id = u.user_id AND
            st.stat_painel = 1 AND
            u.nivel < 3 AND
            o.sistema = a.sis_id AND
            ts.ticket = o.numero AND
            o.data_fechamento IS NOT NULL
            {$sqlFilterClient}
            {$sqlFilterAreas}
            {$sqlFilterTreater}
            {$sqlDateContext[$data['context']]}
        GROUP BY 
            ts.ticket
        ORDER BY
            ticket
        ";

try {
    $res = $conn->prepare($sql);
    $res->execute($blockParams);
    if ($res->rowCount()) {
        $data['tickets'] = $res->fetchAll();
    }
} catch (PDOException $e) {
    logDatabaseError($e, __FILE__);
    $data = [];
    $data['success'] = false;
    $data['message'] = trans('SOME_ERROR_DONT_PROCEED');
    echo message('danger', 'Ooops!', $data['message'], '');
    echo json_encode($data);
    return;
}

$calculatorsCache = [];
$arrayTreaters = [];
$treatersList = []; // Para armazenar operadores sem duplicidade

foreach ($data['tickets'] as $ticket) {

    $ticketId = $ticket['ticket'];
    
        // 1. Otimização do Perfil de Jornada com Cache
    $profileCod = $wtUtils->getProfileCod($_SESSION['s_wt_areas'], $ticketId);
    
    if (!isset($calculatorsCache[$profileCod])) {
        $worktimeProfile = $wtUtils->getWorktimeData($profileCod);
        $calculatorsCache[$profileCod] = new WorkTimeCalculator($worktimeProfile, $holidays);
    }
    // Recupera a calculadora correta para este ticket
    $calculator = $calculatorsCache[$profileCod];

    $ticketTreaters = getTicketTreaters($conn, $ticketId);
    $ticketTreatersStages = [];

    // 2. Filtro e montagem da lista de operadores
    foreach ($ticketTreaters as $treater) {
        $treaterId = $treater['user_id'];

        if (empty($data['treater']) || $data['treater'] == $treaterId) {
            // Guarda no array usando o ID como chave para evitar duplicidade (caso ele atue em vários chamados)
            $treatersList[$treaterId] = $treater;
            
            $ticketTreatersStages[$treaterId] = getStagesFromTicket($conn, $ticketId, ['treater' => $treaterId, 'panel' => '1']);
        }
    }

    // 3. Processamento dos tempos usando a calculadora em cache
    foreach ($ticketTreatersStages as $treaterId => $stages) {
        
        $treaterTicketFilteredSecs = 0;
        $treaterTicketAbsSecs = 0;
        
        foreach ($stages as $row) {
            $date1 = $row['date_start'];
            $date2 = !empty($row['date_stop']) ? $row['date_stop'] : $now;
    
            // Acumula os valores deste ticket para este operador específico
            $treaterTicketFilteredSecs += $calculator->calculateSeconds($date1, $date2);
            $treaterTicketAbsSecs += $wtUtils->absoluteTime($date1, $date2)['inSeconds'];
        }
        
        // Empurra os totais deste chamado para o histórico geral do operador (mantendo o formato de array do script legado)
        $arrayTreaters[$treaterId]['filteredSeconds'][] = $treaterTicketFilteredSecs;
        $arrayTreaters[$treaterId]['absoluteSeconds'][] = $treaterTicketAbsSecs;
    }

    // Reindexa a lista de operadores limpa e injeta no $data final
    $data['treaters'] = array_values($treatersList);

}

$totalAbsoluteSeconds = [];
$totalFilteredSeconds = [];

foreach ($arrayTreaters as $key => $arrayValues) {
    $workers[$key]['user_id'] = $key;
    $workers[$key]['name'] = getUsers($conn, $key)['nome'];

    $workers[$key]['filteredtime'] = secToTime(array_sum($arrayTreaters[$key]['filteredSeconds']))['verbose'];
    $workers[$key]['filteredSeconds'] = array_sum($arrayTreaters[$key]['filteredSeconds']);
    $workers[$key]['absolutetime'] = secToTime(array_sum($arrayTreaters[$key]['absoluteSeconds']))['verbose'];
    $workers[$key]['absoluteSeconds'] = array_sum($arrayTreaters[$key]['absoluteSeconds']);

    $totalAbsoluteSeconds[$key] = array_sum($arrayTreaters[$key]['absoluteSeconds']);
    $totalFilteredSeconds[$key] = array_sum($arrayTreaters[$key]['filteredSeconds']);
}


$data['table_4'] = $workers;
$data['table_4']['totalInDirectQueue'] = count($data['table_4']);
$data['table_4']['title'] = trans('TIME_IN_DIRECT_QUEUE');
$data['table_4']['totalAbsoluteTime'] = secToTime(array_sum($totalAbsoluteSeconds))['verbose'];
$data['table_4']['totalFilteredTime'] = secToTime(array_sum($totalFilteredSeconds))['verbose'];




if ($data['table_1']['totalProvided'] == 0 && $data['table_4']['totalInDirectQueue'] == 0) {
        $data['success'] = false;
        $data['message'] = message('warning', 'Ooops!', trans('NO_RECORDS_FOUND') . $exception,'');
        echo json_encode($data);
        return false;
}


/* Gráfico 1 */
$data[$chart_1_prefix] = $data['table_1'];
$data[$chart_1_prefix . $chart_title_sufix] = trans('DISTRIBUTION_PER_OPERATOR');


/* Gráfico 2 */
$data[$chart_2_prefix] = $data['table_4'];
$data[$chart_2_prefix . $chart_title_sufix] = trans('DISTRIBUTION_PER_DIRECT_QUEUE');

echo json_encode($data);

return true;
