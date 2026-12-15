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
$clientsDados = [];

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
$clients = [];

// Meses anteriores
$dates = getMonthRangesUpToNOw('P3M');
$datesBegin = $dates['ini'];
$datesEnd = $dates['end'];
$months = $dates['mLabel'];



$clientsList = getClients($conn);
try {
    foreach ($clientsList as $row) {
        $i = 0;
        foreach ($datesBegin as $dateStart) {
            /* Em cada intervalo de tempo busco os totais de cada área */

            $sqlEach = "SELECT 
                            count(*) AS total, cl.nickname as cliente
                        FROM 
                            ocorrencias o, sistemas s, usuarios ua, `status` st, clients cl
                        WHERE 
                            o.aberto_por = ua.user_id AND  
                            o.status = st.stat_id AND
                            st.stat_ignored <> 1 AND

                            o.client = cl.id AND 
                            o.client = ? AND 

                            {$aliasAreasFilter}  = s.sis_id AND 
                            o.data_fechamento >= ? AND 
                            o.data_fechamento <= ?  
                            {$qry_filter_clients}
                            {$qry_filter_areas}
                        GROUP BY cliente
                        ";
            
            $blockParams = [];
            $blockParams[] = $row['id'];
            $blockParams[] = $dateStart;
            $blockParams[] = $datesEnd[$i];
            $paramsValues = array_merge($blockParams, $clientValues, $areasValues);

            $resultEach = $conn->prepare($sqlEach);
            $resultEach->execute($paramsValues);
            $countResults = $resultEach->rowCount();
            if ($countResults) {
                foreach ($resultEach->fetchAll() as $rowEach) {
                    
                    if ($rowEach['cliente']){
                        $clients[] = $rowEach['cliente'];
                        $meses[] = $months[$i];
                        $clientsDados[$rowEach['cliente']][] = intval($rowEach['total']);
                    } else {
                        $clients[] = $row['nickname'];
                        $clientsDados[$row['nickname']][] = 0;
                        $meses[] = $months[$i];
                    }
                }
            } else {
                $clients[] = $row['nickname'];
                $meses[] = $months[$i];
                $clientsDados[$row['nickname']][] = 0;
            }
            $i++;
        }
    }



    /* Ajusto os arrays de labels para não ter repetidos */
    $meses = array_unique($meses);
    $clients = array_unique($clients);

    /* Separo o conteúdo para organizar o JSON */
    $data['clientes'] = $clients;
    $data['months'] = $meses;
    $data['totais'] = $clientsDados;

    // TICKETS_CLOSED_BY_REQUESTER_AREA_LAST_MONTHS
    $data['chart_title'] = ($_SESSION['requester_areas'] ? trans('TICKETS_CLOSED_BY_CLIENT_LAST_MONTHS_REQUESTER', '', 1) : trans('TICKETS_CLOSED_BY_CLIENT_LAST_MONTHS', '', 1));


    echo json_encode($data);
} catch (PDOException $e) {
    logDatabaseError($e, __METHOD__);
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    return false;
}
?>