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
include_once __DIR__ . "/" . "../../includes/functions/ticket_delegate_functions.php";

use OcomonApi\Support\Email;
use includes\classes\ConnectPDO;

$conn = ConnectPDO::getInstance();

use includes\classes\AuthNew;
$auth = new AuthNew($_SESSION['s_logado'], $_SESSION['s_nivel'], 2, null, 'OR', 1);


if (!isset($_POST['numero'])) {
    exit();
}

$allowTicketsDelegation = getConfigValue($conn, 'ALLOW_TICKETS_DELEGATION') ?? 0;
$exception = "";
$sent = false;
$numero = (int) $_POST['numero'];
$user = (int) $_SESSION['s_uid'];
$now = date("Y-m-d H:i:s");
$entry = trans('TXTAREA_IN_ATTEND_BY') . ' ' . $_SESSION['s_usuario'];
$data['success'] = true;
$data['message'] = "";


$data['entry'] = (isset($_POST['entry']) && !empty($_POST['entry']) ? noHtml($_POST['entry']) : "");
$entryToNotification = $data['entry'];


if (empty($data['entry'])) {
    $data['success'] = false;
    $data['message'] = message('warning', '', trans('MSG_EMPTY_DATA'), '');
    $data['field_id'] = "entry";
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

/* Informações sobre a área destino */
$rowAreaTo = getAreaInfo($conn, $ticketData['sistema']);
/* Configurações de e-mail */
$mailConfig = getMailConfig($conn);
/* E-mail de quem abriu o chamado */
// $openerEmail = getOpenerEmail($conn, $numero);

//Checa se já existe algum registro de log - caso não existir grava o estado atual
// $firstLog = firstLog($conn, $numero, 'NULL', 1);
$mappedTicketData = mapTicketDataToLogPost($ticketData);
$firstLog = recordLog($conn, $numero, [], $mappedTicketData, 0, $ticketData['aberto_por'], true);




/* Para pegar o estado da ocorrência antes da atualização e permitir a gravação do log de modificações com recordLog() */
/* Array para a funcao recordLog */
$arrayBeforePost = [];
$arrayBeforePost['operador_cod'] = $ticketData['operador'];
$arrayBeforePost['status_cod'] = $ticketData['status'];
$arrayBeforePost['oco_scheduled_to'] = $ticketData['oco_scheduled_to'] ?? null;


$sqlTerms = (empty($ticketData['data_atendimento']) ? ", data_atendimento = :date ": '');
$sql = "UPDATE ocorrencias
        SET 
            `status` = 2, 
            `operador` = :operador, 
            `oco_scheduled` = 0, 
            `oco_scheduled_to` = null
            {$sqlTerms}
        WHERE numero = :numero";

try {
    $result = $conn->prepare($sql);
    $result->bindValue(':operador', $user);
    $result->bindValue(':numero', $numero);
    if (empty($ticketData['data_atendimento'])) {
        $result->bindValue(':date', $now);
    }
    $result->execute();

    /* Tipo de assentamento: 2 - Edição para atendimento */
    $sql = "INSERT INTO assentamentos 
                (ocorrencia, assentamento, created_at, responsavel, tipo_assentamento) 
            values 
                (:numero, :entry, :created_at, :logged, 2 )";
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
$stopTimeStage = insert_ticket_stage($conn, $numero, 'stop', 2, $user, $now);
$startTimeStage = insert_ticket_stage($conn, $numero, 'start', 2, $user, $now);



/* Array para a função recordLog */
$afterPost = [];
$afterPost['operador'] = $user;
$afterPost['status'] = 2;
$afterPost['agendadoPara'] = "";

/* Função que grava o registro de alterações do chamado */
$recordLog = recordLog($conn, $numero, $arrayBeforePost, $afterPost, 2, $user, false, $now);


$mail = new Email();
$mail->configureMailer();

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
        // $exception .= "<hr>" . trans('EMAIL_NOT_SENT') . "<hr>" . $mail->message()->getText();
        error_log('Failed to send email: ' . $mail->message()->getText());
    }
}

$coAuthors = [];
$arrayRecipients = [];
if (isset($_POST['sendEmailToUser']) && $_POST['sendEmailToUser'] == 'true') {
    $event = "edita-para-usuario";
    $eventTemplate = getEventMailConfig($conn, $event);

    /* Para adicionar o link para o chamado nas notificações diretas para delegados */
	$ticketNumberSeparator = "%tkt%{$numero}";
	$entryToNotification .= ': ' .$ticketNumberSeparator;

    if (!empty($ticketData['contato_email'])) {
        $arrayRecipients[] = [
            'email' => $ticketData['contato_email'],
            'nome' => $ticketData['contato'] ?? $vars['%aberto_por%'],
            'aberto_por_delegado' => $ticketData['contato'] ?? $vars['%aberto_por%'],
            'user_id_for_notification' => 0
        ];
    } else {
        
        $openerData = getUserInfo($conn, $ticketData['aberto_por'], '', ['u.email', 'u.nome']);
    
        $arrayRecipients[] = [
            'email' => $openerData['email'],
            'nome' => $openerData['nome'],
            'aberto_por_delegado' => $vars['%aberto_por%'],
            'user_id_for_notification' => 0
        ];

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

    }

    foreach ($arrayRecipients as $recipient) {
        /* Injeção da variável para o nome do solicitante em função dos usuários delegados */
		$vars['%aberto_por%'] = $recipient['aberto_por_delegado'];

        /* Disparo do e-mail (ou fila no banco) para os usuários: original e delegados (caso aplicável) */
        $mail->bootstrap(
            transvars($eventTemplate['msg_subject'], $vars),
            transvars($eventTemplate['msg_body'], $vars),
            $recipient['email'],
            $recipient['nome'],
            $numero
        );

        if (!$mail->{$mailSendMethod}()) {
            // $exception .= "<hr>" . trans('EMAIL_NOT_SENT') . "<hr>" . $mail->message()->getText();
            error_log("Failed to send email: " . $mail->message()->getText());
        }

        if ($recipient['user_id_for_notification']) {
			$sentNotification = setUserNotification($conn, $recipient['user_id_for_notification'], 2, $entryToNotification, $_SESSION['s_uid']);
			if (!$sentNotification) {
				error_log("Failed to send notification to user: " . $recipient['user_id_for_notification']);
			}
		}
    }
}

$_SESSION['flash'] = message('success', '', trans('TICKET_GOTTEN_IN') . $exception, '', '');
echo json_encode($data);
return true;


