<?php require_once  __DIR__ . "/" . "../../includes/safe_session.php";
/*      Copyright 2026 Flávio Ribeiro

        This file is part of OCOMON.

        OCOMON is free software; you can redistribute it and/or modify
        it under the terms of the GNU General Public License as published by
        the Free Software Foundation; either version 3 of the License, or
        (at your option) any later version.
        OCOMON is distributed in the hope that it will be useful,
        but WITHOUT ANY WARRANTY; without even the implied warranty of
        MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
        GNU General Public License for more details.

        You should have received a copy of the GNU General Public License
        along with Foobar; if not, write to the Free Software
        Foundation, Inc., 59 Temple Place, Suite 330, Boston, MA  02111-1307  USA
*/
header('Content-Type: application/json; charset=utf-8');
if (!isset($_SESSION['s_logado']) || $_SESSION['s_logado'] == 0) {
    $_SESSION['session_expired'] = 1;
    echo "<script>top.window.location = '../../index.php'</script>";
    exit;
}

require_once __DIR__ . "/" . "../../includes/classes/ConnectPDO.php";
require_once __DIR__ . "/" . "../../includes/functions/ticket_delegate_functions.php";

use includes\classes\AuthNew;
$auth = new AuthNew($_SESSION['s_logado'], $_SESSION['s_nivel'], 3, null, 'OR', 1);


use includes\classes\ConnectPDO;
$conn = ConnectPDO::getInstance();

$response = [
    'success' => false,
    'message' => 'Invalid request.',
    'data'    => []
];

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


$action = treatArrayKeyValue($_POST, 'action');
$ticketId = treatArrayKeyValue($_POST, 'ticket_id', 'int');

if (empty($action) || empty($ticketId)) {
    echo json_encode(['success' => false, 'message' => 'Missing required parameters.']);
    exit;
}
$delegatedTo = treatArrayKeyValue($_POST, 'delegated_to', 'int');
$delegatedBy = (int) $_SESSION['s_uid']; 


$ticketData = getTicketData($conn, $ticketId);
if (empty($ticketData)) {
    echo json_encode($response);
    exit;
}

$isRequester = $ticketData['aberto_por'] == $_SESSION['s_uid'];
$uareas = explode(',', (string)$_SESSION['s_uareas']);
$openerData = getUserInfo($conn, $ticketData['aberto_por'], '', ['u.nome', 'u.AREA as area_id', 'u.user_department']);

$delegatedToData = ($delegatedTo ? getUserInfo($conn, $delegatedTo, '', ['u.nome']) : []);
$delegatedToName = $delegatedToData['nome'] ?? '';


$managebleAreas = getManagedAreasByUser($conn, $_SESSION['s_uid']);
$managebleAreas = array_column($managebleAreas, 'sis_id');
$isAreaAdmin = in_array($openerData['area_id'], $managebleAreas);

/* Regra para testar se o usuário pode mesmo delegar acesso ao ticket */
if (!$isRequester && !$isAreaAdmin ) {
    throw new \Exception('You do not have permission to delegate access to this ticket.');
}
/* Final de testar se o usuário tem, de fato, acesso ao ticket */


/* Padrão para ser interpretado pela área de notificações do sistema como link para o ticket */
$ticketNumberSeparator = "%tkt%{$ticketId}";
$ticketNumberLink = ': ' .$ticketNumberSeparator;

$interpolation = [
    'ticket' => $ticketId,
    'user' => $delegatedToName
];
$notificationDelegatedTo = trans('NOTIFICATION_TEXT_DELEGATED_TO', '', 0, $interpolation) . $ticketNumberLink;
$notificationDelegatedBy = trans('NOTIFICATION_TEXT_DELEGATED_BY', '', 0, $interpolation) . $ticketNumberLink;
$notificationDelegatedByManager = trans('NOTIFICATION_TEXT_DELEGATED_BY_MANAGER', '', 0, $interpolation) . $ticketNumberLink;
$notificationRevokeDelegationTo = trans('NOTIFICATION_TEXT_REVOKE_DELEGATION_TO', '', 0, $interpolation);
$notificationRevokeDelegationBy = trans('NOTIFICATION_TEXT_REVOKE_DELEGATION_BY', '', 0, $interpolation) . $ticketNumberLink;




