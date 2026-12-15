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
$now = date('Y-m-d H:i:s');

$config = getConfig($conn);

/* Para manter a compatibilidade com versões antigas */
$table = "equipxpieces";
$sqlTest = "SELECT * FROM {$table}";
try {
    $res = $conn->prepare($sqlTest);
    $res->execute();
}
catch (\Exception $e) {
    logDatabaseError($e, __METHOD__);
    $table = "equipXpieces";
}


$exception = "";
$screenNotification = "";
$need_serial = false;
$data = [];
$data['success'] = true;
$data['message'] = "";
$data['cod'] = treatarraykeyvalue($post, 'cod', 'int');
$data['action'] = treatArrayKeyValue($post, 'action');
$data['field_id'] = "";
$data['profile_id'] = treatarraykeyvalue($post, 'profile_id', 'int');
$data['client'] = treatArrayKeyValue($post, 'client', 'int');
$data['asset_unit'] = treatArrayKeyValue($post, 'asset_unit', 'int');
$data['asset_amount'] = treatArrayKeyValue($post, 'asset_amount', 'int') ?? 1;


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

$actionsWithUnit = ["new", "edit"];
if (in_array($data['action'], $actionsWithUnit)) {
    if (empty($data['asset_unit'])) {
        $data = [];
        $data['success'] = false; 
        $data['field_id'] = 'asset_unit';
        $data['message'] = message('warning', 'Ooops!', trans('MSG_EMPTY_DATA'),'');
        echo json_encode($data);
        return false;
    }
}



/* Quantidade máxima de registros por vez no cadastro em lote. */
$maxAmountEachTime = getConfigValue($conn, 'MAX_AMOUNT_BATCH_ASSETS_RECORD');
if (!isset($maxAmountEachTime)) {
    setConfigValue($conn, 'MAX_AMOUNT_BATCH_ASSETS_RECORD', 1);
    $maxAmountEachTime = 1;
}


$data['asset_tags'] = [];
$data['serial_numbers'] = [];
$data['asset_tags_and_serials'] = [];
if ($data['action'] == "new") {
    $data['asset_amount'] = ($data['asset_amount'] > $maxAmountEachTime ? $maxAmountEachTime : $data['asset_amount']);
    $data['asset_tags'] = (isset($post['asset_tags']) && !empty($post['asset_tags']) ? noHtml($post['asset_tags']) : []);
    $data['serial_numbers'] = (isset($post['serial_numbers']) && !empty($post['serial_numbers']) ? noHtml($post['serial_numbers']) : []);
}

$data['asset_tag'] = (isset($post['asset_tag']) && !empty($post['asset_tag']) ? noHtml($post['asset_tag']) : "");
$data['serial_number'] = (isset($post['serial_number']) && !empty($post['serial_number']) ? noHtml($post['serial_number']) : null);
$data['model'] = (isset($post['model']) && !empty($post['model']) ? (int)$post['model'] : "");
$data['is_product'] = (isset($post['is_product']) && !empty($post['is_product']) ? (int)$post['is_product'] : 0);



if ($data['asset_amount'] > 1) {
    
    $data['is_product'] = 0;
    /* Checagem das etiquetas fornecidas */
    if (empty($data['asset_tags'])) {
        $data['success'] = false; 
        $data['message'] = message('warning', 'Ooops!', trans('NUMBER_OF_TAGS_DOESNT_MATCH'),'');
        echo json_encode($data);
        return false;
    }
    
    $tags = explode(",", $data['asset_tags']);
    $tags = array_map("trim", $tags);
    $tags = array_map("noHtml", $tags);
    $tags = array_unique($tags);
    
    if (count($tags) != $data['asset_amount']) {
        $data = [];
        $data['success'] = false; 
        $data['message'] = message('warning', 'Ooops!', trans('NUMBER_OF_TAGS_DOESNT_MATCH'),'');
        echo json_encode($data);
        return false;
    } 
    
    /* Verificar se alguma das tags informadas já existe no sistema */
    $params = [];
    $placeholdersTags = createPlaceholders($tags);

    $sql = "SELECT 
                comp_inv
            FROM
                equipamentos
            WHERE
                comp_inv IN ({$placeholdersTags}) AND
                comp_inst = ?
                ";
    try {
        $result = $conn->prepare($sql);
        $params = array_merge($tags, [$data['asset_unit']]);
        $result->execute($params);
        if ($result->rowCount() > 0) {

            $row = $result->fetchAll();
            $repeatedTags = [];

            foreach ($row as $key => $value) {
                $repeatedTags[] = $value['comp_inv'];
            }

            $repeatedTagsText = implode(",", $repeatedTags);
            $repeatedTagsText = str_replace(",", ", ", $repeatedTagsText);

            $data = [];
            $data['success'] = false; 
            $data['message'] = message('warning', 'Ooops!', trans('AT_LEAST_ONE_TAG_ALREADY_EXISTS') . '<hr />' . $repeatedTagsText,'');
            echo json_encode($data);
            return false;
        }
    }
    catch (\Exception $e) {
        logDatabaseError($e, __METHOD__);
        $data = [];
        $data['success'] = false; 
        $data['message'] = message('warning', 'Ooops!', trans('SOME_ERROR_DONT_PROCEED'),'');
        echo json_encode($data);
        return false;
    }


    /* Conferir também na tabela de estoque (bases antigas) */
    $params = [];
    $placeholdersTags = createPlaceholders($tags);

    $sql = "SELECT 
                estoq_tag_inv 
            FROM 
                estoque 
            WHERE 
                estoq_tag_inv IN ({$placeholdersTags}) AND 
                estoq_tag_inst = ? 
            ";
    try {
        $result = $conn->prepare($sql);
        $params = array_merge($tags, [$data['asset_unit']]);
        $result->execute($params);
        if ($result->rowCount() > 0) {

            $row = $result->fetchAll();
            $repeatedTags = [];

            foreach ($row as $key => $value) {
                $repeatedTags[] = $value['comp_inv'];
            }

            $repeatedTagsText = implode(",", $repeatedTags);
            $repeatedTagsText = str_replace(",", ", ", $repeatedTagsText);


            $data = [];
            $data['success'] = false; 
            $data['message'] = message('warning', 'Ooops!', trans('AT_LEAST_ONE_TAG_ALREADY_EXISTS') . '<hr />' . $repeatedTagsText,'');
            echo json_encode($data);
            return false;
        }
    }
    catch (\Exception $e) {
        logDatabaseError($e, __METHOD__);
        $data = [];
        $data['success'] = false; 
        $data['message'] = message('warning', 'Ooops!', $e->getMessage(),'');
        echo json_encode($data);
        return false;
    }

    $data['asset_tags'] = $tags;

    /* Checagem dos números de série fornecidos */
    
    if (!empty($data['serial_numbers'])) {
        $serials = explode(",", $data['serial_numbers']);
        $serials = array_map("trim", $serials);
        $serials = array_map("noHtml", $serials);
        $serials = array_unique($serials);
        
        if (count($serials) != $data['asset_amount']) {
            $data = [];
            $data['success'] = false; 
            $data['message'] = message('warning', 'Ooops!', trans('NUMBER_OF_SERIALS_DOESNT_MATCH'),'');
            echo json_encode($data);
            return false;
        } 
        
        /* Verificar se algum dos seriais informados já existe para o mesmo modelo de ativo no sistema */
        $txtSerials = implode("','", $serials);
    
        $params = [];
        $placeholdersSerials = createPlaceholders($serials);
    
        $sql = "SELECT comp_sn FROM equipamentos WHERE comp_marca = ?
                    AND comp_sn IN ({$placeholdersSerials}) ";
        try {
            $result = $conn->prepare($sql);
            $params = array_merge([$data['model']], $serials);
            $result->execute($params);
            if ($result->rowCount() > 0) {
    
                $row = $result->fetchAll();
                $repeatedSerials = [];
    
                foreach ($row as $key => $value) {
                    $repeatedSerials[] = $value['comp_sn'];
                }
    
                $repeatedSerialsText = implode(",", $repeatedSerials);
                $repeatedSerialsText = str_replace(",", ", ", $repeatedSerialsText);
    
                $data = [];
                $data['success'] = false; 
                $data['message'] = message('warning', 'Ooops!', trans('AT_LEAST_ONE_SERIAL_ALREADY_EXISTS') . '<hr />' . $repeatedSerialsText,'');
                echo json_encode($data);
                return false;
            }
        }
        catch (\PDOException $e) {
            logDatabaseError($e, __METHOD__);
            $data = [];
            $data['success'] = false; 
            $data['message'] = message('warning', 'Ooops!', $e->getMessage(),'');
            echo json_encode($data);
            return false;
        }
    
        $data['serial_numbers'] = $serials;

        $data['asset_tags_and_serials'] = array_combine($data['asset_tags'], $data['serial_numbers']);

    } else {
        foreach ($data['asset_tags'] as $key => $value) {
            $data['asset_tags_and_serials'][$value] = "";
        }
    }


} else {
    $data['asset_tags'][] = $data['asset_tag'];
    $data['serial_numbers'][] = $data['serial_number'];
    $data['asset_tags_and_serials'] = array_combine($data['asset_tags'], $data['serial_numbers']);
}



