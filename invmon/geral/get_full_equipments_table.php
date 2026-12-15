<?php require_once  __DIR__ . "/" . "../../includes/safe_session.php";
 /* Copyright 2026 Flávio Ribeiro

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
$auth = new AuthNew($_SESSION['s_logado'], $_SESSION['s_nivel'], 2, null, 'OR', 2);

use includes\classes\ConnectPDO;
$conn = ConnectPDO::getInstance();


$post = $_POST;

$terms = "";
$criteria = array();
$criterText = "";
$badgeClass = "badge badge-info p-2 mb-1";
$badgeClassDirectAttributes = "badge badge-success p-2 mb-1";
$badgeClassAggregatedAttributes = "badge badge-oc-olive p-2 mb-1";
$badgeClassCustomFields = "badge badge-oc-teal p-2 mb-1";
$badgeClassEmptySearch = "badge badge-danger p-2 mb-1";

$render_custom_fields = (isset($post['render_custom_fields']) ? $post['render_custom_fields']: 1);

$possibleOperations = ['<', '>', '<=', '>=', '==', '===', '!=', 'IN'];

$hasLimitationByAllowedClients = false;
$hasLimitationByAllowedUnits = false;

/* Cliente */
$field_label = trans('CLIENT');
$post_field_sufix = "client";
$field_table = "clients";
$field_id = "id";
$field_name = "nickname";

$clientValues = [];
$placeholdersClients = "";
$unitValues = [];
$placeholdersUnits = "";

if (isset($post[$post_field_sufix]) && !empty($post[$post_field_sufix])) {
    $fieldIn = "";
    $unitIn = "";

    $treatedPostField = array_map('noHtml', $post[$post_field_sufix]);
    
    foreach ($treatedPostField as $field) {
        if (strlen((string)$fieldIn)) $fieldIn .= ",";
        $fieldIn .= (int)$field;

        $clientValues[] = $field;
    }
    $placeholdersClients = implode(',', array_fill(0, count($clientValues), '?'));

    $sql = "SELECT inst_cod FROM instituicao WHERE inst_client IN ({$placeholdersClients}) ";
    $res = $conn->prepare($sql);
    $res->execute($clientValues);
    if ($res->rowCount()) {
        foreach ($res->fetchAll() as $rowUnit) {
            if (strlen((string)$unitIn)) $unitIn .= ",";
            $unitIn .= $rowUnit['inst_cod'];

            $unitValues[] = $rowUnit['inst_cod'];
        }
        $placeholdersUnits = implode(',', array_fill(0, count($unitValues), '?'));

        $terms .= " AND inst.inst_cod IN ({$placeholdersUnits}) ";
    }

    $criterText = "";
    $sqlCriter = "SELECT {$field_name} FROM {$field_table} WHERE {$field_id} in ({$placeholdersClients}) ORDER BY {$field_name}";
    $resCriter = $conn->prepare($sqlCriter);
    $resCriter->execute($clientValues);
    foreach ($resCriter->fetchAll() as $rowCriter) {
        if (strlen((string)$criterText)) $criterText .= ", ";
        $criterText .= $rowCriter[$field_name];
    }
    $criterText = $field_label . ": " . $criterText ."<br />";
    $criteria[] = "<span class='{$badgeClass}'>{$criterText}</span>";
} else {
    /* Não houve seleção de cliente - é necessário checar se há limite de visualização para a área primária do usuário */
    if (!empty($_SESSION['s_allowed_units'])) {
        
        $hasLimitationByAllowedClients = true;

        $unitValues = array_map('intval', explode(',', $_SESSION['s_allowed_units']));
        $placeholdersUnits = implode(',', array_fill(0, count($unitValues), '?'));
        
        // $terms .= " AND inst.inst_cod IN ({$_SESSION['s_allowed_units']}) ";
        $terms .= " AND inst.inst_cod IN ({$placeholdersUnits}) ";
    }
}


$sqlParams = [];


/* Unidade */
$field_label = trans('COL_UNIT');
$post_field_sufix = "unidade";
$sql_column = "inst.inst_cod";
$field_table = "instituicao";
$field_id = "inst_cod";
$field_name = "inst_nome";
$blockParams = [];
$blockPlaceholders = "";

if (isset($post['no_empty_' . $post_field_sufix]) && $post['no_empty_' . $post_field_sufix] == 1) {
    $terms .= " AND ( {$sql_column} != '-1' AND {$sql_column} != '0' AND {$sql_column} IS NOT NULL AND {$sql_column} != '') ";
    $criterText = $field_label . ": " . trans('SMART_NOT_EMPTY') . "<br />";
    $criteria[] = "<span class='{$badgeClass}'>{$criterText}</span>";

} elseif (isset($post['no_' . $post_field_sufix]) && $post['no_' . $post_field_sufix] == 1) {
    $terms .= " AND ( {$sql_column} = '-1' OR {$sql_column} = '0' OR {$sql_column} IS NULL OR {$sql_column} = '' ) ";
    $criterText = $field_label . ": " . trans('SMART_EMPTY') . "<br />";
    $criteria[] = "<span class='{$badgeClass}'>{$criterText}</span>";

} elseif (isset($post[$post_field_sufix]) && !empty($post[$post_field_sufix])) {
    
    $treatedPostField = array_map('noHtml', $post[$post_field_sufix]);
    
    $fieldIn = "";
    $placeholders = "";
    foreach ($treatedPostField as $field) {
        if (strlen((string)$fieldIn)) $fieldIn .= ",";
        $fieldIn .= (int)$field;

        $sqlParams[] = $field;
        $blockParams[] = $field;
    }
    $blockPlaceholders = implode(',', array_fill(0, count($blockParams), '?'));

    // $terms .= " AND {$sql_column} IN ({$fieldIn}) ";
    $terms .= " AND {$sql_column} IN ({$blockPlaceholders}) ";

    $criterText = "";
    // $sqlCriter = "SELECT {$field_name} FROM {$field_table} WHERE {$field_id} in ({$fieldIn}) ORDER BY {$field_name}";
    $sqlCriter = "SELECT {$field_name} FROM {$field_table} WHERE {$field_id} in ({$blockPlaceholders}) ORDER BY {$field_name}";
    $resCriter = $conn->prepare($sqlCriter);
    $resCriter->execute($blockParams);
    foreach ($resCriter->fetchAll() as $rowCriter) {
        if (strlen((string)$criterText)) $criterText .= ", ";
        $criterText .= $rowCriter[$field_name];
    }
    $criterText = $field_label . ": " . $criterText ."<br />";
    $criteria[] = "<span class='{$badgeClass}'>{$criterText}</span>";
} else {
    /* Não houve seleção de unidade - é necessário checar se há limite de visualização para a área primária do usuário */
    if (!empty($_SESSION['s_allowed_units'])) {
        
        $hasLimitationByAllowedUnits = true;

        $blockValues = array_map('intval', explode(',', $_SESSION['s_allowed_units']));
        $blockPlaceholders = implode(',', array_fill(0, count($blockValues), '?'));

        $sqlParams[] = array_merge($sqlParams, $blockValues);
        
        // $terms .= " AND inst.inst_cod IN ({$_SESSION['s_allowed_units']}) ";
        $terms .= " AND inst.inst_cod IN ({$blockPlaceholders}) ";
    }
}


$blockParams = [];
$blockPlaceholders = "";
/* Usuário do ativo */
/* Exibição dos critérios relacionados aos usuários dos ativos */
if (isset($post['no_empty_asset_user']) && !empty($post['no_empty_asset_user'])) {

    $criterText = trans('SMART_ASSETS_HAVING_USERS') . "<br />";
    $criteria[] = "<span class='{$badgeClass}'>{$criterText}</span>";
    $terms .= " ";
} elseif (isset($post['no_asset_user']) && !empty($post['no_asset_user'])) {

    $criterText = trans('SMART_ASSETS_NOT_HAVING_USERS') . "<br />";
    $criteria[] = "<span class='{$badgeClass}'>{$criterText}</span>";
    $terms .= " ";
} elseif (isset($post['asset_user']) && !empty($post['asset_user'])) {
    $criterText = "";
    
    $treatedPostField = array_map('intval', $post['asset_user']);


    $usersNames = getArrayOfUsersNamesByIds($conn, $treatedPostField);
    $criterText = implode(", ", $usersNames);

    $criterText = trans('FIELD_USER') . ": " . $criterText ."<br />";
    $criteria[] = "<span class='{$badgeClass}'>{$criterText}</span>";
    $terms .= " ";
} 



/* Etiqueta */
$field_label = trans('ASSET_TAG');
$post_field_sufix = "etiqueta";
$sql_column = "c.comp_inv";
$blockParams = [];
$blockPlaceholders = "";

if (isset($post['no_empty_' . $post_field_sufix]) && $post['no_empty_' . $post_field_sufix] == 1) {
    $terms .= " AND ( {$sql_column} != '-1' AND {$sql_column} != '0' AND {$sql_column} IS NOT NULL AND {$sql_column} != '' ) ";
    $criterText = $field_label . ": " . trans('SMART_NOT_EMPTY') . "<br />";
    $criteria[] = "<span class='{$badgeClass}'>{$criterText}</span>";

} elseif (isset($post['no_' . $post_field_sufix]) && $post['no_' . $post_field_sufix] == 1) {
    $terms .= " AND ( {$sql_column} = '-1' OR {$sql_column} = '0' OR {$sql_column} IS NULL OR {$sql_column} = '' ) ";
    $criterText = $field_label . ": " . trans('SMART_EMPTY') . "<br />";
    $criteria[] = "<span class='{$badgeClass}'>{$criterText}</span>";

} elseif (isset($post[$post_field_sufix]) && !empty($post[$post_field_sufix])) {
    
    $tmp = explode(',', (string)$post[$post_field_sufix]);
    $treatValues = array_map('noHtml', $tmp);
    $tagIN = "";
    foreach ($treatValues as $tag) {
        if (strlen((string)$tagIN)) $tagIN .= ", ";
        $tag = trim($tag);
        $tagIN .= "'{$tag}'";

        $blockParams[] = $tag;
        $sqlParams[] = $tag;
    }
    $blockPlaceholders = implode(',', array_fill(0, count($blockParams), '?'));
    // $terms .= " AND {$sql_column} IN ({$tagIN}) ";
    $terms .= " AND {$sql_column} IN ({$blockPlaceholders}) ";
    
    $criterText = $field_label . ": {$tagIN}<br />";
    $criteria[] = "<span class='{$badgeClass}'>{$criterText}</span>";
}


/* Tipo de ativo */
$field_label = trans('COL_TYPE');
$post_field_sufix = "equip_type";
$sql_column = "c.comp_tipo_equip";
$field_table = "tipo_equip";
$field_id = "tipo_cod";
$field_name = "tipo_nome";
$blockParams = [];
$blockPlaceholders = "";