$departmentId = (int) $openerData['user_department'];
$areaId = (int) $openerData['area_id'];

try {
    switch ($action) {
        
        case 'load_data':
            // Recupera o autor original do ticket (necessário para excluir da lista de elegíveis)
            // Assumindo que você tenha uma função getTicketAuthorId()
            $originalRequesterId = $ticketData['aberto_por']; 

            $eligibleUsers = getEligibleUsersForDelegation($conn, $ticketId);
            $coAuthors = getTicketCoAuthors($conn, $ticketId);
            
            $response = [
                'success' => true,
                'eligible_users' => $eligibleUsers,
                'co_authors' => $coAuthors
            ];
            break;

        case 'delegate':
            if (!$delegatedTo) {
                $response['success'] = false;
                $response['message'] = 'Invalid user selected for delegation.';
                break;
            }
            /* Mais uma checagem: testa se o usuário selecionado pode realmente ser delegado para o ticket */
            if (!isUserElegibleToBeDelegated($conn, $delegatedTo, $ticketId)) {
                $response['success'] = false;
                $response['message'] = 'Selected user is not eligible to be delegated.';
                break;
            }

            if (delegateTicketAccess($conn, $ticketId, $delegatedTo, $delegatedBy)) {
                
                /* Notificar o usuário delegado sobre a delegação de acesso */
                $sentNotification = setUserNotification($conn, $delegatedTo, 2, $notificationDelegatedTo, $delegatedBy);
                if (!$sentNotification) {
                    error_log("Failed to send notification to user: " . $delegatedTo);
                }

                /* Notificação para o solicitate original sobre a delegação feita por um gestor */
                if ($delegatedBy != $ticketData['aberto_por']) {
                    $sentNotification = setUserNotification($conn, $ticketData['aberto_por'], 2, $notificationDelegatedByManager, $delegatedBy);
                    if (!$sentNotification) {
                        error_log("Failed to send notification to user: " . $ticketData['aberto_por']);
                    }
                }

                /* Notificar o próprio usuário delegante sobre a delegação de acesso */
                $sentNotification = setUserNotification($conn, $delegatedBy, 2, $notificationDelegatedBy, $delegatedBy);
                if (!$sentNotification) {
                    error_log("Failed to send notification to user: " . $delegatedBy);
                }
            
                $response = [
                    'success' => true, 
                    'message' => 'Access successfully delegated.'
                ];
            } else {
                $response['message'] = 'Failed to delegate access or user already has access.';
            }
            break;

        case 'revoke':
            if (!$delegatedTo) {
                $response['message'] = 'Invalid user selected for revocation.';
                break;
            }

            if (revokeTicketAccess($conn, $ticketId, $delegatedTo)) {
                

                $sentNotification = setUserNotification($conn, $delegatedBy, 2, $notificationRevokeDelegationBy, $delegatedBy);
                if (!$sentNotification) {
                    error_log("Failed to send notification to user: " . $delegatedBy);
                }


                $sentNotification = setUserNotification($conn, $delegatedTo, 2, $notificationRevokeDelegationTo, $delegatedBy);
                if (!$sentNotification) {
                    error_log("Failed to send notification to user: " . $delegatedTo);
                }
            
                $response = [
                    'success' => true, 
                    'message' => 'Access successfully revoked.'
                ];
            } else {
                $response['message'] = 'Failed to revoke access.';
            }
            break;
    }
} catch (Exception $e) {
    // Log do erro interno
    error_log("Delegation Process Error: " . $e->getMessage());
    $response = ['success' => false, 'message' => 'An internal server error occurred.'];
}

// 8. Output Result
echo json_encode($response);
