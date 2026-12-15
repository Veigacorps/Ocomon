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
use includes\classes\AuthNew;
$auth = new AuthNew($_SESSION['s_logado'], $_SESSION['s_nivel'], 1);
use includes\classes\ConnectPDO;

$conn = ConnectPDO::getInstance();

$post = $_POST;

$config = getConfig($conn);



$erro = false;
$screenNotification = "";
$data = [];
$data['success'] = true;
$data['message'] = "";
$data['action'] = treatArrayKeyValue($post, 'action');

$allowedActions = ["edit"];
if (empty($data['action']) || !in_array($data['action'], $allowedActions)) {
    $data = [];
    $data['success'] = false; 
    $data['message'] = trans('SOME_ERROR_DONT_PROCEED');
    echo json_encode($data);
    return false;
}
$data['field_id'] = "";


$data['lang_file'] = (isset($post['lang_file']) ? noHtml(getLastPartOfPath($post['lang_file'])) : "");
$data['date_format'] = (isset($post['date_format']) ? noHtml($post['date_format']) : "");
$data['site'] = treatArrayKeyValue($post, 'site');
$data['show_deprecated'] = (isset($post['show_deprecated']) ? ($post['show_deprecated'] == "yes" ? 1 : 0) : 0);
$data['allow_assets_btw_clients'] = (isset($post['allow_assets_btw_clients']) ? ($post['allow_assets_btw_clients'] == "yes" ? 1 : 0) : 0);
$data['allow_only_ops_assets_btw_clients'] = (isset($post['allow_only_ops_assets_btw_clients']) ? ($post['allow_only_ops_assets_btw_clients'] == "yes" ? 1 : 0) : 0);
if (!$data['allow_assets_btw_clients']) {
    $data['allow_only_ops_assets_btw_clients'] = 0;
}

$allowed_positions = ['default', 'top', 'bottom'];
$data['description_position'] = (isset($post['description_position']) && !empty($post['description_position']) ? noHtml($post['description_position']) : "default");

if (!in_array($data['description_position'], $allowed_positions)) {
    $data['description_position'] = 'default';
}



/** Tratamento para os pré filtros de categorias para tipos de solicitações */
$textPreFilters = "";
$data['pre_filters'] = (isset($post['pre_filters']) ? noHtml($post['pre_filters']) : "");
if (!empty($data['pre_filters'])) {
    $array_pre_filters = explode(',', $data['pre_filters']);
    // percorrer o array e verificar se cada elemento é um inteiro entre 1 e 6 (número de categorias existentes)
    foreach ($array_pre_filters as $pre_filter) {
        $pre_filter = intval($pre_filter);
        if ($pre_filter > 0 && $pre_filter <= 6) {
            if (strlen($textPreFilters) > 0)
                $textPreFilters .= ",";
            $textPreFilters .= $pre_filter;
        }
    }
    $data['pre_filters'] = $textPreFilters;
}


$data['allow_self_register'] = (isset($post['allow_self_register']) ? ($post['allow_self_register'] == "yes" ? 1 : 0) : 0);
$data['treat_own_ticket'] = (isset($post['treat_own_ticket']) ? ($post['treat_own_ticket'] == "yes" ? 1 : 0) : 0);
$data['isolate_areas'] = (isset($post['isolate_areas']) ? ($post['isolate_areas'] == "yes" ? 1 : 0) : 0);
$data['self_register_area'] = (isset($post['self_register_area']) ? noHtml($post['self_register_area']) : "");
$data['self_register_client'] = (isset($post['self_register_client']) ? noHtml($post['self_register_client']) : "");
$data['worktime_area_reference'] = (isset($post['worktime_area_reference']) ? noHtml($post['worktime_area_reference']) : "");
$data['msg'] = (isset($post['msg']) ? noHtml($post['msg']) : "");
$data['open_scheduling_status'] = (isset($post['open_scheduling_status']) ? noHtml($post['open_scheduling_status']) : "");
$data['edit_scheduling_status'] = (isset($post['edit_scheduling_status']) ? noHtml($post['edit_scheduling_status']) : "");