if (isset($post['no_empty_' . $post_field_sufix]) && $post['no_empty_' . $post_field_sufix] == 1) {
    $terms .= " AND ( {$sql_column} != '-1' AND {$sql_column} != '0' AND {$sql_column} IS NOT NULL AND {$sql_column} != '') ";
    $criterText = $field_label . ": " . trans('SMART_NOT_EMPTY') . "<br />";
    $criteria[] = "<span class='{$badgeClass}'>{$criterText}</span>";

} elseif (isset($post['no_' . $post_field_sufix]) && $post['no_' . $post_field_sufix] == 1) {
    $terms .= " AND ( {$sql_column} = '-1' OR {$sql_column} = '0' OR {$sql_column} IS NULL OR {$sql_column} = '' ) ";
    $criterText = $field_label . ": " . trans('SMART_EMPTY') . "<br />";
    $criteria[] = "<span class='{$badgeClass}'>{$criterText}</span>";

} elseif (isset($post[$post_field_sufix]) && !empty($post[$post_field_sufix])) {
    
    $fieldIn = "";
    
    if (is_array($post[$post_field_sufix])) {

        $treatedPostField = array_map('intval', $post[$post_field_sufix]);

        foreach ($treatedPostField as $field) {
            if (strlen((string)$fieldIn)) $fieldIn .= ",";
            $fieldIn .= (int)$field;

            $blockParams[] = $field;
            $sqlParams[] = $field;
        }
    } else {
        /* Se não for array, indica que a requisição não está vindo do filtro avancado */
        $fieldIn = (int)$post[$post_field_sufix];
        $blockParams[] = $fieldIn;
        $sqlParams[] = $fieldIn;
    }

    $blockPlaceholders = implode(',', array_fill(0, count($blockParams), '?'));
    
    // $terms .= " AND {$sql_column} IN ({$fieldIn}) ";
    $terms .= " AND {$sql_column} IN ({$blockPlaceholders}) ";

    $criterText = "";
    $sqlCriter = "SELECT {$field_name} FROM {$field_table} WHERE {$field_id} in ({$blockPlaceholders}) ORDER BY {$field_name}";
    $resCriter = $conn->prepare($sqlCriter);
    $resCriter->execute($blockParams);
    foreach ($resCriter->fetchAll() as $rowCriter) {
        if (strlen((string)$criterText)) $criterText .= ", ";
        $criterText .= $rowCriter[$field_name];
    }
    $criterText = $field_label . ": " . $criterText ."<br />";
    $criteria[] = "<span class='{$badgeClass}'>{$criterText}</span>";
}


/* asset_or_resource : Filtra se é busca sobre todos os ativos ou apenas recursos */
$field_label = trans('CONSIDERS');
// $queryForTypes = [
//     1 => "",
//     2 => "AND cat.cat_is_product = 0",
//     3 => "AND cat.cat_is_product = 1"
// ];

$queryForTypes = [
    1 => "",
    2 => "AND (c.is_product IS NULL OR c.is_product = 0) ",
    3 => "AND c.is_product = 1"
];

$optionsForTypes = [
    1 => trans('ALL_TYPES'),
    2 => trans('ONLY_ASSETS'),
    3 => trans('ONLY_RESOURCES')
];
if (isset($post['asset_or_resource']) && !empty($post['asset_or_resource'])) {
    
    $treatedPostField = (int)$post['asset_or_resource'];
    
    $terms .= $queryForTypes[$treatedPostField];

    $criterText = $field_label . ": " . $optionsForTypes[$treatedPostField] ."<br />";
    $criteria[] = "<span class='{$badgeClass}'>{$criterText}</span>";
}







/* Categoria do tipo de ativo */
$field_label = trans('ASSET_CATEGORY');
$post_field_sufix = "asset_category";
$sql_column = "equip.tipo_categoria";
$field_table = "assets_categories";
$field_id = "id";
$field_name = "cat_name";
$blockParams = [];
$blockPlaceholders = "";


if (isset($post['no_empty_' . $post_field_sufix]) && $post['no_empty_' . $post_field_sufix] == 1) {
    $terms .= " AND ( {$sql_column} != '-1' AND {$sql_column} != '0' AND {$sql_column} IS NOT NULL AND {$sql_column} != '') ";
    $criterText = $field_label . ": " . trans('SMART_NOT_EMPTY') . "<br />";
    $criteria[] = "<span class='{$badgeClass}'>{$criterText}</span>";

} elseif (isset($post['no_' . $post_field_sufix]) && $post['no_' . $post_field_sufix] == 1) {
    $terms .= " AND ( {$sql_column} = '-1' OR {$sql_column} = '0' OR {$sql_column} IS NULL OR {$sql_column} = '' ) ";
    $criterText = $field_label . ": " . trans('SMART_EMPTY') . "<br />";
    $criteria[] = "<span class='{$badgeClass}'>{$criterText}</span>";

} elseif (isset($post[$post_field_sufix]) && !empty($post[$post_field_sufix])) {
    $fieldIn = "";
    
    
    if (is_array($post[$post_field_sufix])) {

        $treatedPostField = array_map('intval', $post[$post_field_sufix]);

        foreach ($treatedPostField as $field) {
            if (strlen((string)$fieldIn)) $fieldIn .= ",";
            $fieldIn .= (int)$field;

            $blockParams[] = $field;
            $sqlParams[] = $field;
        }
    } else {
        /* Se não for array, indica que a requisição não está vindo do filtro avancado */
        $fieldIn = (int)$post[$post_field_sufix];
        $blockParams[] = $fieldIn;
        $sqlParams[] = $fieldIn;
    }
    
    $blockPlaceholders = implode(',', array_fill(0, count($blockParams), '?'));
    
    // $terms .= " AND {$sql_column} IN ({$fieldIn}) ";
    $terms .= " AND {$sql_column} IN ({$blockPlaceholders}) ";

    $criterText = "";
    $sqlCriter = "SELECT {$field_name} FROM {$field_table} WHERE {$field_id} in ({$blockPlaceholders}) ORDER BY {$field_name}";
    $resCriter = $conn->prepare($sqlCriter);
    $resCriter->execute($blockParams);
    foreach ($resCriter->fetchAll() as $rowCriter) {
        if (strlen((string)$criterText)) $criterText .= ", ";
        $criterText .= $rowCriter[$field_name];
    }
    $criterText = $field_label . ": " . $criterText ."<br />";
    $criteria[] = "<span class='{$badgeClass}'>{$criterText}</span>";
}




/* Fabricante */
$field_label = trans('COL_MANUFACTURER');
$post_field_sufix = "manufacturer";
$sql_column = "fab.fab_cod";
$field_table = "fabricantes";
$field_id = "fab_cod";
$field_name = "fab_nome";
$blockParams = [];
$blockPlaceholders = "";


if (isset($post['no_empty_' . $post_field_sufix]) && $post['no_empty_' . $post_field_sufix] == 1) {
    $terms .= " AND ( {$sql_column} != '-1' AND {$sql_column} != '0' AND {$sql_column} IS NOT NULL AND {$sql_column} != '') ";
    $criterText = $field_label . ": " . trans('SMART_NOT_EMPTY') . "<br />";
    $criteria[] = "<span class='{$badgeClass}'>{$criterText}</span>";

} elseif (isset($post['no_' . $post_field_sufix]) && $post['no_' . $post_field_sufix] == 1) {
    $terms .= " AND ( {$sql_column} = '-1' OR {$sql_column} = '0' OR {$sql_column} IS NULL OR {$sql_column} = '' ) ";
    $criterText = $field_label . ": " . trans('SMART_EMPTY') . "<br />";
    $criteria[] = "<span class='{$badgeClass}'>{$criterText}</span>";

} elseif (isset($post[$post_field_sufix]) && !empty($post[$post_field_sufix])) {
    
    $treatedPostField = array_map('intval', $post[$post_field_sufix]);
    
    $fieldIn = "";
    foreach ($treatedPostField as $field) {
        if (strlen((string)$fieldIn)) $fieldIn .= ",";
        $fieldIn .= (int)$field;

        $blockParams[] = $field;
        $sqlParams[] = $field;
    }
    
    $blockPlaceholders = implode(',', array_fill(0, count($blockParams), '?'));
    // $terms .= " AND {$sql_column} IN ({$fieldIn}) ";
    $terms .= " AND {$sql_column} IN ({$blockPlaceholders}) ";

    $criterText = "";
    $sqlCriter = "SELECT {$field_name} FROM {$field_table} WHERE {$field_id} in ({$blockPlaceholders}) ORDER BY {$field_name}";
    $resCriter = $conn->prepare($sqlCriter);
    $resCriter->execute($blockParams);
    foreach ($resCriter->fetchAll() as $rowCriter) {
        if (strlen((string)$criterText)) $criterText .= ", ";
        $criterText .= $rowCriter[$field_name];
    }
    $criterText = $field_label . ": " . $criterText ."<br />";
    $criteria[] = "<span class='{$badgeClass}'>{$criterText}</span>";
}


/* Modelo */
$field_label = trans('COL_MODEL');
$post_field_sufix = "model";
$sql_column = "model.marc_cod";
$field_table = "marcas_comp";
$field_id = "marc_cod";
$field_name = "marc_nome";
$blockParams = [];
$blockPlaceholders = "";

if (isset($post['no_empty_' . $post_field_sufix]) && $post['no_empty_' . $post_field_sufix] == 1) {
    $terms .= " AND ( {$sql_column} != '-1' AND {$sql_column} != '0' AND {$sql_column} IS NOT NULL AND {$sql_column} != '') ";
    $criterText = $field_label . ": " . trans('SMART_NOT_EMPTY') . "<br />";
    $criteria[] = "<span class='{$badgeClass}'>{$criterText}</span>";

} elseif (isset($post['no_' . $post_field_sufix]) && $post['no_' . $post_field_sufix] == 1) {
    $terms .= " AND ( {$sql_column} = '-1' OR {$sql_column} = '0' OR {$sql_column} IS NULL OR {$sql_column} = '' ) ";
    $criterText = $field_label . ": " . trans('SMART_EMPTY') . "<br />";
    $criteria[] = "<span class='{$badgeClass}'>{$criterText}</span>";

} elseif (isset($post[$post_field_sufix]) && !empty($post[$post_field_sufix])) {
    $fieldIn = "";
    
    if (is_array($post[$post_field_sufix])) {

        $treatedPostField = array_map('intval', $post[$post_field_sufix]);

        foreach ($treatedPostField as $field) {
            if (strlen((string)$fieldIn)) $fieldIn .= ",";
            $fieldIn .= (int)$field;

            $blockParams[] = $field;
            $sqlParams[] = $field;
        }
    } else {
        $fieldIn = (int)$post[$post_field_sufix];
        $blockParams[] = $fieldIn;
        $sqlParams[] = $fieldIn;
    }
    
    $blockPlaceholders = implode(',', array_fill(0, count($blockParams), '?'));
    // $terms .= " AND {$sql_column} IN ({$fieldIn}) ";
    $terms .= " AND {$sql_column} IN ({$blockPlaceholders}) ";

    $criterText = "";
    $sqlCriter = "SELECT {$field_name} FROM {$field_table} WHERE {$field_id} in ({$blockPlaceholders}) ORDER BY {$field_name}";
    $resCriter = $conn->prepare($sqlCriter);
    $resCriter->execute($blockParams);
    foreach ($resCriter->fetchAll() as $rowCriter) {
        if (strlen((string)$criterText)) $criterText .= ", ";
        $criterText .= $rowCriter[$field_name];
    }
    $criterText = $field_label . ": " . $criterText ."<br />";
    $criteria[] = "<span class='{$badgeClass}'>{$criterText}</span>";
}



