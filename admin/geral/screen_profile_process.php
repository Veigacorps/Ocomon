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

$erro = false;
$exception = "";
$mensagem = "";
$data = [];

$data['field_client'] = (isset($post['field_client']) ? ($post['field_client'] == "yes" ? 1 : 0) : 0);
$data['field_area'] = (isset($post['field_area']) ? ($post['field_area'] == "yes" ? 1 : 0) : 0);
$data['field_issue'] = (isset($post['field_issue']) ? ($post['field_issue'] == "yes" ? 1 : 0) : 0);
$data['field_description'] = (isset($post['field_description']) ? ($post['field_description'] == "yes" ? 1 : 0) : 0);
$data['field_unit'] = (isset($post['field_unit']) ? ($post['field_unit'] == "yes" ? 1 : 0) : 0);
$data['field_tag_number'] = (isset($post['field_tag_number']) ? ($post['field_tag_number'] == "yes" ? 1 : 0) : 0);
$data['field_tag_check'] = (isset($post['field_tag_check']) ? ($post['field_tag_check'] == "yes" ? 1 : 0) : 0);
$data['field_tag_tickets'] = (isset($post['field_tag_tickets']) ? ($post['field_tag_tickets'] == "yes" ? 1 : 0) : 0);
$data['field_contact'] = (isset($post['field_contact']) ? ($post['field_contact'] == "yes" ? 1 : 0) : 0);
$data['field_contact_email'] = (isset($post['field_contact_email']) ? ($post['field_contact_email'] == "yes" ? 1 : 0) : 0);
$data['field_phone'] = (isset($post['field_phone']) ? ($post['field_phone'] == "yes" ? 1 : 0) : 0);
$data['field_department'] = (isset($post['field_department']) ? ($post['field_department'] == "yes" ? 1 : 0) : 0);
$data['field_load_department'] = (isset($post['field_load_department']) ? ($post['field_load_department'] == "yes" ? 1 : 0) : 0);
$data['field_search_dep_tags'] = (isset($post['field_search_dep_tags']) ? ($post['field_search_dep_tags'] == "yes" ? 1 : 0) : 0);
$data['field_operator'] = (isset($post['field_operator']) ? ($post['field_operator'] == "yes" ? 1 : 0) : 0);
$data['field_date'] = (isset($post['field_date']) ? ($post['field_date'] == "yes" ? 1 : 0) : 0);
$data['field_schedule'] = (isset($post['field_schedule']) ? ($post['field_schedule'] == "yes" ? 1 : 0) : 0);
$data['field_forward'] = (isset($post['field_forward']) ? ($post['field_forward'] == "yes" ? 1 : 0) : 0);
$data['field_status'] = (isset($post['field_status']) ? ($post['field_status'] == "yes" ? 1 : 0) : 0);
$data['field_replicate'] = (isset($post['field_replicate']) ? ($post['field_replicate'] == "yes" ? 1 : 0) : 0);
$data['field_attach_file'] = (isset($post['field_attach_file']) ? ($post['field_attach_file'] == "yes" ? 1 : 0) : 0);
$data['field_priority'] = (isset($post['field_priority']) ? ($post['field_priority'] == "yes" ? 1 : 0) : 0);
$data['field_send_mail'] = (isset($post['field_send_mail']) ? ($post['field_send_mail'] == "yes" ? 1 : 0) : 0);
$data['field_channel'] = (isset($post['field_channel']) ? ($post['field_channel'] == "yes" ? 1 : 0) : 0);

/* Checar se pelo menos um campo da listagem padrão foi selecionado */
$minDefaultFields = false;
foreach ($data as $key => $val) {
    if ($val == 1) {
        $minDefaultFields = true;
    }
}

$data['success'] = true;
$data['message'] = "";
$data['cod'] = treatArrayKeyValue($post, 'cod', 'int');
$data['action'] = treatArrayKeyValue($post, 'action');

$allowedActions = ["new", "edit", "delete"];
if (empty($data['action']) || !in_array($data['action'], $allowedActions)) {
    $data = [];
    $data['success'] = false; 
    $data['message'] = trans('SOME_ERROR_DONT_PROCEED');
    echo json_encode($data);
    return false;
}

