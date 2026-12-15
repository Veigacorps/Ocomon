<?php
require_once  __DIR__ . "/" . "../../includes/safe_session.php";
require_once (__DIR__ . "/" . "../../includes/classes/ConnectPDO.php");
use includes\classes\ConnectPDO;
header('Content-Type: application/json; charset=utf-8');
if ($_SESSION['s_logado'] != 1 || ($_SESSION['s_nivel'] != 1 && $_SESSION['s_nivel'] != 2)) {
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
$conn = ConnectPDO::getInstance();

$isAdmin = $_SESSION['s_nivel'] == 1;
$aliasAreasFilter = ($_SESSION['requester_areas'] ? "ua.AREA" : "o.sistema");
$filtered_areas = $_SESSION['dash_filter_areas'];
$filtered_clients = $_SESSION['dash_filter_clients'];
$qry_filter_areas = "";

$placeholdersAreas = "";
$meses = [];

$paramsValues = [];
$clientValues = [];
$areasValues = [];
$uareasValues = [];
$clientValues = (!empty($filtered_clients) ? explode(',' , $filtered_clients) : []);
$placeholdersClients = createPlaceholders($clientValues);

/* Controle para limitar os resultados com base nos clientes selecionados */
$qry_filter_clients = "";
if (!empty($filtered_clients)) {
    $qry_filter_clients = " AND o.client IN ({$placeholdersClients}) ";
}

/* Filtro de seleção a partir das áreas */
if (empty($filtered_areas)) {
    if ($isAdmin) {
        $qry_filter_areas = "";
    } else {
        $areasValues = (!empty($_SESSION['s_uareas']) ? explode(',' , $_SESSION['s_uareas']) : []);
        $placeholdersAreas = createPlaceholders($areasValues);
        $qry_filter_areas = " AND ({$aliasAreasFilter} IN ({$placeholdersAreas}) OR {$aliasAreasFilter} = '-1')";
    }
} else {
    $areasValues = explode(',' , $filtered_areas);
    $placeholdersAreas = createPlaceholders($areasValues);

    $qry_filter_areas = " AND (" . $aliasAreasFilter . " IN ({$placeholdersAreas}))";
}


$dates = [];
$datesBegin = [];
$datesEnd = [];
$months = [];
$tickets = [];
$areas = [];
$open = [];
$close = [];
$data = [];

// Meses anteriores
$dates = getMonthRangesUpToNOw('P3M');
$datesBegin = $dates['ini'];
$datesEnd = $dates['end'];
$months = $dates['mLabel'];


try {
    /* PRIMEIRO BUSCO AS AREAS ENVOLVIDAS NA CONSULTA */
    $i = 0;
    foreach ($datesBegin as $dateStart) {
        /* Em cada intervalo de tempo busco os totais de cada área */

        $blockParams = [];
        $blockParams[] = $dateStart;
        $blockParams[] = $datesEnd[$i];
        $paramsValues = array_merge($blockParams, $clientValues, $areasValues);

        $sqlEachOpen = "SELECT count(*) AS abertos
                        FROM 
                            ocorrencias AS o,
                            sistemas s, usuarios ua, `status` st
                        WHERE 
                            o.aberto_por = ua.user_id AND 
                            o.status = st.stat_id AND 
                            st.stat_ignored <> 1 AND  
                            {$aliasAreasFilter}  = s.sis_id AND 
                            o.oco_real_open_date >= ? AND
                            o.oco_real_open_date <= ? 
                            {$qry_filter_clients} 
                            {$qry_filter_areas} 
                            ";
        $resultEachOpen = $conn->prepare($sqlEachOpen);
        $resultEachOpen->execute($paramsValues);
        $rowEachOpen = $resultEachOpen->fetch();

        $tickets['abertos'][] = $rowEachOpen['abertos'];

        $sqlEachClose = "SELECT count(*) AS fechados 
                        FROM 
                            ocorrencias AS o, 
                            sistemas s, usuarios ua, `status` st
                        WHERE 
                            o.aberto_por = ua.user_id AND  
                            o.status = st.stat_id AND
                            st.stat_ignored <> 1 AND 
                            {$aliasAreasFilter}  = s.sis_id AND 
                            o.data_fechamento >= ? AND
                            o.data_fechamento <= ? 
                            {$qry_filter_clients} 
                            {$qry_filter_areas} 
                            ";
        $resultEachClose = $conn->prepare($sqlEachClose);
        $resultEachClose->execute($paramsValues);
        $rowEachClose = $resultEachClose->fetch();

        $tickets['fechados'][] = $rowEachClose['fechados'];

        $meses[] = $months[$i];

        $i++;
    }

    $meses = array_unique($meses);

    /* Separo o conteúdo para organizar o JSON */
    $data['months'] = $meses;
    $data['totais'] = $tickets;
    $data['chart_title'] = trans('TICKETS_LAST_MONTHS', '', 1);

    echo json_encode($data);

} catch (PDOException $e) {
    logDatabaseError($e, __METHOD__);
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}

?>