$data['scheduled_to_worker_status'] = (isset($post['scheduled_to_worker_status']) ? noHtml($post['scheduled_to_worker_status']) : "");
$data['status_in_worker_queue'] = (isset($post['status_in_worker_queue']) ? noHtml($post['status_in_worker_queue']) : "");
$data['reopening_status'] = (isset($post['reopening_status']) ? noHtml($post['reopening_status']) : 1);
$data['response_at_routing'] = (isset($post['response_at_routing']) ? noHtml($post['response_at_routing']) : "");


$data['status_done'] = (isset($post['status_done']) && $post['status_done'] != 4 ? (int)$post['status_done'] : "");
$data['status_done_rejected'] = (isset($post['status_done_rejected']) ? (int)$post['status_done_rejected'] : 1);
$data['time_to_close_after_done'] = (isset($post['time_to_close_after_done']) && ($post['time_to_close_after_done'] > 0) ? (int)$post['time_to_close_after_done'] : 0);
$data['only_weekdays_to_count'] = (isset($post['only_weekdays_to_count']) ? 1 : 0);

$data['default_automatic_rate'] = (isset($post['default_automatic_rate']) ? noHtml($post['default_automatic_rate']) : 'great');

/* Campo para custo e status para fluxo de autorização */
$data['tickets_cost_field'] = treatArrayKeyValue($post, 'tickets_cost_field', 'int');
$data['status_waiting_cost_auth'] = (isset($post['status_waiting_cost_auth']) && !empty($post['status_waiting_cost_auth']) ? (int)$post['status_waiting_cost_auth'] : "");
$data['status_cost_authorized'] = (isset($post['status_cost_authorized']) && !empty($post['status_cost_authorized']) ? (int)$post['status_cost_authorized'] : "");
$data['status_cost_refused'] = (isset($post['status_cost_refused']) && !empty($post['status_cost_refused']) ? (int)$post['status_cost_refused'] : "");
$data['status_cost_updated'] = (isset($post['status_cost_updated']) && !empty($post['status_cost_updated']) ? (int)$post['status_cost_updated'] : "");

$data['status_to_monitor'] = (isset($post['status_to_monitor']) && !empty($post['status_to_monitor']) ? array_map('intval', $post['status_to_monitor']) : []);
$data['status_to_monitor'] = (!empty($data['status_to_monitor']) ? implode(",", $data['status_to_monitor']) : "");
$data['days_to_close_by_inactivity'] = (isset($post['days_to_close_by_inactivity']) ? intval($post['days_to_close_by_inactivity']) : 7);
$data['only_weekdays_to_count_inactivity'] = (isset($post['only_weekdays_to_count_inactivity']) ? 1 : 0);
$data['default_inactivity_automatic_rate'] = (isset($post['default_inactivity_automatic_rate']) ? noHtml($post['default_inactivity_automatic_rate']) : 'great');
$data['status_out_inactivity'] = (isset($post['status_out_inactivity']) ? (int)$post['status_out_inactivity'] : 1);



$data['forward_status'] = (isset($post['forward_status']) ? noHtml($post['forward_status']) : "");
$data['justificativa'] = (isset($post['justificativa']) ? ($post['justificativa'] == "yes" ? 1 : 0) : 0);
$data['allow_reopen'] = (isset($post['allow_reopen']) ? ($post['allow_reopen'] == "yes" ? 1 : 0) : 0);
$data['reopen_deadline'] = (isset($post['reopen_deadline']) ? intval($post['reopen_deadline']) : 0);
$data['cfield_only_opened'] = (isset($post['cfield_only_opened']) ? ($post['cfield_only_opened'] == "yes" ? 1 : 0) : 0);

$data['sla_tolerance'] = (isset($post['sla_tolerance']) ? noHtml($post['sla_tolerance']) : "");
// $data['sla_tolerance'] = (!empty($data['sla_tolerance']) ? intval($data['sla_tolerance']) : "");

