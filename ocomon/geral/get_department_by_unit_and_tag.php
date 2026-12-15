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

$unit = treatArrayKeyValue($post, 'unit', 'int');
$tag = treatArrayKeyValue($post, 'tag', 'int');

if (empty($unit) || empty($tag)) {
    echo json_encode(['department' => '']);
    return;
}

$department = getDepartmentByUnitAndTag($conn, $unit, $tag);

if (empty($department)) {
    echo json_encode(['department' => '']);
    return;
}

echo json_encode(['department' => $department]);

?>
