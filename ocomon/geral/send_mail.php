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
$auth = new AuthNew($_SESSION['s_logado'], $_SESSION['s_nivel'], 2, null, 'OR', 1);


$numero = treatArrayKeyValue($_POST, 'numero', 'int');

if (empty($numero)) {
    exit();
}

$uareas = explode(',', (string)$_SESSION['s_uareas']);

$ticketData = getTicketData($conn, $numero);
if (empty($ticketData)) {
	echo message('warning', 'Ooops!', trans('SOME_ERROR_DONT_PROCEED'), '', '', 1);
	return;
}
$isAdmin = $_SESSION['s_nivel'] == 1;
$isOperator = $_SESSION['s_nivel'] == 2;
$allowedOperator = ($isOperator && in_array($ticketData['sistema'], $uareas));

/* Ver regras para testar se o usuário tem, de fato, acesso ao ticket para poder enviar e-mails */
if (!$isAdmin && !$allowedOperator ) {
	$response['success'] = false;
	$response['message'] = 'You do not have permission to access this ticket.';
	$response['status'] = 'error';
	echo json_encode($response);
	exit;
}


$mailConfig = getMailConfig($conn);

$erro = false;
$mensagem = "";
$data = [];
$data['success'] = true;
$data['message'] = "";
$data['field_id'] = "";

$screenNotification = "";
$mailTo = treatArrayKeyValue($_POST, 'mailTo');
$mailToOthers = treatArrayKeyValue($_POST, 'mailToOthers');
$mailToCopy = treatArrayKeyValue($_POST, 'mailToCopy');
$subject = treatArrayKeyValue($_POST, 'subject');
$message = (isset($_POST['message']) && !empty(getPlainText($_POST['message'])) ? sanitizeSafeHtml($_POST['message']) : "");


if (empty($mailTo) || empty($subject) || empty($message)) {

    $fieldId = (empty($mailTo) ? 'mailTo' : (empty($subject) ? 'subject' : 'message'));
    $data = [];
    $data['success'] = false; 
    $data['field_id'] = $fieldId;
    $data['message'] = message('warning', 'Ooops!', trans('MSG_EMPTY_DATA'),'');

    echo json_encode($data);
    return false;
}

if (!valida('E-mail', $mailTo, 'MAILMULTI', 1, $screenNotification)) {
    $data = [];
    $data['success'] = false; 
    $data['field_id'] = "mailTo";
    $data['message'] = message('warning', 'Ooops!', $screenNotification,'');
    echo json_encode($data);
    return false;
}
if (!valida('E-mail', $mailToOthers, 'MAILMULTI', 0, $screenNotification)) {
    $data = [];
    $data['success'] = false; 
    $data['field_id'] = "mailToOthers";
    $data['message'] = message('warning', 'Ooops!', $screenNotification,'');
    echo json_encode($data);
    return false;
}
if (!valida('E-mail', $mailToCopy, 'MAILMULTI', 0, $screenNotification)) {
    $data = [];
    $data['success'] = false; 
    $data['field_id'] = "mailToCopy";
    $data['message'] = message('warning', 'Ooops!', $screenNotification,'');
    echo json_encode($data);
    return false;
}


if (!csrf_verify($_POST)) {
    $data = [];
    $data['success'] = false; 
    $data['message'] = message('warning', 'Ooops!', trans('FORM_ALREADY_SENT'),'');

    echo json_encode($data);
    return false;
}


/* Variáveis de ambiente para os e-mails */
$vars = array();
$vars = getEnvVarsValues($conn, $numero);


$bodyTranslated = "";
$subjectTranslated = "";
$subjectTranslated = noHtml(transvars($subject, $vars));
$bodyTranslated = transvars($message, $vars);	
    
$qryMailArea = "SELECT u.nome, s.sistema, s.sis_email as replyto FROM usuarios u, sistemas s ".
                "WHERE u.user_id = ? and s.sis_id = u.AREA";
$execMailArea = $conn->prepare($qryMailArea);
$execMailArea->execute([$_SESSION['s_uid']]);
$rowMailArea = $execMailArea->fetch();


