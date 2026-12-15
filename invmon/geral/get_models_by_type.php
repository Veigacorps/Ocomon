<?php
require_once  __DIR__ . "/" . "../../includes/safe_session.php";
require_once (__DIR__ . "/" . "../../includes/classes/ConnectPDO.php");
use includes\classes\ConnectPDO;
header('Content-Type: application/json; charset=utf-8');
if ($_SESSION['s_logado'] != 1 || ($_SESSION['s_nivel'] > 2)) {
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

$post = $_POST;

$params = [];
$terms = "";

$type = treatArrayKeyValue($post, 'type', 'int');
if (!empty($type)) {
    $terms .= " AND mdit_tipo = ? ";
    $params[] = $type;
}

$sql = "SELECT * FROM modelos_itens m LEFT JOIN fabricantes f ON m.mdit_manufacturer = f.fab_cod WHERE 1 = 1 {$terms}";
$sql .= " ORDER BY fab_nome, mdit_fabricante, mdit_desc, mdit_desc_capacidade";

$res = $conn->prepare($sql);
$res->execute($params);

$data = array();

foreach ($res->fetchAll() as $row) {
    $data[] = $row;
}

echo json_encode($data);

?>
