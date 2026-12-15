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

$placeholdersAreas = "?";
$meses = [];
$areasDados = [];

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
$areas = [];
$data = [];

// Meses anteriores
$dates = getMonthRangesUpToNOw('P3M');
$datesBegin = $dates['ini'];
$datesEnd = $dates['end'];
$months = $dates['mLabel'];

/* PRIMEIRO BUSCO AS AREAS ENVOLVIDAS NA CONSULTA */
$blockparams = [];
if ($_SESSION['requester_areas']) {
    
    $sql = "SELECT s.sis_id, s.sistema FROM sistemas s WHERE s.sis_id IN ({$placeholdersAreas})";
    
    $blockparams = $areasValues;
    if ($isAdmin) {
        $sql = "SELECT s.sis_id, s.sistema FROM sistemas s ";
        $blockparams = [];
    }
    
} else {
    $sql = "SELECT s.sis_id, s.sistema FROM sistemas s WHERE s.sis_atende = 1 AND s.sis_id IN ({$placeholdersAreas})";
    $blockparams = $areasValues;
    if ($isAdmin) {
        $sql = "SELECT s.sis_id, s.sistema FROM sistemas s WHERE s.sis_atende = 1 ";
        $blockparams = [];
    }
}
try {
    $result = $conn->prepare($sql);
    $result->execute($blockparams);
    foreach ($result->fetchAll() as $row) {
        $i = 0;
        foreach ($datesBegin as $dateStart) {
            /* Em cada intervalo de tempo busco os totais de cada área */
            try {
                $sqlEach = "SELECT 
                                count(*) AS total, s.sis_id, s.sistema
                            FROM 
                                ocorrencias o, sistemas s, usuarios ua, `status` st
                            WHERE 
                                o.aberto_por = ua.user_id AND  
                                o.status = st.stat_id AND
                                st.stat_ignored <> 1 AND
                                {$aliasAreasFilter}  = s.sis_id AND 
                                s.sis_id = ? AND 
                                o.data_fechamento >= ? AND 
                                o.data_fechamento <= ? 
                                {$qry_filter_clients}
                                {$qry_filter_areas}
                            GROUP BY s.sis_id, s.sistema
                            ";
                
                $params = [];
                $params[] = $row['sis_id'];
                $params[] = $dateStart;
                $params[] = $datesEnd[$i];

                $params = array_merge($params, $clientValues, $areasValues);

                $resultEach = $conn->prepare($sqlEach);
                $resultEach->execute($params);
                if ($resultEach->rowCount()) {
                    foreach ($resultEach->fetchAll() as $rowEach) {
                        
                        if ($rowEach['total']){
                            $areas[$rowEach['sis_id']] = $rowEach['sistema'];
                            $meses[] = $months[$i];
                            $areasDados[$rowEach['sis_id']][] = intval($rowEach['total']);
                        } else {
                            $areas[$row['sis_id']] = $row['sistema'];
                            $areasDados[$row['sis_id']][] = 0;
                            $meses[] = $months[$i];
                        }
                    }
                } else {
                    $areas[$row['sis_id']] = $row['sistema'];
                    $meses[] = $months[$i];
                    $areasDados[$row['sis_id']][] = 0;
                }
            } catch (Exception $e) {
                logDatabaseError($e, __METHOD__);
            }
            $i++;
        }
    }



    /* Ajusto os arrays de labels para não ter repetidos */
    $meses = array_unique($meses);
    $areas = array_unique($areas);


    /* Trecho para remover as areas que não tiveram registros no período */
    foreach ($areasDados as $key => $value) {
        if (array_sum($value) == 0) {
            // unset($areas[array_search($key, $areas)]);
            unset($areas[$key]);
            unset($areasDados[$key]);
        }
    }



    /* Separo o conteúdo para organizar o JSON */
    $data['areas'] = $areas;
    $data['months'] = $meses;
    $data['totais'] = $areasDados;


    // TICKETS_CLOSED_BY_REQUESTER_AREA_LAST_MONTHS
    // $data['chart_title'] = trans('TICKETS_CLOSED_BY_AREA_LAST_MONTHS', '', 1);
    $data['chart_title'] = ($_SESSION['requester_areas'] ? trans('TICKETS_CLOSED_BY_REQUESTER_AREA_LAST_MONTHS', '', 1) : trans('TICKETS_CLOSED_BY_AREA_LAST_MONTHS', '', 1));

    echo json_encode($data);
} catch (Exception $e) {
    logDatabaseError($e, __METHOD__);
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    return false;
}
?>