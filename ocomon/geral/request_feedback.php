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
if (!isset($_SESSION['s_logado']) || $_SESSION['s_logado'] == 0) {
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
require_once __DIR__ . "/" . "../../includes/functions/ticket_delegate_functions.php";
require_once __DIR__ . "/" . "../../includes/classes/ConnectPDO.php";

use OcomonApi\Support\Email;
use includes\classes\ConnectPDO;

$conn = ConnectPDO::getInstance();

use includes\classes\AuthNew;
$auth = new AuthNew($_SESSION['s_logado'], $_SESSION['s_nivel'], 2, null, 'OR', 1);


if (!isset($_POST['numero'])) {
    exit();
}

$post = $_POST;

$allowTicketsDelegation = getConfigValue($conn, 'ALLOW_TICKETS_DELEGATION') ?? 0;
$user = (int) $_SESSION['s_uid'];
$now = date("Y-m-d H:i:s");
$data['success'] = true;
$data['message'] = "";


$numero = treatArrayKeyValue($post, 'numero', 'int');
if (empty($numero)) {
    exit();
}

$data['csrf_session_key'] = (isset($post['csrf_session_key']) ? $post['csrf_session_key'] : "");
$data['entry'] = treatArrayKeyValue($post, 'entry');
$data['status'] = treatArrayKeyValue($post, 'status', 'int');

if (empty($data['entry'])) {
    $data['success'] = false;
    $data['message'] = message('warning', '', trans('MSG_EMPTY_DATA'), '');
    $data['field_id'] = "entryRequestFeedback";
    echo json_encode($data);
    return false;
}

if (empty($data['status'])) {
    $data['success'] = false;
    $data['message'] = message('warning', '', trans('MSG_EMPTY_DATA'), '');
    $data['field_id'] = "statusRequestFeedback";
    echo json_encode($data);
    return false;
}

$ticketData = getTicketData($conn, $numero);

if (!count($ticketData)) {
    $data['success'] = false;
    $data['message'] = message('danger', '', trans('NO_RECORDS_FOUND'), '');
    echo json_encode($data);
    return false;
}


$config = getConfig($conn);

$isRequester = $_SESSION['s_uid'] == $ticketData['aberto_por'];
$isResponsible = isTicketTreater($conn, $numero, $_SESSION['s_uid']);
$isClosed = ($ticketData['status'] == 4 ? true : false);
$isDone = ($ticketData['status'] == $config['conf_status_done'] ? true : false);
$isScheduled = ($ticketData['oco_scheduled'] == 1 ? true : false);

$statusAnswered = $config['stat_out_inactivity'];
$statusToMonitor = $config['stats_to_close_by_inactivity'];
$arrayStatusToMonitor = [];
if (!empty($statusToMonitor)) {
    $arrayStatusToMonitor = explode(',', (string)$statusToMonitor);
    $alreadyRequestedFeedback = (in_array($ticketData['status'], $arrayStatusToMonitor) ? true : false);

    $alreadyAnswered = ($ticketData['status'] == $statusAnswered ? true : false);

    // $allowRequestFeedback = (!$isClosed && !$isDone && !$isScheduled && !$isRequester && $isResponsible && !$alreadyRequestedFeedback && !$alreadyAnswered);
    $allowRequestFeedback = (!$isClosed && !$isDone && !$isScheduled && !$isRequester && $isResponsible && !$alreadyRequestedFeedback);
}

if (!$allowRequestFeedback) {
    $data['success'] = false;
    $data['message'] = message('warning', '', trans('MSG_NOT_ALLOW_REQUEST_FEEDBACK'), '');
    echo json_encode($data);
    return false;
}


/* Para pegar o estado da ocorrência antes da atualização e permitir a gravação do log de modificações com recordLog() */
$arrayBeforePost = [];
$arrayBeforePost['status_cod'] = $ticketData['status'];

/* Configurações de e-mail */
$mail = new Email();
$mail->configureMailer();

$mailConfig = getMailConfig($conn);
/* E-mail de quem abriu o chamado */
$openerEmail = getOpenerEmail($conn, $numero);

//Checa se já existe algum registro de log - caso não existir grava o estado atual
// $firstLog = firstLog($conn, $numero, 'NULL', 1);
$mappedTicketData = mapTicketDataToLogPost($ticketData);
$firstLog = recordLog($conn, $numero, [], $mappedTicketData, 0, $ticketData['aberto_por'], true, $now);


if (!csrf_verify($post, $data['csrf_session_key'])) {
    $data['success'] = false; 
    $data['message'] = message('warning', 'Ooops!', trans('FORM_ALREADY_SENT'),'');

    echo json_encode($data);
    return false;
}


$params = [];
$setClauses = [];
$whereClauses = [];

$setClauses[] = "operador = :operador";
$setClauses[] = "status = :status";
$params[':operador'] = $user;
$params[':status'] = (!empty($ticketData['data_atendimento']) ? $data['status'] : 2);

if (empty($ticketData['data_atendimento'])) {
    $setClauses[] = "data_atendimento = :data_atendimento";
    $params[':data_atendimento'] = $now;
}

$whereClauses[] = "numero = :numero";
$params[':numero'] = $numero;

$setString = implode(", ", $setClauses);
$whereString = implode(" AND ", $whereClauses); 

$sql = "UPDATE ocorrencias SET " . $setString . " WHERE " . $whereString;

try {
    $result = $conn->prepare($sql);
    $result->execute($params);

    /* Tipo de assentamento: 31 - ENTRY_REQUEST_FEEDBACK */
    $sql = "INSERT INTO assentamentos 
                (ocorrencia, assentamento, created_at, responsavel, tipo_assentamento) 
            values 
                (:numero, :entry, :created_at, :logged, 31)";

    try {
        $result = $conn->prepare($sql);
        $result->bindValue(':numero', $numero);
        $result->bindValue(':entry', $data['entry']);
        $result->bindValue(':created_at', $now);
        $result->bindValue(':logged', $user);
        $result->execute();

        $notice_id = $conn->lastInsertId();
        if ($_SESSION['s_uid'] != $ticketData['aberto_por']) {
            setUserTicketNotice($conn, 'assentamentos', $notice_id);
        }

    } catch (\Exception $e) {
        logDatabaseError($e, __METHOD__);
    }

} catch (\Exception $e) {
    logDatabaseError($e, __METHOD__);
    $data['success'] = false;
    $data['message'] = message('danger', '', trans('MSG_ERR_DATA_UPDATE'), '');
    echo json_encode($data);
    return false;
}

/* Gravação da data na tabela tickets_stages */
$stopTimeStage = insert_ticket_stage($conn, $numero, 'stop', $data['status'], $user, $now);
$startTimeStage = insert_ticket_stage($conn, $numero, 'start', $data['status'], $user, $now);


/* Array para a função recordLog */
$afterPost = [];
// $afterPost['operador'] = $user;
$afterPost['status'] = $data['status'];

/* Função que grava o registro de alterações do chamado */
$recordLog = recordLog($conn, $numero, $arrayBeforePost, $afterPost, 22, null, false, $now);


/* Variáveis de ambiente para os e-mails */
$vars = array();
$vars = getEnvVarsValues($conn, $numero);
$mailSendMethod = 'send';
if ($mailConfig['mail_queue']) {
    $mailSendMethod = 'queue';
}

$event = "request-feedback";
$eventTemplate = getEventMailConfig($conn, $event);



$openerData = getUserInfo($conn, $ticketData['aberto_por']);

/* Para adicionar o link para o chamado nas notificações diretas para delegados */
$ticketNumberSeparator = "%tkt%{$numero}";
$textToNotification = $data['entry'];
$textToNotification .= ': ' .$ticketNumberSeparator;
$coAuthors = [];
$arrayRecipients = [];


/* Usuário solicitante original */
$arrayRecipients[] = [
    'email' => $ticketData['contato_email'] ?? $openerData['email'],
    'nome' => $ticketData['contato'] ?? $openerData['nome'],
    'aberto_por_delegado' => $openerData['nome'],
    'user_id_for_notification' => 0 //esse usuário já é notificado em outro bloco anterior
];

/* Usuários delegados, caso aplicável */
if ($allowTicketsDelegation) {
    $coAuthors = getTicketCoAuthors($conn, $numero);
    foreach ($coAuthors as $coAuthor) {
        $arrayRecipients[] = [
            'email' => $coAuthor['email'],
            'nome' => $coAuthor['nome'],
            'aberto_por_delegado' => $coAuthor['nome'],
            'user_id_for_notification' => $coAuthor['user_id']
        ];
    }
}

/* Laço para as notificações e envio de e-mails */
foreach ($arrayRecipients as $recipient) {
        
    /* Envia emails tanto para o usuário original quanto para os delegados */
    
    /* Injeção da variável para o nome do solicitante em função dos usuários delegados */
    $vars['%aberto_por%'] = $recipient['aberto_por_delegado'];
    
    /* Disparo do e-mail (ou fila no banco) para os usuários: original e delegados (caso aplicável) */
    $mail->bootstrap(
        transvars($eventTemplate['msg_subject'], $vars),
        transvars($eventTemplate['msg_body'], $vars),
        $recipient['email'],
        $recipient['nome']
    );
    //$numero

    if (!$mail->{$mailSendMethod}()) {
        error_log("Failed to send email: " . $mail->message()->getText());
    }

    if ($recipient['user_id_for_notification']) {
        $sentNotification = setUserNotification($conn, $recipient['user_id_for_notification'], 2, $textToNotification, $_SESSION['s_uid']);
        if (!$sentNotification) {
            error_log("Failed to send notification to user: " . $recipient['user_id_for_notification']);
        }
    }
}
/* Ajuste com o nome original do solicitante após o loop de envios */
// $vars['%aberto_por%'] = $openerData['nome'];


$_SESSION['flash'] = message('success', '', trans('MSG_SUCCESS_REQUEST_FEEDBACK'), '', '');
echo json_encode($data);
return true;