$actionsWithId = ["edit", "delete"];
if (in_array($data['action'], $actionsWithId)) {
    if (empty($data['cod'])) {
        $data = [];
        $data['success'] = false; 
        $data['message'] = trans('SOME_ERROR_DONT_PROCEED');
        echo json_encode($data);
        return false;
    }
}
$data['field_id'] = "";

$data['profile_name'] = treatArrayKeyValue($post, 'profile_name');
$data['allow_user_open'] =  (isset($post['allow_user_open']) ? ($post['allow_user_open'] == "yes" ? 1 : 0) : "");
$data['is_default'] = (isset($post['is_default']) ? ($post['is_default'] == "yes" ? 1 : "") : "");
$data['area_to'] = treatArrayKeyValue($post, 'area_to', 'int');
$data['opening_message'] = treatArrayKeyValue($post, 'opening_message');
$data['field_custom_ids'] = "";
$data['field_only_edition_ids'] = "";
$data['field_user_hidden_ids'] = "";




$data['field_client_required'] = (isset($post['field_client_required']) ? ($post['field_client_required'] == "on" ? 1 : 0) : 0);
$data['field_area_required'] = (isset($post['field_area_required']) ? ($post['field_area_required'] == "on" ? 1 : 0) : 0);
$data['field_issue_required'] = (isset($post['field_issue_required']) ? ($post['field_issue_required'] == "on" ? 1 : 0) : 0);
$data['field_description_required'] = (isset($post['field_description_required']) ? ($post['field_description_required'] == "on" ? 1 : 0) : 0);
$data['field_unit_required'] = (isset($post['field_unit_required']) ? ($post['field_unit_required'] == "on" ? 1 : 0) : 0);
$data['field_tag_number_required'] = (isset($post['field_tag_number_required']) ? ($post['field_tag_number_required'] == "on" ? 1 : 0) : 0);
$data['field_contact_required'] = (isset($post['field_contact_required']) ? ($post['field_contact_required'] == "on" ? 1 : 0) : 0);
$data['field_contact_email_required'] = (isset($post['field_contact_email_required']) ? ($post['field_contact_email_required'] == "on" ? 1 : 0) : 0);
$data['field_phone_required'] = (isset($post['field_phone_required']) ? ($post['field_phone_required'] == "on" ? 1 : 0) : 0);
$data['field_department_required'] = (isset($post['field_department_required']) ? ($post['field_department_required'] == "on" ? 1 : 0) : 0);
$data['field_forward_required'] = (isset($post['field_forward_required']) ? ($post['field_forward_required'] == "on" ? 1 : 0) : 0);
$data['field_attach_file_required'] = (isset($post['field_attach_file_required']) ? ($post['field_attach_file_required'] == "on" ? 1 : 0) : 0);


/* Para inserções sobre a obrigatoriedade dos campos */
$fields_required = [
	'conf_scr_client' => $data['field_client_required'],
	'conf_scr_area' => $data['field_area_required'],
	'conf_scr_prob' => $data['field_issue_required'],
	'conf_scr_desc' => $data['field_description_required'],
	'conf_scr_unit' => $data['field_unit_required'],
	'conf_scr_tag' => $data['field_tag_number_required'],
	'conf_scr_contact' => $data['field_contact_required'],
	'conf_scr_contact_email' => $data['field_contact_email_required'],
	'conf_scr_fone' => $data['field_phone_required'],
	'conf_scr_local' => $data['field_department_required'],
	'conf_scr_foward' => $data['field_forward_required'],
	'conf_scr_upload' => $data['field_attach_file_required']
];


/* Campos personalizados - apenas ativos*/
$dataCustom = [];
$sql = "SELECT * FROM custom_fields WHERE field_table_to = 'ocorrencias' AND field_active = 1";
try {
    $res = $conn->prepare($sql);
    $res->execute();
    if ($res->rowCount()) {
        foreach ($res->fetchAll() as $cfield) {
            $dataCustom[] = $cfield;
        }
    }
}
catch (\Exception $e) {
    logDatabaseError($e, __METHOD__);
}