/* Serial number */
$field_label = trans('SERIAL_NUMBER');
$post_field_sufix = "serial_number";
$sql_column = "c.comp_sn";
$blockParams = [];
$blockPlaceholders = "";

if (isset($post['no_empty_' . $post_field_sufix]) && $post['no_empty_' . $post_field_sufix] == 1) {
    $terms .= " AND ( {$sql_column} != '-1' AND {$sql_column} != '0' AND {$sql_column} IS NOT NULL AND {$sql_column} != '' ) ";
    $criterText = $field_label . ": " . trans('SMART_NOT_EMPTY') . "<br />";
    $criteria[] = "<span class='{$badgeClass}'>{$criterText}</span>";

} elseif (isset($post['no_' . $post_field_sufix]) && $post['no_' . $post_field_sufix] == 1) {
    $terms .= " AND ( {$sql_column} = '-1' OR {$sql_column} = '0' OR {$sql_column} IS NULL OR {$sql_column} = '' ) ";
    $criterText = $field_label . ": " . trans('SMART_EMPTY') . "<br />";
    $criteria[] = "<span class='{$badgeClass}'>{$criterText}</span>";

} elseif (isset($post[$post_field_sufix]) && !empty($post[$post_field_sufix])) {
    
    $tmp = explode(',', (string)$post[$post_field_sufix]);
    $treatValues = array_map('noHtml', $tmp);
    $tagIN = "";
    foreach ($treatValues as $tag) {
        if (strlen((string)$tagIN)) $tagIN .= ", ";
        $tag = trim($tag);
        $tagIN .= "'{$tag}'";

        $blockParams[] = $tag;
        $sqlParams[] = $tag;
    }
    $blockPlaceholders = implode(',', array_fill(0, count($blockParams), '?'));
    // $terms .= " AND {$sql_column} IN ({$tagIN}) ";
    $terms .= " AND {$sql_column} IN ({$blockPlaceholders}) ";
    
    $criterText = $field_label . ": {$tagIN}<br />";
    $criteria[] = "<span class='{$badgeClass}'>{$criterText}</span>";
}


/* Part-number */
$field_label = trans('COL_PARTNUMBER');
$post_field_sufix = "part_number";
$sql_column = "c.comp_part_number";
$blockParams = [];
$blockPlaceholders = "";

if (isset($post['no_empty_' . $post_field_sufix]) && $post['no_empty_' . $post_field_sufix] == 1) {
    $terms .= " AND ( {$sql_column} != '-1' AND {$sql_column} != '0' AND {$sql_column} IS NOT NULL AND {$sql_column} != '' ) ";
    $criterText = $field_label . ": " . trans('SMART_NOT_EMPTY') . "<br />";
    $criteria[] = "<span class='{$badgeClass}'>{$criterText}</span>";

} elseif (isset($post['no_' . $post_field_sufix]) && $post['no_' . $post_field_sufix] == 1) {
    $terms .= " AND ( {$sql_column} = '-1' OR {$sql_column} = '0' OR {$sql_column} IS NULL OR {$sql_column} = '' ) ";
    $criterText = $field_label . ": " . trans('SMART_EMPTY') . "<br />";
    $criteria[] = "<span class='{$badgeClass}'>{$criterText}</span>";

} elseif (isset($post[$post_field_sufix]) && !empty($post[$post_field_sufix])) {
    
    $tmp = explode(',', (string)$post[$post_field_sufix]);
    $treatValues = array_map('noHtml', $tmp);
    $tagIN = "";
    foreach ($treatValues as $tag) {
        if (strlen((string)$tagIN)) $tagIN .= ", ";
        $tag = trim($tag);
        $tagIN .= "'{$tag}'";

        $blockParams[] = $tag;
        $sqlParams[] = $tag;
    }
    $blockPlaceholders = implode(',', array_fill(0, count($blockParams), '?'));
    
    $terms .= " AND {$sql_column} IN ({$blockPlaceholders}) ";
    
    $criterText = $field_label . ": {$tagIN}<br />";
    $criteria[] = "<span class='{$badgeClass}'>{$criterText}</span>";
}




/* Departamento */
$field_label = trans('DEPARTMENT');
$post_field_sufix = "departamento";
$sql_column = "c.comp_local";
$field_table = "localizacao";
$field_id = "loc_id";
$field_name = "local";
$blockParams = [];
$blockPlaceholders = "";

if (isset($post['no_empty_' . $post_field_sufix]) && $post['no_empty_' . $post_field_sufix] == 1) {
    $terms .= " AND ( {$sql_column} != '-1' AND {$sql_column} != '0' AND {$sql_column} IS NOT NULL AND {$sql_column} != '') ";
    $criterText = $field_label . ": " . trans('SMART_NOT_EMPTY') . "<br />";
    $criteria[] = "<span class='{$badgeClass}'>{$criterText}</span>";

} elseif (isset($post['no_' . $post_field_sufix]) && $post['no_' . $post_field_sufix] == 1) {
    $terms .= " AND ( {$sql_column} = '-1' OR {$sql_column} = '0' OR {$sql_column} IS NULL OR {$sql_column} = '' ) ";
    $criterText = $field_label . ": " . trans('SMART_EMPTY') . "<br />";
    $criteria[] = "<span class='{$badgeClass}'>{$criterText}</span>";

} elseif (isset($post[$post_field_sufix]) && !empty($post[$post_field_sufix])) {
    $fieldIn = "";
    
    
    if (is_array($post[$post_field_sufix])) {

        $treatedPostField = array_map('intval', $post[$post_field_sufix]);

        foreach ($treatedPostField as $field) {
            if (strlen((string)$fieldIn)) $fieldIn .= ",";
            $fieldIn .= (int)$field;

            $blockParams[] = $field;
            $sqlParams[] = $field;
        }
    } else {
        /* Se não for array, indica que a requisição não está vindo do filtro avancado */
        $fieldIn = (int)$post[$post_field_sufix];
        $blockParams[] = $fieldIn;
        $sqlParams[] = $fieldIn;
    }
    $blockPlaceholders = implode(',', array_fill(0, count($blockParams), '?'));
    $terms .= " AND {$sql_column} IN ({$blockPlaceholders}) ";

    $criterText = "";
    $sqlCriter = "SELECT {$field_name} FROM {$field_table} WHERE {$field_id} in ({$blockPlaceholders}) ORDER BY {$field_name}";
    $resCriter = $conn->prepare($sqlCriter);
    $resCriter->execute($blockParams);
    foreach ($resCriter->fetchAll() as $rowCriter) {
        if (strlen((string)$criterText)) $criterText .= ", ";
        $criterText .= $rowCriter[$field_name];
    }
    $criterText = $field_label . ": " . $criterText ."<br />";
    $criteria[] = "<span class='{$badgeClass}'>{$criterText}</span>";
}




/* Situação */
$field_label = trans('STATE');
$post_field_sufix = "condition";
$sql_column = "c.comp_situac";
$field_table = "situacao";
$field_id = "situac_cod";
$field_name = "situac_nome";
$blockParams = [];
$blockPlaceholders = "";

if (isset($post['no_empty_' . $post_field_sufix]) && $post['no_empty_' . $post_field_sufix] == 1) {
    $terms .= " AND ( {$sql_column} != '-1' AND {$sql_column} != '0' AND {$sql_column} IS NOT NULL AND {$sql_column} != '') ";
    $criterText = $field_label . ": " . trans('SMART_NOT_EMPTY') . "<br />";
    $criteria[] = "<span class='{$badgeClass}'>{$criterText}</span>";

} elseif (isset($post['no_' . $post_field_sufix]) && $post['no_' . $post_field_sufix] == 1) {
    $terms .= " AND ( {$sql_column} = '-1' OR {$sql_column} = '0' OR {$sql_column} IS NULL OR {$sql_column} = '' ) ";
    $criterText = $field_label . ": " . trans('SMART_EMPTY') . "<br />";
    $criteria[] = "<span class='{$badgeClass}'>{$criterText}</span>";

} elseif (isset($post[$post_field_sufix]) && !empty($post[$post_field_sufix])) {

    $treatedPostField = array_map('intval', $post[$post_field_sufix]);
    
    $fieldIn = "";
    foreach ($treatedPostField as $field) {
        if (strlen((string)$fieldIn)) $fieldIn .= ",";
        $fieldIn .= (int)$field;
        $blockParams[] = $field;
        $sqlParams[] = $field;
    }
    $blockPlaceholders = implode(',', array_fill(0, count($blockParams), '?'));
    $terms .= " AND {$sql_column} IN ({$blockPlaceholders}) ";

    $criterText = "";
    $sqlCriter = "SELECT {$field_name} FROM {$field_table} WHERE {$field_id} in ({$blockPlaceholders}) ORDER BY {$field_name}";
    $resCriter = $conn->prepare($sqlCriter);
    $resCriter->execute($blockParams);
    foreach ($resCriter->fetchAll() as $rowCriter) {
        if (strlen((string)$criterText)) $criterText .= ", ";
        $criterText .= $rowCriter[$field_name];
    }
    $criterText = $field_label . ": " . $criterText ."<br />";
    $criteria[] = "<span class='{$badgeClass}'>{$criterText}</span>";
}

/* Fornecedores */
$field_label = trans('COL_VENDOR');
$post_field_sufix = "supplier";
$sql_column = "c.comp_fornecedor";
$field_table = "fornecedores";
$field_id = "forn_cod";
$field_name = "forn_nome";
$blockParams = [];
$blockPlaceholders = "";

if (isset($post['no_empty_' . $post_field_sufix]) && $post['no_empty_' . $post_field_sufix] == 1) {
    $terms .= " AND ( {$sql_column} != '-1' AND {$sql_column} != '0' AND {$sql_column} IS NOT NULL AND {$sql_column} != '') ";
    $criterText = $field_label . ": " . trans('SMART_NOT_EMPTY') . "<br />";
    $criteria[] = "<span class='{$badgeClass}'>{$criterText}</span>";

} elseif (isset($post['no_' . $post_field_sufix]) && $post['no_' . $post_field_sufix] == 1) {
    $terms .= " AND ( {$sql_column} = '-1' OR {$sql_column} = '0' OR {$sql_column} IS NULL OR {$sql_column} = '' ) ";
    $criterText = $field_label . ": " . trans('SMART_EMPTY') . "<br />";
    $criteria[] = "<span class='{$badgeClass}'>{$criterText}</span>";

} elseif (isset($post[$post_field_sufix]) && !empty($post[$post_field_sufix])) {
    
    $treatedPostField = array_map('intval', $post[$post_field_sufix]);
    
    $fieldIn = "";
    foreach ($treatedPostField as $field) {
        if (strlen((string)$fieldIn)) $fieldIn .= ",";
        $fieldIn .= (int)$field;
        $blockParams[] = $field;
        $sqlParams[] = $field;
    }
    $blockPlaceholders = implode(',', array_fill(0, count($blockParams), '?'));
    $terms .= " AND {$sql_column} IN ({$blockPlaceholders}) ";

    $criterText = "";
    $sqlCriter = "SELECT {$field_name} FROM {$field_table} WHERE {$field_id} in ({$blockPlaceholders}) ORDER BY {$field_name}";
    $resCriter = $conn->prepare($sqlCriter);
    $resCriter->execute($blockParams);
    foreach ($resCriter->fetchAll() as $rowCriter) {
        if (strlen((string)$criterText)) $criterText .= ", ";
        $criterText .= $rowCriter[$field_name];
    }
    $criterText = $field_label . ": " . $criterText ."<br />";
    $criteria[] = "<span class='{$badgeClass}'>{$criterText}</span>";
}

