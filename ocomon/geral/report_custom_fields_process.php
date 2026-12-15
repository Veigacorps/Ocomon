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
$isAdmin = $_SESSION['s_nivel'] == 1;
$exception = "";
$criteria = [];
$criteriaText = "";
$arrayCaption = [];
$caption = "";
$data = [];
$data['success'] = true;
$data['message'] = "";
$data['total'] = 0;
$data['generate_chart'] = 0;
$uareas = explode(',', (string)$_SESSION['s_uareas']);
$hora_inicio = ' 00:00:00';
$hora_fim = ' 23:59:59';

$data['client'] = treatArrayKeyValue($_POST, 'client', 'int');
$data['area'] = treatArrayKeyValue($_POST, 'area', 'int');
$data['units'] = (isset($_POST['units']) && !empty($_POST['units']) ? array_map('intval', $_POST['units']) : []);
$data['custom_field'] = treatArrayKeyValue($_POST, 'custom_field', 'int');
$data['startDate'] = treatArrayKeyValue($_POST, 'd_ini');
$data['endDate'] = treatArrayKeyValue($_POST, 'd_fim');
$data['action'] = treatArrayKeyValue($_POST, 'action');
$data['context'] = treatArrayKeyValue($_POST, 'state', 'int') ?? 1;



/** 
* Bloco de filtro de clientes
*/
$clientParams = [];
$clientFilter = "";
$clientName = "";
$arrayCaption['client'] = trans('FILTERED_CLIENT') . ": " . trans('NONE_FILTER');
if ($data['client']) {
    $clientParams[] = $data['client'];
    $clientFilter = " AND o.client = ? ";
    $clientName = getClients($conn, $data['client'])['nickname'];
    $arrayCaption['client'] = trans('FILTERED_CLIENT') . ":<b>{$clientName}</b>";
}
/** Final do bloco de filtro de clientes */


/**
 * Bloco de filtro de unidades
 */
$unitsParams = [];
$unitsFilter = "";
$arrayUnitsNames = [];
$unitsNames = "";
$unitsPlaceholders = "";
$arrayCaption['units'] = trans('FILTERED_UNIT') . ": " . trans('NONE_FILTER');
if (!empty($data['units'])) {
    $data['units'] = array_unique($data['units']);
    $data['units'] = array_filter($data['units']);
    $unitsParams = $data['units'];
    $unitsPlaceholders = createPlaceholders($unitsParams);
    $unitsFilter = " AND o.instituicao IN ({$unitsPlaceholders}) ";

    foreach ($data['units'] as $unit) {
        $tmp = getUnits($conn, null, $unit);
        if (!empty($tmp) && array_key_exists('inst_nome', $tmp)) {
            $arrayUnitsNames[] = $tmp['inst_nome'];
        }
    }
    $unitsNames = implode(', ', $arrayUnitsNames);
    $arrayCaption['units'] = trans('FILTERED_UNIT') . ":<b>{$unitsNames}</b>";
}
/** Final do bloco de filtro de unidades */


/**
* Áreas de atendimento
*/
$filter_areas = "";
$areas_names = "";
$u_areas = "";
$arrayCaption['areas'] = trans('FILTERED_AREA') . ":<b>" . trans('NONE_FILTER') . "</b>";

$userAreas = explode(',', $_SESSION['s_uareas']);
$areasParamsToSelect = [];
$areasFilterToSelect = buildAreaFilter($data['area'], $userAreas, $isAdmin, "s");
$areasParams = [];
$areaFilter = buildAreaFilter($data['area'], $userAreas, $isAdmin, "o", "sistema");
if (!$areaFilter['authorized']) {
    echo message('danger', 'Ooops!', trans('SOME_ERROR_DONT_PROCEED'), '');
    return false;
}

if (!$isAdmin) {
    $array_areas_names = getUserAreasNames($conn, $_SESSION['s_uareas']);
    $areas_names = implode(', ', $array_areas_names);
}

