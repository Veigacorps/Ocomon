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
$data['generate_chart'] = 0;

$uareas = explode(',', (string)$_SESSION['s_uareas']);
$terms = "";
$termsNoTreater = "";
$termsTotal = "";
$hora_inicio = ' 00:00:00';
$hora_fim = ' 23:59:59';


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
    1 => " AND o.oco_real_open_date >= ? AND o.oco_real_open_date <= ? 
            AND o.data_fechamento IS NOT NULL 
            AND o.data_fechamento >= ? AND o.data_fechamento <= ? ",
    2 => " AND o.oco_real_open_date >= ? AND o.oco_real_open_date <= ? 
            AND (o.data_fechamento >= ? OR o.data_fechamento IS NULL) ",
    3 => " AND o.oco_real_open_date >= ? AND o.oco_real_open_date <= ? 
            AND o.data_fechamento IS NOT NULL ",
    4 => " AND o.data_fechamento >= ? AND o.data_fechamento <= ? ",
    5 => " AND o.oco_real_open_date >= ? AND o.oco_real_open_date <= ? "
];

$post = $_POST;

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


$data['table_1'] = [];
$data['table_2'] = [];

$data['tickets'] = [];
$data['tickets_2'] = [];


$blockParams = array_merge($clientParams, $areasParams, $treaterParams, $dateContextParams[$data['context']]);

