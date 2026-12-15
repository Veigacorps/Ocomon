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

$exception = "";
$post = (isset($_POST) ? $_POST : '');


$options = [
    'client' => [
        'label' => trans('CLIENT'),
        'table' => 'clients',
        'field_id' => 'id',
        'field_name' => 'nickname',
        'table_reference' => 'instituicao',
        'table_reference_alias' => 'un',
        'field_reference' => 'inst_client',
        'sql_alias' => 'cl.id',
        'alias' => 'cl',
        'value' => ''
    ],
    'category' => [
        'label' => trans('ASSET_CATEGORY'),
        'table' => 'assets_categories',
        'field_id' => 'id',
        'field_name' => 'cat_name',
        'table_reference' => 'tipo_equip',
        'table_reference_alias' => 't',
        'field_reference' => 'tipo_categoria',
        'sql_alias' => 'equip.tipo_categoria',
        'alias' => 'cat',
        'value' => ''
    ],
    'asset_type' => [
        'label' => trans('ASSET_TYPE'),
        'table' => 'tipo_equip',
        'field_id' => 'tipo_cod',
        'field_name' => 'tipo_nome',
        'table_reference' => 'equipamentos',
        'table_reference_alias' => 'e',
        'field_reference' => 'comp_tipo_equip',
        'sql_alias' => 'equip.tipo_cod',
        'alias' => 't',
        'value' => ''
    ],
    'unit' => [
        'label' => trans('COL_UNIT'),
        'table' => 'instituicao',
        'field_id' => 'inst_cod',
        'field_name' => 'inst_nome',
        'table_reference' => 'equipamentos',
        'table_reference_alias' => 'e',
        'field_reference' => 'comp_inst',
        'sql_alias' => 'inst.inst_cod',
        'alias' => 'un',
        'value' => ''
    ],
    'department' => [
        'label' => trans('DEPARTMENT'),
        'table' => 'localizacao',
        'field_id' => 'loc_id',
        'field_name' => 'local',
        'table_reference' => 'equipamentos',
        'table_reference_alias' => 'e',
        'field_reference' => 'comp_local',
        'sql_alias' => 'loc.loc_id',
        'alias' => 'l',
        'value' => ''
    ],
    'model' => [
        'label' => trans('COL_MODEL'),
        'table' => 'marcas_comp',
        'field_id' => 'marc_cod',
        'field_name' => 'marc_nome',
        'table_reference' => 'equipamentos',
        'table_reference_alias' => 'e',
        'field_reference' => 'comp_marca',
        'sql_alias' => 'model.marc_cod',
        'alias' => 'm',
        'value' => ''
    ],
    'state' => [
        'label' => trans('STATE'),
        'table' => 'situacao',
        'field_id' => 'situac_cod',
        'field_name' => 'situac_nome',
        'table_reference' => 'equipamentos',
        'table_reference_alias' => 'e',
        'field_reference' => 'comp_situac',
        'sql_alias' => 'sit.situac_cod',
        'alias' => 's',
        'value' => ''
    ],
    'manufacturer' => [
        'label' => trans('COL_MANUFACTURER'),
        'table' => 'fabricantes',
        'field_id' => 'fab_cod',
        'field_name' => 'fab_nome',
        'table_reference' => 'equipamentos',
        'table_reference_alias' => 'e',
        'field_reference' => 'comp_fab',
        'sql_alias' => 'fab.fab_cod',
        'alias' => 'f',
        'value' => ''
    ]
];


