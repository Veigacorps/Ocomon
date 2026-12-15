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




try {
    $sql = "SELECT 
                s.sistema AS area, count({$aliasAreasFilter}) AS quantidade 
            FROM 
                sistemas s, ocorrencias o, usuarios ua, `status` st
            WHERE 
                s.sis_id = {$aliasAreasFilter} AND
                o.aberto_por = ua.user_id AND 
                o.status = st.stat_id AND
                o.data_abertura >= DATE_SUB( ?, INTERVAL 1 YEAR) AND
                st.stat_ignored <> 1 
                {$qry_filter_clients}
                {$qry_filter_areas}
            ";
    $sql.= " GROUP BY s.sistema";

    $blockParams = [];
    $blockParams[] = $hoje;
    $blockParams = array_merge($blockParams, $clientValues, $areasValues);
    $sql = $conn->prepare($sql);
    $sql->execute($blockParams);

    $data = array();

    if ($sql->rowCount()) {
        foreach ($sql->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $data[] = $row;
        }
    } else {
        $data[] = array(
            "area" => trans('NO_RECORDS_FOUND'),
            "quantidade" => 0
        );
    }
    $data[]['chart_title'] = ($_SESSION['requester_areas'] ? trans('TICKETS_BY_REQUESTER_AREAS', '', 1) : trans('TICKETS_BY_AREAS', '', 1));
    // IMPORTANT, output to json
    echo json_encode($data);
} catch (PDOException $e) {
    logDatabaseError($e, __METHOD__);
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    return false;
}
?>
