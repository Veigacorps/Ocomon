<?php

if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    exit('Acesso restrito. Execução permitida apenas via linha de comando.');
}

require __DIR__ . "/" . "../vendor/autoload.php";

use OcomonApi\Support\Email;


/**
 * SEND QUEUE
 */
$emailQueue = new Email();
$emailQueue->configureMailer();
$emailQueue->sendQueue();

return true;
