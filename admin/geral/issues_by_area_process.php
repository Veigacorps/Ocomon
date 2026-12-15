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
$screenNotification = "";
$exception = "";
$data = [];
$data['success'] = true;
$data['message'] = "";
$data['cod'] = (isset($post['cod']) ? intval($post['cod']) : "");
$data['action'] = $post['action'];
$data['field_id'] = "";

$data['area'] = treatArrayKeyValue($post, 'area', 'int');
$data['issue'] = treatArrayKeyValue($post, 'issue', 'int');


if (empty($data['area']) || empty($data['issue'])) {
    $data['success'] = false; 
    $data['field_id'] = "problema";
    $data['message'] = message('warning', 'Ooops!', trans('MSG_EMPTY_DATA'),'');
    echo json_encode($data);
    return false;
}



$exception_list = "";
$sql = "SELECT prob_not_area FROM problemas WHERE prob_id = :issue ";
try {
    $res = $conn->prepare($sql);
    $res->bindParam(':issue', $data['issue'], \PDO::PARAM_INT);
    $res->execute();
    if ($res->rowCount()) {
        if (!empty($probs_not_area = $res->fetch()['prob_not_area'])) {
            $exception_list = $probs_not_area;
        }
    }
}
catch (\Exception $e) {
    logDatabaseError($e, __METHOD__);
    $data['success'] = false; 
    $data['field_id'] = "problema";
    $data['message'] = message('warning', 'Ooops!', $exception,'');
    echo json_encode($data);
    return false;
}




if ($data['action'] == 'add_exception') {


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



    if (strlen((string)$exception_list)) 
        $exception_list .= ',';
    $exception_list .= $data['area'];

    /* Atualizando a lista de exceções */
    $sql = "UPDATE problemas SET prob_not_area = '{$exception_list}' WHERE prob_id = :issue ";
    try {
        $res = $conn->prepare($sql);
        $res->bindParam(':issue', $data['issue'], \PDO::PARAM_INT);
        $res->execute();
        $data['success'] = true; 
        $data['message'] = trans('EXCEPTION_SUCCESS_RECORDED');
        $_SESSION['flash'] = message('success', '', $data['message'], '');
        echo json_encode($data);
        return false;
    }
    catch (\Exception $e) {
        logDatabaseError($e, __METHOD__);
        $data['success'] = false; 
        $data['message'] = trans('MSG_ERR_SAVE_RECORD');
        $_SESSION['flash'] = message('danger', '', $data['message'], '');
        echo json_encode($data);
        return false;
    }


} elseif ($data['action'] == 'remove_exception') {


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


    $arrayExceptions = explode(',', $exception_list);

    //Remove element by value using unset()
    if (($key = array_search($data['area'], $arrayExceptions)) !== false){
        unset($arrayExceptions[$key]);
    }

    $newExceptionList = implode(',', $arrayExceptions);

    if (strlen($newExceptionList) == 0) {
        $newExceptionList = null;
    }


    $sql = "UPDATE problemas SET 
                prob_not_area = :newExceptionList 
            WHERE prob_id = :issue ";

    try {
        $res = $conn->prepare($sql);
        $res->bindParam(':issue', $data['issue'], \PDO::PARAM_INT);
        $res->bindParam(':newExceptionList', $newExceptionList, \PDO::PARAM_STR);
        $res->execute();
        $data['success'] = true; 
        $data['message'] = trans('EXCEPTION_SUCCESS_REMOVED');
        $_SESSION['flash'] = message('success', '', $data['message'], '');
        echo json_encode($data);
        return false;
    } catch (\Exception $e) {
        logDatabaseError($e, __METHOD__);
        $data['success'] = false; 
        $data['message'] = trans('MSG_ERR_DATA_UPDATE');
        $_SESSION['flash'] = message('danger', '', $data['message'], '');
        echo json_encode($data);
        return false;
    }

}

echo json_encode($data);