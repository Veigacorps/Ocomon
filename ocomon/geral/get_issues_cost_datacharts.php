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


$post = (isset($_POST) ? $_POST : []);

$issueID = treatArrayKeyValue($post, 'issueID', 'int');
if (empty($issueID)) {
    exit;
}


$config = getConfig($conn);
$costField = (int)$config['tickets_cost_field'];
$idPrefix = 'issue_';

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



$dates = [];
$datesBegin = [];
$datesEnd = [];
$months = [];
$areas = [];
$data = [];

// Peíodos anteriores
$dates = getMonthRangesUpToNow2('P11M', 'P3M');
$datesBegin = $dates['begin'];
$datesEnd = $dates['end'];
$months = $dates['periodLabel'];
$intervalLabel = $dates['intervalLabel'];
if (!empty($intervalLabel)) {
    $intervalLabel = " (" . $intervalLabel .")";
}

/* PRIMEIRO BUSCO AS AREAS ENVOLVIDAS NA CONSULTA */
$areasTerms = "";
if ($_SESSION['requester_areas']) {
    if (!$isAdmin) {

        $uareasValues = explode(',' , $_SESSION['s_uareas']);
        $placeholdersUareas = createPlaceholders($uareasValues);
        
        $areasTerms = " AND s.sis_id IN ({$placeholdersUareas})";
    }
    
} else {
    if (!$isAdmin) {
        $uareasValues = explode(',' , $_SESSION['s_uareas']);
        $placeholdersUareas = createPlaceholders($uareasValues);

        $areasTerms = " AND s.sis_atende = 1 AND s.sis_id IN ({$placeholdersUareas})";
    }
}

try {
    $i = 0;
    foreach ($datesBegin as $dateStart) {

        try {    
            $sqlEach = "SELECT
                SUM(CAST(REPLACE(REPLACE(tcf.cfield_value, '.', ''), ',', '.') AS DECIMAL(10,2))) as total
            FROM
                ocorrencias o,
                sistemas s,
                `status` st, usuarios ua, 
                tickets_x_cfields tcf
            WHERE 
                s.sis_id = {$aliasAreasFilter} AND 

                o.problema = ? AND

                o.aberto_por = ua.user_id AND 
                o.status = st.stat_id AND 
                st.stat_ignored <> 1 AND 
                o.numero = tcf.ticket AND
                tcf.cfield_id = ? AND

                o.data_abertura >= ? AND
                o.data_abertura <= ? AND

                (o.authorization_status <> 3 OR o.authorization_status IS NULL)
                {$qry_filter_clients}
                {$qry_filter_areas}
                {$areasTerms}

            ";
            $fullParams = [];
            $blockParams = [];
            $blockParams[] = $issueID;
            $blockParams[] = $costField;
            $blockParams[] = $dateStart;
            $blockParams[] = $datesEnd[$i];

            $fullParams = array_merge($blockParams, $clientValues, $areasValues, $uareasValues);

            $resultEach = $conn->prepare($sqlEach);
            $resultEach->execute($fullParams);
            $countResults = $resultEach->rowCount();

            if ($countResults) {
                foreach ($resultEach->fetchAll() as $rowEach) {

                    $data[$i]['mes'] = $months[$i];
                    $data[$i]['total'] = $rowEach['total'] ?? 0;
                }
            } else {
                $data[$i]['mes'] = $months[$i];
                $data[$i]['total'] = 0;
            }
        } catch (PDOException $e) {
            logDatabaseError($e, __METHOD__);
            echo json_encode(['success' => false, 'message' => $e->getMessage()]);
            return false;
        }
        $i++;
    }

    $issueInfo = getIssueById($conn, $issueID);

    $data['chart_title'] = $issueInfo['problema'] . $intervalLabel;

    echo json_encode($data);

} catch (PDOException $e) {
    logDatabaseError($e, __METHOD__);
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    return false;
}

?>
