<?php
require_once  __DIR__ . "/" . "../../includes/safe_session.php";
require_once (__DIR__ . "/" . "../../includes/classes/ConnectPDO.php");
use includes\classes\ConnectPDO;
header('Content-Type: application/json; charset=utf-8');
if ($_SESSION['s_logado'] != 1 || ($_SESSION['s_nivel'] != 1 && $_SESSION['s_nivel'] != 2)) {
    exit;
}
$conn = ConnectPDO::getInstance();


$config = getConfig($conn);
$costField = (int)$config['tickets_cost_field'];
$meses = [];
$areasDados = [];

$isAdmin = $_SESSION['s_nivel'] == 1;
$aliasAreasFilter = ($_SESSION['requester_areas'] ? "ua.AREA" : "o.sistema");
$filtered_areas = $_SESSION['dash_filter_areas'];
$filtered_clients = $_SESSION['dash_filter_clients'];

$qry_filter_areas = "";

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

// Peíodos anteriores
$dates = getMonthRangesUpToNow2('P11M', 'P1M');
$datesBegin = $dates['begin'];
$datesEnd = $dates['end'];
$months = $dates['periodLabel'];

/* PRIMEIRO BUSCO AS AREAS ENVOLVIDAS NA CONSULTA */
$areasTerms = "";
if ($_SESSION['requester_areas']) {
    if (!$isAdmin) {

        $uareasValues = explode(',' , $_SESSION['s_uareas']);
        $placeholdersUareas = createPlaceholders($uareasValues);
        
        $areasTerms = " AND s.sis_id IN ({$placeholdersUareas})";
    }
    
} else {
    if (!$isAdmin) {
        $uareasValues = explode(',' , $_SESSION['s_uareas']);
        $placeholdersUareas = createPlaceholders($uareasValues);

        $areasTerms = " AND s.sis_atende = 1 AND s.sis_id IN ({$placeholdersUareas})";
    }
}


try {

    $sql = "SELECT
            s.sistema, s.sis_id
        FROM
            ocorrencias o,
            sistemas s,
            tickets_x_cfields tcf
        WHERE 
            o.sistema = s.sis_id AND
            o.numero = tcf.ticket AND 
            (o.authorization_status <> 3 OR o.authorization_status IS NULL) AND
            tcf.cfield_id = ? AND
            tcf.cfield_value > 0 AND
            o.data_abertura >= ? AND
            o.data_abertura <= ? 
            {$areasTerms}
        GROUP BY 
            s.sistema, s.sis_id
        ORDER BY
            s.sistema;
    ";

    $blockParams = [];
    $blockParams[] = $costField;
    $blockParams[] = $datesBegin[0];
    $blockParams[] = date('Y-m-d 23:59:59');
    $blockParams = array_merge($blockParams, $uareasValues);

    $result = $conn->prepare($sql);
    $result->execute($blockParams);
    
    foreach ($result->fetchAll() as $row) {
        $i = 0;
        foreach ($datesBegin as $dateStart) {
            /* Em cada intervalo de tempo busco os totais de cada área */
            try {
                $sqlEach = "SELECT
                    SUM(CAST(REPLACE(REPLACE(tcf.cfield_value, '.', ''), ',', '.') AS DECIMAL(10,2))) as total,
                    s.sistema
                FROM
                    ocorrencias o,
                    sistemas s,
                    `status` st, usuarios ua, 
                    tickets_x_cfields tcf
                WHERE 
                    s.sis_id = {$aliasAreasFilter} AND 
                    {$aliasAreasFilter} = ? AND

                    o.aberto_por = ua.user_id AND 
                    o.status = st.stat_id AND 
                    st.stat_ignored <> 1 AND 
                    o.numero = tcf.ticket AND
                    tcf.cfield_id = ? AND

                    o.data_abertura >= ? AND
                    o.data_abertura <= ? AND

                    (o.authorization_status <> 3 OR o.authorization_status IS NULL)
                    {$qry_filter_clients}
                    {$qry_filter_areas}

                GROUP BY s.sistema
                ";

                $blockParamsEach = [];
                $blockParamsEach[] = $row['sis_id'];
                $blockParamsEach[] = $costField;
                $blockParamsEach[] = $dateStart;
                $blockParamsEach[] = $datesEnd[$i];
                $blockParamsEach = array_merge($blockParamsEach, $clientValues, $uareasValues);
                
                $resultEach = $conn->prepare($sqlEach);
                $resultEach->execute($blockParamsEach);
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
            } catch (PDOException $e) {
                logDatabaseError($e, __METHOD__);
                echo json_encode(['success' => false, 'message' => $e->getMessage()]);
                return false;
            }
            $i++;
        }
    }

} catch (PDOException $e) {
    logDatabaseError($e, __METHOD__);
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    return false;
}



/* Ajusto os arrays de labels para não ter repetidos */
$meses = array_unique($meses);
$areas = array_unique($areas);

/* Separo o conteúdo para organizar o JSON */
$data['areas'] = $areas;
$data['months'] = $meses;
$data['totais'] = $areasDados;
$data['chart_title'] = ($_SESSION['requester_areas'] ? trans('COST_BY_REQUESTER_AREA_LAST_MONTHS', '', 1) : trans('COST_BY_AREA_LAST_MONTHS', '', 1));

echo json_encode($data);

?>
