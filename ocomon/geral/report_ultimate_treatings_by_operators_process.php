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
use includes\classes\AuthNew;
$auth = new AuthNew($_SESSION['s_logado'], $_SESSION['s_nivel'], 2, null, 'OR', 1);


require_once __DIR__ . "/" . "../../includes/classes/ConnectPDO.php";

use includes\classes\ConnectPDO;

$conn = ConnectPDO::getInstance();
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
$chart_consolidated_prefix = 'chart_06';


/* Período */
$arrayCaption['range'] = trans('RANGE_FROM_TO') . ':&nbsp;<b>' . $data['startDate'] . ' - ' . $data['endDate'] . '</b>';

/* Contexto */
$arrayCaption['context'] = trans('CONTEXT') . ':&nbsp;<b>' . $labelsByContexts[$data['context']] . '</b>';

/* Montagem do texto dos critérios */
$caption = implode(' | ', $arrayCaption);
$data['criteria'] = $caption;
/* Final da montagem dos critérios */



/* Operadores que estão definidos diretamente nas ocorrências */
$data['table_1'] = [];
/* Operadores definidos como responsáveis em tickets_x_workers */
$data['table_2'] = [];
/* Operadores definidos como auxiliares em tickets_x_workers */
$data['table_3'] = [];
/* Operadores adicionados manualmente no ato do encerramento em tickets_treaters_stages */
$data['table_4'] = [];
/* Operadores que tiveram chamados em sua fila direta em tickets_stages */
$data['table_5'] = [];

/* Tabela auxiliar que concatena as tabelas 1, 2, 3, 4 e 5 */
$data['all_tables_merged'] = [];

/* Tabela final processada com a contabilização final - Remove os casos onde 
operadores que estão definidos diretamente nas ocorrências também aparecem nas outras tabelas */
$data['table_consolidated'] = [];

$workers = [];

$blockParams = array_merge($clientParams, $areasParams, $dateContextParams[$data['context']]);

/* Total de chamados do período para qualquer operador */
$sql = "SELECT
            count(o.numero) AS amount
        FROM
            ocorrencias o,
            usuarios u,
            `status` st,
            sistemas s
        WHERE
            o.operador = u.user_id
            AND u.nivel <> 3
            AND o.status = st.stat_id
            AND st.stat_ignored <> 1
            AND o.sistema = s.sis_id
            {$sqlFilterClient}
            {$sqlFilterAreas}
            {$sqlDateContext[$data['context']]}
    ";

    try {
        $res = $conn->prepare($sql);
        $res->execute($blockParams);
        if ($res->rowCount()) {
            $data['total'] = $res->fetch()['amount'];
        }
    } catch (PDOException $e) {
        logDatabaseError($e, __METHOD__);
        $data = [];
        $data['success'] = false;
        $data['message'] = trans('SOME_ERROR_DONT_PROCEED');
        echo message('danger', 'Ooops!', $data['message'], '');
        echo json_encode($data);
        return;
    }

    $msg_completed_tickets = trans('MSG_AMOUNT_OF_COMPLETED_TICKETS') . ':&nbsp;<strong>' . $data['total'] . '</strong>';
    $data['total_msg'] = $msg_completed_tickets;


/* Consulta nas ocorrências com base no campo `operador` */
$blockParams = array_merge($clientParams, $areasParams, $treaterParams, $dateContextParams[$data['context']]);
$sql = "SELECT
            u.nome AS operator,
            count(o.numero) AS amount
        FROM
            ocorrencias o,
            usuarios u,
            `status` st,
            sistemas s
        WHERE
            o.operador = u.user_id
            AND u.nivel <> 3
            AND o.status = st.stat_id
            AND st.stat_ignored <> 1
            AND o.sistema = s.sis_id
            {$sqlFilterClient}
            {$sqlFilterAreas}
            {$sqlFilterTreater}
            {$sqlDateContext[$data['context']]}
        GROUP BY
            u.nome
        ORDER BY
            amount DESC
    ";

    try {
        $res = $conn->prepare($sql);
        $res->execute($blockParams);
        if ($res->rowCount()) {
            $data['table_1'] = $res->fetchAll();
        }
    } catch (PDOException $e) {
        logDatabaseError($e, __METHOD__);
        $data = [];
        $data['success'] = false;
        $data['message'] = trans('SOME_ERROR_DONT_PROCEED');
        echo message('danger', 'Ooops!', $data['message'], '');
        echo json_encode($data);
        return;
    }

    $records = count($data['table_1']);

    $data['all_tables_merged'] = $data['table_1'];

    $data['table_1']['records'] = $records;
    $data['table_1']['title'] = trans('TITLE_REPORT_TREATERS_FIELD_OPERATOR');
    $data['table_1']['sum'] = array_sum(array_column($data['table_1'], 'amount'));
    $data['table_1']['msg_context'] = message('info', '', trans('MSG_REPORT_TREATERS_FIELD_OPERATOR'),'', '', true);
    $data['table_1']['msg_no_results'] = message('info', '', trans('NOT_FOUND_TREATERS_FIELD_OPERATOR'), '', '', true);



