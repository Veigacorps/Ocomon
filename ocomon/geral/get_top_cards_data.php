<?php require_once  __DIR__ . "/" . "../../includes/safe_session.php";
/*                        Copyright 2026 Flávio Ribeiro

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

use includes\classes\ConnectPDO;
$conn = ConnectPDO::getInstance();

set_time_limit(300);

$isAdmin = $_SESSION['s_nivel'] == 1;


$dataPosted = [];
$post = [];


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
$placeholderFilteredClientsValues = [];
$placeholdersFilteredClients = "";

/* Controle para limitar os resultados com base nos clientes selecionados */
$qry_filter_clients = "";
if (!empty($dataPosted['client'])) {

    $placeholderFilteredClientsValues = $dataPosted['client'];

    $filteredClientsString = implode(',', $placeholderFilteredClientsValues);
    $placeholdersFilteredClients = createPlaceholders($placeholderFilteredClientsValues);
}

if (!empty($filteredClientsString)) {
    $qry_filter_clients = " AND o.client IN ({$placeholdersFilteredClients}) ";
}


/* Filtro de seleção de áreas - formulário no painel de controle */
$filteredAreasString = "";
$placeHoldersAreasValues = [];
$placeholdersAreas = "";
/* Controle para limitar os resultados das consultas às áreas do usuário logado quando a opção estiver habilitada */
$qry_filter_areas = "";
// $placeholdersFilteredAreas = "";
if (!empty($dataPosted['area'])) {
    $placeHoldersAreasValues = $dataPosted['area'];

    $filteredAreasString = implode(',', $placeHoldersAreasValues);
    $placeholdersAreas = implode(',', array_fill(0, count($placeHoldersAreasValues), '?'));
}

$aliasAreasFilter = ($dataPosted['requester_areas'] ? "ua.AREA" : "o.sistema");

$uareas = $_SESSION['s_uareas'] . ",-1";
$allowedAreas = array_map('intval', explode(',', $uareas));
$placeholderAllowedAreas = createPlaceholders($allowedAreas);

$postedAreas = $dataPosted['area'];

$areasValues = [];

if (empty($filteredAreasString)) {
    if ($isAdmin) {
        $qry_filter_areas = "";
    } else {
        $areasValues = $allowedAreas;
        $qry_filter_areas = " AND (" . $aliasAreasFilter . " IN ({$placeholderAllowedAreas}))";
    }
} else {
    if ($isAdmin) {
        $placeholdersAreas = createPlaceholders($postedAreas);
        $areasValues = $postedAreas;
        $qry_filter_areas = " AND " . $aliasAreasFilter . " IN ({$placeholdersAreas})";
    } else {
        /* Se não for admin, garantir que apenas as areas do usuário logado sejam usadas */
        $filteredAreasString = implode(',', array_intersect($allowedAreas, $postedAreas));
        $areasValidValues = array_intersect($allowedAreas, $postedAreas);
        $placeholdersValidAreas = createPlaceholders($areasValidValues);

        $areasValues = $areasValidValues;
        $qry_filter_areas = " AND " . $aliasAreasFilter . " IN ({$placeholdersValidAreas})";
    }
}


$fullParams = array_merge($placeholderFilteredClientsValues, $areasValues);

$hoje = date('Y-m-d 00:00:00');
$mes = date('Y-m-01 00:00:00');

$config = getConfig($conn);
$percLimit = $config['conf_sla_tolerance']; 

$totalEmAberto = 0;

/* Total de chamados em aberto no sistema */
$sqlTotalEmAberto = "SELECT count(*) AS total FROM 
                        ocorrencias o, `status`, usuarios ua 
                    WHERE 
                        status.not_done = 1 AND 
                        o.status = status.stat_id AND 
                        o.oco_scheduled = 0 AND
                        o.aberto_por = ua.user_id 
                        {$qry_filter_clients}
                        {$qry_filter_areas} ";


try {
    $res = $conn->prepare($sqlTotalEmAberto);
    $res->execute($fullParams);
}
catch (\Exception $e) {
    // pdoDebug(DEBUG_MODE, $e, $sqlTotalEmAberto);
    logDatabaseError($e, __FILE__);
    return false;
}
$totalEmAberto = $res->fetch()['total'];
/* final do total em aberto */





