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
use includes\classes\ConnectPDO;
use OcomonApi\Models\AccessToken;

$conn = ConnectPDO::getInstance();

if (isset($_POST['action']) && $_POST['action'] == 'profile') {

    $auth = new AuthNew($_SESSION['s_logado'], $_SESSION['s_nivel'], 3);

    if ((int)$_SESSION['s_uid'] != (int)$_POST['cod']) {
        return false;
    }
} else {
    if (isset($_SESSION['s_area_admin']) && (int)$_SESSION['s_area_admin'] == 1 && (int)$_SESSION['s_nivel'] != 1) {
        $auth = new AuthNew($_SESSION['s_logado'], $_SESSION['s_nivel'], 3);
    } else {
        $auth = new AuthNew($_SESSION['s_logado'], $_SESSION['s_nivel'], 1);
    }
}

$isAdmin = (int)$_SESSION['s_nivel'] == 1;
$config = getConfig($conn);

$post = $_POST; 

$exception = "";

$erro = false;
$screenNotification = "";
$data = [];
$data['success'] = true;
$data['message'] = "";
$data['cod'] = treatArrayKeyValue($post, 'cod', 'int');
$data['action'] = treatArrayKeyValue($post, 'action');

$allowedActions = ["new", "edit", "delete", "profile"];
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
$data['profile'] = false; 


$data['login_name'] = treatArrayKeyValue($post, 'login_name');
$data['user_client'] = treatArrayKeyValue($post, 'user_client', 'int');
$data['user_department'] = treatArrayKeyValue($post, 'user_department', 'int');
$data['password'] = (isset($post['password']) && !empty($post['password']) ? $post['password'] : "");
$data['password2'] = (isset($post['password2']) && !empty($post['password2']) ? $post['password2'] : "");


$data['hash'] = (!empty($data['password']) ? pass_hash($data['password']) : "");


$data['fullname'] = treatArrayKeyValue($post, 'fullname');
$data['level'] = treatArrayKeyValue($post, 'level', 'int');

if (!empty($data['level'])) {
    $data['level'] = ($data['level'] >= $_SESSION['s_nivel'] ? $data['level'] : null);
}


$data['subscribe_date'] = (isset($post['subscribe_date']) && !empty($post['subscribe_date']) ? dateDB(noHtml($post['subscribe_date']),1) : "");

$data['hire_date'] = treatArrayKeyValue($post, 'hire_date');

if (!empty($data['hire_date'])) {
    
    if (isValidDate($data['hire_date'])) {
        $data['hire_date'] = dateDB($data['hire_date'],1);
    } else {
        $data['hire_date'] = null;
    }
}

$data['email'] = treatArrayKeyValue($post, 'email');
$data['phone'] = treatArrayKeyValue($post, 'phone');
$data['primary_area'] = treatArrayKeyValue($post, 'primary_area', 'int');

$data['area_admin'] = (isset($post['area_admin']) ? ($post['area_admin'] == "yes" ? 1 : 0) : 0);
$data['max_cost_authorizing'] = (isset($post['max_cost_authorizing']) && !empty($post['max_cost_authorizing']) ? priceDB(noHtml($post['max_cost_authorizing'])) : 0);

/* Se não for gerente de área o valor de aprovação será zero */
if (!$data['area_admin']) {
    $data['max_cost_authorizing'] = 0;
}


/** 
 * Áreas que o usuário será gerente além da sua área primária
*/
$areas_to_admin = [];
/** 
 * manageble_area: se $data['level'] == 3 
 * valores possíveis:
 *  key => 'yes'
 */
/** 
 * setAdmin: se $data['level'] < 3 
 * valores possíveis:
 *  key => 'on'
 */
if ($data['area_admin'] && !empty($data['level'])) {
    if ($data['level'] == 3) {
        if (isset($post['manageble_area']) && !empty($post['manageble_area'])) {
            foreach ($post['manageble_area'] as $key => $value) {
                if ($value == "yes") {
                    $areas_to_admin[] = $key;
                }
            }
        }
    } elseif ($data['level'] < 3) {
        if (isset($post['setAdmin']) && !empty($post['setAdmin'])) {
            foreach ($post['setAdmin'] as $key => $value) {
                if ($value == "on") {
                    $areas_to_admin[] = $key;
                }
            }
        }
    }
}


$data['can_route'] = (isset($post['can_route']) ? ($post['can_route'] == "yes" ? 1 : 0) : 0);
$data['can_get_routed'] = (isset($post['can_get_routed']) ? ($post['can_get_routed'] == "yes" ? 1 : 0) : 0);

