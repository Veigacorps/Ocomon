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

require_once __DIR__ . "/" . "../../includes/classes/ConnectPDO.php";
require_once __DIR__ . "/" . "../../includes/functions/ticket_delegate_functions.php";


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



use includes\classes\AuthNew;
$auth = new AuthNew($_SESSION['s_logado'], $_SESSION['s_nivel'], 3, null, 'OR', 1);
use OcomonApi\Support\Email;
use includes\classes\ConnectPDO;

$conn = ConnectPDO::getInstance();
$post = (isset($_POST) ? $_POST : []);
$data = [];
$now = date('Y-m-d H:i:s');
$allowTicketsDelegation = getConfigValue($conn, 'ALLOW_TICKETS_DELEGATION') ?? 0;

if (!isset($post['ticket'])) {
    return false;
}

$data['ticket'] = treatArrayKeyValue($post, 'ticket', 'int');
if (empty($data['ticket'])) {
    exit();
}

/* Apenas gerentes de área devem autorizar chamados */
if (!$_SESSION['s_area_admin'] == '1') {
    return false;
}

$mail = new Email();
$mail->configureMailer();


$exception = "";
$isAuthorizer = false;
$data['success'] = true;
$data['message'] = "";
$author = (isset($_SESSION['s_uid']) ? (int)$_SESSION['s_uid'] : '');

$data['ticket'] = (int) $post['ticket'];
$data['authorization_entry'] = (isset($post['authorization_entry']) && !empty($post['authorization_entry']) ? noHtml($post['authorization_entry']) : '');
$data['authorized'] = (isset($post['authorized']) && $post['authorized'] == "true" ? 1 : 0);


/* Se não informar o assentamento | comentário, não pode solicitar autorização */
if (empty($data['authorization_entry'])) {
    $data['success'] = false;
    $data['message'] = message('warning', '', trans('MSG_EMPTY_DATA'), '');
    $data['field_id'] = "authorization_entry";
    echo json_encode($data);
    return false;
}


$ticketData = getTicketData($conn, $data['ticket']);
$openerData = getUserInfo($conn, $ticketData['aberto_por'], '', ['u.AREA as area_id']);
$areaAdmins = getAreaAdmins($conn, $openerData['area_id']);

if (array_search($_SESSION['s_uid'], array_column($areaAdmins, 'user_id')) === false) {
    $data['success'] = false;
    $data['message'] = message('warning', '', trans('MSG_NOT_ALLOWED'), '');
    echo json_encode($data);
    return false;
}

$config = getConfig($conn);
$mailConfig = getMailConfig($conn);


/* Informações completas do chamado */
/** @var array $QRY */
$sql = $QRY["ocorrencias_full_ini"] . " WHERE o.numero = :ticket ";
$res = $conn->prepare($sql);
$res->bindParam(':ticket', $data['ticket'], \PDO::PARAM_INT);
$res->execute();
$ticketInfo = $res->fetch();


/* Confere se o chamado está com status compatível para o processo de autorização de atendimento */
if (!empty($ticketInfo['data_fechamento'])) {
    /* Não pode autorizar pois o chamado já está encerrado ou concluído */
    $data['success'] = false;
    $data['message'] = message('warning', '', trans('ACTION_NOT_APPLICABLE_TO_DONE_TICKETS'), '');
    echo json_encode($data);
    return false;
}

/* Confere se o tipo precisa de autorização */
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
if ((!empty($ticketInfo['authorization_status']) && $ticketInfo['authorization_status'] != 1) || empty($ticketInfo['authorization_status'])) {
    $data['success'] = false;
    $data['message'] = message('warning', '', trans('REQUEST_AUTHORIZATION_ALREADY_EXISTS'), '');
    echo json_encode($data);
    return false;
}


/* Área solicitante */
$requesterArea = $ticketInfo['area_solicitante_cod'];

/* Listagem de autorizadores possíveis de acordo com o custo */
$possibleAuthorizers = getAreaAdmins($conn, $requesterArea, priceDB($cost_field_info['field_value']));

/* Se não existirem autorizadores, não pode solicitar autorização */
if (empty($possibleAuthorizers)) {
    $data['success'] = false;
    $data['message'] = message('warning', '', trans('NO_AUTHORIZATOR_FOUND'), '');
    echo json_encode($data);
    return false;
} else {
    foreach ($possibleAuthorizers as $possibleAuthorizer) {
        if ($possibleAuthorizer['user_id'] == $_SESSION['s_uid']) {
            $isAuthorizer = true;
            break;
        }
    }

    if (!$isAuthorizer) {
        $data['success'] = false;
        $data['message'] = message('warning', '', trans('NO_AUTHORIZATOR_FOUND'), '');
        echo json_encode($data);
        return false;
    }
}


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



/* Novo status que o chamado deve assumir - com base nas configurações do sistema */
if ($data['authorized']) {
    $data['new_status'] = (int)$config['status_cost_authorized'];
    $data['authorization_status'] = 2;
} else {
    $data['new_status'] = (int)$config['status_cost_refused'];
    $data['authorization_status'] = 3;
}