/* Campos comuns a todos os tipos de ativos */
$data['asset_type'] = (isset($post['asset_type']) ? noHtml($post['asset_type']) : "");    
$data['manufacturer'] = (isset($post['manufacturer']) ? noHtml($post['manufacturer']) : "");
// $data['model'] = (isset($post['model']) ? noHtml($post['model']) : "");

$data['department'] = (isset($post['department']) ? (int)$post['department'] : null);
$data['part_number'] = treatArrayKeyValue($post, 'part_number');
$data['net_name'] = (isset($post['net_name']) && !empty($post['net_name']) ? str_slug($post['net_name']) : null);
$data['invoice_number'] = treatArrayKeyValue($post, 'invoice_number');
$data['cost_center'] = treatArrayKeyValue($post, 'cost_center', 'int');
$data['situation'] = treatArrayKeyValue($post, 'situation', 'int');
$data['price'] = (isset($post['price']) && !empty($post['price']) ? (float)priceDB(noHtml($post['price'])) : null);
$data['buy_date'] = (isset($post['buy_date']) && !empty($post['buy_date']) ? dateDB(noHtml($post['buy_date'])) : null);
$data['supplier'] = treatArrayKeyValue($post, 'supplier', 'int');
$data['assistance_type'] = treatArrayKeyValue($post, 'assistance_type', 'int');
$data['warranty_type'] = treatArrayKeyValue($post, 'warranty_type', 'int');
$data['warranty_time'] = treatArrayKeyValue($post, 'time_of_warranty', 'int');
$data['extra_info'] = treatArrayKeyValue($post, 'extra_info');
/* Apenas para exclusão de arquivos vinculados ao ativo */
$data['total_files_to_deal'] = (isset($post['cont']) ? noHtml($post['cont']) : 0);
/* Final dos campos comuns a todos os tipos de ativos */

$data['has_parent'] = (isset($post['has_parent']) ? ($post['has_parent'] == "yes" ? 1 : 0) : 0);
$data['parent_asset_tag'] = (isset($post['parent_asset_tag']) ? noHtml($post['parent_asset_tag']) : "");



/* Campos legados - Descontinuados */
$data['motherboard'] = (isset($post['motherboard']) ? noHtml($post['motherboard']) : null);
$data['processor'] = (isset($post['processor']) ? noHtml($post['processor']) : null);
$data['memory'] = (isset($post['memory']) ? noHtml($post['memory']) : null);
$data['video'] = (isset($post['video']) ? noHtml($post['video']) : null);
$data['sound'] = (isset($post['sound']) ? noHtml($post['sound']) : null);
$data['network'] = (isset($post['network']) ? noHtml($post['network']) : null);
$data['modem'] = (isset($post['modem']) ? noHtml($post['modem']) : null);
$data['hdd'] = (isset($post['hdd']) ? noHtml($post['hdd']) : null);
$data['recorder'] = (isset($post['recorder']) ? noHtml($post['recorder']) : null);
$data['cdrom'] = (isset($post['cdrom']) ? noHtml($post['cdrom']) : null);
$data['dvdrom'] = (isset($post['dvdrom']) ? noHtml($post['dvdrom']) : null);
$data['printer_type'] = (isset($post['printer_type']) ? noHtml($post['printer_type']) : null);
$data['monitor_size'] = (isset($post['monitor_size']) ? noHtml($post['monitor_size']) : null);
$data['scanner_resolution'] = (isset($post['scanner_resolution']) ? noHtml($post['scanner_resolution']) : null);
/* Final dos campos legados */




/* Campos adicionais de especificação - do mesmo tipo dos permitidos no perfil */
$data['spec_extra'] = (isset($post['spec_extra']) && !empty(array_filter($post['spec_extra'], function($v) { return !empty($v); })) ? array_map('noHtml', $post['spec_extra']) : []);
$data['spec_extra_model'] = (isset($post['spec_extra_model']) && !empty(array_filter($post['spec_extra_model'], function($v) { return !empty($v); })) ? array_map('noHtml', $post['spec_extra_model']) : []);



if ($data['action'] == "edit") {
    /* Para definir os campos de obrigatoriedade baseados no perfil */
    $asset_type_info = getAssetsTypes($conn, $data['asset_type']);
    $data['profile_id'] = $asset_type_info['profile_id'];
    $data['category_id'] = $asset_type_info['id'];

    if (empty($data['profile_id'])) {
        /* Se o tipo de ativo não tiver perfil de cadastro associado então utilizo o perfil de cadastro da categoria do ativo - se tiver perfil */
        $categorie = getAssetsCategories($conn, $data['category_id']);

        if (!empty($categorie)) {
            $data['profile_id'] = (array_key_exists('cat_default_profile', $categorie) ? $categorie['cat_default_profile'] : "");
        }
    }
}


/* Campos disponíveis de acordo com o perfil informado ou então o perfil básico comum a todos os tipos de ativos */
$profile_fields = (!empty($data['profile_id']) ? getAssetsProfiles($conn, $data['profile_id']) : []);
$profile_fields = (!empty($profile_fields) ? $profile_fields : setBasicProfile());



/* Validar preenchimento dos campos de acordo com a obrigatoriedade definida para o perfil ou para perfil padrão*/
if ($data['action'] == "new" || $data['action'] == "edit") {
    /* Recebe os valores de obrigatorieda para cada campo onde se aplica */
	$required_fields = (!empty($data['profile_id']) ? getFormRequiredInfo($conn, $data['profile_id'], 'assets_fields_required') : '');
    if (empty($required_fields)) {
        $required_fields = setBasicRequired();
    }


    /* Cadastro em lote */
    if ($data['asset_amount'] > 1 && $data['action'] == "new") {
        unset($required_fields['asset_tag']);

        if (isset($required_fields['serial_number']) && $required_fields['serial_number'] == 1) {
            $need_serial = true;
        }
        unset($required_fields['serial_number']);
    }

    /* Validação dos campos obrigatórios */
    $fields_names = [];
    $fields_names['asset_unit'] = trans('COL_UNIT');
    $fields_names['asset_tag'] = trans('ASSET_TAG');
    $fields_names['department'] = trans('DEPARTMENT');
    foreach ($required_fields as $field => $value) {
        if ($value == 1 && empty($data[$field])) {
            $data['success'] = false;

            $field_name = (array_key_exists($field, $fields_names) ? $fields_names[$field] : "");

            $data['message'] = message('warning', '', trans('MSG_EMPTY_DATA') . '<hr />' . $field_name, '');
            $data['field_id'] = $field;
            break;
        }
    }

    if ($need_serial && empty($data['serial_numbers'])) {
        $data['success'] = false;
        $data['message'] = message('warning', '', trans('MSG_EMPTY_DATA') . '<hr />' . trans('SERIAL_NUMBERS'), '');
        $data['field_id'] = "serial_numbers";
    }


    if ($data['success'] == false) {
        echo json_encode($data);
        return false;
    }


    if (!empty($data['asset_tag']) && strpos($data['asset_tag'], " ")) {
        $data['success'] = false; 
        $data['field_id'] = "asset_tag";

        $data['message'] = message('warning', '', trans('MSG_ERROR_WRONG_FORMATTED'), '');
        echo json_encode($data);
        return false;
    }


    /* Checagem do número de série */
    if (!empty($data['serial_number'])) {
            
        $terms = ($data['action'] == "edit" ? " AND comp_cod <> :comp_cod " : "");
        
        $sql = "SELECT comp_cod FROM equipamentos WHERE comp_marca = :comp_marca 
                AND comp_sn = :comp_sn {$terms} ";
        $res = $conn->prepare($sql);

        if ($data['action'] == "edit") {
            $res->bindValue(':comp_cod', $data['cod']);
        }
        $res->bindValue(':comp_marca', $data['model']);
        $res->bindValue(':comp_sn', $data['serial_number']);

        $res->execute();

        if ($res->rowCount()) {
            $data['success'] = false; 
            $data['field_id'] = "serial_number";
            $data['message'] = message('warning', '', trans('MSG_SERIAL_NUMBER_CAD_IN_SYSTEM'), '');
            echo json_encode($data);
            return false;
        }
    }




    /* Neste caso, não é cadastro em lote */
    if (!empty($data['asset_tag'])) {
        /* Checagem da etiqueta e unidade para equipamentos existentes - VER PARA CONSIDERAR O CLIENTE */
        $terms = ($data['action'] == "edit" ? " AND comp_cod <> :comp_cod " : "");
        $sql = "SELECT comp_cod FROM equipamentos WHERE 
                comp_inv = :comp_inv AND 
                comp_inst = :comp_inst 
                {$terms}";
        $res = $conn->prepare($sql);

        if ($data['action'] == "edit") {
            $res->bindValue(':comp_cod', $data['cod']);
        }
        $res->bindValue(':comp_inv', $data['asset_tag']);
        $res->bindValue(':comp_inst', $data['asset_unit']);
        $res->execute();

        if ($res->rowCount()) {
            $data['success'] = false; 
            $data['field_id'] = "asset_tag";
            $data['message'] = message('warning', '', trans('MSG_RECORD_EXISTS_WITH_THIS_TAG'), '');
            echo json_encode($data);
            return false;
        }

        /* Checagem da etiqueta e unidade para componentes avulsos existentes*/
        $sql = "SELECT estoq_cod FROM estoque WHERE estoq_tag_inv = :tag AND 
                    estoq_tag_inst = :unit ";
        $res = $conn->prepare($sql);
        $res->bindValue(':tag', $data['asset_tag']);
        $res->bindValue(':unit', $data['asset_unit']);
        $res->execute();

        if ($res->rowCount()) {
            $data['success'] = false; 
            $data['field_id'] = "asset_tag";
            $data['message'] = message('warning', '', trans('MSG_RECORD_EXISTS_WITH_THIS_TAG'), '');
            echo json_encode($data);
            return false;
        }
    }

    
    if ($data['price'] && $data['price'] != 0 && !filter_var($data['price'], FILTER_VALIDATE_FLOAT)) {
        $data['success'] = false; 
        $data['field_id'] = "price";
        $data['message'] = message('warning', '', trans('MSG_ERROR_WRONG_FORMATTED'), '');
        echo json_encode($data);
        return false;
    }


    if ($data['has_parent'] && empty($data['parent_asset_tag'])) {
        $data['success'] = false;
        $data['message'] = message('warning', '', trans('MSG_EMPTY_DATA'), '');
        $data['field_id'] = 'parent_asset_tag';
        echo json_encode($data);
        return false;
    }

}