/* Centro de Custo */
$field_label = trans('COST_CENTER');
$post_field_sufix = "cost_center";
$sql_column = "c.comp_ccusto";
$db_name = DB_CCUSTO;
$field_table = TB_CCUSTO;
$field_id = CCUSTO_ID;
$field_name = CCUSTO_DESC;
$blockParams = [];
$blockPlaceholders = "";

if (isset($post['no_empty_' . $post_field_sufix]) && $post['no_empty_' . $post_field_sufix] == 1) {
    $terms .= " AND ( {$sql_column} != '-1' AND {$sql_column} != '0' AND {$sql_column} IS NOT NULL AND {$sql_column} != '') ";
    $criterText = $field_label . ": " . trans('SMART_NOT_EMPTY') . "<br />";
    $criteria[] = "<span class='{$badgeClass}'>{$criterText}</span>";

} elseif (isset($post['no_' . $post_field_sufix]) && $post['no_' . $post_field_sufix] == 1) {
    $terms .= " AND ( {$sql_column} = '-1' OR {$sql_column} = '0' OR {$sql_column} IS NULL OR {$sql_column} = '' ) ";
    $criterText = $field_label . ": " . trans('SMART_EMPTY') . "<br />";
    $criteria[] = "<span class='{$badgeClass}'>{$criterText}</span>";

} elseif (isset($post[$post_field_sufix]) && !empty($post[$post_field_sufix])) {
    
    $treatedPostField = array_map('intval', $post[$post_field_sufix]);
    
    $fieldIn = "";
    foreach ($treatedPostField as $field) {
        if (strlen((string)$fieldIn)) $fieldIn .= ",";
        $fieldIn .= (int)$field;
        $blockParams[] = $field;
        $sqlParams[] = $field;
    }
    $blockPlaceholders = implode(',', array_fill(0, count($blockParams), '?'));
    $terms .= " AND {$sql_column} IN ({$blockPlaceholders}) ";

    $criterText = "";
    $sqlCriter = "SELECT {$field_name} FROM {$db_name}.{$field_table} WHERE {$field_id} in ({$blockPlaceholders}) ORDER BY {$field_name}";
    $resCriter = $conn->prepare($sqlCriter);
    $resCriter->execute($blockParams);
    foreach ($resCriter->fetchAll() as $rowCriter) {
        if (strlen((string)$criterText)) $criterText .= ", ";
        $criterText .= $rowCriter[$field_name];
    }
    $criterText = $field_label . ": " . $criterText ."<br />";
    $criteria[] = "<span class='{$badgeClass}'>{$criterText}</span>";
}

/* Nota Fiscal */
$field_label = trans('INVOICE_NUMBER');
$post_field_sufix = "invoice_number";
$sql_column = "c.comp_nf";
$blockParams = [];
$blockPlaceholders = "";


if (isset($post['no_empty_' . $post_field_sufix]) && $post['no_empty_' . $post_field_sufix] == 1) {
    $terms .= " AND ( {$sql_column} != '-1' AND {$sql_column} != '0' AND {$sql_column} IS NOT NULL AND {$sql_column} != '' ) ";
    $criterText = $field_label . ": " . trans('SMART_NOT_EMPTY') . "<br />";
    $criteria[] = "<span class='{$badgeClass}'>{$criterText}</span>";

} elseif (isset($post['no_' . $post_field_sufix]) && $post['no_' . $post_field_sufix] == 1) {
    $terms .= " AND ( {$sql_column} = '-1' OR {$sql_column} = '0' OR {$sql_column} IS NULL OR {$sql_column} = '' ) ";
    $criterText = $field_label . ": " . trans('SMART_EMPTY') . "<br />";
    $criteria[] = "<span class='{$badgeClass}'>{$criterText}</span>";

} elseif (isset($post[$post_field_sufix]) && !empty($post[$post_field_sufix])) {
    
    $tmp = explode(',', (string)$post[$post_field_sufix]);
    $treatValues = array_map('noHtml', $tmp);
    $tagIN = "";
    foreach ($treatValues as $tag) {
        if (strlen((string)$tagIN)) $tagIN .= ", ";
        $tag = trim($tag);
        $tagIN .= "'{$tag}'";

        $blockParams[] = $tag;
        $sqlParams[] = $tag;
    }
    $blockPlaceholders = implode(',', array_fill(0, count($blockParams), '?'));
    $terms .= " AND {$sql_column} IN ({$blockPlaceholders}) ";
    
    $criterText = $field_label . ": {$tagIN}<br />";
    $criteria[] = "<span class='{$badgeClass}'>{$criterText}</span>";
}


/* Assistência */
$field_label = trans('ASSISTENCE');
$post_field_sufix = "assistance";
$sql_column = "c.comp_assist";
$field_table = "assistencia";
$field_id = "assist_cod";
$field_name = "assist_desc";
$blockParams = [];
$blockPlaceholders = "";

if (isset($post['no_empty_' . $post_field_sufix]) && $post['no_empty_' . $post_field_sufix] == 1) {
    $terms .= " AND ( {$sql_column} != '-1' AND {$sql_column} != '0' AND {$sql_column} IS NOT NULL AND {$sql_column} != '') ";
    $criterText = $field_label . ": " . trans('SMART_NOT_EMPTY') . "<br />";
    $criteria[] = "<span class='{$badgeClass}'>{$criterText}</span>";

} elseif (isset($post['no_' . $post_field_sufix]) && $post['no_' . $post_field_sufix] == 1) {
    $terms .= " AND ( {$sql_column} = '-1' OR {$sql_column} = '0' OR {$sql_column} IS NULL OR {$sql_column} = '' ) ";
    $criterText = $field_label . ": " . trans('SMART_EMPTY') . "<br />";
    $criteria[] = "<span class='{$badgeClass}'>{$criterText}</span>";

} elseif (isset($post[$post_field_sufix]) && !empty($post[$post_field_sufix])) {
    
    $treatedPostField = array_map('intval', $post[$post_field_sufix]);
    
    $fieldIn = "";
    foreach ($treatedPostField as $field) {
        if (strlen((string)$fieldIn)) $fieldIn .= ",";
        $fieldIn .= (int)$field;

        $blockParams[] = $field;
        $sqlParams[] = $field;
    }
    $blockPlaceholders = implode(',', array_fill(0, count($blockParams), '?'));
    $terms .= " AND {$sql_column} IN ({$blockPlaceholders}) ";

    $criterText = "";
    $sqlCriter = "SELECT {$field_name} FROM {$field_table} WHERE {$field_id} in ({$blockPlaceholders}) ORDER BY {$field_name}";
    $resCriter = $conn->prepare($sqlCriter);
    $resCriter->execute($blockParams);
    foreach ($resCriter->fetchAll() as $rowCriter) {
        if (strlen((string)$criterText)) $criterText .= ", ";
        $criterText .= $rowCriter[$field_name];
    }
    $criterText = $field_label . ": " . $criterText ."<br />";
    $criteria[] = "<span class='{$badgeClass}'>{$criterText}</span>";
}


/* Tipo de garantia */
$field_label = trans('FIELD_TYPE_WARRANTY');
$post_field_sufix = "warranty_type";
$sql_column = "c.comp_tipo_garant";
$field_table = "tipo_garantia";
$field_id = "tipo_garant_cod";
$field_name = "tipo_garant_nome";
$blockParams = [];
$blockPlaceholders = "";

if (isset($post['no_empty_' . $post_field_sufix]) && $post['no_empty_' . $post_field_sufix] == 1) {
    $terms .= " AND ( {$sql_column} != '-1' AND {$sql_column} != '0' AND {$sql_column} IS NOT NULL AND {$sql_column} != '') ";
    $criterText = $field_label . ": " . trans('SMART_NOT_EMPTY') . "<br />";
    $criteria[] = "<span class='{$badgeClass}'>{$criterText}</span>";

} elseif (isset($post['no_' . $post_field_sufix]) && $post['no_' . $post_field_sufix] == 1) {
    $terms .= " AND ( {$sql_column} = '-1' OR {$sql_column} = '0' OR {$sql_column} IS NULL OR {$sql_column} = '' ) ";
    $criterText = $field_label . ": " . trans('SMART_EMPTY') . "<br />";
    $criteria[] = "<span class='{$badgeClass}'>{$criterText}</span>";

} elseif (isset($post[$post_field_sufix]) && !empty($post[$post_field_sufix])) {

    $treatedPostField = array_map('intval', $post[$post_field_sufix]);
    
    $fieldIn = "";
    foreach ($treatedPostField as $field) {
        if (strlen((string)$fieldIn)) $fieldIn .= ",";
        $fieldIn .= (int)$field;

        $blockParams[] = $field;
        $sqlParams[] = $field;
    }
    $blockPlaceholders = implode(',', array_fill(0, count($blockParams), '?'));
    $terms .= " AND {$sql_column} IN ({$blockPlaceholders}) ";

    $criterText = "";
    $sqlCriter = "SELECT {$field_name} FROM {$field_table} WHERE {$field_id} in ({$blockPlaceholders}) ORDER BY {$field_name}";
    $resCriter = $conn->prepare($sqlCriter);
    $resCriter->execute($blockParams);
    foreach ($resCriter->fetchAll() as $rowCriter) {
        if (strlen((string)$criterText)) $criterText .= ", ";
        $criterText .= $rowCriter[$field_name];
    }
    $criterText = $field_label . ": " . $criterText ."<br />";
    $criteria[] = "<span class='{$badgeClass}'>{$criterText}</span>";
}

/* Garantia */
$field_label = trans('WARRANTY_STATUS');
$post_field_sufix = "warranty_status";
$blockParams = [];
$blockPlaceholders = "";


if (isset($post['no_empty_' . $post_field_sufix]) && $post['no_empty_' . $post_field_sufix] == 1) {
    $terms .= " AND (c.comp_data_compra IS NOT NULL AND c.comp_garant_meses IS NOT NULL) ";
    $criterText = $field_label . ": " . trans('SMART_NOT_EMPTY') . "<br />";
    $criteria[] = "<span class='{$badgeClass}'>{$criterText}</span>";

} elseif (isset($post['no_' . $post_field_sufix]) && $post['no_' . $post_field_sufix] == 1) {
    $terms .= " AND (c.comp_data_compra IS NULL OR c.comp_garant_meses IS NULL) ";
    $criterText = $field_label . ": " . trans('SMART_EMPTY') . "<br />";
    $criteria[] = "<span class='{$badgeClass}'>{$criterText}</span>";

} elseif (isset($post[$post_field_sufix]) && !empty($post[$post_field_sufix])) {
    
    $criterText = "";

    if ((int)$post[$post_field_sufix] == 1) {
        $terms .= " AND (date_add(c.comp_data_compra, INTERVAL tmp.tempo_meses month) >= now()) ";
        $criterText .= trans('UNDER_WARRANTY');
    } elseif ((int)$post[$post_field_sufix] == 2) {
        $terms .= " AND (date_add(c.comp_data_compra, INTERVAL tmp.tempo_meses month) < now()) ";
        $criterText .= trans('SEL_GUARANTEE_EXPIRED');
    }
    
    $criterText = $field_label . ": " . $criterText ."<br />";
    $criteria[] = "<span class='{$badgeClass}'>{$criterText}</span>";
}