/* Composição dos IDs dos campos personalizados */
$fields_ids = [];
$fields_only_edition_ids = [];
$fields_user_hidden_ids = [];
if (count($dataCustom)) {
    foreach ($dataCustom as $cfield) {
        if (isset($post[$cfield['field_name']]) && $post[$cfield['field_name']] == "yes") {
            $fields_ids[] = $cfield['id'];

            if (isset($post['only_edition_' . $cfield['field_name']]) && $post['only_edition_' . $cfield['field_name']] == "on") {
                $fields_only_edition_ids[] = $cfield['id'];

                if (isset($post['hidden_' . $cfield['field_name']]) && $post['hidden_' . $cfield['field_name']] == "on") {
                    $fields_user_hidden_ids[] = $cfield['id'];
                }
            }
        }
    }
}
if (count($fields_ids)) {
    $data['field_custom_ids'] = implode(',', $fields_ids);
    $data['field_only_edition_ids'] = implode(',', $fields_only_edition_ids);
    $data['field_user_hidden_ids'] = implode(',', $fields_user_hidden_ids);
}


/* Checar se pelo menos um campo personalizado foi selecionado */
$minCustomFields = false;
if (!empty($data['field_custom_ids'])) {
    $minCustomFields = true;
}

$screenNotification = "";


/* Validações */
if ($data['action'] == "new" || $data['action'] == "edit") {

    if (empty($data['profile_name']) || empty($data['opening_message'])) {
        $fieldId = (empty($data['profile_name']) ? 'profile_name' : 'opening_message');
        $data = [];
        $data['success'] = false; 
        $data['field_id'] = $fieldId;
        $data['message'] = message('warning', 'Ooops!', trans('MSG_EMPTY_DATA'),'');
        echo json_encode($data);
        return false;
    }

    if (!$minDefaultFields && !$minCustomFields) {
        $data = [];
        $data['success'] = false; 
        $data['field_id'] = '';
        $data['message'] = message('warning', 'Ooops!', trans('AT_LEAST_FIELD'),'');
        echo json_encode($data);
        return false;
    }
}


