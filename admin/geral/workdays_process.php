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
if ($_SESSION['s_nivel'] != 1) {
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
use OcomonApi\Support\WorktimeUtils;

$conn = ConnectPDO::getInstance();
$wtUtils = new WorktimeUtils($conn);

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

$data['name'] = treatArrayKeyValue($post, 'name');

$is_default = (isset($post['is_default']) ? ($post['is_default'] == "yes" ? 1 : null) : null);
$fullTime = (isset($post['247']) ? ($post['247'] == "yes" ? 1 : 0) : 0);
$offsats = (isset($post['off-saturdays']) ? ($post['off-saturdays'] == "yes" ? 1 : 0) : 0);
$offsuns = (isset($post['off-sundays']) ? ($post['off-sundays'] == "yes" ? 1 : 0) : 0);
$offholies = (isset($post['off-holidays']) ? ($post['off-holidays'] == "yes" ? 1 : 0) : 0);




/* Validações */
if ($data['action'] == "new" || $data['action'] == "edit") {

    if (empty($data['name'])) {
        $data = [];
        $data['success'] = false; 
        $data['field_id'] = 'name';
        $data['message'] = message('warning', 'Ooops!', trans('MSG_EMPTY_DATA'),'');
        echo json_encode($data);
        return false;
    }
    
    if ($fullTime == 1) {
        $week_ini_time_hour = "00";
        $week_ini_time_minute = "00";
        $week_end_time_hour = "23";
        $week_end_time_minute = "59";
        $week_day_full_worktime = 1440;

        $sat_ini_time_hour = "00";
        $sat_ini_time_minute = "00";
        $sat_end_time_hour = "23";
        $sat_end_time_minute = "59";
        $sat_day_full_worktime = 1440;

        $sun_ini_time_hour = "00";
        $sun_ini_time_minute = "00";
        $sun_end_time_hour = "23";
        $sun_end_time_minute = "59";
        $sun_day_full_worktime = 1440;

        $off_ini_time_hour = "00";
        $off_ini_time_minute = "00";
        $off_end_time_hour = "23";
        $off_end_time_minute = "59";
        $off_day_full_worktime = 1440;
    } else {

        $week_ini_time_hour = noHtml($post['week_ini_time_hour']);
        $week_ini_time_minute = noHtml($post['week_ini_time_minute']);

        if (($post['week_end_time_hour'] == "0" || $post['week_end_time_hour'] == "00") && ($post['week_end_time_minute'] == "0" || $post['week_end_time_minute'] == "00") && (($week_ini_time_hour != "0" && $week_ini_time_hour != "00") || ($week_ini_time_minute != "0" && $week_ini_time_minute != "00"))) {
            $week_end_time_hour = "23";
            $week_end_time_minute = "59";
        } else {
            $week_end_time_hour = noHtml($post['week_end_time_hour']);
            $week_end_time_minute = noHtml($post['week_end_time_minute']);
        }
        
        $week_day_full_worktime = $wtUtils->daysFullWorkTime($week_ini_time_hour . ':' . $week_ini_time_minute, $week_end_time_hour . ':' . $week_end_time_minute);

        if ($offsats != 1) {
            $sat_ini_time_hour = "00";
            $sat_ini_time_minute = "00";
            $sat_end_time_hour = "00";
            $sat_end_time_minute = "00";
            $sat_day_full_worktime = 0;
        } else {
            $sat_ini_time_hour = noHtml($post['sat_ini_time_hour']);
            $sat_ini_time_minute = noHtml($post['sat_ini_time_minute']);

            if (($post['sat_end_time_hour'] == "0" || $post['sat_end_time_hour'] == "00") && ($post['sat_end_time_minute'] == "0" || $post['sat_end_time_minute'] == "00") && (($sat_ini_time_hour != "0" && $sat_ini_time_hour != "00") || ($sat_ini_time_minute != "0" && $sat_ini_time_minute != "00"))) {
                $sat_end_time_hour = "23";
                $sat_end_time_minute = "59";
            } else {
                $sat_end_time_hour = noHtml($post['sat_end_time_hour']);
                $sat_end_time_minute = noHtml($post['sat_end_time_minute']);
            }

            $sat_day_full_worktime = $wtUtils->daysFullWorkTime($sat_ini_time_hour . ':' . $sat_ini_time_minute, $sat_end_time_hour . ':' . $sat_end_time_minute);
        }

        if ($offsuns != 1) {
            $sun_ini_time_hour = "00";
            $sun_ini_time_minute = "00";
            $sun_end_time_hour = "00";
            $sun_end_time_minute = "00";
            $sun_day_full_worktime = 0;
        } else {
            $sun_ini_time_hour = noHtml($post['sun_ini_time_hour']);
            $sun_ini_time_minute = noHtml($post['sun_ini_time_minute']);

            if (($post['sun_end_time_hour'] == "0" || $post['sun_end_time_hour'] == "00") && ($post['sun_end_time_minute'] == "0" || $post['sun_end_time_minute'] == "00") && (($sun_ini_time_hour != "0" && $sun_ini_time_hour != "00") || ($sun_ini_time_minute != "0" && $sun_ini_time_minute != "00"))) {
                $sun_end_time_hour = "23";
                $sun_end_time_minute = "59";
            } else {
                $sun_end_time_hour = noHtml($post['sun_end_time_hour']);
                $sun_end_time_minute = noHtml($post['sun_end_time_minute']);
            }

            $sun_day_full_worktime = $wtUtils->daysFullWorkTime($sun_ini_time_hour . ':' . $sun_ini_time_minute, $sun_end_time_hour . ':' . $sun_end_time_minute);
        }

        if ($offholies != 1) {
            $off_ini_time_hour = "00";
            $off_ini_time_minute = "00";
            $off_end_time_hour = "00";
            $off_end_time_minute = "00";
            $off_day_full_worktime = 0;
        } else {
            $off_ini_time_hour = noHtml($post['off_ini_time_hour']);
            $off_ini_time_minute = noHtml($post['off_ini_time_minute']);

            if (($post['off_end_time_hour'] == "0" || $post['off_end_time_hour'] == "00") && ($post['off_end_time_minute'] == "0" || $post['off_end_time_minute'] == "00") && (($off_ini_time_hour != "0" && $off_ini_time_hour != "00") || ($off_ini_time_minute != "0" && $off_ini_time_minute != "00"))) {
                $off_end_time_hour = "23";
                $off_end_time_minute = "59";
            } else {
                $off_end_time_hour = noHtml($post['off_end_time_hour']);
                $off_end_time_minute = noHtml($post['off_end_time_minute']);
            }

            $off_day_full_worktime = $wtUtils->daysFullWorkTime($off_ini_time_hour . ':' . $off_ini_time_minute, $off_end_time_hour . ':' . $off_end_time_minute);
        }
    }

    if ($week_day_full_worktime == 0 && $sat_day_full_worktime == 0 && $sun_day_full_worktime == 0 && $off_day_full_worktime == 0) {
        $data = [];
        $data['success'] = false; 
        $data['field_id'] = 'week_ini_time_hour';
        $data['message'] = message('warning', 'Ooops!', trans('AT_LEAST_ONE_WORKDAY_IS_NEEDED'),'');
        echo json_encode($data);
        return false;
    }

}


if ($data['action'] == 'new') {


    $sql = "SELECT id FROM worktime_profiles WHERE name = :name";
    $res = $conn->prepare($sql);
    $res->bindParam(':name', $data['name'], \PDO::PARAM_STR);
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

    if ($is_default == 1) {

        $sql = "UPDATE worktime_profiles SET `is_default` = NULL ";
        $erro = 0;
        try {
            $sqldo = $conn->prepare($sql);
            $sqldo->execute();
        } catch (\Exception $e) {
            logDatabaseError($e, __FILE__);
        }
    }

    $sql = "INSERT INTO worktime_profiles (
        `name`, `is_default`,
        week_ini_time_hour, week_ini_time_minute, week_end_time_hour, week_end_time_minute, week_day_full_worktime,
        sat_ini_time_hour, sat_ini_time_minute, sat_end_time_hour, sat_end_time_minute, sat_day_full_worktime,
        sun_ini_time_hour, sun_ini_time_minute, sun_end_time_hour, sun_end_time_minute, sun_day_full_worktime,
        off_ini_time_hour, off_ini_time_minute, off_end_time_hour, off_end_time_minute, off_day_full_worktime,
        `247`)
        values (
           :name, :is_default,
           :week_ini_time_hour, :week_ini_time_minute, :week_end_time_hour, :week_end_time_minute, :week_day_full_worktime,
           :sat_ini_time_hour, :sat_ini_time_minute, :sat_end_time_hour, :sat_end_time_minute, :sat_day_full_worktime,  
           :sun_ini_time_hour, :sun_ini_time_minute, :sun_end_time_hour, :sun_end_time_minute, :sun_day_full_worktime,
           :off_ini_time_hour, :off_ini_time_minute, :off_end_time_hour, :off_end_time_minute, :off_day_full_worktime,
           :fullTime
        )   
        ";

    try {
        $res = $conn->prepare($sql);
        $res->bindParam(':name', $data['name'], \PDO::PARAM_STR);
        $res->bindParam(':is_default', $is_default, \PDO::PARAM_INT);

        $res->bindParam(':week_ini_time_hour', $week_ini_time_hour, \PDO::PARAM_STR);
        $res->bindParam(':week_ini_time_minute', $week_ini_time_minute, \PDO::PARAM_STR);
        $res->bindParam(':week_end_time_hour', $week_end_time_hour, \PDO::PARAM_STR);
        $res->bindParam(':week_end_time_minute', $week_end_time_minute, \PDO::PARAM_STR);
        $res->bindParam(':week_day_full_worktime', $week_day_full_worktime, \PDO::PARAM_INT);

        $res->bindParam(':sat_ini_time_hour', $sat_ini_time_hour, \PDO::PARAM_STR);
        $res->bindParam(':sat_ini_time_minute', $sat_ini_time_minute, \PDO::PARAM_STR);
        $res->bindParam(':sat_end_time_hour', $sat_end_time_hour, \PDO::PARAM_STR);
        $res->bindParam(':sat_end_time_minute', $sat_end_time_minute, \PDO::PARAM_STR);
        $res->bindParam(':sat_day_full_worktime', $sat_day_full_worktime, \PDO::PARAM_INT);

        $res->bindParam(':sun_ini_time_hour', $sun_ini_time_hour, \PDO::PARAM_STR);
        $res->bindParam(':sun_ini_time_minute', $sun_ini_time_minute, \PDO::PARAM_STR);
        $res->bindParam(':sun_end_time_hour', $sun_end_time_hour, \PDO::PARAM_STR);
        $res->bindParam(':sun_end_time_minute', $sun_end_time_minute, \PDO::PARAM_STR);
        $res->bindParam(':sun_day_full_worktime', $sun_day_full_worktime, \PDO::PARAM_INT);

        $res->bindParam(':off_ini_time_hour', $off_ini_time_hour, \PDO::PARAM_STR);
        $res->bindParam(':off_ini_time_minute', $off_ini_time_minute, \PDO::PARAM_STR);
        $res->bindParam(':off_end_time_hour', $off_end_time_hour, \PDO::PARAM_STR);
        $res->bindParam(':off_end_time_minute', $off_end_time_minute, \PDO::PARAM_STR);
        $res->bindParam(':off_day_full_worktime', $off_day_full_worktime, \PDO::PARAM_INT);

        $res->bindParam(':fullTime', $fullTime, \PDO::PARAM_INT);

        $res->execute();

        $data['success'] = true; 
        $data['message'] = trans('MSG_SUCCESS_INSERT');

        $_SESSION['flash'] = message('success', '', $data['message'], '');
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

    $sql = "SELECT id FROM worktime_profiles WHERE name = :name AND id <> :cod";
    $res = $conn->prepare($sql);
    $res->bindParam(':name', $data['name'], \PDO::PARAM_STR);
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

    if ($is_default == 1) {

        $sql = "UPDATE worktime_profiles SET `is_default` = NULL ";
        try {
            $sqldo = $conn->prepare($sql);
            $sqldo->execute();
        } catch (\Exception $e) {
            logDatabaseError($e, __METHOD__);
        }
    } else {
        /* Se não estiver marcado como perfil padrão, preciso checar se há algum outro perfil já marcado como padrão */
        $sql = "SELECT id FROM worktime_profiles WHERE is_default IS NOT NULL AND id <> :cod";
        $res = $conn->prepare($sql);
        $res->bindParam(':cod', $data['cod'], \PDO::PARAM_INT);
        $res->execute();
        if (!$res->rowCount()) { /* nao encontrou nenhum outro perfil como padrao */
            $sql = "SELECT MIN(id) as id FROM worktime_profiles";
            $res = $conn->prepare($sql);
            $res->execute();
            $rowMinId = $res->fetch();
            if ($rowMinId['id'] == $data['cod']) { /* significa que a edição está ocorrendo no menor id - nesse caso ignoro a opção do usuário */
                $is_default = 1;
            } else {
                $sqlNullfy = "UPDATE worktime_profiles SET is_default = null ";
                $res = $conn->prepare($sqlNullfy);
                $res->execute();

                /* Defino como padrao o perfil de menor id */
                $sql = "UPDATE worktime_profiles SET is_default = 1 WHERE id = :id";
                $res = $conn->prepare($sql);
                $res->bindParam(':id', $rowMinId['id'], \PDO::PARAM_INT);
                $res->execute();
            }
        }
    }

    $sql = "UPDATE worktime_profiles SET 
            `name` = :name, 
            `is_default` = :is_default,

            week_ini_time_hour = :week_ini_time_hour, 
            week_ini_time_minute = :week_ini_time_minute, 
            week_end_time_hour = :week_end_time_hour, 
            week_end_time_minute = :week_end_time_minute, 
            week_day_full_worktime = :week_day_full_worktime,

            sat_ini_time_hour = :sat_ini_time_hour, 
            sat_ini_time_minute = :sat_ini_time_minute, 
            sat_end_time_hour = :sat_end_time_hour, 
            sat_end_time_minute = :sat_end_time_minute, 
            sat_day_full_worktime = :sat_day_full_worktime,

            sun_ini_time_hour = :sun_ini_time_hour, 
            sun_ini_time_minute = :sun_ini_time_minute, 
            sun_end_time_hour = :sun_end_time_hour, 
            sun_end_time_minute = :sun_end_time_minute, 
            sun_day_full_worktime = :sun_day_full_worktime,
            
            off_ini_time_hour = :off_ini_time_hour, 
            off_ini_time_minute = :off_ini_time_minute, 
            off_end_time_hour = :off_end_time_hour, 
            off_end_time_minute = :off_end_time_minute, 
            off_day_full_worktime = :off_day_full_worktime,
            
            `247` = :fullTime

            WHERE id = :cod
    ";


    try {
        
        $res = $conn->prepare($sql);
        $res->bindParam(':name', $data['name'], \PDO::PARAM_STR);
        $res->bindParam(':is_default', $is_default, \PDO::PARAM_INT);

        $res->bindParam(':week_ini_time_hour', $week_ini_time_hour, \PDO::PARAM_STR);
        $res->bindParam(':week_ini_time_minute', $week_ini_time_minute, \PDO::PARAM_STR);
        $res->bindParam(':week_end_time_hour', $week_end_time_hour, \PDO::PARAM_STR);
        $res->bindParam(':week_end_time_minute', $week_end_time_minute, \PDO::PARAM_STR);
        $res->bindParam(':week_day_full_worktime', $week_day_full_worktime, \PDO::PARAM_INT);

        $res->bindParam(':sat_ini_time_hour', $sat_ini_time_hour, \PDO::PARAM_STR);
        $res->bindParam(':sat_ini_time_minute', $sat_ini_time_minute, \PDO::PARAM_STR);
        $res->bindParam(':sat_end_time_hour', $sat_end_time_hour, \PDO::PARAM_STR);
        $res->bindParam(':sat_end_time_minute', $sat_end_time_minute, \PDO::PARAM_STR);
        $res->bindParam(':sat_day_full_worktime', $sat_day_full_worktime, \PDO::PARAM_INT);

        $res->bindParam(':sun_ini_time_hour', $sun_ini_time_hour, \PDO::PARAM_STR);
        $res->bindParam(':sun_ini_time_minute', $sun_ini_time_minute, \PDO::PARAM_STR);
        $res->bindParam(':sun_end_time_hour', $sun_end_time_hour, \PDO::PARAM_STR);
        $res->bindParam(':sun_end_time_minute', $sun_end_time_minute, \PDO::PARAM_STR);
        $res->bindParam(':sun_day_full_worktime', $sun_day_full_worktime, \PDO::PARAM_INT);

        $res->bindParam(':off_ini_time_hour', $off_ini_time_hour, \PDO::PARAM_STR);
        $res->bindParam(':off_ini_time_minute', $off_ini_time_minute, \PDO::PARAM_STR);
        $res->bindParam(':off_end_time_hour', $off_end_time_hour, \PDO::PARAM_STR);
        $res->bindParam(':off_end_time_minute', $off_end_time_minute, \PDO::PARAM_STR);
        $res->bindParam(':off_day_full_worktime', $off_day_full_worktime, \PDO::PARAM_INT);

        $res->bindParam(':fullTime', $fullTime, \PDO::PARAM_INT);
        $res->bindParam(':cod', $data['cod'], \PDO::PARAM_INT);
        $res->execute();

        $data['success'] = true; 
        $data['message'] = trans('MSG_SUCCESS_EDIT');


        $_SESSION['flash'] = message('success', '', $data['message'], ''); // . $exception
        echo json_encode($data);
        return false;
    } catch (\Exception $e) {
        logDatabaseError($e, __FILE__);
        $data = [];
        $data['success'] = false; 
        $data['message'] = trans('MSG_ERR_DATA_UPDATE'); //. $exception
        $_SESSION['flash'] = message('danger', '', $data['message'], ''); 
        echo json_encode($data);
        return false;
    }

} elseif ($data['action'] == 'delete') {


    $sql_find = "SELECT * FROM worktime_profiles WHERE id = :cod AND is_default IS NOT NULL";
    $res = $conn->prepare($sql_find);
    $res->bindParam(':cod', $data['cod'], \PDO::PARAM_INT);
    $res->execute();
    if ($res->rowCount()) {
        $data = [];
        $data['success'] = false; 
        $data['message'] = trans('CANT_REMOVE_DEFAULT_PROFILE');
        $_SESSION['flash'] = message('danger', '', $data['message'], ''); // . $exception
        echo json_encode($data);
        return false;
    }
    /** Ver quais serão os requisitos a serem checados para permitir ou não a exclusão do perfil */
    $sql = "SELECT sis_wt_profile FROM sistemas WHERE sis_wt_profile = :cod";
    $res = $conn->prepare($sql);
    $res->bindParam(':cod', $data['cod'], \PDO::PARAM_INT);
    $res->execute();
    if ($res->rowCount()) {
        $data = [];
        $data['success'] = false; 
        $data['message'] = trans('CANT_REMOVE_IN_USE_PROFILE');
        $_SESSION['flash'] = message('danger', '', $data['message'], ''); // . $exception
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

    /* Sem restrições para excluir o perfil */
    $sql = "DELETE FROM worktime_profiles WHERE id = :cod";

    try {
        $res = $conn->prepare($sql);
        $res->bindParam(':cod', $data['cod'], \PDO::PARAM_INT);
        $res->execute();

        $data['success'] = true; 
        $data['message'] = trans('OK_DEL');

        $_SESSION['flash'] = message('success', '', $data['message'], ''); // . $exception
        echo json_encode($data);
        return false;
    } catch (\Exception $e) {
        logDatabaseError($e, __FILE__);
        $data = [];
        $data['success'] = false; 
        $data['message'] = trans('MSG_ERR_DATA_REMOVE');
        $_SESSION['flash'] = message('danger', '', $data['message'], ''); // . $exception
        echo json_encode($data);
        return false;
    }
    
}

echo json_encode($data);