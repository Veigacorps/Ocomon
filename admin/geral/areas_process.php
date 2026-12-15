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
$data['system_areas'] = [1,2];

$data['area'] = treatArrayKeyValue($post, 'area');
$data['process_tickets'] = (isset($post['process_tickets']) ? ($post['process_tickets'] == "yes" ? 1 : 0) : 0);
$data['email'] = treatArrayKeyValue($post, 'email');
$data['screen_profile'] = treatArrayKeyValue($post, 'screen_profile', 'int');
$data['area_active'] = (isset($post['area_active']) ? ($post['area_active'] == "yes" ? 1 : 0) : 0);
$data['wt_profile'] = (isset($post['wt_profile']) ? noHtml($post['wt_profile']) : "");
$data['mod_tickets'] = (isset($post['mod_tickets']) ? ($post['mod_tickets'] == "yes" ? 1 : 0) : 0);
$data['mod_inventory'] = (isset($post['mod_inventory']) ? ($post['mod_inventory'] == "yes" ? 1 : 0) : 0);
$data['area_admins'] = treatArrayKeyValue($post, 'area_admins', 'int');


$data['pre_filters_own_config'] = (isset($post['pre_filters_own_config']) ? ($post['pre_filters_own_config'] == "yes" ? 1 : 0) : 0);


$data['pre_filters'] = "";
if ($data['pre_filters_own_config']) {
    /** Tratamento para os pré filtros de categorias para tipos de solicitações */
    $textPreFilters = "";
    $data['pre_filters'] = (isset($post['pre_filters_hidden']) ? noHtml($post['pre_filters_hidden']) : "");
    if (!empty($data['pre_filters'])) {
        $array_pre_filters = explode(',', $data['pre_filters']);
        // percorrer o array e verificar se cada elemento é um inteiro entre 1 e 6 (número de categorias existentes)
        foreach ($array_pre_filters as $pre_filter) {
            $pre_filter = intval($pre_filter);
            if ($pre_filter > 0 && $pre_filter <= 6) {
                if (strlen($textPreFilters) > 0)
                    $textPreFilters .= ",";
                $textPreFilters .= $pre_filter;
            }
        }
        $data['pre_filters'] = $textPreFilters;
    }
}


$data['dynamic_mode'] = (isset($post['dynamic_mode']) ? ($post['dynamic_mode'] == "yes" ? 2 : 1) : 1);

/* Os pré-filtros só serão gravados se a abertura dinâmica estiver habilitada */
if ($data['dynamic_mode'] == 1) {
    $data['pre_filters_own_config'] = 0;
    $data['pre_filters'] = "";
}

$data['areaToOwnArea'] = (isset($post['areaToOwnArea']) ? ($post['areaToOwnArea'] == "yes" ? 1 : 0) : 0);
$data['default_areaOwnArea'] = (isset($post['default_areaOwnArea']) ? ($post['default_areaOwnArea'] == "on" ? 1 : 0) : 0);
$data['default_area'] = (isset($post['default_area']) ? $post['default_area'] : []);

/* Unidades específicas que poderão ser acessadas pela área na parte de inventário */
$data['asset_client'] = (isset($post['asset_client']) && !empty(array_filter($post['asset_client'], function($v) { return !empty($v); })) ? array_map('noHtml', $post['asset_client']) : []);
$data['asset_unit'] = (isset($post['asset_unit']) && !empty(array_filter($post['asset_unit'], function($v) { return !empty($v); })) ? array_map('noHtml', $post['asset_unit']) : []);
$data['deleteClientLimitation'] = (isset($post['deleteClientLimitation']) ? $post['deleteClientLimitation'] : []);


$data['months'] = (isset($post['months']) && $post['months'] > 0 ? (int)$post['months'] : 12);
$modules = [];
if ($data['mod_tickets'] == 1) $modules[] = 1; /* ocorrencias */
if ($data['mod_inventory'] == 1) $modules[] = 2; /* inventário */




