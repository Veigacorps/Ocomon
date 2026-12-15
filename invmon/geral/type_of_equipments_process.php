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
if ($_SESSION['s_logado'] != 1 || ($_SESSION['s_nivel'] > 2)) {
    return;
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

$post = $_POST;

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

$data['type_name'] = treatArrayKeyValue($post, 'type_name');
$data['tipo_categoria'] = treatArrayKeyValue($post, 'tipo_categoria', 'int');
$data['can_be_product'] = (isset($post['can_be_product']) ? ($post['can_be_product'] == "yes" ? 1 : 0) : 0);
$data['is_digital'] = (isset($post['is_digital']) ? ($post['is_digital'] == "yes" ? 1 : 0) : 0);

/* Gravar em assets_types_part_of */
$data['is_part_of'] = (isset($post['is_part_of']) && !empty(array_filter($post['is_part_of'])) ? array_map('intval',$post['is_part_of']) : []);
$data['has_parts_of'] = (isset($post['has_parts_of']) && !empty(array_filter($post['has_parts_of'])) ? array_map('intval',$post['has_parts_of']) : []);

/* Gravar em profiles_x_assets_types */
$data['profile_id'] = treatArrayKeyValue($post, 'profile_id', 'int');


/* Validações */
if ($data['action'] == "new" || $data['action'] == "edit") {

    if (empty($data['type_name'])) {
        $data['success'] = false; 
        $data['field_id'] = "type_name";
    } elseif (empty($data['tipo_categoria'])) {
        $data['success'] = false; 
        $data['field_id'] = "tipo_categoria";
    }

    if ($data['success'] == false) {
        $data['message'] = message('warning', 'Ooops!', trans('MSG_EMPTY_DATA'),'');
        echo json_encode($data);
        return false;
    }
}

if ($data['action'] == 'new') {

    /* verifica se um registro com esse nome já existe */
    $sql = "SELECT tipo_cod FROM tipo_equip WHERE tipo_nome = :type_name ";
    $res = $conn->prepare($sql);
    $res->bindParam(':type_name', $data['type_name'], PDO::PARAM_STR);
    $res->execute();
    if ($res->rowCount()) {
        $data['success'] = false; 
        $data['field_id'] = "type_name";
        $data['message'] = message('warning', '', trans('MSG_RECORD_EXISTS'), '');
        echo json_encode($data);
        return false;
    }


    if (!csrf_verify($post, $data['csrf_session_key'])) {
        $data['success'] = false; 
        $data['message'] = message('warning', 'Ooops!', trans('FORM_ALREADY_SENT'),'');
    
        echo json_encode($data);
        return false;
    }

    $sql = "INSERT INTO tipo_equip 
        (
            tipo_nome, 
            tipo_categoria,
            can_be_product,
            is_digital
        ) 
        VALUES 
        (
            :type_name,
            :tipo_categoria,
            :can_be_product,
            :is_digital
        )";

    try {
        $res = $conn->prepare($sql);
        $res->bindParam(':type_name', $data['type_name'], PDO::PARAM_STR);
        $res->bindParam(':tipo_categoria', $data['tipo_categoria'], PDO::PARAM_INT);
        $res->bindParam(':can_be_product', $data['can_be_product'], PDO::PARAM_INT);
        $res->bindParam(':is_digital', $data['is_digital'], PDO::PARAM_INT);
        $res->execute();
    
        $data['success'] = true; 

        $data['cod'] = $conn->lastInsertId();

        if (!empty($data['profile_id'])) {
            
            $sql = "INSERT INTO profiles_x_assets_types 
                (
                    profile_id, 
                    asset_type_id
                ) 
                VALUES 
                (
                    :profile_id,
                    :cod
                )";

            try {
                $res = $conn->prepare($sql);
                $res->bindParam(':profile_id', $data['profile_id'], PDO::PARAM_INT);
                $res->bindParam(':cod', $data['cod'], PDO::PARAM_INT);
                $res->execute();
            }
            catch (\Exception $e) {
                logDatabaseError($e, __METHOD__);
                $exception .= "<hr>" . $e->getMessage();
            }
        }


        if (!empty($data['is_part_of'])) {
            
            foreach ($data['is_part_of'] as $parent) {
                $sql = "INSERT INTO assets_types_part_of 
                (
                    parent_id, 
                    child_id
                ) 
                VALUES 
                (
                    :parent, 
                    :cod
                )";

                try {
                    $res = $conn->prepare($sql);
                    $res->bindParam(':parent', $parent, PDO::PARAM_INT);
                    $res->bindParam(':cod', $data['cod'], PDO::PARAM_INT);
                    $res->execute();
                }
                catch (\Exception $e) {
                    logDatabaseError($e, __METHOD__);
                    $exception .= "<hr>" . $e->getMessage();
                }
            }
        }
        
        if (!empty($data['has_parts_of'])) {
            
            foreach ($data['has_parts_of'] as $child) {
                $sql = "INSERT INTO assets_types_part_of 
                (
                    parent_id, 
                    child_id
                ) 
                VALUES 
                (
                    :cod,
                    :child 
                )";

                try {
                    $res = $conn->prepare($sql);
                    $res->bindParam(':cod', $data['cod'], PDO::PARAM_INT);
                    $res->bindParam(':child', $child, PDO::PARAM_INT);
                    $res->execute();
                }
                catch (\Exception $e) {
                    logDatabaseError($e, __METHOD__);
                    $exception .= "<hr>" . $e->getMessage();
                }
            }
        }
        
        
        
        $data['message'] = trans('MSG_SUCCESS_INSERT');
        $_SESSION['flash'] = message('success', '', $data['message'], '');
        echo json_encode($data);
        return false;
    } catch (\Exception $e) {
        logDatabaseError($e, __METHOD__);
        $exception .= "<hr>" . $e->getMessage();
        $data['success'] = false; 
        $data['message'] = trans('MSG_ERR_SAVE_RECORD');
        $_SESSION['flash'] = message('danger', '', $data['message'], '');
        echo json_encode($data);
        return false;
    }

} elseif ($data['action'] == 'edit') {

    /* verifica se um registro com esse nome já existe para outro código */
    $sql = "SELECT tipo_cod FROM tipo_equip WHERE tipo_nome = :type_name AND tipo_cod <> :cod";
    $res = $conn->prepare($sql);
    $res->bindParam(':type_name', $data['type_name'], PDO::PARAM_STR);
    $res->bindParam(':cod', $data['cod'], PDO::PARAM_INT);
    $res->execute();
    if ($res->rowCount()) {
        $data['success'] = false; 
        $data['field_id'] = "type_name";
        $data['message'] = message('warning', '', trans('MSG_RECORD_EXISTS'), '');
        echo json_encode($data);
        return false;
    }

    if (!csrf_verify($post, $data['csrf_session_key'])) {
        $data['success'] = false; 
        $data['message'] = message('warning', 'Ooops!', trans('FORM_ALREADY_SENT'),'');
    
        echo json_encode($data);
        return false;
    }

    $sql = "UPDATE tipo_equip SET 
				tipo_nome = :type_name,
				tipo_categoria = :tipo_categoria,
                can_be_product = :can_be_product,
                is_digital = :is_digital
            WHERE tipo_cod = :cod";

    try {
        $res = $conn->prepare($sql);
        $res->bindParam(':type_name', $data['type_name'], PDO::PARAM_STR);
        $res->bindParam(':tipo_categoria', $data['tipo_categoria'], PDO::PARAM_INT);
        $res->bindParam(':can_be_product', $data['can_be_product'], PDO::PARAM_INT);
        $res->bindParam(':is_digital', $data['is_digital'], PDO::PARAM_INT);
        $res->bindParam(':cod', $data['cod'], PDO::PARAM_INT);
        $res->execute();
    
        $data['success'] = true; 
        
        
        if (!empty($data['profile_id'])) {

            /* Primeiro checo se já existe o registro */
            $sql = "SELECT id 
                    FROM profiles_x_assets_types 
                    WHERE 
                        asset_type_id = :cod ";
            $res = $conn->prepare($sql);
            $res->bindParam(':cod', $data['cod'], PDO::PARAM_INT);
            $res->execute();
            if ($res->rowCount()) {
                /* Se existe faço o update */
                $sql = "UPDATE profiles_x_assets_types SET 
                            profile_id = :profile_id
                        WHERE 
                            asset_type_id = :cod ";
            } else {
                /* Se não existe realizo a inserção */
                $sql = "INSERT INTO profiles_x_assets_types 
                    (
                        profile_id, 
                        asset_type_id
                    ) 
                    VALUES 
                    (
                        :profile_id,
                        :cod
                    )";
            }

            try {
                $res = $conn->prepare($sql);
                $res->bindParam(':profile_id', $data['profile_id'], PDO::PARAM_INT);
                $res->bindParam(':cod', $data['cod'], PDO::PARAM_INT);
                $res->execute();
            }
            catch (\Exception $e) {
                logDatabaseError($e, __METHOD__);
                $exception .= "<hr>" . $e->getMessage();
            }
        } else {
            /* Deleto o registro caso exista */
            $sql = "DELETE FROM profiles_x_assets_types WHERE asset_type_id = :cod ";
            try {
                $res = $conn->prepare($sql);
                $res->bindParam(':cod', $data['cod'], PDO::PARAM_INT);
                $res->execute();
            }
            catch (\Exception $e) {
                logDatabaseError($e, __METHOD__);
                $exception .= "<hr>" . $e->getMessage();
            }
        }



        /* Tratamento dos relacionamentos entre tipos de ativos */
        $sql = "DELETE FROM assets_types_part_of WHERE child_id = :cod ";
        try {
            $res = $conn->prepare($sql);
            $res->bindParam(':cod', $data['cod'], PDO::PARAM_INT);
            $res->execute();

            /* Realizo as inserções novamente a partir do que foi informado */
            if (!empty($data['is_part_of'])) {
            
                foreach ($data['is_part_of'] as $parent) {
                    $sql = "INSERT INTO assets_types_part_of 
                    (
                        parent_id, 
                        child_id
                    ) 
                    VALUES 
                    (
                        :parent,
                        :cod
                    )";

                    try {
                        $res = $conn->prepare($sql);
                        $res->bindParam(':parent', $parent, PDO::PARAM_INT);
                        $res->bindParam(':cod', $data['cod'], PDO::PARAM_INT);
                        $res->execute();
                    }
                    catch (\Exception $e) {
                        logDatabaseError($e, __METHOD__);
                        $exception .= "<hr>" . $e->getMessage();
                    }
                }
            }
        }
        catch (\Exception $e) {
            logDatabaseError($e, __METHOD__);
            $exception .= "<hr>" . $e->getMessage();
        }
        
        


        /* Tratamento dos relacionamentos entre tipos de ativos */
        $sql = "DELETE FROM assets_types_part_of WHERE parent_id = :cod ";
        try {
            $res = $conn->prepare($sql);
            $res->bindParam(':cod', $data['cod'], PDO::PARAM_INT);
            $res->execute();
            
            /* Realizo as inserções novamente a partir do que foi informado */
            if (!empty($data['has_parts_of'])) {
            
                foreach ($data['has_parts_of'] as $child) {
                    $sql = "INSERT INTO assets_types_part_of 
                    (
                        parent_id, 
                        child_id
                    ) 
                    VALUES 
                    (
                        :cod,
                        :child 
                    )";
    
                    try {
                        $res = $conn->prepare($sql);
                        $res->bindParam(':cod', $data['cod'], PDO::PARAM_INT);
                        $res->bindParam(':child', $child, PDO::PARAM_INT);
                        $res->execute();
                    }
                    catch (\Exception $e) {
                        logDatabaseError($e, __METHOD__);
                        $exception .= "<hr>" . $e->getMessage();
                    }
                }
            }
        }
        catch (\Exception $e) {
            logDatabaseError($e, __METHOD__);
            $exception .= "<hr>" . $e->getMessage();
        }


        $data['message'] = trans('MSG_SUCCESS_EDIT');
        $_SESSION['flash'] = message('success', '', $data['message'], '');
        echo json_encode($data);
        return false;
    } catch (\Exception $e) {
        logDatabaseError($e, __METHOD__);
        $exception .= "<hr>" . $e->getMessage();
        $data['success'] = false; 
        $data['message'] = trans('MSG_ERR_DATA_UPDATE');
        $_SESSION['flash'] = message('danger', '', $data['message'], '');
        echo json_encode($data);
        return false;
    }

} elseif ($data['action'] == 'delete') {

    $sqlFindPrevention = "SELECT E.*, T.* FROM equipamentos E, tipo_equip T 
                            WHERE E.comp_tipo_equip = T.tipo_cod and T.tipo_cod = :cod";
    $resFindPrevention = $conn->prepare($sqlFindPrevention);
    $resFindPrevention->bindParam(':cod', $data['cod'], \PDO::PARAM_INT);
    $resFindPrevention->execute();
    $foundPrevention = $resFindPrevention->rowCount();

    if ($foundPrevention) {
        $data['success'] = false; 
        $data['message'] = trans('MSG_CANT_DEL');
        $_SESSION['flash'] = message('danger', '', $data['message'], '');
        echo json_encode($data);
        return false;
    }

    /* Verifica sobre relacionamentos entre tipos de ativos */
    $sqlFindPrevention = "SELECT id 
                            FROM assets_types_part_of 
                            WHERE 
                                parent_id = :cod OR child_id = :cod";
    $resFindPrevention = $conn->prepare($sqlFindPrevention);
    $resFindPrevention->bindParam(':cod', $data['cod'], \PDO::PARAM_INT);
    $resFindPrevention->execute();
    $foundPrevention = $resFindPrevention->rowCount();

    if ($foundPrevention) {
        $data['success'] = false; 
        $data['message'] = trans('MSG_CANT_DEL');
        $_SESSION['flash'] = message('danger', '', $data['message'], '');
        echo json_encode($data);
        return false;
    }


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


    $sql = "DELETE FROM tipo_equip WHERE tipo_cod = :cod";

    try {
        $res = $conn->prepare($sql);
        $res->bindParam(':cod', $data['cod'], PDO::PARAM_INT);
        $res->execute();
        $data['success'] = true; 

        $sql = "DELETE FROM profiles_x_assets_types WHERE asset_type_id = :cod ";
        try {
            $res = $conn->prepare($sql);
            $res->bindParam(':cod', $data['cod'], PDO::PARAM_INT);
            $res->execute();
        }
        catch (\Exception $e) {
            logDatabaseError($e, __METHOD__);
            $exception .= "<hr>" . $e->getMessage();
        }


        $sql = "DELETE FROM assets_types_part_of WHERE child_id = :cod ";
        try {
            $res = $conn->prepare($sql);
            $res->bindParam(':cod', $data['cod'], PDO::PARAM_INT);
            $res->execute();
        }
        catch (\Exception $e) {
            logDatabaseError($e, __METHOD__);
            $exception .= "<hr>" . $e->getMessage();
        }

        $data['message'] = trans('OK_DEL');
        $_SESSION['flash'] = message('success', '', $data['message'], '');
        echo json_encode($data);
        return false;
    } catch (\Exception $e) {
        logDatabaseError($e, __METHOD__);
        $exception .= "<hr>" . $e->getMessage();
        $data['success'] = false; 
        $data['message'] = trans('MSG_ERR_DATA_REMOVE');
        $_SESSION['flash'] = message('danger', '', $data['message'], '');
        echo json_encode($data);
        return false;
    }
    
}

echo json_encode($data);