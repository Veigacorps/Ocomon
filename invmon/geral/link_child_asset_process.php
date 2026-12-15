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

$post = $_POST;

$data = [];
$data['success'] = true;
$data['message'] = "";
$exception = "";


$data['child_model'] = treatArrayKeyValue($post, 'child_model', 'int');
$data['parent_id'] = treatArrayKeyValue($post, 'parent_id', 'int');
$data['child_tag'] = treatArrayKeyValue($post, 'child_tag', 'int');

if (empty($data['child_model']) || empty($data['parent_id']) || empty($data['child_tag'])) {
    
    $data['success'] = false;
    $data['message'] = message('warning', '', trans('MSG_EMPTY_DATA'), '', '');
    $data['field_id'] = 'child_tag';
    echo json_encode($data);
    return false;
    
}

$parent_info = getEquipmentInfo($conn, null, null, $data['parent_id']);

$child_info = getEquipmentInfo($conn, $parent_info['comp_inst'], $data['child_tag']);


/* Primeiro checo se o ativo filho não é um recurso - Recursos não podem ser vinculados a outros ativos */
if (!empty($child_info) && $child_info['is_product'] == 1) {
    $data['success'] = false;
    $data['message'] = message('warning', '', trans('MSG_CANT_ASSIGN_RESOURCE'), '', '');
    $data['field_id'] = 'child_tag';
    echo json_encode($data);
    return false;
}



/* Checo se o ativo filho existe para a mesma unidade do ativo pai */
if (empty($child_info)) {
    $data['success'] = false;
    $data['message'] = message('warning', '', trans('MSG_ASSET_NOT_FOUND_IN_PARENT_UNIT'), '', '');
    $data['field_id'] = 'child_tag';
    echo json_encode($data);
    return false;
}

/* Checo se o modelo do ativo da etiqueta fornecida corresponde ao modelo da especificação informada */
if ($child_info['comp_marca'] != $data['child_model']) {
    $data['success'] = false;
    $data['message'] = message('warning', '', trans('MSG_TAG_NOT_TO_THE_MODEL'), '', '');
    $data['field_id'] = 'child_tag';
    echo json_encode($data);
    return false;
}

/* Checo se o ativo da etiqueta fornecida já não está vinculado a outro ativo */
$hasParent = assetHasParent($conn, $child_info['comp_cod']);
if ($hasParent) {
    $data['success'] = false;
    $data['message'] = message('warning', '', trans('ASSET_HAS_PARENT'), '', '');
    $data['field_id'] = 'child_tag';
    echo json_encode($data);
    return false;
}


/* Checo se o ativo da etiqueta fornecida não está alocado a um usuário - Se estiver, não poderá ser vinculado a um ativo pai */
$sql = "SELECT * FROM users_x_assets WHERE asset_id = :child_id AND is_current = 1";
try {
    $res = $conn->prepare($sql);
    $res->bindParam(':child_id', $child_info['comp_cod'], \PDO::PARAM_INT);
    $res->execute();
    if ($res->rowCount()) {
        $data['success'] = false;
        $data['message'] = message('warning', '', trans('MSG_THIS_ASSET_ASSIGNED_TO_USER'), '', '');
        $data['field_id'] = 'child_tag';
        echo json_encode($data);
        return false;
    }
} catch (\PDOException $e) {
    logDatabaseError($e, __METHOD__);
    $data['success'] = false;
    $data['message'] = message('warning', '', trans('SOME_ERROR_DONT_PROCEED'), '');
    $data['field_id'] = 'child_tag';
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


/* Não existindo nenhum restrição, realizo a vinculação */
$sql = "UPDATE assets_x_specs 
        SET
            asset_spec_tagged_id = :child_id
        WHERE 
            asset_id = :parent_id AND 
            asset_spec_id = :child_model AND
            asset_spec_tagged_id IS NULL AND
            -- necessario pois há casos de mais de uma especificacao igual e com tag nula
            id = (
                SELECT 
                    MIN(id) 
                FROM 
                    assets_x_specs 
                WHERE 
                    asset_id = :parent_id AND 
                    asset_spec_id = :child_model AND 
                    asset_spec_tagged_id IS NULL
            )
            ";
try {
    $stmt = $conn->prepare($sql);
    $stmt->bindParam(':child_id', $child_info['comp_cod']);
    $stmt->bindParam(':parent_id', $data['parent_id']);
    $stmt->bindParam(':child_model', $data['child_model']);
    $stmt->execute();


    /* Alteração do departmento do ativo filho - agora deve ser o mesmo do ativo pai */
    $sql = "UPDATE
                equipamentos
            SET
                comp_local = :parent_department
            WHERE
                comp_cod = :child_id
            ";
    try {
        $stmt = $conn->prepare($sql);
        $stmt->bindParam(':child_id', $child_info['comp_cod']);
        $stmt->bindParam(':parent_department', $parent_info['comp_local']);
        $stmt->execute();
    } catch (\Exception $e) {
        logDatabaseError($e, __METHOD__);
        $exception .= "<hr />" . trans('ERROR_UPDATING_CHILD_DEPARTMENT');
        $exception .= "<hr />" . $e->getMessage();
    }


    /* Desenvolver processo de armazenamento do histórico de mudança de localização */


} catch (PDOException $e) {
    logDatabaseError($e, __METHOD__);
    $data['success'] = false;
    $data['message'] = message('danger', 'Ooops', trans('SOME_ERROR_DONT_PROCEED'), '', '');
    echo json_encode($data);
    return false;
}



$data['message'] = trans('CHILD_SUCCESS_LINKED');
$_SESSION['flash'] = message('success', '', $data['message'], '');
echo json_encode($data);
return false;