<?php
if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    error_log('Acesso restrito para getMailAndOpenTicket.');
    exit('Acesso restrito. Execução permitida apenas via linha de comando.');
}
echo ("Starting mail retriever...\n");

require __DIR__ . "/" . "../php-imap/vendor/autoload.php";
require __DIR__ . "/" . "../email-reply-parser/src/autoload.php";
require __DIR__ . "/" . "../ocomon_api_access/src/OcomonApi.php";
require __DIR__ . "/" . "../ocomon_api_access/src/Tickets.php";
require __DIR__ . "/" . "../config/config.php";
require __DIR__ . "/" . "../../../api/ocomon_api/app/Support/ImapConnector.php";

use EmailReplyParser\Parser\EmailParser;
use ocomon_api_access\OcomonApi\Tickets;
use Webklex\PHPIMAP\Exceptions\GetMessagesFailedException;
use OcomonApi\Support\ImapConnector;

if (ALLOW_OPEN_TICKET_BY_EMAIL != '1') {
    echo json_encode([
        'status' => 'error',
        'message' => 'Settings: Opening tickets by email is not enabled'
    ]);
    return;
}

try {

    $connector = new ImapConnector();
    $client = $connector->connect(); 
    echo "Conectado! Protocolo IMAP (" . MAIL_GET_IMAP_ADDRESS . ") em " . date("d/m/Y H:i:s") . "\n";

    // Garante a existência da pasta de destino
    // Processo realizado antes de abrir a INBOX para não quebrar o estado da conexão
    try {
        // A biblioteca Webklex levanta exceção se tentar criar uma pasta que já existe,
        // por isso envolvemos apenas esta ação em um bloco try/catch isolado.
        $client->createFolder(MAIL_GET_MOVETO);
    } catch (\Exception $e) {
        // Se cair aqui, assume-se que pasta ja existe. Nada a fazer.
    }

    try {
        $folder = $client->getFolder(MAIL_GET_MAILBOX);
    } catch (\Exception $e) {
        echo "Mailbox " . MAIL_GET_MAILBOX . " not found\n";
        error_log('Mailbox ' . MAIL_GET_MAILBOX . ' not found');
        return;
    }

    $today = new DateTimeImmutable();
    $daysAgo = $today->sub(new DateInterval('P' . MAIL_GET_DAYS_SINCE . 'D'));

    /**
     * O Webklex possui um construtor de consultas encadeado.
     */
    $query = $folder->query()->since($daysAgo);

    if (MAIL_GET_SUBJECT_CONTAINS) {
        $query->subject(MAIL_GET_SUBJECT_CONTAINS);
    }
    if (MAIL_GET_BODY_CONTAINS) {
        $query->text(MAIL_GET_BODY_CONTAINS); // 'text' mapeia para busca no corpo da mensagem
    }

    try {
        $messages = $query->get(); 
    } catch (GetMessagesFailedException $e) {
        // Loga o erro silenciosamente e encerra esta execução para tentar de novo na próxima
        error_log("Falha temporária de comunicação com o IMAP: " . $e->getMessage());
        echo ("Falha temporária de comunicação com o IMAP: " . $e->getMessage() . "\n");
        return;
    }


    $tmp_dir = sys_get_temp_dir();
    $tmp_dir = rtrim($tmp_dir, '/');

    /**
     * Dados para a API - Tickets
     */
    $tickets = new Tickets(
        API_OCOMON_ADDRESS,
        API_USERNAME,
        API_APP,
        API_TOKEN
    );



    /** @var \Webklex\PHPIMAP\Message $message */
    foreach ($messages as $message) {
        
        $headers = $message->getHeader();
        
        $messageId = (string) $message->getMessageId();

        // Ensure message_id is correctly formatted
        if (strpos($messageId, '<') !== 0 && !empty($messageId)) {
            $messageId = '<' . $messageId . '>';
        }

        // O remetente principal é o primeiro item da coleção
        $from = $message->getFrom()[0];
        $fromAddress = $from->mail;
        $fromName = $from->personal ?? $fromAddress;
        $subject = (string) $message->getSubject();

        $domain = explode('@', $fromAddress)[1] ?? '';
        $clientInfoFromDomain = getClientInfoFromDomain($conn, $domain);

        $findTicket = findTicketByEmailReferences($conn, $messageId);
        if ($findTicket) {
            echo "Mensagem ignorada - Já existe um chamado ({$findTicket['ticket']}) aberto por essa mensagem: " . $fromAddress . " - " . $fromName . " - " . $subject . PHP_EOL;
            continue;
        }

        $requesterInfo = getUserByEmail($conn, $fromAddress, isLocalhost()); 

        if (!$requesterInfo && EMAIL_TICKETS_ONLY_FROM_REGISTERED) {
            echo "Mensagem ignorada - Remetente não cadastrado: " . $fromAddress . " - " . $fromName . " - " . $subject . PHP_EOL;
            continue;
        }

        if ($requesterInfo && EMAIL_TICKETS_ONLY_FROM_REGISTERED && $requesterInfo['level'] > 3) {
            echo "Mensagem ignorada - Remetente desabilitado no sistema: " . $fromAddress . " - " . $fromName . " - " . $subject . PHP_EOL;
            continue;
        }

        $files = [];
        $attachments = $message->getAttachments();
        
        /** @var \Webklex\PHPIMAP\Attachment $attachment */
        foreach ($attachments as $attachment) {
            $disposition = $attachment->getDisposition();
            
            if ($disposition && strcasecmp($disposition, 'inline') === 0) {
                echo "Anexo ignorado (Imagem inline/assinatura): " . $attachment->getName() . PHP_EOL;
                continue; 
            }

            // Webklex utiliza MimeType nativo em vez de um inteiro '5' para imagens
            $mimeType = $attachment->getMimeType();
            $content = $attachment->getContent(); 
            
            if (strpos($mimeType, 'image/') === 0 && strlen($content) < 15000) { 
                continue; 
            }
        
            $uniqueName = uniqid() . '_' . $attachment->getName();
            $tmp_path_and_name = $tmp_dir . '/' . $uniqueName;

            file_put_contents($tmp_path_and_name, $content);

            $files['name'][] = $attachment->getName();
            $files['tmp_name'][] = $tmp_path_and_name;
        }

        $inReplyTo = (string) $message->getInReplyTo();

        /* Só abrirá chamado se não for e-mail de resposta */
        if (empty($inReplyTo)) {
        
            $description = $subject . "\n\n";

            // Captura o texto puro
            $bodyText = $message->hasTextBody() ? $message->getTextBody() : '';

            // Fallback para HTML limpo
            if (empty(trim($bodyText))) {
                $htmlBody = $message->hasHTMLBody() ? $message->getHTMLBody() : '';
                if ($htmlBody) {
                    $htmlBody = preg_replace('/<style\b[^>]*>(.*?)<\/style>/is', '', $htmlBody);
                    $htmlBody = preg_replace('/<script\b[^>]*>(.*?)<\/script>/is', '', $htmlBody);
                    $htmlBody = preg_replace('/<img[^>]+>/i', '', $htmlBody); 
                    
                    $htmlBody = str_replace(['<br>', '<br/>', '<br />', '</p>'], "\n", $htmlBody);
                    $bodyText = strip_tags($htmlBody);
                }
            }

            $bodyText = preg_replace('/\[cid:[^\]]+\]/i', '', $bodyText);
            $bodyText = preg_replace('/\<cid:[^\>]+\>/i', '', $bodyText);
            $bodyText = preg_replace('/[a-zA-Z0-9+\/]{200,}={0,2}/', '[Imagem removida]', $bodyText);
            $signatureParts = explode("\n-- \n", $bodyText);
            $bodyText = $signatureParts[0];
            $bodyText = html_entity_decode($bodyText, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $bodyText = preg_replace("/\n\s*\n/", "\n\n", $bodyText); 

            $description .= trim($bodyText);

            /* Checar se é uma mensagem automática */
            if (isAutoResponse($headers, $subject)) {
                echo "Mensagem ignorada - E-mail automático: " . $fromAddress . " - " . $fromName . " - " . $subject . PHP_EOL;
                continue;
            }

            $clientOcomon = API_TICKET_BY_MAIL_CLIENT;
            if ($clientInfoFromDomain && $clientInfoFromDomain['id']) {
                $clientOcomon = $clientInfoFromDomain['id'];
            }
            
            $department = null;
            $phone = null;
            $requester = null;
            $contact = null;

            if ($requesterInfo) {
                $clientOcomon = ($requesterInfo['user_client'] ? $requesterInfo['user_client'] : $clientOcomon);
                $department = $requesterInfo['user_department'] ?? null;
                $phone = $requesterInfo['phone'] ?? null;
                $requester = $requesterInfo['user_id'] ?? null;
                $contact = $requesterInfo['name'] ?? null;
            }

            $ticketData = [];
            $ticketData['client'] = $clientOcomon;
            $ticketData['requester'] = $requester;
            $ticketData['description'] = $description;
            $ticketData['contact'] = $contact ?? $fromName;
            $ticketData['contact_email'] = $fromAddress; 
            $ticketData['department'] = $department;
            $ticketData['phone'] = $phone;
            $ticketData['channel'] = API_TICKET_BY_MAIL_CHANNEL;
            $ticketData['area'] = API_TICKET_BY_MAIL_AREA;
            $ticketData['status'] = API_TICKET_BY_MAIL_STATUS;
            $ticketData['input_tag'] = API_TICKET_BY_MAIL_TAG;
            $ticketData['files[]'] = $files;

            $ticketData = array_filter($ticketData);
            
            $ticketData['references'] = [
                'references_to' => $messageId,
                'started_from' => $fromAddress,
                'original_subject' => $subject
            ];

            $create = $tickets->create($ticketData);
        
            if (!empty($create->response()->ticket)) {
                echo "Ticket created: {$create->response()->ticket->numero} " . PHP_EOL;
                
                setTicketEmailReferences($conn, [
                    'ticket' => $create->response()->ticket->numero,
                    'references_to' => $messageId,
                    'started_from' => $fromAddress,
                    'original_subject' => $subject,
                ]);

                if (MAIL_GET_MARK_SEEN && MAIL_GET_MARK_SEEN == '1') {
                    $message->setFlag('Seen');
                }
                
                try {
                    $message->move(MAIL_GET_MOVETO);
                } catch (\Exception $e) {
                    // Se a pasta destino não existir, tenta criar
                    try {
                        $client->createFolder(MAIL_GET_MOVETO);
                        $message->move(MAIL_GET_MOVETO);
                    } catch (\Exception $e2) {
                        error_log('Error trying to move message: ' . $messageId . ': ' . $e2->getMessage());
                        echo "<hr>" . $e2->getMessage();
                        return;
                    }
                }
                
                echo json_encode(['ticket' => $create->response()->ticket], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            } else {
                echo "There are messages in the mailbox but no ticket has been created " . PHP_EOL;
            }
        } else {
            echo "Message is a reply - " . PHP_EOL;

            // Resgatar as strings brutas diretamente do objeto Header
            $rawReferences = (string) $message->getHeader()->get('references');
            $rawInReplyTo = (string) $message->getHeader()->get('in_reply_to');
            
            // Fallback caso o header venha com hífen em vez de underline
            if (empty($rawInReplyTo)) {
                $rawInReplyTo = (string) $message->getHeader()->get('in-reply-to');
            }

            // Junta ambos para garantir que temos todos os IDs envolvidos na thread
            $allReferencesString = $rawReferences . ' ' . $rawInReplyTo;

            if (empty(trim($allReferencesString))) {
                echo "Message reference not found in headers " . PHP_EOL;
                return;
            }

            // Esse regex pega qualquer sequência válida de ID, tenha ela tags em volta ou não
            $defaultRegex = '/[a-zA-Z0-9\.\-\_\+\=]+@[a-zA-Z0-9\.\-\_]+/';
            preg_match_all($defaultRegex, $allReferencesString, $matches);

            if (empty($matches[0])) {
                echo "Message reference not found in database (no valid IDs extracted) " . PHP_EOL;
                return;
            }


            // $matches[0] agora é um array limpo apenas com os IDs. Ex: ['<id1@mail>', '<id2@mail>']
            $findTicket = null;

            // Iteração por todos os IDs da thread (do mais antigo ao mais novo). 
            // Desta forma, se a resposta for um encaminhamento intermediário, o chamado ainda será achado.
            foreach ($matches[0] as $extractedId) {

                $idToSearch = "<" . trim($extractedId, '<>') . ">";
                
                $findTicket = findTicketByEmailReferences($conn, $idToSearch);
                if ($findTicket) {
                    break; // Encontrou o chamado vinculado!
                }
            }

            if (!$findTicket) {
                echo "No ticket found for this message " . PHP_EOL;
                return;
            }

            echo "Ticket found: {$findTicket['ticket']} - " . PHP_EOL;

            $rawTextBody = $message->hasTextBody() ? $message->getTextBody() : '';
            $messageParsed = (new EmailParser())->parse($rawTextBody);
            $visibleText = \EmailReplyParser\EmailReplyParser::parseReply($rawTextBody);

            $description = $visibleText;
            
            $entryData = [];
            $entryData['author']  = null;
            if ($requesterInfo) {
                $entryData['author'] = $requesterInfo['user_id'];
            }
            $entryData['comment'] = $description;
            $entryData['comment_type'] = 33; /* código reservado */
            $entryData['ticket'] = $findTicket['ticket'];
            $entryData['files[]'] = $files;
            $entryData = array_filter($entryData);
            $entryData['asset_privated'] = 0;

            $comment = $tickets->comment($entryData);

            if (!$comment->response()) {
                echo "No comment created " . PHP_EOL;
                error_log('Error trying to create comment');
                return;
            }
            
            if (isset($comment->response()->errors)) {
                echo "No comment created - Comment error: {$comment->response()->errors->message} " . PHP_EOL;
                error_log('Error trying to create comment: ' . $comment->response()->errors->message);

                if (isset($comment->response()->code) && $comment->response()->code == 428) {
                    if (MAIL_GET_MARK_SEEN && MAIL_GET_MARK_SEEN == '1') {
                        $message->setFlag('Seen');
                    }
                    
                    try {
                        $message->move(MAIL_GET_MOVETO);
                    } catch (\Exception $e) {
                        error_log('Error trying to move message for comment: ' . $e->getMessage());
                    }
                }
                return;
            }

            if (isset($comment->response()->id)) {
                echo "Comment created: {$comment->response()->id} " . PHP_EOL;
            } else {
                echo "Some unexpected error - No comment created " . PHP_EOL;
                error_log('Error trying to create comment');
                return;
            }

            if (MAIL_GET_MARK_SEEN && MAIL_GET_MARK_SEEN == '1') {
                $message->setFlag('Seen');
            }
            
            try {
                $message->move(MAIL_GET_MOVETO);
            } catch (\Exception $e) {}
        }
        echo "----------------------------------------------" . PHP_EOL;
    }

    if ($messages->total() < 1) {
        echo "Nenhuma mensagem filtrada compatível para chamado." . PHP_EOL;
        return;
    }

    /* O Webklex executa o expunge na pasta selecionada para remover os e-mails movidos/deletados */
    $client->expunge();
    echo ("End of mail process.\n");

} catch (\Exception $e) {
    error_log('Error trying to connect to IMAP server: ' . $e->getMessage());
    echo "Erro: " . $e->getMessage() . "\n";
    return;
} finally {
    // Garante o fechamento da conexão (opcional)
    if (isset($client) && $client->isConnected()) {
        $client->disconnect();
    }
}