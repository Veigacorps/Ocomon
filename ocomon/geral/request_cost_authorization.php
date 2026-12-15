<?php require_once  __DIR__ . "/" . "../../includes/safe_session.php";
/*  Copyright 2026 Flávio Ribeiro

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
if ((!isset($_SESSION['s_logado']) || $_SESSION['s_logado'] == 0)) {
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
require_once __DIR__ . "/" . "../../includes/classes/ConnectPDO.php";
require_once __DIR__ . "/" . "../../includes/functions/ticket_delegate_functions.php";


use includes\classes\AuthNew;
$auth = new AuthNew($_SESSION['s_logado'], $_SESSION['s_nivel'], 2, null, 'OR', 1);
use OcomonApi\Support\Email;
use includes\classes\ConnectPDO;

$conn = ConnectPDO::getInstance();
$post = (isset($_POST) ? $_POST : []);

if (!isset($post['ticket'])) {
    return false;
}

$allowTicketsDelegation = getConfigValue($conn, 'ALLOW_TICKETS_DELEGATION') ?? 0;

$now = date('Y-m-d H:i:s');
$data = [];
$exception = "";
$data['success'] = true;
$data['message'] = "";
$author = (isset($_SESSION['s_uid']) ? (int)$_SESSION['s_uid'] : '');

$data['ticket'] = treatArrayKeyValue($post, 'ticket', 'int');
if (empty($data['ticket'])) {
    exit();
}

$mail = new Email();
$mail->configureMailer();

$data['request_authorization_entry'] = treatArrayKeyValue($post, 'request_authorization_entry');

/* Se não informar o assentamento | comentário, não pode solicitar autorização */
if (empty($data['request_authorization_entry'])) {
    $data['success'] = false;
    $data['message'] = message('warning', '', trans('MSG_EMPTY_DATA'), '');
    $data['field_id'] = "request_authorization_entry";
    echo json_encode($data);
    return false;
}

$config = getConfig($conn);
$mailConfig = getMailConfig($conn);


/* Informações do chamado */
/** @var array $QRY */
$sql = $QRY["ocorrencias_full_ini"] . " WHERE o.numero = :ticket ";
$res = $conn->prepare($sql);
$res->execute([':ticket' => $data['ticket']]);
$ticketInfo = $res->fetch();


// $authorizationTypes = [
//     1 => trans('STATUS_WAITING_AUTHORIZATION'),
//     2 => trans('STATUS_AUTHORIZED'),
//     3 => trans('STATUS_REFUSED'),
// ];


/* Confere se o chamado está com status compatível para o processo de solicitação de autorização de atendimento */
if (!empty($ticketInf['data_fechamento'])) {
    /* Não pode solicitar autorizaçao pois o chamado já está encerrado ou concluído */
    $data['success'] = false;
    $data['message'] = message('warning', '', trans('ACTION_NOT_APPLICABLE_TO_DONE_TICKETS'), '');
    echo json_encode($data);
    return false;
}

/* Confere se o tipo de solicitação precisa de autorização */
if (!$ticketInfo['need_authorization']) {
    $data['success'] = false;
    $data['message'] = message('warning', '', trans('ISSUE_TYPE_DOES_NOT_NEED_AUTHORIZATION'), '');
    echo json_encode($data);
    return false;
}

$has_cost = false;
$cost_field_info = [];
$tickets_cost_field = (!empty($config['tickets_cost_field']) ? $config['tickets_cost_field'] : "");
if (!empty($tickets_cost_field)) {
    $cost_field_info = getTicketCustomFields($conn, $data['ticket'], $tickets_cost_field);
    if (!empty($cost_field_info['field_value']) && priceDB($cost_field_info['field_value']) > 0) {
        $has_cost = true;
    }
}

/* Se o chamado não tiver custo associado, não pode solicitar autorização */
if (!$has_cost) {
    $data['success'] = false;
    $data['message'] = message('warning', '', trans('MSG_NEED_TO_DEFINE_TICKET_COST'), '');
    echo json_encode($data);
    return false;
}

// Se já tiver status de autorização não pode solicitar novamente
if (!empty($ticketInfo['authorization_status'])) {
    $data['success'] = false;
    $data['message'] = message('warning', '', trans('REQUEST_AUTHORIZATION_ALREADY_EXISTS'), '');
    echo json_encode($data);
    return false;
}


/* Área solicitante */
$requesterArea = $ticketInfo['area_solicitante_cod'];

/* Listagem de autorizadores possíveis */
$possibleAuthorizers = getAreaAdmins($conn, $requesterArea, priceDB($cost_field_info['field_value']));

/* Se não existirem autorizadores, não pode solicitar autorização */
if (empty($possibleAuthorizers)) {
    $data['success'] = false;
    $data['message'] = message('warning', '', trans('NO_AUTHORIZATOR_FOUND'), '');
    echo json_encode($data);
    return false;
}

