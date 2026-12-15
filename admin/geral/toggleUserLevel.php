<?php
require_once  __DIR__ . "/" . "../../includes/safe_session.php";

header('Content-Type: application/json; charset=utf-8');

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

if ($_SESSION['s_nivel_real'] == 1) {
    
    $_SESSION['s_nivel'] = ($_SESSION['s_nivel'] == 1 ? 2 : 1 );
}

$message = ($_SESSION['s_nivel'] == 1 ? trans('MSG_ADMIN_LEVEL_NAVIGATION') : trans('MSG_OPERATOR_LEVEL_NAVIGATION'));

$_SESSION['flash'] = message('success', '', $message, '');

echo json_encode(['success' => true, 'message' => $message]);
return false;
