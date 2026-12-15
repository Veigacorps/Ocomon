<?php require_once  __DIR__ . "/" . "../../includes/safe_session.php";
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
header('Content-Type: application/json; charset=utf-8');
if (!isset($_SESSION['s_logado']) || $_SESSION['s_logado'] == 0) {
    $_SESSION['session_expired'] = 1;
    echo "<script>top.window.location = '../../index.php'</script>";
    exit;
}

require_once __DIR__ . "/" . "../../includes/classes/ConnectPDO.php";
require_once __DIR__ . "/" . "../../includes/functions/ticket_delegate_functions.php";

use OcomonApi\Support\Email;
use includes\classes\ConnectPDO;
use OcomonApi\WebControllers\FormFields;

$conn = ConnectPDO::getInstance();
$formfield = new FormFields();
$fieldsEdit = $formfield::getInstance("ocorrencias", "edit");
$fieldsClose = $formfield::getInstance("ocorrencias", "close");

$mail = new Email();
$mail->configureMailer();


$allowTicketsDelegation = getConfigValue($conn, 'ALLOW_TICKETS_DELEGATION') ?? 0;

$post = $_POST;
// var_dump($post);
$data = [];
$hasFile = false;
// $totalFiles = ($_FILES ? count($_FILES['anexo']['name']) : 0);
$totalFiles = ($_FILES && array_key_exists('anexo', $_FILES) ? count($_FILES['anexo']['name']) : 0);


if ($totalFiles) {
    /** Checagem se há anexos a fim de validar caso o campo seja de preenchimento obrigatório */
    /* Removendo o indice 'files' que pode existir em alguns casos enviado pelo Summernote */
    unset($_FILES['files']);

    foreach ($_FILES as $anexo) {
        $file = array();
        for ($i = 0; $i < $totalFiles; $i++) {
            
            if (!empty($anexo['name'][$i])) {
                $hasFile = true;
            }
        }
    }
}
$now = date("Y-m-d H:i:s");

$config = getConfig($conn);
$mailConfig = getMailConfig($conn);
$loggedUserData = getUserInfo($conn, $_SESSION['s_uid']);

$defaultChannel = getDefaultChannel($conn);
$defaultChannel = (!empty($defaultChannel) ? $defaultChannel['id'] : 1);


$data['profile_id'] = (isset($post['profile_id']) && !empty($post['profile_id']) ? $post['profile_id'] : $_SESSION['s_screen']);

/** @var array $QRY */
$qry_profile_screen = $QRY["useropencall_custom"];
$qry_profile_screen .= " AND  c.conf_cod = :profile_id";
$res_screen = $conn->prepare($qry_profile_screen);
$res_screen->bindValue(':profile_id', $data['profile_id'], \PDO::PARAM_INT);
$res_screen->execute();
$screen = $res_screen->fetch(PDO::FETCH_ASSOC);

$sqlProfileScreenGlobal = $QRY["useropencall"];
$resScreenGlobal = $conn->query($sqlProfileScreenGlobal);
$screenGlobal = $resScreenGlobal->fetch(PDO::FETCH_ASSOC);


$recordFile = [];
$erro = false;
$exception = "";
$screenNotification = "";
$mailSent = false;
$mailNotification = "";
$data['success'] = true;
$data['message'] = "";
$data['numero'] = treatArrayKeyValue($post, 'numero', 'int');
$data['action'] = treatArrayKeyValue($post, 'action');


/* Estrutura para registro de log de modificações */
$ticketData = [];
$mappedTicketData = [];
if (!empty($data['numero'])) {
    $ticketData = getTicketData($conn, $data['numero']);
    $mappedTicketData = mapTicketDataToLogPost($ticketData);
}



if (empty($data['action'])) {
    /* Pode ser problema no arquivo de configuração do php, quanto ao post_max_size */
    // var_dump($post);
    // var_dump($_FILES);

    $data['success'] = false;
    $data['message'] = message('warning', '', trans('MSG_SOMETHING_GOT_WRONG'), '');
    echo json_encode($data);
    return false;
    
}

$data['field_id'] = "";

$status_cost_updated = (int)$config['status_cost_updated'] ?? 1;
$ticket_cost_before_action = 0;
$ticket_cost_after_action = 0;
$tickets_cost_field = (!empty($config['tickets_cost_field']) ? (int)$config['tickets_cost_field'] : "");

if ($data['numero'] && !empty($tickets_cost_field)) {
    $cost_field_info = getTicketCustomFields($conn, $data['numero'], $tickets_cost_field);
    $ticket_cost_before_action = priceDB($cost_field_info['field_value']);
}


$doneStatus = 4;
$data['entry_type'] = 15;
$data['operation_type'] = 4;

$isRequester = (isset($post['is_requester']) && $post['is_requester']);
$timeToClose = (int)$config['conf_time_to_close_after_done'];

/* Se não for o próprio solicitante que estiver encerrando e a configuração de tempo para avaliar for maior que 0 */
$needToBeRated = !$isRequester && $timeToClose > 0;
if ($needToBeRated) {
    $doneStatus = (int)$config['conf_status_done'];
    $data['entry_type'] = 16;
    $data['operation_type'] = 9;
}

$data['format_bar'] = hasFormatBar($config, '%oco%');

$data['client'] = (isset($post['client']) ? noHtml($post['client']) : "");
if ($_SESSION['s_nivel'] == 3) {
    /* Se for usuário-final, será abertura, pega o cliente configurado para o usuário */
    $endUserInfo = getUserInfo($conn, $_SESSION['s_uid']);
    $data['client'] = (!empty($endUserInfo['user_client']) ? $endUserInfo['user_client'] : "");
}


$data['sistema'] = (isset($post['sistema']) && !empty($post['sistema']) ? noHtml($post['sistema']) : "-1");
$data['area_destino'] = (isset($screen) && (is_array($screen)) && !empty($screen['conf_opentoarea']) ? $screen['conf_opentoarea'] : "-1");
$data['problema'] = (isset($post['problema']) && !empty($post['problema']) ? noHtml($post['problema']) : "-1");
$data['radio_prob'] = (isset($post['radio_prob']) ? noHtml($post['radio_prob']) : $data['problema']);

