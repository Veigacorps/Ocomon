<?php require_once  __DIR__ . "/" . "../../includes/safe_session.php";
/*     Copyright 2026 Flávio Ribeiro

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

use includes\classes\AuthNew;

$conn = ConnectPDO::getInstance();
$post = (isset($_POST) ? $_POST : []);

$ticket = treatArrayKeyValue($post, 'numero', 'int');
if (empty($ticket)) {
    return false;
}

$allowTicketsDelegation = getConfigValue($conn, 'ALLOW_TICKETS_DELEGATION') ?? 0;

$ticket_id = (isset($post['ticket_id']) && !empty($post['ticket_id']) && asEquals($post['ticket_id'], getGlobalTicketId($conn, $ticket)) ? noHtml($post['ticket_id']) : '');

$rating_id = (isset($post['rating_id']) && !empty($post['rating_id']) && asEquals($post['rating_id'], getGlobalTicketRatingId($conn, $ticket)) ? noHtml($post['rating_id']) : '');

$bypassAuth = ($ticket_id && $rating_id);

if ((!isset($_SESSION['s_logado']) || $_SESSION['s_logado'] == 0) && (!$bypassAuth)) {
    $_SESSION['session_expired'] = 1;
    echo "<script>top.window.location = '../../index.php'</script>";
    exit;
}

if (!$bypassAuth) {
    $auth = new AuthNew($_SESSION['s_logado'], $_SESSION['s_nivel'], 3, null, 'OR', 1);
}


$data = [];
$rateTypes = [];
$exception = "";
$now = date('Y-m-d H:i:s');
$mailNotification = "";
$data['success'] = true;
$data['message'] = "";
// $user = (isset($_SESSION['s_uid']) ? (int)$_SESSION['s_uid'] : '');
$user = (isset($_SESSION['s_uid']) ? (int)$_SESSION['s_uid'] : 0);

$data['numero'] = $ticket;

$config = getConfig($conn);
$mail = new Email();
$mail->configureMailer();
$mailConfig = getMailConfig($conn);

$ticketData = getTicketData($conn, $data['numero']);

$treater = $ticketData['operador'];
$operatorInfo = getUserById($conn, $treater);

$hasRatingRow = hasRatingRow($conn, $data['numero']);

$onlyBusinessDays = ($config['conf_only_weekdays_to_count_after_done'] ? true : false);


/* Informações sobre a área destino */
$infoAreaTo = ($ticketData['sistema'] != '-1' ? getAreaInfo($conn, $ticketData['sistema']) : []);

if (!$bypassAuth) {
    $isCoAuthor = $allowTicketsDelegation && isUserCoAuthorForTicket($conn, $_SESSION['s_uid'], $ticket);
} else {
    $isCoAuthor = $allowTicketsDelegation;
}

/* Apenas o solicitante ou usuários delegados podem validar e avaliar o atendimento */
if ($user != $ticketData['aberto_por'] && !$bypassAuth && !$isCoAuthor) {
    return false;
}


if ($bypassAuth && $user === 0) {
    $user = $ticketData['aberto_por'];
}

if (isRated($conn, $data['numero'])) {
    $data['success'] = false;
    $data['message'] = message('warning', '', trans('MSG_TICKET_ALREADY_APPROVED_AND_RATED'), '');
    echo json_encode($data);
    return false;
}

// if ($config['conf_closing_mode'] != 2) {
//     return false;
// }

$doneStatus = $config['conf_status_done'];
if ($ticketData['status'] != $doneStatus) {
    return false;
}

/* Checar o limite de tempo para a validacao do atendimento */
if (!empty($ticketData['data_fechamento'])) {
    
    $deadlineToApprove = addDaysToDate($ticketData['data_fechamento'], $config['conf_time_to_close_after_done'], $onlyBusinessDays);
    
    if (date('Y-m-d H:i:s') > $deadlineToApprove) {
        $data['success'] = false;
        $data['message'] = message('warning', '', trans('MSG_EXPIRED_TIME_TO_APPROVE'), '');
        echo json_encode($data);
        return false;
    }
    
}

$data['approved'] = (isset($post['approved']) && $post['approved'] == "true" ? 1 : 0);
$data['new_status'] = ($data['approved'] ? 4 : (int)$config['conf_status_done_rejected']);
$data['entry_type'] = ($data['approved'] ? 13 : 14);
$data['operation_type'] = ($data['approved'] ? 7 : 8);
$data['msg_string'] = ($data['approved'] ? 'MSG_SERVICE_APPROVED_AND_RATED' : 'MSG_SERVICE_REJECTED');
$data['msg_style'] = ($data['approved'] ? 'success' : 'info');
$data['service_done_comment'] = (isset($post['service_done_comment']) && !empty($post['service_done_comment']) ? noHtml($post['service_done_comment']) : '');