$areaName = "";
if ($data['area']) {
    $areaName = getAreaInfo($conn, $data['area'])['area_name'];
    $arrayCaption['areas'] = trans('FILTERED_AREA') . ":<b>{$areaName}</b>";
} else {
    $arrayCaption['areas'] = (!$isAdmin ? trans('FILTERED_AREA') . ": <b>[" . $areas_names . "]</b>" : $arrayCaption['areas']);
}
/* Atribui os resultados validados para a injeção na query final via PDO */
$filter_areas = $areaFilter['sql'];
$areasParams  = $areaFilter['params'];

$filter_areas_to_select = $areasFilterToSelect['sql'];
$areasParamsToSelect  = $areasFilterToSelect['params'];
/** Final do bloco referente às áreas de atendimento */



/* Campo customizado */
$sqlCustomField = "";
$customFieldParams = [];
$arrayCaption['custom_field'] = trans('FIELD_TO_GROUP') . ": " . trans('NONE_FILTER');
if (!empty($data['custom_field'])) {

    $data['generate_chart'] = 1;

    // $terms .= " AND c.id = {$data['custom_field']} ";
    $sqlCustomField = " AND c.id = ? ";
    $customFieldParams[] = $data['custom_field'];

    $custom_field_info = getCustomFields($conn, $data['custom_field']);

    $arrayCaption['custom_field'] = trans('FIELD_TO_GROUP') . ':&nbsp;<b>' . $custom_field_info['field_label'] . '</b>';
}


/**
 * Bloco referente aos contextos sobre as datas
 */
$labelsByContexts = [
    1 => trans('STATE_OPEN_CLOSE_IN_SEARCH_RANGE'),
    2 => trans('STATE_OPEN_IN_SEARCH_RANGE'),
    3 => trans('STATE_OPEN_IN_SEARCH_RANGE_CLOSE_ANY_TIME'),
    4 => trans('STATE_OPEN_ANY_TIME_CLOSE_IN_SEARCH_RANGE'),
    5 => trans('STATE_JUST_OPEN_IN_SEARCH_RANGE')
];

$sqlDateContext = [
    1 => " AND o.oco_real_open_date >= ? AND o.oco_real_open_date <= ? 
            AND o.data_fechamento IS NOT NULL 
            AND o.data_fechamento >= ? AND o.data_fechamento <= ? ",
    2 => " AND o.oco_real_open_date >= ? AND o.oco_real_open_date <= ? 
            AND (o.data_fechamento >= ? OR o.data_fechamento IS NULL) ",
    3 => " AND o.oco_real_open_date >= ? AND o.oco_real_open_date <= ? 
            AND o.data_fechamento IS NOT NULL ",
    4 => " AND o.data_fechamento >= ? AND o.data_fechamento <= ? ",
    5 => " AND o.oco_real_open_date >= ? AND o.oco_real_open_date <= ? "
];



if (empty($data['startDate']) || empty($data['endDate'])) {
    $data = [];
    $data['success'] = false;
    $data['field_id'] = "d_ini";
    $data['message'] = trans('MSG_CHECK_PERIOD');
    $data['message'] = message('warning', 'Ooops!', $data['message'], '', '');
    echo json_encode($data);
    return false;
}

if (!isValidDate($data['startDate'], 'd/m/Y') || !isValidDate($data['endDate'], 'd/m/Y')) {

    $data = [];
    $data['success'] = false; 
    $data['field_id'] = "d_ini";
    $data['message'] = trans('BAD_FIELD_FORMAT');

    $data['message'] = message('warning', 'Ooops!', $data['message'], '', '');
    echo json_encode($data);
    return false;
}

$d_ini = $data['startDate'] . $hora_inicio;
$d_ini = dateDB($d_ini);

$d_fim = $data['endDate'] . $hora_fim;
$d_fim = dateDB($d_fim);

if ($d_ini > $d_fim) {
    $data = [];
    $data['success'] = false; 
    $data['field_id'] = "d_ini";
    $data['message'] = trans('MSG_COMPARE_DATE');

    $data['message'] = message('warning', 'Ooops!', $data['message'], '', '');
    echo json_encode($data);
    return false;
}

$dateParams[] = $d_ini;
$dateParams[] = $d_fim;

