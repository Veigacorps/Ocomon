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
require_once __DIR__ . "/" . "../../includes/classes/ConnectPDO.php";
use includes\classes\ConnectPDO;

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

$conn = ConnectPDO::getInstance();

$post = $_POST;

$data = [];
$data['success'] = true;
$data['message'] = "";
$data['cod'] = treatArrayKeyValue($post, 'cod', 'int');
$data['action'] = treatArrayKeyValue($post, 'action');
$data['csrf_session_key'] = (isset($post['csrf_session_key']) ? noHtml($post['csrf_session_key']) : "");

$data['random'] = (isset($post['random']) ? $post['random'] : ""); /* Apenas a confirmação pelo próprio usuário utiliza o random */


$screenProfile = getScreenInfo($conn, 1); //conf_user_opencall

$allowedActions = ["delete", "autoconfirm", "adminconfirm"];
if (!in_array($data['action'], $allowedActions)) {
    $data = [];
    $data['success'] = false;
    $data['message'] = trans('INVALID_ACTION');
    echo json_encode($data);
    return false;
}

/* Se o autocadastro não estiver habilitado */
if ($data['action'] == 'autoconfirm' && !$screenProfile['conf_user_opencall']) {
    $data = [];
    $data['success'] = false;
    $data['message'] = trans('ACTION_NOT_ALLOWED');
    echo json_encode($data);
    return false;
}

$isAdmin = (isset($_SESSION['s_nivel']) && $_SESSION['s_nivel'] == 1 ? 1 : 0);
$adminActions = ["delete", "adminconfirm"];
if (!$isAdmin && in_array($data['action'], $adminActions)) {
    $data = [];
    $data['success'] = false;
    $data['message'] = trans('ACTION_NOT_ALLOWED');
    echo json_encode($data);
    return false;
}

if (in_array($data['action'], $adminActions) && empty($data['cod'])) {
    $data = [];
    $data['success'] = false;
    $data['message'] = trans('SOME_ERROR_DONT_PROCEED');
    echo json_encode($data);
    return false;
}