$textToNotification = $data['service_done_comment'];

$rateTypes['great'] = (isset($post['rating_great']) && $post['rating_great'] == "true" ? 1 : 0);
$rateTypes['good'] = (isset($post['rating_good']) && $post['rating_good'] == "true" ? 1 : 0);
$rateTypes['regular'] = (isset($post['rating_regular']) && $post['rating_regular'] == "true" ? 1 : 0);
$rateTypes['bad'] = (isset($post['rating_bad']) && $post['rating_bad'] == "true" ? 1 : 0);

$data['rate'] = 'great'; /* Padrão */
$data['auto_rate'] = 1;
foreach ($rateTypes as $key => $rate) {
    if ($rate == 1) {
        $data['rate'] = $key;
        $data['auto_rate'] = 0;
        break;
    }
}


if (empty($data['service_done_comment'])) {
    $data['success'] = false;
    $data['message'] = message('warning', '', trans('MSG_EMPTY_DATA'), '');
    $data['field_id'] = "service_done_comment";
    echo json_encode($data);
    return false;
}

/* Se há sessão ativa e não for link público */
if (!$bypassAuth) {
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
}



//Checa se já existe algum registro de log - caso não existir grava o estado atual
// $firstLog = firstLog($conn, $data['numero'],'NULL', 1);
$mappedTicketData = mapTicketDataToLogPost($ticketData);
$firstLog = recordLog($conn, $ticket, [], $mappedTicketData, 0, $ticketData['aberto_por'], true, $now);


/* Array para a funcao recordLog */
$arrayBeforePost = [];
$arrayBeforePost['status_cod'] = $ticketData['status'];

$terms = "";
if (!$data['approved']) {
    $terms = ", data_fechamento = NULL ";
}

$sql = "UPDATE ocorrencias SET `status`= :status {$terms} WHERE numero = :numero";
try {
    $res = $conn->prepare($sql);
    $res->bindValue(':status', $data['new_status']);
    $res->bindValue(':numero', $data['numero']);
    $res->execute();

    if (!$data['approved']) {
        $qryDelSolution = "DELETE FROM solucoes WHERE numero = :numero";
        $res = $conn->prepare($qryDelSolution);
        $res->bindValue(':numero', $data['numero']);
        $res->execute();
        
        if ($hasRatingRow) {
            /* update do contador da rejeição */
            $sql = "UPDATE tickets_rated SET 
                        rejected_count = rejected_count + 1 
                    WHERE ticket = :ticket;
            ";
        } else {
            /* Gravação da rejeicao */
            $sql = "INSERT INTO tickets_rated 
                (ticket, rate, automatic_rate, rejected_count) 
            VALUES (:ticket, null, 0, 1 )";
        }
        
        try {
            $res = $conn->prepare($sql);
            $res->bindValue(':ticket', $data['numero']);
            $res->execute();
        }
        catch (\Exception $e) {
            logDatabaseError($e, __METHOD__);
        }

    } else {
        
        $blockParams = [];
        $blockParams['ticket'] = $data['numero'];
        $blockParams['rate'] = $data['rate'];
        $blockParams['rate_date'] = date('Y-m-d H:i:s');
        $blockParams['automatic_rate'] = $data['auto_rate'];

        if ($hasRatingRow) {
            /* Atualização da avaliação */
            $sql = "UPDATE tickets_rated SET
                        rate = :rate, 
                        rate_date = :rate_date,
                        automatic_rate = :automatic_rate
                    WHERE ticket = :ticket ";
        } else {
            /* Gravação da avaliação */
            $sql = "INSERT INTO tickets_rated 
            (ticket, rate, rate_date, automatic_rate) 
            VALUES (:ticket, :rate, :rate_date, :automatic_rate) ";
        }
        
        try {
            $res = $conn->prepare($sql);
            $res->execute($blockParams);
        }
        catch (\Exception $e) {
            logDatabaseError($e, __METHOD__);
        }
    }
    
    
    $sql = "INSERT INTO assentamentos 
                (ocorrencia, assentamento, created_at, responsavel, tipo_assentamento) 
            values 
                (:numero, :entry, :created_at, :logged, :entry_type)";
    try {
        $result = $conn->prepare($sql);
        $result->bindValue(':numero', $data['numero']);
        $result->bindValue(':entry', $data['service_done_comment']);
        $result->bindValue(':created_at', $now);
        $result->bindValue(':logged', $user);
        $result->bindValue(':entry_type', $data['entry_type']);
        $result->execute();

        $notice_id = $conn->lastInsertId();
        setUserTicketNotice($conn, 'assentamentos', $notice_id);

        
        /* Para adicionar o link para o chamado nas notificações diretas para delegados */
        $ticketNumberSeparator = "%tkt%{$data['numero']}";
        $textToNotification .= ': ' .$ticketNumberSeparator;
        $coAuthors = [];
        $arrayRecipients = [];
        
        /* Usuários delegados, caso aplicável */
        if ($allowTicketsDelegation) {
            $coAuthors = getTicketCoAuthors($conn, $data['numero']);
            foreach ($coAuthors as $coAuthor) {
                $arrayRecipients[] = [
                    'email' => $coAuthor['email'],
                    'nome' => $coAuthor['nome'],
                    'aberto_por_delegado' => $coAuthor['nome'],
                    'user_id_for_notification' => $coAuthor['user_id']
                ];
            }
        }

        /* Loop para notificações para usuários delegados */
        foreach ($arrayRecipients as $recipient) {

            if ($recipient['user_id_for_notification'] && $recipient['user_id_for_notification'] != $user) {
                $sentNotification = setUserNotification($conn, $recipient['user_id_for_notification'], 2, $textToNotification, $_SESSION['s_uid'] ?? 0);
                if (!$sentNotification) {
                    error_log("Failed to send notification to user: " . $recipient['user_id_for_notification']);
                }
            }
        }


    }
    catch (\Exception $e) {
        logDatabaseError($e, __METHOD__);
    }


    /* Gravação da data na tabela tickets_stages */
    /* A primeira entrada serve apenas para gravar a conclusão do status anterior ao encerramento */
    $stopTimeStage = insert_ticket_stage($conn, $data['numero'], 'stop', $data['new_status'], $treater, $now);
    /* As duas próximas entradas servem para lançar o status de encerramento - o tempo nao será contabilizado */
    $stopTimeStage = insert_ticket_stage($conn, $data['numero'], 'start', $data['new_status'], $treater, $now);
    
    if ($data['new_status'] == 4) {
        $stopTimeStage = insert_ticket_stage($conn, $data['numero'], 'stop', $data['new_status'], $treater, $now);
    }

    /* Array para a função recordLog */
    $afterPost = [];
    $afterPost['status'] = $data['new_status'];

    /* Função que grava o registro de alterações do chamado */
    $recordLog = recordLog($conn, $data['numero'], $arrayBeforePost, $afterPost, $data['operation_type'], $user, false, $now);

}
catch (\Exception $e) {
    logDatabaseError($e, __METHOD__);
    $data['success'] = false;
    $data['message'] = message('danger', '', trans('MSG_ERR_DATA_UPDATE'), '');
    echo json_encode($data);
    return false;
}

