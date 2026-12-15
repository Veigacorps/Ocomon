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
$clientesDados = [];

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
    $qry_filter_areas = " AND ({$aliasAreasFilter} IN ({$placeholdersAreas}))";
}



$dates = [];
$datesBegin = [];
$datesEnd = [];
$months = [];
$clientes = [];
$data = [];

// Meses anteriores
$dates = getMonthRangesUpToNOw('P3M');
$datesBegin = $dates['ini'];
$datesEnd = $dates['end'];
$months = $dates['mLabel'];


$clients = getClients($conn);

foreach ($clients as $row) {
    $i = 0;
    foreach ($datesBegin as $dateStart) {
        /* Em cada intervalo de tempo busco os totais de cada área */

        $fullParams = [];
        $blockParams = [];
        $blockParams[] = $row['id'];
        $blockParams[] = $dateStart;
        $blockParams[] = $datesEnd[$i];
        
        $fullParams = [...$blockParams, ...$clientValues, ...$areasValues];

        $sqlEach = "SELECT count(*) AS total, cl.nickname AS cliente 
                    FROM ocorrencias o, sistemas s, usuarios ua, `status` st, clients cl
                    WHERE 
                        s.sis_id = {$aliasAreasFilter} AND 
                        o.aberto_por = ua.user_id AND 
                        o.status = st.stat_id AND 
                        st.stat_ignored <> 1 AND 
                        
                        o.client = cl.id AND
                        o.client = ? AND 
                        o.oco_real_open_date >= ? AND 
                        o.oco_real_open_date <= ?  
                        {$qry_filter_clients}
                        {$qry_filter_areas}
                    GROUP BY cliente
                    ";
        
        $resultEach = $conn->prepare($sqlEach);
        $resultEach->execute($fullParams);
        $countResults = $resultEach->rowCount();

        if ($countResults) {
            foreach ($resultEach->fetchAll() as $rowEach) {

                if ($rowEach['cliente']) {
                    $clientes[] = $rowEach['cliente'];
                    $meses[] = $months[$i];
                    $clientesDados[$rowEach['cliente']][] = $rowEach['total'];
                } else {
                    $clientes[] = $row['nickname'];
                    $meses[] = $months[$i];
                    $clientesDados[$row['nickname']][] = 0;
                }
            }
        } else {
            $clientes[] = $row['nickname'];
            $meses[] = $months[$i];
            $clientesDados[$row['nickname']][] = 0;
        }

        $i++;
    }
}



/* Ajusto os arrays de labels para não ter repetidos */
$meses = array_unique($meses);
$clientes = array_unique($clientes);

/* Separo o conteúdo para organizar o JSON */
$data['clientes'] = $clientes;
$data['months'] = $meses;
$data['totais'] = $clientesDados;
$data['chart_title'] = ($_SESSION['requester_areas'] ? trans('TICKETS_BY_CLIENT_LAST_MONTHS_REQUESTER', '', 1) : trans('TICKETS_BY_CLIENT_LAST_MONTHS', '', 1));


echo json_encode($data);

?>