/* Os campos de especificação não sao obrigatórios - Portanto não precisam de validação */


/* Tratar e validar os campos personalizados - todos os actions */
$dataCustom = [];
$fields_ids = [];
/* No caso de cadastro, restringe aos campos extras existentes no perfil de cadastro */
if ($profile_fields['field_custom_ids'] || $data['action'] != "new") {
    
    $fields_ids = ($profile_fields['field_custom_ids'] ? explode(',', (string)$profile_fields['field_custom_ids']) : []);
    
    $cfields = getCustomFields($conn, null, 'equipamentos', null, 1);
    
    foreach ($cfields as $cfield) {
        
        if ($data['action'] != "new" || in_array($cfield['id'], $fields_ids) ) {
            

            /* Seleção multipla vazia */
            if (($cfield['field_type'] == 'select_multi') && !isset($post[$cfield['field_name']])) {
                $post[$cfield['field_name']] = '';
            }

            
            $dataCustom[] = $cfield; /* Guardado para a área de inserção/atualização */
            
            /* Para possibilitar o Controle de acordo com a opção global conf_cfield_only_opened */
            $field_value = [];
            $field_value['field_id'] = "";
            if ($data['action'] != "new") {
                $field_value = getAssetCustomFields($conn, $data['cod'], $cfield['id']);
            }
            
            /* Controle de acordo com a opção global conf_cfield_only_opened */
            if (($data['action'] == "new" || !empty($field_value['field_id'])) && $data['action'] != 'delete') {

                if (empty($post[$cfield['field_name']]) && $cfield['field_required'] && $data['asset_amount'] == 1) {
                    $data['success'] = false;
                    $data['field_id'] = $cfield['field_name'];
                    $data['message'] = message('warning', '', trans('MSG_EMPTY_DATA'), '');
                    echo json_encode($data);
                    return false;
                }

                if ($cfield['field_type'] == 'number') {
                    if ($post[$cfield['field_name']] != "" && !filter_var($post[$cfield['field_name']], FILTER_VALIDATE_INT)) {
                        $data['success'] = false; 
                        $data['field_id'] = $cfield['field_name'];
                    }
                } elseif ($cfield['field_type'] == 'date') {
                    if ($post[$cfield['field_name']] != "" && !isValidDate($post[$cfield['field_name']], 'd/m/Y')) {
                        $data['success'] = false; 
                        $data['field_id'] = $cfield['field_name'];
                    }
                } elseif ($cfield['field_type'] == 'datetime') {
                    if ($post[$cfield['field_name']] != "" && !isValidDate($post[$cfield['field_name']], 'd/m/Y H:i')) {
                        $data['success'] = false; 
                        $data['field_id'] = $cfield['field_name'];
                    }
                } elseif ($cfield['field_type'] == 'time') {
                    if ($post[$cfield['field_name']] != "" && !isValidDate($post[$cfield['field_name']], 'H:i')) {
                        $data['success'] = false; 
                        $data['field_id'] = $cfield['field_name'];
                    }
                } elseif ($cfield['field_type'] == 'checkbox') {
                    /* Ver se precisa desenvover */
                } elseif ($post[$cfield['field_name']] != "" && $cfield['field_type'] == 'text' && !empty($cfield['field_mask'] && $cfield['field_mask_regex'])) {
                    /* Validar a expressão regular */
                    if (!preg_match('/' . $cfield['field_mask'] . '/i', $post[$cfield['field_name']])) {
                        $data['success'] = false; 
                        $data['field_id'] = $cfield['field_name'];
                    }
                }
                
                if (!$data['success']) {
                    $data['message'] = message('warning', 'Ooops!', trans('BAD_FIELD_FORMAT'),'');
                    echo json_encode($data);
                    return false;
                }
            }
        }
    }
}


/* Checagens para upload de arquivos - vale para todos os actions */
if ($data['asset_amount'] > 1 && $data['action'] == "new") {
    $totalFiles = 0;
} else
$totalFiles = ($_FILES ? count($_FILES['anexo']['name']) : 0);

$filesClean = [];
if ($totalFiles > $config['conf_qtd_max_anexos']) {

    $data['success'] = false; 
    $data['message'] = message('warning', 'Ooops!', 'Too many files','');
    echo json_encode($data);
    return false;
}

$uploadMessage = "";
$emptyFiles = 0;
/* Testa os arquivos enviados para montar os índices do recordFile*/
if ($totalFiles) {
    foreach ($_FILES as $anexo) {
        $file = array();
        for ($i = 0; $i < $totalFiles; $i++) {
            /* fazer o que precisar com cada arquivo */
            /* acessa:  $anexo['name'][$i] $anexo['type'][$i] $anexo['tmp_name'][$i] $anexo['size'][$i]*/
            if (!empty($anexo['name'][$i])) {
                $file['name'] =  $anexo['name'][$i];
                $file['type'] =  $anexo['type'][$i];
                $file['tmp_name'] =  $anexo['tmp_name'][$i];
                $file['error'] =  $anexo['error'][$i];
                $file['size'] =  $anexo['size'][$i];

                $upld = upload('anexo', $config, $config['conf_upld_file_types'], $file);
                if ($upld == "OK") {
                    $recordFile[$i] = true;
                    $filesClean[] = $file;
                } else {
                    $recordFile[$i] = false;
                    $uploadMessage .= $upld;
                }
            } else {
                $emptyFiles++;
            }
        }
    }
    $totalFiles -= $emptyFiles;
    
    if (strlen((string)$uploadMessage) > 0) {
        $data['success'] = false; 
        $data['field_id'] = "idInputFile";
        $data['message'] = message('warning', 'Ooops!', $uploadMessage, '');
        echo json_encode($data);
        return false;                
    }
}



