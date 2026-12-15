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
require_once __DIR__ . "/" . "../../includes/functions/reminder_functions.php";
require_once __DIR__ . "/" . "../../includes/functions/ticket_delegate_functions.php";

use includes\classes\AuthNew;
$auth = new AuthNew($_SESSION['s_logado'], $_SESSION['s_nivel'], 3, null, 'OR', 1);


use includes\classes\ConnectPDO;
$conn = ConnectPDO::getInstance();

$isDelegatedUser = false;
$allowTicketsDelegation = getConfigValue($conn, 'ALLOW_TICKETS_DELEGATION') ?? 0;
$canBeDelegatedUser = ($_SESSION['s_nivel'] == 3 && $allowTicketsDelegation);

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



try {
    /* Testar se o usuário tem acesso ao ticket */
    $ticket = treatArrayKeyValue($_REQUEST, 'ticket_id', 'int');
    $ticketData = getTicketData($conn, $ticket);
    if (empty($ticketData)) {
        return $response;
    }

    $isDelegatedUser = ($canBeDelegatedUser && isUserCoAuthorForTicket($conn, $_SESSION['s_uid'], $ticket));

    $uareas = explode(',', (string)$_SESSION['s_uareas']);
    $openerData = getUserInfo($conn, $ticketData['aberto_por']);

    $isAdmin = $_SESSION['s_nivel'] == 1;

    $isOperator = $_SESSION['s_nivel'] == 2;
    $allowedOperator = ($isOperator && in_array($ticketData['sistema'], $uareas));

    $isRequester = $ticketData['aberto_por'] == $_SESSION['s_uid'];
    $isRegistrationUser = $_SESSION['s_uid'] == $ticketData['registration_operator'];

    $managebleAreas = getManagedAreasByUser($conn, $_SESSION['s_uid']);
    $managebleAreas = array_column($managebleAreas, 'sis_id');
    $isAreaAdmin = in_array($openerData['area_id'], $managebleAreas);


    /* Ver regras para testar se o usuário tem, de fato, acesso ao ticket para poder adicionar lembretes */
    if (!$isAdmin && !$isRequester && !$isAreaAdmin && !$isRegistrationUser && !$allowedOperator && !$isDelegatedUser) {
        
        // throw new \Exception('You do not have permission to add reminders to this ticket.');
        $response['success'] = false;
        $response['message'] = 'You do not have permission to add reminders to this ticket.';
        $response['status'] = 'error';
        echo json_encode($response);
        exit;
    }
    /* Final de testar se o usuário tem, de fato, acesso ao ticket */



// try {
    // Validação básica de autenticação
    if (!isset($_SESSION['s_uid']) || !$_SESSION['s_uid']) {
        throw new \Exception('Unauthorized access.');
    }

    $loggedUserId = (int) $_SESSION['s_uid'];
    

    // Identifica a ação solicitada (GET ou POST)
    $action = $_REQUEST['action'] ?? '';

    switch ($action) {
        case 'list':
            $ticketId = treatArrayKeyValue($_GET, 'ticket_id', 'int');
            
            if (!$ticketId) {
                throw new \Exception('Invalid Ticket ID.');
            }

            $reminders = getTicketRemindersByUser($conn, $ticketId, $loggedUserId);
            $response['success'] = true;

            /* Formatar a data em $reminders['reminder_date'] */
            foreach ($reminders as $key => $reminder) {
                $reminders[$key]['reminder_date'] = date('d/m/Y H:i', strtotime($reminder['reminder_date']));
            }


            $response['data'] = $reminders;
            $response['message'] = 'Reminders loaded successfully.';
            break;

        case 'save':
            
            $ticketId     = treatArrayKeyValue($_POST, 'ticket_id', 'int');
            $reminderId   = treatArrayKeyValue($_POST, 'reminder_id', 'int');
            $reminderDate = treatArrayKeyValue($_POST, 'reminder_date');
            $rawText      = treatArrayKeyValue($_POST, 'reminder_text') ?? '';

            if (!$ticketId || empty($reminderDate) || empty($rawText)) {
                throw new \Exception('Missing required fields.');
            }

            $reminderDate = (isValidDate($reminderDate, 'd/m/Y H:i')) ? dateDb($reminderDate) : throw new \Exception('Invalid date format.');
            /* $reminderDate não pode ser menor do que o momento atual */
            if ($reminderDate < date('Y-m-d H:i')) {

                $response['data'] = [];
                $response['data']['field_id'] = 'reminderDate';
                $response['message'] = trans('DATE_NEEDS_TO_BE_IN_FUTURE');
                $response['status'] = 'error';
                $response['success'] = false;
                echo json_encode($response);
                exit;
                // throw new \Exception('Reminder date cannot be in the past.');
            }


            // --- ETAPA DE HIGIENIZAÇÃO (SANITIZATION) ---
            
            // Opção 1: Sanitização nativa estrita (para textos puros, sem HTML)
            $cleanText = strip_tags($rawText);
            $cleanText = htmlspecialchars($cleanText, ENT_QUOTES, 'UTF-8');

            // Opção 2: Sanitização avançada permitindo HTML seguro (ex: se usar Rich Text nos lembretes)
            /*
            $config = HTMLPurifier_Config::createDefault();
            $config->set('HTML.Allowed', 'b,strong,i,em,u,a[href|title]');
            $purifier = new HTMLPurifier($config);
            $cleanText = $purifier->purify($rawText);
            */

            // Gravação ou Atualização
            if ($reminderId) {
                $saved = updateTicketReminder($conn, $reminderId, $loggedUserId, $reminderDate, $cleanText);
                $actionMessage = trans('MSG_SUCCESS_EDIT');
            } else {
                $saved = createTicketReminder($conn, $ticketId, $loggedUserId, $reminderDate, $cleanText);
                $actionMessage = trans('MSG_SUCCESS_INSERT');
            }

            if (!$saved) {
                throw new \Exception('Failed to save the reminder in the database.');
            }

            $response['success'] = true;
            $response['message'] = $actionMessage;
            break;

        case 'delete':
            $reminderId = treatArrayKeyValue($_POST, 'reminder_id', 'int');
            
            if (!$reminderId) {
                throw new \Exception('Invalid Reminder ID.');
            }


            $deleted = deleteTicketReminder($conn, $reminderId, $loggedUserId);

            if (!$deleted) {
                throw new \Exception('Failed to delete the reminder or unauthorized.');
            }

            $response['success'] = true;
            $response['message'] = trans('OK_DEL');
            break;

        default:
            throw new \Exception('Unknown action.');
    }

} catch (\Exception $e) {
    // Log do erro real no servidor para auditoria
    error_log("Reminder API Error [User ID: " . ($_SESSION['s_uid'] ?? 'Guest') . "]: " . $e->getMessage());
    
    // Retorno de erro genérico ou específico para o frontend
    $response['success'] = false;
    $response['message'] = $e->getMessage();
}

// Retorna o JSON para o Ajax
echo json_encode($response);
exit;
