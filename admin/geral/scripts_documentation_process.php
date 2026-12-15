<?php require_once  __DIR__ . "/" . "../../includes/safe_session.php";
/*      Copyright 2024 Flávio Ribeiro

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
$auth = new AuthNew($_SESSION['s_logado'], $_SESSION['s_nivel'], 2);
use includes\classes\ConnectPDO;

$conn = ConnectPDO::getInstance();

$post = $_POST;




$screenNotification = "";
$exception = "";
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

$data['script_name'] = treatArrayKeyValue($post, 'script_name');
$data['enduser'] = (isset($post['enduser']) ? ($post['enduser'] == "yes" ? 1 : 0) : 0);
$data['description'] = treatArrayKeyValue($post, 'description');
$data['script_content'] = (isset($post['script_content']) ? $post['script_content'] : "");
$data['problema'] = (isset($post['problema']) && $post['problema'] != '-1' ? noHtml($post['problema']) : "");
$data['radio_prob'] = (isset($post['radio_prob']) && $post['radio_prob'] != '-1' ? noHtml($post['radio_prob']) : $data['problema']);

$data['delProb'] = (isset($post['delProb']) ? $post['delProb'] : []);

/* Validações */
if ($data['action'] == "new" || $data['action'] == "edit") {

    if (empty($data['script_name'])) {
        $data['success'] = false; 
        $data['field_id'] = 'script_name';
    } elseif (empty($data['description'])) {
        $data['success'] = false; 
        $data['field_id'] = 'description';
    } elseif (empty($data['script_content'])) {
        $data['success'] = false; 
        $data['field_id'] = 'script_content';
    } elseif (empty($data['radio_prob']) && $data['action'] == 'new') {
        $data['success'] = false; 
        $data['field_id'] = 'idProblema';
    } 

    if ($data['success'] == false) {
        $fieldId = $data['field_id'];
        $data = [];
        $data['success'] = false; 
        $data['field_id'] = $fieldId;
        $data['message'] = message('warning', 'Ooops!', trans('MSG_EMPTY_DATA'),'');
        echo json_encode($data);
        return false;
    }

}

if (!empty($data['cod'])) {
    $countCurrentIssues = count(getIssuesByScript($conn, $data['cod']));
    $countFilledIssues = (!empty($data['radio_prob']) ? 1 : 0);
    $countDeletedIssues = count($data['delProb']);

    if (($countCurrentIssues + $countFilledIssues) <= $countDeletedIssues) {
        $data = [];
        $data['success'] = false; 
        $data['field_id'] = 'idProblema';
        $data['message'] = message('warning', 'Ooops!', trans('MSG_EMPTY_DATA'),'');
        echo json_encode($data);
        return false;
    }
}