/* Abertos na data corrente */
$sqlOpenToday = "SELECT count(*) AS total FROM 
                    ocorrencias o, usuarios ua, `status` s
                WHERE 
                    o.aberto_por = ua.user_id AND 
                    o.status = s.stat_id AND 
                    s.stat_ignored <> 1 AND   
                    o.oco_real_open_date >= '{$hoje}' 
                    {$qry_filter_clients}
                    {$qry_filter_areas} ";
try {
    $resultOpenToday = $conn->prepare($sqlOpenToday);
    $resultOpenToday->execute($fullParams);
} catch (\Exception $e) {
    // pdoDebug(DEBUG_MODE, $e, $sqlOpenToday);
    logDatabaseError($e, __FILE__);
    return false;
}
$abertosHoje = $resultOpenToday->fetch()['total'];


/* Abertos no mês corrente */
$sqlOpenMonth = "SELECT count(*) AS total FROM 
                    ocorrencias o, usuarios ua, `status` s
                WHERE 
                    o.aberto_por = ua.user_id AND 
                    o.status = s.stat_id AND 
                    s.stat_ignored <> 1 AND 
                    o.oco_real_open_date >= '{$mes}' 
                    {$qry_filter_clients}
                    {$qry_filter_areas}";
try {
    $resultOpenMonth = $conn->prepare($sqlOpenMonth);
    $resultOpenMonth->execute($fullParams);
} catch (\Exception $e) {
    // pdoDebug(DEBUG_MODE, $e, $sqlOpenMonth);
    logDatabaseError($e, __FILE__);
    return false;
}
$abertosMes = $resultOpenMonth->fetch()['total'];

/* Fechados na data corrente */
$sqlCloseToday = "SELECT count(*) AS total 
                    FROM ocorrencias o, usuarios ua, `status` s
                    WHERE 
                        o.aberto_por = ua.user_id AND 
                        o.status = s.stat_id AND
                        s.stat_ignored <> 1 AND
                        o.data_fechamento >= '". $hoje ."' 
                        {$qry_filter_clients}
                        {$qry_filter_areas}";
try {
    $resultCloseToday = $conn->prepare($sqlCloseToday);
    $resultCloseToday->execute($fullParams);
} catch (\Exception $e) {
    // pdoDebug(DEBUG_MODE, $e, $sqlCloseToday);
    logDatabaseError($e, __FILE__);
    return false;
}
$fechadosHoje = $resultCloseToday->fetch()['total'];

/* Fechados no mês corrente */
$sqlCloseMonth = "SELECT count(*) AS total 
                    FROM ocorrencias o, usuarios ua, `status` s
                    WHERE 
                        o.aberto_por = ua.user_id AND  
                        o.status = s.stat_id AND
                        s.stat_ignored <> 1 AND
                        o.data_fechamento >= '". $mes ."' 
                        {$qry_filter_clients}
                        {$qry_filter_areas}";
try {
    $resultCloseMonth = $conn->prepare($sqlCloseMonth);
    $resultCloseMonth->execute($fullParams);
} catch (\Exception $e) {
    // pdoDebug(DEBUG_MODE, $e, $sqlCloseMonth);
    logDatabaseError($e, __FILE__);
    return false;
}
$fechadosMes = $resultCloseMonth->fetch()['total'];


/* Modificar para pegar todas as ocorrências em status vinculados aos operadores - painel superior */
$sqlEmProgresso = "SELECT count(*) AS total 
                    FROM 
                        ocorrencias o, status s, usuarios ua 
                    WHERE 
                        s.in_progress = 1 AND
                        o.status = s.stat_id AND
                        o.oco_scheduled = 0 AND
                        o.aberto_por = ua.user_id 
                        {$qry_filter_clients}
                        {$qry_filter_areas}";
try {
    $resultEmProgresso = $conn->prepare($sqlEmProgresso);
    $resultEmProgresso->execute($fullParams);
} catch (\Exception $e) {
    // pdoDebug(DEBUG_MODE, $e, $sqlEmProgresso);
    logDatabaseError($e, __FILE__);
    return false;
}
$emProgresso = $resultEmProgresso->fetch()['total'];

$percEmProgresso = 0;
if ($totalEmAberto) {
    $percEmProgresso = round($emProgresso * 100 / $totalEmAberto, 2);
}


/* Chamados sem resposta */
$sqlSemResposta = "SELECT count(*) AS total 
                    FROM ocorrencias o, usuarios ua, `status` s
                    WHERE 
                        o.aberto_por = ua.user_id AND 
                        o.status = s.stat_id AND
                        s.not_done = 1 AND
                        o.data_atendimento IS NULL 
                        {$qry_filter_clients}
                        {$qry_filter_areas}";