/** 
 * Todas as consultas seguintes terão duas versões:
 * 1. para exibição individual no relatório
 * 2. para agrupamento (merge com a tabela 1), excluindo-se os casos em que cada operador 
 * já estiver marcado como `operador` nas ocorrências
 * 
*/
/* Tabela 2 para MERGE - consulta na tickets_x_workers - operadores principais */
$sql = "SELECT 
            u.nome AS operator,
            count(o.numero) AS amount
        FROM 
            usuarios as u, 
            sistemas as s,
            `status` st, 
            ocorrencias as o, 
            tickets_extended te, 
            ticket_x_workers txw
        WHERE 
            -- excluir todos os casos em que o operador já estiver marcado no chamado --
            o.operador <> u.user_id AND
            --
            
            txw.user_id = u.user_id AND
            txw.ticket = te.ticket AND
            txw.main_worker = 1 AND
            o.status = st.stat_id AND 
            o.numero = te.ticket AND
            st.stat_ignored <> 1 AND 
            o.sistema = s.sis_id
            {$sqlFilterClient}
            {$sqlFilterAreas}
            {$sqlFilterTreater}
            {$sqlDateContext[$data['context']]}
        GROUP BY
            u.nome
        ORDER BY
            amount DESC
            ";
    try {
        $res = $conn->prepare($sql);
        $res->execute($blockParams);
        if ($res->rowCount()) {
            $data['table_2'] = $res->fetchAll();
        }
    } catch (PDOException $e) {
        logDatabaseError($e, __METHOD__);
        $data = [];
        $data['success'] = false;
        $data['message'] = trans('SOME_ERROR_DONT_PROCEED');
        echo message('danger', 'Ooops!', $data['message'], '');
        echo json_encode($data);
        return;
    }

    $data['all_tables_merged'] = array_merge($data['all_tables_merged'], $data['table_2']);


/* Tabela 2 para EXIBIÇÃO - consulta na tickets_x_workers - operadores principais */
$sql = "SELECT 
            u.nome AS operator,
            count(o.numero) AS amount
        FROM 
            usuarios as u, 
            sistemas as s,
            `status` st, 
            ocorrencias as o, 
            tickets_extended te, 
            ticket_x_workers txw
        WHERE 
            txw.user_id = u.user_id AND
            txw.ticket = te.ticket AND
            txw.main_worker = 1 AND
            o.status = st.stat_id AND 
            o.numero = te.ticket AND
            st.stat_ignored <> 1 AND 
            o.sistema = s.sis_id
            {$sqlFilterClient}
            {$sqlFilterAreas}
            {$sqlFilterTreater}
            {$sqlDateContext[$data['context']]}
        GROUP BY
            u.nome
        ORDER BY
            amount DESC
            ";
    try {
        $res = $conn->prepare($sql);
        $res->execute($blockParams);
        if ($res->rowCount()) {
            $data['table_2'] = $res->fetchAll();
        }
    } catch (PDOException $e) {
        logDatabaseError($e, __METHOD__);
        $data = [];
        $data['success'] = false;
        $data['message'] = trans('SOME_ERROR_DONT_PROCEED');
        echo message('danger', 'Ooops!', $data['message'], '');
        echo json_encode($data);
        return;
    }

    $records = count($data['table_2']);
    $data['table_2']['records'] = $records;
    $data['table_2']['title'] = trans("TITLE_REPORT_TREATERS_FIELD_MAIN_WORKER");
    $data['table_2']['sum'] = array_sum(array_column($data['table_2'], 'amount'));
    $data['table_2']['msg_context'] = message('info', '', trans("MSG_REPORT_TREATERS_FIELD_MAIN_WORKER"),'', '', true);
    $data['table_2']['msg_no_results'] = message('info', '', trans("NOT_FOUND_TREATERS_FIELD_MAIN_WORKER"), '', '', true);



