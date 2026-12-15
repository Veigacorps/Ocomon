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
require_once __DIR__ . "/" . "../../includes/classes/ConnectPDO.php";
require_once __DIR__ . "/" . "../../includes/functions/ticket_delegate_functions.php";

use OcomonApi\Support\Email;
use includes\classes\ConnectPDO;

$conn = ConnectPDO::getInstance();

use includes\classes\AuthNew;
$auth = new AuthNew($_SESSION['s_logado'], $_SESSION['s_nivel'], 3, null, 'OR', 1);
$return = [];
$return['success'] = true;
$erro = false;
$exception = "";
$now = date('Y-m-d H:i:s');
$data = [];

$allowTicketsDelegation = getConfigValue($conn, 'ALLOW_TICKETS_DELEGATION') ?? 0;


$post = $_POST;
$numero = treatArrayKeyValue($post, 'numero', 'int');
if (empty($numero)) {
    exit;
}
$ticketData = getTicketData($conn, $numero);
if (empty($ticketData)) {
    exit;
}

$schedule_to = null;
// $data['is_scheduled'] = (isset($post['is_scheduled']) && !empty($post['is_scheduled']) ? 1 : 0);

$ticketWorkers = getTicketWorkers($conn, $numero);
$hasWorker = (empty($ticketWorkers) ? false : true);

$data['action'] = (isset($post['action']) && !empty($post['action']) ? noHtml($post['action']) : '');
$isUpdate = (isset($post['isUpdate']) && !empty($post['isUpdate']) ? $post['isUpdate'] : false);

$data['main_worker'] = treatArrayKeyValue($post, 'main_worker', 'int');
$data['aux_worker'] = (isset($post['aux_worker']) && !empty($post['aux_worker']) ? array_map('intval', $post['aux_worker']) : []);

$data['first_response'] = (isset($post['first_response']) ? ($post['first_response'] == "true" ? 1 : 0) : 0);

$data['schedule_date'] = treatArrayKeyValue($post, 'scheduleDate');

/* Apenas uma das duas informações podem estar vazias */
if ($data['action'] != 'open' && empty($data['main_worker']) && empty($data['schedule_date'])) {
    $return['success'] = false;
    $return['message'] = message('warning', '', trans('MSG_EMPTY_DATA'), '');
    $return['field_id'] = "idDate_schedule";
    echo json_encode($return);
    return false;
}

$data['entry_schedule'] = treatArrayKeyValue($post, 'entry_schedule');

if ($data['action'] == 'open') {
    
    if ($data['schedule_date'] && $data['main_worker']) {
        $data['entry_schedule'] = trans('MSG_TICKET_IS_SCHEDULED_TO_WORKER');
    } elseif($data['schedule_date']) {
        $data['entry_schedule'] = trans('MSG_SCHEDULED_AT_OPENING');
    } elseif ($data['main_worker']) {
        $data['entry_schedule'] = trans('MSG_ROUTED_AT_OPENING');
    }
} elseif (empty($data['entry_schedule'])) {
    $data['success'] = false;
    $data['message'] = message('warning', '', trans('MSG_EMPTY_DATA'), '');
    $data['field_id'] = "entry_schedule";
    echo json_encode($data);
    return false;
}

if (!empty($data['schedule_date'])) {
    $scheduleDate = $data['schedule_date'];
    $dataHoje = new DateTime();
    $scheduleDate = new DateTime(dateDB($scheduleDate));
    
    if ($scheduleDate < $dataHoje) {
        $return['success'] = false;
        $return['message'] = message('warning', '', trans('DATE_NEEDS_TO_BE_IN_FUTURE'), '');
        $return['field_id'] = "idDate_schedule";
        echo json_encode($return);
        return false;
    }

    $schedule_to = dateDB($data['schedule_date']);

}


//Checa se já existe algum registro de log - caso não existir grava o estado atual
$mappedTicketData = mapTicketDataToLogPost($ticketData);
$firstLog = recordLog($conn, $numero, [], $mappedTicketData, 0, $ticketData['aberto_por'], true);

$config = getConfig($conn);
$mailConfig = getMailConfig($conn);
$openerEmail = getOpenerEmail($conn, $numero);


