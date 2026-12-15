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

use includes\classes\ConnectPDO;

$conn = ConnectPDO::getInstance();

use includes\classes\AuthNew;
$auth = new AuthNew($_SESSION['s_logado'], $_SESSION['s_nivel'], 2, null, 'OR', 2);

$post = $_POST;

$config = getConfig($conn);

/* Para manter a compatibilidade com versões antigas */
$table = "equipxpieces";
$sqlTest = "SELECT * FROM {$table}";
try {
    $res = $conn->prepare($sqlTest);
    $res->execute();
}
catch (\Exception $e) {
    logDatabaseError($e, __METHOD__);
    $table = "equipXpieces";
}

$now = date('Y-m-d H:i:s');
$exception = "";
$screenNotification = "";
$data = [];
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
$data['csrf_session_key'] = (isset($post['csrf_session_key']) ? $post['csrf_session_key'] : "");

$data['type'] = treatArrayKeyValue($post, 'type', 'int');
$data['model_full'] = treatArrayKeyValue($post, 'model_full', 'int');
$data['serial_number'] = treatArrayKeyValue($post, 'serial_number');
$data['part_number'] = treatArrayKeyValue($post, 'part_number');
$data['asset_unit'] = treatArrayKeyValue($post, 'asset_unit', 'int');
$data['asset_tag'] = treatArrayKeyValue($post, 'asset_tag');

$data['department'] = treatArrayKeyValue($post, 'department', 'int');
$data['old_department'] = treatArrayKeyValue($post, 'old_department', 'int');


$data['cost_center'] = treatArrayKeyValue($post, 'cost_center', 'int');

$data['purchase_date'] = treatArrayKeyValue($post, 'purchase_date');
$data['purchase_date'] = (!empty($data['purchase_date']) ? dateDB($data['purchase_date']) : null);


$data['supplier'] = treatArrayKeyValue($post, 'supplier', 'int');
$data['invoice_number'] = treatArrayKeyValue($post, 'invoice_number');

$data['price'] = (isset($post['price']) && $post['price'] != "0,00" ? noHtml($post['price']) : null);
$data['price'] = (!empty($data['price']) ? priceDB($data['price']) : $data['price']);

$data['time_of_warranty'] = treatArrayKeyValue($post, 'time_of_warranty', 'int');
$data['assistance'] = treatArrayKeyValue($post, 'assistance', 'int');
$data['warranty_type'] = treatArrayKeyValue($post, 'warranty_type', 'int');
$data['condition'] = treatArrayKeyValue($post, 'condition', 'int');
$data['additional_info'] = treatArrayKeyValue($post, 'additional_info');
$data['in_equipment'] = (isset($post['in_equipment']) ? ($post['in_equipment'] == "yes" ? 1 : 0) : 0);
$data['equipment_unit'] = treatArrayKeyValue($post, 'equipment_unit', 'int');
$data['old_equipment_unit'] = treatArrayKeyValue($post, 'old_equipment_unit', 'int');
$data['equipment_tag'] = treatArrayKeyValue($post, 'equipment_tag');
$data['old_equipment_tag'] = treatArrayKeyValue($post, 'old_equipment_tag');


$equipment_info = [];
$equipment_department = "";
/* Se estiver vinculado a algum equipamento então altero a localizaçao para a localização do equipamento */
if (!empty($data['equipment_tag']) && !empty($data['equipment_unit'])) {
    $equipment_info = getEquipmentInfo($conn, $data['equipment_unit'], $data['equipment_tag']);

    if (empty($equipment_info)) {
        $data['success'] = false; 
        $data['message'] = message('warning', '', trans('RELATED_EQUIPMENT_NOT_REGISTERED'), '');
        echo json_encode($data);
        return false;
    }
    
    $equipment_department = $equipment_info['comp_local'];
    $data['department'] = $equipment_department;
}


$data['record_change'] = ($data['old_equipment_tag'] != $data['equipment_tag'] || $data['old_equipment_unit'] != $data['equipment_unit'] || $data['old_department'] != $data['department'] ? true : false);


