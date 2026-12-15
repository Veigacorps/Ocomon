<?php

// Cria um novo lembrete
function createTicketReminder(\PDO $conn, int $ticketId, int $userId, string $reminderDate, string $reminderText): bool 
{
    try {
        $sql = "INSERT INTO ticket_reminders (ticket_id, user_id, reminder_date, reminder_text) 
                VALUES (:ticket_id, :user_id, :reminder_date, :reminder_text)";
        $stmt = $conn->prepare($sql);
        return $stmt->execute([
            ':ticket_id' => $ticketId,
            ':user_id' => $userId,
            ':reminder_date' => $reminderDate,
            ':reminder_text' => $reminderText
        ]);
    } catch (\Exception $e) {
        // error_log("Error creating reminder: " . $e->getMessage());
        logDatabaseError($e, __METHOD__);
        return false;
    }
}

// Atualiza um lembrete existente (validando a autoria do usuário)
function updateTicketReminder(\PDO $conn, int $reminderId, int $userId, string $reminderDate, string $reminderText): bool 
{
    try {
        $sql = "UPDATE ticket_reminders 
                SET reminder_date = :reminder_date, reminder_text = :reminder_text, is_processed = 0 
                WHERE id = :id AND user_id = :user_id";
        $stmt = $conn->prepare($sql);
        return $stmt->execute([
            ':reminder_date' => $reminderDate,
            ':reminder_text' => $reminderText,
            ':id' => $reminderId,
            ':user_id' => $userId
        ]);
    } catch (\Exception $e) {
        // error_log("Error updating reminder: " . $e->getMessage());
        logDatabaseError($e, __METHOD__);
        return false;
    }
}

// Exclui um lembrete (validando a autoria)
function deleteTicketReminder(\PDO $conn, int $reminderId, int $userId): bool 
{
    try {
        $sql = "DELETE FROM ticket_reminders WHERE id = :id AND user_id = :user_id";
        $stmt = $conn->prepare($sql);
        return $stmt->execute([
            ':id' => $reminderId,
            ':user_id' => $userId
        ]);
    } catch (\Exception $e) {
        // error_log("Error deleting reminder: " . $e->getMessage());
        logDatabaseError($e, __METHOD__);
        return false;
    }
}

// Busca todos os lembretes de um usuário para um ticket específico
function getTicketRemindersByUser(\PDO $conn, int $ticketId, int $userId): array 
{
    try {
        $sql = "SELECT id, reminder_date, reminder_text, is_processed 
                FROM ticket_reminders 
                WHERE ticket_id = :ticket_id AND user_id = :user_id 
                ORDER BY reminder_date ASC";
        $stmt = $conn->prepare($sql);
        $stmt->execute([
            ':ticket_id' => $ticketId,
            ':user_id' => $userId
        ]);
        return $stmt->fetchAll(\PDO::FETCH_ASSOC) ?: [];
    } catch (\Exception $e) {
        // error_log("Error fetching user reminders: " . $e->getMessage());
        logDatabaseError($e, __METHOD__);
        return [];
    }
}

// Busca lembretes pendentes para o Cron (com Join em usuarios para pegar o e-mail)
function getPendingRemindersToProcess(\PDO $conn): array 
{
    $now = date('Y-m-d H:i:s');
    try {
        // Query compatível com ONLY_FULL_GROUP_BY (sem GROUP BY necessário aqui, 
        // mas selecionando apenas colunas funcionalmente dependentes se houvesse)
        $sql = "SELECT r.id, r.ticket_id, r.user_id, r.reminder_text, u.nome, u.email 
                FROM ticket_reminders r
                INNER JOIN usuarios u ON r.user_id = u.user_id
                WHERE r.is_processed = 0 AND r.reminder_date <= :now";
        $stmt = $conn->prepare($sql);
        $stmt->execute([':now' => $now]);

        return $stmt->fetchAll(\PDO::FETCH_ASSOC) ?: [];
    } catch (\Exception $e) {
        logDatabaseError($e, __METHOD__);
        return [];
    }
}