/* Tabela 3 para MERGE - consulta na tickets_x_workers - operadores auxiliares*/
$sql = "SELECT 
            u.nome AS operator,
            count(o.numero) AS amount
        FROM 
            usuarios as u, 
            sistemas as s,
            `status` st, 
            ocorrencias as o, 
            tickets_extended te, 
            ticket_x_workers txw
        WHERE 
            -- excluir todos os casos em que o operador já estiver marcado no chamado --
            o.operador <> u.user_id AND
            --
            
            txw.user_id = u.user_id AND
            txw.ticket = te.ticket AND
            txw.main_worker = 0 AND
            o.status = st.stat_id AND 
            o.numero = te.ticket AND
            st.stat_ignored <> 1 AND 
            o.sistema = s.sis_id
            {$sqlFilterClient}
            {$sqlFilterAreas}
            {$sqlFilterTreater}
            {$sqlDateContext[$data['context']]}
        GROUP BY
            u.nome
        ORDER BY
            amount DESC
            ";
    try {
        $res = $conn->prepare($sql);
        $res->execute($blockParams);
        if ($res->rowCount()) {
            $data['table_3'] = $res->fetchAll();
        }
    } catch (PDOException $e) {
        logDatabaseError($e, __METHOD__);
        $data = [];
        $data['success'] = false;
        $data['message'] = trans('SOME_ERROR_DONT_PROCEED');
        echo message('danger', 'Ooops!', $data['message'], '');
        echo json_encode($data);
        return;
    }

    $data['all_tables_merged'] = array_merge($data['all_tables_merged'], $data['table_3']);



/* Tabela 3 para EXIBIÇÃO - consulta na tickets_x_workers - operadores auxiliares*/
$sql = "SELECT 
            u.nome AS operator,
            count(o.numero) AS amount
        FROM 
            usuarios as u, 
            sistemas as s,
            `status` st, 
            ocorrencias as o, 
            tickets_extended te, 
            ticket_x_workers txw
        WHERE 
            txw.user_id = u.user_id AND
            txw.ticket = te.ticket AND
            txw.main_worker = 0 AND
            o.status = st.stat_id AND 
            o.numero = te.ticket AND
            st.stat_ignored <> 1 AND 
            o.sistema = s.sis_id
            {$sqlFilterClient}
            {$sqlFilterAreas}
            {$sqlFilterTreater}
            {$sqlDateContext[$data['context']]}
        GROUP BY
            u.nome
        ORDER BY
            amount DESC
            ";
    try {
        $res = $conn->prepare($sql);
        $res->execute($blockParams);
        if ($res->rowCount()) {
            $data['table_3'] = $res->fetchAll();
        }
    } catch (PDOException $e) {
        logDatabaseError($e, __METHOD__);
        $data = [];
        $data['success'] = false;
        $data['message'] = trans('SOME_ERROR_DONT_PROCEED');
        echo message('danger', 'Ooops!', $data['message'], '');
        echo json_encode($data);
        return;
    }

    $records = count($data['table_3']);
    $data['table_3']['records'] = $records;
    $data['table_3']['title'] = trans('TITLE_REPORT_TREATERS_FIELD_AUX_WORKER');
    $data['table_3']['sum'] = array_sum(array_column($data['table_3'], 'amount'));
    $data['table_3']['msg_context'] = message('info', '', trans('MSG_REPORT_TREATERS_FIELD_AUX_WORKER'),'', '', true);
    $data['table_3']['msg_no_results'] = message('info', '', trans('NOT_FOUND_TREATERS_FIELD_AUX_WORKER'), '', '', true);