$data['descricao'] = (isset($post['descricao']) && !empty(getPlainText($post['descricao'])) ? $post['descricao'] : "");
if (!$data['format_bar']) {
    $data['descricao'] = nl2br(htmlspecialchars($data['descricao'], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
} else {
    $data['descricao'] = sanitizeSafeHtml($data['descricao']);
}



$data['unidade'] = (isset($post['instituicao']) && !empty($post['instituicao']) ? noHtml($post['instituicao']) : "-1");
$data['etiqueta'] = (isset($post['equipamento']) ? noHtml($post['equipamento']) : "");
$data['department'] = (isset($post['local']) && !empty($post['local']) ? noHtml($post['local']) : "-1");


$data['aberto_por'] = (isset($post['requester']) && !empty($post['requester']) ? (int)$post['requester'] : (int)$_SESSION['s_uid']);

$data['registration_operator'] = (isset($_SESSION['s_uid']) ? (int)$_SESSION['s_uid'] : "");



if ($_SESSION['s_nivel'] == 3 && $data['aberto_por'] != $_SESSION['s_uid']) {

	$author_department = getUserDepartment($conn, $_SESSION['s_uid']);
	$requester_department = getUserDepartment($conn, $data['aberto_por']);
	
	if (empty($author_department) || $author_department != $requester_department) {
		$data['success'] = false; 
        $data['field_id'] = "requester";
        $data['message'] = message('warning', '', trans('MSG_INVALID_REQUESTER'), '');
        echo json_encode($data);
        return false;
	}
}


$data['logado'] = (isset($_SESSION['s_uid']) ? intval($_SESSION['s_uid']) : "");

$data['input_tags'] = (isset($post['input_tags']) && !empty($post['input_tags']) ? noHtml($post['input_tags']) : "");

$data['forward'] = (isset($post['foward']) && !empty($post['foward'] && $post['foward'] != "-1") ? noHtml($post['foward']) : $_SESSION['s_uid']);
$data['operator'] = $data['forward'];

$data['contato'] = treatArrayKeyValue($post, 'contato');
$data['contato_email'] = treatArrayKeyValue($post, 'contato_email');
$data['telefone'] = (isset($post['telefone']) && !empty($post['telefone']) ? noHtml($post['telefone']) : "");

if (!empty($data['telefone']) && strlen($data['telefone']) > 40) {
    $data['telefone'] = substr($data['telefone'], 0, 40);
}


$data['channel'] = (isset($post['channel']) ? noHtml($post['channel']) : "");
$data['prioridade'] = (isset($post['prioridade']) && !empty($post['prioridade']) ? intval($post['prioridade']) : "-1");
$data['father'] = ((isset($post['pai']) ? intval($post['pai']) : ""));
$fatherData = [];
if (!empty($data['father'])) {
    $fatherData = getTicketData($conn, $data['father']);
}


/* Data para agendamento */
$data['is_scheduled'] = 0;
$data['schedule_to'] = (isset($post['date_schedule']) && !empty($post['date_schedule']) ? noHtml($post['date_schedule']) : null);
$data['date_schedule_typed'] = $data['schedule_to'];
if ($data['schedule_to'] != "") {
    $data['schedule_to'] = dateDB($data['schedule_to']);
    $data['is_scheduled'] = 1;
}


$data['mail_area'] = (isset($post['mailAR']) ? $post['mailAR'] : "");

$data['mail_operador'] = (isset($post['mailOP']) ? $post['mailOP'] : "");
$data['mail_usuario'] = (isset($post['mailUS']) ? $post['mailUS'] : "");

$data['sla_out'] = (isset($post['sla_out']) ? $post['sla_out'] : 0); /* action = close */
$data['justificativa'] = (isset($post['justificativa']) && !empty($post['justificativa']) ? noHtml($post['justificativa']) : "");
$data['script_solution'] = (isset($post['script_sol']) ? noHtml($post['script_sol']) : "");

$data['technical_description'] = treatArrayKeyValue($post, 'descProblema');
$data['technical_solution'] = treatArrayKeyValue($post, 'descSolucao');

$data['global_uri'] = "";

$data['entry_privated'] = (isset($post['check_asset_privated']) ? noHtml($post['check_asset_privated']) : 0);
$data['data_atendimento'] = (isset($post['data_atend']) ? noHtml($post['data_atend']) : "");

$data['entry'] = (isset($post['assentamento']) && !empty($post['assentamento']) ? noHtml($post['assentamento']) : "");
$textToNotification = $data['entry'];
$textDoneToNotification = trans('MSG_YOUR_TICKET_HAS_BEEN_DONE');


$data['first_response'] = (isset($post['resposta']) ? noHtml($post['resposta']) : "");
$data['total_files_to_deal'] = (isset($post['cont']) ? noHtml($post['cont']) : 0);
$data['total_relatives_to_deal'] = (isset($post['contSub']) ? noHtml($post['contSub']) : 0);
$data['total_entries_to_deal'] = (isset($post['total_asset']) ? noHtml($post['total_asset']) : 0);


/* Canal padrão caso não seja informado */
if (empty($data['channel'])) {
    $data['channel'] = $defaultChannel;
}


/* Informações sobre a área destino */
$areaToInfo = (isset($screen) && (is_array($screen)) && isset($screen['conf_opentoarea']) ? getAreaInfo($conn, $screen['conf_opentoarea']) : []);

$rowAreaTo = ($data['sistema'] != '-1' ? getAreaInfo($conn, $data['sistema']) : $areaToInfo);



/* Para pegar o estado da ocorrência antes da atualização e permitir a gravação do log de modificações */
$arrayBeforePost = "";
if (!empty($data['numero'])) {
    $qryfull = $QRY["ocorrencias_full_ini"]." WHERE o.numero = :numero";
    $execfull = $conn->prepare($qryfull);
    $execfull->bindValue(':numero', $data['numero']);
    $execfull->execute();
    $arrayBeforePost = $execfull->fetch();
}

/* Tratando de acordo com os actions */
if ($data['action'] == "open") {
    $data['status'] = 1; /* Aguardando atendimento */
    if ($data['forward'] != $_SESSION['s_uid']) {
        $data['status'] = $config['conf_foward_when_open'];
    }

    if ($data['is_scheduled']) {
        $data['status'] =  $config['conf_schedule_status'];
    }

} elseif ($data['action'] == "edit") {
    

    $data['status'] = (isset($post['status']) && !empty($post['status']) ? noHtml($post['status']) : "-1");
    $data['old_status'] = (isset($post['oldStatus']) ? noHtml($post['oldStatus']) : $data['status']);

    /* Se o chamado estiver encerrado não permito que o status seja alterado */
    $data['status'] = ($data['old_status'] == 4 ? 4 : $data['status']);


    $data['aberto_por'] = $arrayBeforePost['aberto_por_cod'];


    $qryGlobalUri = "SELECT * FROM global_tickets WHERE gt_ticket = :numero ";
    $resGlobalUri = $conn->prepare($qryGlobalUri);
    $resGlobalUri->bindValue(':numero', $data['numero']);
    $resGlobalUri->execute();
    
    $rowGlobalUri = $resGlobalUri->fetch();
    $data['global_uri'] = (!empty($rowGlobalUri['gt_id']) ? $rowGlobalUri['gt_id'] : "");

} elseif ($data['action'] == "close") {
    $data['status'] = $doneStatus; /* Encerrado ou concluído*/

    $data['aberto_por'] = $arrayBeforePost['aberto_por_cod'];

    getGlobalTicketRatingId($conn, $data['numero']);

    $qryGlobalUri = "SELECT * FROM global_tickets WHERE gt_ticket = :numero ";
    $resGlobalUri = $conn->prepare($qryGlobalUri);
    $resGlobalUri->bindValue(':numero', $data['numero']);
    $resGlobalUri->execute();
    $rowGlobalUri = $resGlobalUri->fetch();
    $data['global_uri'] = (!empty($rowGlobalUri['gt_id']) ? $rowGlobalUri['gt_id'] : "");


    /* Dados de operadores extras e períodos de atendimento */
    $data['treater_extra'] = (isset($post['treater_extra']) ? $post['treater_extra'] : []);
    $data['treating_start_date'] = (isset($post['treating_start_date']) ? $post['treating_start_date'] : []);
    $data['treating_stop_date'] = (isset($post['treating_stop_date']) ? $post['treating_stop_date'] : []);

    /* remover elementos vazios dos arrays */
    $data['treater_extra'] = array_filter($data['treater_extra']);
    $data['treating_start_date'] = array_filter($data['treating_start_date']);
    $data['treating_stop_date'] = array_filter($data['treating_stop_date']);
}

$tooShortTag = false;
if (!empty($data['input_tags'])) {
    $arrayTags = explode(',', (string)$data['input_tags']);
    
    foreach ($arrayTags as $tag) {
        if (strlen((string)$tag) < 4)
            $tooShortTag = true;
    }

    if ($tooShortTag) {
        $data['success'] = false; 
        $data['field_id'] = "input_tags";
        $data['message'] = message('warning', '', trans('ERROR_MIN_SIZE_OF_TAGNAME'), '');
        echo json_encode($data);
        return false;
    }
}




/* Checagem de preenchimento dos campos obrigatórios*/
if ($data['action'] == "open") {

    /* Recebe os valores de obrigatorieda para cada campo onde se aplica */
	$required_fields = getFormRequiredInfo($conn, $data['profile_id']);

    if (is_array($screen) && $screen['conf_scr_client'] == '1' &&  empty($data['client']) && (!count($required_fields) || $required_fields['conf_scr_client'])) {
        $data['success'] = false; 
        $data['field_id'] = "client";
    } elseif (is_array($screen) && $screen['conf_scr_area'] == '1' && $data['sistema'] == "-1" && (!count($required_fields) || $required_fields['conf_scr_area'])) {
        $data['success'] = false; 
        $data['field_id'] = "idArea";
    } elseif (is_array($screen) && $screen['conf_scr_prob'] == '1' && $data['problema'] == "-1" && (!count($required_fields) || $required_fields['conf_scr_prob'])) {
        $data['success'] = false; 
        $data['field_id'] = "idProblema";
    } elseif (is_array($screen) && $screen['conf_scr_desc'] == '1' && $data['descricao'] == "" && (!count($required_fields) || $required_fields['conf_scr_desc'])) {
        $data['success'] = false; 
        $data['field_id'] = "idDescricao";
    } elseif (is_array($screen) && $screen['conf_scr_unit'] && $data['unidade'] == "-1"  && (!count($required_fields) || $required_fields['conf_scr_unit'])) {
        $data['success'] = false; 
        $data['field_id'] = "idUnidade";
    } elseif (is_array($screen) && $screen['conf_scr_tag'] && $data['etiqueta'] == ""  && (!count($required_fields) || $required_fields['conf_scr_tag'])) {
        $data['success'] = false; 
        $data['field_id'] = "idEtiqueta";
    } elseif (is_array($screen) && $screen['conf_scr_contact'] == '1' && empty($data['contato']) && (!count($required_fields) || $required_fields['conf_scr_contact'])) {
        $data['success'] = false; 
        $data['field_id'] = "contato";
    } elseif (is_array($screen) && $screen['conf_scr_contact_email'] == '1' && empty($data['contato_email']) && (!count($required_fields) || $required_fields['conf_scr_contact_email'])) {
        $data['success'] = false; 
        $data['field_id'] = "contato_email";
    } elseif (is_array($screen) && $screen['conf_scr_fone'] == '1' && $data['telefone'] == ""  && (!count($required_fields) || $required_fields['conf_scr_fone'])) {
        $data['success'] = false; 
        $data['field_id'] = "idTelefone";
    } elseif (is_array($screen) && $screen['conf_scr_local'] == '1' && $data['department'] == "-1"  && (!count($required_fields) || $required_fields['conf_scr_local'])) {
        $data['success'] = false; 
        $data['field_id'] = "idLocal";
    } elseif (is_array($screen) && $screen['conf_scr_upload'] == '1' && !$hasFile  && (!count($required_fields) || (isset($required_fields['conf_scr_upload']) && $required_fields['conf_scr_upload']))) {
        $data['success'] = false; 
        $data['field_id'] = "idInputFile";
    } 
    elseif (is_array($screen) && $screen['conf_scr_foward'] == '1' && $data['forward'] == $_SESSION['s_uid'] && (!count($required_fields) || $required_fields['conf_scr_foward'])) {
        $data['success'] = false; 
        $data['field_id'] = "idFoward";
    }


    if ($data['success'] == false) {
        $data['message'] = message('warning', '', trans('MSG_EMPTY_DATA'), '');
        echo json_encode($data);
        return false;
    }

    if (!empty($data['contato_email']) && !filter_var($data['contato_email'], FILTER_VALIDATE_EMAIL)) {
        $data['success'] = false; 
        $data['field_id'] = "contato_email";
        $data['message'] = message('warning', '', trans('WRONG_FORMATTED_URL'), '');
        echo json_encode($data);
        return false;
    }


    if ($data['is_scheduled']) {
        if (!isValidDate($data['date_schedule_typed'], 'd/m/Y H:i')) {
            $data['success'] = false; 
            $data['field_id'] = "idDate_schedule";
            $data['message'] = message('warning', '', trans('BAD_FIELD_FORMAT'), '');
            echo json_encode($data);
            return false;
        }
    
        $today = new DateTime();
        $schedule_to = new DateTime($data['schedule_to']);
        if ($today > $schedule_to) {
            $data['success'] = false; 
            $data['field_id'] = "idDate_schedule";
            $data['message'] = message('warning', '', trans('DATE_NEEDS_TO_BE_IN_FUTURE'), '');
            echo json_encode($data);
            return false;
        }
    }
}


/* Validações na edição */
if ($data['action'] == "edit") {

    if (empty($data['client']) && $fieldsEdit->isRequired("client")) {
        $data['success'] = false; 
        $data['field_id'] = "client";
    } elseif ($data['sistema'] == "-1"  && $fieldsEdit->isRequired("area")) {
        $data['success'] = false; 
        $data['field_id'] = "idArea";
    } elseif ($data['problema'] == "-1"  && $fieldsEdit->isRequired("issue")) {
        $data['success'] = false; 
        $data['field_id'] = "idProblema";
    } elseif ($data['unidade'] == "-1"  && $fieldsEdit->isRequired("unit")) {
        $data['success'] = false; 
        $data['field_id'] = "idUnidade";
    } elseif ($data['etiqueta'] == ""  && $fieldsEdit->isRequired("asset_tag")) {
        $data['success'] = false; 
        $data['field_id'] = "idEtiqueta";
    } elseif (empty($data['contato']) && $fieldsEdit->isRequired("contact")) {
        $data['success'] = false; 
        $data['field_id'] = "contato";
    } elseif (empty($data['contato_email'])  && $fieldsEdit->isRequired("contact_email")) {
        $data['success'] = false; 
        $data['field_id'] = "contato_email";
    } elseif ($data['telefone'] == ""  && $fieldsEdit->isRequired("phone")) {
        $data['success'] = false; 
        $data['field_id'] = "idTelefone";
    } elseif ($data['department'] == "-1"  && $fieldsEdit->isRequired("department")) {
        $data['success'] = false; 
        $data['field_id'] = "idLocal";
    } elseif ($data['entry'] == "" && $data['action'] == "edit") {
        $data['success'] = false; 
        $data['field_id'] = "idAssentamento";
    }

    if ($data['success'] == false) {
        $data['message'] = message('warning', '', trans('MSG_EMPTY_DATA'), '');
        echo json_encode($data);
        return false;
    }

    if (!empty($data['contato_email']) && !filter_var($data['contato_email'], FILTER_VALIDATE_EMAIL)) {
        $data['success'] = false; 
        $data['field_id'] = "contato_email";
        $data['message'] = message('warning', '', trans('WRONG_FORMATTED_URL'), '');
        echo json_encode($data);
        return false;
    }
}

/* Validações no encerramento */
if ($data['action'] == "close") {

    if (empty($data['client'])  && $fieldsClose->isRequired("client")) {
        $data['success'] = false; 
        $data['field_id'] = "client";
    } elseif ($data['sistema'] == "-1"  && $fieldsClose->isRequired("area")) {
        $data['success'] = false; 
        $data['field_id'] = "idArea";
    } elseif ($data['problema'] == "-1"  && $fieldsClose->isRequired("issue")) {
        $data['success'] = false; 
        $data['field_id'] = "idProblema";
    } elseif ($data['unidade'] == "-1"  && $fieldsClose->isRequired("unit")) {
        $data['success'] = false; 
        $data['field_id'] = "idUnidade";
    } elseif ($data['etiqueta'] == ""  && $fieldsClose->isRequired("asset_tag")) {
        $data['success'] = false; 
        $data['field_id'] = "idEtiqueta";
    } elseif (empty($data['contato']) && $fieldsClose->isRequired("contact")) {
        $data['success'] = false; 
        $data['field_id'] = "contato";
    } elseif (empty($data['contato_email']) && $fieldsClose->isRequired("contact_email")) {
        $data['success'] = false; 
        $data['field_id'] = "contato_email";
    } elseif ($data['telefone'] == ""  && $fieldsClose->isRequired("phone")) {
        $data['success'] = false; 
        $data['field_id'] = "idTelefone";
    } elseif ($data['department'] == "-1"  && $fieldsClose->isRequired("department")) {
        $data['success'] = false; 
        $data['field_id'] = "idLocal";
    } elseif (empty($data['technical_description']) && $fieldsClose->isRequired("tech_description")) {
        $data['success'] = false; 
        $data['field_id'] = "idDescProblema";
    } elseif (empty($data['technical_solution']) && $fieldsClose->isRequired("solve_description")) {
        $data['success'] = false; 
        $data['field_id'] = "idDescSolucao";
    } elseif ($data['justificativa'] == "" && $data['sla_out'] == 1 && $config['conf_desc_sla_out']) {
        $data['success'] = false; 
        $data['field_id'] = "idJustificativa";
    }

    if ($data['success'] == false) {
        $data['message'] = message('warning', '', trans('MSG_EMPTY_DATA'), '');
        echo json_encode($data);
        return false;
    }

    if (!empty($data['contato_email']) && !filter_var($data['contato_email'], FILTER_VALIDATE_EMAIL)) {
        $data['success'] = false; 
        $data['field_id'] = "contato_email";
        $data['message'] = message('warning', '', trans('WRONG_FORMATTED_URL'), '');
        echo json_encode($data);
        return false;
    }



    /* Períodos de atendimento de operadores - entrada manual */
    if (count($data['treater_extra']) != count($data['treating_start_date']) || count($data['treater_extra']) != count($data['treating_stop_date'])) {
        $data['success'] = false; 
        $data['message'] = message('warning', '', trans('MSG_MISSING_DATA_ADD_TREATERS'), '');
        echo json_encode($data);
        return false;
    }

    /* Conferindo a formatação das datas informadas */
    $validDate = true;
    foreach ($data['treating_start_date'] as $dateStart) {
        if (!isValidDate($dateStart, 'd/m/Y H:i')) {
            $validDate = false;
            break;
        }
    }
    /* Conferindo a formatação das datas informadas */
    foreach ($data['treating_stop_date'] as $dateStop) {
        if (!isValidDate($dateStop, 'd/m/Y H:i')) {
            $validDate = false;
            break;
        }
    }

    if (!$validDate) {
        $data['success'] = false; 
        $data['message'] = message('warning', '', trans('MSG_WRONG_DATE_FORMAT'), '');
        echo json_encode($data);
        return false;
    }

    /* Formatando as datas recebidas nos array $data['treating_start_date'] e $data['treating_stop_date'] */
    $data['treating_start_date'] = array_map('dateDB', $data['treating_start_date']);
    $data['treating_stop_date'] = array_map('dateDB', $data['treating_stop_date']);



    /* Conferindo se os períodos são válidos */
    $validPeriod = true;
    foreach ($data['treating_start_date'] as $key => $value) {

        if (strtotime($value) >= strtotime($data['treating_stop_date'][$key])) {
            $validPeriod = false;
            break;
        }
    }

    if (!$validPeriod) {
        $data['success'] = false; 
        $data['message'] = message('warning', '', trans('MSG_COMPARE_DATE'), '');
        echo json_encode($data);
        return false;
    }

    /* A data final não pode ser superior à data atual */
    $validStopDate = true;
    foreach ($data['treating_stop_date'] as $key => $value) {
        if ($value > date('Y-m-d H:i:s')) {
            $validStopDate = false;
            break;
        }
    }

    if (!$validStopDate) {
        $data['success'] = false; 
        $data['message'] = message('warning', '', trans('DATE_SHOULD_BE_MAX_CURRENT'), '');
        echo json_encode($data);
        return false;
    }

    $hasDuplicateTreaters = (count($data['treater_extra']) != count(array_unique($data['treater_extra'])));
    $hasIntersection = false;
    if ($hasDuplicateTreaters) {
        $data['duplicated'] = array();
        /* Identifico e guardo os treaters (operadores) duplicados */
        foreach(array_count_values($data['treater_extra']) as $val => $c) {
            if($c > 1) $data['duplicated'][] = $val;
        }

        /* Identificando os índices relacionados ao mesmo treater (operador) */
        foreach ($data['duplicated'] as $treaterID) {
            $data[$treaterID] = array_keys($data['treater_extra'], $treaterID);
        }

        /* A partir da identificação de mais de um período para o mesmo operador, criar um array com todos os periodos de cada operador */
        foreach ($data['duplicated'] as $treaterID) {
            foreach ($data[$treaterID] as $idx) {
                    /* Gravar um array com todos os períodos de cada operador */
                    $data['duplicated_periods'][$treaterID][] = [$data['treating_start_date'][$idx], $data['treating_stop_date'][$idx]];
            }
        }
        
        /* Comparar todos os períodos de um mesmo operador para identificar se há alguma intersecção entre eles */
        foreach ($data['duplicated_periods'] as $treaterID => $periods) {
            // $periods é o array de períodos do operador
            $hasIntersection = hasIntersectionTime($periods);

            if ($hasIntersection) {
                break;
            }
        }
    }

    
    if ($hasIntersection) {
        $data['success'] = false; 
        $data['message'] = message('warning', '', trans('MSG_INTERSECTION_PERIOD'), '');
        echo json_encode($data);
        return false;
    }

    if ($arrayBeforePost['need_authorization'] && $arrayBeforePost['authorization_status'] != 2 && $arrayBeforePost['authorization_status'] != 3) {
        $data['success'] = false; 
        $data['message'] = message('warning', '', trans('MSG_CANT_BE_COMPLETED_AS_AUTHORIZATION_PENDING'), '');
        echo json_encode($data);
        return false;
    }


}


/* Tratar e validar os campos personalizados - todos os actions */
$dataCustom = [];
$fields_ids = [];
$fields_only_edition_ids = [];
/* No caso de abertura, restringe aos campos extras existentes no perfil de tela */
if ((is_array($screen) && $screen['conf_scr_custom_ids']) || $data['action'] != 'open') { 
    
    $fields_ids = (is_array($screen) && $screen['conf_scr_custom_ids'] ? explode(',', (string)$screen['conf_scr_custom_ids']) : []);
    $fields_only_edition_ids = (is_array($screen) && $screen['cfields_only_edition'] ? explode(',', (string)$screen['cfields_only_edition']) : []);
    
    $sql = "SELECT * FROM custom_fields 
            WHERE 
                field_table_to = 'ocorrencias' AND 
                field_active = 1 
            ORDER BY 
                field_order, field_name";
    try {
        $res = $conn->prepare($sql);
        $res->execute();
        if ($res->rowCount()) {
            foreach ($res->fetchAll() as $cfield) {
                
                if ($data['action'] != 'open' || in_array($cfield['id'], $fields_ids) ) {

                    /* Seleção multipla vazia */
                    if (($cfield['field_type'] == 'select_multi') && !isset($post[$cfield['field_name']])) {
                        $post[$cfield['field_name']] = '';
                    }

                    
                    $dataCustom[] = $cfield; /* Guardado para a área de inserção/atualização */
                    
                    /* Para possibilitar o Controle de acordo com a opção global conf_cfield_only_opened */
                    $field_value = [];
                    $field_value['field_id'] = "";
                    if ($data['action'] != 'open') {
                        $field_value = getTicketCustomFields($conn, $data['numero'], $cfield['id']);
                    }
                    
                    /* Controle de acordo com a opção global conf_cfield_only_opened */
                    if ($data['action'] == 'open' || !$config['conf_cfield_only_opened'] || !empty($field_value['field_id'])) {

                        // if (empty($post[$cfield['field_name']]) && $cfield['field_required']) {
                        if (empty($post[$cfield['field_name']]) && $cfield['field_required'] && !in_array($cfield['id'], $fields_only_edition_ids)) {
                            $data['success'] = false;
                            $data['field_id'] = $cfield['field_name'];
                            $data['message'] = message('warning', '', trans('MSG_EMPTY_DATA'), '');
                            echo json_encode($data);
                            return false;
                        }

                        if ($cfield['field_type'] == 'number') {
                            if (isset($post[$cfield['field_name']]) && $post[$cfield['field_name']] != "" && !filter_var($post[$cfield['field_name']], FILTER_VALIDATE_INT)) {
                                $data['success'] = false; 
                                $data['field_id'] = $cfield['field_name'];
                            }
                        } elseif ($cfield['field_type'] == 'date') {
                            if (isset($post[$cfield['field_name']]) && $post[$cfield['field_name']] != "" && !isValidDate($post[$cfield['field_name']], 'd/m/Y')) {
                                $data['success'] = false; 
                                $data['field_id'] = $cfield['field_name'];
                            }
                        } elseif ($cfield['field_type'] == 'datetime') {
                            if (isset($post[$cfield['field_name']]) && $post[$cfield['field_name']] != "" && !isValidDate($post[$cfield['field_name']], 'd/m/Y H:i')) {
                                $data['success'] = false; 
                                $data['field_id'] = $cfield['field_name'];
                            }
                        } elseif ($cfield['field_type'] == 'time') {
                            if (isset($post[$cfield['field_name']]) && $post[$cfield['field_name']] != "" && !isValidDate($post[$cfield['field_name']], 'H:i')) {
                                $data['success'] = false; 
                                $data['field_id'] = $cfield['field_name'];
                            }
                        } elseif ($cfield['field_type'] == 'checkbox') {
                            // if ($post[$cfield['field_name']] != "") {
                            //     $data['success'] = false; 
                            //     $data['field_id'] = $cfield['field_name'];
                            // }
                        // } elseif ($post[$cfield['field_name']] != "" && $cfield['field_type'] == 'text' && !empty($cfield['field_mask'] && $cfield['field_mask_regex'])) {
                        } elseif (array_key_exists($cfield['field_name'], $post) && $post[$cfield['field_name']] != "" && $cfield['field_type'] == 'text' && !empty($cfield['field_mask'] && $cfield['field_mask_regex'])) {
                            
                            /* Validar a expressão regular */
                            if (!preg_match('/' . $cfield['field_mask'] . '/i', $post[$cfield['field_name']])) {
                                $data['success'] = false; 
                                $data['field_id'] = $cfield['field_name'];
                            }
                        }
                        
                        if (!$data['success']) {
                            $data['message'] = message('warning', 'Ooops!', trans('BAD_FIELD_FORMAT'),'');
                            echo json_encode($data);
                            return false;
                        }
                    }
                }
            }
        }
    }
    catch (\Exception $e) {
        logDatabaseError($e, __METHOD__);
    }
}

$filesClean = [];

if ($totalFiles > $config['conf_qtd_max_anexos']) {

    $data['success'] = false; 
    $data['message'] = message('warning', 'Ooops!', 'Too many files','');
    echo json_encode($data);
    return false;
}

$uploadMessage = "";
$emptyFiles = 0;
/* Testa os arquivos enviados para montar os índices do filesClean*/
if ($totalFiles) {

    /* Removendo o indice 'files' que pode existir em alguns casos enviado pelo Summernote */
    unset($_FILES['files']);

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
    
                    // $data['success'] = false; 
                    // $data['field_id'] = "idInputFile";
                    // $data['message'] = message('warning', 'Ooops!', $uploadMessage, '');
                    // echo json_encode($data);
                    // return false;                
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
        return false;                
    }
}


/* Processamento - Abertura */
if ($data['action'] == "open") {

    /* Verificação de CSRF */
    if (!csrf_verify($post)) {
        $data['success'] = false; 
        $data['message'] = message('warning', 'Ooops!', trans('FORM_ALREADY_SENT'),'');
        echo json_encode($data);
        return false;
    }

    $data['sistema'] = ($data['sistema'] == '-1' ? $data['area_destino'] : $data['sistema']);
    
	$sql = "INSERT INTO ocorrencias 
        (
            client,
            problema, descricao, instituicao, equipamento, 
            sistema, contato, contato_email, telefone, local, 
            operador, data_abertura, data_fechamento, status, data_atendimento, 
            aberto_por, registration_operator,
            oco_scheduled, oco_scheduled_to, 
            oco_real_open_date, date_first_queued, oco_prior, oco_channel, 
            profile_id, is_purified
        )
		VALUES 
        (
            :client, :problema, :descricao, :instituicao, :equipamento,
            :sistema, :contato, :contato_email, :telefone, :local,
            :operador, :now, null, :status, null,
            :aberto_por, :registration_operator,
            :oco_scheduled, :oco_scheduled_to,
            :now_2, null, :oco_prior, :oco_channel,
            :profile_id, 1
        )";
		
    try {
        $res = $conn->prepare($sql);

        $res->bindParam(':client', $data['client'], \PDO::PARAM_INT);
        $res->bindParam(':problema', $data['radio_prob'], \PDO::PARAM_INT);
        $res->bindParam(':descricao', $data['descricao'], \PDO::PARAM_STR);
        $res->bindParam(':instituicao', $data['unidade'], \PDO::PARAM_INT);
        $res->bindParam(':equipamento', $data['etiqueta'], \PDO::PARAM_STR);
        $res->bindParam(':sistema', $data['sistema'], \PDO::PARAM_INT);
        $res->bindParam(':contato', $data['contato'], \PDO::PARAM_STR);
        $res->bindParam(':contato_email', $data['contato_email'], \PDO::PARAM_STR);
        $res->bindParam(':telefone', $data['telefone'], \PDO::PARAM_STR);
        $res->bindParam(':local', $data['department'], \PDO::PARAM_INT);
        $res->bindParam(':operador', $data['operator'], \PDO::PARAM_INT);
        $res->bindParam(':status', $data['status'], \PDO::PARAM_INT);
        $res->bindParam(':aberto_por', $data['aberto_por'], \PDO::PARAM_INT);
        $res->bindParam(':registration_operator', $data['registration_operator'], \PDO::PARAM_INT);
        $res->bindParam(':oco_scheduled', $data['is_scheduled'], \PDO::PARAM_STR);
        $res->bindParam(':oco_scheduled_to', $data['schedule_to'], \PDO::PARAM_STR);
        $res->bindParam(':oco_prior', $data['prioridade'], \PDO::PARAM_INT);
        $res->bindParam(':oco_channel', $data['channel'], \PDO::PARAM_INT);
        $res->bindParam(':profile_id', $data['profile_id'], \PDO::PARAM_INT);
        $res->bindParam(':now', $now, \PDO::PARAM_STR);
        $res->bindParam(':now_2', $now, \PDO::PARAM_STR);

        
        $res->execute();

        $data['numero'] = $conn->lastInsertId();
        $data['global_uri'] = random64();

        /* Gravação da data na tabela tickets_stages */
        $timeStage = insert_ticket_stage($conn, $data['numero'], 'start', $data['status'], $data['operator'], $now);



        /* Assentamento - caso o chamado esteja sendo aberto em nome de outro usuário */
        if ($data['registration_operator'] != $data['aberto_por']) {

            /* Adiciona o assentamento */
            $sqlEntry = "INSERT INTO assentamentos 
            (
                ocorrencia, assentamento, created_at, responsavel, asset_privated, tipo_assentamento
            )
            VALUES 
            (
                :numero,
                :entry,
                :created_at,
                :logged,
                0,
                32
            )";
    
            try {
                $res = $conn->prepare($sqlEntry);
                $res->bindParam(':numero', $data['numero'], \PDO::PARAM_INT);
                $res->bindParam(':entry', $data['descricao'], \PDO::PARAM_STR);
                $res->bindParam(':created_at', $now, \PDO::PARAM_STR);
                $res->bindParam(':logged', $data['logado'], \PDO::PARAM_INT);
                $res->execute();
    
                $notice_id = $conn->lastInsertId();
                setUserTicketNotice($conn, 'assentamentos', $notice_id);
    
            } catch (\Exception $e) {
                logDatabaseError($e, __METHOD__);
            }
        }







        /* Inserção dos campos personalizados */
        if (count($dataCustom)) {
            foreach ($dataCustom as $cfield) {
                
                if ($cfield['field_type'] == 'checkbox' && !isset($post[$cfield['field_name']])) {
                    $data[$cfield['field_name']] = '';
                } elseif (!array_key_exists($cfield['field_name'], $post)){
                    /* Campos que estarão vazios no formulário de entrada - só estarão disponíveis na edição */
                    $data[$cfield['field_name']] = '';
                } else {
                    $data[$cfield['field_name']] = (is_array($post[$cfield['field_name']]) ? noHtml(implode(',', $post[$cfield['field_name']])) :  noHtml($post[$cfield['field_name']]) );
                }
                
                $isFieldKey = ($cfield['field_type'] == 'select' || $cfield['field_type'] == 'select_multi' ? 1 : null) ;

                /* Tratar data */
                if ($cfield['field_type'] == 'date' && !empty($data[$cfield['field_name']])) {
                    $data[$cfield['field_name']] = dateDB($data[$cfield['field_name']]);
                } elseif ($cfield['field_type'] == 'datetime' && !empty($data[$cfield['field_name']])) {
                    $data[$cfield['field_name']] = dateDB($data[$cfield['field_name']]);
                }
                
                $sqlIns = "INSERT INTO 
                            tickets_x_cfields (ticket, cfield_id, cfield_value, cfield_is_key) 
                            VALUES 
                            (
                                :ticket,
                                :cfield_id,
                                :cfield_value,
                                :cfield_is_key
                            )
                            ";
                try {
                    $resIns = $conn->prepare($sqlIns);
                    $resIns->bindParam(':ticket', $data['numero'], \PDO::PARAM_INT);
                    $resIns->bindParam(':cfield_id', $cfield['id'], \PDO::PARAM_INT);
                    $resIns->bindParam(':cfield_value', $data[$cfield['field_name']], \PDO::PARAM_STR);
                    $resIns->bindParam(':cfield_is_key', $isFieldKey, \PDO::PARAM_INT);
                    $resIns->execute();
                }
                catch (\Exception $e) {
                    logDatabaseError($e, __METHOD__);
                }
            }
        }





        
        /* Grava a uri global */
        $qryGlobalUri = "INSERT INTO global_tickets (gt_ticket, gt_id) values (:numero, :global_uri)";
        $resGlobalUri = $conn->prepare($qryGlobalUri);
        $resGlobalUri->bindParam(':numero', $data['numero'], \PDO::PARAM_INT);
        $resGlobalUri->bindParam(':global_uri', $data['global_uri'], \PDO::PARAM_STR);
        $resGlobalUri->execute();

        /* Primeiro registro do log de modificações da ocorrência */
        // $firstLog = firstLog($conn, $data['numero'], 0); 
        $ticketData = getTicketData($conn, $data['numero']);
        $mappedTicketData = mapTicketDataToLogPost($ticketData);
        $firstLog = recordLog($conn, $data['numero'], [], $mappedTicketData, 0, $ticketData['aberto_por'], true, $now);

        /* Se for um subchamado */
        if (!empty($data['father'])) {
            
            $projetID = getTicketProjectId($conn, $data['father']);
            if (!$projetID) {
                $arrayNameSufix = explode(" ", $fatherData['data_abertura']);
                    $nameSufix = $arrayNameSufix[0];

                    $newProjectData =  [
                        'name' => trans('PROJECT') .": ". $data['father'] . "-" . $nameSufix,
                        'description' => trans('PROJECT') .": ". $data['father'] . "-" . $nameSufix
                    ];

                    $projetID = createOrUpdateProject($conn, null, $newProjectData);
            }
            
            $sqlDep = "INSERT INTO 
                        ocodeps 
                        (
                            dep_pai, 
                            dep_filho, 
                            proj_id
                        ) 
                        values 
                        (
                            :dep_pai, 
                            :dep_filho, 
                            :proj_id
                        )
                        ";
            try {
                $resDep = $conn->prepare($sqlDep);
                $resDep->bindParam(':dep_pai', $data['father'], \PDO::PARAM_INT);
                $resDep->bindParam(':dep_filho', $data['numero'], \PDO::PARAM_INT);
                $resDep->bindParam(':proj_id', $projetID, \PDO::PARAM_INT);
                $resDep->execute();

                $entryMessage = trans('ENTRY_SUBTICKET_OPENED') . " " . $data['numero'];

                /* Gravar assentamento no chamado pai */
                $sqlSubTicket = "INSERT INTO assentamentos 
                (
                    ocorrencia, assentamento, created_at, responsavel, asset_privated, tipo_assentamento
                )
                VALUES 
                (
                    :father,
                    :entry,
                    :created_at,
                    :logged,
                    0,
                    10
                )";

                try {
                    $resSubTicket = $conn->prepare($sqlSubTicket);
                    $resSubTicket->bindParam(':father', $data['father'], \PDO::PARAM_INT);
                    $resSubTicket->bindParam(':entry', $entryMessage, \PDO::PARAM_STR);
                    $resSubTicket->bindParam(':created_at', $now, \PDO::PARAM_STR);
                    $resSubTicket->bindParam(':logged', $data['logado'], \PDO::PARAM_INT);
                    $resSubTicket->execute();
                    $notice_id = $conn->lastInsertId();
                    if ($_SESSION['s_uid'] != $data['aberto_por']) {
                        setUserTicketNotice($conn, 'assentamentos', $notice_id);
                    }
                } catch (\Exception $e) {
                    logDatabaseError($e, __METHOD__);
                }
            }
            catch (\Exception $e) {
                logDatabaseError($e, __METHOD__);
            }
        }

        $data['success'] = true; 


        if (!empty($uploadMessage)) {
            $data['message'] = $data['message'] . "<br />" . $uploadMessage;
        }
        
        
    } catch (\Exception $e) {
        logDatabaseError($e, __METHOD__);
        $data['success'] = false; 
        $data['message'] = trans('MSG_ERR_SAVE_RECORD');
        $_SESSION['flash'] = message('danger', '', $data['message'], '');
        echo json_encode($data);
        return false;
    }

} elseif ($data['action'] == 'edit') {

    if (!csrf_verify($post)) {
        $data['success'] = false; 
        $data['message'] = message('warning', 'Ooops!', trans('FORM_ALREADY_SENT'),'');
    
        echo json_encode($data);
        return false;
    }

    /* Insere o primeiro registro de log caso não exista - chamados anteriores a versao 3.0 */
    $firstLog = recordLog($conn, $data['numero'], [], $mappedTicketData, 1, $ticketData['aberto_por'], true, $now);

    $terms = "";
    $newStatus = false;
    if ($data['status'] != $data['old_status'] && $data['old_status'] != 4) {
        /* Status alterado - relevante em função do registro de mudança na tabela tickets_stages e para tirar de agendamento*/
        $newStatus = true;
        $terms .= " oco_scheduled = 0, ";
    }
    
    if (!empty($data['first_response'])) {
        $terms .= " data_atendimento = :now, ";
    }

    $sql = "UPDATE ocorrencias SET 
    
                client = :client, 
                operador = :operator, 
                problema = :problema,
                instituicao = :unidade, 
                equipamento = :etiqueta, 
                sistema = :sistema, 
                local = :department, 
                status = :status, 
                {$terms} 
                contato = :contato, 
                contato_email = :contato_email, 
                telefone = :telefone, 
                oco_prior = :prioridade,  
                oco_channel = :channel, 
                oco_tag = :input_tags

            WHERE 
                numero = :numero ";
            
    try {
        $res = $conn->prepare($sql);
        $res->bindParam(':client', $data['client'], \PDO::PARAM_INT);
        $res->bindParam(':operator', $data['operator'], \PDO::PARAM_INT);
        $res->bindParam(':problema', $data['radio_prob'], \PDO::PARAM_STR);
        $res->bindParam(':unidade', $data['unidade'], \PDO::PARAM_INT);
        $res->bindParam(':etiqueta', $data['etiqueta'], \PDO::PARAM_STR);
        $res->bindParam(':sistema', $data['sistema'], \PDO::PARAM_STR);
        $res->bindParam(':department', $data['department'], \PDO::PARAM_STR);
        $res->bindParam(':status', $data['status'], \PDO::PARAM_INT);
        $res->bindParam(':contato', $data['contato'], \PDO::PARAM_STR);
        $res->bindParam(':contato_email', $data['contato_email'], \PDO::PARAM_STR);
        $res->bindParam(':prioridade', $data['prioridade'], \PDO::PARAM_STR);
        $res->bindParam(':channel', $data['channel'], \PDO::PARAM_STR);
        $res->bindParam(':input_tags', $data['input_tags'], \PDO::PARAM_STR);
        $res->bindParam(':telefone', $data['telefone'], \PDO::PARAM_STR);
        $res->bindParam(':numero', $data['numero'], \PDO::PARAM_INT);

        if (!empty($data['first_response'])) {
            $res->bindParam(':now', $now, \PDO::PARAM_STR);
        }

        $res->execute();

        $data['success'] = true; 
        $data['message'] = trans('MSG_SUCCESS_EDIT');



        /* Atualização ou inserção dos campos personalizados */
        if (count($dataCustom)) {
            foreach ($dataCustom as $cfield) {
                
                
                /* Para possibilitar o Controle de acordo com a opção global conf_cfield_only_opened */
                $field_value = [];
                $field_value = getTicketCustomFields($conn, $data['numero'], $cfield['id']);
                

                /* Controle de acordo com a opção global conf_cfield_only_opened */
                if (!$config['conf_cfield_only_opened'] || !empty($field_value['field_id'])) {


                    if ($cfield['field_type'] == 'checkbox' && !isset($post[$cfield['field_name']])) {
                        $data[$cfield['field_name']] = '';
                    } else {
                        $data[$cfield['field_name']] = (is_array($post[$cfield['field_name']]) ? noHtml(implode(',', $post[$cfield['field_name']])) :  noHtml($post[$cfield['field_name']]) );
                    }

                    $isFieldKey = ($cfield['field_type'] == 'select' || $cfield['field_type'] == 'select_multi' ? 1 : null) ;

                    /* Tratar data */
                    if ($cfield['field_type'] == 'date' && !empty($data[$cfield['field_name']])) {
                        $data[$cfield['field_name']] = dateDB($data[$cfield['field_name']]);
                    } elseif ($cfield['field_type'] == 'datetime' && !empty($data[$cfield['field_name']])) {
                        $data[$cfield['field_name']] = dateDB($data[$cfield['field_name']]);
                    }
                    

                    /* Preciso identificar se o campo já existe para o chamado - caso contrário, é inserção */
                    $sql = "SELECT id FROM tickets_x_cfields 
                            WHERE ticket = :numero AND cfield_id = :cfield_id";
                    try {
                        $res = $conn->prepare($sql);
                        $res->bindParam(':numero', $data['numero'], \PDO::PARAM_INT);
                        $res->bindParam(':cfield_id', $cfield['id'], \PDO::PARAM_INT);
                        $res->execute();

                        if (!$res->rowCount() && !$config['conf_cfield_only_opened']) {
                            
                            /* Nesse caso preciso inserir */
                            $sqlIns = "INSERT INTO 
                                tickets_x_cfields (ticket, cfield_id, cfield_value, cfield_is_key) 
                                VALUES 
                                (
                                    :ticket,
                                    :cfield_id,
                                    :cfield_value,
                                    :cfield_is_key
                                )
                                ";
                            try {
                                $resIns = $conn->prepare($sqlIns);
                                $resIns->bindParam(':ticket', $data['numero'], \PDO::PARAM_INT);
                                $resIns->bindParam(':cfield_id', $cfield['id'], \PDO::PARAM_INT);
                                $resIns->bindParam(':cfield_value', $data[$cfield['field_name']], \PDO::PARAM_STR);
                                $resIns->bindParam(':cfield_is_key', $isFieldKey, \PDO::PARAM_INT);
                                $resIns->execute();
                            }
                            catch (\Exception $e) {
                                logDatabaseError($e, __METHOD__);
                            }

                        } else {
                            
                            /* Nesse caso preciso Atualizar */
                            $sqlUpd = "UPDATE
                                            tickets_x_cfields 
                                        SET
                                            cfield_value = :cfield_value
                                        WHERE
                                            ticket = :ticket AND 
                                            cfield_id = :cfield_id
                                        ";
                            try {
                                $resIns = $conn->prepare($sqlUpd);
                                $resIns->bindParam(':ticket', $data['numero'], \PDO::PARAM_INT);
                                $resIns->bindParam(':cfield_id', $cfield['id'], \PDO::PARAM_INT);
                                $resIns->bindParam(':cfield_value', $data[$cfield['field_name']], \PDO::PARAM_STR);
                                $resIns->execute();
                            } catch (\Exception $e) {
                                logDatabaseError($e, __METHOD__);
                            }
                        }
                    }
                    catch (\Exception $e) {
                        logDatabaseError($e, __METHOD__);
                    }
                }
            }
        }



        
        /* Array para a função recordLog */
        $afterPost = [];
        $afterPost['prioridade'] = $data['prioridade'];
        $afterPost['area'] = $data['sistema'];
        $afterPost['problema'] = $data['radio_prob'];
        $afterPost['unidade'] = $data['unidade'];
        $afterPost['etiqueta'] = $data['etiqueta'];
        $afterPost['contato'] = $data['contato'];
        $afterPost['contato_email'] = $data['contato_email'];
        $afterPost['telefone'] = $data['telefone'];
        $afterPost['departamento'] = $data['department'];
        $afterPost['operador'] = $data['operator'];
        $afterPost['status'] = $data['status'];
        $afterPost['cliente'] = $data['client'];
        
        $operationType = 1;
        

        /* Identificando o valor do custo do chamado após as gravações sobre a alteração das informações */
        if (!empty($tickets_cost_field)) {
            $cost_field_info = getTicketCustomFields($conn, $data['numero'], $tickets_cost_field);
            $ticket_cost_after_action = priceDB($cost_field_info['field_value']);
        }

        $changeAuthorizationStatus = false;
        if ($arrayBeforePost['authorization_status']) {
            /* Caso o tipo de solicitação ou o custo do chamado tenha sido alterado, o status de autorização é resetado */
            if ($ticket_cost_before_action != $ticket_cost_after_action || $arrayBeforePost['prob_cod'] != $afterPost['problema']) {
                $changeAuthorizationStatus = true;

                $afterPost['status'] = $status_cost_updated;
                $afterPost['authorization_status'] = '0';
                $operationType = 12;
                $sql = "UPDATE
                            ocorrencias
                        SET
                            status = :status_cost_updated,
                            authorization_status = null
                        WHERE
                            numero = :numero
                ";
                $res = $conn->prepare($sql);
                $res->bindParam(':numero', $data['numero'], \PDO::PARAM_INT);
                $res->bindParam(':status_cost_updated', $status_cost_updated, \PDO::PARAM_INT);
                $res->execute();
            }
        }
        


        if ($newStatus || $changeAuthorizationStatus) {
            /* Gravação da data na tabela tickets_stages */
            $stopTimeStage = insert_ticket_stage($conn, $data['numero'], 'stop', $afterPost['status'], $data['operator'], $now);
            $startTimeStage = insert_ticket_stage($conn, $data['numero'], 'start', $afterPost['status'], $data['operator'], $now);
        }


        /* Função que grava o registro de alterações do chamado */
        $recordLog = recordLog($conn, $data['numero'], $arrayBeforePost, $afterPost, $operationType, null, false, $now);

        /* Se alguma tag for nova, gravar na tabela de referência: input_tags */
        if (!empty($data['input_tags'])) {
            $arrayTags = explode(',', (string)$data['input_tags']);
            saveNewTags($conn, $arrayTags);
        }

        
    } catch (\Exception $e) {
        logDatabaseError($e, __METHOD__);
        $data['success'] = false; 
        $data['message'] = trans('MSG_ERR_DATA_UPDATE');
        $_SESSION['flash'] = message('danger', 'Ooops!', $data['message'], '');
        echo json_encode($data);
        return false;
    }

} elseif ($data['action'] == 'close') {

    if (!csrf_verify($post)) {
        $data['success'] = false; 
        $data['message'] = message('warning', 'Ooops!', trans('FORM_ALREADY_SENT'),'');
    
        echo json_encode($data);
        return false;
    }

    /* Insere o primeiro registro de log caso não exista - chamados anteriores a versao 3.0 */
    // $firstLog = firstLog($conn, $data['numero']);
    $firstLog = recordLog($conn, $data['numero'], [], $mappedTicketData, 1, $ticketData['aberto_por'], true, $now);

    $terms = "";
    if (empty($data['data_atendimento'])) {
        $terms .= " data_atendimento = :now, ";
    }

    $sql = "UPDATE ocorrencias SET 
    
                client = :client, 
                operador = :operator, 
                problema = :problema, 
                instituicao = :unidade, 
                equipamento = :etiqueta, 
                sistema = :sistema, 
                `local` = :department, 
                data_fechamento = :data_fechamento, 
                `status` = :status, 
                oco_scheduled = 0, 
                {$terms} 
                contato = :contato, 
                contato_email = :contato_email, 
                oco_channel = :channel, 
                telefone = :telefone, 
                oco_prior = :prioridade, 
                oco_script_sol = :script_solution, 
                oco_tag = :input_tags

            WHERE 
                numero = :numero";

    try {
        $res = $conn->prepare($sql);
        $res->bindParam(':client', $data['client'], \PDO::PARAM_INT);
        $res->bindParam(':operator', $data['operator'], \PDO::PARAM_INT);
        $res->bindParam(':problema', $data['radio_prob'], \PDO::PARAM_STR);
        $res->bindParam(':unidade', $data['unidade'], \PDO::PARAM_INT);
        $res->bindParam(':etiqueta', $data['etiqueta'], \PDO::PARAM_STR);
        $res->bindParam(':sistema', $data['sistema'], \PDO::PARAM_STR);
        $res->bindParam(':department', $data['department'], \PDO::PARAM_STR);
        $res->bindParam(':data_fechamento', $now, \PDO::PARAM_STR);
        $res->bindParam(':status', $data['status'], \PDO::PARAM_INT);
        $res->bindParam(':contato', $data['contato'], \PDO::PARAM_STR);
        $res->bindParam(':contato_email', $data['contato_email'], \PDO::PARAM_STR);
        $res->bindParam(':channel', $data['channel'], \PDO::PARAM_STR);
        $res->bindParam(':telefone', $data['telefone'], \PDO::PARAM_STR);
        $res->bindParam(':prioridade', $data['prioridade'], \PDO::PARAM_INT);
        $res->bindParam(':script_solution', $data['script_solution'], \PDO::PARAM_INT);
        $res->bindParam(':input_tags', $data['input_tags'], \PDO::PARAM_STR);
        $res->bindParam(':numero', $data['numero'], \PDO::PARAM_INT);
        if (empty($data['data_atendimento'])) {
            $res->bindParam(':now', $now, \PDO::PARAM_STR);
        }
        $res->execute();

        /* Gravação da data na tabela tickets_stages */
        /* A primeira entrada serve apenas para gravar a conclusão do status anterior ao encerramento */
        $stopTimeStage = insert_ticket_stage($conn, $data['numero'], 'stop', $data['status'], $data['operator'], $now);
        /* As duas próximas entradas servem para lançar o status de encerramento - o tempo nao será contabilizado */
        $stopTimeStage = insert_ticket_stage($conn, $data['numero'], 'start', $data['status'], $data['operator'], $now);
        $stopTimeStage = insert_ticket_stage($conn, $data['numero'], 'stop', $data['status'], $data['operator'], $now);

        $data['success'] = true; 
        $data['message'] = trans('MSG_OCCO_FINISH_SUCCESS');

        $sql = "DELETE FROM tickets_treaters_stages WHERE ticket = :numero";
        $res = $conn->prepare($sql);
        $res->bindParam(':numero', $data['numero'], \PDO::PARAM_INT);
        $res->execute();

        $insertManualStages = false;
        if (count($data['treater_extra']) > 0 ) {
            $insertManualStages = insertTreaterManualStageInTicket($conn, $data['numero'], $data['treater_extra'] , $data['treating_start_date'], $data['treating_stop_date'], $_SESSION['s_uid']);
        
            if (!$insertManualStages) {
                $exception .= $insertManualStages . "<hr/>";
            } else {
                $ticketNumberSeparator = "%tkt%{$data['numero']}";
                foreach (array_unique($data['treater_extra']) as $treater) {
                    if ($treater != $_SESSION['s_uid']) {
                        setUserNotification($conn, $treater, 1, trans('YOU_WERE_ADDED_AS_TREATER') . ': ' . $ticketNumberSeparator, $_SESSION['s_uid']);
                    }
                }
            }
        }


        /**
         * Inserção de registro no tickets_rated, caso não exista
         * Se o operador responsável for também o solicitante não é inserido o registro
         */
        if ($needToBeRated) {
            $sql = "SELECT ticket FROM tickets_rated WHERE ticket = :numero";
            $res = $conn->prepare($sql);
            $res->bindParam(':numero', $data['numero'], \PDO::PARAM_INT);
            $res->execute();

            if (!$res->rowCount()) {
                $sql = "INSERT INTO tickets_rated
                (
                    ticket, rate, rate_date, automatic_rate, rejected_count
                )
                VALUES
                (
                    :numero, NULL, NULL, 0, 0
                )
                ";
                try {
                    $res = $conn->prepare($sql);
                    $res->bindParam(':numero', $data['numero'], \PDO::PARAM_INT);
                    
                    $res->execute();
                }
                catch (\Exception $e) {
                    logDatabaseError($e, __METHOD__);
                }
            }
        }


         /* Atualização ou inserção dos campos personalizados */
         if (count($dataCustom)) {
            foreach ($dataCustom as $cfield) {
                
                
                /* Para possibilitar o Controle de acordo com a opção global conf_cfield_only_opened */
                $field_value = [];
                $field_value = getTicketCustomFields($conn, $data['numero'], $cfield['id']);
                

                /* Controle de acordo com a opção global conf_cfield_only_opened */
                if (!$config['conf_cfield_only_opened'] || !empty($field_value['field_id'])) {

                    if ($cfield['field_type'] == 'checkbox' && !isset($post[$cfield['field_name']])) {
                        $data[$cfield['field_name']] = '';
                    } else {
                        $data[$cfield['field_name']] = (is_array($post[$cfield['field_name']]) ? noHtml(implode(',', $post[$cfield['field_name']])) :  noHtml($post[$cfield['field_name']]) );
                    }
                    
                    $isFieldKey = ($cfield['field_type'] == 'select' || $cfield['field_type'] == 'select_multi' ? 1 : null) ;

                    /* Tratar data */
                    if ($cfield['field_type'] == 'date' && !empty($data[$cfield['field_name']])) {
                        $data[$cfield['field_name']] = dateDB($data[$cfield['field_name']]);
                    } elseif ($cfield['field_type'] == 'datetime' && !empty($data[$cfield['field_name']])) {
                        $data[$cfield['field_name']] = dateDB($data[$cfield['field_name']]);
                    }
                    

                    /* Preciso identificar se o campo já existe para o chamado - caso contrário, é inserção */
                    $sql = "SELECT id FROM tickets_x_cfields 
                            WHERE ticket = :ticket AND cfield_id = :cfield_id";
                    try {
                        $res = $conn->prepare($sql);
                        $res->bindParam(':ticket', $data['numero'], \PDO::PARAM_INT);
                        $res->bindParam(':cfield_id', $cfield['id'], \PDO::PARAM_INT);
                        $res->execute();
                        if (!$res->rowCount() && !$config['conf_cfield_only_opened']) {
                            
                            /* Nesse caso preciso inserir */
                            $sqlIns = "INSERT INTO 
                                tickets_x_cfields (ticket, cfield_id, cfield_value, cfield_is_key) 
                                VALUES 
                                (
                                    :ticket, :cfield_id, :cfield_value, :cfield_is_key
                                )
                                ";
                            try {
                                $resIns = $conn->prepare($sqlIns);
                                $resIns->bindValue(':ticket', $data['numero']);
                                $resIns->bindValue(':cfield_id', $cfield['id']);
                                $resIns->bindValue(':cfield_value', $data[$cfield['field_name']]);
                                $resIns->bindValue(':cfield_is_key', $isFieldKey);
                                $resIns->execute();
                            }
                            catch (\Exception $e) {
                                logDatabaseError($e, __METHOD__);
                            }

                        } else {
                            
                            /* Nesse caso preciso Atualizar */
                            $sqlUpd = "UPDATE
                                            tickets_x_cfields 
                                        SET
                                            cfield_value = :cfield_value
                                        WHERE
                                            ticket = :ticket AND 
                                            cfield_id = :cfield_id
                                        ";
                            try {
                                $resIns = $conn->prepare($sqlUpd);
                                $resIns->bindValue(':cfield_value', $data[$cfield['field_name']], \PDO::PARAM_STR);
                                $resIns->bindValue(':ticket', $data['numero'], \PDO::PARAM_INT);
                                $resIns->bindValue(':cfield_id', $cfield['id']);
                                $resIns->execute();
                            } catch (\Exception $e) {
                                logDatabaseError($e, __METHOD__);
                            }
                        }
                    }
                    catch (\Exception $e) {
                        logDatabaseError($e, __METHOD__);
                    }
                }
            }
        }



        
        /* Array para a função recordLog */
        $afterPost = [];
        $afterPost['prioridade'] = $data['prioridade'];
        $afterPost['area'] = $data['sistema'];
        $afterPost['problema'] = $data['radio_prob'];
        $afterPost['unidade'] = $data['unidade'];
        $afterPost['etiqueta'] = $data['etiqueta'];
        $afterPost['contato'] = $data['contato'];
        $afterPost['contato_email'] = $data['contato_email'];
        $afterPost['telefone'] = $data['telefone'];
        $afterPost['departamento'] = $data['department'];
        $afterPost['operador'] = $data['operator'];
        $afterPost['status'] = $data['status'];
        $afterPost['cliente'] = $data['client'];

        
        /* Função que grava o registro de alterações do chamado */
        $recordLog = recordLog($conn, $data['numero'], $arrayBeforePost, $afterPost, $data['operation_type'], null, false, $now);

        /* Se alguma tag for nova, gravar na tabela de referência: input_tags */
        if (!empty($data['input_tags'])) {
            $arrayTags = explode(',', (string)$data['input_tags']);
            saveNewTags($conn, $arrayTags);
        }
        
    } catch (\Exception $e) {
        logDatabaseError($e, __METHOD__);
        $data['success'] = false; 
        $data['message'] = trans('MSG_ERR_DATA_UPDATE');
        $_SESSION['flash'] = message('danger', '', $data['message'], '');
        echo json_encode($data);
        return false;
    }
}


if (!empty($data['entry']) || $data['action'] == "close") {

    /* Trata a visibilidade dos assentamentos */
    $queryCleanAssets = "UPDATE assentamentos SET asset_privated = 0 WHERE ocorrencia = :numero";
    try {
        $res = $conn->prepare($queryCleanAssets);
        $res->bindParam(':numero', $data['numero'], \PDO::PARAM_INT);
        $res->execute();

    } catch (\Exception $e) {
        logDatabaseError($e, __METHOD__);
    }
    for ($i = 1; $i <= $post['total_asset']; $i++) {
        if (isset($post['asset' . $i])) {
            $queryUpdateAsset = "UPDATE assentamentos SET asset_privated = 1 WHERE numero = :asset" . $i ;

            try {
                $res = $conn->prepare($queryUpdateAsset);
                $res->bindParam(':asset' . $i, $post['asset' . $i], \PDO::PARAM_INT);
                $res->execute();

            } catch (\Exception $e) {
                logDatabaseError($e, __METHOD__);
                
            }
        }
    }


    /* Inserção de assentamento com as tags inseridas/removidas do chamado : 
        caso as tags atuais sejam diferentes das que existiam*/
    if ($arrayBeforePost['oco_tag'] != $data['input_tags']) {
        
        $textRemoved = "";
        $textAdded = "";
        $removedTags = tagsRemoved($arrayBeforePost['oco_tag'],$data['input_tags']);
        $addedTags = tagsAdded($arrayBeforePost['oco_tag'],$data['input_tags']);
        
        if (strlen((string)$removedTags))
            $textRemoved = trans("REMOVED_TAGS") .": " . strToTags($removedTags, 3, 'danger', '');

        if (strlen((string)$addedTags)) {
            if (strlen((string)$textRemoved)) $textRemoved .= "<br />";
            $textAdded = trans("ADDED_TAGS") .": " . strToTags($addedTags, 3);
        }

        $entryTags = $textRemoved . $textAdded;
        
        $sqlTags = "INSERT INTO assentamentos 
        (
            ocorrencia, assentamento, created_at, responsavel, asset_privated, tipo_assentamento
        )
        VALUES 
        (
            :numero,
            :entry,
            :created_at,
            :logged,
            1,
            12
        )";

        try {
            $res = $conn->prepare($sqlTags);
            $res->bindParam(':numero', $data['numero'], \PDO::PARAM_INT);
            $res->bindParam(':entry', $entryTags, \PDO::PARAM_STR);
            $res->bindParam(':created_at', $now, \PDO::PARAM_STR);
            $res->bindParam(':logged', $data['logado'], \PDO::PARAM_INT);
            $res->execute();
        } catch (\Exception $e) {
            logDatabaseError($e, __METHOD__);
        }
    }




    /* action edit */
    if (!empty($data['entry'])) {
        /* Adiciona o assentamento */
        $sqlEntry = "INSERT INTO assentamentos 
        (
            ocorrencia, assentamento, created_at, responsavel, asset_privated, tipo_assentamento
        )
        VALUES 
        (
            :numero,
            :entry,
            :created_at,
            :logged,
            :privated,
            1
        )";

        try {
            $res = $conn->prepare($sqlEntry);
            $res->bindParam(':numero', $data['numero'], \PDO::PARAM_INT);
            $res->bindParam(':entry', $data['entry'], \PDO::PARAM_STR);
            $res->bindParam(':created_at', $now, \PDO::PARAM_STR);
            $res->bindParam(':logged', $data['logado'], \PDO::PARAM_INT);
            $res->bindParam(':privated', $data['entry_privated'], \PDO::PARAM_INT);
            $res->execute();

            $notice_id = $conn->lastInsertId();
            if (!$data['entry_privated'] && $_SESSION['s_uid'] != $data['aberto_por']) {
                setUserTicketNotice($conn, 'assentamentos', $notice_id);
            }

        } catch (\Exception $e) {
            logDatabaseError($e, __METHOD__);
        }
    }

    /* action close */
    if ($data['action'] == "close") {
        /* Adiciona a descrição técnica como assentamento */
        
        $techDescription = $data['technical_description'] ?? trans('NONE_TECH_DESCRIPTION');
        $solveDescription = $data['technical_solution'] ?? trans('NONE_SOLVE_DESCRIPTION');
        
        $sqlEntry = "INSERT INTO assentamentos 
        (
            ocorrencia, assentamento, created_at, responsavel, asset_privated, tipo_assentamento
        )
        VALUES 
        (
            :numero,
            :tech_description,
            :created_at,
            :logged,
            0, 
            4
        )";

        try {
            $res = $conn->prepare($sqlEntry);
            $res->bindParam(':numero', $data['numero'], \PDO::PARAM_INT);
            $res->bindParam(':tech_description', $techDescription, \PDO::PARAM_STR);
            $res->bindParam(':created_at', $now, \PDO::PARAM_STR);
            $res->bindParam(':logged', $data['logado'], \PDO::PARAM_INT);
            $res->execute();

            $notice_id = $conn->lastInsertId();
            if ($_SESSION['s_uid'] != $data['aberto_por']) {
                setUserTicketNotice($conn, 'assentamentos', $notice_id);
            }

        } catch (\Exception $e) {
            logDatabaseError($e, __METHOD__);
        }

        $sqlEntry = "INSERT INTO assentamentos 
        (
            ocorrencia, assentamento, created_at, responsavel, asset_privated, tipo_assentamento
        )
        VALUES 
        (
            :numero,
            :tech_solution,
            :created_at,
            :logged,
            0, 
            5
        )";

        try {
            $res = $conn->prepare($sqlEntry);
            $res->bindParam(':numero', $data['numero'], \PDO::PARAM_INT);
            $res->bindParam(':tech_solution', $solveDescription, \PDO::PARAM_STR);
            $res->bindParam(':created_at', $now, \PDO::PARAM_STR);
            $res->bindParam(':logged', $data['logado'], \PDO::PARAM_INT);
            $res->execute();

            $notice_id = $conn->lastInsertId();
            if ($_SESSION['s_uid'] != $data['aberto_por']) {
                setUserTicketNotice($conn, 'assentamentos', $notice_id);
            }


        } catch (\Exception $e) {
            logDatabaseError($e, __METHOD__);
        }


        $sqlSolution = "INSERT INTO solucoes 
        (
            numero, problema, solucao, data, responsavel
        ) 
        VALUES 
        (
            :numero,
            :technical_description,
            :technical_solution,
            :date,
            :logged
        )";

        try {
            $res = $conn->prepare($sqlSolution);
            $res->bindParam(':numero', $data['numero'], \PDO::PARAM_INT);
            $res->bindParam(':technical_description', $techDescription, \PDO::PARAM_STR);
            $res->bindParam(':technical_solution', $solveDescription, \PDO::PARAM_STR);
            $res->bindParam(':date', $now, \PDO::PARAM_STR);
            $res->bindParam(':logged', $data['logado'], \PDO::PARAM_INT);
            $res->execute();
        } catch (\Exception $e) {
            logDatabaseError($e, __METHOD__);
        }
    }

    if (!empty($data['justificativa'])) {
        
        $sqlJustify = "INSERT INTO assentamentos 
        (
            ocorrencia, assentamento, created_at, responsavel, asset_privated, tipo_assentamento
        )
        VALUES 
        (
            :numero,
            :justificativa,
            :created_at,
            :logged,
            0, 
            3
        )";

        try {
            $res = $conn->prepare($sqlJustify);
            $res->bindParam(':numero', $data['numero'], \PDO::PARAM_INT);
            $res->bindParam(':justificativa', $data['justificativa'], \PDO::PARAM_STR);
            $res->bindParam(':created_at', $now, \PDO::PARAM_STR);
            $res->bindParam(':logged', $data['logado'], \PDO::PARAM_INT);
            $res->execute();

            $notice_id = $conn->lastInsertId();
            if ($_SESSION['s_uid'] != $data['aberto_por']) {
                setUserTicketNotice($conn, 'assentamentos', $notice_id);
            }

        } catch (\Exception $e) {
            logDatabaseError($e, __METHOD__);
        }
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
        // $fileContent = file_get_contents($fileinput);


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
            // $res->bindParam(':img_bin', $fileContent, \PDO::PARAM_LOB);
            $res->bindParam(':img_largura', $tamanho0, \PDO::PARAM_INT);
            $res->bindParam(':img_altura', $tamanho1, \PDO::PARAM_INT);
            $res->bindParam(':img_size', $tamanho2, \PDO::PARAM_INT);
            $res->execute();
        } catch (\Exception $e) {
            logDatabaseError($e, __METHOD__);
            $data['message'] = $data['message'] . "<hr>" . trans('MSG_ERR_NOT_ATTACH_FILE');
        }
        
        fclose($fileStream);
        // unset($fileContent); 
        unlink($fileinput);
    }
    
}
/* Final do upload de arquivos */



