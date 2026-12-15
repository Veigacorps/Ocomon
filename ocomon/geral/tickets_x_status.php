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
$aliasAreasFilter = (isset($_SESSION['requester_areas']) && $_SESSION['requester_areas'] ? "ua.AREA" : "o.sistema");
$filtered_areas = $_SESSION['dash_filter_areas'] ?? null;
$filtered_clients = $_SESSION['dash_filter_clients'] ?? null;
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
    $qry_filter_areas = " AND ({$aliasAreasFilter} IN ({$placeholdersAreas}))";
}





/* Chamado mais antigo em aberto */
$ticketStart = getOlderTicketInProgress($conn);
$ticketInfo = getTicketData($conn, $ticketStart, ['data_abertura']);

$fullParams = [];
$blockParams = [];
$limitDateFrom = "";
if (!empty($ticketInfo['data_abertura'])) {
    $limitDateFrom = " o.data_abertura >= ? AND ";
    $blockParams[] = $ticketInfo['data_abertura'];
}

$fullParams = [...$blockParams, ...$clientValues, ...$areasValues];
try {
    $sql = "SELECT s.status as status, count(o.status) AS quantidade 
            FROM 
                status s, 
                ocorrencias o,
                usuarios ua 
            WHERE 
                {$limitDateFrom}
                s.stat_id = o.status AND 
                s.not_done = 1 AND
                o.aberto_por = ua.user_id 
                {$qry_filter_clients}
                {$qry_filter_areas}
            GROUP BY 
                status 
            ORDER BY 
                quantidade DESC";

    $res = $conn->prepare($sql);
    $res->execute($fullParams);

    $data = array();


    if ($res->rowCount()) {
        foreach ($res->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $data[] = $row;
        }
    } else {
        $data[] = array(
            "status" => trans('NO_RECORDS_FOUND'),
            "quantidade" => 0
        );
    }

    $data[]['chart_title'] = trans('TICKETS_BY_STATUS', '', 1);
    echo json_encode($data);
} catch (Exception $e) {
    logDatabaseError($e, __METHOD__);
    echo json_encode(array('error' => $e->getMessage()));
}
?>
