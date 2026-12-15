<?php
/*      Copyright 2026 Flávio Ribeiro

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

if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    exit('Acesso restrito. Execução permitida apenas via linha de comando.');
}
echo ("Checking reminders...\n");
include __DIR__ . "/" . "../../includes/config.inc.php";
include __DIR__ . "/" . "../../includes/versao.php";
require_once __DIR__ . "/" . "../../includes/functions/dbFunctions.php";
require_once __DIR__ . "/" . "../../includes/functions/reminder_functions.php";
require_once __DIR__ . "/" . "../../includes/classes/ConnectPDO.php";

require_once  __DIR__ . "/" . "../../api/ocomon_api/vendor/autoload.php";

use OcomonApi\Support\Email;
use includes\classes\ConnectPDO;

$conn = ConnectPDO::getInstance();

$mail = new Email();
$mail->configureMailer();

$mailConfig = getMailConfig($conn);
$mailSendMethod = 'send';
if ($mailConfig['mail_queue']) {
    $mailSendMethod = 'queue';
}

$staticVariables = [
    'TITLE_TICKET_REMINDER' => trans('TITLE_TICKET_REMINDER'),
    'GREETING_TEXT'         => trans('GREETING_TEXT'),
    'INTRO_TEXT'            => trans('YOU_REQUESTED_REMINDER'),
    'DETAILS_TEXT'          => trans('REMINDER_DETAILS_TEXT'),
    'BUTTON_TEXT'           => trans('TICKET_VIEW'),
    'FOOTER_AUTOMATED_MSG'  => trans('FOOTER_AUTOMATED_MSG'),
    'FOOTER_RIGHTS_MSG'     => trans('FOOTER_RIGHTS_MSG'),
    'COMPANY_NAME'          => APP_NAME,
    'CURRENT_YEAR'          => date('Y')
];

// Carrega o template cru e aplica as substituições estáticas ANTES do loop
$rawTemplate = getRawReminderEmailTemplate();
$preCompiledTemplate = parseTemplateVariables($rawTemplate, $staticVariables);

// 2. Busca todos os lembretes pendentes
$pendingReminders = getPendingRemindersToProcess($conn);

foreach ($pendingReminders as $reminder) {
    $reminderId = $reminder['id'];
    $ticketId = $reminder['ticket_id'];
    $userId = $reminder['user_id'];
    $userEmail = $reminder['email'];
    $userName = $reminder['nome'];
    $text = $reminder['reminder_text'];


    $userNameParts = explode(' ', $userName);
    $userFirstName = $userNameParts[0];


    // Higienização para exibição segura no e-mail
    $safeText = nl2br(htmlspecialchars($reminder['reminder_text'], ENT_QUOTES, 'UTF-8'));

    $sentErrors = [];
    
    /* As chaves existem na string dentro do arquivo de idiomas */
    $interpolation = [
        'ticket' => $ticketId,
        'reminder_text' => $text
    ];

    // 3. Monta o conteúdo  
    $subject = trans('SUBJECT_TO_REMINDER', '', 0, $interpolation);
    $body = trans('BODY_TO_REMINDER', '', 0, $interpolation);

    // $htmlBody = buildReminderEmailTemplate($ticketId, $body);

    $ticketLink =  getGlobalUri($conn, $ticketId);

    // Define as variáveis específicas deste disparo
    $dynamicVariables = [
        'USER_NAME'     => $userFirstName,
        'TICKET_ID'     => $ticketId,
        'REMINDER_TEXT' => $safeText,
        'TICKET_LINK'   => $ticketLink
    ];

    // Aplica as variáveis dinâmicas sobre o template pré-compilado
    $finalHtmlBody = parseTemplateVariables($preCompiledTemplate, $dynamicVariables);

    try {
        
        $mail->bootstrap(
            $subject,
            $finalHtmlBody,
            $userEmail,
            $userName
        );
    
        if (!$mail->{$mailSendMethod}()) {
            $sentErrors[] = "Failed to send email to {$userEmail}";
            $mailNotification .= "<hr>" . trans('EMAIL_NOT_SENT') . "<hr>" . $mail->message()->getText();
            error_log("Failed to send email: " . $mailNotification);
        }
    
        $ticketNumberSeparator = "%tkt%{$ticketId}";
        $body .= ': ' .$ticketNumberSeparator;

        $sentNotification = setUserNotification($conn, $userId, 2, $body, $userId);
        if (!$sentNotification) {
            $sentErrors[] = "Failed to send notification to user: {$userId}";
        }


        if (count($sentErrors) > 1) {
            throw new \Exception(implode("\n", $sentErrors));
        }

        // 5. Marca como processado APENAS se as notificações não lançarem exceções críticas
        markReminderAsProcessed($conn, $reminderId);
        
    } catch (\Exception $e) {
        error_log("Failed to process reminder ID {$reminderId}: " . $e->getMessage());
    }
}

echo ("Finished checking reminders.\n");