//Exclui os anexos marcados - Action edit || close
if ( $data['total_files_to_deal'] > 0 ) {
    for ($j = 1; $j <= $data['total_files_to_deal']; $j++) {
        if (isset($post['delImg'][$j])) {
            $qryDel = "DELETE FROM imagens WHERE img_cod = :delImg";

            try {
                $res = $conn->prepare($qryDel);
                $res->bindParam(':delImg', $post['delImg'][$j], \PDO::PARAM_INT);
                $res->execute();
            } catch (\Exception $e) {
                logDatabaseError($e, __METHOD__);
            }
        }
    }
}



$isPai = 0;

if ( $data['total_relatives_to_deal'] > 0 ) {
    /* Checa se um dos vínculos é chamado pai */
    for ($j = 1; $j <= $data['total_relatives_to_deal']; $j++) {

        if (!empty($post['delSub'][$j])) {
            $sql = "SELECT * FROM ocodeps WHERE dep_pai = :dep_pai AND dep_filho = :numero";
            try {
                $resRelatives = $conn->prepare($sql);
                $resRelatives->bindParam(":dep_pai", $post['delSub'][$j], \PDO::PARAM_INT);
                $resRelatives->bindParam(":numero", $data['numero'], \PDO::PARAM_INT);
                $resRelatives->execute();

                $isPai = $resRelatives->rowCount();
            
            } catch (\Exception $e) {
                logDatabaseError($e, __METHOD__);
            }
        }
    }

    /* Remove chamado pai */
    if ($isPai) {
        $rowPai = $resRelatives->fetch();
        $qryDel = "DELETE FROM ocodeps WHERE dep_filho = :numero and dep_pai = :dep_pai";
        try {
            $res = $conn->prepare($qryDel);
            $res->bindParam(":numero", $data['numero'], \PDO::PARAM_INT);
            $res->bindParam(":dep_pai", $rowPai['dep_pai'], \PDO::PARAM_INT);
            $res->execute();
        }
        catch (\Exception $e) {
            logDatabaseError($e, __METHOD__);
        }
    }

    // Remove subchamados
    for ($j = 1; $j <= $data['total_relatives_to_deal']; $j++) {
        if (isset($post['delSub'][$j])) {

            $qryDel = "DELETE FROM ocodeps WHERE dep_pai = :numero and dep_filho = :delSub";
            try {
                $res = $conn->prepare($qryDel);
                $res->bindParam(":numero", $data['numero'], \PDO::PARAM_INT);
                $res->bindParam(":delSub", $post['delSub'][$j], \PDO::PARAM_INT);
                $res->execute();

                /* Inserir assentamento no chamado ex-pai */
                $entryMessage = trans('TICKET_RELATION_REMOVED') . " " . $post['delSub'][$j];

                /* Gravar assentamento no chamado pai */
                $sqlSubTicket = "INSERT INTO assentamentos 
                (
                    ocorrencia, assentamento, created_at, responsavel, asset_privated, tipo_assentamento
                )
                VALUES 
                (
                    :numero,
                    :entry,
                    :created_at,
                    :logged,
                    0,
                    11
                )";

                try {
                    $res = $conn->prepare($sqlSubTicket);
                    $res->bindParam(":numero", $data['numero'], \PDO::PARAM_INT);
                    $res->bindParam(":entry", $entryMessage, \PDO::PARAM_STR);
                    $res->bindParam(":created_at", $now, \PDO::PARAM_STR);
                    $res->bindParam(":logged", $data['logado'], \PDO::PARAM_INT);
                    $res->execute();

                    $notice_id = $conn->lastInsertId();
                    if ($_SESSION['s_uid'] != $data['aberto_por']) {
                        setUserTicketNotice($conn, 'assentamentos', $notice_id, 11);
                    }
                } catch (\Exception $e) {
                    logDatabaseError($e, __METHOD__);
                }

                /* Inserir assentamento no chamado ex-filho */
                $entryMessage = trans('TICKET_RELATION_REMOVED') . " " . $data['numero'];

                /* Gravar assentamento no chamado filho */
                $sqlSubTicket = "INSERT INTO assentamentos 
                (
                    ocorrencia, assentamento, created_at, responsavel, asset_privated, tipo_assentamento
                )
                VALUES 
                (
                    :father,
                    :entry,
                    :created_at,
                    :logged,
                    0,
                    11
                )";

                try {
                    $res = $conn->prepare($sqlSubTicket);
                    $res->bindParam(":father", $post['delSub'][$j], \PDO::PARAM_INT);
                    $res->bindParam(":entry", $entryMessage, \PDO::PARAM_STR);
                    $res->bindParam(":created_at", $now, \PDO::PARAM_STR);
                    $res->bindParam(":logged", $data['logado'], \PDO::PARAM_INT);
                    $res->execute();

                    $notice_id = $conn->lastInsertId();
                    if ($_SESSION['s_uid'] != $data['aberto_por']) {
                        setUserTicketNotice($conn, 'assentamentos', $notice_id, 11);
                    }
                } catch (\Exception $e) {
                    logDatabaseError($e, __METHOD__);
                }

            } catch (\Exception $e) {
                logDatabaseError($e, __METHOD__);
            }
        }
    }
}



