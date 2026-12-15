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

$exception = "";
$screenNotification = "";
$data = [];
$data['success'] = true;
$data['message'] = "";
$data['cod'] = (isset($post['cod']) ? intval($post['cod']) : "");
$data['action'] = $post['action'];
$data['field_id'] = "";
$data['csrf_session_key'] = (isset($post['csrf_session_key']) ? $post['csrf_session_key'] : "");

$data['cat_name'] = (isset($post['cat_name']) ? noHtml($post['cat_name']) : "");
$data['cat_description'] = treatArrayKeyValue($post, 'cat_description');
$data['cat_default_profile'] = treatArrayKeyValue($post, 'cat_default_profile', 'int');
$data['is_digital'] = (isset($post['is_digital']) ? ($post['is_digital'] == "yes" ? 1 : 0) : 0);
$data['is_product'] = (isset($post['is_product']) ? ($post['is_product'] == "yes" ? 1 : 0) : 0);
$data['bgcolor'] = (isset($post['bgcolor']) && !empty($post['bgcolor']) ? noHtml($post['bgcolor']) : '#3A4D56');
$data['textcolor'] = (isset($post['textcolor']) && !empty($post['textcolor']) ? noHtml($post['textcolor']) : '#FFFFFF');


/* Validações */
if ($data['action'] == "new" || $data['action'] == "edit") {

    if (empty($data['cat_name'])) {
        $data['success'] = false; 
        $data['field_id'] = "cat_name";
    }

    if ($data['success'] == false) {
        $data['message'] = message('warning', 'Ooops!', trans('MSG_EMPTY_DATA'),'');
        echo json_encode($data);
        return false;
    }
}


if ($data['action'] == 'new') {

    /* verifica se um registro com esse nome já existe */
    $sql = "SELECT id FROM assets_categories WHERE cat_name = :cat_name ";
    $res = $conn->prepare($sql);
    $res->bindValue(':cat_name', $data['cat_name']);
    $res->execute();
    if ($res->rowCount()) {
        $data['success'] = false; 
        $data['field_id'] = "cat_name";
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

    $sql = "INSERT INTO assets_categories 
        (
            cat_name, 
            cat_description,
            cat_default_profile,
            cat_is_digital,
            cat_is_product,
            cat_bgcolor,
            cat_textcolor
        ) 
        VALUES 
        (
           :cat_name,
           :cat_description,
           :cat_default_profile,
           :cat_is_digital,
           :cat_is_product,
           :cat_bgcolor,
           :cat_textcolor
        )";

    try {
        $res = $conn->prepare($sql);
        $res->bindValue(':cat_name', $data['cat_name']);
        $res->bindValue(':cat_description', $data['cat_description']);
        $res->bindValue(':cat_default_profile', $data['cat_default_profile']);
        $res->bindValue(':cat_is_digital', $data['is_digital']);
        $res->bindValue(':cat_is_product', $data['is_product']);
        $res->bindValue(':cat_bgcolor', $data['bgcolor']);
        $res->bindValue(':cat_textcolor', $data['textcolor']);
        $res->execute();

        $data['success'] = true; 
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
    $sql = "SELECT id FROM assets_categories WHERE cat_name = :cat_name AND id <> :cat_id ";
    $res = $conn->prepare($sql);
    $res->bindParam(':cat_name', $data['cat_name']);
    $res->bindParam(':cat_id', $data['cod']);
    $res->execute();
    if ($res->rowCount()) {
        $data['success'] = false; 
        $data['field_id'] = "cat_name";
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

    $sql = "UPDATE assets_categories SET 
				cat_name = :cat_name,
                cat_description = :cat_description,
                cat_default_profile = :cat_default_profile,
                cat_is_digital = :cat_is_digital,
                cat_is_product = :cat_is_product,
                cat_bgcolor = :cat_bgcolor,
                cat_textcolor = :cat_textcolor
            WHERE id = :cat_id ";

    try {
        $res = $conn->prepare($sql);
        $res->bindValue(':cat_name', $data['cat_name']);
        $res->bindValue(':cat_description', $data['cat_description']);
        $res->bindValue(':cat_default_profile', $data['cat_default_profile']);
        $res->bindValue(':cat_is_digital', $data['is_digital']);
        $res->bindValue(':cat_is_product', $data['is_product']);
        $res->bindValue(':cat_bgcolor', $data['bgcolor']);
        $res->bindValue(':cat_textcolor', $data['textcolor']);
        $res->bindValue(':cat_id', $data['cod']);
        $res->execute();

        $data['success'] = true; 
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

    
    $sqlFindPrevention = "SELECT * FROM tipo_equip WHERE tipo_categoria = :cod ";
    $resFindPrevention = $conn->prepare($sqlFindPrevention);
    $resFindPrevention->bindParam(':cod', $data['cod']);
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

    $sql = "DELETE FROM assets_categories WHERE id = :cod ";

    try {
        $res = $conn->prepare($sql);
        $res->bindValue(':cod', $data['cod']);
        $res->execute();
        $data['success'] = true; 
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