/* Apenas usuários operadores ou administradores podem encaminhar ou receber chamados encaminhados  - */
if ($data['level'] != 2 && $data['level'] != 1) {
    $data['can_route'] = 0;
    $data['can_get_routed'] = 0;
}

/* Todos os administradores podem encaminhar chamados */
if ($data['level'] == 1) {
    $data['can_route'] = 1;
}

$data['bgcolor'] = (isset($post['bgcolor']) ? noHtml($post['bgcolor']) : "#3A4D56");
$data['textcolor'] = (isset($post['textcolor']) ? noHtml($post['textcolor']) : "#FFFFFF");


$data['lang'] = (isset($post['lang']) ? noHtml(getLastPartOfPath($post['lang'])) : "");

/* Áreas secundárias */
$secondary_areas = [];
if (isset($post['secondary_area']) && !empty($post['secondary_area'])) {
    foreach ($post['secondary_area'] as $key => $value) {
        if ($value == "yes") {
            $secondary_areas[] = $key;
        }
    }
}


/* Validações actions: new | edit */
if ($data['action'] == "new" || $data['action'] == "edit") {


    if (empty($data['login_name']) || empty($data['fullname']) || 
        empty($data['level']) || empty($data['user_client']) || empty($data['email']) || 
        empty($data['phone']) || empty($data['primary_area']) ||
        (empty($data['password']) && $data['action'] == "new")) {
        
        $data['success'] = false; 

        
        if (empty($data['login_name'])) {
            $data['field_id'] = 'login_name';
        }
        elseif (empty($data['fullname'])) {
            $data['field_id'] = 'fullname';
        }
        elseif (empty($data['password']) && $data['action'] == "new") {
            $data['field_id'] = 'password';
        }
        elseif (empty($data['password2']) && !empty($data['password'])) {
            $data['field_id'] = 'password2';
        }
        elseif (empty($data['level'])) {
            $data['field_id'] = 'level';
        }
        elseif (empty($data['user_client'])) {
            $data['field_id'] = 'user_client';
        }
        elseif (empty($data['email'])) {
            $data['field_id'] = 'email';
        }
        elseif (empty($data['phone'])) {
            $data['field_id'] = 'phone';
        }
        elseif (empty($data['primary_area'])) {
            $data['field_id'] = 'primary_area';
        }
        

        $fieldId = $data['field_id'];
        $data = [];
        $data['success'] = false; 
        $data['field_id'] = $fieldId;
        $data['message'] = message('warning', 'Ooops!', trans('MSG_EMPTY_DATA'),'');
        echo json_encode($data);
        return false;
    }

    if ($data['password'] !== $data['password2']) {
        $data = [];
        $data['success'] = false; 
        $data['field_id'] = "password";
        $screenNotification .= trans('PASSWORDS_DOESNT_MATCH');
        $data['message'] = message('warning', 'Ooops!', $screenNotification,'');
        echo json_encode($data);
        return false;
    }

    if (!valida('Usuário', $data['login_name'], 'MAIL', 1, $screenNotification) && !valida('Usuário', $data['login_name'], 'USUARIO', 1, $screenNotification)) {
        $data = [];
        $data['success'] = false; 
        $data['field_id'] = "login_name";
        $data['message'] = message('warning', 'Ooops!', $screenNotification,'');
        echo json_encode($data);
        return false;
    }
    if (!valida('E-mail', $data['email'], 'MAIL', 1, $screenNotification)) {
        $data = [];
        $data['success'] = false; 
        $data['field_id'] = "email";
        $data['message'] = message('warning', 'Ooops!', $screenNotification,'');
        echo json_encode($data);
        return false;
    }
}

/* Validações action: profile */
if ($data['action'] == "profile") {

    if (empty($data['fullname'])) {
        $data['success'] = false;
        $data['field_id'] = 'fullname';
    }
    elseif ($isAdmin && empty($data['level'])) {
        $data['success'] = false;
        $data['field_id'] = 'level';
    }
    elseif (empty($data['email'])) {
        $data['success'] = false;
        $data['field_id'] = 'email';
    }
    elseif (empty($data['phone'])) {
        $data['success'] = false;
        $data['field_id'] = 'phone';
    }
    elseif ($isAdmin && empty($data['primary_area'])) {
        $data['success'] = false;
        $data['field_id'] = 'primary_area';
    }
    elseif ($isAdmin && empty($data['hire_date'])) {
        $data['success'] = false;
        $data['field_id'] = 'hire_date';
    }

    if (!$data['success']) {
        $fieldId = $data['field_id'];
        $data = [];
        $data['success'] = false; 
        $data['field_id'] = $fieldId;
        $data['message'] = message('warning', 'Ooops!', trans('MSG_EMPTY_DATA'), '');
        echo json_encode($data);
        return false;
    }
        
    if (!valida('E-mail', $data['email'], 'MAIL', 1, $screenNotification)) {
        $data = [];
        $data['success'] = false; 
        $data['field_id'] = "email";
        $data['message'] = message('warning', 'Ooops!', $screenNotification,'');
        echo json_encode($data);
        return false;
    }
}


