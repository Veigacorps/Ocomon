<?php
require_once  __DIR__ . "/" . "../../includes/safe_session.php";
require_once (__DIR__ . "/" . "../../includes/classes/ConnectPDO.php");
use includes\classes\ConnectPDO;
header('Content-Type: application/json; charset=utf-8');
if ($_SESSION['s_logado'] != 1 || ($_SESSION['s_nivel'] != 1)) {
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

$allowedCategories = [1,2,3,4,5,6];

if (!in_array($post['cat_type'], $allowedCategories)) {
    return;
}

$catSufix = (int)$post['cat_type'];

$sql = "SELECT * FROM prob_tipo_{$catSufix} ORDER BY probt{$catSufix}_desc";
$res = $conn->prepare($sql);
$res->execute();

foreach ($res->fetchAll() as $row) {
    $data[] = $row;
}

echo json_encode($data);

?>
