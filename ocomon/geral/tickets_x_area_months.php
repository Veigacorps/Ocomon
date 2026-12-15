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
$areasDados = [];
$operadorDados = [];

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
        $qry_filter_areas = " AND {$aliasAreasFilter} IN ({$placeholdersAreas}) "; //OR {$aliasAreasFilter} = '-1'
    }
} else {
    $areasValues = explode(',' , $filtered_areas);
    $placeholdersAreas = createPlaceholders($areasValues);

    $qry_filter_areas = " AND ({$aliasAreasFilter} IN ({$placeholdersAreas}))";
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


try {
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


    $result = $conn->prepare($sql);
    $result->execute($blockparams);
    foreach ($result->fetchAll() as $row) {
        $i = 0;
        foreach ($datesBegin as $dateStart) {
            /* Em cada intervalo de tempo busco os totais de cada área */

            $blockParams = [];
            $blockParams[] = $row['sis_id'];
            $blockParams[] = $dateStart;
            $blockParams[] = $datesEnd[$i];
            $paramsValues = array_merge($blockParams, $clientValues, $areasValues);

            $sqlEach = "SELECT count(*) AS total, s.sistema 
                        FROM ocorrencias o, sistemas s, usuarios ua, `status` st
                        WHERE 
                            s.sis_id = {$aliasAreasFilter} 
                            AND o.aberto_por = ua.user_id 
                            AND o.status = st.stat_id 
                            AND st.stat_ignored <> 1 
                            AND {$aliasAreasFilter} = ?
                            AND o.oco_real_open_date >= ? 
                            AND o.oco_real_open_date <= ? 
                            {$qry_filter_clients}
                            {$qry_filter_areas}
                        GROUP BY s.sistema
                        ";
            
            $resultEach = $conn->prepare($sqlEach);
            $resultEach->execute($paramsValues);
            $countResults = $resultEach->rowCount();

            if ($countResults) {
                foreach ($resultEach->fetchAll() as $rowEach) {

                    if ($rowEach['sistema']) {
                        $areas[] = $rowEach['sistema'];
                        $meses[] = $months[$i];
                        $areasDados[$rowEach['sistema']][] = $rowEach['total'];
                    } else {
                        $areas[] = $row['sistema'];
                        $meses[] = $months[$i];
                        $areasDados[$row['sistema']][] = 0;
                    }
                }
            } else {
                $areas[] = $row['sistema'];
                $meses[] = $months[$i];
                $areasDados[$row['sistema']][] = 0;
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
            unset($areas[array_search($key, $areas)]);
            unset($areasDados[$key]);
        }
    }




    /* Separo o conteúdo para organizar o JSON */
    $data['areas'] = $areas;
    $data['months'] = $meses;
    $data['totais'] = $areasDados;
    $data['chart_title'] = ($_SESSION['requester_areas'] ? trans('TICKETS_BY_REQUESTER_AREA_LAST_MONTHS', '', 1) : trans('TICKETS_BY_AREA_LAST_MONTHS', '', 1));

    echo json_encode($data);
} catch (PDOException $e) {
    logDatabaseError($e, __METHOD__);
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    return false;
}
?>