/* Tabela 4 para MERGE - Chamados em que o operador foi adicionado como participante no ato da conclusão do atendimento */
$sql = "SELECT 
            u.nome as operator,
            COUNT(DISTINCT tts.ticket) AS amount
        FROM
            tickets_treaters_stages tts,
            ocorrencias o,
            usuarios u,
            sistemas s,
            `status` st
        WHERE
            -- excluir todos os casos em que o operador já estiver marcado no chamado --
            o.operador <> u.user_id AND
            --
            
            tts.ticket = o.numero AND
            tts.treater_id = u.user_id AND
            o.sistema = s.sis_id AND
            o.status = st.stat_id AND
            st.stat_ignored <> 1 
            {$sqlFilterClient}
            {$sqlFilterAreas}
            {$sqlFilterTreater}
            {$sqlDateContext[$data['context']]}
        GROUP BY
            u.nome
        ORDER BY
            amount DESC
    ";

    try {
        $res = $conn->prepare($sql);
        $res->execute($blockParams);
        if ($res->rowCount()) {
            $data['table_4'] = $res->fetchAll();
        }
    } catch (PDOException $e) {
        logDatabaseError($e, __METHOD__);
        $data = [];
        $data['success'] = false;
        $data['message'] = trans('SOME_ERROR_DONT_PROCEED');
        echo message('danger', 'Ooops!', $data['message'], '');
        echo json_encode($data);
        return;
    }

    $data['all_tables_merged'] = array_merge($data['all_tables_merged'], $data['table_4']);


/* Tabela 4 para EXIBIÇÃO - Chamados em que o operador foi adicionado como participante no ato da conclusão do atendimento */
$sql = "SELECT 
            u.nome as operator,
            COUNT(DISTINCT tts.ticket) AS amount
        FROM
            tickets_treaters_stages tts,
            ocorrencias o,
            usuarios u,
            sistemas s,
            `status` st
        WHERE
            tts.ticket = o.numero AND
            tts.treater_id = u.user_id AND
            o.sistema = s.sis_id AND
            o.status = st.stat_id AND
            st.stat_ignored <> 1 
            {$sqlFilterClient}
            {$sqlFilterAreas}
            {$sqlFilterTreater}
            {$sqlDateContext[$data['context']]}
        GROUP BY
            u.nome
        ORDER BY
            amount DESC
    ";

    try {
        $res = $conn->prepare($sql);
        $res->execute($blockParams);
        if ($res->rowCount()) {
            $data['table_4'] = $res->fetchAll();
        }
    } catch (PDOException $e) {
        logDatabaseError($e, __METHOD__);
        $data = [];
        $data['success'] = false;
        $data['message'] = trans('SOME_ERROR_DONT_PROCEED');
        echo message('danger', 'Ooops!', $data['message'], '');
        echo json_encode($data);
        return;
    }

    $records = count($data['table_4']);
    $data['table_4']['records'] = $records;
    $data['table_4']['title'] = trans('TITLE_REPORT_TREATERS_FIELD_PARTICIPANT');
    $data['table_4']['sum'] = array_sum(array_column($data['table_4'], 'amount'));
    $data['table_4']['msg_context'] = message('info', '', trans('MSG_REPORT_TREATERS_FIELD_PARTICIPANT'),'', '', true);
    $data['table_4']['msg_no_results'] = message('info', '', trans('NOT_FOUND_TREATERS_FIELD_PARTICIPANT'), '', '', true);



/* Tabela 5 para MERGE - Quantidade de chamados que estiveram ao menos uma vez em fila direta do operador */
$sql = "SELECT
            u.nome AS operator,
            COUNT(DISTINCT ts.ticket) AS amount
        FROM 
            tickets_stages ts,
            status st,
            usuarios u,
            ocorrencias o,
            sistemas a,
            clients cl
        WHERE 
            -- excluir todos os casos em que o operador já estiver marcado no chamado --
            o.operador <> u.user_id AND
            --
            
            ts.status_id = st.stat_id AND
            ts.treater_id = u.user_id AND
            st.stat_painel = 1 AND
            u.nivel < 3 AND
            o.sistema = a.sis_id AND
            o.client = cl.id AND
            ts.ticket = o.numero AND
            o.data_fechamento IS NOT NULL
            {$sqlFilterClient}
            {$sqlFilterAreas}
            {$sqlFilterTreater}
            {$sqlDateContext[$data['context']]}
        GROUP BY
            u.nome
        ORDER BY
            amount DESC
        ";

try {
    $res = $conn->prepare($sql);
    $res->execute($blockParams);
    if ($res->rowCount()) {
        $data['table_5'] = $res->fetchAll();
    }
} catch (PDOException $e) {
    logDatabaseError($e, __METHOD__);
    $data = [];
    $data['success'] = false;
    $data['message'] = trans('SOME_ERROR_DONT_PROCEED');
    echo message('danger', 'Ooops!', $data['message'], '');
    echo json_encode($data);
    return;
}

$data['all_tables_merged'] = array_merge($data['all_tables_merged'], $data['table_5']);



