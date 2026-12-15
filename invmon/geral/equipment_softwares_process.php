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


$exception = "";
$screenNotification = "";
$data = [];
$data['success'] = true;
$data['message'] = "";
$data['cod'] = (isset($post['cod']) ? intval($post['cod']) : "");
$data['numero'] = (isset($post['numero']) ? intval($post['numero']) : "");
$data['action'] = $post['action'];
$data['field_id'] = "";


// var_dump($post); exit();

$data['asset_tag'] = treatArrayKeyValue($post, 'asset_tag');
$data['asset_unit'] = treatArrayKeyValue($post, 'asset_unit', 'int');
$data['software'] = treatArrayKeyValue($post, 'software', 'int');




/* Checagem de preenchimento dos campos obrigatórios*/
if ($data['action'] == "new") {

    if (empty($data['asset_tag'])) {
        $data['success'] = false; 
        $data['field_id'] = "asset_tag";
    } elseif (empty($data['asset_unit'])) {
        $data['success'] = false; 
        $data['field_id'] = "asset_unit";
    } elseif (empty($data['software'])) {
        $data['success'] = false; 
        $data['field_id'] = "software";
    } 

    if ($data['success'] == false) {
        $data['message'] = message('warning', '', trans('MSG_EMPTY_DATA'), '');
        echo json_encode($data);
        return false;
    }

}


/* Processamento */
if ($data['action'] == "new") {


    $sql = "SELECT hws_cod FROM hw_sw 
            WHERE hws_sw_cod = :software AND hws_hw_cod = :asset_tag  
            AND hws_hw_inst = :asset_unit 
    ";
    $res = $conn->prepare($sql);

    $res->bindValue(':software', $data['software'], PDO::PARAM_INT);
    $res->bindValue(':asset_tag', $data['asset_tag'], PDO::PARAM_STR);
    $res->bindValue(':asset_unit', $data['asset_unit'], PDO::PARAM_INT);

    $res->execute();

    if ($res->rowCount()) {
        $data['success'] = false; 
        $data['field_id'] = "asset_tag";
        $data['message'] = message('warning', '', trans('MSG_RECORD_EXISTS'), '');
        echo json_encode($data);
        return false;
    }

    /* Verificação de CSRF */
    if (!csrf_verify($post)) {
        $data['success'] = false; 
        $data['message'] = message('warning', 'Ooops!', trans('FORM_ALREADY_SENT'),'');
        echo json_encode($data);
        return false;
    }

	$sql = "INSERT INTO hw_sw 
        (
            hws_sw_cod, hws_hw_cod, hws_hw_inst
        )
		VALUES 
        (
            :software, :asset_tag, :asset_unit
        )";
		
    try {
        $res = $conn->prepare($sql);

        $res->bindValue(':software', $data['software'], PDO::PARAM_INT);
        $res->bindValue(':asset_tag', $data['asset_tag'], PDO::PARAM_STR);
        $res->bindValue(':asset_unit', $data['asset_unit'], PDO::PARAM_INT);

        $res->execute();
        $data['success'] = true; 
        $data['message'] = trans('MSG_SUCCESS_INSERT');
        
    } catch (\Exception $e) {
        logDatabaseError($e, __METHOD__);
        $data['success'] = false; 
        $data['message'] = trans('MSG_ERR_SAVE_RECORD');
        $_SESSION['flash'] = message('danger', '', $data['message'], '');
        echo json_encode($data);
        return false;
    }

} elseif ($data['action'] == 'load') {

    
    $sqlA = "SELECT * FROM sw_padrao ORDER BY swp_sw_cod ";
    $commitA = $conn->prepare($sqlA);
    $commitA->execute();
    foreach ($commitA->fetchall() as $rowA) {

        $sqlTemp = "SELECT * FROM hw_sw WHERE hws_sw_cod = :swp_sw_cod AND hws_hw_cod = :asset_tag AND hws_hw_inst = :asset_unit ";
        $commitTemp = $conn->prepare($sqlTemp);
        $commitTemp->bindValue(':swp_sw_cod', $rowA['swp_sw_cod'], PDO::PARAM_INT);
        $commitTemp->bindValue(':asset_tag', $data['asset_tag'], PDO::PARAM_STR);
        $commitTemp->bindValue(':asset_unit', $data['asset_unit'], PDO::PARAM_INT);
        $commitTemp->execute();
        $regs = $commitTemp->rowCount();
        if ($regs == 0) {
            $sqlB = "INSERT into hw_sw (hws_sw_cod, hws_hw_cod, hws_hw_inst) values (:swp_sw_cod, :asset_tag, :asset_unit)";
            
            try {
                $res = $conn->prepare($sqlB);

                $res->bindValue(':swp_sw_cod', $rowA['swp_sw_cod'], PDO::PARAM_INT);
                $res->bindValue(':asset_tag', $data['asset_tag'], PDO::PARAM_STR);
                $res->bindValue(':asset_unit', $data['asset_unit'], PDO::PARAM_INT);
                $res->execute();
                $data['success'] = true; 
                $data['message'] = trans('MSG_SUCCESS_INSERT');
            }
            catch (\Exception $e) {
                logDatabaseError($e, __METHOD__);
                $data['success'] = false; 
                $data['message'] = trans('MSG_PROBLEM_CAD_SOFTWARES');
                $_SESSION['flash'] = message('danger', 'Ooops!', $data['message'], '');
                echo json_encode($data);
                return false;
            }
        } else {
            $data['success'] = true; 
            $data['message'] = trans('NONE_SOFTWARE_LOAD');
        }
    }
   
} 


elseif ($data['action'] == 'reset') {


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


    $sql = "DELETE FROM hw_sw WHERE hws_hw_cod = :asset_tag AND hws_hw_inst = :asset_unit ";
	try {
        $res = $conn->prepare($sql);
        $res->bindValue(':asset_tag', $data['asset_tag'], PDO::PARAM_STR);
        $res->bindValue(':asset_unit', $data['asset_unit'], PDO::PARAM_INT);
        $res->execute();
        $data['success'] = true; 
        $data['message'] = trans('OK_DEL');

        $_SESSION['flash'] = message('success', '', $data['message'], '');
        echo json_encode($data);
        return false;
    } catch (\Exception $e) {
        logDatabaseError($e, __METHOD__);
        $exception .= "<hr>" . $e->getMessage() . "<hr>";
        $data['success'] = false; 
        $data['message'] = trans('MSG_ERR_DATA_REMOVE');
        $_SESSION['flash'] = message('danger', '', $data['message'], '');
        echo json_encode($data);
        return false;
    }
    
   
}


elseif ($data['action'] == 'delete') {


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
    $sql = "DELETE FROM hw_sw WHERE hws_cod = :cod ";

    try {
        $res = $conn->prepare($sql);
        $res->bindParam(':cod', $data['cod'], \PDO::PARAM_INT);
        $res->execute();
        $data['success'] = true; 
        $data['message'] = trans('OK_DEL');

        $_SESSION['flash'] = message('success', '', $data['message'], '');
        echo json_encode($data);
        return false;
    } catch (\Exception $e) {
        logDatabaseError($e, __METHOD__);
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