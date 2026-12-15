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
require_once __DIR__ . "/" . "../../includes/classes/ConnectPDO.php";

use OcomonApi\Support\Email;
use includes\classes\ConnectPDO;

$conn = ConnectPDO::getInstance();

$now = date('Y-m-d H:i:s');

use includes\classes\AuthNew;
$auth = new AuthNew($_SESSION['s_logado'], $_SESSION['s_nivel'], 3, null, 'OR', 1);

$config = getConfig($conn);
if (!$config['conf_allow_reopen']) {
    return false;
}

if (!isset($_POST['numero'])) {
    return false;
}

$mail = new Email();
$mail->configureMailer();

$numero = (int) $_POST['numero'];

$sqlTicket = "SELECT * FROM ocorrencias WHERE numero = :ticket AND data_fechamento IS NOT NULL ";
$resultTicket = $conn->prepare($sqlTicket);
$resultTicket->execute([':ticket' => $numero]);
if ($resultTicket->rowCount() == 0) {
    $_SESSION['flash'] = message('danger', '', trans('MSG_TICKET_CANT_REOPEN'), '', '');
    $data['success'] = false;
    $data['message'] = message('danger', '', trans('MSG_TICKET_CANT_REOPEN'), '', '');
    echo json_encode($data);
    return false;
}
$ticketData = $resultTicket->fetch();

if (!count($ticketData)) {
    $data['success'] = false;
    $data['message'] = message('danger', '', trans('NO_RECORDS_FOUND'), '');
    echo json_encode($data);
    return false;
}

$isRated = isRated($conn, $numero);
$isRequester = $ticketData['aberto_por'] == $_SESSION['s_uid'];
$isResponsible = isTicketTreater($conn, $numero, $_SESSION['s_uid']);

/* A partir da implementação da avaliação de atendimento, agora apenas os responsáveis pode reabrir */
if (!$isResponsible || $isRated) {
    return false;
}

/* Avalia se está no prazo para reabrir */
if ($config['conf_reopen_deadline']) {
    $date1 = new DateTime($ticketData['data_fechamento']);
    $date2 = new DateTime();

    if ($date1->diff($date2)->days > $config['conf_reopen_deadline']) {
        return false;
    }
}

$data['reopen_entry'] = (isset($_POST['reopen_entry']) && !empty($_POST['reopen_entry']) ? noHtml($_POST['reopen_entry']) : "");

if (empty($data['reopen_entry'])) {
    $data = [];
    $data['success'] = false;
    $data['message'] = message('warning', '', trans('MSG_EMPTY_DATA'), '');
    $data['field_id'] = "reopen_entry";
    echo json_encode($data);
    return false;
}



$exception = "";
$sent = false;
$data['success'] = true;
$data['message'] = "";
$user = (int)$_SESSION['s_uid'];
$entry = $data['reopen_entry'];

/* Informações sobre a área destino */
$rowAreaTo = getAreaInfo($conn, $ticketData['sistema']);
/* Configurações de e-mail */
$mailConfig = getMailConfig($conn);

$openerInfo = getUserInfo($conn, $ticketData['aberto_por']);

//Checa se já existe algum registro de log - caso não existir grava o estado atual
// $firstLog = firstLog($conn, $numero,'NULL', 1);
$mappedTicketData = mapTicketDataToLogPost($ticketData);
$firstLog = recordLog($conn, $numero, [], $mappedTicketData, 0, $ticketData['aberto_por'], true);


/* Array para a funcao recordLog */
$arrayBeforePost = [];
$arrayBeforePost['operador_cod'] = $ticketData['operador'];
$arrayBeforePost['status_cod'] = $ticketData['status'];


$reopeningStatus = $config['conf_status_reopen'] ?? 1;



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




