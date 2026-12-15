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

//Todas AS áreas que o usuário percente
$uareas = $_SESSION['s_uareas'];


$post = $_POST;

$worker_id = treatArrayKeyValue($post, 'worker_id', 'int');
$client = treatArrayKeyValue($post, 'client', 'int');
$area = treatArrayKeyValue($post, 'area', 'int');
$start = treatArrayKeyValue($post, 'start');
$end = treatArrayKeyValue($post, 'end');

$dateRangeParams = [];
$dateRangeParams[] = $start;
$dateRangeParams[] = $end;


if ($_SESSION['s_can_route'] != 1 && !$isAdmin) {
    $worker_id = $_SESSION['s_uid'];
}


/**
* Áreas de atendimento
*/

$sqlFilterAreas = "";
$areasParams = [];
if (!empty($area)) {
    $sqlFilterAreas = " AND o.sistema = ? ";
    $areasParams[] = $area;
}
$userAreas = explode(',', $_SESSION['s_uareas']);
$areaFilter = buildAreaFilter($area, $userAreas, $isAdmin, "a");
if (!$areaFilter['authorized']) {
    echo message('danger', 'Ooops!', trans('SOME_ERROR_DONT_PROCEED'), '');
    return false;
}
/* Atribui os resultados validados para a injeção na query final via PDO */
$sqlFilterAreas .= $areaFilter['sql'];
$areasParams  = array_merge($areasParams, $areaFilter['params']);
/** Final do bloco referente às áreas de atendimento */


$sqlWorker = "";
$workerParam = [];

$left_join = "";
if (!empty($worker_id)) {
    $sqlWorker = " AND txw.user_id = ? ";
    $workerParam[] = $worker_id;
    $left_join = " LEFT JOIN ticket_x_workers AS txw ON txw.ticket = o.numero ";
}

$sqlClient = "";
$clientParams = [];
if (!empty($client)) {
    $sqlClient = " AND o.client = ? ";
    $clientParams[] = $client;
}

$sql = "SELECT 
    o.numero, 
    o.descricao, 
    o.data_abertura,
    o.oco_scheduled_to, 
    o.contato, 
    o.is_purified,
    c.nickname as cliente,
    u.nome AS operador,
    ua.nome AS aberto_por,
    st.status `status`,
    l.local, 
    p.problema,
    a.sistema AS area_atendimento,
    asol.sistema AS area_solicitante, 
    mainw.user_textcolor mainworker_textcolor, mainw.user_bgcolor mainworker_bgcolor
    FROM 
    ocorrencias o 
        LEFT JOIN clients AS c ON c.id = o.client
        LEFT JOIN sistemas AS a ON a.sis_id = o.sistema
        LEFT JOIN localizacao AS l ON l.loc_id = o.local
        LEFT JOIN usuarios AS u ON u.user_id = o.operador
        LEFT JOIN usuarios AS ua ON ua.user_id = o.aberto_por
        LEFT JOIN sistemas AS asol ON asol.sis_id = ua.AREA
        LEFT JOIN `status` AS st ON st.stat_id = o.status
        LEFT JOIN problemas AS p ON p.prob_id = o.problema
        LEFT JOIN tickets_extended te ON te.ticket = o.numero
        LEFT JOIN usuarios mainw on mainw.user_id = te.main_worker
        {$left_join}
    WHERE 
    st.stat_ignored <> 1 AND 
    o.oco_scheduled = 1 AND 
    o.oco_scheduled_to >= ? AND 
    o.oco_scheduled_to <= ? 
    {$sqlWorker}
    {$sqlClient}
    {$sqlFilterAreas}
    ";

$params = array_merge($dateRangeParams, $workerParam, $clientParams, $areasParams);

try {
    $res = $conn->prepare($sql);
    $res->execute($params);
}
catch (\Exception $e) {
    logDatabaseError($e, __METHOD__);
    // pdoDebug(DEBUG_MODE, $e, $sql);
    return;
}



$data = array();

$i = 0;
foreach ($res->fetchAll() AS $row) {

    if (!empty($worker_id)) {
        $data[$i]['textColor'] = $row['mainworker_textcolor'];
        $data[$i]['borderColor'] = 'white';
        $data[$i]['backgroundColor'] = $row['mainworker_bgcolor'];
    } else {
        $data[$i]['textColor'] = $post['color'];
        $data[$i]['borderColor'] = $post['borderColor'];
        $data[$i]['backgroundColor'] = $post['bgColor'];
    }
    
    $data[$i]['id'] = (int)$row['numero'];
    // $data[$i]['title'] = truncateText(noHtml($row['descricao']), 100);
    // $data[$i]['title'] = noHtml($row['descricao']);
    $data[$i]['title'] = noHtml($row['numero']);
    
    $texto = getCleanHtmlText($row['descricao'], $row['is_purified']);
    $data[$i]['descricao'] = getPlainText($texto) ?? '';
    
    $data[$i]['start'] = $row['oco_scheduled_to'];
    $data[$i]['url'] = getGlobalUri($conn, $row['numero']);
    $data[$i]['contato'] = $row['contato'] ?? '';
    $data[$i]['cliente'] = $row['cliente'] ?? '';
    $data[$i]['status'] = $row['status'];
    $data[$i]['operador'] = $row['operador'];
    $data[$i]['aberto_por'] = $row['aberto_por'];
    $data[$i]['departamento'] = $row['local'] ?? '';
    $data[$i]['problema'] = $row['problema'] ?? '';
    $data[$i]['area_atendimento'] = $row['area_atendimento'] ?? '';
    $data[$i]['area_solicitante'] = $row['area_solicitante'];
    $data[$i]['data_abertura'] = dateScreen($row['data_abertura']);
    $data[$i]['oco_scheduled_to'] = dateScreen($row['oco_scheduled_to']);
    $data[$i]['data_fechamento'] = '';
    // $data[$i]['start_date'] = $post['start'];

    $workersList = "";
    $data[$i]['funcionarios'] = $workersList;
    if (!empty($ticketWorkers = getTicketWorkers($conn, $row['numero']))) {
        foreach ($ticketWorkers as $worker) {
            if (strlen((string)$workersList)) 
                $workersList .= ", ";
            $workersList .= $worker['nome'];
        }
        $data[$i]['funcionarios'] = $workersList;
    }

    $i++;
    // $data[] = $row;
}

echo json_encode($data);

?>