/* Variáveis de ambiente para envio de e-mail: todos os actions */
$vars = getEnvVarsValues($conn, $data['numero']);

$mailSendMethod = 'send';
if ($mailConfig['mail_queue']) {
    $mailSendMethod = 'queue';
}

/* envio de e-mails */
if ($data['action'] == "open") {

    if (!empty($data['mail_area']) || ((is_array($screen) && $screen['conf_scr_mail'] == 0 && !empty($rowAreaTo)))) {
        $event = "abertura-para-area";
        $eventTemplate = getEventMailConfig($conn, $event);

        /* Disparo do e-mail (ou fila no banco) para a área de atendimento */
        $mail->bootstrap(
            transvars($eventTemplate['msg_subject'], $vars),
            transvars($eventTemplate['msg_body'], $vars),
            $rowAreaTo['email'],
            $rowAreaTo['area_name'],
            $data['numero']
        );

        if (!$mail->{$mailSendMethod}()) {
            $mailNotification .= "<hr>" . trans('EMAIL_NOT_SENT') . "<hr>" . $mail->message()->getText();
            error_log('Failed to send email: ' . $mail->message()->getText());
        }
    }

    
    /**
     * O e-mail para o operador será enviado pelo script de agendamento schedule_ticket.php
     */

    /* Email para o usuario */
    if (!empty($data['mail_usuario']) || $loggedUserData['area_atende'] == 0) {
        
        $event = 'abertura-para-usuario';
        $eventTemplate = getEventMailConfig($conn, $event);

        $openerData = getUserInfo($conn, $data['aberto_por']);
        
        $recipient = "";
        $recipientName = "";
        if (!empty($data['contato_email'])) {
            $recipient = $data['contato_email'];
            $recipientName = $data['contato'];
        } else {
            $recipient = $openerData['email'];
            $recipientName = $openerData['nome'];
        }
        

        /* Disparo do e-mail (ou fila no banco) para a área de atendimento */
        $mail->bootstrap(
            transvars($eventTemplate['msg_subject'], $vars),
            transvars($eventTemplate['msg_body'], $vars),
            $recipient,
            $recipientName,
            $data['numero']
        );

        if (!$mail->{$mailSendMethod}()) {
            $mailNotification .= "<hr>" . trans('EMAIL_NOT_SENT') . "<hr>" . $mail->message()->getText();
            error_log('Failed to send email: ' . $mail->message()->getText());
        }
    }




    if (!empty($screen['conf_scr_msg'])) {
        $mensagem = str_replace("%numero%", $data['numero'], $screen['conf_scr_msg']);
    } else
        $mensagem = str_replace("%numero%", $data['numero'], $screenGlobal['conf_scr_msg']);

    $data['message'] = $mensagem;
}

