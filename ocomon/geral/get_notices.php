<?php
require_once  __DIR__ . "/" . "../../includes/safe_session.php";
require_once (__DIR__ . "/" . "../../includes/classes/ConnectPDO.php");
use includes\classes\ConnectPDO;

header('Content-Type: application/json; charset=utf-8');
if ($_SESSION['s_logado'] != 1) {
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

$isAdmin = $_SESSION['s_nivel'] == 1;
$isRequester = $_SESSION['s_nivel'] == 3;

$dateToday = date('Y-m-d');

$exceptions = "";
$user = $_SESSION['s_uid'];
$uareas = explode(',', $_SESSION['s_uareas']);
$today = date('Y-m-d');

$sent = false;
$notice_id = [];

$data = array();

foreach ($uareas as $uarea) {

        

    try {
        $blockParams = [];

        if ($isAdmin) {
            $terms = "";
        } elseif ($isRequester) {
            $terms = " AND ((FIND_IN_SET( ? , area) > 0) ) ";
        } else {
            $terms = " AND ((FIND_IN_SET( ? , area) > 0) OR area = -1 OR area IS NULL) ";
        }

        $sql = "SELECT *, DATE_FORMAT(`data`, '%d/%m/%Y %T') as formatted_date  
        FROM 
            avisos 
        WHERE 
            expire_date >= ? 
            AND is_active = 1 
            {$terms} 
        ";

        $blockParams[] = $today;
        if (!$isAdmin) {
            $blockParams[] = $uarea;
        }
        $res = $conn->prepare($sql);
        $res->execute($blockParams);

        foreach ($res->fetchAll() as $row) {

            $blockParamsEach = [];

            $recorrence = ($row['is_recurrent'] ? "AND DATE_FORMAT(`last_shown`, '%Y-%m-%d') = ? " : "");

            $sql = "SELECT notice_id
                    FROM user_notices WHERE
                    notice_id = ? AND
                    user_id = ? 
                    {$recorrence}
            ";

            $blockParamsEach[] = $row['aviso_id'];
            $blockParamsEach[] = $user;

            if ($recorrence) {
                $blockParamsEach[] = $dateToday;
            }

            try {
                $result = $conn->prepare($sql);
                $result->execute($blockParamsEach);
                /* Só enviará a notificação caso já não tenha sido mostrada para o user (no dia atual?) */
                if (!$result->rowCount() && !in_array($row['aviso_id'], $notice_id)) {
                    $data[] = $row;
                    $notice_id[] = $row['aviso_id'];
                    $notice_id = array_unique($notice_id);
                }
            }
            catch (\Exception $e) {
                logDatabaseError($e, __METHOD__);
            }
        }
    }
    catch (\Exception $e) {
        logDatabaseError($e, __METHOD__);
    }

}

echo json_encode($data);

?>