/* Data mínima de aquisição */
$field_label = trans('SMART_MIN_PURCHASE_DATE');
$post_field_sufix = "purchase_date_from";
$sql_column = "c.comp_data_compra";
$blockParams = [];
$blockPlaceholders = "";


if (isset($post['no_empty_' . $post_field_sufix]) && $post['no_empty_' . $post_field_sufix] == 1) {
    $terms .= " AND ( {$sql_column} IS NOT NULL ) ";
    $criterText = $field_label . ": " . trans('SMART_NOT_EMPTY') . "<br />";
    $criteria[] = "<span class='{$badgeClass}'>{$criterText}</span>";

} elseif (isset($post['no_' . $post_field_sufix]) && $post['no_' . $post_field_sufix] == 1) {
    $terms .= " AND ( {$sql_column} IS NULL ) ";
    $criterText = $field_label . ": " . trans('SMART_EMPTY') . "<br />";
    $criteria[] = "<span class='{$badgeClass}'>{$criterText}</span>";

} elseif (isset($post[$post_field_sufix]) && !empty($post[$post_field_sufix])) {
    

    $treatedPostField = noHtml($post[$post_field_sufix]);

    if (!isValidDate($treatedPostField, 'd/m/Y')) {
        $errorFieldMessage = trans('MSG_ERROR_WRONG_FORMATTED') . ": " . $field_label;
        echo message('warning', '', $errorFieldMessage, '', '' , 1);
        exit;
    }

    $date_from = "";
    $date_from = $treatedPostField . " 00:00:00";
    $date_from = dateDB($date_from);

    $blockParams[] = $date_from;
    $sqlParams[] = $date_from;
    
    $terms .= "  AND ( {$sql_column} >= ? ) ";
    
    $criterText = $field_label . ": " . $treatedPostField . "<br />";
    $criteria[] = "<span class='{$badgeClass}'>{$criterText}</span>";
}


/* Data máxima de aquisição */
$field_label = trans('SMART_MAX_PURCHASE_DATE');
$post_field_sufix = "purchase_date_to";
$sql_column = "c.comp_data_compra";
$blockParams = [];
$blockPlaceholders = "";

if (isset($post['no_empty_' . $post_field_sufix]) && $post['no_empty_' . $post_field_sufix] == 1) {
    $terms .= " AND ( {$sql_column} IS NOT NULL ) ";
    $criterText = $field_label . ": " . trans('SMART_NOT_EMPTY') . "<br />";
    $criteria[] = "<span class='{$badgeClass}'>{$criterText}</span>";

} elseif (isset($post['no_' . $post_field_sufix]) && $post['no_' . $post_field_sufix] == 1) {
    $terms .= " AND ( {$sql_column} IS NULL ) ";
    $criterText = $field_label . ": " . trans('SMART_EMPTY') . "<br />";
    $criteria[] = "<span class='{$badgeClass}'>{$criterText}</span>";

} elseif (isset($post[$post_field_sufix]) && !empty($post[$post_field_sufix])) {
    
    $treatedPostField = noHtml($post[$post_field_sufix]);

    if (!isValidDate($treatedPostField, 'd/m/Y')) {
        $errorFieldMessage = trans('MSG_ERROR_WRONG_FORMATTED') . ": " . $field_label;
        echo message('warning', '', $errorFieldMessage, '', '' , 1);
        exit;
    }


    $date_from = "";
    $date_from = $treatedPostField . " 23:59:59";
    $date_from = dateDB($date_from);

    $blockParams[] = $date_from;
    $sqlParams[] = $date_from;
    
    $terms .= "  AND ( {$sql_column} <= ? ) ";
    
    $criterText = $field_label . ": " . $treatedPostField . "<br />";
    $criteria[] = "<span class='{$badgeClass}'>{$criterText}</span>";
}





// if (empty($terms)) {
//     $criterText = trans('SMART_WITHOUT_SEARCH_CRITERIA') . "<br />";
//     $criteria[] = "<span class='{$badgeClassEmptySearch}'>{$criterText}</span>";
// }

// echo $terms;

/** @var array $QRY */
$sql = $QRY["full_detail_ini"];
$sql .= $terms;
$sql .= " ORDER BY instituicao, etiqueta";

// /* Controle para evitar consultas sem critérios relevantes */
// if (empty(trim($terms))) {
//     $criterText = trans('SMART_WITHOUT_SEARCH_CRITERIA') . "<br />";
//     $criteria[] = "<span class='{$badgeClassEmptySearch}'>{$criterText}</span>";

//     /* Não permito a busca de ativos sem ao menos um critério dentro dos campos oficiais */
//     echo message('warning', '', trans('CHOOSE_AT_LEAST_ONE_CRITERIA_ASSETS'), '', '' , 1);
//     exit;

// }

$allParams = array_merge($unitValues, $sqlParams);

$sqlResult = $conn->prepare($sql);
$sqlResult->execute($allParams);
$totalFiltered = $sqlResult->rowCount();

/* Exibição dos critérios sobre os atributos diretos do ativo pesquisado */
if (!empty($post['measure_type'])) {
    $i = 0;
    foreach ($post['measure_type'] as $measure) {
        if (!empty($post['measure_value'][$i]) && !empty($post['operation'][$i]) && !empty($post['measure_unit'][$i])) {
            

            if (!in_array($post['operation'][$i], $possibleOperations)) {
                $errorFieldMessage = trans('MSG_INVALID_OPERATION');
                echo message('warning', '', $errorFieldMessage, '', '' , 1);
                exit;
            }



            $measure_type_name = getMeasureTypes($conn, (int)$post['measure_type'][$i])['mt_name'];
            $measure_unit_name = getMeasureUnits($conn, (int)$post['measure_unit'][$i])['unit_abbrev'];

            $criterText = $measure_type_name . '&nbsp;' . $post['operation'][$i] . '&nbsp;' . noHtml($post['measure_value'][$i]) . $measure_unit_name . "<br />";
            $criteria[] = "<span class='{$badgeClassDirectAttributes}'>{$criterText}</span>";
        }
        $i++;
    }
}



/* Exibição dos critérios sobre os atributos agregados ao ativo pesquisado */
if (!empty($post['asset_type_aggregated'])) {
    $i = 0;
    foreach ($post['asset_type_aggregated'] as $type_aggregated) {
        
        if (!empty($post['asset_type_aggregated']) && !empty($post['measure_type_aggregated']) && !empty($post['measure_value_aggregated'][$i]) && !empty($post['measure_unit_aggregated'][$i])) {
            
            $asset_type_name = getAssetsTypes($conn, (int)$post['asset_type_aggregated'][$i])['tipo_nome'];
            $measure_type_name = getMeasureTypes($conn, (int)$post['measure_type_aggregated'][$i])['mt_name'];
            $measure_unit_name = getMeasureUnits($conn, (int)$post['measure_unit_aggregated'][$i])['unit_abbrev'];

            $criterText = $asset_type_name . '&nbsp;' . trans('WITH') . '&nbsp;' . $measure_type_name . '&nbsp;' . noHtml($post['operation_aggregated'][$i]) . '&nbsp;' . noHtml($post['measure_value_aggregated'][$i]) . $measure_unit_name . "<br />";
             
            $criteria[] = "<span class='{$badgeClassAggregatedAttributes}'>{$criterText}</span>";
            
        } elseif (isset($post['no_empty_']) && count($post['no_empty_']) && array_key_exists($post['asset_type_aggregated'][$i], $post['no_empty_'])) {
            
            $asset_type_name = getAssetsTypes($conn, $post['asset_type_aggregated'][$i])['tipo_nome'];
            $criterText = $asset_type_name . ':&nbsp;' . trans('OCO_SEL_ANY'). "<br />";
            $criteria[] = "<span class='{$badgeClassAggregatedAttributes}'>{$criterText}</span>";
            

        } elseif (isset($post['no_']) && count($post['no_']) && array_key_exists($post['asset_type_aggregated'][$i], $post['no_'])) {
            $asset_type_name = getAssetsTypes($conn, (int)$post['asset_type_aggregated'][$i])['tipo_nome'];
            $criterText = $asset_type_name . ':&nbsp;' . trans('SEL_NONE');
            $criteria[] = "<span class='{$badgeClassAggregatedAttributes}'>{$criterText}</span>";
        }

        
        $i++;
    }
}









/**
 * Campos personalizados
 * Tipos de campos possíveis:
 * ["date", "datetime", "select", "select_multi", "number", "text", "textarea", "checkbox"]
 * 
 * Até o momento esses são os campos permitidos e tratados:
 * ["date", "datetime", "select", "select_multi", "number", "text", "textarea", "checkbox"]
 */

$custom_fields = [];
$custom_fields_full = [];
if ($render_custom_fields) {
    $types = ["date", "datetime", "select", "select_multi", "number", "text", "textarea", "checkbox"];
    $custom_fields = getCustomFields($conn, null, 'equipamentos', $types, 1); /* Apenas campos customizados ativos e que podem ser pesquisados */
    $custom_fields_full = getCustomFields($conn, null, 'equipamentos', null, 1); /* Para montar a tabela de exibição, todos os campos ativos sao utilizados */
}

/* Montagem dos Critérios dos campos personalizados preenchidos */
$emptyPrefix = "no_";
$notEmptyPrefix = "no_empty_";
$minDatePrefix = "min_";
$maxDatePrefix = "max_";
$minNumberPrefix = "minNum_";
$maxNumberPrefix = "maxNum_";
$noRenderPrefix = "norender_";
$dontRender = [];