$dateContextParams = [
    1 => [$d_ini, $d_fim, $d_ini, $d_fim],
    2 => [$d_ini, $d_fim, $d_fim],
    3 => [$d_ini, $d_fim],
    4 => [$d_ini, $d_fim],
    5 => [$d_ini, $d_fim]
];

$_SESSION['s_rep_filters']['d_ini'] = $_POST['d_ini'];
$_SESSION['s_rep_filters']['d_fim'] = $_POST['d_fim'];
$_SESSION['s_rep_filters']['client'] = $data['client'] ?? "";
$_SESSION['s_rep_filters']['area'] = $data['area'] ?? "";
$_SESSION['s_rep_filters']['state'] = $data['context'];


// $termsTotal = "";
$chart_title_sufix = '_chart_title';
$chart_1_prefix = 'chart_01';
$chart_2_prefix = 'chart_02';
$chart_3_prefix = 'chart_03';
$chart_4_prefix = 'chart_04';
$chart_5_prefix = 'chart_05';

/* Período */
$arrayCaption['range'] = trans('RANGE_FROM_TO') . ':&nbsp;<b>' . $data['startDate'] . ' - ' . $data['endDate'] . '</b>';

/* Contexto */
$arrayCaption['context'] = trans('CONTEXT') . ':&nbsp;<b>' . $labelsByContexts[$data['context']] . '</b>';


/* Montagem do texto dos critérios */
$caption = implode(' | ', $arrayCaption);
// if ($limited_areas) {
//     $caption .= " <br />(". trans('RESULT_LIMITED_BY_PERMISSIONS').")";
// }
$data['criteria'] = $caption;
/* Final da montagem dos critérios */


/* Retorna o total de registro com base nos campos de filtro */
$sqlTotalRecords = "SELECT 
count(*) as total
FROM 
    sistemas ar,
    sistemas uar,
    usuarios ua,
    `status` st,
    ocorrencias o 
        LEFT JOIN clients cl ON cl.id = o.client
        LEFT JOIN instituicao un ON un.inst_cod = o.instituicao 
WHERE 
    o.sistema = ar.sis_id AND 
    o.aberto_por = ua.user_id AND
    uar.sis_id = ua.AREA AND
    o.status = st.stat_id AND 
    st.stat_ignored <> 1
    {$clientFilter}
    {$unitsFilter}
    {$filter_areas}
    {$sqlDateContext[$data['context']]}
";

    $blockParams = array_merge($clientParams, $unitsParams, $areasParams, $dateContextParams[$data['context']]);

try {
    $res = $conn->prepare($sqlTotalRecords);
    $res->execute($blockParams);
    $data['totalRecords'] = $res->fetchAll();

    $data['totalRecords'] = (!empty($data['totalRecords']) ? $data['totalRecords'][0]['total'] : 0);

} catch (\Exception $e) {
    logDatabaseError($e, __METHOD__);
    $data = [];
    $data['success'] = false;
    $data['message'] = trans('SOME_ERROR_DONT_PROCEED');
    echo message('danger', 'Ooops!', $data['message'], '');
    echo json_encode($data);
    return;
}


if ($data['totalRecords'] == 0) {
    $data['success'] = false;
    $data['message'] = message('warning', 'Ooops!', trans('NO_RECORDS_FOUND'),'');
    echo json_encode($data);
    return false;
}


$blockParams = array_merge($clientParams, $unitsParams, $areasParams, $customFieldParams, $dateContextParams[$data['context']]);
/* Traz os valores dos campos customizados que são obtidos diretamente no campo cfield_value */
$sqlTablePart1 = "SELECT 
count(*) as total,
c.field_label, 
COALESCE (t.cfield_value, 'N/A') AS 
    'field_value'
FROM 
    custom_fields c, 
    tickets_x_cfields t,
    sistemas ar,
    sistemas uar,
    usuarios ua,
    `status` st,
    ocorrencias o 
        LEFT JOIN clients cl ON cl.id = o.client
        LEFT JOIN instituicao un ON un.inst_cod = o.instituicao 
