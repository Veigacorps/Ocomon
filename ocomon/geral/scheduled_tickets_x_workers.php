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


try {
    $sql = "SELECT 
                u.nome as nome, count(txw.user_id) AS quantidade
            FROM
                ocorrencias o, ticket_x_workers txw, usuarios u, usuarios ua 
            WHERE
                u.user_id = txw.user_id AND
                o.numero = txw.ticket AND
                o.aberto_por = ua.user_id AND
                oco_scheduled = 1 AND
                oco_scheduled_to > CURRENT_TIMESTAMP
                {$qry_filter_clients}
                {$qry_filter_areas}
            GROUP BY nome, u.user_id
            ORDER BY quantidade DESC
    ";

    $params = [];
    $params = [...$clientValues, ...$areasValues];

    $sql = $conn->prepare($sql);
    $sql->execute($params);

    $data = array();

    if ($sql->rowCount()) {
        foreach ($sql->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $data[] = $row;
        }
    } else {
        $data[] = array(
            "nome" => trans('NO_RECORDS_FOUND'),
            "quantidade" => 1
        );
    }

    $data[]['chart_title'] = trans('SCHEDULED_X_WORKERS', '', 1);
    // IMPORTANT, output to json
    echo json_encode($data);
} catch (Exception $e) {
    logDatabaseError($e, __METHOD__);
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
?>
