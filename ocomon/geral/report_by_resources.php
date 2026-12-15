<?php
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
 */ require_once  __DIR__ . "/" . "../../includes/safe_session.php";

if (!isset($_SESSION['s_logado']) || $_SESSION['s_logado'] == 0) {
    $_SESSION['session_expired'] = 1;
    echo "<script>top.window.location = '../../index.php'</script>";
    exit;
}

require_once __DIR__ . "/" . "../../includes/classes/ConnectPDO.php";

use includes\classes\ConnectPDO;

$conn = ConnectPDO::getInstance();

use includes\classes\AuthNew;
$auth = new AuthNew($_SESSION['s_logado'], $_SESSION['s_nivel'], 2, null, 'OR', 1);

$_SESSION['s_page_ocomon'] = htmlspecialchars($_SERVER['PHP_SELF'], ENT_QUOTES, 'UTF-8');

$sess_client = (isset($_SESSION['s_rep_filters']['client']) ? $_SESSION['s_rep_filters']['client'] : '');
$sess_units = (isset($_SESSION['s_rep_filters']['units']) && !empty($_SESSION['s_rep_filters']['units']) ? implode(',', $_SESSION['s_rep_filters']['units']) : '');
$sess_units = json_encode($sess_units);
$sess_area = (isset($_SESSION['s_rep_filters']['area']) ? $_SESSION['s_rep_filters']['area'] : '-1');
$sess_issue = (isset($_SESSION['s_rep_filters']['issue']) ? $_SESSION['s_rep_filters']['issue'] : '-1');
$sess_resource = (isset($_SESSION['s_rep_filters']['resource']) ? $_SESSION['s_rep_filters']['resource'] : '-1');
$sess_d_ini = (isset($_SESSION['s_rep_filters']['d_ini']) ? $_SESSION['s_rep_filters']['d_ini'] : date('01/m/Y'));
$sess_d_fim = (isset($_SESSION['s_rep_filters']['d_fim']) ? $_SESSION['s_rep_filters']['d_fim'] : date('d/m/Y'));
$sess_state = (isset($_SESSION['s_rep_filters']['state']) ? $_SESSION['s_rep_filters']['state'] : 1);


$dateParams = [];
$hora_inicio = ' 00:00:00';
$hora_fim = ' 23:59:59';
$caption = "";
$isAdmin = ($_SESSION['s_nivel'] == 1); 
$data = [];
$data['client'] = treatArrayKeyValue($_POST, 'client', 'int');
$data['area'] = treatArrayKeyValue($_POST, 'area', 'int');
$data['startDate'] = treatArrayKeyValue($_POST, 'd_ini');
$data['endDate'] = treatArrayKeyValue($_POST, 'd_fim');
$data['action'] = treatArrayKeyValue($_POST, 'action');
$data['context'] = treatArrayKeyValue($_POST, 'state', 'int') ?? 1;
$data['units'] = (isset($_POST['units']) && !empty($_POST['units']) ? array_map('intval', $_POST['units']) : []);
$data['issue_type'] = treatArrayKeyValue($_POST, 'issue_type', 'int');
$data['resource'] = treatArrayKeyValue($_POST, 'resource', 'int');



/** 
* Bloco de filtro de clientes
*/
$clientParams = [];
$clientFilter = "";
$clientName = "";
if ($data['client']) {
    $clientParams[] = $data['client'];
    $clientFilter = " AND o.client = ? ";
    $clientName = getClients($conn, $data['client'])['nickname'];
    $caption .= "<li>" . trans('FILTERED_CLIENT') . ":<b>{$clientName}</b></li>";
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
    $caption .= "<li>" . trans('FILTERED_UNIT') . ":<b>{$unitsNames}</b></li>";
}
/** Final do bloco de filtro de unidades */


/**
* Áreas de atendimento
*/
$filter_areas = "";
$areas_names = "";
$u_areas = "";
$noneArea = "<li>" . trans('FILTERED_AREA') . ":<b>" . trans('NONE_FILTER') . "</b></li>";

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
    $caption .= "<li>" . trans('FILTERED_AREA') . ":<b>{$areaName}</b></li>";
} else {
    $caption .= (!$isAdmin ? "<li>" . trans('FILTERED_AREA') . ": <b>[" . $areas_names . "]</b></li>" : $noneArea);
}
/* Atribui os resultados validados para a injeção na query final via PDO */
$filter_areas = $areaFilter['sql'];
$areasParams  = $areaFilter['params'];

$filter_areas_to_select = $areasFilterToSelect['sql'];
$areasParamsToSelect  = $areasFilterToSelect['params'];
/** Final do bloco referente às áreas de atendimento */


/**
 * Bloco referente ao tipo de solicitação
 */
$issueParams = [];
$issueFilter = "";
$issueName = "";

if ($data['issue_type']) {
    $issueParams[] = $data['issue_type'];
    $issueFilter = " AND o.problema = ? ";

    $tmp = getIssueById($conn, $data['issue_type']);
    if (!empty($tmp) && array_key_exists('problema', $tmp)) {
        $issueName = $tmp['problema'];
    }

    $caption .= "<li>" . trans('FILTERED_ISSUE_TYPE') . ":<b>{$issueName}</b></li>";
}
/** Final do bloco referente ao tipo de solicitação */


/**
 * Bloco referente aos recursos alocados
 */

$resourceParams = [];
$resourceFilter = "";
$resourceName = "";

