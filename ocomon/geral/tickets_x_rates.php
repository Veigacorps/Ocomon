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

$first_month_day = date("Y-m-01 00:00:00");
$now = date("Y-m-d H:i:s");

$rating_labels = ratingLabels();
$rating_classes = ratingClasses();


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


$fullParams = [];
$blockParams = [];
$blockParams[] = $first_month_day;
$blockParams[] = $now;

$fullParams = [...$blockParams, ...$clientValues, ...$areasValues];
try {
    $sql = "SELECT 
                tr.rate as rate, COUNT(tr.rate) AS quantidade
            FROM 
                usuarios ua, ocorrencias o 
                LEFT JOIN tickets_rated tr ON o.numero = tr.ticket
            WHERE 
                o.aberto_por = ua.user_id AND
                tr.rate IS NOT NULL AND 
                o.data_fechamento > ? AND
                o.data_fechamento <= ? 
                {$qry_filter_clients}
                {$qry_filter_areas}
                GROUP BY tr.rate ORDER BY quantidade DESC    
            ";

    $res = $conn->prepare($sql);
    $res->execute($fullParams);

    $data = array();

    if ($res->rowCount()) {
        foreach ($res->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $data[] = [
                'rate' => $rating_labels[$row['rate']],
                'quantidade' => $row['quantidade'],
                'classe' => $rating_classes[$row['rate']]
            ];
        }
    } else {
        $data[] = array(
            "rate" => trans('NO_RECORDS_FOUND'),
            "quantidade" => 0
        );
    }

    $data[]['chart_title'] = trans('TICKETS_BY_RATE_CURR_MONTH', '', 1);
    echo json_encode($data);
} catch (Exception $e) {
    logDatabaseError($e, __METHOD__);
    echo json_encode(array('error' => $e->getMessage()));
}
?>