/** Armazenarei aqui os valores a serem checados por cada chamado */
$customTerms = [];
foreach ($custom_fields as $cfield) {
    $criterText = "";
    
    /* Ver os campos que não devem ser renderizados */
    if (isset($post[$noRenderPrefix . $cfield['field_name']]) && $post[$noRenderPrefix . $cfield['field_name']] == 1) {
        $dontRender[] = $cfield['id'];
    }
    
    if (isset($post[$notEmptyPrefix . $cfield['field_name']]) && $post[$notEmptyPrefix . $cfield['field_name']] == 1) {
        /* Qualquer valor não vazio */
        $criterText = $cfield['field_label'] . ": " . trans('SMART_NOT_EMPTY') . "<br />";
        $criteria[] = "<span class='{$badgeClassCustomFields}'>{$criterText}</span>";

        /* id - operador - valor de comparacao */
        $customTerms[$cfield['id']]['!='][] = '';

    } elseif (isset($post[$emptyPrefix . $cfield['field_name']]) && $post[$emptyPrefix . $cfield['field_name']] == 1) {
        /* Valor obrigatiamente vazio */
        $criterText = $cfield['field_label'] . ": " . trans('SMART_EMPTY') . "<br />";
        $criteria[] = "<span class='{$badgeClassCustomFields}'>{$criterText}</span>";

        /* id - operador - valor de comparacao */
        $customTerms[$cfield['id']]['=='][] = '';
        
    } elseif (isset($post[$cfield['field_name']]) && !empty($post[$cfield['field_name']])) {
        /* Valor informado */
        
        if ($cfield['field_type'] == 'select' || $cfield['field_type'] == 'select_multi') {
            
            $treatedPostField = array_map('noHtml', $post[$cfield['field_name']]);
            
            $fieldIN = [];
            foreach ($treatedPostField as $fieldValue) {
                $fieldIN[] = getCustomFieldValue($conn, $fieldValue);
            
                /* id - operador - valor de comparacao */
                $customTerms[$cfield['id']]['IN'][] = $fieldValue;
            }

        } else {
            /* Ver tratamento para cada tipo de campo - Datas não entram nesse laço */
            $fieldIN = noHtml($post[$cfield['field_name']]);

            /* id - operador - valor de comparacao */
            // $customTerms[$cfield['id']]['=='][] = $fieldIN;

            /* Operador de comparação direta '===' */
            $customTerms[$cfield['id']]['==='][] = $fieldIN;
        }

        $criterText = (is_array($fieldIN) ? implode(", ", $fieldIN) : $fieldIN);

        $criterText = $cfield['field_label'] . ": " . $criterText ."<br />";
        $criteria[] = "<span class='{$badgeClassCustomFields}'>{$criterText}</span>";

    } elseif (isset($post[$minDatePrefix . $cfield['field_name']]) && !empty($post[$minDatePrefix . $cfield['field_name']])) {
        /* Se tiver data mínima selecionada - Campos do tipo date ou datetime' */
        $criterText = noHtml($post[$minDatePrefix . $cfield['field_name']]);
        $criterText = $cfield['field_label'] . " (" . trans('MIN_DATE') . "): " . $criterText ."<br />";
        $criterText2 = "";


        /* id - operador - valor de comparacao */
        $customTerms[$cfield['id']]['<='][] = noHtml($post[$minDatePrefix . $cfield['field_name']]);
        
        
        /* Tem data final? */
        if (isset($post[$maxDatePrefix . $cfield['field_name']]) && !empty($post[$maxDatePrefix . $cfield['field_name']])) {
            $criterText2 = noHtml($post[$maxDatePrefix . $cfield['field_name']]);

            $criterText2 = $cfield['field_label'] . " (" . trans('MAX_DATE') . "): " . $criterText2 ."<br />";

            /* id - operador - valor de comparacao */
            $customTerms[$cfield['id']]['>='][] = noHtml($post[$maxDatePrefix . $cfield['field_name']]);
        }

        $criteria[] = "<span class='{$badgeClassCustomFields}'>{$criterText}</span>";
        $criteria[] = "<span class='{$badgeClassCustomFields}'>{$criterText2}</span>";
    } elseif (isset($post[$maxDatePrefix . $cfield['field_name']]) && !empty($post[$maxDatePrefix . $cfield['field_name']])) {
        /* Se tiver data máxima selecionada mas não tiver data mínima  */
        $criterText = noHtml($post[$maxDatePrefix . $cfield['field_name']]);
        $criterText = $cfield['field_label'] . " (" . trans('MAX_DATE') . "): " . $criterText ."<br />";
        $criterText2 = "";
        
        $criteria[] = "<span class='{$badgeClassCustomFields}'>{$criterText}</span>";

        /* id - operador - valor de comparacao */
        $customTerms[$cfield['id']]['>='][] = noHtml($post[$maxDatePrefix . $cfield['field_name']]);
    
    
    }  elseif (isset($post[$minNumberPrefix . $cfield['field_name']]) && !empty($post[$minNumberPrefix . $cfield['field_name']])) {
        /* Se tiver data mínima selecionada - Campos do tipo date ou datetime' */
        $criterText = noHtml($post[$minNumberPrefix . $cfield['field_name']]);
        $criterText = $cfield['field_label'] . " (" . trans('MIN_VALUE') . "): " . $criterText ."<br />";
        $criterText2 = "";


        /* id - operador - valor de comparacao */
        $customTerms[$cfield['id']]['<='][] = noHtml($post[$minNumberPrefix . $cfield['field_name']]);
        
        
        /* Tem limite final? */
        if (isset($post[$maxNumberPrefix . $cfield['field_name']]) && !empty($post[$maxNumberPrefix . $cfield['field_name']])) {
            $criterText2 = noHtml($post[$maxNumberPrefix . $cfield['field_name']]);

            $criterText2 = $cfield['field_label'] . " (" . trans('MAX_VALUE') . "): " . $criterText2 ."<br />";

            /* id - operador - valor de comparacao */
            $customTerms[$cfield['id']]['>='][] = noHtml($post[$maxNumberPrefix . $cfield['field_name']]);
        }

        $criteria[] = "<span class='{$badgeClassCustomFields}'>{$criterText}</span>";
        $criteria[] = "<span class='{$badgeClassCustomFields}'>{$criterText2}</span>";

    } elseif (isset($post[$maxNumberPrefix . $cfield['field_name']]) && !empty($post[$maxNumberPrefix . $cfield['field_name']])) {
        /* Se tiver data máxima selecionada mas não tiver data mínima  */
        $criterText = noHtml($post[$maxNumberPrefix . $cfield['field_name']]);
        $criterText = $cfield['field_label'] . " (" . trans('MAX_VALUE') . "): " . $criterText ."<br />";
        $criterText2 = "";
        
        $criteria[] = "<span class='{$badgeClassCustomFields}'>{$criterText}</span>";

        /* id - operador - valor de comparacao */
        $customTerms[$cfield['id']]['>='][] = noHtml($post[$maxNumberPrefix . $cfield['field_name']]);
    } 
}
/* Final da montagem dos critérios sobre os campos personalizados preenchidos */




if (empty($criteria)) {
    $criterText = trans('SMART_WITHOUT_SEARCH_CRITERIA') . "<br />";
    $criteria[] = "<span class='{$badgeClassEmptySearch}'>{$criterText}</span>";
}


$criterios = "";

?>
    
    <div id="table_info"></div>
    <div id="div_criterios" class="row p-4">
        <div class="col-10">
            <?php
            foreach ($criteria as $badge) {
                $criterios .= $badge . "&nbsp;";
            }
            ?> 
        </div>
        
    </div>
    <div class="display-buttons"></div>

    <div class="double-scroll">
        <table id="table_tickets_queue" class="stripe hover order-column row-border" border="0" cellspacing="0" width="100%">
            <thead>
                <tr class="header">
                    <?php
                        if ($_SESSION['s_nivel'] == 1) {
                            ?>
                                <th class="line"></th><!-- Para o checkbox de selecao -->
                            <?php
                        }
                    ?>
                
                    <th class='line etiqueta'><?= trans('ASSET_TAG'); ?></th>
                    <th class='line cliente'><?= trans('CLIENT'); ?></th>
                    <th class='line unidade'><?= trans('COL_UNIT'); ?></th>
                    <th class='line asset_category'><?= trans('ASSET_CATEGORY'); ?></th>
                    <th class='line type_of'><?= trans('COL_TYPE'); ?></th>
                    <th class='line manufacturer'><?= trans('COL_MANUFACTURER'); ?></th>
                    <th class='line model'><?= trans('COL_MODEL'); ?></th>
                    <th class='line allocated_to'><?= trans('ALLOCATED_TO'); ?></th>
                    <th class='line serial_number'><?= trans('SERIAL_NUMBER'); ?></th>
                    <th class='line part_number'><?= trans('COL_PARTNUMBER'); ?></th>
                    <th class='line department'><?= trans('DEPARTMENT'); ?></th>
                    <th class='line state'><?= trans('STATE'); ?></th>
                    <th class='line supplier'><?= trans('COL_VENDOR'); ?></th>
                    <th class='line cost_center'><?= trans('COST_CENTER'); ?></th>
                    <th class='line value'><?= trans('FIELD_PRICE'); ?></th>
                    <th class='line invoice_number'><?= trans('INVOICE_NUMBER'); ?></th>
                    <th class='line assistance'><?= trans('ASSISTENCE'); ?></th>
                    <th class='line waranty_type'><?= trans('FIELD_TYPE_WARRANTY'); ?></th>
                    <th class='line waranty_expire'><?= trans('WARRANTY_EXPIRE'); ?></th>
                    <th class='line purchase_date'><?= trans('PURCHASE_DATE'); ?></th>

                    <th class='line direct_attributes'><?= trans('DIRECT_ATTRIBUTES'); ?></th>
                    <th class='line aggregated_attributes'><?= trans('AGGREGATED_ATTRIBUTES'); ?></th>
                    <th class='line soft_aggregated_attributes'><?= trans('AGGREGATED_SOFTWARES'); ?></th>



                    <?php
                        /* Campos customizados */
                        foreach ($custom_fields_full as $cfield) {
                            if (!in_array($cfield['id'], $dontRender)) {
                            ?>
                                <th class="line custom_field <?= noHtml($cfield['field_name']); ?>"><?= noHtml($cfield['field_label']); ?></th>
                            <?php
                            }
                        }
                    ?>

                    <th class='line deprecated_attributes'><?= trans('DEPRECATED_ATTRIBUTES'); ?></th>

                </tr>
            </thead>
       
<?php

$result_ids = array();