/* Validações */
if ($data['action'] == "new" || $data['action'] == "edit") {

    if (empty($data['area']) || empty($data['email'])) {
        $fieldId = (empty($data['area']) ? 'area' : 'email');
        $data = [];
        $data['success'] = false; 
        $data['field_id'] = $fieldId;
        $data['message'] = message('warning', 'Ooops!', trans('MSG_EMPTY_DATA'),'');
        echo json_encode($data);
        return false;
    }

    if (!filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
        $data = [];
        $data['success'] = false; 
        $data['field_id'] = "email";
        $data['message'] = message('warning', '', trans('WRONG_FORMATTED_URL'), '');
        echo json_encode($data);
        return false;
    }

    if (($data['default_areaOwnArea'] == 0 ) && empty($data['default_area'])) {
        $data = [];
        $data['success'] = false; 
        // $data['field_id'] = (empty($data['area']) ? 'area' : 'email');
        $data['message'] = message('warning', 'Ooops!', trans('NEED_DEFINE_ONE_AREA_AS_DEFAULT'),'');
        echo json_encode($data);
        return false;
    }

    if ((($data['default_areaOwnArea'] == 1  && count($data['default_area']) > 0) || count($data['default_area']) > 1) ) {
        $data = [];
        $data['success'] = false; 
        $data['message'] = message('warning', 'Ooops!', trans('NEED_DEFINE_ONLY_ONE_AREA_AS_DEFAULT'),'');
        echo json_encode($data);
        return false;
    }

}

