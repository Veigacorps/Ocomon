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

use includes\classes\ConnectPDO;

$conn = ConnectPDO::getInstance();

use includes\classes\AuthNew;
$auth = new AuthNew($_SESSION['s_logado'], $_SESSION['s_nivel'], 3, null, 'OR', 1);

if (!isset($_POST['numero'])) {
    exit();
}

$config = getConfig($conn);
$status_to_worker_queue = (!empty($config['conf_status_in_worker_queue']) ? $config['conf_status_in_worker_queue'] : 2);
$now = date("Y-m-d H:i:s");


$erro = false;
$mensagem = "";
$assent = trans('TICKET_AUTO_GET_IN_QUEUE');

$sqlTicket = "SELECT 
                o.numero, o.operador, o.oco_scheduled_to, o.aberto_por, te.main_worker 
            FROM 
                ocorrencias o 
            LEFT JOIN tickets_extended te ON te.ticket = o.numero   
            WHERE o.oco_scheduled = 1 AND o.oco_scheduled_to <= :now ";

try {
    $resultTicket = $conn->prepare($sqlTicket);
    $resultTicket->bindValue(':now', $now, \PDO::PARAM_STR);
    $resultTicket->execute();
} catch (\Exception $e) {
    logDatabaseError($e, __METHOD__);
    return false;
}


$operationType = 6;

foreach ($resultTicket->fetchAll() as $row) {

    $ticketData = getTicketData($conn, $row['numero']);
    /* Array para a funcao recordLog - dados antes do update */
    $arrayBeforePost = [];
    $arrayBeforePost['status_cod'] = $ticketData['status'];
    $arrayBeforePost['oco_scheduled_to'] = $ticketData['oco_scheduled_to'];
    $arrayBeforePost['operador_cod'] = $ticketData['operador'];

    /* Array para a função recordLog */
    $afterPost = [];


    if ($row['main_worker']) {
        /* Agendado para funcionário */
        $worker = $row['main_worker'];
        $sqlUpdTicket = "UPDATE 
                            ocorrencias 
                        SET 
                            status = :status,
                            oco_scheduled = 0, 
                            operador = :worker 
                        WHERE 
                            numero = :numero ";

        $params = array(':status' => $status_to_worker_queue, ':worker' => $worker, ':numero' => $row['numero']);
    
        $afterPost['status'] = $status_to_worker_queue;   
    
    } else {
        $worker = $row['operador'];
        $sqlUpdTicket = "UPDATE ocorrencias SET status = 1, oco_scheduled = 0 WHERE numero = :numero";
        $params = array(':numero' => $row['numero']);

        $afterPost['status'] = 1;
    }

    try {
        $resultUpd = $conn->prepare($sqlUpdTicket);
        $resultUpd->execute($params);

    } catch (\Exception $e) {
        logDatabaseError($e, __METHOD__);
        $erro = true;
    }


    if (!$erro) {
        
        try {
            /* Tipo de assentamento: 6 - Caiu na fila de atendimento de forma automática após atingir a data de agendamento */
            $sqlAssent = "INSERT INTO assentamentos 
                (ocorrencia, assentamento, created_at, responsavel, tipo_assentamento) 
                values 
                (:numero, :assent, :created_at, 0 , 6 )"; //tratar usuario 0 (zero) para ser do sistema

            $resultAssent = $conn->prepare($sqlAssent);
            $resultAssent->bindParam(':numero', $row['numero'], \PDO::PARAM_STR);
            $resultAssent->bindParam(':assent', $assent, \PDO::PARAM_STR);
            $resultAssent->bindParam(':created_at', $row['oco_scheduled_to'], \PDO::PARAM_STR); //para garantir que a data de criacao seja a data de agendamento e evitar a diferença de tempo entre a data do agendamento e o momento em que o script é rodado.
            $resultAssent->execute();

            $notice_id = $conn->lastInsertId();
            
            /* Função que grava o registro de alterações do chamado */
            $recordLog = recordLog($conn, $row['numero'], $arrayBeforePost, $afterPost, $operationType, null, false, $row['oco_scheduled_to']);
            
            setUserTicketNotice($conn, 'assentamentos', $notice_id);
        } catch (\Exception $e) {
            logDatabaseError($e, __METHOD__);
            $erro = true;
        }
        
    }

    if (!$erro) {
        /* Gravação da data na tabela tickets_stages */
        $stopTimeStage = insert_ticket_stage($conn, $row['numero'], 'stop', 1, $worker, $row['oco_scheduled_to']);
        $startTimeStage = insert_ticket_stage($conn, $row['numero'], 'start', 1, $worker, $row['oco_scheduled_to']);
    }
}

/* $dataHoje = new DateTime();
$schedule_to = new DateTime(dateDB($_POST['date_schedule']));
 */
echo json_encode(['success' => true]);

return true;
