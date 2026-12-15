<?php /*                        Copyright 2026 Flávio Ribeiro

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
  */require_once  __DIR__ . "/" . "../../includes/safe_session.php";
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
require_once __DIR__ . "/" . "../../includes/functions/ticket_delegate_functions.php";


use OcomonApi\Support\Email;
use includes\classes\ConnectPDO;

$conn = ConnectPDO::getInstance();

use includes\classes\AuthNew;
$auth = new AuthNew($_SESSION['s_logado'], $_SESSION['s_nivel'], 3, null, 'OR', 1);

$mail = new Email();
$mail->configureMailer();


$allowTicketsDelegation = getConfigValue($conn, 'ALLOW_TICKETS_DELEGATION') ?? 0;

$config = getConfig($conn);
$mailConfig = getMailConfig($conn);

$now = date('Y-m-d H:i:s');
$data['success'] = true;
$isRequester = false;
$isDelegatedUser = false;
$isAreaAdmin = false;
$isResponsible = false;
$isDone = false;

$arrayStatusToMonitor = [];
$textStatusToMonitor = "";
$statusToMonitor = $config['stats_to_close_by_inactivity'];
$statusOutInactivity = $config['stat_out_inactivity'];

if (!empty($statusToMonitor)) {
	$arrayStatusToMonitor = explode(',', (string)$statusToMonitor);
	$textStatusToMonitor = implode(', ', $arrayStatusToMonitor);
}

$csrf_session_key = (isset($_POST['csrf_session_key']) ? $_POST['csrf_session_key'] : "");


