<?php
require_once  __DIR__ . "/" . "../../includes/safe_session.php";
require_once (__DIR__ . "/" . "../../includes/classes/ConnectPDO.php");
use includes\classes\ConnectPDO;
header('Content-Type: application/json; charset=utf-8');
if ($_SESSION['s_logado'] != 1 || $_SESSION['s_nivel'] != 1) {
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

try {
    $sql = "SELECT n.nivel_nome nivel, count(*) quantidade
            FROM usuarios u, nivel n WHERE u.nivel = n.nivel_cod 
            GROUP by nivel_nome, nivel";

    $sql = $conn->prepare($sql);
    $sql->execute();
    $data = array();

    foreach ($sql->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $data[] = $row;
    }

    echo json_encode($data);
} catch (PDOException $e) {
    logDatabaseError($e, __METHOD__);
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
?>
