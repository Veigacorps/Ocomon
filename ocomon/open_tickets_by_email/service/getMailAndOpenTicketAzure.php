<?php
exit('Descontinuado');
if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    exit('Acesso restrito. Execução permitida apenas via linha de comando.');
}
require __DIR__ . "/" . "../php-imap/vendor/autoload.php";

require __DIR__ . "/" . "../email-reply-parser/src/autoload.php";

require __DIR__ . "/" . "../ocomon_api_access/src/OcomonApi.php";
require __DIR__ . "/" . "../ocomon_api_access/src/Tickets.php";
require __DIR__ . "/" . "../config/config.php";

use Webklex\PHPIMAP\Client;
use Webklex\PHPIMAP\ClientManager;
use EmailReplyParser\Parser\EmailParser;
use ocomon_api_access\OcomonApi\Tickets;


if (ALLOW_OPEN_TICKET_BY_EMAIL != '1') {
    echo json_encode([
        'status' => 'error',
        'message' => 'Settings: Opening tickets by email is not enabled'
    ]);
    return;
}

if (IMAP_PROVIDER && IMAP_PROVIDER != 'AZURE') {
    echo json_encode([
        'status' => 'error',
        'message' => 'Settings: IMAP provider is not Azure'
    ]);
    return;
}

$exception = "";
$tmp_dir = sys_get_temp_dir();
$tmp_dir = rtrim($tmp_dir, '/');

$cert = (MAIL_GET_CERT == '0' ? false : true);

$url = "https://login.microsoftonline.com/".IMAP_OAUTH_TENANT_ID."/oauth2/v2.0/token";

$param_post_curl = [
    'client_id' => IMAP_OAUTH_CLIENT_ID,
    'client_secret' => IMAP_OAUTH_CLIENT_SECRET,
    'refresh_token' => IMAP_OAUTH_REFRESH_TOKEN,
    'grant_type' => 'refresh_token',
    'scope' => 'https://outlook.office.com/IMAP.AccessAsUser.All offline_access'
];

$ch = curl_init();

curl_setopt($ch, CURLOPT_URL, $url);
curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($param_post_curl));
curl_setopt($ch, CURLOPT_POST, 1);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
//ONLY USE CURLOPT_SSL_VERIFYPEER AT FALSE IF YOU ARE IN LOCALHOST !!!
if (isLocalhost()) {
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false); // NOT IN LOCALHOST ? ERASE IT !
}

$oResult = curl_exec($ch);

echo ("Obtendo autorização.... \n");

