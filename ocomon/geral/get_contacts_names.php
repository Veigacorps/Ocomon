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
$areasValues = explode(',', $uareas);
$placeholdersAreas = createPlaceholders($areasValues);

// $sql = "SELECT contato FROM ocorrencias WHERE sistema in (" . $uareas . ") GROUP BY contato ORDER BY contato";
$sql = "SELECT trim(contato) as contato 
        FROM ocorrencias 
        WHERE sistema IN ({$placeholdersAreas}) AND 
            char_length(trim(contato)) > 12 AND
            data_abertura > date_sub(CURRENT_DATE,	INTERVAL 1 month)
            GROUP BY trim(contato)
            ORDER BY contato";

$sql = $conn->prepare($sql);
$sql->execute($areasValues);

$data = array();

foreach ($sql->fetchAll() as $row) {
    $data[] = $row;
}
echo json_encode($data);

?>
