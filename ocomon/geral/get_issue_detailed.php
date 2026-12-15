<?php
require_once  __DIR__ . "/" . "../../includes/safe_session.php";
require_once (__DIR__ . "/" . "../../includes/classes/ConnectPDO.php");
use includes\classes\ConnectPDO;
header('Content-Type: application/json; charset=utf-8');
if ($_SESSION['s_logado'] != 1 || ($_SESSION['s_nivel'] > 3)) {
    return;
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

$post = $_POST;
$data = array();

$issue_selected = treatArrayKeyValue($post, 'issue_selected', 'int');

if (empty($issue_selected)) {
    echo json_encode([]);
    return;
}

$area = treatArrayKeyValue($post, 'area', 'int');
$issues = getIssueDetailed($conn, $issue_selected, $area);

if (empty($issues)) {
    echo json_encode([]);
    return;
}


foreach ($issues as $key => $issue) {
    $issue['slas_tempo_formatado'] = (!empty($issue['slas_tempo']) ? slaTimeFormatter($issue['slas_tempo']) : trans('NOT_DEFINED'));
    $data[$key] = $issue;
}

echo json_encode($data);

?>
