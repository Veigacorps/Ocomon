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

use OcomonApi\Support\Email;
use includes\classes\ConnectPDO;

$conn = ConnectPDO::getInstance();

use includes\classes\AuthNew;
$auth = new AuthNew($_SESSION['s_logado'], $_SESSION['s_nivel'], 2, null, 'OR', 1);
$return = [];
$erro = false;
$mailNotification = "";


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



$config = getConfig($conn);
$mailConfig = getMailConfig($conn);
/* Informações sobre a área destino */
$rowAreaTo = getAreaInfo($conn, $config['conf_wrty_area']);

$mail = new Email();
$mail->configureMailer();


$mailSendMethod = 'send';
if ($mailConfig['mail_queue']) {
    $mailSendMethod = 'queue';
}


if ($config['conf_days_bf'] != 0) {

    $config['conf_days_bf'] = (int)$config['conf_days_bf'];

    $qryWarranty = "SELECT e.estoq_cod, e.estoq_sn, e.estoq_partnumber, e.estoq_nf, 
        i.item_nome AS tipo, model.mdit_fabricante as fabricante, model.mdit_desc as modelo, 
        model.mdit_desc_capacidade as capacidade, model.mdit_sufixo as sufixo, 

        f.forn_nome as fornecedor, l.local as local,

        ew.ew_sent_first_alert as first_alert, ew.ew_sent_last_alert as last_alert,

        date_add(date_format(e.estoq_data_compra, '%Y-%m-%d') , INTERVAL t.tempo_meses MONTH) AS vencimento 

        FROM  
        estoque e  
        left join email_warranty ew on e.estoq_cod = ew.ew_piece_id 

        left join fornecedores f on f.forn_cod = e.estoq_vendor 

        left join localizacao l on l.loc_id = e.estoq_local,  

        tempo_garantia t, modelos_itens model, itens i 
        WHERE  

        date_add(date_format(e.estoq_data_compra, '%Y-%m-%d'), INTERVAL t.tempo_meses MONTH) >= 
        date_add(date_format(curdate(), '%Y-%m-%d'), INTERVAL 0 DAY) 

        AND 

        date_add(date_format(e.estoq_data_compra, '%Y-%m-%d'), INTERVAL t.tempo_meses MONTH) <= 
        date_add(date_format(curdate(), '%Y-%m-%d'), INTERVAL " . $config['conf_days_bf'] . " DAY) 

        AND e.estoq_warranty = t.tempo_cod AND e.estoq_tipo = i.item_cod 
        AND e.estoq_desc = model.mdit_cod 

        AND ((ew.ew_sent_first_alert is null OR ew.ew_sent_first_alert=0))

        ORDER BY vencimento, modelo";

    try {
        $resultWarranty = $conn->prepare($qryWarranty);
        $resultWarranty->execute();
    
        $event = 'mail-about-warranty';
        $eventTemplate = getEventMailConfig($conn, $event);
    
    
        foreach ($resultWarranty->fetchAll() as $rowWrt) {

            $vars = [];
            $vars['%serial%'] = $rowWrt['estoq_sn'];
            $vars['%partnumber%'] = $rowWrt['estoq_partnumber'];
            $vars['%tipo%'] = $rowWrt['tipo'];
            $vars['%modelo%'] = $rowWrt['fabricante'] . "&nbsp;" . $rowWrt['modelo'] . "&nbsp;" . $rowWrt['capacidade'] . "&nbsp;" . $rowWrt['sufixo'];
            $vars['%vencimento%'] = $rowWrt['vencimento'];
            $vars['%notafiscal%'] = $rowWrt['estoq_nf'];
            $vars['%fornecedor%'] = $rowWrt['fornecedor'];
            $vars['%local%'] = $rowWrt['local'];

            /* Disparo do e-mail (ou fila no banco) para a área de atendimento */
            $mail->bootstrap(
                transvars($eventTemplate['msg_subject'], $vars),
                transvars($eventTemplate['msg_body'], $vars),
                $rowAreaTo['email'],
                $rowAreaTo['area_name']
            );

            if (!$mail->{$mailSendMethod}()) {
                error_log("Failed to send email: " . $mail->message()->getText());
            }

            try {
                $findMailSent = "SELECT * FROM email_warranty 
                            WHERE 
                                ew_piece_id = :piece_id ";
                $execFindMailSent = $conn->prepare($findMailSent);
                $execFindMailSent->execute(array(':piece_id' => $rowWrt['estoq_cod']));
                $found = $execFindMailSent->rowCount();

                if ($found) {
                    try {
                        $updMailSent = "UPDATE email_warranty SET 
                            ew_piece_id = :piece_id,
                            ew_sent_first_alert = 1, 
                            ew_sent_last_alert = 0
                            ";
                        $execUpdMailSent = $conn->prepare($updMailSent);
                        $execUpdMailSent->execute(array(':piece_id' => $rowWrt['estoq_cod']));
                    } catch (\Exception $e) {
                        logDatabaseError($e, __METHOD__);
                    }
                    
                } else {
                    try {
                        $insMailSent = "INSERT INTO email_warranty 
                                            (ew_piece_id,ew_sent_first_alert,ew_sent_last_alert) 
                                            values (:piece_id, 1, 0)
                                            ";
                        $execInsMailSent = $conn->prepare($insMailSent);
                        $execInsMailSent->execute(array(':piece_id' => $rowWrt['estoq_cod']));
                    } catch (\Exception $e) {
                        logDatabaseError($e, __METHOD__);
                    }
                }
            } catch (\Exception $e) {
                logDatabaseError($e, __METHOD__);
            }
        }
    }
    catch (\Exception $e) {
        logDatabaseError($e, __METHOD__);
    }

}
echo json_encode(['success' => true]);
return true;

