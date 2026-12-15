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

require_once __DIR__ . "/" . "../../includes/classes/ConnectPDO.php";

// use OcomonApi\Support\Email;
use includes\classes\ConnectPDO;

$conn = ConnectPDO::getInstance();

use includes\classes\AuthNew;
$auth = new AuthNew($_SESSION['s_logado'], $_SESSION['s_nivel'], 2, null, 'OR', 1);
$exception = "";
$data = [];
$data['success'] = true;
$entry = trans('ENTRY_RESOURCE_ALLOCATED');
$entryType = 18;
$now = date("Y-m-d H:i:s");

$post = $_POST;
$data['author'] = $_SESSION['s_uid'];
$data['numero'] = treatArrayKeyValue($post, 'numero', 'int');
if (empty($data['numero'])) {
    exit;
}


$ticketData = getTicketData($conn, $data['numero']);
if (empty($ticketData)) {
    exit;
}

if (!empty($ticketData['data_fechamento'])) {
    /* Já encerrado */
    $data['success'] = false; 
    $data['message'] = message('warning', 'Ooops!', trans('HNT_TICKET_CLOSED'),'');

    echo json_encode($data);
    return false;
}

$data['resource_model'] = (isset($post['resource']) ? array_map('noHtml', $post['resource']) : "");
$data['resources'] = [];

function arrayHasDuplicates(array $array) {
    return count($array) !== count(array_unique($array));
}



if (!empty($data['resource_model'])) {

    if (arrayHasDuplicates($data['resource_model'])) {
        $data['success'] = FALSE; 
        $data['message'] = trans('MSG_RESOURCE_ALREADY_ALLOCATED');
        $data['message'] = message('warning', '', $data['message'], '', '');

        echo json_encode($data);
        return true;
    }

    $data['resource_model'] = array_unique($data['resource_model']);
    foreach ($data['resource_model'] as $key => $model) {
        
        if (!empty($model)) {
            
            $data['resources']['model'][] = $model;
            $data['resources']['amount'][] = (int) $post['amount'][$key];
            
            $modelData = getPriceFromAssetModel($conn, $model);
            if (!empty($modelData) && array_key_exists('comp_valor', $modelData)) {
                $data['resources']['unitary_price'][] = $modelData['comp_valor'] ?? 0;
            } else {
                $data['resources']['unitary_price'][] = 0;
            }
        }
    }
}

if (!csrf_verify($post)) {
    $data['success'] = false; 
    $data['message'] = message('warning', 'Ooops!', trans('FORM_ALREADY_SENT'),'');

    echo json_encode($data);
    return false;
}


// Atualiza a tabela tickets_x_resources
$sql = "UPDATE tickets_x_resources SET is_current = 0 WHERE ticket = :ticket ";
try {
    $res = $conn->prepare($sql);
    $res->bindValue(':ticket', $data['numero']);
    $res->execute();

    // Novos valores na tabela tickets_x_resources
    if (array_key_exists('model', $data['resources'])) {
        foreach ($data['resources']['model'] as $key => $model) {
            $sql = "INSERT INTO tickets_x_resources SET 
                        ticket = :ticket,
                        model_id = :model_id,
                        amount = :amount,
                        unitary_price = :unitary_price,
                        author = :author
                    ";
            try {
                $res = $conn->prepare($sql);
                $res->bindValue(':ticket', $data['numero']);
                $res->bindValue(':model_id', $model);
                $res->bindValue(':amount', $data['resources']['amount'][$key]);
                $res->bindValue(':unitary_price', $data['resources']['unitary_price'][$key]);
                $res->bindValue(':author', $data['author']);
                $res->execute();
            
            
                /* Tipo de assentamento: 18 - Alocação de recursos */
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
                            :ticket,
                            :entry_text, 
                            :now, 
                            :logged, 
                            :entry_type
                        )";

                try {
                    $result = $conn->prepare($sql);
                    $result->bindValue(':ticket', $data['numero']);
                    $result->bindValue(':entry_text', $entry);
                    $result->bindValue(':now', $now);
                    $result->bindValue(':logged', $data['author']);
                    $result->bindValue(':entry_type', $entryType);
                    $result->execute();

                    $notice_id = $conn->lastInsertId();
                    $ticketData = getTicketData($conn, $data['numero'], ['aberto_por']);
                    if ($_SESSION['s_uid'] != $ticketData['aberto_por']) {
                        setUserTicketNotice($conn, 'assentamentos', $notice_id);
                    }
                }
                catch (\Exception $e) {
                    logDatabaseError($e, __METHOD__);
                }
            
            } catch (\Exception $e) {
                logDatabaseError($e, __METHOD__);
            }
        }
    }
} catch (\Exception $e) {
    logDatabaseError($e, __METHOD__);
}

$data['success'] = true; 
$data['message'] = trans('MSG_SUCCESS_RESOURCE_UPDATED');
$_SESSION['flash'] = message('success', '', $data['message'], '');

echo json_encode($data);
return true;

