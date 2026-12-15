<?php
require_once  __DIR__ . "/" . "../../includes/safe_session.php";
require_once (__DIR__ . "/" . "../../includes/classes/ConnectPDO.php");
use includes\classes\ConnectPDO;
header('Content-Type: application/json; charset=utf-8');
if ($_SESSION['s_logado'] != 1 || ($_SESSION['s_nivel'] != 1 && $_SESSION['s_nivel'] != 2)) {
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

$model_id = treatArrayKeyValue($post, 'model_id', 'int');

if (empty($model_id)) {
    $data['success'] = false; 
    $data['message'] = message('info', 'Ooops!', trans('MSG_ERROR_LOAD_CONFIG_MODEL'), '');
    echo json_encode($data);
    return;
}

$sql = "SELECT * FROM moldes WHERE mold_marca = :model_id ";

try {
    $res = $conn->prepare($sql);
    $res->execute(array(':model_id' => $model_id));
}
catch (\Exception $e) {
    logDatabaseError($e, __METHOD__);
    $data['exception'] .= "<hr>" . $e->getMessage();
    $data['success'] = false; 
    $data['message'] = message('warning', 'Ooops!', trans('SOME_ERROR_DONT_PROCEED'), '');
    echo json_encode($data);
    return;
}

if (!$res->rowCount()) {
    $data['success'] = false; 
    $data['message'] = message('info', 'Ooops!', trans('MSG_ERROR_LOAD_CONFIG_MODEL'), '');
    echo json_encode($data);
    return;
}

$row = $res->fetch();
$data = $row;

$data['success'] = true; 
$data['message'] = ""; 

echo json_encode($data);

?>