WHERE 
    o.sistema = ar.sis_id AND 
    o.aberto_por = ua.user_id AND
    uar.sis_id = ua.AREA AND
    o.status = st.stat_id AND 
    st.stat_ignored <> 1 AND 
    o.numero = t.ticket AND
    t.cfield_id = c.id AND
    (t.cfield_is_key = 0 OR t.cfield_is_key IS NULL) 
    {$clientFilter}
    {$unitsFilter}
    {$filter_areas}
    {$sqlCustomField}
    {$sqlDateContext[$data['context']]}
GROUP BY 
    c.field_label, t.cfield_value
ORDER BY 
    total DESC, field_label";


try {
    $res = $conn->prepare($sqlTablePart1);
    $res->execute($blockParams);
    $data['tablePart1'] = $res->fetchAll();
} catch (\Exception $e) {
    logDatabaseError($e, __METHOD__);
    $data = [];
    $data['success'] = false;
    $data['message'] = trans('SOME_ERROR_DONT_PROCEED');
    echo message('danger', 'Ooops!', $data['message'], '');
    echo json_encode($data);
    return;
}

/* Traz os valores dos campos customizados que são obtidos diretamente no 
campo cfield_value - exceto campos de seleção múltipla
 */
$sqlTablePart2 = "SELECT 
    count(*) as total,
    c.field_label, 
    cfov.option_value as field_value
FROM 
    custom_fields c, 
    tickets_x_cfields t,
    custom_fields_option_values cfov,
    sistemas ar,
    sistemas uar,
    usuarios ua,
    `status` st,
    ocorrencias o 
        LEFT JOIN clients cl ON cl.id = o.client
        LEFT JOIN instituicao un ON un.inst_cod = o.instituicao 
WHERE 
    o.sistema = ar.sis_id AND 
    o.aberto_por = ua.user_id AND
    uar.sis_id = ua.AREA AND
    o.status = st.stat_id AND 
    st.stat_ignored <> 1 AND 
    o.numero = t.ticket AND
    c.field_type <> 'select_multi' AND
    t.cfield_is_key = 1 AND 
    t.cfield_value IS NOT NULL AND
    t.cfield_id = c.id AND
    t.cfield_value = cfov.id 
    {$clientFilter}
    {$unitsFilter}
    {$filter_areas}
    {$sqlCustomField}
    {$sqlDateContext[$data['context']]}
GROUP BY c.field_label, cfov.option_value
ORDER BY total DESC, field_label";

try {
    $res = $conn->prepare($sqlTablePart2);
    $res->execute($blockParams);
    $data['tablePart2'] = $res->fetchAll();
} catch (\Exception $e) {
    logDatabaseError($e, __METHOD__);
    $data = [];
    $data['success'] = false;
    $data['message'] = trans('SOME_ERROR_DONT_PROCEED');
    echo message('danger', 'Ooops!', $data['message'], '');
    echo json_encode($data);
    return;
}




/* Traz os valores dos campos customizados que são obtidos por chave selecionada 
    em custom_fields_option_values mas que estão nulos */
$sqlTablePart3 = "SELECT 
    count(*) as total,
    c.field_label, 
    COALESCE (t.cfield_value, 'N/A') AS 
        'field_value'
FROM 
    custom_fields c, 
    tickets_x_cfields t,
    sistemas ar,
    sistemas uar,
    usuarios ua,
    `status` st,
    ocorrencias o 
        LEFT JOIN clients cl ON cl.id = o.client
        LEFT JOIN instituicao un ON un.inst_cod = o.instituicao 
WHERE 
    o.sistema = ar.sis_id AND 
    o.aberto_por = ua.user_id AND
    uar.sis_id = ua.AREA AND
    o.status = st.stat_id AND 
    st.stat_ignored <> 1 AND 
    o.numero = t.ticket AND
    t.cfield_id = c.id AND
    t.cfield_value IS NULL AND
    t.cfield_is_key = 1 
    {$clientFilter}
    {$unitsFilter}
    {$filter_areas}
    {$sqlCustomField}
    {$sqlDateContext[$data['context']]}
GROUP BY c.field_label, t.cfield_value
ORDER BY total DESC, field_label";