if ($data['action'] == 'edit') {

    $sql = "SELECT conf_cod FROM configusercall WHERE conf_name = :profile_name AND 
            conf_cod <> :cod";
    $res = $conn->prepare($sql);
    $res->bindParam(':profile_name', $data['profile_name'], \PDO::PARAM_STR);
    $res->bindParam(':cod', $data['cod'], \PDO::PARAM_INT);
    $res->execute();
    if ($res->rowCount()) {
        $data = [];
        $data['success'] = false; 
        $data['field_id'] = "profile_name";
        $data['message'] = message('warning', '', trans('MSG_RECORD_EXISTS'), '');
        echo json_encode($data);
        return false;
    }

    if (!csrf_verify($post)) {
        $data = [];
        $data['success'] = false; 
        $data['message'] = message('warning', 'Ooops!', trans('FORM_ALREADY_SENT'),'');
    
        echo json_encode($data);
        return false;
    }


    $sql = "SELECT conf_cod FROM configusercall WHERE conf_is_default = 1 AND conf_cod <> :cod";
    $res = $conn->prepare($sql);
    $res->bindParam(':cod', $data['cod'], \PDO::PARAM_INT);
    $res->execute();
    if (!$res->rowCount()) {
        $data['is_default'] = 1;
    }

    if ($data['is_default'] == 1) {
        $sql = "UPDATE configusercall SET conf_is_default = NULL ";
        $conn->exec($sql);
    }
    
    $sql = "UPDATE configusercall SET 
				conf_name = :profile_name, 
				conf_user_opencall = :allow_user_open, 
                conf_is_default = :is_default,  
				conf_opentoarea = :area_to, 
                conf_scr_client = :field_client, 
                conf_scr_area = :field_area, conf_scr_prob = :field_issue, 
                conf_scr_desc = :field_description, conf_scr_unit = :field_unit, 
                conf_scr_tag = :field_tag_number, conf_scr_chktag = :field_tag_check, 
                conf_scr_chkhist = :field_tag_tickets, conf_scr_contact = :field_contact, 
                conf_scr_contact_email = :field_contact_email, 
                conf_scr_fone = :field_phone, conf_scr_local = :field_department, 
                conf_scr_btloadlocal = :field_load_department, conf_scr_searchbylocal = :field_search_dep_tags, 
                conf_scr_operator = :field_operator, conf_scr_date = :field_date,
                conf_scr_schedule = :field_schedule, 
                conf_scr_foward = :field_forward, 
                conf_scr_status = :field_status, conf_scr_replicate = :field_replicate, 
                conf_scr_upload = :field_attach_file, 
                conf_scr_mail = :field_send_mail, conf_scr_msg = :opening_message, 
                conf_scr_prior = :field_priority, 
                conf_scr_channel = :field_channel, 
                conf_scr_custom_ids = :field_custom_ids, 
                cfields_only_edition = :field_only_edition_ids, 
                cfields_user_hidden = :field_user_hidden_ids 
                WHERE conf_cod = :cod";
				
    try {
        $res = $conn->prepare($sql);
        $res->bindParam(':profile_name', $data['profile_name'], \PDO::PARAM_STR);
        $res->bindParam(':allow_user_open', $data['allow_user_open'], \PDO::PARAM_BOOL);
        $res->bindParam(':is_default', $data['is_default'], \PDO::PARAM_BOOL);
        $res->bindParam(':area_to', $data['area_to'], \PDO::PARAM_INT);
        $res->bindParam(':field_client', $data['field_client'], \PDO::PARAM_BOOL);
        $res->bindParam(':field_area', $data['field_area'], \PDO::PARAM_BOOL);
        $res->bindParam(':field_issue', $data['field_issue'], \PDO::PARAM_BOOL);
        $res->bindParam(':field_description', $data['field_description'], \PDO::PARAM_BOOL);
        $res->bindParam(':field_unit', $data['field_unit'], \PDO::PARAM_BOOL);
        $res->bindParam(':field_tag_number', $data['field_tag_number'], \PDO::PARAM_BOOL);
        $res->bindParam(':field_tag_check', $data['field_tag_check'], \PDO::PARAM_BOOL);
        $res->bindParam(':field_tag_tickets', $data['field_tag_tickets'], \PDO::PARAM_BOOL);
        $res->bindParam(':field_contact', $data['field_contact'], \PDO::PARAM_BOOL);
        $res->bindParam(':field_contact_email', $data['field_contact_email'], \PDO::PARAM_BOOL);
        $res->bindParam(':field_phone', $data['field_phone'], \PDO::PARAM_BOOL);
        $res->bindParam(':field_department', $data['field_department'], \PDO::PARAM_BOOL);
        $res->bindParam(':field_load_department', $data['field_load_department'], \PDO::PARAM_BOOL);
        $res->bindParam(':field_search_dep_tags', $data['field_search_dep_tags'], \PDO::PARAM_BOOL);
        $res->bindParam(':field_operator', $data['field_operator'], \PDO::PARAM_BOOL);
        $res->bindParam(':field_date', $data['field_date'], \PDO::PARAM_BOOL);
        $res->bindParam(':field_schedule', $data['field_schedule'], \PDO::PARAM_BOOL);
        $res->bindParam(':field_forward', $data['field_forward'], \PDO::PARAM_BOOL);
        $res->bindParam(':field_status', $data['field_status'], \PDO::PARAM_BOOL);
        $res->bindParam(':field_replicate', $data['field_replicate'], \PDO::PARAM_BOOL);
        $res->bindParam(':field_attach_file', $data['field_attach_file'], \PDO::PARAM_BOOL);
        $res->bindParam(':field_send_mail', $data['field_send_mail'], \PDO::PARAM_BOOL);
        $res->bindParam(':opening_message', $data['opening_message'], \PDO::PARAM_STR);
        $res->bindParam(':field_priority', $data['field_priority'], \PDO::PARAM_BOOL);
        $res->bindParam(':field_channel', $data['field_channel'], \PDO::PARAM_BOOL);
        $res->bindParam(':field_custom_ids', $data['field_custom_ids'], \PDO::PARAM_STR);
        $res->bindParam(':field_only_edition_ids', $data['field_only_edition_ids'], \PDO::PARAM_STR);
        $res->bindParam(':field_user_hidden_ids', $data['field_user_hidden_ids'], \PDO::PARAM_STR);
        $res->bindParam(':cod', $data['cod'], \PDO::PARAM_INT);
        $res->execute();
        $data['success'] = true; 
        $data['message'] = trans('MSG_SUCCESS_EDIT');

        $data['profile_cod'] = $data['cod'];
        /* Obrigatoriedade dos campos */
        $sql = "DELETE FROM screen_field_required WHERE profile_id = :profile_id";
        try {
            $res = $conn->prepare($sql);
            $res->bindParam(':profile_id', $data['profile_cod'], \PDO::PARAM_INT);
            $res->execute();
            /* Foreach para inserir a obrigatoriedade dos campos da tela de abertura */
            foreach ($fields_required as $field_name => $required) {
                $sql = "INSERT INTO screen_field_required 
                        (
                            profile_id, 
                            field_name,
                            field_required
                        )
                        VALUES
                        (
                            :profile_id, 
                            :field_name, 
                            :field_required
                        )
                        ";
                try {
                    $res = $conn->prepare($sql);
                    $res->bindParam(':profile_id', $data['profile_cod'], \PDO::PARAM_INT);
                    $res->bindParam(':field_name', $field_name, \PDO::PARAM_STR);
                    $res->bindParam(':field_required', $required, \PDO::PARAM_BOOL);
                    $res->execute();
                }
                catch (\Exception $e) {
                    logDatabaseError($e, __METHOD__);
                }
            }
        }
        catch (\Exception $e) {
            logDatabaseError($e, __METHOD__);
        }

        $_SESSION['flash'] = message('success', '', $data['message'], '');
        echo json_encode($data);
        return false;
    } catch (\Exception $e) {
        logDatabaseError($e, __METHOD__);
        $data = [];
        $data['success'] = false; 
        $data['message'] = trans('MSG_ERR_DATA_UPDATE');
        $_SESSION['flash'] = message('danger', '', $data['message'], '');
        echo json_encode($data);
        return false;
    }

} elseif ($data['action'] == 'new') {

    $sql = "SELECT conf_cod FROM configusercall WHERE conf_name = :profile_name";
    $res = $conn->prepare($sql);
    $res->bindParam(':profile_name', $data['profile_name'], \PDO::PARAM_STR);
    $res->execute();
    if ($res->rowCount()) {
        $data = [];
        $data['success'] = false; 
        $data['field_id'] = "profile_name";
        $data['message'] = message('warning', '', trans('MSG_RECORD_EXISTS'), '');
        echo json_encode($data);
        return false;
    }

    if (!csrf_verify($post)) {
        $data = [];
        $data['success'] = false; 
        $data['message'] = message('warning', 'Ooops!', trans('FORM_ALREADY_SENT'),'');
    
        echo json_encode($data);
        return false;
    }


    $sql = "SELECT conf_cod FROM configusercall WHERE conf_is_default = 1 ";
    $res = $conn->prepare($sql);
    $res->execute();
    if (!$res->rowCount()) {
        $data['is_default'] = 1;
    }
    
    if ($data['is_default'] == 1) {
        $sql = "UPDATE configusercall SET conf_is_default = NULL ";
        $conn->exec($sql);
    }

    $sql = "INSERT INTO configusercall 
            (
                conf_name, conf_user_opencall, conf_is_default, conf_opentoarea, conf_scr_client, conf_scr_area, conf_scr_prob, conf_scr_desc, 
                conf_scr_unit, conf_scr_tag, conf_scr_chktag, conf_scr_chkhist, conf_scr_contact, conf_scr_contact_email, 
                conf_scr_fone, 
                conf_scr_local, conf_scr_btloadlocal, conf_scr_searchbylocal, conf_scr_operator, conf_scr_date, 
                conf_scr_schedule, conf_scr_foward, conf_scr_status, conf_scr_replicate, conf_scr_upload, 
                conf_scr_mail, conf_scr_msg, conf_scr_prior, conf_scr_channel, conf_scr_custom_ids, cfields_only_edition, 
                cfields_user_hidden
            ) 
            VALUES 
            (
                :profile_name, :allow_user_open, :is_default, :area_to, :field_client, :field_area, :field_issue, :field_description, 
                :field_unit, :field_tag_number, :field_tag_check, :field_tag_tickets, :field_contact, :field_contact_email, 
                :field_phone, 
                :field_department, :field_load_department, :field_search_dep_tags, :field_operator, :field_date, 
                :field_schedule, :field_forward, :field_status, :field_replicate, :field_attach_file, 
                :field_send_mail, :opening_message, :field_priority, :field_channel, :field_custom_ids, :field_only_edition_ids, 
                :field_user_hidden_ids
            )";
    try {
        $res = $conn->prepare($sql);
        $res->bindParam(':profile_name', $data['profile_name'], \PDO::PARAM_STR);
        $res->bindParam(':allow_user_open', $data['allow_user_open'], \PDO::PARAM_BOOL);
        $res->bindParam(':is_default', $data['is_default'], \PDO::PARAM_BOOL);        
        $res->bindParam(':area_to', $data['area_to'], \PDO::PARAM_INT);
        $res->bindParam(':field_client', $data['field_client'], \PDO::PARAM_INT);
        $res->bindParam(':field_area', $data['field_area'], \PDO::PARAM_INT);
        $res->bindParam(':field_issue', $data['field_issue'], \PDO::PARAM_INT);
        $res->bindParam(':field_description', $data['field_description'], \PDO::PARAM_INT);
        $res->bindParam(':field_unit', $data['field_unit'], \PDO::PARAM_INT);
        $res->bindParam(':field_tag_number', $data['field_tag_number'], \PDO::PARAM_INT);
        $res->bindParam(':field_tag_check', $data['field_tag_check'], \PDO::PARAM_INT);
        $res->bindParam(':field_tag_tickets', $data['field_tag_tickets'], \PDO::PARAM_INT);
        $res->bindParam(':field_contact', $data['field_contact'], \PDO::PARAM_INT);
        $res->bindParam(':field_contact_email', $data['field_contact_email'], \PDO::PARAM_INT);
        $res->bindParam(':field_phone', $data['field_phone'], \PDO::PARAM_INT);
        $res->bindParam(':field_department', $data['field_department'], \PDO::PARAM_INT);
        $res->bindParam(':field_load_department', $data['field_load_department'], \PDO::PARAM_INT);
        $res->bindParam(':field_search_dep_tags', $data['field_search_dep_tags'], \PDO::PARAM_INT);
        $res->bindParam(':field_operator', $data['field_operator'], \PDO::PARAM_INT);
        $res->bindParam(':field_date', $data['field_date'], \PDO::PARAM_INT);
        $res->bindParam(':field_schedule', $data['field_schedule'], \PDO::PARAM_INT);
        $res->bindParam(':field_forward', $data['field_forward'], \PDO::PARAM_INT);
        $res->bindParam(':field_status', $data['field_status'], \PDO::PARAM_INT);
        $res->bindParam(':field_replicate', $data['field_replicate'], \PDO::PARAM_INT);
        $res->bindParam(':field_attach_file', $data['field_attach_file'], \PDO::PARAM_INT);
        $res->bindParam(':field_send_mail', $data['field_send_mail'], \PDO::PARAM_INT);
        $res->bindParam(':opening_message', $data['opening_message'], \PDO::PARAM_STR);
        $res->bindParam(':field_priority', $data['field_priority'], \PDO::PARAM_INT);
        $res->bindParam(':field_channel', $data['field_channel'], \PDO::PARAM_INT);
        $res->bindParam(':field_custom_ids', $data['field_custom_ids'], \PDO::PARAM_STR);
        $res->bindParam(':field_only_edition_ids', $data['field_only_edition_ids'], \PDO::PARAM_STR);
        $res->bindParam(':field_user_hidden_ids', $data['field_user_hidden_ids'], \PDO::PARAM_STR);
        $res->execute();
        
        $data['success'] = true; 
        $data['message'] = trans('MSG_SUCCESS_INSERT');
        
        $data['profile_cod'] = $conn->lastInsertId();
        
        /* Foreach para inserir a obrigatoriedade dos campos da tela de abertura */
        foreach ($fields_required as $field_name => $required) {
            $sql = "INSERT INTO screen_field_required 
                    (
                        profile_id, 
                        field_name,
                        field_required
                    )
                    VALUES
                    (
                       :profile_id, 
                       :field_name, 
                       :field_required
                    )
                    ";
            try {
                $res = $conn->prepare($sql);
                $res->bindParam(':profile_id', $data['profile_cod'], \PDO::PARAM_INT);
                $res->bindParam(':field_name', $field_name, \PDO::PARAM_STR);
                $res->bindParam(':field_required', $required, \PDO::PARAM_BOOL);
                $res->execute();
            }
            catch (\Exception $e) {
                logDatabaseError($e, __METHOD__);
            }
        }
        
        $_SESSION['flash'] = message('success', '', $data['message'] . $exception, '');
        echo json_encode($data);
        return false;
    } catch (\Exception $e) {
        logDatabaseError($e, __METHOD__);
        $data = [];
        $data['success'] = false; 
        $data['message'] = trans('MSG_ERR_SAVE_RECORD');
        $_SESSION['flash'] = message('danger', '', $data['message'] . $exception, '');
        echo json_encode($data);
        return false;
    }

} elseif ($data['action'] == 'delete') {


    $sql = "SELECT conf_cod FROM configusercall WHERE conf_cod = :cod AND conf_is_default = 1 ";
    $res = $conn->prepare($sql);
    $res->bindParam(':cod', $data['cod'], \PDO::PARAM_INT);
    $res->execute();
    if ($res->rowCount()) {
        $data = [];
        $data['success'] = false; 
        $data['message'] = trans('CANT_REMOVE_DEFAULT_PROFILE');
        $_SESSION['flash'] = message('danger', '', $data['message'], '');
        echo json_encode($data);
        return false;
    }
    
    
    $sql = "SELECT * FROM sistemas where sis_screen = :cod";
    $res = $conn->prepare($sql);
    $res->bindParam(':cod', $data['cod'], \PDO::PARAM_INT);
    $res->execute();
    $achou = $res->rowCount();

    if ($achou) {
        $data = [];
        $data['success'] = false; 
        $data['message'] = trans('MSG_CANT_DEL');
        $_SESSION['flash'] = message('danger', '', $data['message'], '');
        echo json_encode($data);
        return false;
    }


    $sql = "SELECT * FROM problemas where prob_profile_form = :cod";
    $res = $conn->prepare($sql);
    $res->bindParam(':cod', $data['cod'], \PDO::PARAM_INT);
    $res->execute();
    $achou = $res->rowCount();

    if ($achou) {
        $data = [];
        $data['success'] = false; 
        $data['message'] = trans('MSG_CANT_DEL');
        $_SESSION['flash'] = message('danger', '', $data['message'], '');
        echo json_encode($data);
        return false;
    }
    

    if (!csrf_verify($post)) {
        $data = [];
        $data['success'] = false; 
        $data['message'] = message('warning', 'Ooops!', trans('FORM_ALREADY_SENT'),'');
        $_SESSION['flash'] = $data['message'];
        echo json_encode($data);
        return false;
    }


    $sql =  "DELETE FROM configusercall WHERE conf_cod = :cod";

    try {
        $res = $conn->prepare($sql);
        $res->bindParam(':cod', $data['cod'], \PDO::PARAM_INT);
        $res->execute();
        
        $data['success'] = true; 
        $data['message'] = trans('OK_DEL');


        $sql = "DELETE FROM screen_field_required WHERE profile_id = :cod";
        try {
            $res = $conn->prepare($sql);
            $res->bindParam(':cod', $data['cod'], \PDO::PARAM_INT);
            $res->execute();
        }
        catch (\Exception $e) {
            logDatabaseError($e, __METHOD__);
        }


        $_SESSION['flash'] = message('success', '', $data['message'], ''); // . $exception
        echo json_encode($data);
        return false;
    } catch (\Exception $e) {
        logDatabaseError($e, __METHOD__);
        $data = [];
        $data['success'] = false; 
        $data['message'] = trans('MSG_ERR_DATA_REMOVE');
        $_SESSION['flash'] = message('danger', '', $data['message'], '');
        echo json_encode($data);
        return false;
    }
    
}

echo json_encode($data);