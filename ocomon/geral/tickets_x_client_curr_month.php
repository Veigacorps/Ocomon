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
$data = array();
$hasClient = false;

$isAdmin = $_SESSION['s_nivel'] == 1;
$aliasAreasFilter = ($_SESSION['requester_areas'] ? "ua.AREA" : "o.sistema");
$filtered_areas = $_SESSION['dash_filter_areas'];
$filtered_clients = $_SESSION['dash_filter_clients'];
$arrayFilteredClients = (!empty($filtered_clients) ? explode(',' , $filtered_clients) : []);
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



try {
    $clients = getClients($conn);

    foreach ($clients as $row) {

        $fullParams = [];
        $blockParams = [];
        $blockParams[] = $d_ini_completa;
        $blockParams[] = $d_fim_completa;
        $blockParams[] = $row['id'];

        $fullParams = [...$blockParams, ...$clientValues, ...$areasValues];
        
        /* Só fará as consultas para os ids informados ou para todos caso nenhum cliente tenha sido selecionado */
        if (in_array($row['id'], $arrayFilteredClients) || empty($filtered_clients)) {
            $query_ab_sw = "SELECT 
                                count(*) AS abertos, cl.nickname AS cliente
                            FROM 
                                ocorrencias AS o, sistemas AS s, usuarios ua, `status` st, clients cl
                            WHERE 
                                {$aliasAreasFilter}  = s.sis_id AND 
                                o.aberto_por = ua.user_id AND 
                                o.status = st.stat_id AND
                                st.stat_ignored <> 1 AND
                                o.client = cl.id AND 
                                o.oco_real_open_date >= ? AND
                                o.oco_real_open_date <= ? AND 
                                o.client = ? 

                                {$qry_filter_clients}
                                {$qry_filter_areas}
                            GROUP BY cl.nickname";
            $query_ab_sw_res = $conn->prepare($query_ab_sw);
            $query_ab_sw_res->execute($fullParams);
            $totalAbertos += $query_ab_sw_res->fetch(PDO::FETCH_ASSOC)['abertos'] ?? 0;
            
            $query_fe_sw = "SELECT 
                                count(*) AS fechados, cl.nickname AS cliente, cl.id
                            FROM 
                                ocorrencias AS o, sistemas AS s, usuarios ua, `status` st, clients cl
                            WHERE 
                                {$aliasAreasFilter} = s.sis_id AND 
                                o.aberto_por = ua.user_id AND 
                                o.status = st.stat_id AND
                                st.stat_ignored <> 1 AND
                                o.data_fechamento >= ? AND
                                o.data_fechamento <= ? AND 
                                o.client = ? 

                                {$qry_filter_clients}
                                {$qry_filter_areas} 
                            GROUP by cliente, cl.id";
            $query_fe_sw_res = $conn->prepare($query_fe_sw);
            $query_fe_sw_res->execute($fullParams);
            $totalFechados += $query_fe_sw_res->fetch(PDO::FETCH_ASSOC)['fechados'] ?? 0;

            $query_ca_sw = "SELECT 
                                count(*) AS cancelados, cl.nickname AS cliente
                            FROM 
                                ocorrencias AS o, sistemas AS s, usuarios ua, `status` st, clients cl
                            WHERE 
                                {$aliasAreasFilter} = s.sis_id AND 
                                o.aberto_por = ua.user_id AND 
                                o.status = st.stat_id AND
                                st.stat_ignored <> 1 AND
                                o.oco_real_open_date >= ? AND
                                o.oco_real_open_date <= ? AND 
                                o.status in (12) AND

                                o.client = ? 

                                {$qry_filter_clients}
                                {$qry_filter_areas}
                            GROUP by cliente";
            $query_ca_sw_res = $conn->prepare($query_ca_sw);
            $query_ca_sw_res->execute($fullParams);
            $totalCancelados += $query_ca_sw_res->fetch(PDO::FETCH_ASSOC)['cancelados'] ?? 0;

            $data[$i]['cliente'] = $row['nickname'];
            $data[$i]['abertos'] = $totalAbertos;
            $data[$i]['fechados'] = $totalFechados;
            $data[$i]['cancelados'] = $totalCancelados;

            $totalAbertos = 0;
            $totalFechados = 0;
            $totalCancelados = 0;

            $i++;
        }
    }


    /* Trecho para remover os clientes que não tiveram registros no período */
    $values = [];
    foreach ($data as $key => $clientValues) {
        $values[] = $clientValues['abertos'];
        $values[] = $clientValues['fechados'];
        $values[] = $clientValues['cancelados'];
        if (array_sum($values) == 0) {
            unset($data[$key]);
        };
    }


    //TICKETS_BY_REQUESTER_AREA_CURRENT_MONTH
    $data[]['chart_title'] = ($_SESSION['requester_areas'] ? TRANS('TICKETS_BY_CLIENTS_CURRENT_MONTH_REQUESTER', '', 1) : TRANS('TICKETS_BY_CLIENTS_CURRENT_MONTH', '', 1));

    // IMPORTANT, output to json
    echo json_encode($data);
} catch (Exception $e) {
    logDatabaseError($e, __METHOD__);
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
?>