/* Processamento */
if ($data['action'] == "new") {

    /* Verificação de CSRF */
    if (!csrf_verify($post)) {
        $data['success'] = false; 
        $data['message'] = message('warning', 'Ooops!', trans('FORM_ALREADY_SENT'),'');
        echo json_encode($data);
        return false;
    }

    /* Date with microseconds */
    $now_microtime = DateTime::createFromFormat('U.u', microtime(true));
    $batch_id = (count($data['asset_tags']) > 1 ? $now_microtime->format("YmdHis.u") : null);
    $has_virtual_tag = 0;


    $termsInsertCollumnBatchId = ($batch_id ? "batch_id, " : "");
    $termsInsertValuesBatchId = ($batch_id ? "{$batch_id}, " : "");

    foreach ($data['asset_tags'] as $asset_tag) {
        
        $beforeValues = [];

        $sql = "INSERT INTO equipamentos 
            (
                comp_tipo_equip, comp_fab, comp_marca, 
                comp_inst, comp_local, comp_inv, 
                comp_nome, 
                comp_sn, comp_part_number, 
                comp_nf, comp_fornecedor,
                comp_valor, comp_data_compra, 
                comp_ccusto, comp_situac, 
                comp_tipo_garant, comp_garant_meses, 
                comp_assist, comp_coment, 
                comp_data,
                is_product,
                batch_id,
                has_virtual_tag
            )
            VALUES 
            (
                :comp_tipo_equip, :comp_fab, :comp_marca, 
                :comp_inst, :comp_local, 
                :comp_inv,
                :comp_nome, 
                :comp_sn, :comp_part_number, 
                :comp_nf, :comp_fornecedor,
                :comp_valor, :comp_data_compra, 
                :comp_ccusto, :comp_situac, 
                :comp_tipo_garant, :comp_garant_meses, 
                :comp_assist, :comp_coment, 
                :comp_data,
                :is_product,
                :batch_id,
                :has_virtual_tag
            )";
            
        try {
            $res = $conn->prepare($sql);

            $res->bindValue(':comp_tipo_equip', $data['asset_type']);
            $res->bindValue(':comp_fab', $data['manufacturer']);
            $res->bindValue(':comp_marca', $data['model']);
            $res->bindValue(':comp_inst', $data['asset_unit']);
            $res->bindValue(':comp_local', $data['department']);
            $res->bindValue(':comp_inv', $asset_tag);
            $res->bindValue(':comp_nome', $data['net_name']);
            $res->bindValue(':comp_sn', $data['asset_tags_and_serials'][$asset_tag]);
            $res->bindValue(':comp_part_number', $data['part_number']);
            $res->bindValue(':comp_nf', $data['invoice_number']);
            $res->bindValue(':comp_fornecedor', $data['supplier']);
            $res->bindValue(':comp_valor', $data['price']);
            $res->bindValue(':comp_data_compra', $data['buy_date']);
            $res->bindValue(':comp_ccusto', $data['cost_center']);
            $res->bindValue(':comp_situac', $data['situation']);
            $res->bindValue(':comp_tipo_garant', $data['warranty_type']);
            $res->bindValue(':comp_garant_meses', $data['warranty_time']);
            $res->bindValue(':comp_assist', $data['assistance_type']);
            $res->bindValue(':comp_coment', $data['extra_info']);
            $res->bindValue(':comp_data', $now);
            $res->bindValue(':is_product', $data['is_product']);
            $res->bindValue(':batch_id', $batch_id);
            $res->bindValue(':has_virtual_tag', $has_virtual_tag);
            $res->execute();

            $res->closeCursor();
            $data['success'] = true; 
            $data['cod'] = $conn->lastInsertId();

            /* Inserção dos campos de especificação - Gravar em assets_x_specs */
            $spec_fields_ids = [];
            
            if ($profile_fields['field_specs_ids']) {
                $spec_fields_ids = ($profile_fields['field_specs_ids'] ? explode(',', (string)$profile_fields['field_specs_ids']) : []);
            }

            if ($spec_fields_ids) {
                foreach ($spec_fields_ids as $spec_field_id) {
                    
                    $type_name = getAssetsTypes($conn, $spec_field_id)['tipo_nome'];
                    $spec_field_name = str_slug($type_name, 'spec_');
                    
                    if (isset($post[$spec_field_name]) && !empty($post[$spec_field_name])) {
            
                        foreach ($post[$spec_field_name] as $field) {
                            
                            if (!empty($field)) {
                                
                                $sql = "INSERT INTO assets_x_specs 
                                (
                                    asset_id, asset_spec_id
                                )
                                VALUES 
                                (
                                    :cod, :field
                                )";
                            
                                try {
                                    $res = $conn->prepare($sql);

                                    $res->bindValue(':cod', $data['cod']);
                                    $res->bindValue(':field', $field);
                                    $res->execute();
                                    $res->closeCursor();

                                } catch (\Exception $e) {
                                    logDatabaseError($e, __METHOD__);
                                    $exception .= '<hr />' . $e->getMessage() . '<hr />' . $sql;
                                }
                            }
                        }
                    }
                }
            }


            /**
             * Inserção dos campos extras de especificação
             */

            if (!empty($data['spec_extra_model'])) {
                foreach ($data['spec_extra_model'] as $extra) {
                    
                    if (!empty($extra)) {
                        $sql = "INSERT INTO assets_x_specs 
                        (
                            asset_id, asset_spec_id
                        )
                        VALUES 
                        (
                            :cod, :extra
                        )";
                        try {
                            $res = $conn->prepare($sql);

                            $res->bindValue(':cod', $data['cod']);
                            $res->bindValue(':extra', $extra);
                            $res->execute();
                            $res->closeCursor();

                        } catch (\Exception $e) {
                            logDatabaseError($e, __METHOD__);
                            $exception .= '<hr />' . $e->getMessage() . '<hr />' . $sql;
                        }
                    }
                }
            }


            /**
             * Bloco responsável por registrar as mudanças nas especificações do ativo sendo cadastrado
             */
            $afterValues = getSpecsIdsFromAsset($conn, $data['cod']);
            $valuesRemoved = valuesRemoved($beforeValues, $afterValues);
            $valuesAdded = valuesAdded($beforeValues, $afterValues);

            foreach ($valuesRemoved as $removed) {
                insertNewAssetSpecChange($conn, $data['cod'], $removed, 'remove', $_SESSION['s_uid']);
            }

            foreach ($valuesAdded as $added) {
                insertNewAssetSpecChange($conn, $data['cod'], $added, 'add', $_SESSION['s_uid']);
            }
            /* Final do bloco responsável pelo registro das modificações */


            /* Inserção dos campos personalizados */
            if (count($dataCustom)) {
                foreach ($dataCustom as $cfield) {
                    
                    if ($cfield['field_type'] == 'checkbox' && !isset($post[$cfield['field_name']])) {
                        $data[$cfield['field_name']] = '';
                    } else {
                        $data[$cfield['field_name']] = (is_array($post[$cfield['field_name']]) ? noHtml(implode(',', $post[$cfield['field_name']])) :  noHtml($post[$cfield['field_name']]) );
                    }
                    
                    $isFieldKey = ($cfield['field_type'] == 'select' || $cfield['field_type'] == 'select_multi' ? 1 : null) ;

                    /* Tratar data */
                    if ($cfield['field_type'] == 'date' && !empty($data[$cfield['field_name']])) {
                        $data[$cfield['field_name']] = dateDB($data[$cfield['field_name']]);
                    } elseif ($cfield['field_type'] == 'datetime' && !empty($data[$cfield['field_name']])) {
                        $data[$cfield['field_name']] = dateDB($data[$cfield['field_name']]);
                    }
                    
                    $sqlIns = "INSERT INTO 
                                assets_x_cfields (asset_id, cfield_id, cfield_value, cfield_is_key) 
                                VALUES 
                                (:asset_id, :cfield_id, :cfield_value, :cfield_is_key)
                                ";
                    try {
                        $resIns = $conn->prepare($sqlIns);
                        $resIns->bindParam(':asset_id', $data['cod'], \PDO::PARAM_INT);
                        $resIns->bindParam(':cfield_id', $cfield['id'], \PDO::PARAM_INT);
                        $resIns->bindParam(':cfield_value', $data[$cfield['field_name']], \PDO::PARAM_STR);
                        $resIns->bindParam(':cfield_is_key', $isFieldKey, \PDO::PARAM_INT);
                        $resIns->execute(); 
                    }
                    catch (\Exception $e) {
                        logDatabaseError($e, __METHOD__);
                        $exception .= "<hr />" . $e->getMessage() . "<hr />" . $sqlIns;
                    }
                }
            }


            /* Quando o ativo é cadastrado já como filho de outro ativo */
            if ($data['has_parent']) {
                /* Grava o registro de especificação para o ativo pai  */
                $parent_info = getEquipmentInfo($conn, $data['asset_unit'], $data['parent_asset_tag']);
                if (!empty($parent_info)) {

                    $sql = "INSERT INTO assets_x_specs
                    (
                        asset_id, asset_spec_id, asset_spec_tagged_id
                    ) 
                    VALUES 
                    (
                        :parent_id, :child_model, :child_id
                    )";

                    try {
                        $res = $conn->prepare($sql);

                        $res->bindValue(':parent_id', $parent_info['comp_cod']);
                        $res->bindValue(':child_model', $data['model']);
                        $res->bindValue(':child_id', $data['cod']);
                        $res->execute();
                        $res->closeCursor();

                        /* Nesse caso ocorre apenas a adição do novo ativo no ativo pai */
                        insertNewAssetSpecChange($conn, $parent_info['comp_cod'], $data['cod'], 'add', $_SESSION['s_uid']);

                    }
                    catch (\Exception $e) {
                        logDatabaseError($e, __METHOD__);
                        $exception .= "<hr>" . $e->getMessage() . '<hr />' . $sql;
                    }
                }
            }

            $newDepartmentInHistory = insertNewDepartmentInHistory($conn, $data['cod'], $data['department'], $_SESSION['s_uid']);
            if (!$newDepartmentInHistory) {
                $exception = '<hr />' .trans('MSG_ERROR_IN_LOGGING_NEW_DEPARTMENT');
            }


            $data['message'] = trans('MSG_SUCCESS_INSERT');
            if (count($data['asset_tags']) > 1) {
                $data['message'] = trans('BATCH_RECORD_SUCCESSFULLY_ADDED');
            }
            
        } catch (\Exception $e) {
            logDatabaseError($e, __METHOD__);

            $exception .= $e->getMessage() . '<hr />' . $sql;
            
            $data['success'] = false; 
            $data['message'] = trans('MSG_ERR_SAVE_RECORD');
            $_SESSION['flash'] = message('danger', '', $data['message'], '');
            echo json_encode($data);
            return false;
        }
    }

} elseif ($data['action'] == "edit") {


    if (!csrf_verify($post)) {
        $data['success'] = false; 
        $data['message'] = message('warning', 'Ooops!', trans('FORM_ALREADY_SENT'),'');
    
        echo json_encode($data);
        return false;
    }

    /* Para comparar os registros e checar alterações de componentes a serem gravadas no histórico */
    $sql = "SELECT * FROM equipamentos WHERE comp_cod = :comp_cod ";
    $res = $conn->prepare($sql);
    $res->bindParam(':comp_cod', $data['cod'], \PDO::PARAM_INT);
    $res->execute();
    $oldData = $res->fetch();


    /* Informações sobre alocação do ativo para algum usuário */
    $locatorInfo = getUserFromAssetId ($conn, $data['cod']);
    $isAlocated = (!empty($locatorInfo) ? true : false);


    /* Se o ativo for filho ou alocado para algum usuário - não posso deixar alterar a etiqueta, unidade e o departmento */
    if (assetHasParent($conn, $data['cod']) || $isAlocated) {
        $data['asset_tag'] = $oldData['comp_inv'];
        $data['asset_unit'] = $oldData['comp_inst'];
        $data['department'] = $oldData['comp_local'];
    }


    $beforeValues = getSpecsIdsFromAsset($conn, $data['cod']);

    $sql = "UPDATE equipamentos SET 

                comp_inv = :comp_inv,
                comp_inst = :comp_inst,
                comp_marca = :comp_marca,
                comp_local = :comp_local,
                comp_tipo_equip = :comp_tipo_equip,
                comp_fab = :comp_fab,
                comp_sn = :comp_sn,
                comp_part_number = :comp_part_number,
                comp_nome = :comp_nome,
                comp_mb = :comp_mb,
                comp_proc = :comp_proc,
                comp_memo = :comp_memo,
                comp_video = :comp_video,
                comp_som = :comp_som,
                comp_rede = :comp_rede,
                comp_modelohd = :comp_modelohd,
                comp_modem = :comp_modem,
                comp_cdrom = :comp_cdrom,
                comp_dvd = :comp_dvd,
                comp_grav = :comp_grav,
                comp_tipo_imp = :comp_tipo_imp,
                comp_resolucao = :comp_resolucao,
                comp_polegada = :comp_polegada,
                comp_fornecedor = :comp_fornecedor,
                comp_nf = :comp_nf,
                comp_coment = :comp_coment,
                comp_data_compra = :comp_data_compra,
                comp_valor = :comp_valor,
                comp_ccusto = :comp_ccusto,        
                comp_situac = :comp_situac,
                comp_tipo_garant = :comp_tipo_garant,
                comp_garant_meses = :comp_garant_meses,
                comp_assist = :comp_assist
            WHERE 
                comp_cod = :comp_cod ";
            
    try {
        $res = $conn->prepare($sql);

        $res->bindValue(':comp_inv', $data['asset_tag']);
        $res->bindValue(':comp_inst', $data['asset_unit']);
        $res->bindValue(':comp_marca', $data['model']);
        $res->bindValue(':comp_local', $data['department']);
        $res->bindValue(':comp_tipo_equip', $data['asset_type']);
        $res->bindValue(':comp_fab', $data['manufacturer']);
        $res->bindValue(':comp_sn', $data['serial_number']);
        $res->bindValue(':comp_part_number', $data['part_number']);
        $res->bindValue(':comp_nome', $data['net_name']);
        $res->bindValue(':comp_mb', $data['motherboard']);
        $res->bindValue(':comp_proc', $data['processor']);
        $res->bindValue(':comp_memo', $data['memory']);
        $res->bindValue(':comp_video', $data['video']);
        $res->bindValue(':comp_som', $data['sound']);
        $res->bindValue(':comp_rede', $data['network']);
        $res->bindValue(':comp_modelohd', $data['hdd']);
        $res->bindValue(':comp_modem', $data['modem']);
        $res->bindValue(':comp_cdrom', $data['cdrom']);
        $res->bindValue(':comp_dvd', $data['dvdrom']);
        $res->bindValue(':comp_grav', $data['recorder']);
        $res->bindValue(':comp_tipo_imp', $data['printer_type']);
        $res->bindValue(':comp_resolucao', $data['scanner_resolution']);
        $res->bindValue(':comp_polegada', $data['monitor_size']);
        $res->bindValue(':comp_fornecedor', $data['supplier']);
        $res->bindValue(':comp_nf', $data['invoice_number']);
        $res->bindValue(':comp_coment', $data['extra_info']);
        $res->bindValue(':comp_data_compra', $data['buy_date']);
        $res->bindValue(':comp_valor', $data['price']);
        $res->bindValue(':comp_ccusto', $data['cost_center']);
        $res->bindValue(':comp_situac', $data['situation']);
        $res->bindValue(':comp_tipo_garant', $data['warranty_type']);
        $res->bindValue(':comp_garant_meses', $data['warranty_time']);
        $res->bindValue(':comp_assist', $data['assistance_type']);
        $res->bindValue(':comp_cod', $data['cod']);

        $res->execute();

        $data['success'] = true; 


        /* Exclusão das especificaçoes anteriores à essa edição - apenas as que não têm etiqueta associada*/
        $sqlDel = "DELETE FROM assets_x_specs WHERE asset_id = :asset_id AND asset_spec_tagged_id IS NULL";
        try {
            $res = $conn->prepare($sqlDel);
            $res->bindValue(':asset_id', $data['cod']);
            $res->execute();
        }
        catch (\Exception $e) {
            logDatabaseError($e, __METHOD__);
            $exception .= "<hr>" . $e->getMessage() . '<hr />' . $sql;
        }

        /* Novas Especificações */
        $possibleChilds = getAssetsTypesPossibleChilds($conn, $data['asset_type']);
        if (count($possibleChilds)) {
            foreach ($possibleChilds as $child) {
                $fieldSpec = (isset($post[str_slug($child['tipo_nome'], 'spec_')]) && !empty($post[str_slug($child['tipo_nome'], 'spec_')]) ? $post[str_slug($child['tipo_nome'], 'spec_')] : []);
            
                
                if (count($fieldSpec)) {
                    foreach ($fieldSpec as $spec) {
                        if (!empty($spec)) {
                            $sql = "INSERT INTO assets_x_specs (asset_id, asset_spec_id) VALUES (:asset_id, :asset_spec_id)";
                            try {
                                $res = $conn->prepare($sql);

                                $res->bindValue(':asset_id', $data['cod']);
                                $res->bindValue(':asset_spec_id', $spec);
                                $res->execute();

                            }
                            catch (\Exception $e) {
                                logDatabaseError($e, __METHOD__);
                                $exception .= "<hr>" . $e->getMessage() . '<hr />' . $sql;
                            }
                        }
                    }
                }
            }
        }


        /**
         * Inserção dos campos extras de especificação
         */
        if (!empty($data['spec_extra_model'])) {
            foreach ($data['spec_extra_model'] as $extra) {
                
                if (!empty($extra)) {
                    $sql = "INSERT INTO assets_x_specs 
                    (
                        asset_id, asset_spec_id
                    )
                    VALUES 
                    (
                        :cod, :extra
                    )";
                
                    try {
                        $res = $conn->prepare($sql);

                        $res->bindValue(':cod', $data['cod']);
                        $res->bindValue(':extra', $extra);
                        $res->execute();

                    } catch (\Exception $e) {
                        logDatabaseError($e, __METHOD__);
                        $exception .= '<hr />' . $e->getMessage() . '<hr />' . $sql;
                    }
                }
            }
        }


        /**
         * Bloco responsável por registrar as mudanças nas especificações do ativo sendo cadastrado
         */
        $afterValues = getSpecsIdsFromAsset($conn, $data['cod']);
        $valuesRemoved = valuesRemoved($beforeValues, $afterValues);
        $valuesAdded = valuesAdded($beforeValues, $afterValues);

        foreach ($valuesRemoved as $removed) {
            insertNewAssetSpecChange($conn, $data['cod'], $removed, 'remove', $_SESSION['s_uid']);
        }

        foreach ($valuesAdded as $added) {
            insertNewAssetSpecChange($conn, $data['cod'], $added, 'add', $_SESSION['s_uid']);
        }
        /* Final do bloco responsável pelo registro das modificações */


       /* Atualização ou inserção dos campos personalizados */
       if (count($dataCustom)) {
            foreach ($dataCustom as $cfield) {
            
            
                /* Para possibilitar o Controle de acordo com a opção global conf_cfield_only_opened */
                $field_value = [];
                $field_value = getAssetCustomFields($conn, $data['cod'], $cfield['id']);
                

                /* Controle de acordo com a opção global conf_cfield_only_opened */
                if (!empty($field_value['field_id'])) {


                    if ($cfield['field_type'] == 'checkbox' && !isset($post[$cfield['field_name']])) {
                        $data[$cfield['field_name']] = '';
                    } else {
                        $data[$cfield['field_name']] = (is_array($post[$cfield['field_name']]) ? noHtml(implode(',', $post[$cfield['field_name']])) :  noHtml($post[$cfield['field_name']]) );
                    }

                    $isFieldKey = ($cfield['field_type'] == 'select' || $cfield['field_type'] == 'select_multi' ? 1 : null) ;

                    /* Tratar data */
                    if ($cfield['field_type'] == 'date' && !empty($data[$cfield['field_name']])) {
                        $data[$cfield['field_name']] = dateDB($data[$cfield['field_name']]);
                    } elseif ($cfield['field_type'] == 'datetime' && !empty($data[$cfield['field_name']])) {
                        $data[$cfield['field_name']] = dateDB($data[$cfield['field_name']]);
                    }
                    

                    /* Preciso identificar se o campo já existe para o ativo - caso contrário, é inserção */
                    $sql = "SELECT id FROM assets_x_cfields 
                            WHERE asset_id = :asset_id AND cfield_id = :cfield_id ";
                    try {
                        $res = $conn->prepare($sql);
                        $res->bindValue(':asset_id', $data['cod']);
                        $res->bindValue(':cfield_id', $cfield['id']);
                        $res->execute();
                        if (!$res->rowCount()) {
                            
                            /* Nesse caso preciso inserir */
                            $sqlIns = "INSERT INTO 
                                assets_x_cfields (asset_id, cfield_id, cfield_value, cfield_is_key) 
                                VALUES 
                                (:asset_id, :cfield_id, :cfield_value, :cfield_is_key)
                                ";

                            try {
                                $resIns = $conn->prepare($sqlIns);
                                $resIns->bindValue(':asset_id', $data['cod']);
                                $resIns->bindValue(':cfield_id', $cfield['id']);
                                $resIns->bindValue(':cfield_value', dbField($data[$cfield['field_name']], 'text'));
                                $resIns->bindValue(':cfield_is_key', $isFieldKey);
                                $resIns->execute();
                            }
                            catch (\Exception $e) {
                                logDatabaseError($e, __METHOD__);
                                $exception .= "<hr>" . $e->getMessage() . "<hr>" . $sqlIns;
                            }

                        } else {
                            /* Nesse caso preciso Atualizar */
                            $sqlUpd = "UPDATE
                                            assets_x_cfields 
                                        SET
                                            cfield_value =  :cfield_value
                                        WHERE
                                            asset_id = :asset_id AND 
                                            cfield_id = :cfield_id
                                        ";
                            try {
                                $resIns = $conn->prepare($sqlUpd);
                                $resIns->bindValue(':asset_id', $data['cod']);
                                $resIns->bindValue(':cfield_id', $cfield['id']);
                                $resIns->bindValue(':cfield_value', $data[$cfield['field_name']]);
                                $resIns->execute();
                            } catch (\Exception $e) {
                                logDatabaseError($e, __METHOD__);
                                $exception .= "<hr>" . $e->getMessage() . "<hr>" . $sqlUpd;
                            }
                        }
                    }
                    catch (\Exception $e) {
                        logDatabaseError($e, __METHOD__);
                        $exception .= "<hr>" . $e->getMessage();
                    }
                }
            }
        }



        if ($data['department'] != $oldData['comp_local']) {

            /**
             * Inserção na tabela de histórico caso a localização seja alterada
             * Até a versão 4, a referencia era feita pelos dados da etiqueta e unidade
             * A partir da versão 5, a referencia é feita pelo código do ativo
             */


            $newDepartmentInHistory = insertNewDepartmentInHistory($conn, $data['cod'], $data['department'], $_SESSION['s_uid']);
            if (!$newDepartmentInHistory) {
                $exception .= '<hr />' .trans('MSG_ERROR_IN_LOGGING_NEW_DEPARTMENT');
            }


            /* Fazer a atualização da localização também para os ativos filhos e também gravar a modificação no histórico*/
            $children = getAssetDescendants($conn, $data['cod']);
            foreach ($children as $child) {
                updateAssetDepartment($conn, $child['asset_spec_tagged_id'], $data['department']);
                $newDepartmentInHistory = insertNewDepartmentInHistory($conn, $child['asset_spec_tagged_id'], $data['department'], $_SESSION['s_uid']);
                if (!$newDepartmentInHistory) {
                    $exception .= '<hr />' .trans('MSG_ERROR_IN_LOGGING_NEW_DEPARTMENT');
                }
            }
        
        
            /* Atualizar a localização dos componentes avulsos (descontinuados a partir da versão 5) associados - 
            a referência sao os dados de etiqueta anteriores (caso tenham sofrido alteração)
            */
            $sql = "SELECT * FROM {$table} 
                    WHERE 
                        eqp_equip_inv = :old_inv AND  
                        eqp_equip_inst = :old_unit
                        ";

            try {
                $res = $conn->prepare($sql);
                $res->bindValue(':old_inv', $oldData['comp_inv']);
                $res->bindValue(':old_unit', $oldData['comp_inst']);
                $res->execute();
                // $piecesIds = "";
                $arrayPieces = [];
                if ($res->rowCount()) {
                    foreach ($res->fetchall() as $rowPieces) {
                        // if (strlen((string)$piecesIds > 0))
                        //     $piecesIds .= ",";
                        // $piecesIds .= $rowPieces['eqp_piece_id'];
                        $arrayPieces[] = $rowPieces['eqp_piece_id'];
                    }
                }

                if (!empty($arrayPieces)) {

                    $placeholdersPieces = createPlaceholders($arrayPieces);
                    $sql = "UPDATE estoque SET 
                                estoq_local = ?
                        WHERE 
                            estoq_cod IN ({$placeholdersPieces})
                    ";
                    try {
                        $res = $conn->prepare($sql);
                        $paramms = array_merge([$data['department']], $arrayPieces);
                        $res->execute($paramms);
                    }
                    catch (\Exception $e) {
                        logDatabaseError($e, __METHOD__);
                        $exception .= "<hr>" . $e->getMessage(). "<hr>" . $sql;
                    }
                }
            }
            catch (\Exception $e) {
                logDatabaseError($e, __METHOD__);
                $exception .= "<hr>" . $e->getMessage() . "<hr>" . $sql;
            }
        }



        /**
         * Atualização das informações relacionadas diretamente à etiqueta/unidade
         * - Componentes avulsos
         * - Ocorrências
         * - Arquivos
         */
        if ($oldData['comp_inv'] != $data['asset_tag'] || $oldData['comp_inst'] != $data['asset_unit']) {
            /* indica que algum dos valores de etiqueta foi alterado */
            $sql = "UPDATE {$table} SET 
                        eqp_equip_inv = :asset_tag, 
                        eqp_equip_inst = :asset_unit 
                    WHERE 
                        eqp_equip_inv = :old_inv AND 
                        eqp_equip_inst = :old_unit
            ";

            try {
                $res = $conn->prepare($sql);
                $res->bindValue(':asset_tag', $data['asset_tag']);
                $res->bindValue(':asset_unit', $data['asset_unit']);
                $res->bindValue(':old_inv', $oldData['comp_inv']);
                $res->bindValue(':old_unit', $oldData['comp_inst']);
                $res->execute();
            }
            catch (\Exception $e) {
                logDatabaseError($e, __METHOD__);
                $exception .= "<hr>" . $e->getMessage() . "<hr>" . $sql;
            }


            /* ATualização da referência para ocorrências relacionadas */
            $sql = "UPDATE ocorrencias SET 
                        equipamento = :asset_tag,
                        instituicao = :asset_unit 
                    WHERE 
                        equipamento = :old_inv AND 
                        instituicao = :old_unit
                    ";

            try {
                $res = $conn->prepare($sql);
                $res->bindValue(':asset_tag', $data['asset_tag']);
                $res->bindValue(':asset_unit', $data['asset_unit']);
                $res->bindValue(':old_inv', $oldData['comp_inv']);
                $res->bindValue(':old_unit', $oldData['comp_inst']);
                $res->execute();
            }
            catch (\Exception $e) {
                logDatabaseError($e, __METHOD__);
                $exception .= "<hr>" . $e->getMessage() . "</hr>" . $sql;
            }

            /* Atualizacao dos arquivos diretamente relacionados */
            $sql = "UPDATE imagens SET 
                        img_inv = :asset_tag,
                        img_inst = :asset_unit 
                    WHERE 
                        img_inv = :old_inv AND 
                        img_inst = :old_unit
                    ";
            try {
                $res = $conn->prepare($sql);
                $res->bindValue(':asset_tag', $data['asset_tag']);
                $res->bindValue(':asset_unit', $data['asset_unit']);
                $res->bindValue(':old_inv', $oldData['comp_inv']);
                $res->bindValue(':old_unit', $oldData['comp_inst']);
                $res->execute();
            }
            catch (\Exception $e) {
                logDatabaseError($e, __METHOD__);
                $exception .= "<hr>" . $e->getMessage() . "</hr>" . $sql;
            }
        }
        /* Final da atualização dos registros relacionados à etiqueta e unidade */

        if ($data['processor'] != $oldData['comp_proc']) {

            $oldData['comp_proc'] = treatarraykeyvalue($oldData, 'comp_proc', 'int');

            $sql = "INSERT INTO hw_alter (hwa_inst, hwa_inv, hwa_item, hwa_user, hwa_data) 
                    VALUES (
                        :asset_unit, :asset_tag, 
                        :item, :uid,  
                        :date
                    )
            ";
            try {
                $res = $conn->prepare($sql);
                $res->bindValue(':asset_unit', $data['asset_unit']);
                $res->bindValue(':asset_tag', $data['asset_tag']);
                $res->bindValue(':item', $oldData['comp_proc']);
                $res->bindValue(':uid', $_SESSION['s_uid']);
                $res->bindValue(':date', $now);
                $res->execute();
            }
            catch (\Exception $e) {
                logDatabaseError($e, __METHOD__);
                $exception .= "<hr>" . $e->getMessage();
            }
        }

        if ($data['motherboard'] != $oldData['comp_mb']) {

            $oldData['comp_mb'] = treatarraykeyvalue($oldData, 'comp_mb', 'int');
            
            $sql = "INSERT INTO hw_alter (hwa_inst, hwa_inv, hwa_item, hwa_user, hwa_data) 
                    VALUES (
                        :asset_unit, :asset_tag, 
                        :item, :uid,  
                        :date
                    )
            ";
            try {
                $res = $conn->prepare($sql);
                $res->bindValue(':asset_unit', $data['asset_unit']);
                $res->bindValue(':asset_tag', $data['asset_tag']);
                $res->bindValue(':item', $oldData['comp_mb']);
                $res->bindValue(':uid', $_SESSION['s_uid']);
                $res->bindValue(':date', $now);
                $res->execute();
                
            }
            catch (\Exception $e) {
                logDatabaseError($e, __METHOD__);
                $exception .= "<hr>" . $e->getMessage();
            }
        }

        if ($data['memory'] != $oldData['comp_memo']) {
            $oldData['comp_memo'] = treatarraykeyvalue($oldData, 'comp_memo', 'int');
            $sql = "INSERT INTO hw_alter (hwa_inst, hwa_inv, hwa_item, hwa_user, hwa_data) 
                    VALUES (
                        :asset_unit, :asset_tag, 
                        :item, :uid,  
                        :date
                    )
            ";
            try {
                $res = $conn->prepare($sql);
                $res->bindValue(':asset_unit', $data['asset_unit']);
                $res->bindValue(':asset_tag', $data['asset_tag']);
                $res->bindValue(':item', $oldData['comp_memo']);
                $res->bindValue(':uid', $_SESSION['s_uid']);
                $res->bindValue(':date', $now);
                $res->execute();
                
            }
            catch (\Exception $e) {
                logDatabaseError($e, __METHOD__);
                $exception .= "<hr>" . $e->getMessage();
            }
        }

        if ($data['video'] != $oldData['comp_video']) {
            $oldData['comp_video'] = treatarraykeyvalue($oldData, 'comp_video', 'int');
            $sql = "INSERT INTO hw_alter (hwa_inst, hwa_inv, hwa_item, hwa_user, hwa_data) 
                    VALUES (
                        :asset_unit, :asset_tag, 
                        :item, :uid,  
                        :date
                    )
            ";
            try {
                $res = $conn->prepare($sql);
                $res->bindValue(':asset_unit', $data['asset_unit']);
                $res->bindValue(':asset_tag', $data['asset_tag']);
                $res->bindValue(':item', $oldData['comp_video']);
                $res->bindValue(':uid', $_SESSION['s_uid']);
                $res->bindValue(':date', $now);
                $res->execute();
                
            }
            catch (\Exception $e) {
                logDatabaseError($e, __METHOD__);
                $exception .= "<hr>" . $e->getMessage();
            }
        }

        if ($data['sound'] != $oldData['comp_som']) {
            $oldData['comp_som'] = treatarraykeyvalue($oldData, 'comp_som', 'int');

            $sql = "INSERT INTO hw_alter (hwa_inst, hwa_inv, hwa_item, hwa_user, hwa_data) 
                    VALUES (
                        :asset_unit, :asset_tag, 
                        :item, :uid,  
                        :date
                    )
            ";
            try {
                $res = $conn->prepare($sql);
                $res->bindValue(':asset_unit', $data['asset_unit']);
                $res->bindValue(':asset_tag', $data['asset_tag']);
                $res->bindValue(':item', $oldData['comp_som']);
                $res->bindValue(':uid', $_SESSION['s_uid']);
                $res->bindValue(':date', $now);
                $res->execute();
                
            }
            catch (\Exception $e) {
                logDatabaseError($e, __METHOD__);
                $exception .= "<hr>" . $e->getMessage();
            }
        }

        if ($data['network'] != $oldData['comp_rede']) {
            $oldData['comp_rede'] = treatarraykeyvalue($oldData, 'comp_rede', 'int');
            
            $sql = "INSERT INTO hw_alter (hwa_inst, hwa_inv, hwa_item, hwa_user, hwa_data) 
                    VALUES (
                        :asset_unit, :asset_tag, 
                        :item, :uid,  
                        :date
                    )
            ";
            try {
                $res = $conn->prepare($sql);
                $res->bindValue(':asset_unit', $data['asset_unit']);
                $res->bindValue(':asset_tag', $data['asset_tag']);
                $res->bindValue(':item', $oldData['comp_rede']);
                $res->bindValue(':uid', $_SESSION['s_uid']);
                $res->bindValue(':date', $now);
                $res->execute();
                
            }
            catch (\Exception $e) {
                logDatabaseError($e, __METHOD__);
                $exception .= "<hr>" . $e->getMessage();
            }
        }

        if ($data['hdd'] != $oldData['comp_modelohd']) {
            $oldData['comp_modelohd'] = treatarraykeyvalue($oldData, 'comp_modelohd', 'int');

            $sql = "INSERT INTO hw_alter (hwa_inst, hwa_inv, hwa_item, hwa_user, hwa_data) 
                    VALUES (
                        :asset_unit, :asset_tag, 
                        :item, :uid,  
                        :date
                    )
            ";
            try {
                $res = $conn->prepare($sql);
                $res->bindValue(':asset_unit', $data['asset_unit']);
                $res->bindValue(':asset_tag', $data['asset_tag']);
                $res->bindValue(':item', $oldData['comp_modelohd']);
                $res->bindValue(':uid', $_SESSION['s_uid']);
                $res->bindValue(':date', $now);
                $res->execute();
                
            }
            catch (\Exception $e) {
                logDatabaseError($e, __METHOD__);
                $exception .= "<hr>" . $e->getMessage();
            }
        }

        if ($data['modem'] != $oldData['comp_modem']) {
            $oldData['comp_modem'] = treatarraykeyvalue($oldData, 'comp_modem', 'int');

            $sql = "INSERT INTO hw_alter (hwa_inst, hwa_inv, hwa_item, hwa_user, hwa_data) 
                    VALUES (
                        :asset_unit, :asset_tag, 
                        :item, :uid,  
                        :date
                    )
            ";
            try {
                $res = $conn->prepare($sql);
                $res->bindValue(':asset_unit', $data['asset_unit']);
                $res->bindValue(':asset_tag', $data['asset_tag']);
                $res->bindValue(':item', $oldData['comp_modem']);
                $res->bindValue(':uid', $_SESSION['s_uid']);
                $res->bindValue(':date', $now);
                $res->execute();
                
            }
            catch (\Exception $e) {
                logDatabaseError($e, __METHOD__);
                $exception .= "<hr>" . $e->getMessage();
            }
        }

        if ($data['cdrom'] != $oldData['comp_cdrom']) {
            $oldData['comp_cdrom'] = treatarraykeyvalue($oldData, 'comp_cdrom', 'int');

            $sql = "INSERT INTO hw_alter (hwa_inst, hwa_inv, hwa_item, hwa_user, hwa_data) 
                    VALUES (
                        :asset_unit, :asset_tag, 
                        :item, :uid,  
                        :date
                    )
            ";
            try {
                $res = $conn->prepare($sql);
                $res->bindValue(':asset_unit', $data['asset_unit']);
                $res->bindValue(':asset_tag', $data['asset_tag']);
                $res->bindValue(':item', $oldData['comp_cdrom']);
                $res->bindValue(':uid', $_SESSION['s_uid']);
                $res->bindValue(':date', $now);
                $res->execute();
                
            }
            catch (\Exception $e) {
                logDatabaseError($e, __METHOD__);
                $exception .= "<hr>" . $e->getMessage();
            }
        }

        if ($data['dvdrom'] != $oldData['comp_dvd']) {
            $oldData['comp_dvd'] = treatarraykeyvalue($oldData, 'comp_dvd', 'int');

            $sql = "INSERT INTO hw_alter (hwa_inst, hwa_inv, hwa_item, hwa_user, hwa_data) 
                    VALUES (
                        :asset_unit, :asset_tag, 
                        :item, :uid,  
                        :date
                    )
            ";
            try {
                $res = $conn->prepare($sql);
                $res->bindValue(':asset_unit', $data['asset_unit']);
                $res->bindValue(':asset_tag', $data['asset_tag']);
                $res->bindValue(':item', $oldData['comp_dvd']);
                $res->bindValue(':uid', $_SESSION['s_uid']);
                $res->bindValue(':date', $now);
                $res->execute();
                
            }
            catch (\Exception $e) {
                logDatabaseError($e, __METHOD__);
                $exception .= "<hr>" . $e->getMessage();
            }
        }

        if ($data['recorder'] != $oldData['comp_grav']) {
            $oldData['comp_grav'] = treatarraykeyvalue($oldData, 'comp_grav', 'int');

            $sql = "INSERT INTO hw_alter (hwa_inst, hwa_inv, hwa_item, hwa_user, hwa_data) 
                    VALUES (
                        :asset_unit, :asset_tag, 
                        :item, :uid,  
                        :date
                    )
            ";
            try {
                $res = $conn->prepare($sql);
                $res->bindValue(':asset_unit', $data['asset_unit']);
                $res->bindValue(':asset_tag', $data['asset_tag']);
                $res->bindValue(':item', $oldData['comp_grav']);
                $res->bindValue(':uid', $_SESSION['s_uid']);
                $res->bindValue(':date', $now);
                $res->execute();
                
            }
            catch (\Exception $e) {
                logDatabaseError($e, __METHOD__);
                $exception .= "<hr>" . $e->getMessage();
            }
        }

        $data['message'] = trans('MSG_SUCCESS_EDIT');

    } catch (\Exception $e) {
        logDatabaseError($e, __METHOD__);
        $data['success'] = false; 
        $data['message'] = trans('MSG_ERR_DATA_UPDATE');
        $_SESSION['flash'] = message('danger', 'Ooops!', $data['message'], '');
        echo json_encode($data);
        return false;
    }
} elseif ($data['action'] == 'delete') {

    /* Só permite exclusão se for admin */
    if ($_SESSION['s_nivel'] != 1) {
        $data['success'] = false; 
        // $data['message'] = trans('ACTION_NOT_ALLOWED');
        // $_SESSION['flash'] = message('danger', '', $data['message'], '');
        $data['message'] = message('danger', '', trans('ACTION_NOT_ALLOWED'), '');
        echo json_encode($data);
        return false;
    }


    /* Busco os dados do equipamento */
    $equipmentInfo = getEquipmentInfo($conn, null, null, $data['cod']);
    $tag = $equipmentInfo['comp_inv'];
    $unit = $equipmentInfo['comp_inst'];


    /* Checa se está vinculado a algum usuário */
    $sql = "SELECT id FROM users_x_assets WHERE asset_id = :cod AND is_current = 1 ";
    $res = $conn->prepare($sql);
    $res->bindParam(':cod', $data['cod'], \PDO::PARAM_INT);
    $res->execute();
    if ($res->rowCount()) {
        $data['success'] = false; 
        $data['message'] = message('danger', '', trans('CANT_DELETE_DUE_ALLOCATION'), '');
        echo json_encode($data);
        return false;
    }

    /* Checa se há componentes avulsos associados */
    // $sql = "SELECT * FROM {$table} WHERE eqp_equip_inv = '{$tag}' AND eqp_equip_inst = '{$unit}' ";
    $sql = "SELECT * FROM {$table} WHERE eqp_equip_inv = :tag AND eqp_equip_inst = :unit ";
    $res = $conn->prepare($sql);
    $res->bindParam(':tag', $tag, \PDO::PARAM_STR);
    $res->bindParam(':unit', $unit, \PDO::PARAM_INT);
    $res->execute();
    if ($res->rowCount()) {
        $data['success'] = false; 
        $data['message'] = message('danger', '', trans('MSG_CANT_DEL'), '');
        echo json_encode($data);
        return false;
    }

    /* Checa se há chamados associados */
    // $sql = "SELECT * FROM ocorrencias WHERE equipamento = '{$tag}' AND instituicao = '{$unit}' ";
    $sql = "SELECT * FROM ocorrencias WHERE equipamento = :tag AND instituicao = :unit ";
    $res = $conn->prepare($sql);
    $res->bindParam(':tag', $tag, \PDO::PARAM_STR);
    $res->bindParam(':unit', $unit, \PDO::PARAM_INT);
    $res->execute();
    if ($res->rowCount()) {
        $data['success'] = false; 
        $data['message'] = message('danger', '', trans('MSG_CANT_DEL'), '');
        echo json_encode($data);
        return false;
    }


    /* Checa se há ativos agregados */
    $hasAggregated = getAssetSpecs($conn, $data['cod'], true);
    if (!empty($hasAggregated)) {
        $data['success'] = false; 
        $data['message'] = message('danger', '', trans('CANT_DELETE_DUE_AGGREGATION'), '');
        echo json_encode($data);
        return false;
    }

    /* Checa se o ativo possui um ativo pai */
    $hasParent = getAssetParentId($conn, $data['cod']);
    if (!empty($hasParent)) {
        $data['success'] = false; 
        $data['message'] = message('danger', '', trans('CANT_DELETE_DUE_AGGREGATION'), '');
        echo json_encode($data);
        return false;
    }

    
    /* Sem restrições para excluir o registro */
    
    /* Verificação de CSRF */
    if (!csrf_verify($post, 'csrf_asset_delete')) {
        $data['success'] = false; 
        $data['message'] = message('warning', 'Ooops!', trans('FORM_ALREADY_SENT'),'');
        echo json_encode($data);
        return false;
    }



    /* Guardar o log com sobre o ativo excluído e o usuário responsável */
    $author = $_SESSION['s_uid'];
    $ipAddress = getClientIP();
    $actionType = "DELETE_ASSET";
    $actionDetails = "";
    
    $unit_name = getUnits($conn, null, (int)$unit)['inst_nome'];
        
    $textAssetInfo = implode(", ", $equipmentInfo);
    $actionDetails .= "{$tag} - {$unit_name} - ID: {$data['cod']} - Record: {$textAssetInfo}";

    $logged = recordUserLog($conn, $author, $actionType, $actionDetails, $ipAddress);
    if (!$logged) {
        $exception .= "<hr>" . $conn->errorInfo()[2];
    }




    
    $sql = "DELETE FROM equipamentos WHERE comp_cod = :comp_cod ";

    try {
        $res = $conn->prepare($sql);
        $res->bindValue(':comp_cod', $data['cod']);
        $res->execute();
        $data['success'] = true; 
        
        /* Remover do historico de localizacao (hist_inv, hist_inst) */
        $sql = "DELETE FROM historico WHERE hist_inv = :tag AND hist_inst = :unit ";
        try {
            $res = $conn->prepare($sql);
            $res->bindParam(':tag', $tag, \PDO::PARAM_STR);
            $res->bindParam(':unit', $unit, \PDO::PARAM_INT);
            $res->execute();
        }
        catch (\Exception $e) {
            logDatabaseError($e, __METHOD__);
            $exception .= "<hr>" . $e->getMessage();
        }
        
        /* Remover do historico de alteração de hardware (hwa_inst, hwa_inv) */
        $sql = "DELETE FROM hw_alter WHERE hwa_inv = :tag AND hwa_inst = :unit ";
        try {
            $res = $conn->prepare($sql);
            $res->bindParam(':tag', $tag, \PDO::PARAM_STR);
            $res->bindParam(':unit', $unit, \PDO::PARAM_INT);
            $res->execute();

        }
        catch (\Exception $e) {
            logDatabaseError($e, __METHOD__);
            $exception .= "<hr>" . $e->getMessage();
        }
        
        /* Remover do hw_sw (hws_hw_inst, hws_hw_cod) também */
        $sql = "DELETE FROM hw_sw WHERE hws_hw_cod = :tag AND hws_hw_inst = :unit ";
        try {
            $res = $conn->prepare($sql);
            $res->bindParam(':tag', $tag, \PDO::PARAM_STR);
            $res->bindParam(':unit', $unit, \PDO::PARAM_INT);
            $res->execute();
        }
        catch (\Exception $e) {
            logDatabaseError($e, __METHOD__);
            $exception .= "<hr>" . $e->getMessage();
        }


        /* Remover campos customizados relacionados ao ativo */
        $sql = "DELETE FROM assets_x_cfields WHERE asset_id = :asset_id ";
        try {
            $res = $conn->prepare($sql);
            $res->bindParam(':asset_id', $data['cod'], \PDO::PARAM_INT);
            $res->execute();
        }
        catch (\Exception $e) {
            logDatabaseError($e, __METHOD__);
            $exception .= "<hr>" . $e->getMessage();
        }
        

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


/* Upload de arquivos - Todos os actions */
foreach ($filesClean as $attach) {
    $fileinput = $attach['tmp_name'];
    $tamanho = getimagesize($fileinput);
    $tamanho2 = filesize($fileinput);

    if (!$tamanho) {
        /* Nâo é imagem */
        unset ($tamanho);
        $tamanho = [];
        $tamanho[0] = null;
        $tamanho[1] = null;
    }

    if (chop($fileinput) != "") {
        $fileStream = fopen($fileinput, 'rb');

        $sqlFile = "INSERT INTO imagens (img_nome, img_inst, img_inv, img_tipo, img_bin, img_largura, img_altura, img_size) 
                    values
                    (
                        :nome, :inst, :inv, :tipo, :bin, :largura, :altura, :size
                    )"; 
        try {
            $res = $conn->prepare($sqlFile);
            $res->bindParam(':nome', $attach['name'], \PDO::PARAM_STR);
            $res->bindParam(':inst', $data['asset_unit'], \PDO::PARAM_STR);
            $res->bindParam(':inv', $data['asset_tag'], \PDO::PARAM_STR);
            $res->bindParam(':tipo', $attach['type'], \PDO::PARAM_STR);
            $res->bindParam(':bin', $fileStream, \PDO::PARAM_LOB);
            $res->bindParam(':largura', $tamanho[0], \PDO::PARAM_INT);
            $res->bindParam(':altura', $tamanho[1], \PDO::PARAM_INT);
            $res->bindParam(':size', $tamanho2, \PDO::PARAM_INT);
            $res->execute();

            fclose($fileStream);
			unlink($fileinput);
        }
        catch (\Exception $e) {
            logDatabaseError($e, __METHOD__);
            $data['message'] = $data['message'] . "<hr>" . trans('MSG_ERR_NOT_ATTACH_FILE');
            $exception .= "<hr>" . $e->getMessage();
        }
    }
    
}
/* Final do upload de arquivos */



//Exclui os anexos marcados - Action edit || close
if ( $data['total_files_to_deal'] > 0 ) {
    for ($j = 1; $j <= $data['total_files_to_deal']; $j++) {
        if (isset($post['delImg'][$j])) {
            $qryDel = "DELETE FROM imagens WHERE img_cod = :delImg";

            try {
                $res = $conn->prepare($qryDel);
                $res->bindParam(':delImg', $post['delImg'][$j], \PDO::PARAM_INT);
                $res->execute();
            } catch (\Exception $e) {
                logDatabaseError($e, __METHOD__);
                $exception .= "<hr>" . $e->getMessage();
            }
        }
    }
}




$_SESSION['flash'] = message('success', '', $data['message'], '');
echo json_encode($data);
return false;