if (!empty($oResult)) {

    echo ("Conectando à caixa de entrada... \n");

    //The token is a JSON object
    $array_php_resul = json_decode($oResult, true);

    if (isset($array_php_resul["access_token"])) {

        $access_token = $array_php_resul["access_token"];

        //$cm = new ClientManager($options = ["options" => ["debug" => true]]);                     
        $cm = new ClientManager();
        $client = $cm->make([
            'host'          => MAIL_GET_IMAP_ADDRESS, //'outlook.office365.com',
            'port'          => MAIL_GET_PORT, //993
            'encryption'    => 'ssl',
            'validate_cert' => $cert,
            'username'      => MAIL_GET_ADDRESS,
            'password'      => $access_token,
            'protocol'      => 'imap',
            'authentication' => "oauth"
        ]);

        try {
            //Connect to the IMAP Server
            $client->connect();

            echo "<br/>Conectado! Protocolo IMAP (".MAIL_GET_IMAP_ADDRESS.") em " . date("d/m/Y H:i:s") . "<br/><br/>\n";

            /**
             * Dados para a API - Tickets
             */
            $tickets = new Tickets(
                API_OCOMON_ADDRESS,
                API_USERNAME,
                API_APP,
                API_TOKEN
            );


            // Obter a caixa de entrada
            $folder = $client->getFolder(MAIL_GET_MAILBOX, "/");
            if (!$folder) {
                $folder = $client->createFolder($folder = MAIL_GET_MAILBOX, $expunge = true);
            }
            if (!$folder) {
                echo "Folder " . MAIL_GET_MAILBOX . " not found";
                return;
            }

            $folderToMove = $client->getFolder(MAIL_GET_MOVETO);
            if (!$folderToMove) {
                $folderToMove = $client->createFolder(MAIL_GET_MOVETO, $expunge = true);
            }

            if (!$folderToMove) {
                echo "Folder " . MAIL_GET_MOVETO . " not found";
                return;
            }

            
            /** @var \Webklex\PHPIMAP\Query\WhereQuery $query */
            /** @var \Webklex\PHPIMAP\Support\MessageCollection $messages */
            $filter = [];
            $filterSubject = (MAIL_GET_SUBJECT_CONTAINS ? ["subject" => MAIL_GET_SUBJECT_CONTAINS] : null);
            $filterBody = (MAIL_GET_BODY_CONTAINS ? ["text" => MAIL_GET_BODY_CONTAINS] : null);

            if ($filterSubject) {
                $filter[] = $filterSubject;
            }
            if ($filterBody) {
                $filter[] = $filterBody;
            }

            if (!empty(array_filter($filter))) {
                $messages = $folder->query()->where($filter)->unseen()->since(\Carbon\Carbon::now()->subDays(MAIL_GET_DAYS_SINCE))->limit(10, 1)->get();
                // $messages = $folder->query()->where($filter)->where($filter2)->unseen()->since(\Carbon\Carbon::now()->subDays(MAIL_GET_DAYS_SINCE))->limit(10, 1)->get();


                $count = $folder->query()->where($filter)->unseen()->since(\Carbon\Carbon::now()->subDays(MAIL_GET_DAYS_SINCE))->count();
                // $count = $folder->query()->where($filter)->where($filter2)->unseen()->since(\Carbon\Carbon::now()->subDays(MAIL_GET_DAYS_SINCE))->count();

            } else {
                $messages = $folder->query()->unseen()->since(\Carbon\Carbon::now()->subDays(MAIL_GET_DAYS_SINCE))->limit(10, 1)->get();
                $count = $folder->query()->unseen()->since(\Carbon\Carbon::now()->subDays(MAIL_GET_DAYS_SINCE))->count();
            }

            if ($count < 1) {
                echo "Nenhuma mensagem encontrada no endereço [" . MAIL_GET_ADDRESS . "] de acordo com os critérios de pesquisa." . PHP_EOL;
                return;
            }
            echo "Foram encontradas " . $count . " mensagens de acordo com os critérios de pesquisa<br/>\n";


            // Iterar sobre as mensagens
            /** @var \Webklex\PHPIMAP\Query\WhereQuery $query */
            /** @var \Webklex\PHPIMAP\Message $message */
            $counter = 0;

            $messagesIds = [];
            $duplicatedMessages = [];
            foreach ($messages as $message) {
                
                $header = $message->getHeader();

                $messageId = $message->getMessageId();
                // Ensure message_id is correctly formatted
                if (strpos($messageId, '<') !== 0) {
                    $messageId = '<' . $messageId . '>';
                }

                /* Ignorar mensagens que já foram abertas */
                if (in_array($messageId, $messagesIds)) {
                    $duplicatedMessages[] = $messageId;
                    continue;
                }
                $messagesIds[] = $messageId;

                $counter++;
                echo "<br/>-----------------------------------<br/>\n";
                echo "Mensagem número " . $counter . "<br/>\n";
                echo "-----------------------------------<br/>\n";


                $domain = $message->getFrom()[0]->host;
                $clientInfoFromDomain = getClientInfoFromDomain($conn, $domain);

                $findTicket = findTicketByEmailReferences($conn, $messageId);
                if ($findTicket) {
                    echo "Mensagem ignorada - Já existe um chamado ({$findTicket['ticket']}) aberto por essa mensagem: " . $message->getFrom()[0]->mail . " - " . $message->getFrom()[0]->personal . " - " . $message->getSubject() . PHP_EOL;

                    /* Marcar como visualizada */
                    try {
                        $message->setFlag('Seen');
                        echo "Message marked as read " . PHP_EOL;
                    } catch (\Exception $e) {
                        echo "Erro ao marcar a mensagem como lida: " . $e->getMessage() . "" . PHP_EOL;
                    }

                    /* Mover a mensagem */
                    try {
                        $message->move(MAIL_GET_MOVETO);
                        echo "Message moved " . PHP_EOL;
                    } catch (\Exception $e) {
                        echo "Erro ao mover a mensagem: " . $e->getMessage() . "" . PHP_EOL;
                    }

                    continue;
                }


                /* Em produção, alterar para false o terceiro parâmetro */
                $requesterInfo = getUserByEmail($conn, $message->getFrom()[0]->mail, isLocalhost()); 

                if (!$requesterInfo && EMAIL_TICKETS_ONLY_FROM_REGISTERED) {
                    echo "Mensagem ignorada - Remetente não cadastrado: " . $message->getFrom()[0]->mail . " - " . $message->getFrom()[0]->personal . " - " . $message->getSubject() . PHP_EOL;
                    continue;
                }

                if ($requesterInfo && EMAIL_TICKETS_ONLY_FROM_REGISTERED && $requesterInfo['level'] > 3) {
                    echo "Mensagem ignorada - Remetente desabilitado: " . $message->getFrom()[0]->mail . " - " . $message->getFrom()[0]->personal . " - " . $message->getSubject() . PHP_EOL;
                    continue;
                }


                $files = [];
                $attachments = $message->getAttachments();
                /** @var \Webklex\PHPIMAP\Attachment $attachment */
                foreach ($attachments as $attachment) {

                    // Identifica se o anexo faz parte do corpo visual da mensagem (inline)
                    $disposition = $attachment->getDisposition();
                    
                    if ($disposition && strcasecmp($disposition, 'inline') === 0) {
                        echo "Anexo ignorado (Imagem inline/assinatura): " . $attachment->getName() . PHP_EOL;
                        continue;
                    }
                
                    $uniqueName = uniqid() . '_' . $attachment->getName();
            
                    $tmp_path_and_name = $tmp_dir . '/' . $uniqueName;
            
                    file_put_contents($tmp_path_and_name, $attachment->getContent());
            
                    $files['name'][] = $attachment->getName();
                    $files['tmp_name'][] = $tmp_path_and_name;
                }

                /* Só abrirá chamado se não for e-mail de resposta */
                if (!$header->in_reply_to[0] || empty($header->in_reply_to[0])) {
                    /* Não é resposta de mensagem */

                    $description = "";
                    $description .= $message->getSubject() . "\n\n";

                    $textBody = $message->getTextBody();
                    $htmlBody = $message->getHTMLBody();

                    // 1. Se o texto puro estiver vazio, cria um fallback inteligente a partir do HTML
                    if (empty(trim($textBody)) && !empty($htmlBody)) {
                        // Remove blocos de estilo, scripts e tags de imagem inteiras
                        $cleanHtml = preg_replace('/<style\b[^>]*>(.*?)<\/style>/is', '', $htmlBody);
                        $cleanHtml = preg_replace('/<script\b[^>]*>(.*?)<\/script>/is', '', $cleanHtml);
                        $cleanHtml = preg_replace('/<img[^>]+>/i', '', $cleanHtml); 
                        
                        // Troca quebras de linha HTML por quebras reais antes de limpar as tags
                        $cleanHtml = str_replace(['<br>', '<br/>', '<br />', '</p>'], "\n", $cleanHtml);
                        $textBody = strip_tags($cleanHtml);
                    }

                    // 2. Limpeza de Content-IDs (Referências às imagens que poluem o texto puro)
                    $textBody = preg_replace('/\[cid:[^\]]+\]/i', '', $textBody);
                    $textBody = preg_replace('/\<cid:[^\>]+\>/i', '', $textBody);

                    // 3. Remoção de blocos órfãos de Base64 (caso o provedor injete a imagem no texto)
                    $textBody = preg_replace('/[a-zA-Z0-9+\/]{200,}={0,2}/', '[Imagem removida]', $textBody);

                    // 4. Corte de Assinaturas Padrão (RFC define a string "-- \n")
                    $signatureParts = explode("\n-- \n", $textBody);
                    $textBody = $signatureParts[0];

                    // 5. Refinamento visual: remove espaços excessivos e quebras de linha triplas
                    $textBody = html_entity_decode($textBody, ENT_QUOTES | ENT_HTML5, 'UTF-8');
                    $textBody = preg_replace("/\n\s*\n/", "\n\n", $textBody); 

                    $description .= trim($textBody);
                    
                    // Preservando sua chamada à função toHtml original
                    $description = trim(toHtml($description));
            
                    /* Checar se é uma mensagem automática */
                    if (isAutoResponse((array)$header, $message->getSubject())) {
                        echo "Mensagem ignorada - E-mail automático: " . $message->getFrom()[0]->mail . " - " . $message->getFrom()[0]->personal . " - " . $message->getSubject() . PHP_EOL;
                        continue;
                    }

            
                    $ticketClient = API_TICKET_BY_MAIL_CLIENT;
                    if ($clientInfoFromDomain && $clientInfoFromDomain['id']) {
                        $ticketClient = $clientInfoFromDomain['id'];
                    }
                    $department = null;
                    $phone = null;
                    $requester = null;
                    $contact = null;
            
                    if ($requesterInfo) {
                        $ticketClient = ($requesterInfo['user_client'] ? $requesterInfo['user_client'] : $ticketClient);
                        $department = $requesterInfo['user_department'] ?? null;
                        $phone = $requesterInfo['phone'] ?? null;
                        $requester = $requesterInfo['user_id'] ?? null;
                        $contact = $requesterInfo['name'] ?? null;
                    }
            
                    $ticketData = [];
                    $ticketData['client'] = $ticketClient;
                    $ticketData['requester'] = $requester;
                    $ticketData['description'] = $description;
                    $ticketData['contact'] = $contact ?? $message->getFrom()[0]->personal;
                    $ticketData['contact_email'] = $message->getFrom()[0]->mail; 
                    $ticketData['department'] = $department;
                    $ticketData['phone'] = $phone;
                    $ticketData['channel'] = API_TICKET_BY_MAIL_CHANNEL;
                    $ticketData['area'] = API_TICKET_BY_MAIL_AREA;
                    $ticketData['status'] = API_TICKET_BY_MAIL_STATUS;
                    $ticketData['input_tag'] = API_TICKET_BY_MAIL_TAG;
                    $ticketData['files[]'] = $files;
                    
                    $ticketData = array_filter($ticketData);
                    /* Passando a responsabilidade para a API */
                    $ticketData['references'] = [
                        'references_to' => $messageId,
                        'started_from' => $message->getFrom()[0]->mail,
                        'original_subject' => $message->getSubject()
                    ];

                    /**
                     * Abertura do chamado
                     */
                    $create = $tickets->create($ticketData);

                    /* Se nao ocorrer erro, então movo a mensagem */
                    if (!empty($create->response()->ticket)) {
            
                        $exception = "";
                        echo "Ticket created: {$create->response()->ticket->numero} " . PHP_EOL;
                        /* Gravar o id da mensagem na tabela tickets_email_references 
                            Ação redundante de garantia, pois já deve ocorrer na abertura do chamado diretamente na API
                        */
                        setTicketEmailReferences($conn, [
                            'ticket' => $create->response()->ticket->numero,
                            'references_to' => $messageId,
                            'started_from' => $message->getFrom()[0]->mail,
                            'original_subject' => $message->getSubject(),
                        ]);
            
                        /* Marcar como visualizada */
                        if (MAIL_GET_MARK_SEEN && MAIL_GET_MARK_SEEN == '1') {
                            $message->setFlag('Seen');
                        }
                        
                        try {
                            $message->move(MAIL_GET_MOVETO);
                            echo "<br/>Message moved <br/>" . PHP_EOL;
                        }
                        catch (\Exception $e) {
                            $exception .= "<hr>" . $e->getMessage();
                            echo "Message could not be moved " . PHP_EOL;
                            echo $exception;
                        }
                        
                        echo json_encode(['ticket' => $create->response()->ticket], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                        // var_dump($create->response());
                    } else {
                        echo "No ticket created " . PHP_EOL;
                        var_dump($create->response());
                    }                    

                } else {
                    // echo "<br/>Message is a reply - " . PHP_EOL;
                    if (isset($header->references[0]) && !empty($header->references[0])) {
                        
                        $references = $header->references[0];
            
                        if (strpos($references, '<') !== 0) {
                            $references = '<' . $references . '>';
                        }
                    }

                    /* Buscar para ver se existe um chamado para a mensagem original */
                    $findTicket = findTicketByEmailReferences($conn, $references);
                    
                    if (!$findTicket) {
                        echo "No ticket found for this message " . PHP_EOL;
                        continue;
                    }
                    echo "Ticket found: {$findTicket['ticket']} - " . PHP_EOL;

                    $messageParsed = (new EmailParser())->parse($message->getTextBody());
                    $visibleText = \EmailReplyParser\EmailReplyParser::parseReply($message->getTextBody());

                    // $description = toHtml($message->getBodyText());
                    $description = $visibleText;
                    /**
                     * Comentário no chamado
                     */
                    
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
                        return;
                    }
                    
                    if (isset($comment->response()->errors)) {
                        echo "No comment created - Comment error: {$comment->response()->errors->message} " . PHP_EOL;
                        error_log('Error trying to create comment: ' . $comment->response()->errors->message);

                        if (isset($comment->response()->code) && $comment->response()->code == 428) {
                            /* Chamado não disponível para receber comentários - encerrado */
                            /* Marcar como visualizada */
                            if (MAIL_GET_MARK_SEEN && MAIL_GET_MARK_SEEN == '1') {
                                $message->setFlag('Seen');
                            }
                            /* Mover a mensagem */
                            $message->move(MAIL_GET_MOVETO);
                        }
                        continue;
                    }

                    if (isset($comment->response()->id)) {
                        echo "Comment created: {$comment->response()->id} " . PHP_EOL;
                    } else {
                        echo "Some unexpected error - No comment created " . PHP_EOL;
                        error_log('Error trying to create comment');
                        return;
                    }

                    /* Marcar como visualizada */
                    if (MAIL_GET_MARK_SEEN && MAIL_GET_MARK_SEEN == '1') {
                        $message->setFlag('Seen');
                    }
                    /* Mover a mensagem */
                    $message->move(MAIL_GET_MOVETO);

                }

                echo "----------------------------------------------" . PHP_EOL;
                
            }
            // $client->disconnect();

        } catch (\Exception $e) {
            echo 'Exception : ',  $e->getMessage(), "\n";
            error_log('Exception : ' . $e->getMessage());
        }
    } else {
        echo ('Error : ' . $array_php_resul["error_description"]);
        error_log('Error : ' . $array_php_resul["error_description"]);
    }
}