if ($data['action'] == "edit") {


    /* $basicUserAreaAdmin */
    /* $data['cod'] */
    /* $userManageableAreas = getManagedAreasByUser($conn, $_SESSION['s_uid']); */
    /* function canUserManageUser(\PDO $conn, int $userEditor, int $userTarget) */

    if ((int)$_SESSION['s_nivel'] != 1 && (int)$_SESSION['s_area_admin'] != 1) {
        $data = [];
        $data['success'] = false; 
        $data['message'] = message('warning', 'Ooops!', trans('MSG_NOT_ALLOWED'),'');
        echo json_encode($data);
        return false;
    }

    if (!canUserManageUser($conn, (int)$_SESSION['s_uid'], $data['cod'])) {
        $data = [];
        $data['success'] = false; 
        $data['message'] = message('warning', 'Ooops!', trans('MSG_NOT_ALLOWED'),'');
        echo json_encode($data);
        return false;
    }

    if (!$isAdmin) {

        $editorInfo = getUserById($conn, $_SESSION['s_uid']);
        unset($editorInfo['password']);
        unset($editorInfo['hash']);

        /* Por ora, um gerente de área pode definir um usuário para outro cliente */
        // if ($editorInfo['user_client'] != $data['user_client']) {
        //     $data['success'] = false; 
        //     $data['message'] = message('warning', 'Ooops!', trans('MSG_YOU_CANT_SELECT_DIFFERENT_CLIENT'),'');
        //     echo json_encode($data);
        //     return false;
        // }

        // Buscando as áreas gerenciadas pelo editor
        $managedAreas = getManagedAreasByUser($conn, $_SESSION['s_uid']);
        if (empty($managedAreas)) {
            $data = [];
            $data['success'] = false; 
            $data['message'] = message('warning', 'Ooops!', trans('MSG_NOT_ALLOWED'),'');
            echo json_encode($data);
            return false;
        }

        if (!in_array($data['primary_area'], array_column($managedAreas, 'sis_id'))) {
            $data = [];
            $data['success'] = false; 
            $data['message'] = message('warning', 'Ooops!', trans('MSG_YOU_CANT_SELECT_DIFFERENT_AREA'),'');
            echo json_encode($data);
            return false;
        }

    }




    if (!csrf_verify($post)) {
        $data = [];
        $data['success'] = false; 
        $data['message'] = message('warning', 'Ooops!', trans('FORM_ALREADY_SENT'),'');
    
        echo json_encode($data);
        return false;
    }

    $terms = "";
    $pass = null;
    if (!empty($data['password'])) {

        if ($data['password'] !== $data['password2']) {
            $data = [];
            $data['success'] = false; 
            $data['field_id'] = "password";
            $screenNotification .= trans('PASSWORDS_DOESNT_MATCH');
            $data['message'] = message('warning', 'Ooops!', $screenNotification,'');
            echo json_encode($data);
            return false;
        }
        $terms = " password = :pass, ";
        $terms .= " hash = :hash, ";
    }


    /* Checa se o usuário possui ativos vinculados/alocados */
    $user_assets = getAssetsFromUser($conn, $data['cod']);
    /* Checar se houve mudança de departamento a fim de atualizar os ativos alocados, caso existam */
    $userInfo = getUserInfo($conn, $data['cod']);
    $oldDepartment = $userInfo['user_department'];

    $sql = "UPDATE usuarios SET 
                nome = :fullname, 
                user_client = :user_client, 
                user_department = :user_department, 
                {$terms} 
                data_admis = :hire_date, 
                email = :email, 
                fone = :phone, 
                nivel = :level, 
                AREA = :primary_area, 
                user_admin = :area_admin,
                max_cost_authorizing = :max_cost_authorizing,
                can_route = :can_route,
                can_get_routed = :can_get_routed,
                user_bgcolor = :bgcolor,
                user_textcolor = :textcolor
                
            WHERE user_id = :cod";

    try {
        $res = $conn->prepare($sql);
        $res->bindParam(':fullname', $data['fullname'], \PDO::PARAM_STR);
        $res->bindParam(':user_client', $data['user_client'], \PDO::PARAM_INT);
        $res->bindParam(':user_department', $data['user_department'], \PDO::PARAM_INT);

        if (!empty($data['password'])) {
            $res->bindParam(':pass', $data['password'], \PDO::PARAM_STR);
            $res->bindParam(':hash', $data['hash'], \PDO::PARAM_STR);
        }

        $res->bindParam(':hire_date', $data['hire_date'], \PDO::PARAM_STR);
        $res->bindParam(':email', $data['email'], \PDO::PARAM_STR);
        $res->bindParam(':phone', $data['phone'], \PDO::PARAM_STR);
        $res->bindParam(':level', $data['level'], \PDO::PARAM_INT);
        $res->bindParam(':primary_area', $data['primary_area'], \PDO::PARAM_INT);
        $res->bindParam(':area_admin', $data['area_admin'], \PDO::PARAM_INT);
        $res->bindParam(':max_cost_authorizing', $data['max_cost_authorizing'], \PDO::PARAM_STR);
        $res->bindParam(':can_route', $data['can_route'], \PDO::PARAM_INT);
        $res->bindParam(':can_get_routed', $data['can_get_routed'], \PDO::PARAM_INT);
        $res->bindParam(':bgcolor', $data['bgcolor'], \PDO::PARAM_STR);
        $res->bindParam(':textcolor', $data['textcolor'], \PDO::PARAM_STR);
        
        $res->bindParam(':cod', $data['cod'], \PDO::PARAM_INT);

        $res->execute();


        if ($data['level'] == 5) {
            /* Usuário desabilitado */
            /* Desvincula os ativos e atualiza o departamento se a configuração existir */
            $newDepartment = getConfigValue($conn, 'ASSETS_AUTO_DEPARTMENT');
            $updateAssets = updateAssetsTookOffUser($conn, $data['cod'], $_SESSION['s_uid'], $newDepartment);
        } elseif (count($user_assets) && $oldDepartment != $data['user_department'] && !empty($data['user_department'])) {
            /* Caso possua ativos e for alterado de departamento, atualizar */
            $updateAssetsDepartment = updateUserAssetsDepartment($conn, $data['cod'], $_SESSION['s_uid'] , $data['user_department']);
        }

        /* Se a senha foi alterada - então checo se é necessário atualizar token */
        if (!empty($data['password'])){
            /* Checar se o usuário possui algum token de acesso para API */
            $sql = "SELECT app FROM access_tokens WHERE user_id = :user_id ";
            $res = $conn->prepare($sql);
            $res->bindParam(':user_id', $data['cod'], \PDO::PARAM_INT);
            $res->execute();
            if ($res->rowCount()) {
                /* Gerar e gravar novo token de acesso à API */
                foreach ($res->fetchall() as $row) {
                    /* Montar o Token */
                    $tokenData = array(
                        "exp" => time() + (60 * 60 * 24 * 365),
                        "app" => $row['app']
                    );

                    /* Gerar o token (jwt) */
                    $jwt = "";
                    $jwt = (new AccessToken())->generate($data['cod'], $tokenData);

                    $sql = "UPDATE access_tokens SET token = :token WHERE user_id = :user_id AND app = :app ";
                    try {
                        $result = $conn->prepare($sql);
                        $result->bindParam(':token', $jwt, \PDO::PARAM_STR);
                        $result->bindParam(':user_id', $data['cod'], \PDO::PARAM_INT);
                        $result->bindParam(':app', $row['app'], \PDO::PARAM_STR);
                        $result->execute();

                        if ($row['app'] == 'ticket_by_email') {
                            /* preciso atualizar nas configuracoes do app */
                            /* ATualiza o token na configuracao para abertura de chamados por e-mail */
                            $key_name_token = "API_TICKET_BY_MAIL_TOKEN";
                            $sql = "UPDATE config_keys SET key_value = :token WHERE key_name = :key_name ";
                            try {
                                $resConfig = $conn->prepare($sql);
                                $resConfig->bindParam(':token', $jwt, \PDO::PARAM_STR);
                                $resConfig->bindParam(':key_name', $key_name_token, \PDO::PARAM_STR);

                                $resConfig->execute();
                            } catch (\Exception $e) {
                                logDatabaseError($e, __METHOD__);
                            }
                        }
                    }
                    catch (\Exception $e) {
                        logDatabaseError($e, __METHOD__);
                    }
                }
            }
        }


        /**
         * Só poderá alterar áreas secundárias e gerência de áreas se for admin
         */
        if ($isAdmin) {
            /* Áreas secundárias */
            $sqlDel = "DELETE FROM usuarios_areas WHERE uarea_uid = :cod ";
            
            try {
                $qry = $conn->prepare($sqlDel);
                $qry->bindParam(':cod', $data['cod'], \PDO::PARAM_INT);
                $qry->execute();
                foreach ($secondary_areas as $area) {
                    $sql = "INSERT INTO usuarios_areas (uarea_cod, uarea_uid, uarea_sid) VALUES (null, :cod, :area)";
                    $res = $conn->prepare($sql);
                    $res->bindParam(':cod', $data['cod'], \PDO::PARAM_INT);
                    $res->bindParam(':area', $area, \PDO::PARAM_INT);
                    $res->execute();
                }
            }
            catch (\Exception $e) {
                logDatabaseError($e, __METHOD__);
                $erro = true;
            }


            /* Áreas para gerenciar */
            $sqlDel = "DELETE FROM users_x_area_admin WHERE user_id = :cod ";
            try {
                $res = $conn->prepare($sqlDel);
                $res->bindParam(':cod', $data['cod'], \PDO::PARAM_INT);
                $res->execute();
            
                foreach ($areas_to_admin as $area) {
                    $sql = "INSERT INTO users_x_area_admin (id, user_id, area_id) VALUES (null, :cod, :area)";
                    $res = $conn->prepare($sql);
                    $res->bindParam(':cod', $data['cod'], \PDO::PARAM_INT);
                    $res->bindParam(':area', $area, \PDO::PARAM_INT);
                    $res->execute();
                }
            }
            catch (\Exception $e) {
                logDatabaseError($e, __METHOD__);
            }
        }

        $data['success'] = true; 
        $data['message'] = trans('MSG_SUCCESS_EDIT');
        $_SESSION['flash'] = message('success', '', $data['message'], ''); // . $exception
        echo json_encode($data);
        return false;
    } catch (\Exception $e) {
        logDatabaseError($e, __METHOD__);
        $data = [];
        $data['success'] = false; 
        $data['message'] = trans('MSG_ERR_DATA_UPDATE');
        $_SESSION['flash'] = message('danger', '', $data['message'], ''); // . $exception
        echo json_encode($data);
        return false;
    }

} elseif ($data['action'] == "profile") {

    if (!csrf_verify($post)) {
        $data = [];
        $data['success'] = false; 
        $data['message'] = message('warning', 'Ooops!', trans('FORM_ALREADY_SENT'),'');
    
        echo json_encode($data);
        return false;
    }

    $terms = "";
    if ($isAdmin) {

        $terms .= " data_admis = :data_admis, ";
        $terms .= " nivel = :nivel, ";
        $terms .= " AREA = :AREA, ";
        $terms .= " user_admin = :user_admin, ";
        $terms .= " max_cost_authorizing = :max_cost_authorizing, ";
        $terms .= " can_get_routed = :can_get_routed, ";

    } elseif ($data['area_admin']) {
        /* Gerente de área pode alterar o limite de autorização */
        $terms .= " max_cost_authorizing = :max_cost_authorizing, ";
    }

    $sql = "UPDATE usuarios SET 
                {$terms} 
                nome = :fullname, 
                email = :email, 
                fone = :phone 
			WHERE user_id = :user_id ";

    try {
        $res = $conn->prepare($sql);

        if ($isAdmin) {
            $res->bindParam(':data_admis', $data['hire_date'], \PDO::PARAM_STR);
            $res->bindParam(':nivel', $data['level'], \PDO::PARAM_INT);
            $res->bindParam(':AREA', $data['primary_area'], \PDO::PARAM_INT);
            $res->bindParam(':user_admin', $data['area_admin'], \PDO::PARAM_INT);
            $res->bindParam(':max_cost_authorizing', $data['max_cost_authorizing'], \PDO::PARAM_STR);
            $res->bindParam(':can_get_routed', $data['can_get_routed'], \PDO::PARAM_INT);
        } elseif ($data['area_admin']) {
            $res->bindParam(':max_cost_authorizing', $data['max_cost_authorizing'], \PDO::PARAM_STR);
        }

        $res->bindParam(':fullname', $data['fullname'], \PDO::PARAM_STR);
        $res->bindParam(':email', $data['email'], \PDO::PARAM_STR);
        $res->bindParam(':phone', $data['phone'], \PDO::PARAM_STR);
        $res->bindParam(':user_id', $_SESSION['s_uid'], \PDO::PARAM_INT);

        $res->execute();

        if ($isAdmin) {
            $sqlDel = "DELETE FROM usuarios_areas WHERE uarea_uid = :user_id ";
            try {
                $res = $conn->prepare($sqlDel);
                $res->bindParam(':user_id', $_SESSION['s_uid'], \PDO::PARAM_INT);
                $res->execute();

                foreach ($secondary_areas as $area) {
                    $sql = "INSERT INTO usuarios_areas (uarea_cod, uarea_uid, uarea_sid) VALUES (null, :user_id, :area)";
                    $res = $conn->prepare($sql);
                    $res->bindParam(':user_id', $_SESSION['s_uid'], \PDO::PARAM_INT);
                    $res->bindParam(':area', $area, \PDO::PARAM_INT);
                    $res->execute();
                }
            }
            catch (\Exception $e) {
                logDatabaseError($e, __METHOD__);
                $erro = true;
            }

            /* Áreas para gerenciar */
            $sqlDel = "DELETE FROM users_x_area_admin WHERE user_id = :user_id ";
            try {
                $res = $conn->prepare($sqlDel);
                $res->bindParam(':user_id', $_SESSION['s_uid'], \PDO::PARAM_INT);
                $res->execute();
                foreach ($areas_to_admin as $area) {
                    $sql = "INSERT INTO users_x_area_admin (id, user_id, area_id) VALUES (null, :user_id, :area)";
                    $res = $conn->prepare($sql);
                    $res->bindParam(':user_id', $_SESSION['s_uid'], \PDO::PARAM_INT);
                    $res->bindParam(':area', $area, \PDO::PARAM_INT);
                    $res->execute();
                }
            }
            catch (\Exception $e) {
                logDatabaseError($e, __METHOD__);
            }
        }
        
        $data['success'] = true; 
        $data['profile'] = true; 

        $_SESSION["s_usuario_nome"] = $data['fullname'];
        $_SESSION["s_area_admin"] = $data['area_admin'];

        $data['message'] = trans('MSG_SUCCESS_EDIT');
        $_SESSION['flash'] = message('success', '', $data['message'], '');
    } catch (\Exception $e) {
        logDatabaseError($e, __METHOD__);
        $data = [];
        $data['success'] = false; 
        $data['message'] = trans('MSG_ERR_DATA_UPDATE'); // . $exception
        $_SESSION['flash'] = message('danger', '', $data['message'], '');
        echo json_encode($data);
        return false;
    }

} elseif ($data['action'] == "new") {

    if ((int)$_SESSION['s_nivel'] != 1 && (int)$_SESSION['s_area_admin'] != 1) {
        $data = [];
        $data['success'] = false; 
        $data['message'] = message('warning', 'Ooops!', trans('MSG_NOT_ALLOWED'),'');
        echo json_encode($data);
        return false;
    }

    if (!$isAdmin) {
        /* Significa que é gerente de área - Só pode cadastrar usuários para o próprio cliente e áreas geridas */
        $editorInfo = getUserById($conn, $_SESSION['s_uid']);
        unset($editorInfo['password']);
        unset($editorInfo['hash']);


        /* Por ora, um gerente de área pode cadastrar um usuário para outro cliente */
        // if ($editorInfo['user_client'] != $data['user_client']) {
        //     $data['success'] = false; 
        //     $data['message'] = message('warning', 'Ooops!', trans('MSG_YOU_CANT_SELECT_DIFFERENT_CLIENT'),'');
        //     echo json_encode($data);
        //     return false;
        // }

        // Buscando as áreas gerenciadas pelo editor
        $managedAreas = getManagedAreasByUser($conn, $_SESSION['s_uid']);
        if (empty($managedAreas)) {
            $data = [];
            $data['success'] = false; 
            $data['message'] = message('warning', 'Ooops!', trans('MSG_NOT_ALLOWED'),'');
            echo json_encode($data);
            return false;
        }

        if (!in_array($data['primary_area'], array_column($managedAreas, 'sis_id'))) {
            $data = [];
            $data['success'] = false; 
            $data['message'] = message('warning', 'Ooops!', trans('MSG_YOU_CANT_SELECT_DIFFERENT_AREA'),'');
            echo json_encode($data);
            return false;
        }

    }


    $sql = "SELECT login FROM usuarios WHERE login = :login";
    $res = $conn->prepare($sql);
    $res->bindParam(':login', $data['login_name'], \PDO::PARAM_STR);

    $res->execute();

    $found = $res->rowCount();

    if ($found) {
        $data = [];
        $data['success'] = false; 
        $data['message'] = message('warning', 'Ooops!', trans('USERNAME_ALREADY_EXISTS'),'');
    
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
    

    $sql = "INSERT INTO usuarios 
            (
                login, nome, user_client, user_department, hash, data_inc, data_admis, email, 
                fone, nivel, AREA, user_admin, max_cost_authorizing, can_route, can_get_routed, user_bgcolor, user_textcolor
            ) 
            VALUES 
            (
                :login_name,
                :fullname,
                :user_client,
                :user_department,
                :hash,
                :subscribe_date,
                :hire_date,
                :email,
                :phone,
                :level,
                :primary_area,
                :area_admin,
                :max_cost_authorizing,
                :can_route,
                :can_get_routed,
                :bgcolor,
                :textcolor
            )";

    try {
        $res = $conn->prepare($sql);
        $res->bindParam(':login_name', $data['login_name'], \PDO::PARAM_STR);
        $res->bindParam(':fullname', $data['fullname'], \PDO::PARAM_STR);
        $res->bindParam(':user_client', $data['user_client'], \PDO::PARAM_INT);
        $res->bindParam(':user_department', $data['user_department'], \PDO::PARAM_INT);
        $res->bindParam(':hash', $data['hash'], \PDO::PARAM_STR);
        $res->bindParam(':subscribe_date', $data['subscribe_date'], \PDO::PARAM_STR);
        $res->bindParam(':hire_date', $data['hire_date'], \PDO::PARAM_STR);
        $res->bindParam(':email', $data['email'], \PDO::PARAM_STR);
        $res->bindParam(':phone', $data['phone'], \PDO::PARAM_STR);
        $res->bindParam(':level', $data['level'], \PDO::PARAM_INT);
        $res->bindParam(':primary_area', $data['primary_area'], \PDO::PARAM_INT);
        $res->bindParam(':area_admin', $data['area_admin'], \PDO::PARAM_INT);
        $res->bindParam(':max_cost_authorizing', $data['max_cost_authorizing'], \PDO::PARAM_STR);
        $res->bindParam(':can_route', $data['can_route'], \PDO::PARAM_INT);
        $res->bindParam(':can_get_routed', $data['can_get_routed'], \PDO::PARAM_INT);
        $res->bindParam(':bgcolor', $data['bgcolor'], \PDO::PARAM_STR);
        $res->bindParam(':textcolor', $data['textcolor'], \PDO::PARAM_STR);
        
        $res->execute();
    }
    catch (\Exception $e) {
        logDatabaseError($e, __METHOD__);
        $data = [];
        $data['success'] = false; 
        $data['message'] = trans('MSG_ERR_SAVE_RECORD'); // . $exception
        $_SESSION['flash'] = message('danger', '', $data['message'], '');
        echo json_encode($data);
        return false;
    }

    $uid = $conn->lastInsertId();

    foreach ($secondary_areas as $area) {
        $sql = "INSERT INTO usuarios_areas (uarea_cod, uarea_uid, uarea_sid) VALUES (null, :uid, :area)";
        

        try {
            $res = $conn->prepare($sql);
            $res->bindParam(':uid', $uid, \PDO::PARAM_INT);
            $res->bindParam(':area', $area, \PDO::PARAM_INT);
            $res->execute();
        }
        catch (\Exception $e) {
            logDatabaseError($e, __METHOD__);
        }
    }

    /* Áreas para gerenciar */
    foreach ($areas_to_admin as $area) {
        $sql = "INSERT INTO users_x_area_admin (id, user_id, area_id) VALUES (null, :uid, :area)";

        try {
            $res = $conn->prepare($sql);
            $res->bindParam(':uid', $uid, \PDO::PARAM_INT);
            $res->bindParam(':area', $area, \PDO::PARAM_INT);
            $res->execute();
        }
        catch (\Exception $e) {
            logDatabaseError($e, __METHOD__);
        }
    }

    $data['success'] = true; 
    $data['message'] = trans('MSG_SUCCESS_INSERT');
    $_SESSION['flash'] = message('success', '', $data['message'], ''); //. $exception
    echo json_encode($data);
    return false;

} elseif ($data['action'] == "delete") {

    /* Não permitir a exclusão do próprio usuario autenticado */
    if ($_SESSION['s_uid'] == $data['cod']) {
        $data = [];
        $data['success'] = false; 
        $data['message'] = trans('MSG_CANT_DEL_SYSTEM_REGISTER');
        $_SESSION['flash'] = message('danger', '', $data['message'], '');
        echo json_encode($data);
        return false;
    }

    if (!canUserManageUser($conn, (int)$_SESSION['s_uid'], $data['cod'])) {
        $data = [];
        $data['success'] = false; 
        $data['message'] = message('warning', 'Ooops!', trans('MSG_NOT_ALLOWED'),'');
        echo json_encode($data);
        return false;
    }

    $sql = "SELECT * FROM ocorrencias WHERE aberto_por = :aberto_por OR operador = :operador";
    $res = $conn->prepare($sql);
    $res->bindParam(':aberto_por', $data['cod'], \PDO::PARAM_INT);
    $res->bindParam(':operador', $data['cod'], \PDO::PARAM_INT);
    $res->execute();

    $achou = $res->rowCount();

    if ($achou) {
        $data = [];
        $data['success'] = false; 
        $data['message'] = trans('MSG_CANT_DEL');
        $_SESSION['flash'] = message('danger', '', $data['message'], '');
        echo json_encode($data);
        return false;
    }

    $sql = "SELECT id FROM access_tokens WHERE user_id = :user_id";
    $res = $conn->prepare($sql);
    $res->bindParam(':user_id', $data['cod'], \PDO::PARAM_INT);
    $res->execute();

    $achou = $res->rowCount();

    if ($achou) {
        $data = [];
        $data['success'] = false; 
        $data['message'] = trans('MSG_CANT_DEL');
        $_SESSION['flash'] = message('danger', '', $data['message'], '');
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


    /* Desvincula os ativos e atualiza o departamento se a configuração existir */
    $newDepartment = getConfigValue($conn, 'ASSETS_AUTO_DEPARTMENT');
    $updateAssets = updateAssetsTookOffUser($conn, $data['cod'], $_SESSION['s_uid'], $newDepartment);
    
    $sql =  "DELETE FROM usuarios WHERE user_id = :user_id";
    try {
        $res = $conn->prepare($sql);
        $res->bindParam(':user_id', $data['cod'], \PDO::PARAM_INT);
        $res->execute();
        $data['success'] = true; 
        $data['message'] = trans('OK_DEL');


        $sql = "DELETE FROM usuarios_areas WHERE uarea_uid = :user_id";
        
        try {
            $res = $conn->prepare($sql);
            $res->bindParam(':user_id', $data['cod'], \PDO::PARAM_INT);
            $res->execute();
        }
        catch (\Exception $e) {
            logDatabaseError($e, __METHOD__);
        }

        $sql = "DELETE FROM users_x_area_admin WHERE user_id = :user_id";
        
        try {
            $res = $conn->prepare($sql);
            $res->bindParam(':user_id', $data['cod'], \PDO::PARAM_INT);
            $res->execute();
        }
        catch (\Exception $e) {
            logDatabaseError($e, __METHOD__);
        }
        

        /* Excluir da user_notices também */
        $sql = "DELETE FROM user_notices WHERE user_id = :user_id";
        
        try {
            $res = $conn->prepare($sql);
            $res->bindParam(':user_id', $data['cod'], \PDO::PARAM_INT);
            $res->execute();
        }
        catch (\Exception $e) {
            logDatabaseError($e, __METHOD__);
        }

        $_SESSION['flash'] = message('success', '', $data['message'], '');
        echo json_encode($data);
        return false;
    } catch (\Exception $e) {
        $data = [];
        $data['success'] = false; 
        $data['message'] = trans('MSG_ERR_DATA_REMOVE');
        $_SESSION['flash'] = message('danger', '', $data['message'], '');
        echo json_encode($data);
        return false;
    }
}


if (!empty($data['lang'])) {

    $hasUL = "";
    $sqlUserLang = "SELECT upref_lang FROM uprefs WHERE upref_uid = :upref_uid";
    
    try {
        $execUserLang = $conn->prepare($sqlUserLang);
        $execUserLang->bindParam(':upref_uid', $_SESSION['s_uid'], \PDO::PARAM_INT);
    
        $execUserLang->execute();
        $hasUL = $execUserLang->rowcount();
        $rowUL = $execUserLang->fetch();

        if (!empty($hasUL)) {
            $qry = "UPDATE uprefs SET upref_lang = :upref_lang WHERE upref_uid = :upref_uid";
        } else {
            $qry = "INSERT INTO uprefs (upref_uid, upref_lang) values (:upref_uid, :upref_lang)";
        }

        try {
            $execQry = $conn->prepare($qry);
            $execQry->bindParam(':upref_uid', $_SESSION['s_uid'], \PDO::PARAM_INT);
            $execQry->bindParam(':upref_lang', $data['lang'], \PDO::PARAM_STR);
            $execQry->execute();
            $_SESSION['s_language'] = $data['lang'];
        }
        catch (\Exception $e) {
            logDatabaseError($e, __METHOD__);
        }
    }
    catch (\Exception $e) {
        logDatabaseError($e, __METHOD__);
    }
    
} else {
    $qry = "DELETE FROM uprefs WHERE upref_uid = :upref_uid";
    
    try {
        $execQry = $conn->prepare($qry);
        $execQry->bindParam(':upref_uid', $_SESSION['s_uid'], \PDO::PARAM_INT);
        $execQry->execute();
    }
    catch (\Exception $e) {
        logDatabaseError($e, __METHOD__);
    }

    $_SESSION['s_language'] = noHtml(getLastPartOfPath($config['conf_language']));
}


echo json_encode($data);