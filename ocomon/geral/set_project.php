<?php require_once  __DIR__ . "/" . "../../includes/safe_session.php";
/*                        Copyright 2023 Flávio Ribeiro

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
if ((!isset($_SESSION['s_logado']) || $_SESSION['s_logado'] == 0)) {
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
$auth = new AuthNew($_SESSION['s_logado'], $_SESSION['s_nivel'], 2, null, 'OR', 1);
use includes\classes\ConnectPDO;

$conn = ConnectPDO::getInstance();
$post = (isset($_POST) ? $_POST : []);
$data = [];


$data['numero'] = treatArrayKeyValue($post, 'numero', 'int');
$data['project_id'] = treatArrayKeyValue($post, 'project_id', 'int');
$data['name'] = treatArrayKeyValue($post, 'name');
$data['description'] = treatArrayKeyValue($post, 'description');
$data['action'] = treatArrayKeyValue($post, 'action');

if (empty($data['numero']) && empty($data['project_id'])) {
    return false;
}


$exception = "";
$data['success'] = true;
$data['message'] = "";
$user = (isset($_SESSION['s_uid']) ? (int)$_SESSION['s_uid'] : '');


if (empty($data['action'])) {
    $data['success'] = false;
    $data['message'] = message('warning', '', trans('MSG_EMPTY_DATA'), '');
    $data['field_id'] = "action";
    echo json_encode($data);
    return false;
}


if (empty($data['name'])) {
    $data['success'] = false;
    $data['message'] = message('warning', '', trans('MSG_EMPTY_DATA'), '');
    $data['field_id'] = "project_name";
    echo json_encode($data);
    return false;
}

if (empty($data['description'])) {
    $data['success'] = false;
    $data['message'] = message('warning', '', trans('MSG_EMPTY_DATA'), '');
    $data['field_id'] = "project_description";
    echo json_encode($data);
    return false;
}

/* Checa se de fato pode-se definir um projeto com base no número do chamado informado */
if ($data['action'] == 'new') {
    $sql = "SELECT * FROM 
            ocodeps
        WHERE
            (dep_pai = :numero OR dep_filho = :numero) AND
            proj_id IS NULL
    ";
    $res = $conn->prepare($sql);
    $res->bindParam(":numero", $data['numero'], \PDO::PARAM_INT);
    $res->execute();
    if (!$res->rowCount()) {
        $data['success'] = false;
        $data['message'] = message('warning', '', trans('MSG_DATA_NOT_QUALIFIED_TO_PROJECT') . "<hr />" . trans('MSG_HELPER_NOT_QUALIFIED_TO_PROJECT'), '');
        echo json_encode($data);
        return false;
    }
}



if ($data['action'] == "new") {
    

    /* CSRF PROTECTION */
    $headers = getallheaders();
    $receivedToken = $headers['X-CSRF-Token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (empty($receivedToken) || $receivedToken !== $_SESSION['csrf_token_ajax']) {
        // http_response_code(403);
        // throw new \Exception('CSRF token mismatch.'); 
        $data = [];
        $data['success'] = false; 
        $data['message'] = message('warning', 'Ooops!', trans('FORM_ALREADY_SENT'),'');

        echo json_encode($data);
        return false;
    }

    /* Gravação das definições do projeto */
    $sql = "INSERT 
        INTO
            projects
        SET
            name = :name,
            description = :description'
        ";
    try {
        $res = $conn->prepare($sql);
        $res->bindParam(":name", $data['name'], \PDO::PARAM_STR);
        $res->bindParam(":description", $data['description'], \PDO::PARAM_STR);
        $res->execute();
        $data['project_id'] = $conn->lastInsertId();
        $data['success'] = true;

        $storeParent = [];
        $storeSons = [];
        $relations = [];
        $firstOfAll = getFirstFather($conn, $data['numero'], $storeParent);
        if ($firstOfAll) {
            $relations = getTicketDownRelations($conn, $firstOfAll, $storeSons);
        }

        $ticketNumbers = array_keys($relations);
        foreach ($ticketNumbers as $ticket) {
            /* Atualizar a tabela ocodeps com o id do projeto criado */
            $sql = "UPDATE
                        ocodeps
                    SET
                        proj_id = :project_id
                    WHERE
                        dep_pai = :ticket OR dep_filho = :ticket";
            try {
                $res = $conn->prepare($sql);
                $res->bindParam(":project_id", $data['project_id'], \PDO::PARAM_INT);
                $res->bindParam(":ticket", $ticket, \PDO::PARAM_INT);
                $res->execute();
            } catch (\Exception $e) {
                logDatabaseError($e, __METHOD__);
                $exception .= "<hr>" . $e->getMessage();
                $data['success'] = false;
                $data['message'] = message('danger', '', trans('MSG_ERR_DATA_UPDATE'), '');
                echo json_encode($data);
                return false;
            }
        }

    } catch (\Exception $e) {
        logDatabaseError($e, __METHOD__);
        $exception .= "<hr>" . $e->getMessage();
        $data['success'] = false;
        $data['message'] = message('danger', '', trans('MSG_ERR_DATA_UPDATE'), '');
        echo json_encode($data);
        return false;
    }
} elseif ($data['action'] == "update") {
    
    /* CSRF PROTECTION */
    $headers = getallheaders();
    $receivedToken = $headers['X-CSRF-Token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (empty($receivedToken) || $receivedToken !== $_SESSION['csrf_token_ajax']) {
        // http_response_code(403);
        // throw new \Exception('CSRF token mismatch.'); 
        $data = [];
        $data['success'] = false; 
        $data['message'] = message('warning', 'Ooops!', trans('FORM_ALREADY_SENT'),'');

        echo json_encode($data);
        return false;
    }

    /* Gravação das definições do projeto */
    $sql = "UPDATE
                projects
            SET
                name = :name,
                description = :description
            WHERE
                id = :project_id
            ";
    try {
        $res = $conn->prepare($sql);
        $res->bindParam(":name", $data['name'], \PDO::PARAM_STR);
        $res->bindParam(":description", $data['description'], \PDO::PARAM_STR);
        $res->bindParam(":project_id", $data['project_id'], \PDO::PARAM_INT);
        $res->execute();
        $data['success'] = true;
    } catch (\Exception $e) {
        logDatabaseError($e, __METHOD__);
        $exception .= "<hr>" . $e->getMessage();
        $data['success'] = false;
        $data['message'] = message('danger', '', trans('MSG_ERR_DATA_UPDATE'), '');
        echo json_encode($data);
        return false;
    }
}


$msgKey = "MSG_SUCCESS_PROJECT_CREATED";
if ($data['action'] == 'update') {
    $msgKey = "MSG_SUCCESS_PROJECT_UPDATED";
}


$_SESSION['flash'] = message('success', '', trans($msgKey), '', '');
echo json_encode($data);
return true;