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


/* Filtro de seleção a partir das áreas */
if (empty($filtered_areas)) {
    if ($isAdmin) {
        $u_areas = null;
    } else {
        $u_areas = $_SESSION['s_uareas'];
    }
} else {
    $u_areas = $filtered_areas;
}

$startDate = date("Y-m-01 00:00:00");
$endDate = date("Y-m-d H:i:s");


$data = array();
$none = true;
$data['message_empty'] = "";

foreach (getTagsList($conn) as $tag) {
    $tagCount = getTagCount($conn, $tag['tag_name'], $startDate, $endDate, $u_areas, $_SESSION['requester_areas'], $filtered_clients);
    if ($tagCount) {
        $none = false;
        $data[] = ['label' => $tag['tag_name'], 'weight' => $tagCount];
    }
}

if ($none) {
    $data['message_empty'] = message('info', '', trans('NO_RECORDS_FOUND'), '', '', true);
}
$data['title'] = trans('TAGGING_CLOUD_CURRENT_MONTH');
echo json_encode($data);

?>