if ($data['resource']) {
    $resourceParams[] = $data['resource'];
    $resourceFilter = " AND txr.model_id = ? ";

    $tmp = getAssetsModels($conn, $data['resource']);
    if (!empty($tmp) && array_key_exists('tipo', $tmp)) {
        $resourceName = $tmp['tipo'] . ' ' . $tmp['fabricante'] . ' ' . $tmp['modelo'];
    }

    $caption .= "<li>" . trans('FILTERED_RESOURCE') . ":<b>{$resourceName}</b></li>";
}
/** Final do bloco referente aos recursos alocados */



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

$dateContextParams = [];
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

$caption .= "<li>". trans('FILTERED_STATE') . ": <b>" .$labelsByContexts[$data['context']] . "</b></li>";

$jsonChart1 = 0;
$jsonChart2 = 0;
$jsonChart3 = 0;
$jsonChart4 = 0;

?>
<!DOCTYPE html>
<html lang="pt-BR">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" type="text/css" href="../../includes/css/estilos.css" />
    <link rel="stylesheet" type="text/css" href="../../includes/components/jquery/datetimepicker/jquery.datetimepicker.css" />
    <link rel="stylesheet" type="text/css" href="../../includes/components/bootstrap/custom.css" />
    <link rel="stylesheet" type="text/css" href="../../includes/css/my_datatables.css" />
	<link rel="stylesheet" type="text/css" href="../../includes/components/datatables/datatables.min.css" />
    <link rel="stylesheet" type="text/css" href="../../includes/components/fontawesome/css/all.min.css" />
    <link rel="stylesheet" type="text/css" href="../../includes/components/bootstrap-select/dist/css/bootstrap-select.min.css" />
    <link rel="stylesheet" type="text/css" href="../../includes/css/my_bootstrap_select.css" />
	<link rel="stylesheet" type="text/css" href="../../includes/css/estilos_custom.css" />


    <style>
        .chart-container {
            position: relative;
            /* height: 100%; */
            max-width: 100%;
            margin-left: 10px;
            margin-right: 10px;
            margin-bottom: 30px;
        }

        li {
            /* list-style: none; */
            margin-left: 16px;
            line-height: 1.5em;
        }
    </style>

    <title><?= APP_NAME; ?>&nbsp;<?= VERSAO; ?></title>
</head>

