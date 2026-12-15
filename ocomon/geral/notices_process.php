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
$auth = new AuthNew($_SESSION['s_logado'], $_SESSION['s_nivel'], 2);

use includes\classes\ConnectPDO;

$conn = ConnectPDO::getInstance();

$post = $_POST;

$now = date("Y-m-d H:i:s");

$config = getConfig($conn);
$screenNotification = "";
$exception = "";
$data = [];
$data['success'] = true;
$data['message'] = "";
$data['cod'] = treatArrayKeyValue($post, 'cod', 'int');
$data['action'] = treatArrayKeyValue($post, 'action');

$allowedActions = ["new", "edit", "delete", "shown_notices"];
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


$data['title'] = treatArrayKeyValue($post, 'title');

$data['format_bar'] = hasFormatBar($config, '%mural%');

$data['notice'] = (isset($post['notice']) && !empty(getPlainText($post['notice'])) ? $post['notice'] : "");
if (!$data['format_bar']) {
    $data['notice'] = nl2br(htmlspecialchars($data['notice'], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
} else {
    $data['notice'] = sanitizeSafeHtml($data['notice']);
}



$data['type'] = treatArrayKeyValue($post, 'type');

$data['area'] = null;
if (isset($post['area']) && !empty($post['area'])) {
    $areaIN = "";
    foreach ($post['area'] as $area) {
        if (strlen((string)$areaIN)) $areaIN .= ",";
        $areaIN .= $area;
    }
    $data['area'] = $areaIN;
}

$data['expire_date'] = (isset($post['expire_date']) ? noHtml($post['expire_date']) : "");
$data['expire_date'] = (!empty($data['expire_date']) ? dateDB($data['expire_date'], 1) : "");

$data['expire_date_copy'] = (!empty($post['expire_date_copy']) ? dateDB($post['expire_date_copy'], 1) : "");

$data['is_recurrent'] = (isset($post['is_recurrent']) ? ($post['is_recurrent'] == "yes" ? 1 : 0) : 0);

$data['active_status'] = (isset($post['active_status']) ? ($post['active_status'] == "yes" ? 1 : 0) : 0);

$data['resend'] = (isset($post['resend']) ? ($post['resend'] == "yes" ? 1 : 0) : 0);
$data['author'] = (int)$_SESSION['s_uid'];


/* Validações */
if ($data['action'] == "new" || $data['action'] == "edit") {

    if (empty($data['title'])) {
        $data['success'] = false;
        $data['field_id'] = "title";
    } elseif (empty($data['notice'])) {
        $data['success'] = false;
        $data['field_id'] = "notice";
    } elseif (empty($data['type'])) {
        $data['success'] = false;
        $data['field_id'] = "type";
    } elseif (empty($data['expire_date']) && $data['action'] == "new") {
        $data['success'] = false;
        $data['field_id'] = "expire_date";
    } elseif (empty($data['expire_date']) && $data['active_status'] == 1) {
        $data['success'] = false;
        $data['field_id'] = "expire_date";
    } elseif (empty($data['expire_date']) && $data['active_status'] == 0 && !empty($data['expire_date_copy'])) {
        $data['expire_date'] = $data['expire_date_copy'];
    }

    if ($data['success'] == false) {
        $fieldId = $data['field_id'];
        $data = [];
        $data['success'] = false;
        $data['field_id'] = $fieldId;
        $data['message'] = message('warning', 'Ooops!', trans('MSG_EMPTY_DATA'), '');
        echo json_encode($data);
        return false;
    }

    if (($data['resend'] == 1) && $data['expire_date'] < date('Y-m-d')) {
        $data = [];
        $data['success'] = false;
        $data['field_id'] = "expire_date";
    }

    if ($data['success'] == false) {
        $data['success'] = false;
        $data['message'] = message('warning', 'Ooops!', trans('RESEND_NEEDS_FUTURE_EXPIRE_DATE'), '');
        echo json_encode($data);
        return false;
    }
}


if ($data['action'] == 'new') {

    if (!csrf_verify($post)) {
        $data = [];
        $data['success'] = false;
        $data['message'] = message('warning', 'Ooops!', trans('FORM_ALREADY_SENT'), '');

        echo json_encode($data);
        return false;
    }

    $data['active_status'] = 1;

    $sql = "INSERT INTO 
                avisos 
                (
                    title, 
                    avisos, 
                    data, 
                    origem, 
                    status, 
                    area, 
                    expire_date,
                    is_active, 
                    is_recurrent
                ) 
                VALUES 
                (
                    :title, 
                    :notice, 
                    :date,
                    :author, 
                    :type, 
                    :area,
                    :expire_date,
                    :active_status,
                    :is_recurrent
                )";

    try {

        $res = $conn->prepare($sql);
        $res->bindParam(':title', $data['title'], \PDO::PARAM_STR);
        $res->bindParam(':notice', $data['notice'], \PDO::PARAM_STR);
        $res->bindParam(':date', $now, \PDO::PARAM_STR);
        $res->bindParam(':author', $data['author'], \PDO::PARAM_INT);
        $res->bindParam(':type', $data['type'], \PDO::PARAM_STR);
        $res->bindParam(':area', $data['area'], \PDO::PARAM_STR);
        $res->bindParam(':expire_date', $data['expire_date'], \PDO::PARAM_STR);
        $res->bindParam(':active_status', $data['active_status'], \PDO::PARAM_INT);
        $res->bindParam(':is_recurrent', $data['is_recurrent'], \PDO::PARAM_INT);
        $res->execute();

        $data['success'] = true;
        $data['message'] = trans('MSG_SUCCESS_INSERT');

        $_SESSION['flash'] = message('success', '', $data['message'] . $exception, '');
        echo json_encode($data);
        return false;
    } catch (\Exception $e) {
        logDatabaseError($e, __METHOD__);
        $data = [];
        $data['success'] = false;
        $data['message'] = trans('MSG_ERR_SAVE_RECORD');
        $_SESSION['flash'] = message('danger', '', $data['message'], '');
        echo json_encode($data);
        return false;
    }
} elseif ($data['action'] == 'edit') {

    if (!csrf_verify($post)) {
        $data = [];
        $data['success'] = false;
        $data['message'] = message('warning', 'Ooops!', trans('FORM_ALREADY_SENT'), '');

        echo json_encode($data);
        return false;
    }

    $sql = "UPDATE avisos SET 
                title = :title, 
                avisos = :notice, 
                status = :type,  
                area = :area, 
                expire_date = :expire_date,
                is_active = :active_status, 
                is_recurrent = :is_recurrent
            WHERE aviso_id = :cod";

    try {
        $res = $conn->prepare($sql);
        $res->bindParam(':title', $data['title'], \PDO::PARAM_STR);
        $res->bindParam(':notice', $data['notice'], \PDO::PARAM_STR);
        $res->bindParam(':type', $data['type'], \PDO::PARAM_STR);
        $res->bindParam(':area', $data['area'], \PDO::PARAM_STR);
        $res->bindParam(':expire_date', $data['expire_date'], \PDO::PARAM_STR);
        $res->bindParam(':active_status', $data['active_status'], \PDO::PARAM_INT);
        $res->bindParam(':is_recurrent', $data['is_recurrent'], \PDO::PARAM_INT);
        $res->bindParam(':cod', $data['cod'], \PDO::PARAM_INT);
        $res->execute();


        $data['success'] = true;
        $data['message'] = trans('MSG_SUCCESS_EDIT');

        if ($data['resend'] == 1) {
            $sql = "DELETE FROM user_notices WHERE notice_id = :cod ";
            $res = $conn->prepare($sql);
            $res->bindParam(':cod', $data['cod'], \PDO::PARAM_INT);
            $res->execute();
        }

        $_SESSION['flash'] = message('success', '', $data['message'] . $exception, '');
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
} elseif ($data['action'] == 'delete') {

    if (!csrf_verify($post)) {
        $data = [];
        $data['success'] = false;
        $data['message'] = message('warning', 'Ooops!', trans('FORM_ALREADY_SENT'), '');

        echo json_encode($data);
        return false;
    }

    $sql = "DELETE FROM avisos WHERE aviso_id = :cod";

    try {
        $res = $conn->prepare($sql);
        $res->bindParam(':cod', $data['cod'], \PDO::PARAM_INT);
        $res->execute();

        $data['success'] = true;
        $data['message'] = trans('OK_DEL');

        /* Excluir da user_notices também */
        $sql = "DELETE FROM user_notices WHERE notice_id = :cod";
        try {
            $res = $conn->prepare($sql);
            $res->bindParam(':cod', $data['cod'], \PDO::PARAM_INT);
            $res->execute();
        } catch (\Exception $e) {
            logDatabaseError($e, __METHOD__);
        }

        $_SESSION['flash'] = message('success', '', $data['message'], '');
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
} elseif ($data['action'] == 'shown_notices') {

    if ($post && isset($post['notice_ids'])) {
        $data['notice_ids'] = array_map('intval', $post['notice_ids']);
        $data['notice_ids'] = array_unique($data['notice_ids']);

        foreach ($data['notice_ids'] as $notice_id) {

            /* Checa se já existe registro desse aviso para esse usuário */
            $sql = "SELECT * FROM user_notices 
                    WHERE 
                        user_id = :author AND 
                        notice_id = :notice_id
                    ";
            try {
                $res = $conn->prepare($sql);
                $res->bindParam(':author', $data['author'], \PDO::PARAM_INT);
                $res->bindParam(':notice_id', $notice_id, \PDO::PARAM_INT);
                $res->execute();

                if ($res->rowCount()) {
                    /* update */
                    $sql = "UPDATE user_notices 
                            SET
                                last_shown = :date 
                            WHERE 
                            user_id = :author AND 
                            notice_id = :notice_id
                            ";
                    try {
                        $res = $conn->prepare($sql);
                        $res->bindParam(':author', $data['author'], \PDO::PARAM_INT);
                        $res->bindParam(':notice_id', $notice_id, \PDO::PARAM_INT);
                        $res->bindParam(':date', $now, \PDO::PARAM_STR);
                        $res->execute();
                    }
                    catch (\Exception $e) {
                        logDatabaseError($e, __METHOD__);
                    }

                } else {
                    /* Insert */
                    $sql = "INSERT INTO user_notices 
                    (
                        user_id, 
                        notice_id
                    ) 
                    VALUES 
                    (
                        :author, 
                        :notice_id
                    )";

                    try {
                        $res = $conn->prepare($sql);
                        $res->bindParam(':author', $data['author'], \PDO::PARAM_INT);
                        $res->bindParam(':notice_id', $notice_id, \PDO::PARAM_INT);
                        $res->execute();
                    } catch (\Exception $e) {
                        logDatabaseError($e, __METHOD__);
                        echo $exception;
                    }
                }
            } catch (\Exception $e) {
                logDatabaseError($e, __METHOD__);
            }
        }
    }


    return false;
}

echo json_encode($data);