$data['img_max_size'] = (isset($post['img_max_size']) ? intval($post['img_max_size'])*1024*1024 : "");
$data['img_max_width'] = (isset($post['img_max_width']) ? noHtml($post['img_max_width']) : "");
$data['img_max_height'] = (isset($post['img_max_height']) ? noHtml($post['img_max_height']) : "");
$data['max_number_attachs'] = (isset($post['max_number_attachs']) ? intval($post['max_number_attachs']) : 0);

$data['days_before_expire'] = (isset($post['days_before_expire']) ? intval($post['days_before_expire']) : 0);

$data['area_to_alert'] = (isset($post['area_to_alert']) ? noHtml($post['area_to_alert']) : "");
$data['max_amount_batch_assets_record'] = (isset($post['max_amount_batch_assets_record']) && ($post['max_amount_batch_assets_record'] > 0) ? (int)$post['max_amount_batch_assets_record'] : 1);
$data['basic_users_can_request_as_others'] = (isset($post['basic_users_can_request_as_others']) ? ($post['basic_users_can_request_as_others'] == "yes" ? 1 : 0) : 0);

$data['allow_tickets_delegation'] = (isset($post['allow_tickets_delegation']) ? ($post['allow_tickets_delegation'] == "yes" ? 1 : 0) : 0);

$data['assets_auto_department'] = (isset($post['assets_auto_department']) ? (int)$post['assets_auto_department'] : "");


// $fileTypes = "%%IMG%";
$fileTypes = "%%";
$fileTypes .= (isset($post['upld_img']) ? ($post['upld_img'] == "yes" ? "IMG%" : "") : "");
$fileTypes .= (isset($post['upld_txt']) ? ($post['upld_txt'] == "yes" ? "TXT%" : "") : "");
$fileTypes .= (isset($post['upld_odf']) ? ($post['upld_odf'] == "yes" ? "ODF%" : "") : "");
$fileTypes .= (isset($post['upld_ooo']) ? ($post['upld_ooo'] == "yes" ? "OOO%" : "") : "");
$fileTypes .= (isset($post['upld_pdf']) ? ($post['upld_pdf'] == "yes" ? "PDF%" : "") : "");
$fileTypes .= (isset($post['upld_mso']) ? ($post['upld_mso'] == "yes" ? "MSO%" : "") : "");
$fileTypes .= (isset($post['upld_nmso']) ? ($post['upld_nmso'] == "yes" ? "NMSO%" : "") : "");
$fileTypes .= (isset($post['upld_rtf']) ? ($post['upld_rtf'] == "yes" ? "RTF%" : "") : "");
$fileTypes .= (isset($post['upld_html']) ? ($post['upld_html'] == "yes" ? "HTML%" : "") : "");
$fileTypes .= (isset($post['upld_wav']) ? ($post['upld_wav'] == "yes" ? "WAV%" : "") : "");
$data['fileTypes'] = $fileTypes;

$formatBar = "%%";
$formatBar .= (isset($post['formatMural']) ? ($post['formatMural'] == "yes" ? "mural%" : "") : "");
$formatBar .= (isset($post['formatOco']) ? ($post['formatOco'] == "yes" ? "oco%" : "") : "");
$data['formatBar'] = $formatBar;