/* Ver se o chamado está sendo encaminhado para operador */
if (!empty($data['main_worker'])) {

    if (empty($config['conf_status_scheduled_to_worker'])) {
        $return['success'] = false;
        $return['message'] = message('warning', '', trans('NEED_TO_CONFIG_SCHED_TO_WORKER_STATUS'), '');
        echo json_encode($return);
        return false;
    }

    if (!empty($data['schedule_date'])) {
        /* Agendado para o operador */
        $newStatus = $config['conf_status_scheduled_to_worker'];
    } elseif ($data['action'] == 'open') {
        $newStatus = $config['conf_foward_when_open'];
    } else {
        $newStatus = $config['conf_status_in_worker_queue'];
    }
} elseif ($data['action'] == 'open') {
    $newStatus = $config['conf_schedule_status']; //Status para agendamento na abertura
} else {
    $newStatus = $config['conf_schedule_status_2']; //Status para agendamento na edição
}
    

/* Informações sobre a área destino */
$rowAreaTo = getAreaInfo($conn, $ticketData['sistema']);

/* Para ser utilizado na notificação para operadores auxiliares */
$ticketNumberSeparator = "%tkt%{$numero}";

/* Array para a funcao recordLog */
$arrayBeforePost = [];
$arrayBeforePost['status_cod'] = $ticketData['status'];
$arrayBeforePost['oco_scheduled_to'] = $ticketData['oco_scheduled_to'];
$arrayBeforePost['operador_cod'] = $ticketData['operador'];