/* envio de e-mails */
if ($data['action'] == "edit") {

    if (!empty($data['mail_area']) && !empty($rowAreaTo)) {
        $event = "edita-para-area";
        $eventTemplate = getEventMailConfig($conn, $event);

        /* Disparo do e-mail (ou fila no banco) para a área de atendimento */
        $mail->bootstrap(
            transvars($eventTemplate['msg_subject'], $vars),
            transvars($eventTemplate['msg_body'], $vars),
            $rowAreaTo['email'],
            $rowAreaTo['area_name'],
            $data['numero']
        );

        if (!$mail->{$mailSendMethod}()) {
            $mailNotification .= "<hr>" . trans('EMAIL_NOT_SENT') . "<hr>" . $mail->message()->getText();
            error_log('Failed to send email: ' . $mail->message()->getText());
            $data['success'] = true;
        }
    }

    if (!empty($data['mail_operador'])) {
        $event = "edita-para-operador";
        $eventTemplate = getEventMailConfig($conn, $event);

        try {
            $sqlMailOper = "SELECT nome, email FROM usuarios WHERE user_id = :operator";
            $execMailOper = $conn->prepare($sqlMailOper);
            $execMailOper->bindParam(":operator", $data['operator'], \PDO::PARAM_INT);
            $execMailOper->execute();
            $rowMailOper = $execMailOper->fetch();

            $vars['%operador%'] = $rowMailOper['nome'];

            /* Disparo do e-mail (ou fila no banco) para a área de atendimento */
            $mail->bootstrap(
                transvars($eventTemplate['msg_subject'], $vars),
                transvars($eventTemplate['msg_body'], $vars),
                $rowMailOper['email'],
                $rowMailOper['nome'],
                $data['numero']
            );

            if (!$mail->{$mailSendMethod}()) {
                $mailNotification .= "<hr>" . trans('EMAIL_NOT_SENT') . "<hr>" . $mail->message()->getText();
                error_log('Failed to send email: ' . $mail->message()->getText());
            }
        } catch (Exception $e) {
            logDatabaseError($e, __METHOD__);
        }
    }

    /* Mudança aqui: a checagem para envio do e-mail está apenas no bloco de e-mail */
    $event = 'edita-para-usuario';
    $eventTemplate = getEventMailConfig($conn, $event);

    $openerData = getUserInfo($conn, $data['aberto_por']);
    
    /* Para adicionar o link para o chamado nas notificações diretas para delegados */
    $ticketNumberSeparator = "%tkt%{$data['numero']}";
    $textToNotification .= ': ' .$ticketNumberSeparator;
    $coAuthors = [];
    $arrayRecipients = [];

    /* Usuário solicitante original */
    $arrayRecipients[] = [
        'email' => $data['contato_email'] ?? $openerData['email'],
        'nome' => $data['contato'] ?? $openerData['nome'],
        'aberto_por_delegado' => $openerData['nome'],
        'user_id_for_notification' => 0
    ];

    /* Usuários delegados, caso aplicável */
    if ($allowTicketsDelegation) {
        $coAuthors = getTicketCoAuthors($conn, $data['numero']);
        foreach ($coAuthors as $coAuthor) {
            $arrayRecipients[] = [
                'email' => $coAuthor['email'],
                'nome' => $coAuthor['nome'],
                'aberto_por_delegado' => $coAuthor['nome'],
                'user_id_for_notification' => $coAuthor['user_id']
            ];
        }
    }
    
    foreach ($arrayRecipients as $recipient) {
        /* Injeção da variável para o nome do solicitante em função dos usuários delegados */
        $vars['%aberto_por%'] = $recipient['aberto_por_delegado'];
        
        if (!empty($data['mail_usuario'])) {
            /* Disparo do e-mail (ou fila no banco) para os usuários: original e delegados (caso aplicável) */
            $mail->bootstrap(
                transvars($eventTemplate['msg_subject'], $vars),
                transvars($eventTemplate['msg_body'], $vars),
                $recipient['email'],
                $recipient['nome'],
                $data['numero']
            );

            if (!$mail->{$mailSendMethod}()) {
                $exception .= "<hr>" . trans('EMAIL_NOT_SENT') . "<hr>" . $mail->message()->getText();
                error_log("Failed to send email: " . $mail->message()->getText());
            }
        }                

        if ($recipient['user_id_for_notification']) {
            $sentNotification = setUserNotification($conn, $recipient['user_id_for_notification'], 2, $textToNotification, $_SESSION['s_uid']);
            if (!$sentNotification) {
                error_log("Failed to send notification to user: " . $recipient['user_id_for_notification']);
            }
        }
    }

    /* Ajuste com o nome original do solicitante após o loop de envios */
    $vars['%aberto_por%'] = $openerData['nome'];
}

