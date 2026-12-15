<?php
if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    exit('Acesso restrito. Execução permitida apenas via linha de comando.');
}
include (__DIR__ . "/" . "../../includes/config.inc.php");
require_once __DIR__ . "/" . "../../includes/classes/ConnectPDO.php";

use includes\classes\ConnectPDO;

$conn = ConnectPDO::getInstance();

$sql = "UPDATE users_tickets_notices udn
        INNER JOIN assentamentos a ON udn.notice_id = a.numero
        SET 
            udn.requester_seen_at = COALESCE(udn.requester_seen_at, NOW()),
            udn.treater_seen_at   = COALESCE(udn.treater_seen_at, NOW())
        WHERE 
            udn.source_table = 'assentamentos' 
            AND a.created_at <= DATE_SUB(NOW(), INTERVAL 31 DAY)
            AND (udn.requester_seen_at IS NULL OR udn.treater_seen_at IS NULL)";

try {
    $res = $conn->prepare($sql);
    $res->execute();
    
    $affectedRows = $res->rowCount();
    
    $mensagemLog = date('Y-m-d H:i:s') . " - Limpeza concluída: $affectedRows notificações marcadas como lidas.\n";
    file_put_contents(__DIR__ . '/cron_execucao.log', $mensagemLog, FILE_APPEND);

} catch (\Exception $e) {
    error_log(date('Y-m-d H:i:s') . " - Erro na query: " . $e->getMessage() . "\n", 3, __DIR__ . '/cron_errors.log');
    exit(1);
}

?>
