<?php require_once  __DIR__ . "/" . "../../includes/safe_session.php";
 /*                        Copyright 2026 Flávio Ribeiro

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
require_once __DIR__ . "/" . "../../includes/classes/ConnectPDO.php";
require_once __DIR__ . "/" . "../../includes/functions/ticket_delegate_functions.php";

use OcomonApi\Support\Email;
use includes\classes\ConnectPDO;


if (!isset($_SESSION['s_nivel']) || $_SESSION['s_nivel'] > 2) {
    $_SESSION['session_expired'] = 1;
    echo "<script>top.window.location = '../../index.php'</script>";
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
$post = (isset($_POST) ? $_POST : []);

if (!isset($post['ticket'])) {
    return false;
}

$allowTicketsDelegation = getConfigValue($conn, 'ALLOW_TICKETS_DELEGATION') ?? 0;
$data = [];
$now = date('Y-m-d H:i:s');
$exception = "";
$mailNotification = "";
$data['success'] = true;
$data['message'] = "";
$author = (int)$_SESSION['s_uid'];
$current_ticket_cost = 0;

$data['ticket'] = treatArrayKeyValue($post, 'ticket', 'int');
if (empty($data['ticket'])) {
    $data['success'] = false;
    $data['message'] = message('warning', '', trans('MSG_EMPTY_DATA'), '');
    $data['field_id'] = "ticket";
    echo json_encode($data);
    return false;
}

$data['ticket_cost'] = (isset($post['ticket_cost']) && !empty($post['ticket_cost']) ? noHtml($post['ticket_cost']) : '');
$data['set_cost_entry'] = (isset($post['set_cost_entry']) && !empty($post['set_cost_entry']) ? noHtml($post['set_cost_entry']) : '');
$data['operation_type'] = 23;
$data['entry_type'] = 34;

if (empty($data['ticket_cost'])) {
    $data['success'] = false;
    $data['message'] = message('warning', '', trans('MSG_EMPTY_DATA'), '');
    $data['field_id'] = "ticket_cost";
    echo json_encode($data);
    return false;
}

if (empty($data['set_cost_entry'])) {
    $data['success'] = false;
    $data['message'] = message('warning', '', trans('MSG_EMPTY_DATA'), '');
    $data['field_id'] = "set_cost_entry";
    echo json_encode($data);
    return false;
}


$config = getConfig($conn);
$tickets_cost_field = (!empty($config['tickets_cost_field']) ? $config['tickets_cost_field'] : "");
if (empty($tickets_cost_field)) {
    return false;
}
$status_cost_updated = $config['status_cost_updated'] ?? 1;



$mailConfig = getMailConfig($conn);
$ticketData = getTicketData($conn, $data['ticket']);
if (!empty($ticketData['data_fechamento'])) {
    return false;
}

$cost_field_info = getTicketCustomFields($conn, $data['ticket'], $tickets_cost_field);
$current_ticket_cost = '0,00';
$current_ticket_cost = $cost_field_info['field_value'];

if ($current_ticket_cost == $data['ticket_cost']) {
    $data['success'] = false;
    $data['message'] = message('warning', '', trans('PRICE_WAS_NOT_CHANGED'), '');
    $data['field_id'] = "ticket_cost";
    echo json_encode($data);
    return false;
}

$changeAuthorizationStatus = false;
/* Array para a funcao recordLog */
$arrayBeforePost = [];
$arrayBeforePost['status_cod'] = $ticketData['status'];
$arrayBeforePost['authorization_status'] = $ticketData['authorization_status'];
$arrayBeforePost['authorization_author'] = $ticketData['authorization_author'];


$updateCustomField = updateOrSetTicketCustomFieldValue($conn, $data['ticket'], $tickets_cost_field, $data['ticket_cost']);

$treaterInfo = getTicketTreater($conn, $data['ticket']);
$treater = (!empty($treaterInfo) ? $treaterInfo['user_id'] : $author);


$changedStatus = false;
$afterPost = [];
if ($ticketData['authorization_status']) {
    /* Já tinha status de autorização - Remover */
    $changedStatus = true;
    $afterPost['status'] = $status_cost_updated;
    $afterPost['authorization_status'] = '0';
    $afterPost['authorization_author'] = '0';
    $operationType = $data['operation_type'];
    $sql = "UPDATE
                ocorrencias
            SET
                status = :status,
                authorization_status = null,
                authorization_author = null
            WHERE
                numero = :numero
    ";
    $res = $conn->prepare($sql);
    $res->bindValue(':numero', $data['ticket']);
    $res->bindValue(':status', $status_cost_updated);
    $res->execute();
} 

$data['message'] = trans('MSG_COST_UPDATED');


/* Inserir assentamento e notificação*/
$entryData = [
    'text' => $data['set_cost_entry'],
    'author' => $author,
    'type' => $data['entry_type'],
    'created_at' => $now
];
$entryID = setTicketEntry($conn, $data['ticket'], $entryData);

if ($entryID) {
    setUserTicketNotice($conn, 'assentamentos', $entryID);


    /* Caso o sistema permita a utilização de usuário delegados, enviar notificação aos usuários delegados */
    if ($allowTicketsDelegation) {
        /* Para adicionar o link para o chamado nas notificações diretas para delegados */
        $ticketNumberSeparator = "%tkt%{$data['ticket']}";
        $textToNotification = $data['set_cost_entry'];
        $textToNotification .= ': ' .$ticketNumberSeparator;
        $coAuthors = [];
        $arrayRecipients = [];

        /* Usuários delegados, caso aplicável */
        $coAuthors = getTicketCoAuthors($conn, $data['ticket']);
        foreach ($coAuthors as $coAuthor) {
            $arrayRecipients[] = [
                'user_id_for_notification' => $coAuthor['user_id']
            ];
        }

        /* Laço para notificações aos usuários delegados */
        foreach ($arrayRecipients as $recipient) {
            if ($recipient['user_id_for_notification']) {
                $sentNotification = setUserNotification($conn, $recipient['user_id_for_notification'], 2, $textToNotification, $_SESSION['s_uid']);
                if (!$sentNotification) {
                    error_log("Failed to send notification to user: " . $recipient['user_id_for_notification']);
                }
            }
        }
    }
}


//Checa se já existe algum registro de log - caso não existir grava o estado atual
// $firstLog = firstLog($conn, $data['ticket'],'NULL', 1);
$mappedTicketData = mapTicketDataToLogPost($ticketData);
$firstLog = recordLog($conn, $data['ticket'], [], $mappedTicketData, 0, $ticketData['aberto_por'], true, $now);



if ($changedStatus) {
    /* Função que grava o registro de alterações do chamado */
    $recordLog = recordLog($conn, $data['ticket'], $arrayBeforePost, $afterPost, $data['operation_type'], null, false, $now);

    /* Gravação da data na tabela tickets_stages */
    $stopTimeStage = insert_ticket_stage($conn, $data['ticket'], 'stop', $afterPost['status'], $treater, $now);
    $startTimeStage = insert_ticket_stage($conn, $data['ticket'], 'start', $afterPost['status'], $treater, $now);
}


/* Informações sobre a área destino */
$infoAreaTo = ($ticketData['sistema'] != '-1' ? getAreaInfo($conn, $ticketData['sistema']) : []);


/* Variáveis de ambiente para envio de e-mail */
// $vars = getEnvVarsValues($conn, $data['ticket']);



$_SESSION['flash'] = message('success', '', $data['message'] . $exception, '');
echo json_encode($data);
return true;