foreach ($sqlResult->fetchAll() as $row){
    $nestedData = array(); 
    $showRecord = true;
    



    if ($showRecord) {
        /* Usuários dos ativos */
        if (isset($post['no_empty_asset_user']) && !empty($post['no_empty_asset_user'])) {
            $showRecord = getUserFromAssetId($conn, $row['comp_cod']);
        }

        if (isset($post['no_asset_user']) && !empty($post['no_asset_user'])) {
            $showRecord = !getUserFromAssetId($conn, $row['comp_cod']);
        }

        if (isset($post['asset_user']) && !empty($post['asset_user'])) {
            $showRecord = false;

            $treatedPostField = array_map('intval', $post['asset_user']);

            $possibleAssets = getAssetsFromArrayOfUsers($conn, $treatedPostField);

            if (in_array($row['comp_cod'], $possibleAssets)) {
                $showRecord = true;
            }
        } 
    }

    $userInfo = [];
    $allocated_to_user_id = getUserFromAssetId($conn, $row['comp_cod']);
    if (!empty($allocated_to_user_id)) {
        $userInfo = getUserById($conn, $allocated_to_user_id['user_id']);
    }

    
    $allocated_to = (!empty($userInfo) ? $userInfo['nome'] : '-');




    /* Retona array com as especificações físicas agregadas ao ativo */
    $aggregated_specs = getAssetSpecs($conn, $row['comp_cod']);
    
    /* Retona array com as especificações físicas agregadas ao ativo */
    $hard_aggregated_specs = getAssetSpecs($conn, $row['comp_cod'], null, false);

    /* Retona array com as especificações de software agregadas ao ativo */
    $soft_aggregated_specs = getAssetSpecs($conn, $row['comp_cod'], null, true);

    /* Atributos diretos do modelo do ativo */
    if ($showRecord) {
        if (!empty($post['measure_type'])) {
            $i = 0;
            foreach ($post['measure_type'] as $measure) {
                if (!empty($post['measure_value'][$i]) && !empty($post['operation'][$i]) && !empty($post['measure_unit'][$i])) {
                    
                    if (!in_array($post['operation'][$i], $possibleOperations)) {
                        $errorFieldMessage = trans('MSG_INVALID_OPERATION');
                        echo message('warning', '', $errorFieldMessage, '', '' , 1);
                        exit;
                    }
                    
                    
                    if (!modelHasAttribute($conn, $row['modelo_cod'], noHtml($post['measure_unit'][$i]), $post['operation'][$i], $post['measure_value'][$i])) {
                        $showRecord = false;
                        break;
                    }
                }
                $i++;
            }
        }
    }



    /* Atributos agregados ao ativo */
    if ($showRecord) {
        if (!empty($post['asset_type_aggregated'])) {

            $matchesSpecs = [];
            $matchesNotEmpty = [];
            $matchesEmpty = [];

            /* Inicializo false, se atender a algum critério volta a ser true */
            $showRecord = false;
            
            $countCriteria = 0;
            $i = 0;
            foreach ($post['asset_type_aggregated'] as $type_aggregated) {
                
                if (!empty($post['asset_type_aggregated'][$i]) && !empty($post['measure_type_aggregated'][$i]) && !empty($post['measure_value_aggregated'][$i]) && !empty($post['measure_unit_aggregated'][$i])) {
                    
                    $countCriteria++;

                    foreach ($aggregated_specs as $asset_spec) {
                        if ($post['asset_type_aggregated'][$i] == $asset_spec['marc_tipo'] && modelHasAttribute($conn, $asset_spec['marc_cod'], $post['measure_unit_aggregated'][$i], $post['operation_aggregated'][$i], $post['measure_value_aggregated'][$i])) {
                            
                            // $matchesSpecs[$asset_spec['marc_tipo'].'-'.$post['measure_type_aggregated'][$i].'-'.$post['measure_unit_aggregated'][$i].'-'.$post['measure_value_aggregated'][$i]] = $post['measure_unit_aggregated'][$i];
                            $matchesSpecs[] = noHtml($post['measure_unit_aggregated'][$i]);
                            break;
                        }
                    }
                    
                } elseif (isset($post['no_empty_']) && count($post['no_empty_']) && array_key_exists($post['asset_type_aggregated'][$i], $post['no_empty_'])) {
                    $countCriteria++;
                    /* Pesquisa por 'qualquer' */
                    foreach ($aggregated_specs as $asset_spec) {
                        if ($post['asset_type_aggregated'][$i] == $asset_spec['marc_tipo']) {
                            
                            $matchesNotEmpty[] = noHtml($asset_spec['marc_tipo']);
                            break;
                        }
                    }

                } elseif (isset($post['no_']) && count($post['no_']) && array_key_exists($post['asset_type_aggregated'][$i], $post['no_'])) {

                    /* Pesquisa por 'nenhum' */
                    $countCriteria++;

                    $showRecord = true;
                    
                    foreach ($aggregated_specs as $asset_spec) {
                            foreach ($post['no_'] as $none => $value) {
                                
                                if ($none == $asset_spec['marc_tipo'] && $none == $post['asset_type_aggregated'][$i]) {
                                    $showRecord = false;
                                    break;
                                }
                            }

                            if (!$showRecord) {
                                break;
                            }
                    }
                    if ($showRecord) {
                        $matchesEmpty[] = noHtml($post['asset_type_aggregated'][$i]);
                    }
                }
                $i++;
            }

            if ((count($matchesSpecs) + count($matchesNotEmpty) + count($matchesEmpty) == $countCriteria) ) {
                $showRecord = true;
            } else {
                $showRecord = false;
            }
            // var_dump([
            //     'Etiqueta do Ativo' => $row['etiqueta'],
            //     'countCriteria' => $countCriteria,
            //     'matchesSpecs' => $matchesSpecs,
            //     'matchesNotEmpty' => $matchesNotEmpty,
            //     'matchesEmpty' => $matchesEmpty
            // ]);
        }
    }

    









    /** 
     * Processamento para consulta sobre os campos personalizados
    */
    if ($showRecord && count($customTerms)) {
        foreach ($customTerms as $id => $op) {

            $isNumber = false;
            $isDate = false;
            $assetFieldValues = getAssetCustomFields($conn, $row['comp_cod'], $id);
            if ($assetFieldValues['field_type'] == 'date') {
                /* campo de data */
                $isDate = true;
            } elseif ($assetFieldValues['field_type'] == 'number') {
                /* campo numérico */
                $isNumber = true;
            }
            $ticketFieldValue = $assetFieldValues['field_value_idx'];

            
            foreach ($op as $operation => $values) {

                if ($showRecord) {

                    $foundOne = false;
                    foreach ($values as $value) {

                        if ($operation == "!=" && $showRecord) {
                            /* não vazio */
                            $showRecord = (!empty($ticketFieldValue));

                        } elseif ($operation == "==" && $showRecord) {
                            /* vazio */
                            $showRecord = (empty($ticketFieldValue));

                        } elseif ($operation == "===" && $showRecord) {
                            /* Campos de comparação direta do valor - Tipo texto*/
                            $showRecord = ($ticketFieldValue == $value);

                        } elseif ($operation == "IN") {
                            /* valor do post */

                            $expMultiValues = (!empty($ticketFieldValue) ? explode(',', (string)$ticketFieldValue) : []);
                            foreach ($expMultiValues as $SepValue) {
                                if ($SepValue == $value) {
                                    $foundOne = true;
                                }
                            }

                            $showRecord = $foundOne;
                            
                        } elseif ($operation == "<=" && $showRecord) {
                            /* A data pesquisada tem que ser menor ou igual à data gravada */

                            if ($isNumber) {
                                if (!empty($ticketFieldValue)) {
                                    $baseValue = "";

                                    if (filter_var($value, FILTER_VALIDATE_INT)) {
                                        $baseValue = $value;
                                    } else {
                                        $showRecord = false;
                                    }

                                    if (!($baseValue <= $ticketFieldValue)) {
                                        $showRecord = false;
                                    }
                                } else {
                                    $showRecord = false;
                                }
                            } elseif ($isDate) {
                                if (!empty($ticketFieldValue)) {
                                    $baseDate = "";
                                    if (isValidDate($value, "d/m/Y")) {
                                        $baseDate = dateDB($value);
                                    } else {
                                        $showRecord = false;
                                    }

                                    if (!(strtotime($baseDate) <= strtotime($ticketFieldValue))) {
                                        $showRecord = false;
                                    }
                                } else {
                                    $showRecord = false;
                                }
                            } else {
                                /* datetime */
                                if (!empty($ticketFieldValue)) {
                                    $baseDate = "";
                                    if (isValidDate($value, "d/m/Y H:i")) {
                                        $baseDate = dateDB($value);
                                    } else {
                                        $showRecord = false;
                                    }

                                    if (!(strtotime($baseDate) <= strtotime($ticketFieldValue))) {
                                        $showRecord = false;
                                    }
                                } else {
                                    $showRecord = false;
                                }
                            }
                            
                            
                            
                        } elseif ($operation == ">=" && $showRecord) {
                            
                            if ($isNumber) {
                                if (!empty($ticketFieldValue)) {
                                    $baseValue = "";

                                    if (filter_var($value, FILTER_VALIDATE_INT)) {
                                        $baseValue = $value;
                                    } else {
                                        $showRecord = false;
                                    }

                                    if (!($baseValue >= $ticketFieldValue)) {
                                        $showRecord = false;
                                    }
                                } else {
                                    $showRecord = false;
                                }
                            }
                            
                            
                            /* A data pesquisada tem que ser maior ou igual à data gravada */
                            elseif ($isDate) {
                                if (!empty($ticketFieldValue)) {
                                    $baseDate = "";
                                    if (isValidDate($value, "d/m/Y")) {
                                        $baseDate = dateDB($value . " 23:59:59");
                                    } else {
                                        $showRecord = false;
                                    }

                                    if (!(strtotime($baseDate) >= strtotime($ticketFieldValue))) {
                                        $showRecord = false;
                                    }
                                } else {
                                    $showRecord = false;
                                }
                            } else {
                                /* Datetime */
                                if (!empty($ticketFieldValue)) {
                                    $baseDate = "";
                                    if (isValidDate($value, "d/m/Y H:i")) {
                                        $baseDate = dateDB($value);
                                    } else {
                                        $showRecord = false;
                                    }

                                    if (!(strtotime($baseDate) >= strtotime($ticketFieldValue))) {
                                        $showRecord = false;
                                    }
                                } else {
                                    $showRecord = false;
                                }
                            }
                            
                        }
                    }
                }
            }
        }
    }
    /** Final do processamento sobre consulta por campos personalizados */





    if ($showRecord) {

        $cost_center = "";
        if (!empty($row['ccusto'])) {
            $ccusto_array = getCostCenters($conn, $row['ccusto']);
            $cost_center = (!empty($ccusto_array) ? $ccusto_array['ccusto_name'] . " - " . $ccusto_array['ccusto_cod'] : "");
        }

        
        /* Atributos diretos */
        $modelDetails = getModelSpecs($conn, $row['modelo_cod']);
        $directAttributes = '';
        foreach ($modelDetails as $detail) {
            $directAttributes .= '<li class="list-attributes">' . $detail['mt_name'] . ': ' . $detail['spec_value'] . '' . $detail['unit_abbrev'] . '</li>';
        }

        /* Atributos agregados */
        $aggregatedAttributes = '';
        if (!empty($hard_aggregated_specs)) {
            foreach ($hard_aggregated_specs as $spec) {
                $aggregatedAttributes .= '<li class="list-attributes">' . $spec['tipo_nome'] . ': ' . $spec['marc_nome'] . '</li>';
            }
        }

        /* Atributos de software agregados */
        $softAggregatedAttributes = '';
        if (!empty($soft_aggregated_specs)) {
            foreach ($soft_aggregated_specs as $spec) {
                $softAggregatedAttributes .= '<li class="list-attributes">' . $spec['tipo_nome'] . ': ' . $spec['marc_nome'] . '</li>';
            }
        }


        $mbArray = getPeripheralInfo($conn, $row['tipo_mb']);
        $procArray = getPeripheralInfo($conn, $row['tipo_proc']);
        $memoArray = getPeripheralInfo($conn, $row['tipo_memo']);
        $hddArray = getPeripheralInfo($conn, $row['tipo_hd']);
        $networkArray = getPeripheralInfo($conn, $row['tipo_rede']);
        $modemArray = getPeripheralInfo($conn, $row['tipo_modem']);
        $videoArray = getPeripheralInfo($conn, $row['tipo_video']);
        $soundArray = getPeripheralInfo($conn, $row['tipo_som']);
        $cdromArray = getPeripheralInfo($conn, $row['tipo_cdrom']);
        $dvdromArray = getPeripheralInfo($conn, $row['tipo_dvd']);
        $recorderArray = getPeripheralInfo($conn, $row['tipo_grav']);
        
        $motherboard = $mbArray['mdit_fabricante']. " " . $mbArray['mdit_desc'] . " " . $mbArray['mdit_desc_capacidade'] . " " . $mbArray['mdit_sufixo'];
        $processor = $procArray['mdit_fabricante']. " " . $procArray['mdit_desc'] . " " . $procArray['mdit_desc_capacidade'] . " " . $procArray['mdit_sufixo'];
        $memory = $memoArray['mdit_fabricante']. " " . $memoArray['mdit_desc'] . " " . $memoArray['mdit_desc_capacidade'] . " " . $memoArray['mdit_sufixo'];
        $hdd = $hddArray['mdit_fabricante']. " " . $hddArray['mdit_desc'] . " " . $hddArray['mdit_desc_capacidade'] . " " . $hddArray['mdit_sufixo'];
        $network = $networkArray['mdit_fabricante']. " " . $networkArray['mdit_desc'] . " " . $networkArray['mdit_desc_capacidade'] . " " . $networkArray['mdit_sufixo'];
        $modem = $modemArray['mdit_fabricante']. " " . $modemArray['mdit_desc'] . " " . $modemArray['mdit_desc_capacidade'] . " " . $modemArray['mdit_sufixo'];
        $video = $videoArray['mdit_fabricante']. " " . $videoArray['mdit_desc'] . " " . $videoArray['mdit_desc_capacidade'] . " " . $videoArray['mdit_sufixo'];
        $sound = $soundArray['mdit_fabricante']. " " . $soundArray['mdit_desc'] . " " . $soundArray['mdit_desc_capacidade'] . " " . $soundArray['mdit_sufixo'];
        $cdrom = $cdromArray['mdit_fabricante']. " " . $cdromArray['mdit_desc'] . " " . $cdromArray['mdit_desc_capacidade'] . " " . $cdromArray['mdit_sufixo'];
        $recorder = $recorderArray['mdit_fabricante']. " " . $recorderArray['mdit_desc'] . " " . $recorderArray['mdit_desc_capacidade'] . " " . $recorderArray['mdit_sufixo'];
        $dvdrom = $dvdromArray['mdit_fabricante']. " " . $dvdromArray['mdit_desc'] . " " . $dvdromArray['mdit_desc_capacidade'] . " " . $dvdromArray['mdit_sufixo'];


        $deprecatedAttributes = '';

        if (!empty(trim($motherboard))) {
            $deprecatedAttributes .= '<li class="list-attributes">' . trans('MOTHERBOARD') . ' ' . $mbArray['mdit_fabricante'] . ' ' . $mbArray['mdit_desc'] . ' ' . $mbArray['mdit_desc_capacidade'] . ' ' . $mbArray['mdit_sufixo'] . '</li>';
        }
        if (!empty(trim($processor))) {
            $deprecatedAttributes .= '<li class="list-attributes">' . trans('PROCESSOR') . ' ' . $procArray['mdit_fabricante'] . ' ' . $procArray['mdit_desc'] . ' ' . $procArray['mdit_desc_capacidade'] . ' ' . $procArray['mdit_sufixo'] . '</li>';
        }
        if (!empty(trim($memory))) {
            $deprecatedAttributes .= '<li class="list-attributes">' . trans('CARD_MEMORY') . ' ' . $memoArray['mdit_fabricante'] . ' ' . $memoArray['mdit_desc'] . ' ' . $memoArray['mdit_desc_capacidade'] . ' ' . $memoArray['mdit_sufixo'] . '</li>';
        }
        if (!empty(trim($hdd))) {
            $deprecatedAttributes .= '<li class="list-attributes">' . trans('MNL_HD') . ' ' . $hddArray['mdit_fabricante'] . ' ' . $hddArray['mdit_desc'] . ' ' . $hddArray['mdit_desc_capacidade'] . ' ' . $hddArray['mdit_sufixo'] . '</li>';
        }
        if (!empty(trim($network))) {
            $deprecatedAttributes .= '<li class="list-attributes">' . trans('CARD_NETWORK') . ' ' . $networkArray['mdit_fabricante'] . ' ' . $networkArray['mdit_desc'] . ' ' . $networkArray['mdit_desc_capacidade'] . ' ' . $networkArray['mdit_sufixo'] . '</li>';
        }
        if (!empty(trim($modem))) {
            $deprecatedAttributes .= '<li class="list-attributes">' . trans('CARD_MODEN') . ' ' . $modemArray['mdit_fabricante'] . ' ' . $modemArray['mdit_desc'] . ' ' . $modemArray['mdit_desc_capacidade'] . ' ' . $modemArray['mdit_sufixo'] . '</li>';
        }
        if (!empty(trim($video))) {
            $deprecatedAttributes .= '<li class="list-attributes">' . trans('CARD_VIDEO') . ' ' . $videoArray['mdit_fabricante'] . ' ' . $videoArray['mdit_desc'] . ' ' . $videoArray['mdit_desc_capacidade'] . ' ' . $videoArray['mdit_sufixo'] . '</li>';
        }
        if (!empty(trim($sound))) {
            $deprecatedAttributes .= '<li class="list-attributes">' . trans('CARD_SOUND') . ' ' . $soundArray['mdit_fabricante'] . ' ' . $soundArray['mdit_desc'] . ' ' . $soundArray['mdit_desc_capacidade'] . ' ' . $soundArray['mdit_sufixo'] . '</li>';
        }
        if (!empty(trim($cdrom))) {
            $deprecatedAttributes .= '<li class="list-attributes">' . trans('FIELD_CDROM') . ' ' . $cdromArray['mdit_fabricante'] . ' ' . $cdromArray['mdit_desc'] . ' ' . $cdromArray['mdit_desc_capacidade'] . ' ' . $cdromArray['mdit_sufixo'] . '</li>';
        }
        if (!empty(trim($recorder))) {
            $deprecatedAttributes .= '<li class="list-attributes">' . trans('MNL_GRAV') . ' ' . $recorderArray['mdit_fabricante'] . ' ' . $recorderArray['mdit_desc'] . ' ' . $recorderArray['mdit_desc_capacidade'] . ' ' . $recorderArray['mdit_sufixo'] . '</li>';
        }
        if (!empty(trim($dvdrom))) {
            $deprecatedAttributes .= '<li class="list-attributes">' . trans('DVD') . ' ' . $dvdromArray['mdit_fabricante'] . ' ' . $dvdromArray['mdit_desc'] . ' ' . $dvdromArray['mdit_desc_capacidade'] . ' ' . $dvdromArray['mdit_sufixo'] . '</li>';
        }


        $category = (isset($row['categoria_cod']) && !empty($row['categoria_cod']) ? getAssetsCategories($conn, (int)$row['categoria_cod'])['cat_name'] : '');

        /* Se for uma situação operacional marcada para destaque */
        if ($row['situac_destaque'] == '1') {
            $classHighlight = 'destaque';
        } else {
            $classHighlight = '';
        }



        $result_ids[] = $row['comp_cod'];

        ?>
        <tr>
            <?php
                if ($_SESSION['s_nivel'] == 1) {
                    ?>
                        <td class="line row-id"><?= $row['comp_cod']; ?></td><!-- Checkbox de selecao -->
                    <?php
                }
            ?>
            <td class="line <?= $classHighlight; ?>" data-sort="<?= (int)$row['etiqueta']; ?>"><span class="pointer" onClick="openAssetInfo('<?= $row['comp_cod']; ?>')"><?= "<b>" . $row['etiqueta'] . "</b>"; ?></span></td>
            <td class="line <?= $classHighlight; ?>"><?= $row['nickname'] ; ?></td>
            <td class="line <?= $classHighlight; ?>"><?= $row['instituicao'] ; ?></td>
            <td class="line <?= $classHighlight; ?>"><?= $category; ?></td>
            <td class="line <?= $classHighlight; ?>"><?= $row['equipamento'] ; ?></td>
            <td class="line <?= $classHighlight; ?>"><?= $row['fab_nome'] ; ?></td>
            <td class="line <?= $classHighlight; ?>"><?= $row['modelo'] ; ?></td>
            <td class="line <?= $classHighlight; ?>"><?= $allocated_to; ?></td>
            <td class="line <?= $classHighlight; ?>"><?= $row['serial'] ; ?></td>
            <td class="line <?= $classHighlight; ?>"><?= $row['part_number'] ; ?></td>
            <td class="line <?= $classHighlight; ?>"><?= $row['local'] ; ?></td>
            <td class="line <?= $classHighlight; ?>"><?= $row['situac_nome'] ; ?></td>
            <td class="line <?= $classHighlight; ?>"><?= $row['fornecedor_nome'] ; ?></td>
            <td class="line <?= $classHighlight; ?>"><?= $cost_center ; ?></td>
            <td class="line <?= $classHighlight; ?>"><?= priceScreen($row['valor']) ; ?></td>
            <td class="line <?= $classHighlight; ?>"><?= $row['nota'] ; ?></td>
            <td class="line <?= $classHighlight; ?>"><?= $row['assistencia'] ; ?></td>
            <td class="line <?= $classHighlight; ?>"><?= $row['tipo_garantia'] ; ?></td>
            <td class="line <?= $classHighlight; ?>" data-sort="<?= $row['vencimento']; ?>"><?= dateScreen($row['vencimento'], 1) ; ?></td>
            <td class="line <?= $classHighlight; ?>" data-sort="<?= $row['data_compra']; ?>"><?= dateScreen($row['data_compra'], 1) ; ?></td>
            
            <td class="line <?= $classHighlight; ?>"><?= $directAttributes ; ?></td>
            <td class="line <?= $classHighlight; ?>"><?= $aggregatedAttributes ; ?></td>
            <td class="line <?= $classHighlight; ?>"><?= $softAggregatedAttributes ; ?></td>

            <?php
                /* Valores do Campos customizados */
                foreach ($custom_fields_full as $cfield) {
                    
                    if (!in_array($cfield['id'], $dontRender)) {
                    $cfield_values = getAssetCustomFields($conn, $row['comp_cod'], $cfield['id']);

                    $showField = $cfield_values['field_value'];

                    if ($cfield['field_type'] == 'date') {
                        $showField = dateScreen($cfield_values['field_value'], 1);
                    } elseif ($cfield['field_type'] == 'datetime') {
                        $showField = dateScreen($cfield_values['field_value'], 0, "d/m/Y H:i");
                    }
                    ?>
                        <td class="line custom_field">
                            <?= $showField; ?>
                        </td>
                    <?php
                    }
                }
            ?>


            <!-- Itens legados - descontinuados -->
            <td class="line <?= $classHighlight; ?>"><?= $deprecatedAttributes ; ?></td>

        </tr>
        <?php
    } else {
        $totalFiltered--;
    }
}