if ($data['action'] == "delete") {


    if (!csrf_verify($post, $data['csrf_session_key'])) {
        $data = [];
        $data['success'] = false; 
        $data['message'] = message('warning', 'Ooops!', trans('FORM_ALREADY_SENT'),'');
    
        echo json_encode($data);
        return false;
    }


    $sql = "DELETE FROM utmp_usuarios WHERE utmp_cod = :cod";
    try {
        $res = $conn->prepare($sql);
        $res->bindParam(':cod', $data['cod'], \PDO::PARAM_INT);
        $res->execute();
        $data['success'] = true; 
        $data['message'] = trans('OK_DEL');
        $_SESSION['flash'] = message('success', '', $data['message'], '');
        echo json_encode($data);
        return false;
    }
    catch (\Exception $e) {
        logDatabaseError($e, __METHOD__);
        $data = [];
        $data['success'] = false; 
        $data['message'] = trans('MSG_ERR_SAVE_RECORD');
        $_SESSION['flash'] = message('danger', '', $data['message'], '');
        echo json_encode($data);
        return false;
    }
} elseif ($data['action'] == 'autoconfirm' || $data['action'] == 'adminconfirm') {

    $term = " utmp_rand = :random ";
    if ($data['action'] == 'adminconfirm') {
        $term = " utmp_cod = :cod ";
    }

    $sql = "SELECT * FROM utmp_usuarios WHERE {$term} ";
    try {
        $res = $conn->prepare($sql);

        if ($data['action'] == 'adminconfirm') {
            $res->bindParam(':cod', $data['cod'], \PDO::PARAM_INT);
        } else {
            $res->bindParam(':random', $data['random'], \PDO::PARAM_STR);
        }

        $res->execute();
        $found = $res->rowCount();
    
        if ($found) {
    
            /** @var array $QRY */
            $qryconfig = $QRY["useropencall"];
            $execconfig = $conn->query($qryconfig);
            $rowconfig = $execconfig->fetch();
    
            $row = $res->fetch();
    
            $sqlchk = "SELECT user_id FROM usuarios WHERE login = :tmplogin";
            $reschk = $conn->prepare($sqlchk);
            $reschk->bindParam(':tmplogin', $row['utmp_login'], \PDO::PARAM_STR);
            $reschk->execute();
    
            if ($reschk->rowCount()) {
                $data['success'] = false; 
                $data['message'] = trans('USERNAME_ALREADY_EXISTS');
                $_SESSION['flash'] = message('danger', '', $data['message'], '');
                echo json_encode($data);
                return false;
            }

            if ($data['action'] == 'adminconfirm' && !csrf_verify($post, $data['csrf_session_key'])) {
                $data = [];
                $data['success'] = false; 
                $data['message'] = message('warning', 'Ooops!', trans('FORM_ALREADY_SENT'),'');
            
                echo json_encode($data);
                return false;
            }
    
            $hash = $row['utmp_hash'];
            if (empty($row['utmp_hash'])) {
                /* usuarios gerados antes da versao do 4.x */
                $hash = pass_hash($row['utmp_passwd']);
            }

            $sql = "INSERT INTO usuarios 
                (
                    user_id, user_client, login, nome, hash, data_inc, data_admis, email, fone, nivel, AREA
                ) 
                VALUES 
                (
                    null, :user_client, :login, :nome, :hash, :data_inc, :data_admis, :email, :fone, 3, :AREA
                ) ";
    
            $today = date("Y-m-d");
            
            try {
                $res = $conn->prepare($sql);
                $res->bindParam(':user_client', $rowconfig['conf_scr_auto_client'], \PDO::PARAM_INT);
                $res->bindParam(':login', $row['utmp_login'], \PDO::PARAM_STR);
                $res->bindParam(':nome', $row['utmp_nome'], \PDO::PARAM_STR);
                $res->bindParam(':hash', $hash, \PDO::PARAM_STR);
                $res->bindParam(':data_inc', $today, \PDO::PARAM_STR);
                $res->bindParam(':data_admis', $today, \PDO::PARAM_STR);
                $res->bindParam(':email', $row['utmp_email'], \PDO::PARAM_STR);
                $res->bindParam(':fone', $row['utmp_phone'], \PDO::PARAM_STR);
                $res->bindParam(':AREA', $rowconfig['conf_ownarea'], \PDO::PARAM_INT);
                $res->execute();
    
                $sqlDel = "DELETE FROM utmp_usuarios WHERE {$term} ";
                $res = $conn->prepare($sqlDel);
                if ($data['action'] == 'adminconfirm') {
                    $res->bindParam(':cod', $data['cod'], \PDO::PARAM_INT);
                } else {
                    $res->bindParam(':random', $data['random'], \PDO::PARAM_STR);
                }
                $res->execute();
    
                $data['success'] = true; 
                $data['message'] = trans('SUBSCRIPTION_CONFIRMED');
                $_SESSION['flash'] = message('success', '', $data['message'], '');
                echo json_encode($data);
                return false;
            }
            catch (\Exception $e) {
                logDatabaseError($e, __METHOD__);
                $data = [];
                $data['success'] = false; 
                $data['message'] = trans('MSG_ERR_SAVE_RECORD');
                $_SESSION['flash'] = message('danger', '', $data['message'], '');
                echo json_encode($data);
                return false;
            }
    
        } else {
            $data = [];
            $data['success'] = false; 
            $data['message'] = trans('EMAIL_CONFIRMATION_EXPIRED');
            $_SESSION['flash'] = message('danger', '', $data['message'], '');
            echo json_encode($data);
            return false;
        }
    
    } catch (\Exception $e) {
        logDatabaseError($e, __METHOD__);
        $data = [];
        $data['success'] = false; 
        $data['message'] = trans('MSG_ERR_SAVE_RECORD');
        $_SESSION['flash'] = message('danger', '', $data['message'], '');
        echo json_encode($data);
        return false;
    }


}

echo json_encode($data);