if (isset($_POST['onlyOpen']) && $_POST['onlyOpen'] == 1) {

	$ticketData = getTicketData($conn, (int)$_POST['numero']);
	if (empty($ticketData)) {
		exit('Número de chamado inválido!');
	}
	$openerData = getUserInfo($conn, $ticketData['aberto_por'], '', ['u.AREA as area_id', 'u.email', 'u.nome']);

	$isDone = (!empty($ticketData['data_fechamento']));

	if ($_SESSION['s_uid'] == $ticketData['aberto_por']) {
		$isRequester = true;
	} else {
		/* Checar se é o gerente da área de origem do chamado */
		// $openerData = getUserInfo($conn, $ticketData['aberto_por'], '', ['u.AREA as area_id']);

		$managebleAreas = getManagedAreasByUser($conn, $_SESSION['s_uid']);	
		$managebleAreas = array_column($managebleAreas, 'sis_id');
		$isAreaAdmin = in_array($openerData['area_id'], $managebleAreas);

		$isResponsible = isTicketTreater($conn, (int)$_POST['numero'], $_SESSION['s_uid']);

	}

	$isDelegatedUser = ($_SESSION['s_nivel'] == 3 && isUserCoAuthorForTicket($conn, $_SESSION['s_uid'], (int)$_POST['numero']) && $allowTicketsDelegation);

	$exception = "";
	$mailNotification = "";
	$numero = (int)$_POST['numero'];
	$data = [];
	$data['numero'] = $numero;
	$comment = (isset($_POST['add_comment']) ? noHtml($_POST['add_comment']) : "");

	
	if (empty($comment)) {
		
		$data['success'] = false; 
        $data['field_id'] = "add_comment";
        $data['message'] = message('warning', 'Ooops!', trans('MSG_EMPTY_DATA'), '');
        echo json_encode($data);
        return false;
	}

	/* Checagem se o comentário está vindo de qualquer um dos tipos de usuários permitidos ou se o chamado ja foi fechado */
	if ((!$isRequester && !$isDelegatedUser && !$isAreaAdmin && !$isResponsible) || $isDone) {
		$data['success'] = false;
		$data['field_id'] = "add_comment";
		$data['message'] = message('warning', 'Ooops!', trans('MSG_PERMISSION_DENIED'), '');
		echo json_encode($data);
		return false;
	}

	if (!csrf_verify($_POST, $csrf_session_key)) {
		$data['success'] = false; 
		$data['message'] = message('warning', 'Ooops!', trans('FORM_ALREADY_SENT'),'');
		echo json_encode($data);
		return false;
	}

	
	$sql = "INSERT 
			INTO 
				assentamentos 
				(
					ocorrencia, 
					assentamento, 
					created_at, 
					responsavel, 
					asset_privated, 
					tipo_assentamento
				) 
					values
				(
					:numero,
					:comment,
					:created_at,
					:responsavel,
					0,
					8
				)";
	try {
		$res = $conn->prepare($sql);
		$res->bindParam(':numero', $numero, \PDO::PARAM_INT);
		$res->bindParam(':comment', $comment, \PDO::PARAM_STR);
		$res->bindParam(':created_at', $now, \PDO::PARAM_STR);
		$res->bindParam(':responsavel', $_SESSION['s_uid'], \PDO::PARAM_INT);
		$res->execute();

		$notice_id = $conn->lastInsertId();
		setUserTicketNotice($conn, 'assentamentos', $notice_id);
		
		$data['message'] = trans('TICKET_ENTRY_SUCCESS_ADDED');
		
		/**
		 * Se for o solicitante ou usuário delegado ou o gerente da área de origem 
		 * e o status do chamado for um dos status monitorados quanto a inatividade, 
		 * então será necessário atualizar o status do chamado
		 */
		if (($isRequester || $isDelegatedUser || $isAreaAdmin) && !empty($arrayStatusToMonitor) && in_array($ticketData['status'], $arrayStatusToMonitor)) {

			/* Atualizar o status do chamado */
			$sql = "UPDATE ocorrencias SET `status` = :status WHERE numero = :numero";
			
			try {
				$exec = $conn->prepare($sql);
				$exec->bindParam(':status', $statusOutInactivity);
				$exec->bindParam(':numero', $numero);
				$exec->execute();

				/* Atualiza o tickets_stages */
				$stopTimeStage = insert_ticket_stage($conn, $numero, 'stop', $statusOutInactivity, null, $now);
				$startTimeStage = insert_ticket_stage($conn, $numero, 'start', $statusOutInactivity, null, $now);


				/* Array para a funcao recordLog - estágio anterior à modificação */
				$arrayBeforePost = [];
				$arrayBeforePost['status_cod'] = $ticketData['status'];

				/* Array para a função recordLog - estágio posterior à modificação */
				$afterPost = [];
				$afterPost['status'] = $statusOutInactivity;

				$operationType = 21; /* OPT_OPERATION_REQUESTER_IS_ALIVE */
				/* Função que grava o registro de alterações do chamado */
				$recordLog = recordLog($conn, $numero, $arrayBeforePost, $afterPost, $operationType, null, false, $now); 

			}
			catch (\Exception $e) {
				logDatabaseError($e, __METHOD__);
				$data['success'] = false; 
				$data['message'] = trans('MSG_SOMETHING_GOT_WRONG');
				$_SESSION['flash'] = message('warning', 'Ooops!', $data['message'], '');
				echo json_encode($data);
				return false;
			}
		}
	
	}
	catch (\Exception $e) {
		logDatabaseError($e, __METHOD__);
		$data['message'] = trans('MSG_SOMETHING_GOT_WRONG');
	}
			

	/* Checagens para upload de arquivos - vale para todos os actions */
	$totalFiles = ($_FILES ? count($_FILES['anexo']['name']) : 0);
	$filesClean = [];
	if ($totalFiles > $config['conf_qtd_max_anexos']) {

		$data['success'] = false; 
		$data['message'] .= '<hr>Too many files';
		echo json_encode($data);
		$_SESSION['flash'] = message('warning', 'Ooops!', $data['message'], '');
		return false;
	}

	$uploadMessage = "";
	$emptyFiles = 0;
	/* Testa os arquivos enviados para montar os índices do recordFile*/
	if ($totalFiles) {
		foreach ($_FILES as $anexo) {
			$file = array();
			for ($i = 0; $i < $totalFiles; $i++) {
				/* fazer o que precisar com cada arquivo */
				/* acessa:  $anexo['name'][$i] $anexo['type'][$i] $anexo['tmp_name'][$i] $anexo['size'][$i]*/
				if (!empty($anexo['name'][$i])) {
					$file['name'] =  $anexo['name'][$i];
					$file['type'] =  $anexo['type'][$i];
					$file['tmp_name'] =  $anexo['tmp_name'][$i];
					$file['error'] =  $anexo['error'][$i];
					$file['size'] =  $anexo['size'][$i];
	
					$upld = upload('anexo', $config, $config['conf_upld_file_types'], $file);
					if ($upld == "OK") {
						$recordFile[$i] = true;
						$filesClean[] = $file;
					} else {
						$recordFile[$i] = false;
						$uploadMessage .= $upld;
					}
				} else {
					$emptyFiles++;
				}
			}
		}
		$totalFiles -= $emptyFiles;
		
		if (strlen((string)$uploadMessage) > 0) {
			$data['success'] = false; 
			$data['field_id'] = "idInputFile";
			$data['message'] = message('warning', 'Ooops!', $uploadMessage, '');
			echo json_encode($data);
			$_SESSION['flash'] = $data['message'];
			return false;                
		}
	}

	/* Upload de arquivos - Todos os actions */
	foreach ($filesClean as $attach) {
		$fileinput = $attach['tmp_name'];
		$tamanho = getimagesize($fileinput);
		$tamanho2 = filesize($fileinput);

		if (!$tamanho) {
			/* Nâo é imagem */
			unset ($tamanho);
			$tamanho = [];
			$tamanho[0] = null;
			$tamanho[1] = null;
		}

		if (chop($fileinput) != "") {
			$fileStream = fopen($fileinput, 'rb');
			
			$attach['name'] = noSpace($attach['name']);
        	$tamanho0 = $tamanho[0];
        	$tamanho1 = $tamanho[1];
			
			$sqlFile = "INSERT INTO imagens (img_nome, img_oco, img_tipo, img_bin, img_largura, img_altura, img_size) values 
                    (
                        :img_nome,
                        :img_oco,
                        :img_tipo,
                        :img_bin,
                        :img_largura,
                        :img_altura,
                        :img_size
                    )";
			try {
				$res = $conn->prepare($sqlFile);
				$res->bindParam(':img_nome', $attach['name'], \PDO::PARAM_STR);
				$res->bindParam(':img_oco', $data['numero'], \PDO::PARAM_INT);
				$res->bindParam(':img_tipo', $attach['type'], \PDO::PARAM_STR);
				$res->bindParam(':img_bin', $fileStream, \PDO::PARAM_LOB);
				$res->bindParam(':img_largura', $tamanho0, \PDO::PARAM_INT);
				$res->bindParam(':img_altura', $tamanho1, \PDO::PARAM_INT);
				$res->bindParam(':img_size', $tamanho2, \PDO::PARAM_INT);
				$res->execute();
			} catch (\Exception $e) {
				logDatabaseError($e, __METHOD__);
				$data['message'] = $data['message'] . "<hr>" . trans('MSG_ERR_NOT_ATTACH_FILE');
			}
			
			fclose($fileStream);
			unlink($fileinput);
			
		}
	}
	/* Final do upload de arquivos */



	/* Checa se o chamado possui um ID de mensagem, quando aberto por e-mail */
	$references_info = getTicketEmailReferences($conn, $data['numero']);

	/* Variáveis de ambiente para envio de e-mail: todos os actions */
	$VARS = getEnvVarsValues($conn, $data['numero']);

	$mailSendMethod = 'send';
	if ($mailConfig['mail_queue']) {
		$mailSendMethod = 'queue';
	}

	$coAuthors = [];
	$arrayRecipients = [];

	if ($isRequester || $isDelegatedUser || $isAreaAdmin) {
		$event = 'edita-para-area';

		$arrayRecipients[] = [
			'email' => $VARS['%area_email%'],
			'nome' => $VARS['%area%'],
			'aberto_por_delegado' => $VARS['%aberto_por%'],
			'user_id_for_notification' => 0
		];
		
	} else {
		$event = 'edita-para-usuario';

		/* Usuário solicitante original */
		$arrayRecipients[] = [
			'email' => $VARS['%contato_email%'] ?? $openerData['email'],
			'nome' => $VARS['%contato%'] ?? $openerData['nome'],
			'aberto_por_delegado' => $VARS['%aberto_por%'],
			'user_id_for_notification' => 0
		];

		/* Usuários delegados, caso aplicável */
		if ($allowTicketsDelegation) {
            $coAuthors = getTicketCoAuthors($conn, $numero);
            foreach ($coAuthors as $coAuthor) {
                $arrayRecipients[] = [
                    'email' => $coAuthor['email'],
                    'nome' => $coAuthor['nome'],
					'aberto_por_delegado' => $coAuthor['nome'],
					'user_id_for_notification' => $coAuthor['user_id']
                ];
            }
        }
	}

	$eventTemplate = getEventMailConfig($conn, $event);


	/* Para adicionar o link para o chamado nas notificações diretas para delegados */
	$ticketNumberSeparator = "%tkt%{$numero}";
	$comment .= ': ' .$ticketNumberSeparator;


	foreach ($arrayRecipients as $recipient) {
		/* Injeção da variável para o nome do solicitante em função dos usuários delegados */
		$VARS['%aberto_por%'] = $recipient['aberto_por_delegado'];
        
		/* Disparo do e-mail (ou fila no banco) para os usuários: original e delegados (caso aplicável) */
        $mail->bootstrap(
            transvars($eventTemplate['msg_subject'], $VARS),
            transvars($eventTemplate['msg_body'], $VARS),
            $recipient['email'],
            $recipient['nome'],
            $numero
        );

        if (!$mail->{$mailSendMethod}()) {
            $exception .= "<hr>" . trans('EMAIL_NOT_SENT') . "<hr>" . $mail->message()->getText();
            error_log("Failed to send email: " . $mail->message()->getText());
        }

		if ($recipient['user_id_for_notification']) {
			$sentNotification = setUserNotification($conn, $recipient['user_id_for_notification'], 2, $comment, $_SESSION['s_uid']);
			if (!$sentNotification) {
				error_log("Failed to send notification to user: " . $recipient['user_id_for_notification']);
			}
		}
    }

	$_SESSION['flash'] = message('success', '', trans('TICKET_ENTRY_SUCCESS_ADDED') . $exception, '');

	echo json_encode([
		'success' => true,
		'message' => trans('TICKET_ENTRY_SUCCESS_ADDED') . $exception,
		'number' => $data['numero']
	]);

	return false;
}
echo json_encode([
	'success' => false,
	'message' => trans('MSG_SOMETHING_GOT_WRONG')
]);
return false;