$contextText = "";
if ($hasLimitationByAllowedClients && $hasLimitationByAllowedUnits) {
    $contextText = " <br />(". trans('RESULT_LIMITED_BY_PERMISSIONS').")";
}
?>
        </table>
        <?php
            if (isset($_SESSION['flash']) && !empty($_SESSION['flash'])) {
                echo $_SESSION['flash'];
                $_SESSION['flash'] = '';
            }

            $textResultIds = implode(',', $result_ids);
        ?>
        <div class="d-none" id="table_info_hidden">
            <div class="row"> <!-- d-none -->
                <div class="col-12"><?= trans('WERE_FOUND'); ?> <span class="bold"><?= $totalFiltered; ?></span> <?= trans('POSSIBLE_RECORDS_ACORDING_TO_FOLLOW'); ?> <span class="bold"><?= trans('SMART_SEARCH_CRITERIA'); ?>:</span><span class="small"><?= $contextText; ?></span></div>
            </div>
            <div class="row p-2 mt-2" id="divCriterios">
                <div class="col-10">
                    <?= $criterios; ?>
                </div>
            </div>
            <!-- Todos os ids resultantes - podem ser utilizados para novas ações sobre o resultado do filtro -->
            <input type="hidden" name="result_ids" id="result_ids" value="<?= $textResultIds; ?>">
        </div>
        

    </div>