$msg = "";


    try {

        if (mail_send($mailConfig, $mailTo, $mailToCopy, $subjectTranslated, $bodyTranslated, $rowMailArea['replyto'], $vars)) {
            $sqlHist = "INSERT INTO mail_hist 
                            (mhist_oco, mhist_listname, mhist_address, mhist_address_cc, mhist_subject, mhist_body, mhist_date, mhist_technician) 
                        values 
                            (:numero, 'Sem gravação do nome da lista', :mailTo, :mailToCopy, :subjectTranslated, :bodyTranslated , :date, :user_id)";
            

            try {
                $date = date('Y-m-d H:i:s');
                $execHist = $conn->prepare($sqlHist);
                $execHist->bindParam(':numero', $numero, \PDO::PARAM_INT);
                $execHist->bindParam(':mailTo', $mailTo, \PDO::PARAM_STR);
                $execHist->bindParam(':mailToCopy', $mailToCopy, \PDO::PARAM_STR);
                $execHist->bindParam(':subjectTranslated', $subjectTranslated, \PDO::PARAM_STR);
                $execHist->bindParam(':bodyTranslated', $bodyTranslated, \PDO::PARAM_STR);
                $execHist->bindParam(':date', $date, \PDO::PARAM_STR);
                $execHist->bindParam(':user_id', $_SESSION['s_uid'], \PDO::PARAM_INT);
                $execHist->execute();

            }
            catch (\Exception $e) {
                logDatabaseError($e, __METHOD__);
                // pdoDebug(DEBUG_MODE, $e, $sqlHist);

                $erro = true;
            }
            $msg.=trans('MAIL_SENT_TO').": Sem gravação do nome da lista ";

        } else {
            $erro = true;
            $screenNotification .= "A mensagem não pôde ser enviada <br/>";
            // $screenNotification .= $mail->ErrorInfo . "<br/>";
            error_log("Failed to send email.");
            
            $msg.=trans('MAIL_NOT_SENT_TO').": Sem gravação do nome da lista ";
        }
    }
    catch (\Exception $e) {
        error_log("Failed to send email: " . $e->getMessage());
    }


    if (!empty($mailToOthers)){

        try {

            if (mail_send($mailConfig, $mailToOthers, '', $subjectTranslated, $bodyTranslated, $rowMailArea['replyto'], $vars)) {

                $sqlHist = "INSERT INTO mail_hist 
                            (
                                mhist_oco, mhist_listname, mhist_address, mhist_address_cc, mhist_subject, 
                                mhist_body, mhist_date, mhist_technician
                            ) 
                            values 
                                (:numero, '', :mailToOthers, '', :subjectTranslated, :bodyTranslated, :date, :user_id)";

                try {
                    $date = date('Y-m-d H:i:s');
                    $execHist = $conn->prepare($sqlHist);
                    $execHist->bindParam(':numero', $numero, \PDO::PARAM_INT);
                    $execHist->bindParam(':mailToOthers', $mailToOthers, \PDO::PARAM_STR);
                    $execHist->bindParam(':subjectTranslated', $subjectTranslated, \PDO::PARAM_STR);
                    $execHist->bindParam(':bodyTranslated', $bodyTranslated, \PDO::PARAM_STR);
                    $execHist->bindParam(':date', $date, \PDO::PARAM_STR);
                    $execHist->bindParam(':user_id', $_SESSION['s_uid'], \PDO::PARAM_INT);
                    $execHist->execute();
                }
                catch (\Exception $e) {
                    // pdoDebug(DEBUG_MODE, $e, $sqlHist);
                    logDatabaseError($e, __METHOD__);
                    $erro = true;
                }

                // $msg.=trans('MAIL_SENT_TO').": ".$_POST['field_to_editable']." ";
            } else {
                $screenNotification .= "A mensagem não pôde ser enviada <br/>";
                // $screenNotification .= $mail->ErrorInfo . "<br/>";
                // $msg.=trans('MAIL_NOT_SENT_TO').": ".$_POST['field_to_editable']." ";
            }
        }
        catch (\Exception $e) {
            error_log("Failed to send email: " . $e->getMessage());
        }
    }
    
    
    
    if (!$erro) { 
        $_SESSION['flash'] = message('success', 'Enviado!', trans('EMAIL_SUCCESS_SENT'), '');
    } else {
        $_SESSION['flash'] = message('danger', 'Ooops!', $screenNotification, '');
    }

    echo json_encode($data);