try {
    $resultSemResposta = $conn->prepare($sqlSemResposta);
    $resultSemResposta->execute($fullParams);
} catch (\Exception $e) {
    // pdoDebug(DEBUG_MODE, $e, $sqlSemResposta);
    logDatabaseError($e, __FILE__);
    return false;
}
$semResposta = $resultSemResposta->fetch()['total'];
$percSemResposta = 0;
if ($totalEmAberto) {
    $percSemResposta = round($semResposta * 100 / $totalEmAberto, 2);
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

/* final das variáveis sobre os chamados em aberto no sistema */


$data = array();

/* info dos chamados em aberto */
$data['abertosHoje'] = $abertosHoje;
// $data['abertosHojeFilter']["data_abertura_from"] = date('Y-m-d');
$data['abertosHojeFilter']["data_abertura_from"] = date('d/m/Y');
$data['abertosHojeFilter']["app_from"] = $dataPosted['app_from'];
$data['abertosHojeFilter']["is_requester_area"] = $dataPosted['requester_areas'];
$data['abertosHojeFilter']["areas_filter"] = $filteredAreasString;
$data['abertosHojeFilter']["clients_filter"] = $filteredClientsString;
$data['abertosHojeFilter']["render_custom_fields"] = $dataPosted['render_custom_fields'];

$data['fechadosHoje'] = $fechadosHoje;
// $data['fechadosHojeFilter']["data_fechamento_from"] = date('Y-m-d');
$data['fechadosHojeFilter']["data_fechamento_from"] = date('d/m/Y');
$data['fechadosHojeFilter']["app_from"] = $dataPosted['app_from'];
$data['fechadosHojeFilter']["is_requester_area"] = $dataPosted['requester_areas'];
$data['fechadosHojeFilter']["areas_filter"] = $filteredAreasString;
$data['fechadosHojeFilter']["clients_filter"] = $filteredClientsString;
$data['fechadosHojeFilter']["render_custom_fields"] = $dataPosted['render_custom_fields'];


$data['abertosMes'] = $abertosMes;
$data['abertosMesFilter']["current_month"] = 1;
$data['abertosMesFilter']["app_from"] = $dataPosted['app_from'];
$data['abertosMesFilter']["is_requester_area"] = $dataPosted['requester_areas'];
$data['abertosMesFilter']["areas_filter"] = $filteredAreasString;
$data['abertosMesFilter']["clients_filter"] = $filteredClientsString;
$data['abertosMesFilter']["render_custom_fields"] = $dataPosted['render_custom_fields'];


$data['fechadosMes'] = $fechadosMes;
$data['fechadosMesFilter']["closed_current_month"] = 1;
$data['fechadosMesFilter']["app_from"] = $dataPosted['app_from'];
$data['fechadosMesFilter']["is_requester_area"] = $dataPosted['requester_areas'];
$data['fechadosMesFilter']["areas_filter"] = $filteredAreasString;
$data['fechadosMesFilter']["clients_filter"] = $filteredClientsString;
$data['fechadosMesFilter']["render_custom_fields"] = $dataPosted['render_custom_fields'];


$data['emProgresso'] = $emProgresso;
$data['emProgressoFilter']["em_progresso"] = 1;
$data['emProgressoFilter']["app_from"] = $dataPosted['app_from'];
$data['emProgressoFilter']["is_requester_area"] = $dataPosted['requester_areas'];
$data['emProgressoFilter']["areas_filter"] = $filteredAreasString;
$data['emProgressoFilter']["clients_filter"] = $filteredClientsString;
$data['emProgressoFilter']["render_custom_fields"] = $dataPosted['render_custom_fields'];

$data['percEmProgresso'] = $percEmProgresso;

$data['semResposta'] = $semResposta;
$data['semRespostaFilter']["empty_response"] = 1;
$data['semRespostaFilter']["app_from"] = $dataPosted['app_from'];
$data['semRespostaFilter']["is_requester_area"] = $dataPosted['requester_areas'];
$data['semRespostaFilter']["areas_filter"] = $filteredAreasString;
$data['semRespostaFilter']["clients_filter"] = $filteredClientsString;
$data['semRespostaFilter']["render_custom_fields"] = $dataPosted['render_custom_fields'];


$data['percSemResposta'] = $percSemResposta;


echo json_encode($data);