if (!empty($ticketData['data_fechamento'])) {
    /* Já encerrado */
    $return['message'] = trans('HNT_TICKET_CLOSED');
    echo json_encode($return);
    return true;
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



if (!empty($data['schedule_date']))  {
    /* Agendamento */
    $sql = "UPDATE ocorrencias SET oco_scheduled = 1, oco_scheduled_to = :schedule_to, `status` = :status WHERE numero = :numero";

    try {
        $result = $conn->prepare($sql);
        $result->bindValue(':schedule_to', $schedule_to);
        $result->bindValue(':status', $newStatus);
        $result->bindValue(':numero', $numero);
        $result->execute();
    }
    catch (\Exception $e) {
        logDatabaseError($e, __METHOD__);
        $erro = true;
        return true;
    }
} elseif (!empty($data['main_worker'])) {
    /* Apenas encaminhamento do chamado */
    $sql = "UPDATE ocorrencias SET `status` = :status, `operador` = :operador WHERE numero = :numero";

    try {
        $result = $conn->prepare($sql);
        $result->bindValue(':status', $newStatus);
        $result->bindValue(':operador', $data['main_worker']);
        $result->bindValue(':numero', $numero);
        $result->execute();
    }
    catch (\Exception $e) {
        logDatabaseError($e, __METHOD__);
        $erro = true;
        return true;
    }
}


/**
 * Opção de configuração para definir se o encaminhamento será marcado como primeira resposta
 */
$set_response = $config['set_response_at_routing'];

/* Demanda para marcar como primeira resposta */
if (empty($ticketData['data_atendimento']) && ($set_response == 'always' || $set_response == 'choice')) {
    
    if (($set_response == 'choice' && $data['first_response']) || ($set_response == 'always')) {
        $sql = "UPDATE ocorrencias SET data_atendimento = :date WHERE numero = :numero";
        try {
            $res = $conn->prepare($sql);
            $res->bindValue(':date', $now);
            $res->bindValue(':numero', $numero);
            $res->execute();
        } catch (\Exception $e) {
            logDatabaseError($e, __METHOD__);
        }
    }
}



/* Inserções sobre agendamento para operador */
if (!empty($data['main_worker'])) {
    if (!$hasWorker) {

        $sql = "INSERT INTO `ticket_x_workers` 
                    (ticket, user_id, main_worker, assigned_at) 
                VALUES 
                    (:ticket, :user_id, :main_worker, :assigned_at)";
        
        try {
            $res = $conn->prepare($sql);
            $res->bindValue(':ticket', $numero);
            $res->bindValue(':user_id', $data['main_worker']);
            $res->bindValue(':main_worker', 1);
            $res->bindValue(':assigned_at', $now);
            $res->execute();

            if (!empty($data['aux_worker'])) {
                foreach ($data['aux_worker'] as $aux) {
                    $sql = "INSERT INTO `ticket_x_workers` 
                                (ticket, user_id, main_worker, assigned_at) 
                            VALUES 
                                (:ticket, :user_id, :main_worker, :assigned_at) ";
                    
                    try {
                        $res = $conn->prepare($sql);
                        $res->bindValue(':ticket', $numero);
                        $res->bindValue(':user_id', $aux);
                        $res->bindValue(':main_worker', 0);
                        $res->bindValue(':assigned_at', $now);
                        $res->execute();


                        if ($aux != $_SESSION['s_uid']) {
                            setUserNotification($conn, $aux, 1, trans('YOU_WERE_ADDED_AS_AUXILIAR') . ': ' . $ticketNumberSeparator, $_SESSION['s_uid']);
                        }

                    }
                    catch (\Exception $e) {
                        logDatabaseError($e, __METHOD__);
                    }
                }
            }
        } catch (\Exception $e) {
            logDatabaseError($e, __METHOD__);
        }

        /* Inserção dos dados estendidos da ocorrência */
        if (!empty($data['main_worker'])) {
            setOrUpdateTicketExtendedInfoByCols($conn, $numero, ['main_worker'], [$data['main_worker']]);
        }
    } elseif ($isUpdate) {
        
        if (!empty($data['main_worker'])) {
            setOrUpdateTicketExtendedInfoByCols($conn, $numero, ['main_worker'], [$data['main_worker']]);
        }
    
        /* Atualização dos operadors auxiliares - Parte 1 */
        $sql = "DELETE FROM ticket_x_workers WHERE ticket = :ticket";
        try {
            $res = $conn->prepare($sql);
            $res->bindValue(':ticket', $numero);
            $res->execute();
        } catch (\Exception $e) {
            logDatabaseError($e, __METHOD__);
        }

        /* Atualização dos operadors alocados - Responsável */
        $sql = "INSERT INTO 
                    `ticket_x_workers` 
                    (ticket, user_id, main_worker, assigned_at) 
                VALUES 
                    (:ticket, :user_id, :main_worker, :assigned_at)";
        try {
            $res = $conn->prepare($sql);
            $res->bindValue(':ticket', $numero);
            $res->bindValue(':user_id', $data['main_worker']);
            $res->bindValue(':main_worker', 1);
            $res->bindValue(':assigned_at', $now);
            $res->execute();

        } catch (\Exception $e) {
            logDatabaseError($e, __METHOD__);
        }

        /* Atualização dos operadors alocados - Auxiliares */
        if (!empty($data['aux_worker'])) {
            foreach ($data['aux_worker'] as $aux) {
                $sql = "INSERT INTO 
                            `ticket_x_workers` 
                            (ticket, user_id, main_worker, assigned_at) 
                        VALUES 
                            (:ticket, :user_id, :main_worker, :assigned_at) ";
                try {
                    $res = $conn->prepare($sql);
                    $res->bindValue(':ticket', $numero);
                    $res->bindValue(':user_id', $aux);
                    $res->bindValue(':main_worker', 0);
                    $res->bindValue(':assigned_at', $now);
                    $res->execute();

                    if ($aux != $_SESSION['s_uid']) {
                        setUserNotification($conn, $aux, 1, trans('YOU_WERE_ADDED_AS_AUXILIAR') . ': ' . $ticketNumberSeparator, $_SESSION['s_uid']);
                    }

                } catch (\Exception $e) {
                    logDatabaseError($e, __METHOD__);
                }
            }
        }
    }
}


$user = (int)$_SESSION['s_uid'];

if (!empty($data['main_worker']) || !empty($data['schedule_date']))  {

    $treater = (!empty($data['main_worker'])) ? $data['main_worker'] : $user;

    /* Gravação da data na tabela tickets_stages */
    $stopTimeStage = insert_ticket_stage($conn, $numero, 'stop', $newStatus, $treater, $now);
    $startTimeStage = insert_ticket_stage($conn, $numero, 'start', $newStatus, $treater, $now);

    if (!empty($data['schedule_date']))  {
        $entryType = 7;
    } else {
        $entryType = 17;
    }

    /* Tipo de assentamento: 7 - Agendado na edição */
    $sql = "INSERT INTO assentamentos 
            (
                ocorrencia, 
                assentamento, 
                created_at, 
                responsavel, 
                tipo_assentamento
            ) 
                values 
            (
                :numero, 
                :entry, 
                :created_at, 
                :logged, 
                :entry_type
            )";

    try {
        $result = $conn->prepare($sql);
        $result->bindValue(':numero', $numero);
        $result->bindValue(':entry', $data['entry_schedule']);
        $result->bindValue(':created_at', $now);
        $result->bindValue(':logged', $user);
        $result->bindValue(':entry_type', $entryType);    
        $result->execute();

        $notice_id = $conn->lastInsertId();
        if ($_SESSION['s_uid'] != $ticketData['aberto_por']) {
            setUserTicketNotice($conn, 'assentamentos', $notice_id);
        }
    }
    catch (\Exception $e) {
        logDatabaseError($e, __METHOD__);
        $erro = true;
        return true;
    }

}

if (!$erro) {

    /* Array para a função recordLog */
    $afterPost = [];
    $afterPost['status'] = $newStatus;

    $msg = "";
    if (!empty($data['schedule_date']))  {

        $msg = trans('TICKET_SCHEDULED_SUCCESS');
        $operationType = 6;
        $afterPost['agendadoPara'] = $schedule_to;
        /* Função que grava o registro de alterações do chamado */
        $recordLog = recordLog($conn, $numero, $arrayBeforePost, $afterPost, $operationType, null, false, $now); 
        
        
    } elseif (!empty($data['main_worker'])) {
        
        $msg = trans('TICKET_ASSIGNED_TO_WORKER_SUCCESSFULLY');
        $operationType = 5;
        $afterPost['operador'] = $data['main_worker'];
        /* Função que grava o registro de alterações do chamado */
        $recordLog = recordLog($conn, $numero, $arrayBeforePost, $afterPost, $operationType, null, false, $now); 
    }
    
    if (!empty($msg)) {
        $_SESSION['flash'] = message('success', '', $msg, '', '');
    }

} else {
    $_SESSION['flash'] = message('danger', '', $return['message'], '', '');
}


/* Variáveis de ambiente para os e-mails */
$vars = array();
$vars = getEnvVarsValues($conn, $numero);
$mail = new Email();
$mail->configureMailer();
$mailSendMethod = 'send';
if ($mailConfig['mail_queue']) {
    $mailSendMethod = 'queue';
}


if (isset($post['sendEmailToArea']) && $post['sendEmailToArea'] == 'true' && $data['action'] != 'open') {
    $event = "agendamento-para-area";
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
        $mailNotification .= "<hr>" . trans('EMAIL_NOT_SENT') . "<hr>" . $mail->message()->getText();
        error_log('Failed to send email: ' . $mail->message()->getText());
    }
}