/* Checagem de preenchimento dos campos obrigatórios*/
if ($data['action'] == "edit") {

    if ($data['lang_file'] == "") {
        $data['success'] = false; 
        $data['field_id'] = "lang_file";
    } elseif ($data['date_format'] == "") {
        $data['success'] = false; 
        $data['field_id'] = "date_format";
    } elseif (empty($data['site'])) {
        $data['success'] = false; 
        $data['field_id'] = "site";
    } elseif ($data['self_register_area'] == "") {
        $data['success'] = false; 
        $data['field_id'] = "self_register_area";
    } elseif ($data['msg'] == "") {
        $data['success'] = false; 
        $data['field_id'] = "msg";
    } elseif ($data['open_scheduling_status'] == "") {
        $data['success'] = false; 
        $data['field_id'] = "open_scheduling_status";
    } elseif ($data['edit_scheduling_status'] == "") {
        $data['success'] = false; 
        $data['field_id'] = "edit_scheduling_status";
    } elseif ($data['forward_status'] == "") {
        $data['success'] = false; 
        $data['field_id'] = "forward_status";
    } 
    
    elseif ($data['status_waiting_cost_auth'] == "" && !empty($data['tickets_cost_field'])) {
        $data['success'] = false; 
        $data['field_id'] = "status_waiting_cost_auth";
    }
    
    elseif ($data['status_cost_authorized'] == "" && !empty($data['tickets_cost_field'])) {
        $data['success'] = false; 
        $data['field_id'] = "status_cost_authorized";
    }
    
    elseif ($data['status_cost_refused'] == "" && !empty($data['tickets_cost_field'])) {
        $data['success'] = false; 
        $data['field_id'] = "status_cost_refused";
    }
    
    elseif ($data['status_cost_updated'] == "" && !empty($data['tickets_cost_field'])) {
        $data['success'] = false; 
        $data['field_id'] = "status_cost_updated";
    }
    
    
    elseif ($data['sla_tolerance'] == "") {
        $data['success'] = false; 
    $data['field_id'] = "sla_tolerance";
    } elseif ($data['img_max_size'] == "") {
        $data['success'] = false; 
        $data['field_id'] = "img_max_size";
    } elseif ($data['img_max_width'] == "") {
        $data['success'] = false; 
        $data['field_id'] = "img_max_width";
    } elseif ($data['img_max_height'] == "") {
        $data['success'] = false; 
        $data['field_id'] = "img_max_height";
    } elseif ($data['area_to_alert'] == "") {
        $data['success'] = false; 
        $data['field_id'] = "area_to_alert";
    }

    if ($data['success'] == false) {
        $fieldId = $data['field_id'];
        $data = [];
        $data['success'] = false;
        $data['message'] = message('warning', '', trans('MSG_EMPTY_DATA'), '');
        echo json_encode($data);
        return false;
    }

    if (!filter_var($data['site'], FILTER_VALIDATE_URL)) {
        $data = [];
        $data['success'] = false; 
        $data['field_id'] = "site";
        $data['message'] = message('warning', '', trans('WRONG_FORMATTED_URL'), '');
        echo json_encode($data);
        return false;
    }

    if ($data['status_done'] == "") {
        
        if ($data['time_to_close_after_done'] > 0) {
            $data = [];
            $data['success'] = false; 
            $data['field_id'] = "status_done";
            $data['message'] = message('warning', '', trans('DEFINE_DONE_STATUS'), '');
            echo json_encode($data);
            return false;
        }
        $data['status_done'] = 4;
    }


    if (!empty($data['tickets_cost_field'])) {
        /* Testar para garantir que o campo customizado possui máscara adequada para moeda */

        $validCurrencyField = isCurrencyField($conn, $data['tickets_cost_field']);
        if (!$validCurrencyField) {
            $data = [];
            $data['success'] = false; 
            $data['field_id'] = "tickets_cost_field";
            $data['message'] = message('warning', '', trans('MSG_COST_MUST_BE_WITH_MASK'), '');
            echo json_encode($data);
            return false;
        }
    }



    if (!is_numeric($data['sla_tolerance'])) {
        $data = [];
        $data['success'] = false; 
        $data['field_id'] = "sla_tolerance";
        $data['message'] = message('warning', '', trans('MSG_ERROR_WRONG_FORMATTED'), '');
        echo json_encode($data);
        return false;
    }

    if ($data['sla_tolerance'] < 0 || $data['sla_tolerance'] > 99) {
        $data = [];
        $data['success'] = false; 
        $data['field_id'] = "sla_tolerance";
        $data['message'] = message('warning', '', trans('MSG_INVALID_SLA_TOLERANCE'), '');
        echo json_encode($data);
        return false;
    }


    /* Confere o tamanho máximo da imagem */
    if ($data['img_max_size'] > (1024 * 1024 * 20)) {
        /* 20mb */
        $data = [];
        $data['success'] = false; 
        $data['field_id'] = "img_max_size";
        $data['message'] = message('warning', '', trans('FILE_TOO_HEAVY_IN_CONFIG'), '');
        echo json_encode($data);
        return false;
    }
    
    if ($data['max_number_attachs'] > 10) {
        $data = [];
        $data['success'] = false; 
        $data['field_id'] = "max_number_attachs";
        $data['message'] = message('warning', '', trans('TOO_MANY_FILES'), '');
        echo json_encode($data);
        return false;
    }
}