/* Tipo de assentamento: Autorização ou recusa do atendimento */
$data['entry_type'] = 20;


/* Array para a função recordLog */
$afterPost = [];
$afterPost['status'] = $data['new_status'];
$afterPost['authorization_status'] = $data['authorization_status'];

$sql = "UPDATE 
            ocorrencias 
        SET 
            `status` = :new_status,
            `authorization_status` = :authorization_status,
            `authorization_author` = :authorization_author
        WHERE 
            numero = :ticket ";
try {
    $res = $conn->prepare($sql);
    $res->bindValue(':ticket', $data['ticket'], \PDO::PARAM_INT);
    $res->bindValue(':new_status', $data['new_status'], \PDO::PARAM_INT);
    $res->bindValue(':authorization_status', $data['authorization_status'], \PDO::PARAM_INT);
    $res->bindValue(':authorization_author', $_SESSION['s_uid'], \PDO::PARAM_INT);
    $res->execute();

    /* ({$data['ticket']}, '{$data['authorization_entry']}', '".date('Y-m-d H:i:s')."', {$author}, {$data['entry_type']} )"; */
    $sql = "INSERT INTO assentamentos 
                (ocorrencia, assentamento, created_at, responsavel, tipo_assentamento) 
            values 
                (:ticket, :authorization_entry, :now, :author, :entry_type )";
    try {
        $result = $conn->prepare($sql);
        $result->bindValue(':ticket', $data['ticket'], \PDO::PARAM_INT);
        $result->bindValue(':authorization_entry', $data['authorization_entry'], \PDO::PARAM_STR);
        $result->bindValue(':now', $now, \PDO::PARAM_STR);
        $result->bindValue(':author', $author, \PDO::PARAM_INT);
        $result->bindValue(':entry_type', $data['entry_type'], \PDO::PARAM_INT);
        $result->execute();
        
        $notice_id = $conn->lastInsertId();
        
        setUserTicketNotice($conn, 'assentamentos', $notice_id);



        /* Caso o sistema permita a utilização de usuário delegados, enviar notificação aos usuários delegados */
        if ($allowTicketsDelegation) {
            /* Para adicionar o link para o chamado nas notificações diretas para delegados */
            $ticketNumberSeparator = "%tkt%{$data['ticket']}";
            $textToNotification = $data['authorization_entry'];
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
        $recordLog = recordLog($conn, $data['ticket'], $ticketInfo, $afterPost, 13, null, false, $now);

    }
    catch (\Exception $e) {
        logDatabaseError($e, __METHOD__);
    }

    /* Gravação da data na tabela tickets_stages */
    $stopTimeStage = insert_ticket_stage($conn, $data['ticket'], 'stop', $data['new_status'], $author, $now);
    $startTimeStage = insert_ticket_stage($conn, $data['ticket'], 'start', $data['new_status'], $author, $now);

    /* Variáveis de ambiente para envio de e-mail */
    $VARS = getEnvVarsValues($conn, $data['ticket'], $ticketInfo);

    $mailTo = "";
    $mailToName = "";
    /** 
     * Email do operador (caso o chamado esteja na fila direta) 
     * ou da área (caso o chamado esteja na fila aberta)
    */
    $mailTo = ($ticketInfo['stat_painel_cod'] == 2 ? $ticketInfo['area_email'] : "");
    if (empty($mailTo)) {
        $operatorInfo = getUserInfo($conn, $ticketInfo['operador_cod']);
        $mailTo = $operatorInfo['email'];
        $mailToName = $operatorInfo['nome'];
    }

    $mailEvent = ($data['authorized'] ? 'request-authorized' : 'request-denied');
    
    if (!empty($mailTo)) {
        /** 
         * Enviar email para o operador (caso o chamado esteja na fila direta) 
         * ou para a área (caso o chamado esteja na fila aberta)
        */

        $mailSendMethod = 'send';
        if ($mailConfig['mail_queue']) {
            $mailSendMethod = 'queue';
        }

        $eventTemplate = getEventMailConfig($conn, $mailEvent);

        /* Disparo do e-mail (ou fila no banco) para o operador (caso o chamado esteja na fila direta) 
        ou para a área (caso o chamado esteja na fila aberta) */
        $mail->bootstrap(
            transvars($eventTemplate['msg_subject'], $VARS),
            transvars($eventTemplate['msg_body'], $VARS),
            $mailTo,
            $mailToName,
            $data['ticket']
        );

        if (!$mail->{$mailSendMethod}()) {
            error_log("Failed to send email: " . $mail->message()->getText());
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


$authorizationMsg = [
    0 => trans('MSG_SUCCESS_AUTHORIZATION_DENIED'),
    1 => trans('MSG_SUCCESS_AUTHORIZATION'),
];

$_SESSION['flash'] = message('success', '', $authorizationMsg[$data['authorized']], '', '');
echo json_encode($data);
return true;