if ($schedule_to) {
    $event = "agendamento-para-usuario";
    $eventTemplate = getEventMailConfig($conn, $event);

    $openerData = getUserInfo($conn, $ticketData['aberto_por']);
    /* Para adicionar o link para o chamado nas notificações diretas para delegados */
    $ticketNumberSeparator = "%tkt%{$numero}";
    $textToNotification = $data['entry_schedule'];
    $textToNotification .= ': ' .$ticketNumberSeparator;
    $coAuthors = [];
    $arrayRecipients = [];

    /* Usuário solicitante original */
    $arrayRecipients[] = [
        'email' => $ticketData['contato_email'] ?? $openerData['email'],
        'nome' => $ticketData['contato'] ?? $openerData['nome'],
        'aberto_por_delegado' => $openerData['nome'],
        'user_id_for_notification' => 0 //esse usuário já é notificado pelo agendamento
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


    foreach ($arrayRecipients as $recipient) {
        
        
        if (isset($post['sendEmailToUser']) && $post['sendEmailToUser'] == 'true') {
            /* Envia emails tanto para o usuário original quanto para os delegados */
            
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
                $exception .= "<hr>" . trans('EMAIL_NOT_SENT') . "<hr>" . $mail->message()->getText();
                error_log("Failed to send email: " . $mail->message()->getText());
            }
        }

        if ($recipient['user_id_for_notification']) {
            $sentNotification = setUserNotification($conn, $recipient['user_id_for_notification'], 2, $textToNotification, $_SESSION['s_uid']);
            if (!$sentNotification) {
                error_log("Failed to send notification to user: " . $recipient['user_id_for_notification']);
            }
        }
    }
    /* Ajuste com o nome original do solicitante após o loop de envios */
    $vars['%aberto_por%'] = $openerData['nome'];
}


if (isset($post['sendEmailToWorkers']) && $post['sendEmailToWorkers'] == 'true') {
    
    $workersData = getTicketWorkers($conn, $numero);
    
    if (!empty($workersData)) {
        $event = "agendamento-para-operador";
        $eventTemplate = getEventMailConfig($conn, $event);

        foreach ($workersData as $worker) {

            /* Injeto os valores das variáveis específicas para esse evento */
            $vars['%funcionario%'] = $worker['nome'];
            $vars['%funcionario_email%'] = $worker['email'];
            
            /* Disparo do e-mail (ou fila no banco) para cada operador */
            $mail->bootstrap(
                transvars($eventTemplate['msg_subject'], $vars),
                transvars($eventTemplate['msg_body'], $vars),
                $worker['email'],
                $worker['nome'],
                $numero
            );

            if (!$mail->{$mailSendMethod}()) {
                error_log("Failed to send email: " . $mail->message()->getText());
            }
        }
    }
}

$return['message'] = "Sucesso!";
echo json_encode($return);
return true;

