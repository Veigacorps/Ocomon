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

$probId = treatArrayKeyValue($post, 'prob_id', 'int');

if (empty($probId)) {
    echo json_encode(['description' => '']);
    return;
}

$script = "";
$issue = issueDescription($conn, $probId);

$hasScript = issueHasScript($conn, $probId);
$enduser = issueHasEnduserScript($conn, $probId);

if (($_SESSION['s_nivel'] < 3 && $hasScript) || ($enduser)) {
    $script = "<hr><p class='text-success'><a onClick=\"popup('../../admin/geral/scripts_documentation.php?action=endview&prob=".$probId."')\"><br /><i class='far fa-hand-point-right'></i>&nbsp;".trans('TIPS')."</a></p>";

    $script = "";
}


if (empty($issue) && !$hasScript) {
    echo json_encode(['description' => '']);
    return;
}

$message = $issue . $script;

$message = message('info', trans('TYPE_OF_ISSUE_INDICATED_TO'), $message, '', '', true, 'far fa-lightbulb');

$data = array();

$data['description'] = $message;

echo json_encode($data);

?>
