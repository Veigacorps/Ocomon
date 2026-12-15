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
$filtered_areas = $_SESSION['dash_filter_areas'] ?? null;
$filtered_clients = $_SESSION['dash_filter_clients'] ?? null;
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
        $qry_filter_areas = " AND {$aliasAreasFilter} IN ({$placeholdersAreas})";
    }
} else {
    $areasValues = explode(',' , $filtered_areas);
    $placeholdersAreas = createPlaceholders($areasValues);
    $qry_filter_areas = " AND ({$aliasAreasFilter} IN ({$placeholdersAreas}))";
}


$d_ini_completa = date("Y-m-01 00:00:00");
$d_fim_completa = date("Y-m-d H:i:s");
$totalAbertos = 0;
$totalFechados = 0;
$totalCancelados = 0;
$i = 0;

$data = array();

try {
    $blockAreasValues = $areasValues;
    if ($_SESSION['requester_areas']) {
        
        $query_areas = "SELECT s.sis_id, s.sistema FROM sistemas s WHERE s.sis_id IN ({$placeholdersAreas})";
        if ($isAdmin) {
            $query_areas = "SELECT s.sis_id, s.sistema FROM sistemas s ";
            $blockAreasValues = [];
        }
        
    } else {
        $query_areas = "SELECT s.sis_id, s.sistema FROM sistemas s WHERE s.sis_atende = 1 AND s.sis_id IN ({$placeholdersAreas})";
        if ($isAdmin) {
            $query_areas = "SELECT s.sis_id, s.sistema FROM sistemas s WHERE s.sis_atende = 1 ";
            $blockAreasValues = [];
        }
    }

    $query_areas = $conn->prepare($query_areas);
    $query_areas->execute($blockAreasValues);

    foreach ($query_areas->fetchAll(PDO::FETCH_ASSOC) as $row) {
        

        $fullParams = [];
        $blockParams = [];
        $blockParams[] = $d_ini_completa;
        $blockParams[] = $d_fim_completa;
        $blockParams[] = $row['sis_id'];

        $fullParams = [...$blockParams, ...$clientValues, ...$areasValues];

        try {
            $query_ab_sw = "SELECT 
                                count(*) AS abertos, s.sistema AS area
                            FROM 
                                ocorrencias AS o, sistemas AS s, usuarios ua, `status` st 
                            WHERE 
                                {$aliasAreasFilter}  = s.sis_id AND 
                                o.aberto_por = ua.user_id AND 
                                o.status = st.stat_id AND
                                st.stat_ignored <> 1 AND 
                                o.oco_real_open_date >= ? AND
                                o.oco_real_open_date <= ? AND 
                                {$aliasAreasFilter}  in (?) 
                                {$qry_filter_clients}
                                {$qry_filter_areas}
                            GROUP BY s.sistema";
            $query_ab_sw_res = $conn->prepare($query_ab_sw);
            $query_ab_sw_res->execute($fullParams);
            $totalAbertos += $query_ab_sw_res->fetch(PDO::FETCH_ASSOC)['abertos'] ?? 0;
            

            $query_fe_sw = "SELECT 
                                count(*) AS fechados, s.sistema AS area, s.sis_id 
                            FROM 
                                ocorrencias AS o, sistemas AS s, usuarios ua, `status` st
                            WHERE 
                                {$aliasAreasFilter} = s.sis_id AND 
                                o.aberto_por = ua.user_id AND 
                                o.status = st.stat_id AND
                                st.stat_ignored <> 1 AND
                                o.data_fechamento >= ? AND
                                o.data_fechamento <= ? AND 
                                {$aliasAreasFilter} in (?) 
                                {$qry_filter_clients}
                                {$qry_filter_areas} 
                            GROUP by s.sistema, s.sis_id";
            $query_fe_sw_res = $conn->prepare($query_fe_sw);
            $query_fe_sw_res->execute($fullParams);
            $totalFechados += $query_fe_sw_res->fetch(PDO::FETCH_ASSOC)['fechados'] ?? 0;

            $query_ca_sw = "SELECT 
                                count(*) AS cancelados, s.sistema AS area
                            FROM 
                                ocorrencias AS o, sistemas AS s, usuarios ua, `status` st
                            WHERE 
                                {$aliasAreasFilter} = s.sis_id AND 
                                o.aberto_por = ua.user_id AND 
                                o.status = st.stat_id AND
                                st.stat_ignored <> 1 AND
                                o.oco_real_open_date >= ? AND
                                o.oco_real_open_date <= ? AND 
                                {$aliasAreasFilter} IN (?) AND
                                o.status in (12) 
                                {$qry_filter_clients}
                                {$qry_filter_areas}
                            GROUP by s.sistema";
            $query_ca_sw_res = $conn->prepare($query_ca_sw);
            $query_ca_sw_res->execute($fullParams);
            $totalCancelados += $query_ca_sw_res->fetch(PDO::FETCH_ASSOC)['cancelados'] ?? 0;


            $data[$i]['area'] = $row['sistema'];
            $data[$i]['abertos'] = $totalAbertos;
            $data[$i]['fechados'] = $totalFechados;
            $data[$i]['cancelados'] = $totalCancelados;

            $totalAbertos = 0;
            $totalFechados = 0;
            $totalCancelados = 0;

            $i++;
        } catch (Exception $e) {
            logDatabaseError($e, __METHOD__);
        }
    }

    /* Trecho para remover as areas que não tiveram registros no período */
    $values = [];
    foreach ($data as $key => $areaValues) {
        $values[] = $areaValues['abertos']; 
        $values[] = $areaValues['fechados']; 
        $values[] = $areaValues['cancelados'];
        if (array_sum(($values)) == 0) {
            unset($data[$key]);
        };
    }


    //TICKETS_BY_REQUESTER_AREA_CURRENT_MONTH
    $data[]['chart_title'] = ($_SESSION['requester_areas'] ? TRANS('TICKETS_BY_REQUESTER_AREA_CURRENT_MONTH', '', 1) : TRANS('TICKETS_BY_AREA_CURRENT_MONTH', '', 1));

    // IMPORTANT, output to json
    echo json_encode($data);
} catch (Exception $e) {
    logDatabaseError($e, __METHOD__);
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
?>