/* Processamento */
if ($data['action'] == "edit") {

    /* Verificação de CSRF */
    if (!csrf_verify($post)) {
        $data = [];
        $data['success'] = false; 
        $data['message'] = message('warning', 'Ooops!', trans('FORM_ALREADY_SENT'),'');
        echo json_encode($data);
        return false;
    }

    /* ATUALIZAR TAMBÉM AS VARIÁVEIS DE SESSÃO */

    $exception = "";
    
    $sql = "UPDATE config SET 
                conf_language = :lang_file, 
                conf_date_format = :date_format, 
                conf_ocomon_site = :site, 
                conf_schedule_status = :open_scheduling_status, 
                conf_schedule_status_2 = :edit_scheduling_status, 
                conf_foward_when_open = :forward_status, 
                conf_desc_sla_out = :justificativa,
                conf_allow_reopen = :allow_reopen, 
                conf_upld_size = :img_max_size, 
                conf_upld_width = :img_max_width, 
                conf_upld_height = :img_max_height,
                conf_qtd_max_anexos = :max_number_attachs,
                conf_formatBar = :formatBar,
                conf_days_bf = :days_before_expire,
                conf_wrty_area = :area_to_alert,
                conf_upld_file_types = :fileTypes,
                conf_wt_areas = :worktime_area_reference,
                conf_sla_tolerance = :sla_tolerance,
                conf_isolate_areas = :isolate_areas,
                conf_allow_op_treat_own_ticket = :treat_own_ticket,
                conf_cfield_only_opened = :cfield_only_opened,
                conf_reopen_deadline = :reopen_deadline,
                conf_status_scheduled_to_worker = :scheduled_to_worker_status,
                conf_status_in_worker_queue = :status_in_worker_queue,
                set_response_at_routing = :response_at_routing,
                conf_status_reopen = :reopening_status,
                conf_status_done = :status_done,
                conf_status_done_rejected = :status_done_rejected,
                conf_time_to_close_after_done = :time_to_close_after_done,
                conf_only_weekdays_to_count_after_done = :only_weekdays_to_count,
                conf_rate_after_deadline = :default_automatic_rate,
                conf_cat_chain_at_opening = :pre_filters,
                tickets_cost_field = :tickets_cost_field,
                status_waiting_cost_auth = :status_waiting_cost_auth,
                status_cost_authorized = :status_cost_authorized,
                status_cost_refused = :status_cost_refused,
                status_cost_updated = :status_cost_updated,
                stats_to_close_by_inactivity = :status_to_monitor,
                days_to_close_by_inactivity = :days_to_close_by_inactivity,
                stat_out_inactivity = :status_out_inactivity,
                only_weekdays_to_count_inactivity = :only_weekdays_to_count_inactivity,
                rate_after_close_by_inactivity = :default_inactivity_automatic_rate
        WHERE conf_cod = 1 ";
		
    try {
        $res = $conn->prepare($sql);
        $res->bindParam(':lang_file', $data['lang_file'], \PDO::PARAM_STR);
        $res->bindParam(':date_format', $data['date_format'], \PDO::PARAM_STR);
        $res->bindParam(':site', $data['site'], \PDO::PARAM_STR);
        $res->bindParam(':open_scheduling_status', $data['open_scheduling_status'], \PDO::PARAM_STR);
        $res->bindParam(':edit_scheduling_status', $data['edit_scheduling_status'], \PDO::PARAM_STR);
        $res->bindParam(':forward_status', $data['forward_status'], \PDO::PARAM_STR);
        $res->bindParam(':justificativa', $data['justificativa'], \PDO::PARAM_STR);
        $res->bindParam(':allow_reopen', $data['allow_reopen'], \PDO::PARAM_STR);
        $res->bindParam(':img_max_size', $data['img_max_size'], \PDO::PARAM_INT);
        $res->bindParam(':img_max_width', $data['img_max_width'], \PDO::PARAM_STR);
        $res->bindParam(':img_max_height', $data['img_max_height'], \PDO::PARAM_STR);
        $res->bindParam(':max_number_attachs', $data['max_number_attachs'], \PDO::PARAM_INT);
        $res->bindParam(':formatBar', $data['formatBar'], \PDO::PARAM_STR);
        $res->bindParam(':days_before_expire', $data['days_before_expire'], \PDO::PARAM_INT);
        $res->bindParam(':area_to_alert', $data['area_to_alert'], \PDO::PARAM_STR);
        $res->bindParam(':fileTypes', $data['fileTypes'], \PDO::PARAM_STR);
        $res->bindParam(':worktime_area_reference', $data['worktime_area_reference'], \PDO::PARAM_STR);
        $res->bindParam(':sla_tolerance', $data['sla_tolerance'], \PDO::PARAM_INT);
        $res->bindParam(':isolate_areas', $data['isolate_areas'], \PDO::PARAM_STR);
        $res->bindParam(':treat_own_ticket', $data['treat_own_ticket'], \PDO::PARAM_STR);
        $res->bindParam(':cfield_only_opened', $data['cfield_only_opened'], \PDO::PARAM_STR);
        $res->bindParam(':reopen_deadline', $data['reopen_deadline'], \PDO::PARAM_INT);
        $res->bindParam(':scheduled_to_worker_status', $data['scheduled_to_worker_status'], \PDO::PARAM_STR);
        $res->bindParam(':status_in_worker_queue', $data['status_in_worker_queue'], \PDO::PARAM_STR);
        $res->bindParam(':response_at_routing', $data['response_at_routing'], \PDO::PARAM_STR);
        $res->bindParam(':reopening_status', $data['reopening_status'], \PDO::PARAM_STR);
        $res->bindParam(':status_done', $data['status_done'], \PDO::PARAM_STR);
        $res->bindParam(':status_done_rejected', $data['status_done_rejected'], \PDO::PARAM_STR);
        $res->bindParam(':time_to_close_after_done', $data['time_to_close_after_done'], \PDO::PARAM_INT);
        $res->bindParam(':only_weekdays_to_count', $data['only_weekdays_to_count'], \PDO::PARAM_STR);
        $res->bindParam(':default_automatic_rate', $data['default_automatic_rate'], \PDO::PARAM_STR);
        $res->bindParam(':pre_filters', $data['pre_filters'], \PDO::PARAM_STR);
        $res->bindParam(':tickets_cost_field', $data['tickets_cost_field'], \PDO::PARAM_INT);
        $res->bindParam(':status_waiting_cost_auth', $data['status_waiting_cost_auth'], \PDO::PARAM_STR);
        $res->bindParam(':status_cost_authorized', $data['status_cost_authorized'], \PDO::PARAM_STR);
        $res->bindParam(':status_cost_refused', $data['status_cost_refused'], \PDO::PARAM_STR);
        $res->bindParam(':status_cost_updated', $data['status_cost_updated'], \PDO::PARAM_STR);
        $res->bindParam(':status_to_monitor', $data['status_to_monitor'], \PDO::PARAM_STR);
        $res->bindParam(':days_to_close_by_inactivity', $data['days_to_close_by_inactivity'], \PDO::PARAM_INT);
        $res->bindParam(':status_out_inactivity', $data['status_out_inactivity'], \PDO::PARAM_STR);
        $res->bindParam(':only_weekdays_to_count_inactivity', $data['only_weekdays_to_count_inactivity'], \PDO::PARAM_STR);
        $res->bindParam(':default_inactivity_automatic_rate', $data['default_inactivity_automatic_rate'], \PDO::PARAM_STR);
        $res->execute();

        $data['success'] = true; 
        $data['message'] = trans('MSG_SUCCESS_CONFIG');

        $_SESSION['s_formatBarMural'] = ((strpos($data['formatBar'], '%mural%')) ? 1 : 0);
        $_SESSION['s_formatBarOco'] = ((strpos($data['formatBar'], '%oco%')) ? 1 : 0);
        $_SESSION['s_date_format'] = $data['date_format'];
        $_SESSION['s_allow_reopen'] = $data['allow_reopen'];
        $_SESSION['s_language'] = $data['lang_file'];
        $_SESSION['s_wt_areas'] = $data['worktime_area_reference'];

        $sql = "UPDATE configusercall SET 
				conf_user_opencall = :conf_user_opencall,
				conf_ownarea = :conf_ownarea, 
				conf_scr_auto_client = :conf_scr_auto_client,
                conf_scr_msg = :conf_scr_msg 
                WHERE conf_cod = 1 ";
        
        try {

            $res = $conn->prepare($sql);
            $res->bindParam(':conf_user_opencall', $data['allow_self_register'], \PDO::PARAM_INT);
            $res->bindParam(':conf_ownarea', $data['self_register_area'], \PDO::PARAM_INT);
            $res->bindParam(':conf_scr_auto_client', $data['self_register_client'], \PDO::PARAM_INT);
            $res->bindParam(':conf_scr_msg', $data['msg'], \PDO::PARAM_STR);
            $res->execute();
        }
        catch (\Exception $e) {
            logDatabaseError($e, __METHOD__);
        }
        

        /* Configurações extras - a partir da versão 6 todas as novas configurações serão gravadas em config_keys */
        $dataConfigKeys = [];
        $dataConfigKeys['SHOW_DEPRECATED'] = $data['show_deprecated'];
        $dataConfigKeys['ALLOW_BASIC_USERS_REQUEST_AS_OTHERS'] = $data['basic_users_can_request_as_others'];
        $dataConfigKeys['ALLOW_TICKETS_DELEGATION'] = $data['allow_tickets_delegation'];
        $dataConfigKeys['MAX_AMOUNT_BATCH_ASSETS_RECORD'] = $data['max_amount_batch_assets_record'];
        $dataConfigKeys['ALLOW_USER_GET_ASSETS_BTW_CLIENTS'] = $data['allow_assets_btw_clients'];
        $dataConfigKeys['ALLOW_ONLY_OPS_GET_ASSETS_BTW_CLIENTS'] = $data['allow_only_ops_assets_btw_clients'];
        $dataConfigKeys['TICKET_DESCRIPTION_POS'] = $data['description_position'];
        $dataConfigKeys['ASSETS_AUTO_DEPARTMENT'] = $data['assets_auto_department'];

        $configKeysErrors = [];
        /* Atualização da configuração geral */
        foreach ($dataConfigKeys as $key => $value) {
            
            if (!setConfigValue($conn, $key, $value)) {
                $configKeysErrors[] = $key;
            }
        }

        
    } catch (\Exception $e) {
        logDatabaseError($e, __METHOD__);
        $data = [];
        $data['success'] = false; 
        $data['message'] = trans('MSG_ERR_SAVE_RECORD'); // . $exception;
        $_SESSION['flash'] = message('danger', '', $data['message'], '');
        echo json_encode($data);
        return false;
    }

} 

if (!empty($exception) || !empty($configKeysErrors)) {
    $exception .= "<hr>" . implode("<hr>", $configKeysErrors);
    $data['message'] = $data['message'] . "<hr>" . $exception;
}

$_SESSION['flash'] = message('success', '', $data['message'], '');
echo json_encode($data);
return false;