/* Checagem de preenchimento dos campos obrigatórios*/
if ($data['action'] == "new" || $data['action'] == "edit") {

    if (empty($data['type'])) {
        $data['success'] = false; 
        $data['field_id'] = "type";
    } elseif (empty($data['model_full'])) {
        $data['success'] = false; 
        $data['field_id'] = "model_full";
    } elseif (empty($data['department']) && $data['in_equipment'] == 0) {
        $data['success'] = false; 
        $data['field_id'] = "department";
    } elseif (empty($data['condition'])) {
        $data['success'] = false; 
        $data['field_id'] = "condition";
    } 

    if ($data['success'] == false) {
        $data['message'] = message('warning', '', trans('MSG_EMPTY_DATA'), '');
        echo json_encode($data);
        return false;
    }

    if (!empty($data['asset_tag']) && strpos($data['asset_tag'], " ")) {
        $data['success'] = false; 
        $data['field_id'] = "asset_tag";

        $data['message'] = message('warning', '', trans('MSG_ERROR_WRONG_FORMATTED'), '');
        echo json_encode($data);
        return false;
    }


    if ($data['price'] != "" && !filter_var($data['price'], FILTER_VALIDATE_FLOAT)) {
        $data['success'] = false; 
        $data['field_id'] = "price";
        $data['message'] = message('warning', '', trans('MSG_ERROR_WRONG_FORMATTED'), '');
        echo json_encode($data);
        return false;
    }

    if ($data['in_equipment'] == 1) {
        if ($data['equipment_unit'] == "") {
            $data['success'] = false; 
            $data['field_id'] = "equipment_unit";
        } elseif ($data['equipment_tag'] == "") {
            $data['success'] = false; 
            $data['field_id'] = "equipment_tag";
        }
    }

    if ($data['success'] == false) {
        $data['message'] = message('warning', '', trans('MSG_EMPTY_DATA'), '');
        echo json_encode($data);
        return false;
    }
}