<body>
    
    <div class="container">
        <div id="idLoad" class="loading" style="display:none"></div>
    </div>


    <div class="container">
        <h5 class="my-4"><i class="fas fa-plus-square text-secondary"></i>&nbsp;<?= trans('ALLOCABLE_RESOURCES'); ?></h5>
        <div class="modal" id="modal" tabindex="-1" style="z-index:9001!important">
            <div class="modal-dialog modal-xl">
                <div class="modal-content">
                    <div id="divDetails">
                    </div>
                </div>
            </div>
        </div>

        <?php
        if (isset($_SESSION['flash']) && !empty($_SESSION['flash'])) {
            echo $_SESSION['flash'];
            $_SESSION['flash'] = '';
        }

        $allowedActions = ["search"];
        if (!empty($data['action']) && !in_array($data['action'], $allowedActions)) {
            $data = [];
            $data['success'] = false; 
            $data['message'] = trans('SOME_ERROR_DONT_PROCEED');
            $_SESSION['flash'] = message('danger', '', $data['message'], '');
            redirect(htmlspecialchars($_SERVER['SCRIPT_NAME'], ENT_QUOTES, 'UTF-8'));
            return false;
        }

        if (!empty($data['action'])) {
            if (empty($data['startDate']) || empty($data['endDate'])) {
                $data = [];
                $data['success'] = false; 
                $data['message'] = trans('MSG_ALERT_PERIOD');
                $_SESSION['flash'] = message('info', '', $data['message'], '');
                redirect(htmlspecialchars($_SERVER['SCRIPT_NAME'], ENT_QUOTES, 'UTF-8'));
                return false;
            }

            if (!isValidDate($data['startDate'], 'd/m/Y') || !isValidDate($data['endDate'], 'd/m/Y')) {

                $data = [];
                $data['success'] = false; 
                $data['message'] = trans('BAD_FIELD_FORMAT');

                $_SESSION['flash'] = message('danger', '', $data['message'], '');
                redirect(htmlspecialchars($_SERVER['SCRIPT_NAME'], ENT_QUOTES, 'UTF-8'));
                return false;
            }

            $d_ini = $data['startDate'] . $hora_inicio;
            $d_ini = dateDB($d_ini);

            $d_fim = $data['endDate'] . $hora_fim;
            $d_fim = dateDB($d_fim);

            if ($d_ini > $d_fim) {
                $data = [];
                $data['success'] = false; 
                $data['message'] = trans('MSG_COMPARE_DATE');

                $_SESSION['flash'] = message('info', '', $data['message'], '');
                redirect(htmlspecialchars($_SERVER['SCRIPT_NAME'], ENT_QUOTES, 'UTF-8'));
                return;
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
            $_SESSION['s_rep_filters']['resource'] = $data['resource'];
            $_SESSION['s_rep_filters']['issue'] = $data['issue_type'];
            // $_SESSION['s_rep_filters']['units'] = $data['units'];
        }

        if (!isset($data['action'])) {

        ?>
            <form method="post" action="<?= htmlspecialchars($_SERVER['PHP_SELF'], ENT_QUOTES, 'UTF-8'); ?>" id="form">
                <div class="form-group row my-4">
                    <label for="client" class="col-md-2 col-form-label col-form-label-sm text-md-right"><?= trans('CLIENT'); ?></label>
                    <div class="form-group col-md-10">
                        <select class="form-control bs-select" id="client" name="client">
                            <option value="" selected><?= trans('ANY_OR_EMPTY'); ?></option>
                            <?php
                                $clients = getClients($conn);
                                foreach ($clients as $client) {
                                    ?>
                                    <option value="<?= $client['id']; ?>"
                                    <?= ($client['id'] == $sess_client ? ' selected' : ''); ?>
                                    ><?= $client['nickname']; ?></option>
                                    <?php
                                }
                            ?>
                        </select>
                    </div>

                    <label for="units" class="col-sm-2 col-md-2 col-form-label col-form-label-sm text-md-right"><?= trans('COL_UNIT'); ?></label>
                    <div class="form-group col-md-10">
                        <select class="form-control bs-select" id="units" name="units[]" multiple="multiple">
                            
                        </select>
                    </div>


                    <label for="area" class="col-md-2 col-form-label col-form-label-sm text-md-right"><?= trans('RESPONSIBLE_AREA'); ?></label>
                    <div class="form-group col-md-10">
                        <select class="form-control bs-select-sel-any" id="area" name="area">
                            <option value=""><?= trans('OCO_SEL_ANY'); ?></option>
                            <?php
                            $sql = "SELECT * FROM sistemas s WHERE s.sis_atende = 1 {$filter_areas_to_select} AND s.sis_status NOT IN (0) ORDER BY sistema";
                            $resultado = $conn->prepare($sql);
                            $resultado->execute($areasParamsToSelect);
                            foreach ($resultado->fetchAll() as $rowArea) {
                                print "<option value='" . $rowArea['sis_id'] . "'";
                                echo ($rowArea['sis_id'] == $sess_area ? ' selected' : '');
                                print ">" . $rowArea['sistema'] . "</option>";
                            }
                            ?>
                        </select>
                    </div>

                    
                    <label for="issue_type" class="col-md-2 col-form-label col-form-label-sm text-md-right"><?= trans('ISSUE_TYPE'); ?></label>
                    <div class="form-group col-md-10">
                        <select class="form-control bs-select-sel-any" id="issue_type" name="issue_type">
                            <option value=""><?= trans('OCO_SEL_ANY'); ?></option>
                            <?php
                                $issues = getIssuesByArea($conn, true);
                                foreach ($issues as $issue) {
                                    ?>
                                    <option value="<?= $issue['prob_id']; ?>"
                                    <?= ($issue['prob_id'] == $sess_issue ? ' selected' : ''); ?>
                                    ><?= $issue['problema']; ?></option>
                                    <?php
                                }
                            ?>
                        </select>
                    </div>

                    <label for="resource" class="col-md-2 col-form-label col-form-label-sm text-md-right"><?= trans('RESOURCE'); ?></label>
                    <div class="form-group col-md-10">
                        <select class="form-control bs-select-sel-any" id="resource" name="resource">
                            <option value=""><?= trans('OCO_SEL_ANY'); ?></option>
                            <?php
                                $resources = getAssetsModels($conn, null, null, null, 1, ['t.tipo_nome']);
                                foreach ($resources as $resource) {
                                    $fullType = $resource['tipo'] . ' - ' . $resource['fabricante'] . ' - ' . $resource['modelo'];
                                    ?>
                                    <option data-subtext="<?= $resource['cat_name']; ?>" data-model="<?= $resource['codigo']; ?>" value="<?= $resource['codigo']; ?>" 
                                    <?= ($resource['codigo'] == $sess_resource ? ' selected' : ''); ?>
                                    ><?= $fullType; ?></option>
                                    <?php
                                }
                            ?>
                        </select>
                    </div>

                    <label for="d_ini" class="col-md-2 col-form-label col-form-label-sm text-md-right"><?= trans('START_DATE'); ?></label>
                    <div class="form-group col-md-10">
                        <input type="text" class="form-control " id="d_ini" name="d_ini" value="<?= $sess_d_ini; ?>" autocomplete="off" required />
                    </div>

                    <label for="d_fim" class="col-md-2 col-form-label col-form-label-sm text-md-right"><?= trans('END_DATE'); ?></label>
                    <div class="form-group col-md-10">
                        <input type="text" class="form-control " id="d_fim" name="d_fim" value="<?= $sess_d_fim; ?>" autocomplete="off" required />
                    </div>


                    <label for="state" class="col-md-2 col-form-label col-form-label-sm text-md-right"><?= trans('STATE'); ?></label>
                    <div class="form-group col-md-10">
                        <select class="form-control bs-select" id="state" name="state">
                            <option value="1" <?= ($sess_state == 1 ? ' selected': ''); ?>><?= trans('STATE_OPEN_CLOSE_IN_SEARCH_RANGE'); ?></option>
                            <option value="2"<?= ($sess_state == 2 ? ' selected': ''); ?>><?= trans('STATE_OPEN_IN_SEARCH_RANGE'); ?></option>
                            <option value="3"<?= ($sess_state == 3 ? ' selected': ''); ?>><?= trans('STATE_OPEN_IN_SEARCH_RANGE_CLOSE_ANY_TIME'); ?></option>
                            <option value="4"<?= ($sess_state == 4 ? ' selected': ''); ?>><?= trans('STATE_OPEN_ANY_TIME_CLOSE_IN_SEARCH_RANGE'); ?></option>
                            <option value="5"<?= ($sess_state == 5 ? ' selected': ''); ?>><?= trans('STATE_JUST_OPEN_IN_SEARCH_RANGE'); ?></option>
                        </select>
                    </div>

                    <div class="row w-100"></div>
                    <div class="form-group col-md-8 d-none d-md-block">
                    </div>
                    <div class="form-group col-12 col-md-2 ">

                        <input type="hidden" name="session_units" id="session_units" value="<?= $sess_units; ?>">
                        <input type="hidden" name="action" value="search">
                        <button type="submit" id="idSubmit" name="submit" class="btn btn-primary btn-block"><?= trans('BT_SEARCH'); ?></button>
                    </div>
                    <div class="form-group col-12 col-md-2">
                        <button type="reset" class="btn btn-secondary btn-block" onClick="parent.history.back();"><?= trans('BT_CANCEL'); ?></button>
                    </div>
                    

                </div>
            </form>
            <?php
        } else {

            $titleAboutRange = trans('TTL_PERIOD_FROM') . "&nbsp;" . $data['startDate'] . "&nbsp;" . trans('DATE_TO') . "&nbsp;" . $data['endDate'];


            /* Consulta base para a geração de tabelas e gráficos */
            $sqlParts = [];
            $sqlParts['SELECT_COLUMNS'] = "SELECT 
                                            CONCAT(te.tipo_nome, ' ', f.fab_nome, ' ', mc.marc_nome) as tipo,
                                            SUM(txr.amount) as quantidade ";

            $sqlParts['FROM_COLUMNS'] = "FROM
                                            tickets_x_resources txr,
                                            sistemas s,
                                            problemas p,
                                            tipo_equip te,
                                            marcas_comp mc,
                                            fabricantes f,
                                            assets_categories ac,
                                            ocorrencias o
                                                LEFT JOIN clients cl ON cl.id = o.client
                                                LEFT JOIN instituicao un ON un.inst_cod = o.instituicao ";

            $sqlParts['WHERE_DEFAULT'] = "WHERE 
                                    o.numero = txr.ticket AND
                                    o.sistema = s.sis_id AND
                                    o.problema = p.prob_id AND
                                    txr.model_id = mc.marc_cod AND
                                    txr.is_current = 1 AND
                                    mc.marc_tipo = te.tipo_cod AND
                                    mc.marc_manufacturer = f.fab_cod AND
                                    te.tipo_categoria = ac.id AND
                                    te.can_be_product = 1 ";

            $sqlParts['WHERE_CUSTOM'] = "{$clientFilter}
                                            {$unitsFilter}
                                            {$filter_areas}
                                            {$issueFilter}
                                            {$resourceFilter}
                                        {$sqlDateContext[$data['context']]} ";

            $sqlParts['GROUP_BY'] = "GROUP BY tipo ";
            $sqlParts['ORDER_BY'] = "ORDER BY quantidade DESC";

            $sqlTable1 = $sqlParts['SELECT_COLUMNS'] . $sqlParts['FROM_COLUMNS'] . $sqlParts['WHERE_DEFAULT'] . $sqlParts['WHERE_CUSTOM'] . $sqlParts['GROUP_BY'] . $sqlParts['ORDER_BY'];

            $blockParams = array_merge($clientParams, $unitsParams, $areasParams, $issueParams, $resourceParams, $dateContextParams[$data['context']]);

            try {
                $resultado = $conn->prepare($sqlTable1);
                $resultado->execute($blockParams);
                $linhasTable1 = $resultado->rowCount();
            } catch (Exception $e) {
                logDatabaseError($e, __METHOD__);
                $data = [];
                $data['success'] = false;
                $data['message'] = trans('SOME_ERROR_DONT_PROCEED');
                echo message('danger', 'Ooops!', $data['message'], '');
                echo json_encode($data);
                return;
            }

            if ($linhasTable1 == 0) {
                $data = [];
                $data['success'] = false; 
                $data['message'] = trans('MSG_NO_DATA_IN_PERIOD');
                echo json_encode($data);

                $_SESSION['flash'] = message('info', '', $data['message'], '');
                redirect(htmlspecialchars($_SERVER['SCRIPT_NAME'], ENT_QUOTES, 'UTF-8'));
                return false;
            }
                    
        ?>
            <p><?= $titleAboutRange; ?><span class="px-2 new_search" style="float:right" ><?= trans('NEW_SEARCH'); ?></span></p>
            <small class="text-muted"><?= $caption; ?></small>
            <h5 class="my-4"><i class="fas fa-map-marker text-secondary"></i>&nbsp;<?= trans('TTL_GROUP_BY_RESOURCES'); ?></h5>

            <div class="table-responsive">
                <table class="table table-striped table-bordered">
                    <thead>
                        <tr class="header table-borderless">
                            <td class="line"><?= mb_strtoupper(trans('RESOURCE')); ?></td>
                            <td class="line"><?= mb_strtoupper(trans('COL_AMOUNT')); ?></td>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                        $dataChart1 = [];
                        $dataChart2 = [];
                        $dataChart3 = [];
                        
                        $total = 0;
                        foreach ($resultado->fetchall() as $row) {
                            $dataChart1[] = $row;
                            ?>
                            <tr>
                                <td class="line"><?= $row['tipo']; ?></td>
                                <td class="line"><?= $row['quantidade']; ?></td>
                            </tr>
                            <?php
                            $total += $row['quantidade'];
                        }

                        $jsonChart1 = json_encode($dataChart1);
                        ?>
                    </tbody>
                    <tfoot>
                        <tr class="header table-borderless">
                            <td><?= trans('TOTAL'); ?></td>
                            <td><?= $total; ?></td>
                        </tr>
                    </tfoot>
                </table>
            </div>
            <div class="chart-container">
                <canvas id="canvasChart1"></canvas>
            </div>

        <?php

            $sqlParts['SELECT_COLUMNS'] = "SELECT 
                                            CONCAT(te.tipo_nome, ' ', f.fab_nome, ' ', mc.marc_nome) as tipo,
                                            s.sistema AS area, 
                                            SUM(txr.amount) as quantidade ";

            $sqlParts['GROUP_BY'] = "GROUP BY tipo, s.sistema ";
            
            $sqlTable2 = $sqlParts['SELECT_COLUMNS'] . $sqlParts['FROM_COLUMNS'] . $sqlParts['WHERE_DEFAULT'] . $sqlParts['WHERE_CUSTOM'] . $sqlParts['GROUP_BY'] . $sqlParts['ORDER_BY'];


            $sqlParts['SELECT_COLUMNS'] = "SELECT 
                                                s.sistema as area,
                                                SUM(txr.amount) as quantidade ";
            $sqlParts['GROUP_BY'] = " GROUP BY s.sistema ";

            $sqlChart2 = $sqlParts['SELECT_COLUMNS'] . $sqlParts['FROM_COLUMNS'] . $sqlParts['WHERE_DEFAULT'] . $sqlParts['WHERE_CUSTOM'] . $sqlParts['GROUP_BY'] . $sqlParts['ORDER_BY'];

    
            try {
                $resultado2 = $conn->prepare($sqlTable2);
                $resultado2->execute($blockParams);
                $linhasTable2 = $resultado2->rowCount();


                if ($linhasTable2) {
                    ?>
                    <!-- Segunda tabela  -->
                    <p><?= $titleAboutRange; ?><span class="px-2 new_search" style="float:right" ><?= trans('NEW_SEARCH'); ?></span></p>
                    <small class="text-muted"><?= $caption; ?></small>
                    <h5 class="my-4"><i class="fas fa-map-marker text-secondary"></i>&nbsp;<?= trans('TTL_GROUP_BY_AREAS'); ?></h5>
                    <div class="table-responsive">
                        <table class="table table-striped table-bordered">
                            <!-- <caption><?= $caption; ?></caption> -->
                            <thead>
                                <tr class="header table-borderless">
                                    <td class="line"><?= mb_strtoupper(trans('RESOURCE')); ?></td>
                                    <td class="line"><?= mb_strtoupper(trans('AREA')); ?></td>
                                    <td class="line"><?= mb_strtoupper(trans('COL_AMOUNT')); ?></td>
                                </tr>
                            </thead>
                            <tbody>
                                <?php
                                $data1 = [];
                                $data2 = [];
                                
                                $total = 0;
                                foreach ($resultado2->fetchall() as $row) {
                                    ?>
                                    <tr>
                                        <td class="line"><?= $row['tipo']; ?></td>
                                        <td class="line"><?= $row['area']; ?></td>
                                        <td class="line"><?= $row['quantidade']; ?></td>
                                    </tr>
                                    <?php
                                    $total += $row['quantidade'];
                                }
                                ?>
                            </tbody>
                            <tfoot>
                                <tr class="header table-borderless">
                                    <td></td>
                                    <td><?= trans('TOTAL'); ?></td>
                                    <td><?= $total; ?></td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>     

                    <?php
                        $resChart2 = $conn->prepare($sqlChart2);
                        $resChart2->execute($blockParams);
                        $linhasChart2 = $resChart2->rowCount();
                        foreach ($resChart2->fetchall() as $row) {
                            $dataChart2[] = $row;
                        }
                        $jsonChart2 = json_encode($dataChart2);
                    ?>
                    
                    <!-- Segundo gráfico -->
                    <div class="chart-container">
                        <canvas id="canvasChart2"></canvas>
                    </div>
            
                    <?php

                        $sqlParts['SELECT_COLUMNS'] = "SELECT 
                                            CONCAT(te.tipo_nome, ' ', f.fab_nome, ' ', mc.marc_nome) as tipo,
                                            p.problema AS problema, 
                                            SUM(txr.amount) as quantidade ";

                        $sqlParts['GROUP_BY'] = "GROUP BY tipo, p.problema ";
                        
                        $sqlTable3 = $sqlParts['SELECT_COLUMNS'] . $sqlParts['FROM_COLUMNS'] . $sqlParts['WHERE_DEFAULT'] . $sqlParts['WHERE_CUSTOM'] . $sqlParts['GROUP_BY'] . $sqlParts['ORDER_BY'];


                        $sqlParts['SELECT_COLUMNS'] = "SELECT 
                                                p.problema as problema,
                                                SUM(txr.amount) as quantidade ";
                        $sqlParts['GROUP_BY'] = " GROUP BY p.problema ";

                        $sqlChart3 = $sqlParts['SELECT_COLUMNS'] . $sqlParts['FROM_COLUMNS'] . $sqlParts['WHERE_DEFAULT'] . $sqlParts['WHERE_CUSTOM'] . $sqlParts['GROUP_BY'] . $sqlParts['ORDER_BY'];

                        try {
                            $resultado = $conn->prepare($sqlTable3);
                            $resultado->execute($blockParams);
                            $linhasTable3 = $resultado->rowCount();

                            if ($linhasTable3) {
                                ?>
                                <!-- Terceira tabela  -->
                                <p><?= $titleAboutRange; ?><span class="px-2 new_search" style="float:right" ><?= trans('NEW_SEARCH'); ?></span></p>
                                <small class="text-muted"><?= $caption; ?></small>
                                <h5 class="my-4"><i class="fas fa-map-marker text-secondary"></i>&nbsp;<?= trans('TTL_GROUP_BY_ISSUES_TYPES'); ?></h5>
                                <div class="table-responsive">
                                    <table class="table table-striped table-bordered">
                                        <thead>
                                            <tr class="header table-borderless">
                                                <td class="line"><?= mb_strtoupper(trans('RESOURCE')); ?></td>
                                                <td class="line"><?= mb_strtoupper(trans('ISSUE_TYPE')); ?></td>
                                                <td class="line"><?= mb_strtoupper(trans('COL_AMOUNT')); ?></td>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php
                                            $data1 = [];
                                            $data2 = [];
                                            
                                            $total = 0;
                                            foreach ($resultado->fetchall() as $row) {
                                                ?>
                                                <tr>
                                                    <td class="line"><?= $row['tipo']; ?></td>
                                                    <td class="line"><?= $row['problema']; ?></td>
                                                    <td class="line"><?= $row['quantidade']; ?></td>
                                                </tr>
                                                <?php
                                                $total += $row['quantidade'];
                                            }
                                            ?>
                                        </tbody>
                                        <tfoot>
                                            <tr class="header table-borderless">
                                                <td></td>
                                                <td><?= trans('TOTAL'); ?></td>
                                                <td><?= $total; ?></td>
                                            </tr>
                                        </tfoot>
                                    </table>
                                </div>  
                                <?php
                                
                                    $resChart3 = $conn->prepare($sqlChart3);
                                    $resChart3->execute($blockParams);
                                    foreach ($resChart3->fetchall() as $row) {
                                        $dataChart3[] = $row;
                                    }
                                    $jsonChart3 = json_encode($dataChart3);

                                    ?>
                                        <!-- terceiro gráfico -->
                                        <div class="chart-container">
                                            <canvas id="canvasChart3"></canvas>
                                        </div>
                                    <?php



                                        $sqlParts['SELECT_COLUMNS'] = "SELECT 
                                            ac.cat_name as categoria, 
                                            SUM(txr.amount) as quantidade ";

                                        $sqlParts['GROUP_BY'] = "GROUP BY ac.cat_name ";
                                        
                                        $sqlTable4 = $sqlParts['SELECT_COLUMNS'] . $sqlParts['FROM_COLUMNS'] . $sqlParts['WHERE_DEFAULT'] . $sqlParts['WHERE_CUSTOM'] . $sqlParts['GROUP_BY'] . $sqlParts['ORDER_BY'];

                                        try {
                                            $resultado = $conn->prepare($sqlTable4);
                                            $resultado->execute($blockParams);
                                            $linhasTable4 = $resultado->rowCount();

                                            if ($linhasTable4) {
                                            ?>
                                                <p><?= $titleAboutRange; ?><span class="px-2 new_search" style="float:right" ><?= trans('NEW_SEARCH'); ?></span></p>
                                                <small class="text-muted"><?= $caption; ?></small>
                                                <h5 class="my-4"><i class="fas fa-map-marker text-secondary"></i>&nbsp;<?= trans('TTL_GROUP_BY_CATEGORIES'); ?></h5>

                                                <div class="table-responsive">
                                                    <table class="table table-striped table-bordered">
                                                        <!-- table-hover -->
                                                        <!-- <caption><?= $caption; ?></caption> -->
                                                        <thead>
                                                            <tr class="header table-borderless">
                                                                <td class="line"><?= mb_strtoupper(trans('CATEGORY')); ?></td>
                                                                <td class="line"><?= mb_strtoupper(trans('COL_AMOUNT')); ?></td>
                                                            </tr>
                                                        </thead>
                                                        <tbody>
                                                            <?php
                                                            $dataChart4 = [];
                                                            
                                                            $total = 0;
                                                            foreach ($resultado->fetchall() as $row) {
                                                                $dataChart4[] = $row;
                                                                ?>
                                                                <tr>
                                                                    <td class="line"><?= $row['categoria']; ?></td>
                                                                    <td class="line"><?= $row['quantidade']; ?></td>
                                                                </tr>
                                                                <?php
                                                                $total += $row['quantidade'];
                                                            }

                                                            $jsonChart4 = json_encode($dataChart4);
                                                            ?>
                                                        </tbody>
                                                        <tfoot>
                                                            <tr class="header table-borderless">
                                                                <td><?= trans('TOTAL'); ?></td>
                                                                <td><?= $total; ?></td>
                                                            </tr>
                                                        </tfoot>
                                                    </table>
                                                </div>
                                                <div class="chart-container">
                                                    <canvas id="canvasChart4"></canvas>
                                                </div>

                                            <?php
                                            }
                                        } 
                                        catch (\Exception $e) {
                                            $linhasTable4 = 0;
                                            logDatabaseError($e, __METHOD__);
                                            $data = [];
                                            $data['success'] = false;
                                            $data['message'] = trans('SOME_ERROR_DONT_PROCEED');
                                            echo message('danger', 'Ooops!', $data['message'], '');
                                            echo json_encode($data);
                                            return;
                                        }
                            }
                        } catch (\Exception $e) {
                            $linhasTable3 = 0;
                            logDatabaseError($e, __METHOD__);
                            $data = [];
                            $data['success'] = false;
                            $data['message'] = trans('SOME_ERROR_DONT_PROCEED');
                            echo message('danger', 'Ooops!', $data['message'], '');
                            echo json_encode($data);
                            return;
                        }
                }

            } catch (\Exception $e) {
                $linhasTable2 = 0;
                logDatabaseError($e, __METHOD__);
                $data = [];
                $data['success'] = false;
                $data['message'] = trans('SOME_ERROR_DONT_PROCEED');
                echo message('danger', 'Ooops!', $data['message'], '');
                echo json_encode($data);
                return;
            }



                    

                
            
        }
        ?>
    </div>
    <script src="../../includes/javascript/funcoes-3.0.js"></script>
    <script src="../../includes/components/jquery/jquery.js"></script>
    <script src="../../includes/components/jquery/datetimepicker/build/jquery.datetimepicker.full.min.js"></script>
    <script src="../../includes/components/bootstrap/js/bootstrap.bundle.js"></script>
	<script type="text/javascript" charset="utf8" src="../../includes/components/datatables/datatables.js"></script>

    <script type="text/javascript" src="../../includes/components/chartjs/dist/Chart.min.js"></script>
    <script type="text/javascript" src="../../includes/components/chartjs/chartjs-plugin-colorschemes/dist/chartjs-plugin-colorschemes.js"></script>
    <script type="text/javascript" src="../../includes/components/chartjs/chartjs-plugin-datalabels/chartjs-plugin-datalabels.min.js"></script>
    <script src="../../includes/components/bootstrap-select/dist/js/bootstrap-select.min.js"></script>

    <script type='text/javascript'>
        $(function() {
            $.ajaxSetup({
                headers: {
                    'X-CSRF-Token': '<?= $_SESSION['csrf_token_ajax'] ?? '' ?>'
                }
            });
            $.fn.selectpicker.Constructor.BootstrapVersion = '4';
            $('.bs-select').selectpicker({
                /* placeholder */
                title: "<?= trans('ANY_OR_EMPTY', '', 1); ?>",
                liveSearch: true,
                liveSearchNormalize: true,
                liveSearchPlaceholder: "<?= trans('BT_SEARCH', '', 1); ?>",
                noneResultsText: "<?= trans('NO_RECORDS_FOUND', '', 1); ?> {0}",
                style: "",
                styleBase: "form-control ",
            });
            $('.bs-select-sel-any').selectpicker({
                /* placeholder */
                title: "<?= trans('OCO_SEL_ANY', '', 1); ?>",
                liveSearch: true,
                liveSearchNormalize: true,
                showSubtext: true,
                liveSearchPlaceholder: "<?= trans('BT_SEARCH', '', 1); ?>",
                noneResultsText: "<?= trans('NO_RECORDS_FOUND', '', 1); ?> {0}",
                style: "",
                styleBase: "form-control ",
            });

            $('.table').DataTable({
				paging: true,
				deferRender: true,
                // columnDefs: [{
				// 	searchable: false,
				// 	orderable: false,
				// 	targets: ['slas']
				// }],
				language: <?= file_get_contents('../../includes/components/datatables/datatables.pt-br.json'); ?>
			});

            loadUnits();
            $("#client").on('change', function() {
				loadUnits();
			});

            $('.new_search').css('cursor', 'pointer').on('click', function(){
                var baseDir = '<?= htmlspecialchars($_SERVER['SCRIPT_NAME'], ENT_QUOTES, 'UTF-8'); ?>';
                var url = new URL(baseDir, window.location.origin);

                window.location.href = url.href;
            });
            /* Idioma global para os calendários */
            $.datetimepicker.setLocale('pt-BR');
            
            /* Calendários de início e fim do período */
            $('#d_ini').datetimepicker({
                format: 'd/m/Y',
                onShow: function(ct) {
                    this.setOptions({
                        maxDate: $('#d_fim').datetimepicker('getValue')
                    })
                },
                timepicker: false
            });
            $('#d_fim').datetimepicker({
                format: 'd/m/Y',
                onShow: function(ct) {
                    this.setOptions({
                        minDate: $('#d_ini').datetimepicker('getValue')
                    })
                },
                timepicker: false
            });

            $('#idSubmit').on('click', function() {
                $('.loading').show();
            });

            if (<?= $jsonChart1 ?> != 0) {
                showChart1('canvasChart1');
            }
            if (<?= $jsonChart2 ?> != 0) {
                showChart2('canvasChart2');
            }
            if (<?= $jsonChart3 ?> != 0) {
                showChart3('canvasChart3');
            }
            if (<?= $jsonChart4 ?> != 0) {
                showChart4('canvasChart4');
            }

        });


        function loadUnits(targetId = 'units') {

            var loading = $(".loading");
            $(document).ajaxStart(function() {
                loading.show();
            });
            $(document).ajaxStop(function() {
                loading.hide();
            });

            $.ajax({
                url: '../../ocomon/geral/get_units_by_client.php',
                method: 'POST',
                dataType: 'json',
                data: {
                    client: $("#client").val()
                },
            }).done(function(data) {
                $('#' + targetId).empty();
                $.each(data, function(key, data) {
                    $('#' + targetId).append('<option value="' + data.inst_cod + '">' + data.inst_nome + '</option>');
                });

                $('#' + targetId).selectpicker('refresh');
                if ($('#session_units').val() != '') {
                    // $('#' + targetId).selectpicker('val', $('#session_units').val());
                    // $('#' + targetId).selectpicker('refresh');
                }
            });
        }


        function showChart1(canvasID) {
            var ctx = $('#' + canvasID);
            var dataFromPHP = <?= $jsonChart1; ?>

            var labels = []; // X Axis Label
            var total = []; // Value and Y Axis basis

            for (var i in dataFromPHP) {
                // console.log(dataFromPHP[i]);
                // labels.push(dataFromPHP[i].operador);
                labels.push(dataFromPHP[i].tipo);
                total.push(dataFromPHP[i].quantidade);
            }

            var myChart = new Chart(ctx, {
                type: 'doughnut',
                data: {
                    labels: labels,
                    datasets: [{
                        label: '<?= trans('total','',1); ?>',
                        data: total,
                        // backgroundColor: [
                        //     'rgba(255, 99, 132, 0.2)',
                        //     'rgba(54, 162, 235, 0.2)',
                        //     'rgba(255, 206, 86, 0.2)',
                        //     'rgba(75, 192, 192, 0.2)',
                        //     'rgba(153, 102, 255, 0.2)',
                        //     'rgba(255, 159, 64, 0.2)'
                        // ],
                        // borderColor: [
                        //     'rgba(255, 99, 132, 1)',
                        //     'rgba(54, 162, 235, 1)',
                        //     'rgba(255, 206, 86, 1)',
                        //     'rgba(75, 192, 192, 1)',
                        //     'rgba(153, 102, 255, 1)',
                        //     'rgba(255, 159, 64, 1)'
                        // ],
                        borderWidth: 2
                    }]
                },
                options: {
                    responsive: true,
                    title: {
                        display: true,
                        text: '<?= trans('TTL_GROUP_BY_RESOURCES','',1); ?>',
                    },
                    scales: {
                        yAxes: [{
                            display: false,
                            ticks: {
                                beginAtZero: true
                            }
                        }]
                    },
                    plugins: {
                        colorschemes: {
                            scheme: 'brewer.Paired12'
                        },
                        datalabels: {
                            display: function(context) {
                                return context.dataset.data[context.dataIndex] >= 1; // or !== 0 or ...
                            },
                            formatter: (value, ctx) => {
                                let sum = ctx.dataset._meta[0].total;
                                let percentage = (value * 100 / sum).toFixed(2) + "%";
                                return percentage;
                            }
                        },
                    },
                }
            });
        }

        function showChart2(canvasID) {
            var ctx2 = $('#' + canvasID);
            var dataFromPHP2 = <?= $jsonChart2; ?>

            var labels = []; // X Axis Label
            var total = []; // Value and Y Axis basis

            for (var i in dataFromPHP2) {
                // console.log(dataFromPHP2[i]);
                // labels.push(dataFromPHP2[i].operador);
                labels.push(dataFromPHP2[i].area);
                total.push(dataFromPHP2[i].quantidade);
            }

            var myChart2 = new Chart(ctx2, {
                type: 'doughnut',
                data: {
                    labels: labels,
                    datasets: [{
                        label: '<?= trans('total','',1); ?>',
                        data: total,
                        borderWidth: 2
                    }]
                },
                options: {
                    responsive: true,
                    title: {
                        display: true,
                        text: '<?= trans('TTL_GROUP_BY_AREAS','',1); ?>',
                    },
                    scales: {
                        yAxes: [{
                            display: false,
                            ticks: {
                                beginAtZero: true
                            }
                        }]
                    },
                    plugins: {
                        colorschemes: {
                            scheme: 'brewer.Paired12'
                        },
                        datalabels: {
                            display: function(context) {
                                return context.dataset.data[context.dataIndex] >= 1; // or !== 0 or ...
                            },
                            formatter: (value, ctx2) => {
                                let sum = ctx2.dataset._meta[1].total;
                                let percentage = (value * 100 / sum).toFixed(2) + "%";
                                return percentage;
                            }
                        },
                    },
                }
            });
        }

        function showChart3(canvasID) {
            var ctx2 = $('#' + canvasID);
            var dataFromPHP3 = <?= $jsonChart3; ?>

            var labels = []; // X Axis Label
            var total = []; // Value and Y Axis basis

            for (var i in dataFromPHP3) {
                // console.log(dataFromPHP3[i]);
                // labels.push(dataFromPHP3[i].operador);
                labels.push(dataFromPHP3[i].problema);
                total.push(dataFromPHP3[i].quantidade);
            }

            var myChart2 = new Chart(ctx2, {
                type: 'doughnut',
                data: {
                    labels: labels,
                    datasets: [{
                        label: '<?= trans('total','',1); ?>',
                        data: total,
                        borderWidth: 2
                    }]
                },
                options: {
                    responsive: true,
                    title: {
                        display: true,
                        text: '<?= trans('TTL_GROUP_BY_ISSUES_TYPES','',1); ?>',
                    },
                    scales: {
                        yAxes: [{
                            display: false,
                            ticks: {
                                beginAtZero: true
                            }
                        }]
                    },
                    plugins: {
                        colorschemes: {
                            scheme: 'brewer.Paired12'
                        },
                        datalabels: {
                            display: function(context) {
                                return context.dataset.data[context.dataIndex] >= 1; // or !== 0 or ...
                            },
                            formatter: (value, ctx2) => {
                                let sum = ctx2.dataset._meta[2].total;
                                let percentage = (value * 100 / sum).toFixed(2) + "%";
                                return percentage;
                            }
                        },
                    },
                }
            });
        }

        function showChart4(canvasID) {
            var ctx2 = $('#' + canvasID);
            var dataFromPHP3 = <?= $jsonChart4; ?>

            var labels = []; // X Axis Label
            var total = []; // Value and Y Axis basis

            for (var i in dataFromPHP3) {
                // console.log(dataFromPHP3[i]);
                // labels.push(dataFromPHP3[i].operador);
                labels.push(dataFromPHP3[i].categoria);
                total.push(dataFromPHP3[i].quantidade);
            }

            var myChart2 = new Chart(ctx2, {
                type: 'doughnut',
                data: {
                    labels: labels,
                    datasets: [{
                        label: '<?= trans('total','',1); ?>',
                        data: total,
                        borderWidth: 2
                    }]
                },
                options: {
                    responsive: true,
                    title: {
                        display: true,
                        text: '<?= trans('TTL_GROUP_BY_CATEGORIES','',1); ?>',
                    },
                    scales: {
                        yAxes: [{
                            display: false,
                            ticks: {
                                beginAtZero: true
                            }
                        }]
                    },
                    plugins: {
                        colorschemes: {
                            scheme: 'brewer.Paired12'
                        },
                        datalabels: {
                            display: function(context) {
                                return context.dataset.data[context.dataIndex] >= 1; // or !== 0 or ...
                            },
                            formatter: (value, ctx2) => {
                                let sum = ctx2.dataset._meta[3].total;
                                let percentage = (value * 100 / sum).toFixed(2) + "%";
                                return percentage;
                            }
                        },
                    },
                }
            });
        }
    </script>
</body>

</html>