/* Busca na tickets_treaters_stages pelos tempos fornecidos */
$sql = "SELECT
            o.numero,
            COALESCE(cl.nickname, 'N/A') AS cliente,
            a.sistema,
            p.problema,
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
            sistemas a,
            problemas p,
            ((ocorrencias o
            LEFT JOIN
                tickets_treaters_stages tts ON tts.ticket = o.numero
                LEFT JOIN
                    usuarios u ON tts.treater_id = u.user_id)
            LEFT JOIN
                clients cl ON o.client = cl.id)
        WHERE
            o.sistema = a.sis_id AND
            o.problema = p.prob_id AND
            o.data_fechamento IS NOT NULL 
            {$sqlFilterClient}
            {$sqlFilterAreas}
            {$sqlFilterTreater}
            {$sqlDateContext[$data['context']]}
        GROUP BY
            o.numero, cl.nickname, a.sistema, p.problema
        ORDER BY numero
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

    foreach ($data['table_1'] as $row) {
        if (is_array($row) && array_key_exists('numero', $row)) {
            /* Utilizar a chave 'numero' como chave */
            $data['tickets'][$row['numero']] = $row;
        }
    }


    /* Busca geral - não pode filtrar pelo treater pois essa verificação é feita no loop da fila direta */
    $sql = "SELECT
                o.numero,
                COALESCE(cl.nickname, 'N/A') AS cliente,
                a.sistema,
                p.problema,
                o.operador
            FROM
                sistemas a,
                problemas p,
                usuarios u,
                (ocorrencias o
                    LEFT JOIN
                        clients cl ON o.client = cl.id)
            WHERE
                o.sistema = a.sis_id AND
                o.problema = p.prob_id AND
                o.operador = u.user_id AND
                o.data_fechamento IS NOT NULL 
                {$sqlFilterClient}
                {$sqlFilterAreas}
                {$sqlDateContext[$data['context']]}
            GROUP BY
                o.numero, cl.nickname, a.sistema, p.problema, o.operador
            ORDER BY numero";

    $blockParams = array_merge($clientParams, $areasParams, $dateContextParams[$data['context']]);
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

    foreach ($data['table_2'] as $row) {
        if (is_array($row) && array_key_exists('numero', $row)) {
            /* Utilizar a chave 'numero' como chave */
            $data['tickets_2'][$row['numero']] = $row;
        }
    }

    $data['tickets'] = mergeArrays($data['tickets'], $data['tickets_2']);

    foreach ($data['tickets'] as $key => $ticketInfo) {
        if (!array_key_exists('concated_time', $ticketInfo)) {
            $data['tickets'][$key]['concated_time'] = '00:00:00';
        }
    }


    if (count($data['tickets']) == 0) {
        $data['success'] = false;
        $data['message'] = message('warning', 'Ooops!', trans('NO_RECORDS_FOUND') . $exception,'');
        echo json_encode($data);
        return false;
    }


    if (!empty($data['tickets'])) {
    
        // Array para reaproveitar as calculadoras e evitar recriar objetos iguais
        $calculatorsCache = [];
        
        foreach ($data['tickets'] as $key => $ticketInfo) {

            // Descobre o código do perfil de jornada deste ticket
            $profileCod = $wtUtils->getProfileCod($_SESSION['s_wt_areas'], $key);

            // OTIMIZAÇÃO: Só busca do banco e instancia a calculadora se for um perfil novo
            if (!isset($calculatorsCache[$profileCod])) {
                $worktimeProfile = $wtUtils->getWorktimeData($profileCod);
                $calculatorsCache[$profileCod] = new WorkTimeCalculator($worktimeProfile, $holidays);
            }
            
            // Pega a calculadora correta para este ticket diretamente do cache
            $calculator = $calculatorsCache[$profileCod];

            // Busca as etapas do ticket
            $stages = getStagesFromTicket($conn, $key, ['panel' => '1']);

            // Variáveis acumuladoras (substituem o armazenamento interno da classe antiga)
            $ticketAbsSecs = 0;
            $ticketFilteredSecs = 0;

            foreach ($stages as $stageInfo) {
                // Verifica se não há filtro de operador ou se a etapa pertence ao operador filtrado
                if (empty($data['treater']) || $data['treater'] == $stageInfo['user_id']) {
                    
                    $date1 = $stageInfo['date_start'];
                    $date2 = !empty($stageInfo['date_stop']) ? $stageInfo['date_stop'] : $now;

                    // Acumula os segundos úteis da etapa
                    $ticketFilteredSecs += $calculator->calculateSeconds($date1, $date2);
                    
                    // Acumula os segundos absolutos usando a sua nova classe utilitária
                    $ticketAbsSecs += $wtUtils->absoluteTime($date1, $date2)['inSeconds'];
                }
                // Não é mais necessário um "else" para iniciar um timer falso. Se não bater o if, soma zero automaticamente.
            }

            // Atualiza os dados do ticket com as totalizações absolutas em segundos
            $ticketInfo['abs_secs_in_direct_queue'] = $ticketAbsSecs;
            $ticketInfo['filtered_secs_in_direct_queue'] = $ticketFilteredSecs;

            // Mantida a função secToTime do PHP caso esse relatório ainda dependa das strings no backend.
            // Se a interface já estiver 100% migrada para formatar via JavaScript, essas linhas podem ser removidas.
            $ticketInfo['abs_time_in_direct_queue'] = secToTime($ticketAbsSecs)['verbose'];
            $ticketInfo['filtered_time_in_direct_queue'] = secToTime($ticketFilteredSecs)['verbose'];

            /* Só mostrar os que tiverem tempo acumulado ou tempo concatenado válido */
            if ($ticketInfo['abs_secs_in_direct_queue'] > 0 || $ticketInfo['concated_time'] != '00:00:00') {
                $data['tickets'][$key] = $ticketInfo;
            } else {
                unset($data['tickets'][$key]);
            }
        }

        // Configuração dos rodapés/totais do relatório
        $data['tickets']['title'] = trans('REPORT_TICKETS_TREATING_TIMES');
        
        // Total de Segundos de Atendimento (Assuming 'seconds' is set elsewhere in your ticket array)
        $totalProvidedInSeconds = array_sum(array_column($data['tickets'], 'seconds'));
        $data['tickets']['totalProvidedInSeconds'] = $totalProvidedInSeconds;
        $data['tickets']['totalProvidedInTime'] = secToTime($totalProvidedInSeconds)['verbose'];

        // Total Útil da Fila Direta
        $totalInQueueFilteredInSeconds = array_sum(array_column($data['tickets'], 'filtered_secs_in_direct_queue'));
        $data['tickets']['totalInQueueFilteredInSeconds'] = $totalInQueueFilteredInSeconds;
        $data['tickets']['totalInQueueFilteredInTime'] = secToTime($totalInQueueFilteredInSeconds)['verbose'];

        // Total Absoluto da Fila Direta
        $totalInQueueAbsoluteInSeconds = array_sum(array_column($data['tickets'], 'abs_secs_in_direct_queue'));
        $data['tickets']['totalInQueueAbsoluteInSeconds'] = $totalInQueueAbsoluteInSeconds;
        $data['tickets']['totalInQueueAbsoluteInTime'] = secToTime($totalInQueueAbsoluteInSeconds)['verbose'];
    }

echo json_encode($data);

return true;