if ($data['action'] == 'new') {

    $sql = "SELECT sis_id FROM sistemas WHERE sistema = :area";
    $res = $conn->prepare($sql);
    $res->bindParam(':area', $data['area'], \PDO::PARAM_STR);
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
                sistemas 
                (
                    sistema, 
                    sis_status, 
                    sis_email, 
                    sis_atende, 
                    sis_screen, 
                    sis_wt_profile, 
                    sis_months_done,
                    sis_opening_mode,
                    sis_cat_chain_at_opening,
                    use_own_config_cat_chain

                ) 
                VALUES 
                (
                    :area,
                    :area_active,
                    :email,
                    :process_tickets,
                    :screen_profile,
                    :wt_profile,
                    :months,
                    :dynamic_mode,
                    :pre_filters,
                    :pre_filters_own_config
                )";


    try {
        $res = $conn->prepare($sql);
        $res->bindParam(':area', $data['area'], \PDO::PARAM_STR);
        $res->bindParam(':area_active', $data['area_active'], \PDO::PARAM_INT);
        $res->bindParam(':email', $data['email'], \PDO::PARAM_STR);
        $res->bindParam(':process_tickets', $data['process_tickets'], \PDO::PARAM_INT);
        $res->bindParam(':screen_profile', $data['screen_profile'], \PDO::PARAM_INT);
        $res->bindParam(':wt_profile', $data['wt_profile'], \PDO::PARAM_INT);
        $res->bindParam(':months', $data['months'], \PDO::PARAM_INT);
        $res->bindParam(':dynamic_mode', $data['dynamic_mode'], \PDO::PARAM_INT);
        $res->bindParam(':pre_filters', $data['pre_filters'], \PDO::PARAM_STR);
        $res->bindParam(':pre_filters_own_config', $data['pre_filters_own_config'], \PDO::PARAM_INT);
        $res->execute();

        $areaId = $conn->lastInsertId();
        $data['success'] = true; 
        $data['message'] = trans('MSG_SUCCESS_INSERT');

        $data['default_areaId'] = ($data['default_areaOwnArea'] == 1 ? $areaId : "");
        if (empty($data['default_areaId']) && !empty($data['default_area'])) {
            foreach ($data['default_area'] as $key => $value) {
                $data['default_areaId'] = $key;
            }
        }


        /* Módulos de acesso */
        foreach ($modules as $mod) {
            $sql = "INSERT INTO permissoes 
                (
                    perm_area, 
                    perm_modulo
                )
                VALUES 
                (
                   :area, 
                   :modulo
                )
                ";
            try {
                $res = $conn->prepare($sql);
                $res->bindParam(':area', $areaId, \PDO::PARAM_INT);
                $res->bindParam(':modulo', $mod, \PDO::PARAM_INT);
                $res->execute();
            }
            catch (\Exception $e) {
                // $exception .= "<hr>" . $e->getMessage() . "<hr>" . $sql;
                pdoDebug(DEBUG_MODE, $e);
            }
        }


        /**
         * Inserção da limitação de acesso às unidades específicas no módulo de inventário
         */

        if (!empty($data['asset_unit'])) {
            foreach ($data['asset_unit'] as $unit) {
                
                if (!empty($unit)) {
                    $sql = "INSERT INTO areas_x_units 
                    (
                        area_id, unit_id
                    )
                    VALUES 
                    (
                        :area_id, :unit_id
                    )";
                
                    try {
                        $res = $conn->prepare($sql);
                        $res->bindParam(':area_id', $areaId, \PDO::PARAM_INT);
                        $res->bindParam(':unit_id', $unit, \PDO::PARAM_INT);
                        $res->execute();
                    } catch (\Exception $e) {
                        $exception .= '<hr />' . $e->getMessage();
                        pdoDebug(DEBUG_MODE, $e);
                    }
                }
            }
        }


        /* Se for do tipo que presta atendimento, tem a possibilidade de abrir chamado para ela mesma */
        if ($data['process_tickets'] == 1 && $data['areaToOwnArea'] == 1) {
            $sql = "INSERT INTO areaxarea_abrechamado 
                        (
                            area, area_abrechamado
                        )
                        VALUES
                        (
                            :area, :area
                        )
            ";
            try {
                $res = $conn->prepare($sql);
                $res->bindParam(':area', $areaId, \PDO::PARAM_INT);
                $res->execute();
            }
            catch (\Exception $e) {
                pdoDebug(DEBUG_MODE, $e);
                $exception .= "<hr>" . $e->getMessage() . "<hr>" . $sql;
            }
        }


        /* atualizar as configurações de áreas que podem enviar chamados para a área recém criada */
        if (isset($post['areaFrom'])) {
            foreach ($post['areaFrom'] as $key => $value) {
                if ($value == 'yes') {
                    $sql = "INSERT INTO areaxarea_abrechamado 
                            (
                                area, area_abrechamado
                            )
                            VALUES
                            (
                                :area, :key
                            )
                    ";
                    try {
                        $res = $conn->prepare($sql);
                        $res->bindParam(':area', $areaId, \PDO::PARAM_INT);
                        $res->bindParam(':key', $key, \PDO::PARAM_INT);
                        $res->execute();
                    }
                    catch (\Exception $e) {
                        $exception .= "<hr>" . $e->getMessage() . "<hr>" . $sql;
                        pdoDebug(DEBUG_MODE, $e);
                    }
                }
            }
        }

        /* atualizar as configurações de áreas que podem receber chamados da área recém criada */
        if (isset($post['areaTo'])) {
            foreach ($post['areaTo'] as $key => $value) {
                if ($value == 'yes') {
                    $sql = "INSERT INTO areaxarea_abrechamado 
                            (
                                area, area_abrechamado
                            )
                            VALUES
                            (
                                :key, :area
                            )
                    ";
                    try {
                        $res = $conn->prepare($sql);
                        $res->bindParam(':key', $key, \PDO::PARAM_INT);
                        $res->bindParam(':area', $areaId, \PDO::PARAM_INT);
                        $res->execute();
                    }
                    catch (\Exception $e) {
                        $exception .= "<hr>" . $e->getMessage() . "<hr>" . $sql;
                        pdoDebug(DEBUG_MODE, $e);
                    }
                }
            }
        }


        /* Atualizar a área padrão para abertura de chamados */
        $sql = "UPDATE 
                    areaxarea_abrechamado 
                SET 
                    default_receiver = 1 
                WHERE 
                    area_abrechamado = :area AND 
                    area = :default_area
                ";
        try {
            $res = $conn->prepare($sql);
            $res->bindParam(':area', $areaId, \PDO::PARAM_INT);
            $res->bindParam(':default_area', $data['default_areaId'], \PDO::PARAM_INT);
            $res->execute();
        }
        catch (\Exception $e) {
            $exception .= "<hr>" . $e->getMessage() . "<hr>" . $sql;
            pdoDebug(DEBUG_MODE, $e);
        }

        $_SESSION['flash'] = message('success', '', $data['message'], '');
        echo json_encode($data);
        return false;
    } catch (\Exception $e) {
        $exception .= "<hr>" . $e->getMessage() . "<hr>" . $sql;
        pdoDebug(DEBUG_MODE, $e);
        $data = [];
        $data['success'] = false; 
        $data['message'] = trans('MSG_ERR_SAVE_RECORD');
        $_SESSION['flash'] = message('danger', '', $data['message'], '');
        echo json_encode($data);
        return false;
    }

} elseif ($data['action'] == 'edit') {


    $sql = "SELECT sis_id FROM sistemas WHERE sistema = :area AND sis_id <> :cod";
    $res = $conn->prepare($sql);
    $res->bindParam(':area', $data['area'], \PDO::PARAM_STR);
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


    $data['default_areaId'] = ($data['default_areaOwnArea'] == 1 ? $data['cod'] : "");
    if (empty($data['default_areaId']) && !empty($data['default_area'])) {
        foreach ($data['default_area'] as $key => $value) {
            $data['default_areaId'] = $key;
        }
    }

    $sql = "UPDATE sistemas SET 
            
            sistema = :area, 
            sis_status = :area_active, 
            sis_email = :email, 
            sis_screen = :screen_profile,  
            sis_atende = :process_tickets, 
            sis_wt_profile = :wt_profile, 
            sis_months_done = :months, 
            sis_opening_mode = :dynamic_mode,
            sis_cat_chain_at_opening = :pre_filters,
            use_own_config_cat_chain = :pre_filters_own_config

            WHERE sis_id = :cod";
    try {
        $res = $conn->prepare($sql);
        $res->bindParam(':area', $data['area'], \PDO::PARAM_STR);
        $res->bindParam(':area_active', $data['area_active'], \PDO::PARAM_INT);
        $res->bindParam(':email', $data['email'], \PDO::PARAM_STR);
        $res->bindParam(':process_tickets', $data['process_tickets'], \PDO::PARAM_INT);
        $res->bindParam(':screen_profile', $data['screen_profile'], \PDO::PARAM_INT);
        $res->bindParam(':wt_profile', $data['wt_profile'], \PDO::PARAM_INT);
        $res->bindParam(':months', $data['months'], \PDO::PARAM_INT);
        $res->bindParam(':dynamic_mode', $data['dynamic_mode'], \PDO::PARAM_INT);
        $res->bindParam(':pre_filters', $data['pre_filters'], \PDO::PARAM_STR);
        $res->bindParam(':pre_filters_own_config', $data['pre_filters_own_config'], \PDO::PARAM_INT);
        $res->bindParam(':cod', $data['cod'], \PDO::PARAM_INT);
        $res->execute();
        $data['success'] = true; 
        $data['message'] = trans('MSG_SUCCESS_EDIT');

        $sql = "DELETE FROM permissoes WHERE perm_area = :cod";
        try {
            $res = $conn->prepare($sql);
            $res->bindParam(':cod', $data['cod'], \PDO::PARAM_INT);
            $res->execute();

            /* Módulos de acesso */
            foreach ($modules as $mod) {
                $sql = "INSERT INTO permissoes 
                    (
                        perm_area, 
                        perm_modulo
                    )
                    VALUES 
                    (
                       :cod, 
                       :modulo
                    )
                    ";
                try {
                    $res = $conn->prepare($sql);
                    $res->bindParam(':cod', $data['cod'], \PDO::PARAM_INT);
                    $res->bindParam(':modulo', $mod, \PDO::PARAM_INT);
                    $res->execute();
                }
                catch (\Exception $e) {
                    $exception .= "<hr>" . $e->getMessage() . "<hr>" . $sql;
                    pdoDebug(DEBUG_MODE, $e);
                }
            }
        }
        catch (\Exception $e) {
            $exception .= "<hr>" . $e->getMessage() . "<hr>" . $sql;
            pdoDebug(DEBUG_MODE, $e);
        }


        /* Deleta os registros para a área (depois serão reinseridos) */
        $sql = "DELETE FROM areas_x_units WHERE area_id = :cod";
        try {
            $res = $conn->prepare($sql);
            $res->bindParam(':cod', $data['cod'], \PDO::PARAM_INT);
            $res->execute();
        }
        catch (\Exception $e) {
            $exception .= "<hr>" . $e->getMessage() . "<hr>" . $sql;
            pdoDebug(DEBUG_MODE, $e);
        }
        
        /**
         * Inserção da limitação de acesso às unidades específicas no módulo de inventário
         */

        if (!empty($data['asset_unit'])) {
            foreach ($data['asset_unit'] as $unit) {
                
                if (!empty($unit)) {
                    $sql = "INSERT INTO areas_x_units 
                    (
                        area_id, unit_id
                    )
                    VALUES 
                    (
                        :cod, :unit
                    )";
                
                    try {
                        $res = $conn->prepare($sql);
                        $res->bindParam(':cod', $data['cod'], \PDO::PARAM_INT);
                        $res->bindParam(':unit', $unit, \PDO::PARAM_INT);
                        $res->execute();

                    } catch (\Exception $e) {
                        $exception .= '<hr />' . $e->getMessage();
                        pdoDebug(DEBUG_MODE, $e);
                    }
                }
            }
        }

        /* Se alguma limitação de cliente/unidade for removida */
        if (!empty($data['deleteClientLimitation'])) {
            $i = 0;
            foreach ($data['deleteClientLimitation'] as $client) {
                // $sql = "DELETE FROM areas_x_units WHERE id = '" . $data['deleteClientLimitation'][$i] . "'";

                $sql = "DELETE 
                            areas_x_units 
                        FROM 
                            areas_x_units 
                        INNER JOIN instituicao ON instituicao.inst_cod = areas_x_units.unit_id
                            
                        WHERE 
                            instituicao.inst_client = :client
                        ";
                try {
                    $res = $conn->prepare($sql);
                    $res->bindParam(':client', $client, \PDO::PARAM_INT);
                    $res->execute();
                }
                catch (\Exception $e) {
                    $exception .= "<hr>" . $e->getMessage();
                    pdoDebug(DEBUG_MODE, $e);
                }
                $i++;
            }
        }
        


        /* Remove todas as configurações sobre que áreas podem abrir ou receber chamados da área editada */
        $sql = "DELETE FROM 
                    areaxarea_abrechamado 
                WHERE 
                    area = :cod
                OR 
                    area_abrechamado = :cod ";
        try {
            $res = $conn->prepare($sql);
            $res->bindParam(':cod', $data['cod'], \PDO::PARAM_INT);
            $res->execute();
        
            $duplicateKey = false;

            /* atualizar as configurações de áreas que podem enviar chamados para a área editada */
            if (isset($post['areaFrom']) && $data['process_tickets'] == 1) {
                foreach ($post['areaFrom'] as $key => $value) {
                    if ($value == 'yes') {
                        if ($key == $data['cod']) $duplicateKey = true;
                        $sql = "INSERT INTO areaxarea_abrechamado 
                                (
                                    area, area_abrechamado
                                )
                                VALUES
                                (
                                    :cod, :key
                                )
                        ";
                        try {
                            $res = $conn->prepare($sql);
                            $res->bindParam(':cod', $data['cod'], \PDO::PARAM_INT);
                            $res->bindParam(':key', $key, \PDO::PARAM_INT);
                            $res->execute();
                        }
                        catch (\Exception $e) {
                            $exception .= "<hr>" . $e->getMessage() . "<hr>" . $sql;
                            pdoDebug(DEBUG_MODE, $e);
                        }
                    }
                }
            }

            /* atualizar as configurações de áreas que podem receber chamados da área editada */
            if (isset($post['areaTo'])) {
                foreach ($post['areaTo'] as $key => $value) {
                    if ($value == 'yes' && ($key != $data['cod'] || !$duplicateKey)) {
                        $sql = "INSERT INTO areaxarea_abrechamado 
                                (
                                    area, area_abrechamado
                                )
                                VALUES
                                (
                                    :key, :cod
                                )
                        ";
                        try {
                            $res = $conn->prepare($sql);
                            $res->bindParam(':key', $key, \PDO::PARAM_INT);
                            $res->bindParam(':cod', $data['cod'], \PDO::PARAM_INT);
                            $res->execute();
                        }
                        catch (\Exception $e) {
                            $exception .= "<hr>" . $e->getMessage() . "<hr>" . $sql;
                            pdoDebug(DEBUG_MODE, $e);
                        }
                    }
                }
            }            
        
            /* Atualizar a área padrão para abertura de chamados - PARTE 1 */
            $sql = "UPDATE 
                        areaxarea_abrechamado 
                    SET 
                        default_receiver = 0 
                    WHERE 
                        area_abrechamado = :cod
                    ";
            try {
                $res = $conn->prepare($sql);
                $res->bindParam(':cod', $data['cod'], \PDO::PARAM_INT);
                $res->execute();
            }
            catch (\Exception $e) {
                $exception .= "<hr>" . $e->getMessage() . "<hr>" . $sql;
                pdoDebug(DEBUG_MODE, $e);
            }

            /* Atualizar a área padrão para abertura de chamados - PARTE 2*/
            $sql = "UPDATE 
                        areaxarea_abrechamado 
                    SET 
                        default_receiver = 1 
                    WHERE 
                        area_abrechamado = :cod AND 
                        area = :default_area_id
                    ";
            try {
                $res = $conn->prepare($sql);
                $res->bindParam(':cod', $data['cod'], \PDO::PARAM_INT);
                $res->bindParam(':default_area_id', $data['default_areaId'], \PDO::PARAM_INT);
                $res->execute();
            }
            catch (\Exception $e) {
                $exception .= "<hr>" . $e->getMessage() . "<hr>" . $sql;
                pdoDebug(DEBUG_MODE, $e);
            }
        
        
        } catch (\Exception $e) {
            $exception .= "<hr>" . $e->getMessage() . "<hr>" . $sql;
            pdoDebug(DEBUG_MODE, $e);
        }


        /* Admins da área */
        $tmp_values = [];
        $users_admins = [];
        if (!empty($data['area_admins'])) {
            
            /* Desmarca todos os users admins (área primária) até então */
            $sql = "UPDATE usuarios SET user_admin = 0 WHERE AREA = :cod";
            try {
                $res = $conn->prepare($sql);
                $res->bindParam(':cod', $data['cod'], \PDO::PARAM_INT);
                $res->execute();

                /* Atualizando os usuários definidos no formulário de atualização */
                $tmp_values = explode(",", $data['area_admins']);
                $users_admins = array_map('intval', $tmp_values);
    
                foreach ($users_admins as $user) {
                    $sql = "UPDATE usuarios SET user_admin = 1 WHERE user_id = :user_id";
                    try {
                        $res = $conn->prepare($sql);
                        $res->bindParam(':user_id', $user, \PDO::PARAM_INT);
                        $res->execute();
                    }
                    catch (\Exception $e) {
                        $exception .= "<hr>" . $e->getMessage();
                        pdoDebug(DEBUG_MODE, $e);
                    }
                }
            }
            catch (\Exception $e) {
                $exception .= "<hr>" . $e->getMessage();
                pdoDebug(DEBUG_MODE, $e);
            }

            
            /**
             * Remove todas as entradas referente às áreas secundárias
             */
            $sql = "DELETE FROM users_x_area_admin WHERE area_id = :cod";
            try {
                $res = $conn->prepare($sql);
                $res->bindParam(':cod', $data['cod'], \PDO::PARAM_INT);
                $res->execute();


                /* Atualizando os usuários definidos no formulário de atualização */
                $tmp_values = explode(",", $data['area_admins']);
                $users_admins = array_map('intval', $tmp_values);
    
                foreach ($users_admins as $user) {
                    $sql = "INSERT INTO users_x_area_admin 
                                (id, user_id, area_id)
                            VALUES
                                (NULL, :user, :cod)";
                    try {
                        $res = $conn->prepare($sql);
                        $res->bindParam(':user', $user, \PDO::PARAM_INT);
                        $res->bindParam(':cod', $data['cod'], \PDO::PARAM_INT);
                        $res->execute();
                    }
                    catch (\Exception $e) {
                        $exception .= "<hr>" . $e->getMessage();
                        pdoDebug(DEBUG_MODE, $e);
                    }
                }
            }
            catch (\Exception $e) {
                $exception .= "<hr>" . $e->getMessage();
                pdoDebug(DEBUG_MODE, $e);
            }
            
        } else {
            /* Desmarca todos os users admins (área primária) até então */
            $sql = "UPDATE usuarios SET user_admin = 0 WHERE AREA = :cod";
            try {
                $res = $conn->prepare($sql);
                $res->bindParam(':cod', $data['cod'], \PDO::PARAM_INT);
                $res->execute();
            }
            catch (\Exception $e) {
                $exception .= "<hr>" . $e->getMessage();
                pdoDebug(DEBUG_MODE, $e);
            }

            /* Desmarca todos os users admins (áreas secundárias) até então */
            $sql = "DELETE FROM users_x_area_admin WHERE area_id = :cod";
            try {
                $res = $conn->prepare($sql);
                $res->bindParam(':cod', $data['cod'], \PDO::PARAM_INT);
                $res->execute();
            }
            catch (\Exception $e) {
                $exception .= "<hr>" . $e->getMessage();
                pdoDebug(DEBUG_MODE, $e);
            }
        }


        $_SESSION['flash'] = message('success', '', $data['message'], '');
        echo json_encode($data);
        return false;
    } catch (\Exception $e) {
        $exception .= "<hr>" . $e->getMessage() . "<hr>" . $sql;
        pdoDebug(DEBUG_MODE, $e);
        $data = [];
        $data['success'] = false; 
        $data['message'] = trans('MSG_ERR_DATA_UPDATE');
        $_SESSION['flash'] = message('danger', '', $data['message'], '');
        echo json_encode($data);
        return false;
    }

} elseif ($data['action'] == 'delete') {


    $config = getConfig($conn);
    $configAreaByEmail = getConfigValue($conn, 'API_TICKET_BY_MAIL_AREA');
    $configAreaLdapNewUsers = getConfigValue($conn, 'LDAP_AREA_TO_BIND_NEWUSERS');

    /* Confere se não está configurada para receber os alertas de garantia */
    if ($config['conf_wrty_area'] == $data['cod']) {
        $data = [];
        $data['success'] = false; 
        $data['message'] = trans('MSG_CANT_DEL');
        $_SESSION['flash'] = message('danger', '', $data['message'], '');
        echo json_encode($data);
        return false;
    }

    /* Confere se não está configurada para receber chamados abertos por e-mail*/
    if ($configAreaByEmail == $data['cod']) {
        $data = [];
        $data['success'] = false; 
        $data['message'] = trans('MSG_CANT_DEL');
        $_SESSION['flash'] = message('danger', '', $data['message'], '');
        echo json_encode($data);
        return false;
    }

    /* Confere se não está configurada para receber novos usuários autenticados via LDAP*/
    if ($configAreaLdapNewUsers == $data['cod']) {
        $data = [];
        $data['success'] = false; 
        $data['message'] = trans('MSG_CANT_DEL');
        $_SESSION['flash'] = message('danger', '', $data['message'], '');
        echo json_encode($data);
        return false;
    }

    /* Confere se não é área padrão do sistema */
    if (in_array($data['cod'], $data['system_areas'])) {
        $data = [];
        $data['success'] = false; 
        $data['message'] = trans('MSG_CANT_DEL_SYSTEM_REGISTER');
        $_SESSION['flash'] = message('danger', '', $data['message'] . $exception, '');
        echo json_encode($data);
        return false;
    }

    /* Confere se não está configurada para recebimento de chamados de perfis */
    $sql = "SELECT conf_cod FROM configusercall 
            WHERE 
                conf_opentoarea  = :cod";
    try {
        $res = $conn->prepare($sql);
        $res->bindParam(':cod', $data['cod'], \PDO::PARAM_INT);
        $res->execute();
        if ($res->rowCount()) {
            $data = [];
            $data['success'] = false; 
            $data['message'] = trans('MSG_CANT_DEL');
            $_SESSION['flash'] = message('danger', '', $data['message'] . $exception, '');
            echo json_encode($data);
            return false;
        }
    }
    catch (\Exception $e) {
        $exception .= "<hr>" . $e->getMessage();
        pdoDebug(DEBUG_MODE, $e);
    }

    /* Confere se não está configurada como padrão para autocadastro */
    $sql = "SELECT conf_ownarea FROM configusercall 
            WHERE 
                conf_ownarea  = :cod AND
                conf_cod = 1 ";
    try {
        $res = $conn->prepare($sql);
        $res->bindParam(':cod', $data['cod'], \PDO::PARAM_INT);
        $res->execute();
        if ($res->rowCount()) {
            $data = [];
            $data['success'] = false; 
            $data['message'] = trans('MSG_CANT_DEL');
            $_SESSION['flash'] = message('danger', '', $data['message'] . $exception, '');
            echo json_encode($data);
            return false;
        }
    }
    catch (\Exception $e) {
        $exception .= "<hr>" . $e->getMessage();
        pdoDebug(DEBUG_MODE, $e);
    }

    /* Confere na tabela de usuários se a área está associada */
    $sql = "SELECT user_id FROM usuarios WHERE AREA = :cod ";
    $res = $conn->prepare($sql);
    $res->bindParam(':cod', $data['cod'], \PDO::PARAM_INT);
    $res->execute();
    if ($res->rowCount()) {
        $data = [];
        $data['success'] = false; 
        $data['message'] = trans('MSG_CANT_DEL');
        $_SESSION['flash'] = message('danger', '', $data['message'], '');
        echo json_encode($data);
        return false;
    }
    /* Confere na tabela de ocorrências se a área está associada */
    $sql = "SELECT numero FROM ocorrencias WHERE sistema = :cod ";
    $res = $conn->prepare($sql);
    $res->bindParam(':cod', $data['cod'], \PDO::PARAM_INT);
    $res->execute();
    if ($res->rowCount()) {
        $data = [];
        $data['success'] = false; 
        $data['message'] = trans('MSG_CANT_DEL');
        $_SESSION['flash'] = message('danger', '', $data['message'], '');
        echo json_encode($data);
        return false;
    }
    /* Confere na tabela de areas_x_issues se a área está associada */
    $sql = "SELECT prob_id FROM areas_x_issues WHERE area_id = :cod ";
    $res = $conn->prepare($sql);
    $res->bindParam(':cod', $data['cod'], \PDO::PARAM_INT);
    $res->execute();
    if ($res->rowCount()) {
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
    
        echo json_encode($data);
        return false;
    }

    /* Sem restrições para excluir a área */
    $sql = "DELETE FROM sistemas WHERE sis_id = :cod ";

    try {
        $res = $conn->prepare($sql);
        $res->bindParam(':cod', $data['cod'], \PDO::PARAM_INT);
        $res->execute();
        $data['success'] = true; 
        $data['message'] = trans('OK_DEL');

        /* Remove as permissões associadas */
        $sql = "DELETE FROM permissoes WHERE perm_area = :cod";
        try {
            $res = $conn->prepare($sql);
            $res->bindParam(':cod', $data['cod'], \PDO::PARAM_INT);
            $res->execute();
        }
        catch (\Exception $e) {
            $exception .= "<hr>" . $e->getMessage() . "<hr>" . $sql;
            pdoDebug(DEBUG_MODE, $e);
        }

        $sql = "DELETE FROM 
                    areaxarea_abrechamado 
                WHERE 
                    area = :cod 
                OR 
                    area_abrechamado = :cod";
        try {
            $res = $conn->prepare($sql);
            $res->bindParam(':cod', $data['cod'], \PDO::PARAM_INT);
            $res->execute();
        }
        catch (\Exception $e) {
            $exception .= "<hr>" . $e->getMessage() . "<hr>" . $sql;
            pdoDebug(DEBUG_MODE, $e);
        }

        /* Remove as permissões de inventário */
        $sql = "DELETE FROM areas_x_units WHERE area_id = :cod";
        try {
            $res = $conn->prepare($sql);
            $res->bindParam(':cod', $data['cod'], \PDO::PARAM_INT);
            $res->execute();
        }
        catch (\Exception $e) {
            $exception .= "<hr>" . $e->getMessage() . "<hr>" . $sql;
            pdoDebug(DEBUG_MODE, $e);
        }


        $_SESSION['flash'] = message('success', '', $data['message'], '');
        echo json_encode($data);
        return false;
    } catch (\Exception $e) {
        $exception .= "<hr>" . $e->getMessage() . "<hr>" . $sql;
        pdoDebug(DEBUG_MODE, $e);
        $data = [];
        $data['success'] = false; 
        $data['message'] = trans('MSG_ERR_DATA_REMOVE');
        $_SESSION['flash'] = message('danger', '', $data['message'], '');
        echo json_encode($data);
        return false;
    }
    
}

echo json_encode($data);