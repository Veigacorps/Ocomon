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

$realIssueData = [];
$data = [];
$prob_area_data = [];
$terms = "";
$exception = "";

$real_issue_id = treatArrayKeyValue($post, 'real_issue_id', 'int');
$area = treatArrayKeyValue($post, 'area', 'int');

if (!empty($real_issue_id)) {
    /* o código específico - que será do radio_prob */

    $realIssueData = getIssueById($conn, $real_issue_id);

    if (count($realIssueData)) {
        
        /* Pego o nome do tipo de problema */
        $issue_name = $realIssueData['problema'];
        $areaHasIssueName = areaHasIssueName($conn, $area, $real_issue_id);
        $issueFreeFromArea = issueFreeFromArea($conn, $real_issue_id);

        
        if ($areaHasIssueName || $issueFreeFromArea) {
            $data[] = [
                'prob_id' => $realIssueData['prob_id'], 
                'prob_area' => $realIssueData['prob_area'],
                'prob_descricao' => $realIssueData['prob_descricao'],
                'problema' => $realIssueData['problema']
            ];
        }
    }
}

$issues = getIssuesByArea4($conn, false, $area, 0);

foreach ($issues as $issue) {

    if (!empty($realIssueData)) {
        if ($issue['problema'] != $issue_name)
            $data[] = $issue;
    } else {
        $data[] = $issue;
    }
}

/* Ordenação do array de acordo com a chave "problema" */
usort($data, function ($item1, $item2) {
    return $item1['problema'] <=> $item2['problema'];
});


echo json_encode($data);

?>
