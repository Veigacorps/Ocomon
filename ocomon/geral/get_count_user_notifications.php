<?php
require_once  __DIR__ . "/" . "../../includes/safe_session.php";
require_once (__DIR__ . "/" . "../../includes/classes/ConnectPDO.php");
use includes\classes\ConnectPDO;
header('Content-Type: application/json; charset=utf-8');
if (!array_key_exists('s_logado', $_SESSION) || $_SESSION['s_logado'] != 1) {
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
$allowTicketsDelegation = getConfigValue($conn, 'ALLOW_TICKETS_DELEGATION') ?? 0;
$canBeDelegatedUser = ($_SESSION['s_nivel'] == 3 && $allowTicketsDelegation);


$dateToday = date('Y-m-d');
$exceptions = "";
$user = (int)$_SESSION['s_uid'];

$data = array();


/** Contagem de termos para serem assinados pelo usuário */
$countTermsToSign = 0;
/** Contagem de termos para serem gerados pelo administrador que alocou ativos aos usuários */
$countTermsToGenerate = 0;
/** Contagem de chamados abertos pelo usuário e que estão aguardando aprovação */
$countTicketsToApprove = 0;
/** Contagem de chamados abertos pelo usuário e que estão aguardando autorização sobre custo */
$countTicketsToAuthorize = 0;
/** Contagem de notificações gerais sobre os chamados abertos pelo usuário */
$countTicketsNotices = 0;
/** Noficação para quando um ativo for alocado para o usuário */
$countOtherNotifications = 0;

$countTermsToSign = (hasToSignTerm($conn, $user) ? 1 : 0);

$needApproval = ($canBeDelegatedUser 
                ? userHasTicketWaitingToBeRatedWithDelegated($conn, $user) 
                : userHasTicketWaitingToBeRated($conn, $user)
            );
$countTicketsToApprove = ($needApproval ? 1 : 0);

$countTicketsNotices = getUserTicketsNotices($conn, $user, true)['notices_count'];
$countOtherNotifications = count(getUnreadUserNotifications($conn, $user));

// var_dump([
//     'countTermsToSign' => $countTermsToSign,
//     'countTicketsNotices' => $countTicketsNotices,
//     'countTermsToGenerate' => $countTermsToGenerate,
//     'countTicketsToApprove' => $countTicketsToApprove,
//     'countTicketsToAuthorize' => $countTicketsToAuthorize
// ]);


$data['notices_count'] =    $countTicketsNotices + 
                            $countTermsToSign + 
                            $countTermsToGenerate + 
                            $countTicketsToApprove + 
                            $countTicketsToAuthorize +
                            $countOtherNotifications;

echo json_encode($data);

?>