/* envio de e-mails */
if ($data['action'] == "close") {

    /**
     * Ver regras para o envio de email com o link para avaliação:
     * 1: O link deve ir para o solicitante apenas;
     * 2: o solicitante não pode ser o próprio responsável pelo encerramento;
     * 3: Se o chamado foi aberto por email, via api, enviar o email para o endereço de contato;
     * 3.1: Se o chamado foi aberto sem autenticação, enviar o email para o endereço de contato;
     * 4: Será necessário criar um evento específico para a mensagem a ser enviada sobre a avaliação;
     * 5: A variável de ambiente deverá existir apenas no contexto do evento a ser criado e não poderá ser utilizada em nenhum
     * outro evento (mesmo de encerramento)
     * 6: Será necessário enviar uma URL via email, contendo o id do chamado e o rating_id do chamado
     * 7: Quem tiver a url com o id e o rating_id do chamado poderá realizar a avaliação
     */

    $rating_id = $rowGlobalUri['gt_rating_id'];
    $ratingUrl = $vars['%linkglobal%'] . '&rating_id=' . $rating_id;

    if (!empty($data['mail_area']) && !empty($rowAreaTo)) {
        $event = "encerra-para-area";
        $eventTemplate = getEventMailConfig($conn, $event);

        /* Disparo do e-mail (ou fila no banco) para a área de atendimento */
        $mail->bootstrap(
            transvars($eventTemplate['msg_subject'], $vars),
            transvars($eventTemplate['msg_body'], $vars),
            $rowAreaTo['email'],
            $rowAreaTo['area_name'],
            $data['numero']
        );

        if (!$mail->{$mailSendMethod}()) {
            $mailNotification .= "<hr>" . trans('EMAIL_NOT_SENT') . "<hr>" . $mail->message()->getText();
            error_log('Failed to send email: ' . $mail->message()->getText());
        }
    }

    $openerData = getUserInfo($conn, $data['aberto_por']);

    
    
    /* E-mail e notificações para o solicitante e usuários delegados */
    $event = 'encerra-para-usuario';
    $eventTemplate = getEventMailConfig($conn, $event);
    $vars['%rating_url%'] = trans('RATING_NOT_APPLICABLE'); 
    if (($needToBeRated) || (!empty($data['contato_email']) && $openerData['email'] != $data['contato_email'])) {
        /* Essa variável só existirá nesse contexto */
        $vars['%rating_url%'] = $ratingUrl; 
    }

    $eventRequestRating = 'solicita-avaliacao';
    $eventRequestRatingTemplate = getEventMailConfig($conn, $eventRequestRating);
    
    /* Para adicionar o link para o chamado nas notificações diretas para delegados */
    $ticketNumberSeparator = "%tkt%{$data['numero']}";
    $textDoneToNotification .= ': ' .$ticketNumberSeparator;
    $coAuthors = [];
    $arrayRecipients = [];

    /* Usuário solicitante original */
    $arrayRecipients[] = [
        'email' => $data['contato_email'] ?? $openerData['email'],
        'nome' => $data['contato'] ?? $openerData['nome'],
        'aberto_por_delegado' => $openerData['nome'],
        'user_id_for_notification' => 0
    ];

    /* Usuários delegados, caso aplicável */
    if ($allowTicketsDelegation) {
        $coAuthors = getTicketCoAuthors($conn, $data['numero']);
        foreach ($coAuthors as $coAuthor) {
            $arrayRecipients[] = [
                'email' => $coAuthor['email'],
                'nome' => $coAuthor['nome'],
                'aberto_por_delegado' => $coAuthor['nome'],
                'user_id_for_notification' => $coAuthor['user_id']
            ];
        }
    }
    
    foreach ($arrayRecipients as $recipient) {
        /* Injeção da variável para o nome do solicitante em função dos usuários delegados */
        $vars['%aberto_por%'] = $recipient['aberto_por_delegado'];
        
        /* Evento 'encerra-para-usuario' */
        if (!empty($data['mail_usuario'])) {
            /* Disparo do e-mail (ou fila no banco) para os usuários: original e delegados (caso aplicável) */
            $mail->bootstrap(
                transvars($eventTemplate['msg_subject'], $vars),
                transvars($eventTemplate['msg_body'], $vars),
                $recipient['email'],
                $recipient['nome'],
                $data['numero']
            );

            if (!$mail->{$mailSendMethod}()) {
                $exception .= "<hr>" . trans('EMAIL_NOT_SENT') . "<hr>" . $mail->message()->getText();
                error_log("Failed to send email: " . $mail->message()->getText());
            }
        }
        

        /* Envio tanto para o solicitante original (ou e-mail de contato) quanto para os delegados */
        if (($needToBeRated) || (!empty($data['contato_email']) && $openerData['email'] != $data['contato_email'])) {
            /* Evento 'solicita-avaliacao' */
            $mail->bootstrap(
                transvars($eventRequestRatingTemplate['msg_subject'], $vars),
                transvars($eventRequestRatingTemplate['msg_body'], $vars),
                $recipient['email'],
                $recipient['nome']
            );

            if (!$mail->{$mailSendMethod}()) {
                error_log("Failed to send email: " . $mail->message()->getText());
            }
        }

        if ($recipient['user_id_for_notification']) {
            $sentNotification = setUserNotification($conn, $recipient['user_id_for_notification'], 2, $textDoneToNotification, $_SESSION['s_uid']);
            if (!$sentNotification) {
                error_log("Failed to send notification to user: " . $recipient['user_id_for_notification']);
            }
        }
    }
    /* Ajuste com o nome original do solicitante após o loop de envios */
    // $vars['%aberto_por%'] = $openerData['nome'];
    
}


$_SESSION['flash'] = message('success', '', $data['message'] . $exception . $mailNotification, '');
echo json_encode($data);
return true;
