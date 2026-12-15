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

$hoje = date("Y-m-d H:i:s");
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
        $qry_filter_areas = " AND {$aliasAreasFilter} IN ({$placeholdersAreas}, -1) "; //OR {$aliasAreasFilter} = '-1'
    }
} else {
    $areasValues = explode(',' , $filtered_areas);
    $placeholdersAreas = createPlaceholders($areasValues);
    $qry_filter_areas = " AND ({$aliasAreasFilter} IN ({$placeholdersAreas}))";
}


$fullParams = [];
$blockParams = [];
$blockParams[] = $hoje;

$fullParams = [...$blockParams, ...$clientValues, ...$areasValues];

try {
    $sql = "SELECT p.problema, count(*) as total 
            FROM 
                ocorrencias o, problemas p, usuarios ua, `status` s
            WHERE 
                p.prob_id = o.problema AND 
                o.aberto_por = ua.user_id AND
                o.data_abertura >= DATE_SUB(?, INTERVAL 1 YEAR) AND
                o.status = s.stat_id AND
                s.stat_ignored <> 1 
                {$qry_filter_clients}
                {$qry_filter_areas}
                ";
    $sql.= " GROUP BY p.problema ORDER BY total DESC LIMIT 10";
                

    $sql = $conn->prepare($sql);
    $sql->execute($fullParams);

    $data = array();


    if ($sql->rowCount()) {
        foreach ($sql->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $data[] = $row;
        }
    } else {
        $data[] = array(
            "problema" => trans('NO_RECORDS_FOUND'),
            "total" => 0
        );
    }


    $data[]['chart_title'] = trans('TOP_TEN_TYPE_OF_ISSUES', '', 1);
    echo json_encode($data);
} catch (Exception $e) {
    logDatabaseError($e, __METHOD__);
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
?>