try {
    $res = $conn->prepare($sqlTablePart3);
    $res->execute($blockParams);
    $data['tablePart3'] = $res->fetchAll();
} catch (\Exception $e) {
    logDatabaseError($e, __METHOD__);
    $data = [];
    $data['success'] = false;
    $data['message'] = trans('SOME_ERROR_DONT_PROCEED');
    echo message('danger', 'Ooops!', $data['message'], '');
    echo json_encode($data);
    return;
}



/* Traz os valores dos campos customizados que são obtidos por chave selecionada 
    em custom_fields_option_values e que não são nulos.
    - Apenas para campos de seleção múltipla pois estes precisam ser tratados separadamente
 */
$sqlTablePart4 = "SELECT 
    t.ticket,
    c.field_label, 
    t.cfield_value as field_value
FROM 
    custom_fields c, 
    tickets_x_cfields t,
    sistemas ar,
    sistemas uar,
    usuarios ua,
    `status` st,
    ocorrencias o 
        LEFT JOIN clients cl ON cl.id = o.client
        LEFT JOIN instituicao un ON un.inst_cod = o.instituicao 
WHERE 
    o.sistema = ar.sis_id AND 
    o.aberto_por = ua.user_id AND
    uar.sis_id = ua.AREA AND
    o.status = st.stat_id AND 
    st.stat_ignored <> 1 AND 
    o.numero = t.ticket AND
    c.field_type = 'select_multi' AND
    t.cfield_is_key = 1 AND 
    t.cfield_value IS NOT NULL AND
    t.cfield_id = c.id 
    {$clientFilter}
    {$unitsFilter}
    {$filter_areas}
    {$sqlCustomField}
    {$sqlDateContext[$data['context']]}
ORDER BY ticket, field_label";

try {
    $res = $conn->prepare($sqlTablePart4);
    $res->execute($blockParams);
    $data['tablePart4'] = $res->fetchAll();

    $tmp = [];
    $table4 = [];
    if (!empty($data['tablePart4'])) {
        foreach ($data['tablePart4'] as $key => $value) {

            /* Buscando os valores a partir dos múltiplos índices(strings separadas por vírgula) 
            de valor em cada um dos registros */
            $tmp = explode(',', getCustomFieldValue($conn, $value['field_value']));

            /* Montando um array temporário sem consolidar as quantidades dos valores repetidos */
            foreach ($tmp as $tmp_value) {
                $table4[] = [
                    'total' => 1,
                    'field_label' => $value['field_label'],
                    'field_value' => $tmp_value
                ];
            }
        }

        
        /* Consolida os totais de valores repetidos nas respostas múltiplas */
        $new_list = [];
        foreach ($table4 as $item) {
            $found = false;
            foreach ($new_list as $index => $new_item) {
                if ($new_item['field_value'] == $item['field_value'] && $new_item['field_label'] == $item['field_label']) {
                    $new_list[$index]['total'] += $item['total'];
                    $found = true;
                    break;
                }
            }
            if (!$found) {
                $new_list[] = $item;
            }
        }
        $data['tablePart4'] = $new_list;

    }

} catch (\Exception $e) {
    logDatabaseError($e, __METHOD__);
    $data = [];
    $data['success'] = false;
    $data['message'] = trans('SOME_ERROR_DONT_PROCEED');
    echo message('danger', 'Ooops!', $data['message'], '');
    echo json_encode($data);
    return;
}


/* Concatenar os arrays $data['tablePart1'], $data['tablePart2'] e $data['tablePart3'] */
$data['table'] = array_merge($data['tablePart1'], $data['tablePart2'], $data['tablePart3'], $data['tablePart4']);

/* Ordenar o array $data['table'] pela coluna total */
$data['table'] = arraySortByColumn($data['table'], 'total', SORT_DESC, SORT_NUMERIC);

// var_dump($data['table']);
$data['table']['title'] = trans('CUSTOM_FIELD_REPORT_TABLE');


/* Gráfico 1 */
$data[$chart_1_prefix] = $data['table'];
$data[$chart_1_prefix . $chart_title_sufix] = trans('GENERAL_DISTRIBUTION');


echo json_encode($data);

return true;

