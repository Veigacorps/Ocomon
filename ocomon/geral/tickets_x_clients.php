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


$params = [];
$params = [...$clientValues, ...$areasValues];



try {
    /* Total de ocorrências agrupadas por cliente */
    $sql = "SELECT cl.nickname cliente, count(o.client) AS quantidade 
            FROM clients cl, status s, ocorrencias o, usuarios ua 
            WHERE 
                cl.id = o.client AND
                s.stat_id = o.status AND s.stat_painel NOT IN (3) 
                AND s.stat_ignored <> 1 
                AND o.aberto_por = ua.user_id 
                {$qry_filter_clients}
                {$qry_filter_areas}
            GROUP BY cliente ORDER BY quantidade DESC";
    $sql = $conn->prepare($sql);
    $sql->execute($params);


    /* Total de ocorrências sem definição de cliente */
    $labelClientNull = trans('CLIENT_NULL');
    $sqlClientNull = "SELECT 
                        count(o.numero) AS quantidade 
                    FROM 
                        `status` s, ocorrencias o, usuarios ua 
                    WHERE 
                        o.client IS null AND
                        s.stat_id = o.status AND s.stat_painel NOT IN (3) AND
                        s.stat_ignored <> 1 AND
                        o.aberto_por = ua.user_id 
                        {$qry_filter_clients}
                        {$qry_filter_areas}
                    ORDER BY quantidade DESC";
    $sqlClientNull = $conn->prepare($sqlClientNull);
    $sqlClientNull->execute($params);


    if ($sql->rowCount()) {
        $hasClient = true;
        foreach ($sql->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $data[] = $row;
        }
    }

    if ($sqlClientNull->rowCount()) {
        $totalNullClients = $sqlClientNull->fetchColumn();

        if ($totalNullClients > 0) {
            $data[] = array(
                'cliente' => $labelClientNull,
                'quantidade' => $totalNullClients
            );
        } elseif (!$hasClient) {
            $data[] = array(
                "cliente" => trans('NO_RECORDS_FOUND'),
                "quantidade" => 0
            );
        }
    }


    $data[]['chart_title'] = trans('TICKETS_BY_CLIENTS', '', 1);
    echo json_encode($data);
} catch (PDOException $e) {
    logDatabaseError($e, __METHOD__);
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    return false;
}
?>
