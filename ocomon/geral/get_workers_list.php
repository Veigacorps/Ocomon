<?php
require_once  __DIR__ . "/" . "../../includes/safe_session.php";
require_once (__DIR__ . "/" . "../../includes/classes/ConnectPDO.php");
use includes\classes\ConnectPDO;
header('Content-Type: application/json; charset=utf-8');
if ($_SESSION['s_logado'] != 1 || ($_SESSION['s_nivel'] != 1 && $_SESSION['s_nivel'] != 2)) {
    exit;
}
/* Funcionários não tem acesso */
if (!$_SESSION['s_can_route']) {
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

$dataPost['area'] = treatArrayKeyValue($post, 'area', 'int');

$dataPost['main_work_setted'] = treatArrayKeyValue($post, 'main_work_setted', 'int');
$dataPost['fromMenu'] = (isset($post['fromMenu']) && $post['fromMenu'] == 1 ? 1 : 0);

/**
 * Se a chamada for feita por meio do menu, avaliar o nível do usuário: 
 * Se for nível 1, carregar todos os usuários de nível de operação e que podem receber encaminhamentos de outros usuários
 * Se for nível 2, carregar apenas os usuários pertencentes às mesmas áreas que o usuário logado e que também possam receber
 * encaminhamentos de outros usuários
 */
$logged_areas = explode(',', $_SESSION['s_uareas']);

if ($dataPost['fromMenu']) {
    if ($_SESSION['s_nivel'] == 1) {
        $users = getUsersBySetOfAreas($conn, [], false, null, true, [1,2]);
    } else {
        $users = getUsersBySetOfAreas($conn, $logged_areas, false, null, true, [1,2]);
    }
} elseif (!empty($dataPost['area'])) {
    $users = getUsersBySetOfAreas($conn, [$dataPost['area']], false, null, true, [1,2]);

} else {
    $users = getUsersBySetOfAreas($conn, $logged_areas, false, null, true, [1,2]);
}

$data = array();

$i = 0;
foreach ($users as $row) {
    
    if (empty($dataPost['main_work_setted'])) {

        $data[$i]['user_id'] = $row['user_id'];
        $data[$i]['nome'] = $row['nome'];
        $data[$i]['textcolor'] = $row['user_textcolor'] ?? '#FFFFFF';
        $data[$i]['bgcolor'] = $row['user_bgcolor'] ?? '#2B414B';
    
    } elseif ($dataPost['main_work_setted'] != $row['user_id']) {

        $data[$i]['user_id'] = $row['user_id'];
        $data[$i]['nome'] = $row['nome'];
        $data[$i]['textcolor'] = $row['user_textcolor'] ?? '#FFFFFF';
        $data[$i]['bgcolor'] = $row['user_bgcolor'] ?? '#2B414B';
    }
    $i++;
}

echo json_encode($data);

?>