if ($data['action'] == 'new') {


    $sql = "SELECT scpt_id FROM scripts WHERE scpt_nome = :script_name";
    $res = $conn->prepare($sql);
    $res->bindParam(':script_name', $data['script_name'], \PDO::PARAM_STR);
    $res->execute();
    if ($res->rowCount()) {
        $data = [];
        $data['success'] = false; 
        $data['field_id'] = "area";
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

    $sql = "INSERT INTO 
                scripts 
                (
                    scpt_nome, 
                    scpt_desc, 
                    scpt_script, 
                    scpt_enduser 
                ) 
                VALUES 
                (
                    :script_name, 
                    :description, 
                    :script_content, 
                    :enduser
                )
    ";

    try {
        $res = $conn->prepare($sql);
        $res->bindParam(':script_name', $data['script_name'], \PDO::PARAM_STR);
        $res->bindParam(':description', $data['description'], \PDO::PARAM_STR);
        $res->bindParam(':script_content', $data['script_content'], \PDO::PARAM_STR);
        $res->bindParam(':enduser', $data['enduser'], \PDO::PARAM_INT);
        $res->execute();
        
        $script_id = $conn->lastInsertId();
        $data['success'] = true; 
        $data['message'] = trans('MSG_SUCCESS_INSERT');


        $sql = "INSERT INTO prob_x_script 
                    (
                        prscpt_prob_id, prscpt_scpt_id
                    )
                    VALUES
                    (
                       :prob_id, :script_id
                    )
        ";
        try {
            $res = $conn->prepare($sql);
            $res->bindParam(':prob_id', $data['radio_prob'], \PDO::PARAM_INT);
            $res->bindParam(':script_id', $script_id, \PDO::PARAM_INT);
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
        $data['message'] = trans('MSG_ERR_SAVE_RECORD');
        $_SESSION['flash'] = message('danger', '', $data['message'], ''); // . $exception
        echo json_encode($data);
        return false;
    }

} elseif ($data['action'] == 'edit') {


    $sql = "SELECT scpt_id FROM scripts WHERE scpt_nome = :script_name AND scpt_id <> :cod";
    $res = $conn->prepare($sql);
    $res->bindParam(':script_name', $data['script_name'], \PDO::PARAM_STR);
    $res->bindParam(':cod', $data['cod'], \PDO::PARAM_INT);
    $res->execute();
    if ($res->rowCount()) {
        $data = [];
        $data['success'] = false; 
        $data['field_id'] = "area";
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

    $sql = "UPDATE scripts SET 
                scpt_nome = :script_name, 
                scpt_desc = :description,
                scpt_script = :script_content, 
                scpt_enduser = :enduser 
            WHERE scpt_id = :cod";

    try {
        $res = $conn->prepare($sql);
        $res->bindParam(':script_name', $data['script_name'], \PDO::PARAM_STR);
        $res->bindParam(':description', $data['description'], \PDO::PARAM_STR);
        $res->bindParam(':script_content', $data['script_content'], \PDO::PARAM_STR);
        $res->bindParam(':enduser', $data['enduser'], \PDO::PARAM_INT);
        $res->bindParam(':cod', $data['cod'], \PDO::PARAM_INT);
        $res->execute();

        $data['success'] = true; 
        $data['message'] = trans('MSG_SUCCESS_EDIT');

        if (!empty($data['radio_prob'])) {
            $sql = "INSERT INTO 
                        prob_x_script 
                        (
                            prscpt_prob_id, prscpt_scpt_id
                        ) VALUES 
                        (
                            :prob_id, :script_id
                        ) 
            ";

            try {
                $res = $conn->prepare($sql);
                $res->bindParam(':prob_id', $data['radio_prob'], \PDO::PARAM_INT);
                $res->bindParam(':script_id', $data['cod'], \PDO::PARAM_INT);
                $res->execute();
            }
            catch (\Exception $e) {
                logDatabaseError($e, __METHOD__);
            }
        }

        
        if (!empty($data['delProb'])) {
            foreach ($data['delProb'] as $delProb) {
                $sqlDel = "DELETE FROM prob_x_script WHERE prscpt_id = :prscpt_id";
                try {
                    $resDel = $conn->prepare($sqlDel);
                    $resDel->bindParam(':prscpt_id', $delProb, \PDO::PARAM_INT);
                    $resDel->execute();
                }
                catch (\Exception $e) {
                    logDatabaseError($e, __METHOD__);
                }
            }
        }

        $_SESSION['flash'] = message('success', '', $data['message'], ''); // . $exception
        echo json_encode($data);
        return false;
    } catch (\Exception $e) {
        logDatabaseError($e, __METHOD__);
        $data = [];
        $data['success'] = false; 
        $data['message'] = trans('MSG_ERR_DATA_UPDATE');
        $_SESSION['flash'] = message('danger', '', $data['message']  . $exception, ''); // . $exception
        echo json_encode($data);
        return false;
    }

} elseif ($data['action'] == 'delete') {


    if (!csrf_verify($post)) {
        $data = [];
        $data['success'] = false; 
        $data['message'] = message('warning', 'Ooops!', trans('FORM_ALREADY_SENT'),'');
        $_SESSION['flash'] = $data['message'];
        echo json_encode($data);
        return false;
    }


    $sql = "DELETE FROM scripts WHERE scpt_id = :cod";

    try {
        $res = $conn->prepare($sql);
        $res->bindParam(':cod', $data['cod'], \PDO::PARAM_INT);
        $res->execute();
        
        $data['success'] = true; 
        $data['message'] = trans('OK_DEL');

        
        $sql = "DELETE FROM prob_x_script WHERE prscpt_scpt_id = :scpt_id";
        try {
            $res = $conn->prepare($sql);
            $res->bindParam(':scpt_id', $data['cod'], \PDO::PARAM_INT);
            $res->execute();
        }
        catch (\Exception $e) {
            logDatabaseError($e, __METHOD__);
        }

        $_SESSION['flash'] = message('success', '', $data['message'], '');//  . $exception
        echo json_encode($data);
        return false;
    } catch (\Exception $e) {
        logDatabaseError($e, __METHOD__);
        $data = [];
        $data['success'] = false; 
        $data['message'] = trans('MSG_ERR_DATA_REMOVE');
        $_SESSION['flash'] = message('danger', '', $data['message'], '');//  . $exception
        echo json_encode($data);
        return false;
    }
    
}

echo json_encode($data);