// Marca o lembrete como processado
function markReminderAsProcessed(\PDO $conn, int $reminderId): bool 
{
    try {
        $sql = "UPDATE ticket_reminders SET is_processed = 1 WHERE id = :id";
        $stmt = $conn->prepare($sql);
        return $stmt->execute([':id' => $reminderId]);
    } catch (\Exception $e) {
        logDatabaseError($e, __METHOD__);
        return false;
    }
}



/**
 * Substitui tags no formato {{CHAVE}} pelos valores do array associativo.
 */
function parseTemplateVariables(string $template, array $variables): string {
    $keys = array_map(function($key) {
        return '{{' . $key . '}}';
    }, array_keys($variables));
    
    $values = array_values($variables);
    
    return str_replace($keys, $values, $template);
}

/**
 * Retorna o HTML base do e-mail de lembretes contendo os marcadores de posição.
 */
function getRawReminderEmailTemplate(): string {
    return <<<HTML
    <!DOCTYPE html>
    <html>
    <head>
        <meta charset="UTF-8">
        <title>{{TITLE_TICKET_REMINDER}}</title>
    </head>
    <body style="margin: 0; padding: 0; font-family: 'Segoe UI', Arial, sans-serif; background-color: #f4f6f9; color: #333333;">
        <table width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color: #f4f6f9; padding: 20px;">
            <tr>
                <td align="center">
                    <table width="100%" max-width="600" cellpadding="0" cellspacing="0" border="0" style="max-width: 600px; background-color: #ffffff; border-radius: 8px; overflow: hidden; box-shadow: 0 4px 6px rgba(0,0,0,0.05);">
                        <tr>
                            <td style="background-color: #007bff; padding: 20px; text-align: center;">
                                <h2 style="margin: 0; color: #ffffff; font-size: 24px;">{{TITLE_TICKET_REMINDER}}</h2>
                            </td>
                        </tr>
                        <tr>
                            <td style="padding: 30px 20px;">
                                <p style="margin: 0 0 15px 0; font-size: 16px; line-height: 1.5;">
                                    {{GREETING_TEXT}} <strong>{{USER_NAME}},</strong>
                                </p>
                                <p style="margin: 0 0 20px 0; font-size: 16px; line-height: 1.5;">
                                    {{INTRO_TEXT}} <strong>#{{TICKET_ID}}</strong>. {{DETAILS_TEXT}}:
                                </p>
                                
                                <table width="100%" cellpadding="0" cellspacing="0" border="0">
                                    <tr>
                                        <td style="background-color: #f8f9fa; border-left: 4px solid #007bff; padding: 15px; font-size: 15px; font-style: italic; color: #555555; border-radius: 0 4px 4px 0;">
                                            "{{REMINDER_TEXT}}"
                                        </td>
                                    </tr>
                                </table>
                                
                                <table width="100%" cellpadding="0" cellspacing="0" border="0" style="margin-top: 30px;">
                                    <tr>
                                        <td align="center">
                                            <a href="{{TICKET_LINK}}" style="display: inline-block; padding: 12px 24px; background-color: #007bff; color: #ffffff; text-decoration: none; border-radius: 4px; font-weight: bold; font-size: 16px;">
                                                {{BUTTON_TEXT}}
                                            </a>
                                        </td>
                                    </tr>
                                </table>
                            </td>
                        </tr>
                        <tr>
                            <td style="background-color: #f8f9fa; padding: 20px; text-align: center; border-top: 1px solid #eeeeee;">
                                <p style="margin: 0; font-size: 12px; color: #999999;">
                                    {{FOOTER_AUTOMATED_MSG}}<br>
                                    &copy; {{CURRENT_YEAR}} {{COMPANY_NAME}}. {{FOOTER_RIGHTS_MSG}}
                                </p>
                            </td>
                        </tr>
                    </table>
                </td>
            </tr>
        </table>
    </body>
    </html>
HTML;
}