if (!empty($post)) {

    $queryForResources = [
        1 => "",
        2 => " AND (c.is_product IS NULL OR c.is_product = 0) ",
        3 => " AND c.is_product = 1 "
    ];
    $terms_resources = "";
    $terms_resources = (isset($post['group_0']) ? $queryForResources[(int)$post['group_0']] : "");


    $queryAvailability = [
        1 => "",
        2 => " AND uxa.id IS NULL ", /* disponíveis */
        3 => " AND uxa.id IS NOT NULL " /* Nao disponíveis */
    ];
    $terms_availability = "";
    $terms_availability = (isset($post['group_00']) ? $queryAvailability[(int)$post['group_00']] : "");


    /* Níveis possíveis de agrupamento */
    $groups = [
        'group_1' => '',
        'group_2' => '',
        'group_3' => '',
        'group_4' => '',
        'group_5' => '',
    ];

    foreach ($groups as $key => $group) {
        if (!empty($post[$key])) {
            $groups[$key] = $post[$key];
        } else {
            unset($groups[$key]);
        }
    }

    $table_id = $post['params'];
    $params = [];
    if (isset($post['params']) && !empty($post['params'])) {

        /* Tratamento quando o último parâmetro for de valor nulo */
        if (substr($post['params'], -1) == '-') {
            $post['params'] .= '0';
        }
        $params = explode('--', str_replace('---','-0--', $post['params']));
    }


    $tmp = [];
    /** Adicionando o valor para pesquisa no array principal $options */
    foreach ($params as $param) {
        $tmp = explode('-' , $param);
        if (!array_key_exists($tmp[0], $options)) {
            continue;
        }
        $options[$tmp[0]]['value'] = (array_key_exists(1, $tmp) ? (int)$tmp[1] : 0);
    }


    /* Monta os termos de pesquisa para a consulta SQL que exibirá a tabela de chamados */
    $sql_terms = "";
    $sqlTermsValues = [];
    foreach ($options as $key => $value) {
        if ($value['value'] !== '') {
            // $sql_terms .= ($value['value'] == 0 ? "AND {$value['sql_alias']} IS NULL " : "AND {$value['sql_alias']}={$value['value']} ");
            $sql_terms .= ($value['value'] == 0 ? "AND {$value['sql_alias']} IS NULL " : "AND {$value['sql_alias']}=? ");

            if ($value['value'] != 0) {
                $sqlTermsValues[] = $value['value'];
            }
        }
    }

    /* Controle para apenas unidades visíveis pela área primária do usuário */
    $terms = "";

    $arrayAllowedUnits = [];
    $placeholdersAllowedUnits = "";

    if (!empty($_SESSION['s_allowed_units'])) {

        $arrayAllowedUnits = explode(',', $_SESSION['s_allowed_units']);
        $placeholdersAllowedUnits = implode(',', array_fill(0, count($arrayAllowedUnits), '?'));

        $terms = " AND inst.inst_cod IN ({$placeholdersAllowedUnits}) ";
    }

    /** @var array $QRY */
    $sql = $QRY["assets_queues"];
    $sql .= $sql_terms;
    $sql .= $terms;
    $sql .= $terms_resources;
    $sql .= $terms_availability;

    /* Só enviará dados se for o último nível do agrupamento selecionado */
    if (count($params) == count($groups)) {


        try {
            $allParams = array_merge($sqlTermsValues, $arrayAllowedUnits);
            $res = $conn->prepare($sql);
            $res->execute($allParams);

        ?>
        <div id="tables">
            <!-- Listagem dos chamados -->
            <table id="table<?= $table_id; ?>" class="lista_agrupamento stripe hover order-column row-border" border="0" cellspacing="0" width="100%">
                <thead>
                    <tr class="header">
                        <th class="line"><?= trans('ASSET_TAG'); ?></th>
                        <th class="line"><?= trans('CLIENT'); ?></th>
                        <th class="line"><?= trans('COL_UNIT'); ?><br /><?= trans('DEPARTMENT'); ?></th>
                        <th class="line"><?= trans('COL_TYPE'); ?><br /><?= trans('COL_MANUFACTURER'); ?><br /><?= trans('COL_MODEL'); ?></th>
                        <th class="line direct-attributes"><?= trans('DIRECT_ATTRIBUTES'); ?></th>
                        <th class="line aggregated-attributes"><?= trans('AGGREGATED_ATTRIBUTES'); ?></th>
                        <th class="line"><?= trans('AVAILABILITY'); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php

                    foreach ($res->fetchall() as $rowDetail) { /* registros */
                    
                        $categorieInfo = getAssetCategoryInfo($conn, $rowDetail['comp_cod']);
                        $bgcolor = (!empty($categorieInfo['cat_bgcolor']) ? $categorieInfo['cat_bgcolor'] : 'red');
                        $textcolor = (!empty($categorieInfo['cat_textcolor']) ? $categorieInfo['cat_textcolor'] : 'white');
                        $categorieName = (!empty($categorieInfo['cat_name']) ? $categorieInfo['cat_name'] : trans('HAS_NOT_CATEGORY'));
                        $categorieBadge = '&nbsp;<span class="badge p-2" style="background-color:'.$bgcolor.'; color:'.$textcolor.'">' . $categorieName . '</span>';
                    

                        /* Atributos diretos */
                        $modelDetails = getModelSpecs($conn, $rowDetail['modelo_cod']);
                        $directAttributes = '';
                        foreach ($modelDetails as $detail) {
                            $directAttributes .= '<li class="list-attributes">' . $detail['mt_name'] . ': ' . $detail['spec_value'] . '' . $detail['unit_abbrev'] . '</li>';
                        }

                        /* Retona array com as especificações agregadas do ativo */
                        $aggregated_specs = getAssetSpecs($conn, $rowDetail['comp_cod']);
                        /* Atributos agregados */
                        $aggregatedAttributes = '';
                        if (!empty($aggregated_specs)) {
                            foreach ($aggregated_specs as $spec) {
                                $aggregatedAttributes .= '<li class="list-attributes">' . $spec['tipo_nome'] . ': ' . $spec['marc_nome'] . '</li>';
                            }
                        }


                        /* Disponibilidade */
                        $availabilityArray = getUserFromAssetId($conn, $rowDetail['comp_cod']);
                        $availability = (!empty($availabilityArray) ? trans('IN_USE') : trans('AVAILABLE'));

                        /*  <td class="line" data-sort="<?= (int)$rowDetail['etiqueta']; ?>"><b><a onClick=openAssetInfo(<?= $rowDetail['comp_cod']; ?>)><?= $rowDetail['etiqueta']; ?></a></b></td> */
                    ?>
                        <tr>
                            <td class="line asset-tag" data-sort="<?= (int)$rowDetail['etiqueta']; ?>" data-id="<?= (int)$rowDetail['comp_cod']; ?>"><b><?= $rowDetail['etiqueta']; ?></b></td>
                            <td class="line"><?= $rowDetail['nickname']; ?></td>
                            <td class="line"><b><?= $rowDetail['instituicao']; ?></b><br /><?= $rowDetail['local']; ?></td>
                            <td class="line"><b><?= $rowDetail['equipamento'] . $categorieBadge ?></b><br /><?= $rowDetail['fab_nome']; ?><br /><?= $rowDetail['modelo']; ?></td>
                            <td class="line"><?= $directAttributes; ?></td>
                            <td class="line"><?= $aggregatedAttributes; ?></td>
                            <td class="line"><?= $availability; ?></td>
                            
                            
                        </tr>
                        <?php
                    }
                    ?>
                </tbody>
            </table>
        </div>
        <?php


        }
        catch (\Exception $e) {
            logDatabaseError($e, __FILE__);
        }
    }
}



