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

//Todas as áreas que o usuário percente
$uareas = $_SESSION['s_uareas'];
$uareasValues = explode(',', $uareas);
$placeholdersAreas = createPlaceholders($uareasValues);


$sql = "SELECT contato_email 
        FROM ocorrencias 
        WHERE sistema IN ({$placeholdersAreas}) AND 
            contato_email IS NOT NULL AND contato_email <> '' AND 
            data_abertura > date_sub(CURRENT_DATE,	INTERVAL 1 month)
            GROUP BY contato_email 
            ORDER BY contato_email";        
$sql = $conn->prepare($sql);
$sql->execute($uareasValues);

$data = array();

foreach ($sql->fetchAll() as $row) {
    $data[] = $row;
}

echo json_encode($data);

?>