/* Tabela 5 para EXIBIÇÃO - Quantidade de chamados que estiveram ao menos uma vez em fila direta do operador */
$sql = "SELECT
            u.nome AS operator,
            COUNT(DISTINCT ts.ticket) AS amount
        FROM 
            tickets_stages ts,
            status st,
            usuarios u,
            ocorrencias o,
            sistemas a,
            clients cl
        WHERE 
            ts.status_id = st.stat_id AND
            ts.treater_id = u.user_id AND
            st.stat_painel = 1 AND
            u.nivel < 3 AND
            o.sistema = a.sis_id AND
            o.client = cl.id AND
            ts.ticket = o.numero AND
            o.data_fechamento IS NOT NULL
            {$sqlFilterClient}
            {$sqlFilterAreas}
            {$sqlFilterTreater}
            {$sqlDateContext[$data['context']]}
        GROUP BY
            u.nome
        ORDER BY
            amount DESC
        ";

try {
    $res = $conn->prepare($sql);
    $res->execute($blockParams);
    if ($res->rowCount()) {
        $data['table_5'] = $res->fetchAll();
    }
} catch (PDOException $e) {
    logDatabaseError($e, __METHOD__);
    $data = [];
    $data['success'] = false;
    $data['message'] = trans('SOME_ERROR_DONT_PROCEED');
    echo message('danger', 'Ooops!', $data['message'], '');
    echo json_encode($data);
    return;
}

$records = count($data['table_5']);
$data['table_5']['records'] = $records;
$data['table_5']['title'] = trans('TITLE_REPORT_TREATERS_DIRECT_QUEUE');
$data['table_5']['sum'] = array_sum(array_column($data['table_5'], 'amount'));
$data['table_5']['msg_context'] = message('info', '', trans('MSG_REPORT_TREATERS_DIRECT_QUEUE'),'', '', true);
$data['table_5']['msg_no_results'] = message('info', '', trans('NOT_FOUND_TREATERS_DIRECT_QUEUE'), '', '', true);



$data['table_consolidated'] = array_group_sum($data['all_tables_merged'], 'operator', 'amount');
$data['table_consolidated'] = arraySortByColumn($data['table_consolidated'], 'amount', SORT_DESC, SORT_NUMERIC);

$records = count($data['table_consolidated']);
$data['table_consolidated']['records'] = $records;
$data['table_consolidated']['title'] = trans('TITLE_REPORT_TREATERS_CONSOLIDATED');
$data['table_consolidated']['sum'] = array_sum(array_column($data['table_consolidated'], 'amount'));
$data['table_consolidated']['msg_context'] = message('info', '', trans('MSG_REPORT_TREATERS_CONSOLIDATED'),'', '', true);
$data['table_consolidated']['msg_no_results'] = message('info', '', trans('NOT_FOUND_TREATERS_CONSOLIDATED'), '', '', true);


if (empty($data['all_tables_merged'])) {
        $data['success'] = false;
        $data['message'] = message('warning', 'Ooops!', trans('NO_RECORDS_FOUND') . $exception,'');
        echo json_encode($data);
        return false;
}

// echo json_encode($data);
// return true;


/* Gráfico 1 */
$data[$chart_1_prefix] = $data['table_1'];
$data[$chart_1_prefix . $chart_title_sufix] = $data[$chart_1_prefix]['title'];

/* Gráfico 2 */
$data[$chart_2_prefix] = $data['table_2'];
$data[$chart_2_prefix . $chart_title_sufix] = $data[$chart_2_prefix]['title'];

/* Gráfico 3 */
$data[$chart_3_prefix] = $data['table_3'];
$data[$chart_3_prefix . $chart_title_sufix] = $data[$chart_3_prefix]['title'];

/* Gráfico 4 */
$data[$chart_4_prefix] = $data['table_4'];
$data[$chart_4_prefix . $chart_title_sufix] = $data[$chart_4_prefix]['title'];

/* Gráfico 5 */
$data[$chart_5_prefix] = $data['table_5'];
$data[$chart_5_prefix . $chart_title_sufix] = $data[$chart_5_prefix]['title'];

/* Gráfico Consolidado */
$data[$chart_consolidated_prefix] = $data['table_consolidated'];
$data[$chart_consolidated_prefix . $chart_title_sufix] = $data[$chart_consolidated_prefix]['title'];


echo json_encode($data);

return true;