$sql = "UPDATE ocorrencias SET `status`= :status, data_fechamento = NULL WHERE numero = :numero";
try {
    $res = $conn->prepare($sql);
    $res->bindValue(':status', $reopeningStatus);
    $res->bindValue(':numero', $numero);
    $res->execute();


    $qryDelSolution = "DELETE FROM solucoes WHERE numero = :numero";
    $res = $conn->prepare($qryDelSolution);
    $res->bindValue(':numero', $numero);
    $res->execute();
    

    /* Tipo de assentamento: 9 - reabertura */
    $sql = "INSERT INTO assentamentos 
                (ocorrencia, assentamento, created_at, responsavel, tipo_assentamento) 
            values 
                (:numero, :entry, :created_at, :logged, 9)";

    try {
        $result = $conn->prepare($sql);
        $result->bindValue(':numero', $numero);
        $result->bindValue(':entry', $entry);
        $result->bindValue(':created_at', $now);
        $result->bindValue(':logged', $user);
        $result->execute();

        $notice_id = $conn->lastInsertId();
        if ($_SESSION['s_uid'] != $ticketData['aberto_por']) {
            setUserTicketNotice($conn, 'assentamentos', $notice_id);
        }
    }
    catch (\Exception $e) {
        logDatabaseError($e, __METHOD__);
    }

    /* Gravação da data na tabela tickets_stages */
    $stopTimeStage = insert_ticket_stage($conn, $numero, 'stop', $reopeningStatus, $user);
    $startTimeStage = insert_ticket_stage($conn, $numero, 'start', $reopeningStatus, $user);

    /* Array para a função recordLog */
    $afterPost = [];
    $afterPost['operador'] = $user;
    $afterPost['status'] = 1;

    /* Função que grava o registro de alterações do chamado */
    $recordLog = recordLog($conn, $numero, $arrayBeforePost, $afterPost, 3);


}
catch (\Exception $e) {
    logDatabaseError($e, __METHOD__);
    $data['success'] = false;
    $data['message'] = message('danger', '', trans('MSG_ERR_DATA_UPDATE'), '');
    echo json_encode($data);
    return false;
}


/* Variáveis de ambiente para os e-mails */
$vars = array();
$vars = getEnvVarsValues($conn, $numero);
$mailSendMethod = 'send';
if ($mailConfig['mail_queue']) {
    $mailSendMethod = 'queue';
}


if (isset($_POST['sendEmailToArea']) && $_POST['sendEmailToArea'] == 'true') {

    $event = "edita-para-area";
    $eventTemplate = getEventMailConfig($conn, $event);

    /* Disparo do e-mail (ou fila no banco) para a área de atendimento */
    $mail->bootstrap(
        transvars($eventTemplate['msg_subject'], $vars),
        transvars($eventTemplate['msg_body'], $vars),
        $rowAreaTo['email'],
        $rowAreaTo['area_name'],
        $numero
    );

    if (!$mail->{$mailSendMethod}()) {
        $exception .= "<hr>" . trans('EMAIL_NOT_SENT') . "<hr>" . $mail->message()->getText();
        error_log('Failed to send email: ' . $mail->message()->getText());
    }
}


if (isset($_POST['sendEmailToUser']) && $_POST['sendEmailToUser'] == 'true') {
    $event = "edita-para-usuario";
    $eventTemplate = getEventMailConfig($conn, $event);

    $recipient = "";
    $recipientName = "";
    if (!empty($ticketData['contato_email'])) {
        $recipient = $ticketData['contato_email'];
        $recipientName = $ticketData['contato'];
    } else {
        $recipient = $openerInfo['email'];
        $recipientName = $openerInfo['nome'];
    }


    /* Disparo do e-mail (ou fila no banco) para a área de atendimento */
    $mail->bootstrap(
        transvars($eventTemplate['msg_subject'], $vars),
        transvars($eventTemplate['msg_body'], $vars),
        $recipient,
        $recipientName,
        $numero
    );

    if (!$mail->{$mailSendMethod}()) {
        $exception .= "<hr>" . trans('EMAIL_NOT_SENT') . "<hr>" . $mail->message()->getText();
        error_log('Failed to send email: ' . $mail->message()->getText());
    }
}

$_SESSION['flash'] = message('success', '', trans('MSG_TICKET_REOPENED_SUCCESSFULY') . $exception, '', '');
echo json_encode($data);
return true;