/* Variáveis de ambiente para envio de e-mail */
$vars = getEnvVarsValues($conn, $data['numero']);

if (!$data['approved'] && !empty($infoAreaTo)) {
    /** 
     * Enviar email para a área
    */

    $mailSendMethod = 'send';
    if ($mailConfig['mail_queue']) {
        $mailSendMethod = 'queue';
    }

    $event = "rejeitado-para-area";
    $eventTemplate = getEventMailConfig($conn, $event);

    /* Disparo do e-mail (ou fila no banco) para a área de atendimento */
    $mail->bootstrap(
        transvars($eventTemplate['msg_subject'], $vars),
        transvars($eventTemplate['msg_body'], $vars),
        $infoAreaTo['email'],
        $infoAreaTo['area_name'],
        $data['numero']
    );

    if (!$mail->{$mailSendMethod}()) {
        $mailNotification .= "<hr>" . trans('EMAIL_NOT_SENT') . "<hr>" . $mail->message()->getText();
    }
}

if (!$data['approved']) {
    /** Envia email para o operador responsavel */
    $mailSendMethod = 'send';
    if ($mailConfig['mail_queue']) {
        $mailSendMethod = 'queue';
    }

    $event = "rejeitado-para-operador";
    $eventTemplate = getEventMailConfig($conn, $event);

    /* Disparo do e-mail (ou fila no banco) para o operador responsável pelo atendimento */
    $mail->bootstrap(
        transvars($eventTemplate['msg_subject'], $vars),
        transvars($eventTemplate['msg_body'], $vars),
        $operatorInfo['email'],
        $operatorInfo['nome'],
        $data['numero']
    );

    if (!$mail->{$mailSendMethod}()) {
        $mailNotification .= "<hr>" . trans('EMAIL_NOT_SENT') . "<hr>" . $mail->message()->getText();
    }

}


$_SESSION['flash'] = message($data['msg_style'], '', trans($data['msg_string']) . $exception . $mailNotification, '', '');
echo json_encode($data);
return true;