/* Novo status que o chamado deve assumir - com base nas configurações do sistema */
$data['new_status'] = (int)$config['status_waiting_cost_auth'];

/* Tipo de assentamento: Solicitação de autorização de atendimento */
$data['entry_type'] = 19;


/* CSRF PROTECTION */
$headers = getallheaders();
$receivedToken = $headers['X-CSRF-Token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
if (empty($receivedToken) || $receivedToken !== $_SESSION['csrf_token_ajax']) {
    
    $data = [];
    $data['success'] = false; 
    $data['message'] = message('warning', 'Ooops!', trans('FORM_ALREADY_SENT'),'');

    echo json_encode($data);
    return false;
}


/* Array para a função recordLog */
$afterPost = [];
$afterPost['status'] = $data['new_status'];
$afterPost['authorization_status'] = 1;


$sql = "UPDATE 
            ocorrencias 
        SET 
            `status`= :new_status,
            `authorization_status`= 1 
        WHERE 
            numero = :ticket ";
try {
    $res = $conn->prepare($sql);
    $res->bindValue(':new_status', $data['new_status']);
    $res->bindValue(':ticket', $data['ticket']);
    $res->execute();

    $sql = "INSERT INTO assentamentos 
                (ocorrencia, assentamento, created_at, responsavel, tipo_assentamento) 
            values 
                (:ticket, :entry_text, :now, :author, :entry_type )";
    try {
        $result = $conn->prepare($sql);
        $result->bindValue(':ticket', $data['ticket']);
        $result->bindValue(':entry_text', $data['request_authorization_entry']);
        $result->bindValue(':now', $now);
        $result->bindValue(':author', $author);
        $result->bindValue(':entry_type', $data['entry_type']);
        $result->execute();

        $notice_id = $conn->lastInsertId();
        if ($_SESSION['s_uid'] != $ticketInfo['aberto_por_cod']) {
            setUserTicketNotice($conn, 'assentamentos', $notice_id);
        }


        
        /* Caso o sistema permita a utilização de usuário delegados, enviar notificação aos usuários delegados */
        if ($allowTicketsDelegation) {
            /* Para adicionar o link para o chamado nas notificações diretas para delegados */
            $ticketNumberSeparator = "%tkt%{$data['ticket']}";
            $textToNotification = $data['request_authorization_entry'];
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

        /* Função que grava o registro de alterações do chamado */
        $recordLog = recordLog($conn, $data['ticket'], $ticketInfo, $afterPost, 10, null, false, $now);
    }
    catch (\Exception $e) {
        logDatabaseError($e, __METHOD__);
    }

    /* Gravação da data na tabela tickets_stages */
    $stopTimeStage = insert_ticket_stage($conn, $data['ticket'], 'stop', $data['new_status'], $author, $now);
    $startTimeStage = insert_ticket_stage($conn, $data['ticket'], 'start', $data['new_status'], $author, $now);


    /* Variáveis de ambiente para envio de e-mail */
    $vars = getEnvVarsValues($conn, $data['ticket'], $ticketInfo);

    $ticketNumberSeparator = "%tkt%{$data['ticket']}";
    foreach ($possibleAuthorizers as $authorizer) {
    

        if ($authorizer['user_id'] == $_SESSION['s_uid']) {
            continue;
        }
        
        if ($authorizer['user_id'] != $ticketInfo['aberto_por_cod']) {
            /* Todos os possíveis autorizadores receberão também uma notificação na plataforma */
            setUserNotification($conn, $authorizer['user_id'], 1, $data['request_authorization_entry'] . ': ' . $ticketNumberSeparator, $author);
        }

        if (!empty($authorizer['email'])) {
            /** 
             * Enviar email para o autorizador
            */

            $mailSendMethod = 'send';
            if ($mailConfig['mail_queue']) {
                $mailSendMethod = 'queue';
            }

            $event = "request-authorization";
            $eventTemplate = getEventMailConfig($conn, $event);

            /* Disparo do e-mail (ou fila no banco) para o autorizador */
            $mail->bootstrap(
                transvars($eventTemplate['msg_subject'], $vars),
                transvars($eventTemplate['msg_body'], $vars),
                $authorizer['email'],
                $authorizer['nome'],
                $data['ticket']
            );

            if (!$mail->{$mailSendMethod}()) {
                $exception .= "<hr>" . trans('EMAIL_NOT_SENT') . "<hr>" . $mail->message()->getText();
            }
        }
    }


}
catch (\Exception $e) {
    logDatabaseError($e, __METHOD__);
    $data['success'] = false;
    $data['message'] = message('danger', '', trans('MSG_ERR_DATA_UPDATE'), '');
    echo json_encode($data);
    return false;
}


$_SESSION['flash'] = message('success', '', trans('MSG_SUCCESS_REQUEST_AUTHORIZATION'), '', '');
echo json_encode($data);
return true;