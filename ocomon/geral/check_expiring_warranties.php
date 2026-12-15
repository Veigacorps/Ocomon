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
$auth = new AuthNew($_SESSION['s_logado'], $_SESSION['s_nivel'], 2);
$return = [];
$erro = false;
$exception = "";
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



$mail = new Email();
$mail->configureMailer();

$config = getConfig($conn);
$mailConfig = getMailConfig($conn);
/* Informações sobre a área destino */
$targetAreaData = getAreaInfo($conn, $config['conf_wrty_area']);

$days = (int)$config['conf_days_bf'] ?? 0; /* Quantidade de dias de antecedência para o envio do e-mail */


if ($days != 0) {

    $qryWarranty = 
    "SELECT
    e.comp_cod,
    u.inst_nome AS unit,
    e.comp_inv AS tag,
    l.local AS department,
    e.comp_sn AS serial_number,
    e.comp_nf AS invoice_number,
    t.tipo_nome AS equipment_type,
    f.fab_nome AS manufacturer,
    m.marc_nome AS model,
    fo.forn_nome AS supplier,
    DATE_ADD(
        e.comp_data_compra,
        INTERVAL wt.tempo_meses MONTH
        ) AS expiring_date
        
        FROM equipamentos e
        
        INNER JOIN instituicao u
        ON u.inst_cod = e.comp_inst
        
        INNER JOIN localizacao l
        ON l.loc_id = e.comp_local
        
        INNER JOIN tempo_garantia wt
        ON wt.tempo_cod = e.comp_garant_meses
        
        INNER JOIN tipo_equip t
        ON t.tipo_cod = e.comp_tipo_equip
        
        INNER JOIN marcas_comp m
        ON m.marc_cod = e.comp_marca
        
        LEFT JOIN fabricantes f
        ON f.fab_cod = e.comp_fab
        
        LEFT JOIN fornecedores fo
        ON fo.forn_cod = e.comp_fornecedor
        
        LEFT JOIN email_warranty_equipment es
        ON es.equipment_id = e.comp_cod
        
        WHERE
        es.sent_date IS NULL
        AND DATE_SUB(
            DATE_ADD(e.comp_data_compra,
            INTERVAL wt.tempo_meses MONTH),
            INTERVAL :days_before DAY
            )
            BETWEEN CURDATE() - INTERVAL :days_before DAY
            AND CURDATE()
            
            ORDER BY
            expiring_date,
            model
            LIMIT 10
            "; /* Limitado em 10 registros por consulta para evitar gargalo no envio de e-mails */

    try {
        $resultInWarranty = $conn->prepare($qryWarranty);
        $resultInWarranty->bindValue(':days_before', $days, PDO::PARAM_INT);
        $resultInWarranty->execute();
    }
    catch (\Exception $e) {
        logDatabaseError($e, __METHOD__);
        return;
    }


    $mailSendMethod = 'send';
    if ($mailConfig['mail_queue']) {
        $mailSendMethod = 'queue';
    }

    $event = "mail-about-warranty";
    $eventTemplate = getEventMailConfig($conn, $event);

    foreach ($resultInWarranty->fetchAll() as $rowWrt) {

        $vars = array();
        $vars['%serial%'] = $rowWrt['serial_number'];
        $vars['%tipo%'] = $rowWrt['equipment_type'];
        $vars['%modelo%'] = $rowWrt['model'];
        $vars['%vencimento%'] = dateScreen($rowWrt['expiring_date'],1);
        $vars['%notafiscal%'] = $rowWrt['invoice_number'];
        $vars['%fornecedor%'] = $rowWrt['supplier'];
        $vars['%local%'] = $rowWrt['department'];
        $vars['%departamento%'] = $rowWrt['department'];
        $vars['%etiqueta%'] = $rowWrt['tag'];
        $vars['%unidade%'] = $rowWrt['unit'];


        /* Disparo do e-mail (ou fila no banco) para a área de atendimento */
        $mail->bootstrap(
            transvars($eventTemplate['msg_subject'], $vars),
            transvars($eventTemplate['msg_body'], $vars),
            $targetAreaData['email'],
            $targetAreaData['area_name']
        );

        if (!$mail->{$mailSendMethod}()) {
            error_log('Failed to send email: ', $mail->message()->getText());
        } else {
            $sql = "INSERT INTO email_warranty_equipment 
            (
                equipment_id
            )
            VALUES 
            (
                :equipment_id
            )
            ";

            try {
                $res = $conn->prepare($sql);
                $res->bindValue(':equipment_id', $rowWrt['comp_cod']);
                $res->execute();
            }
            catch (\Exception $e) {
                logDatabaseError($e, __METHOD__);
            }
        }
    }
}
echo json_encode(['success' => true]);
return true;