/* Processamento */
if ($data['action'] == "new") {

    if (!empty($data['asset_tag']) && !empty($data['asset_unit'])) {
        $sql = "SELECT * FROM estoque WHERE estoq_tag_inv = :asset_tag AND 
					estoq_tag_inst = :asset_unit ";
        $res = $conn->prepare($sql);
        $res->bindParam(':asset_tag', $data['asset_tag'], \PDO::PARAM_STR);
        $res->bindParam(':asset_unit', $data['asset_unit'], \PDO::PARAM_INT);
        $res->execute();
        if ($res->rowCount()) {
            $data['success'] = false; 
            $data['field_id'] = "asset_tag";
            $data['message'] = message('warning', '', trans('MSG_RECORD_EXISTS_WITH_THIS_TAG'), '');
            echo json_encode($data);
            return false;
        }
    }

    if (!empty($data['asset_tag']) && !empty($data['asset_unit'])) {
        $sql = "SELECT * FROM equipamentos WHERE comp_inv = :asset_tag AND 
					comp_inst = :asset_unit ";
        $res = $conn->prepare($sql);
        $res->bindParam(':asset_tag', $data['asset_tag'], \PDO::PARAM_STR);
        $res->bindParam(':asset_unit', $data['asset_unit'], \PDO::PARAM_INT);
        $res->execute();
        if ($res->rowCount()) {
            $data['success'] = false; 
            $data['field_id'] = "asset_tag";
            $data['message'] = message('warning', '', trans('MSG_RECORD_EXISTS_WITH_THIS_TAG'), '');
            echo json_encode($data);
            return false;
        }
    }
    
    /* Verificação de CSRF */
    if (!csrf_verify($post, $data['csrf_session_key'])) {
        $data['success'] = false; 
        $data['message'] = message('warning', 'Ooops!', trans('FORM_ALREADY_SENT'),'');
        echo json_encode($data);
        return false;
    }

	$sql = "INSERT INTO estoque 
        (
            estoq_tipo, estoq_desc, estoq_local, estoq_sn, estoq_tag_inv, estoq_tag_inst, 
            estoq_nf, estoq_warranty, estoq_value, estoq_situac, estoq_data_compra, 
            estoq_ccusto, estoq_vendor, estoq_partnumber, estoq_comentario, estoq_assist, estoq_warranty_type
        )
		VALUES 
        (
            :type,
            :model_full,
            :department,
            :serial_number,
            :asset_tag,
            :asset_unit,
            :invoice_number,
            :time_of_warranty,
            :price,
            :condition,
            :purchase_date,
            :cost_center,
            :supplier,
            :part_number,
            :additional_info,
            :assistance,
            :warranty_type
        )";
		
    try {
        $res = $conn->prepare($sql);
        $res->bindParam(':type', $data['type'], \PDO::PARAM_INT);
        $res->bindParam(':model_full', $data['model_full'], \PDO::PARAM_INT);
        $res->bindParam(':department', $data['department'], \PDO::PARAM_INT);
        $res->bindParam(':serial_number', $data['serial_number'], \PDO::PARAM_STR);
        $res->bindParam(':asset_tag', $data['asset_tag'], \PDO::PARAM_STR);
        $res->bindParam(':asset_unit', $data['asset_unit'], \PDO::PARAM_INT);
        $res->bindParam(':invoice_number', $data['invoice_number'], \PDO::PARAM_STR);
        $res->bindParam(':time_of_warranty', $data['time_of_warranty'], \PDO::PARAM_INT);
        $res->bindParam(':price', $data['price']);
        $res->bindParam(':condition', $data['condition'], \PDO::PARAM_INT);
        $res->bindParam(':purchase_date', $data['purchase_date'], \PDO::PARAM_STR);
        $res->bindParam(':cost_center', $data['cost_center'], \PDO::PARAM_INT);
        $res->bindParam(':supplier', $data['supplier'], \PDO::PARAM_INT);
        $res->bindParam(':part_number', $data['part_number'], \PDO::PARAM_STR);
        $res->bindParam(':additional_info', $data['additional_info'], \PDO::PARAM_STR);
        $res->bindParam(':assistance', $data['assistance'], \PDO::PARAM_INT);
        $res->bindParam(':warranty_type', $data['warranty_type'], \PDO::PARAM_INT);
        $res->execute();

        $data['success'] = true; 

        $data['estoque_id'] = $conn->lastInsertId();
        $data['cod'] = $data['estoque_id'];

        if ($data['in_equipment'] == 1) {

            $sql = "INSERT INTO {$table} (eqp_piece_id, eqp_equip_inv, eqp_equip_inst)
                    VALUES 
                    ( 
                        :estoque_id,
                        :equipment_tag,
                        :equipment_unit
                    )";
            try {
                $res = $conn->prepare($sql);
                $res->bindParam(':estoque_id', $data['estoque_id'], \PDO::PARAM_INT);
                $res->bindParam(':equipment_tag', $data['equipment_tag'], \PDO::PARAM_STR);
                $res->bindParam(':equipment_unit', $data['equipment_unit'], \PDO::PARAM_INT);
                $res->execute();
            }
            catch (\Exception $e) {
                logDatabaseError($e, __METHOD__);
                $exception .= "<hr>" . $e->getMessage();
            }
        } 

        $sql = "INSERT INTO hist_pieces 
                (
                    hp_piece_id, hp_piece_local, hp_comp_inv, 
                    hp_comp_inst, hp_uid, hp_date
                )
                VALUES 
                (
                    :estoque_id
                    :department
                    :equipment_tag
                    :equipment_unit
                    :s_uid
                    :date
                )";
        try {
            $res = $conn->prepare($sql);
            $res->bindParam(':estoque_id', $data['estoque_id'], \PDO::PARAM_INT);
            $res->bindParam(':department', $data['department'], \PDO::PARAM_INT);
            $res->bindParam(':equipment_tag', $data['equipment_tag'], \PDO::PARAM_STR);
            $res->bindParam(':equipment_unit', $data['equipment_unit'], \PDO::PARAM_INT);
            $res->bindParam(':s_uid', $_SESSION['s_uid'], \PDO::PARAM_INT);
            $res->bindParam(':date', $now, \PDO::PARAM_STR);
            $res->execute();
        }
        catch (\Exception $e) {
            logDatabaseError($e, __METHOD__);
            $exception .= "<hr>" . $e->getMessage();
        }

        $data['message'] = trans('MSG_SUCCESS_INSERT');
        
    } catch (\Exception $e) {
        logDatabaseError($e, __METHOD__);
        $data['success'] = false; 
        $data['message'] = trans('MSG_ERR_SAVE_RECORD');
        $_SESSION['flash'] = message('danger', '', $data['message'], '');
        echo json_encode($data);
        return false;
    }

} elseif ($data['action'] == 'edit') {

    if (!empty($data['asset_tag']) && !empty($data['asset_unit'])) {
        $sql = "SELECT * FROM estoque WHERE estoq_tag_inv = :asset_tag AND 
					estoq_tag_inst = :asset_unit AND estoq_cod <> :cod ";
        $res = $conn->prepare($sql);
        $res->bindParam(':asset_tag', $data['asset_tag'], \PDO::PARAM_STR);
        $res->bindParam(':asset_unit', $data['asset_unit'], \PDO::PARAM_INT);
        $res->bindParam(':cod', $data['cod'], \PDO::PARAM_INT);
        $res->execute();
        if ($res->rowCount()) {
            $data['success'] = false; 
            $data['field_id'] = "asset_tag";
            $data['message'] = message('warning', '', trans('MSG_RECORD_EXISTS_WITH_THIS_TAG'), '');
            echo json_encode($data);
            return false;
        }
    }

    if (!empty($data['asset_tag']) && !empty($data['asset_unit'])) {
        $sql = "SELECT * FROM equipamentos WHERE comp_inv = :asset_tag AND 
					comp_inst = :asset_unit ";
        $res = $conn->prepare($sql);
        $res->bindParam(':asset_tag', $data['asset_tag'], \PDO::PARAM_STR);
        $res->bindParam(':asset_unit', $data['asset_unit'], \PDO::PARAM_INT);
        $res->execute();
        if ($res->rowCount()) {
            $data['success'] = false; 
            $data['field_id'] = "asset_tag";
            $data['message'] = message('warning', '', trans('MSG_RECORD_EXISTS_WITH_THIS_TAG'), '');
            echo json_encode($data);
            return false;
        }
    }

    if (!csrf_verify($post, $data['csrf_session_key'])) {
        $data['success'] = false; 
        $data['message'] = message('warning', 'Ooops!', trans('FORM_ALREADY_SENT'),'');
    
        echo json_encode($data);
        return false;
    }

    $sql = "UPDATE estoque SET 
                estoq_tipo = :type, 
                estoq_desc = :model_full, 
                estoq_sn = :serial_number, 
                estoq_local = :department, 
                estoq_tag_inst = :asset_unit, 
                estoq_tag_inv = :asset_tag, 
                estoq_partnumber = :part_number, 
                estoq_vendor = :supplier, 
                estoq_nf = :invoice_number, 
                estoq_value = :price, 
                estoq_data_compra = :purchase_date, 
                estoq_warranty = :time_of_warranty, 
                estoq_ccusto = :cost_center, 
                estoq_situac = :condition, 
                estoq_comentario = :additional_info, 
                estoq_assist = :assistance, 
                estoq_warranty_type = :warranty_type
                
            WHERE 
                estoq_cod = :cod ";
            
    try {

        $res = $conn->prepare($sql);
        $res->bindParam(':type', $data['type'], \PDO::PARAM_INT);
        $res->bindParam(':model_full', $data['model_full'], \PDO::PARAM_INT);
        $res->bindParam(':serial_number', $data['serial_number'], \PDO::PARAM_STR);
        $res->bindParam(':department', $data['department'], \PDO::PARAM_INT);
        $res->bindParam(':asset_unit', $data['asset_unit'], \PDO::PARAM_INT);
        $res->bindParam(':asset_tag', $data['asset_tag'], \PDO::PARAM_STR);
        $res->bindParam(':part_number', $data['part_number'], \PDO::PARAM_STR);
        $res->bindParam(':supplier', $data['supplier'], \PDO::PARAM_INT);
        $res->bindParam(':invoice_number', $data['invoice_number'], \PDO::PARAM_STR);
        $res->bindParam(':price', $data['price']);
        $res->bindParam(':purchase_date', $data['purchase_date'], \PDO::PARAM_STR);
        $res->bindParam(':time_of_warranty', $data['time_of_warranty'], \PDO::PARAM_INT);
        $res->bindParam(':cost_center', $data['cost_center'], \PDO::PARAM_INT);
        $res->bindParam(':condition', $data['condition'], \PDO::PARAM_INT);
        $res->bindParam(':additional_info', $data['additional_info'], \PDO::PARAM_STR);
        $res->bindParam(':assistance', $data['assistance'], \PDO::PARAM_INT);
        $res->bindParam(':warranty_type', $data['warranty_type'], \PDO::PARAM_INT);
        $res->bindParam(':cod', $data['cod'], \PDO::PARAM_STR);
        $res->execute();

        $data['success'] = true; 

        if ($data['in_equipment'] == 1) {

            $sqlExists = "SELECT * FROM {$table} WHERE eqp_piece_id = :cod ";
            $resExists = $conn->prepare($sqlExists);
            $resExists->bindParam(':cod', $data['cod'], \PDO::PARAM_INT);
            $resExists->execute();
            $achou = $resExists->rowCount();
            
            if (!$achou) {
                $sql = "INSERT INTO {$table} (eqp_piece_id, eqp_equip_inv, eqp_equip_inst)
                    VALUES 
                    ( 
                        :cod, :equipment_tag, :equipment_unit
                    )";
            } else {
                $sql = "UPDATE {$table} SET 
                            eqp_equip_inv = :equipment_tag,
                            eqp_equip_inst = :equipment_unit
                        WHERE eqp_piece_id = :cod ";
            }
            try {
                $res = $conn->prepare($sql);
                $res->bindParam(':cod', $data['cod'], \PDO::PARAM_INT);
                $res->bindParam(':equipment_tag', $data['equipment_tag'], \PDO::PARAM_STR);
                $res->bindParam(':equipment_unit', $data['equipment_unit'], \PDO::PARAM_INT);
                $res->execute();
            }
            catch (\Exception $e) {
                logDatabaseError($e, __METHOD__);
                $exception .= "<hr>" . $e->getMessage();
            }
            
        } else {
            /* Se existir, exclui o vinculo com o equipamento */
            $sql = "DELETE FROM {$table} WHERE eqp_piece_id = :cod ";
            try {
                $res = $conn->prepare($sql);
                $res->bindParam(':cod', $data['cod'], \PDO::PARAM_INT);
                $res->execute();
            }
            catch (\Exception $e) {
                logDatabaseError($e, __METHOD__);
                $exception .= "<hr>" . $e->getMessage();
            }
        }

        if ($data['record_change']) {
            $sql = "INSERT INTO hist_pieces 
                (
                    hp_piece_id, hp_piece_local, hp_comp_inv, 
                    hp_comp_inst, hp_uid, hp_date
                )
                VALUES 
                (
                    :cod, :department, :equipment_tag, 
                    :equipment_unit, :s_uid, :date
                )";
            try {
                $res = $conn->prepare($sql);
                $res->bindParam(':cod', $data['cod'], \PDO::PARAM_INT);
                $res->bindParam(':department', $data['department'], \PDO::PARAM_INT);
                $res->bindParam(':equipment_tag', $data['equipment_tag'], \PDO::PARAM_STR);
                $res->bindParam(':equipment_unit', $data['equipment_unit'], \PDO::PARAM_INT);
                $res->bindParam(':s_uid', $_SESSION['s_uid'], \PDO::PARAM_INT);
                $res->bindParam(':date', $now, \PDO::PARAM_STR);
                $res->execute();
                
            }
            catch (\Exception $e) {
                logDatabaseError($e, __METHOD__);
                $exception .= "<hr>" . $e->getMessage();
            }
        }

        $data['message'] = trans('MSG_SUCCESS_EDIT');

    } catch (\Exception $e) {
        logDatabaseError($e, __METHOD__);
        $data['success'] = false; 
        $data['message'] = trans('MSG_ERR_DATA_UPDATE');
        $_SESSION['flash'] = message('danger', 'Ooops!', $data['message'], '');
        echo json_encode($data);
        return false;
    }
} elseif ($data['action'] == 'delete') {


    /* Confere se há impedimentos para excluir o registro */

    /* Preciso verificar os impedimentos */
    $sql = "SELECT * FROM {$table} WHERE eqp_piece_id = :cod ";
    $res = $conn->prepare($sql);
    $res->bindParam(':cod', $data['cod'], \PDO::PARAM_INT);
    $res->execute();
    if ($res->rowCount()) {
        $data['success'] = false; 
        $data['message'] = trans('MSG_CANT_DEL');
        $_SESSION['flash'] = message('danger', '', $data['message'], '');
        echo json_encode($data);
        return false;
    }


    /* Por enquanto nenhum registro está sendo excluido - falta realizar todas as consistências antes e remover também os registros de histórico */
    $data['success'] = false; 
    $data['message'] = trans('MSG_DATA_REMOVE_NOT_IMPLEMENTED');
    $_SESSION['flash'] = message('danger', '', $data['message'], '');

    echo json_encode($data);
    return false;

    /* CSRF PROTECTION */
    $headers = getallheaders();
    $receivedToken = $headers['X-CSRF-Token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (empty($receivedToken) || $receivedToken !== $_SESSION['csrf_token_ajax']) {
        $data = [];
        $data['success'] = false; 
        $data['message'] = message('warning', 'Ooops!', trans('FORM_ALREADY_SENT'),'');

        echo json_encode($data);
        return false;
    }


    /* Sem restrições para excluir o registro */
    $sql = "DELETE FROM estoque WHERE estoq_cod = '" . $data['cod'] . "'";

    try {
        $conn->exec($sql);
        $data['success'] = true; 
        $data['message'] = trans('OK_DEL');

        $_SESSION['flash'] = message('success', '', $data['message'], '');
        echo json_encode($data);
        return false;
    } catch (\Exception $e) {
        $exception .= "<hr>" . $e->getMessage() . "<hr>";
        $data['success'] = false; 
        $data['message'] = trans('MSG_ERR_DATA_REMOVE');
        $_SESSION['flash'] = message('danger', '', $data['message'], '');
        echo json_encode($data);
        return false;
    }
}



$_SESSION['flash'] = message('success', '', $data['message'], '');
echo json_encode($data);
return false;