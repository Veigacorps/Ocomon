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
$sess_area = (isset($_SESSION['s_rep_filters']['area']) ? $_SESSION['s_rep_filters']['area'] : '-1');
$sess_d_ini = (isset($_SESSION['s_rep_filters']['d_ini']) ? $_SESSION['s_rep_filters']['d_ini'] : date('01/m/Y'));
$sess_d_fim = (isset($_SESSION['s_rep_filters']['d_fim']) ? $_SESSION['s_rep_filters']['d_fim'] : date('d/m/Y'));
$sess_state = (isset($_SESSION['s_rep_filters']['state']) ? $_SESSION['s_rep_filters']['state'] : 1);

$filter_areas = "";
$areas_names = "";
$limitedAreasValues = [];
$limitedAreasPlaceholders = [];
$sqlParams = [];
$queryParams = [];
$queryRulesParams = [];
$clausuleValues = [];

if (isAreasIsolated($conn) && $_SESSION['s_nivel'] != 1) {
    /* Visibilidade isolada entre áreas para usuários não admin */
    $u_areas = $_SESSION['s_uareas'];
    $limitedAreasValues = explode(",", $u_areas);
    $limitedAreasPlaceholders = createPlaceholders($limitedAreasValues);
    $filter_areas = " AND sis_id IN ({$limitedAreasPlaceholders}) ";

    $array_areas_names = getUserAreasNames($conn, $u_areas);

    foreach ($array_areas_names as $area_name) {
        if (strlen((string)$areas_names))
            $areas_names .= ", ";
        $areas_names .= $area_name;
    }
}

$json = 0;
$json2 = 0;
$json3 = 0;

?>
<!DOCTYPE html>
<html lang="pt-BR">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" type="text/css" href="../../includes/css/estilos.css" />
    <link rel="stylesheet" type="text/css" href="../../includes/components/jquery/datetimepicker/jquery.datetimepicker.css" />
    <link rel="stylesheet" type="text/css" href="../../includes/components/bootstrap/custom.css" />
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
    </style>

    <title><?= APP_NAME; ?>&nbsp;<?= VERSAO; ?></title>
</head>

<body>

    <div class="container">
        <div id="idLoad" class="loading" style="display:none"></div>
    </div>


    <div class="container">
        <h5 class="my-4"><i class="fas fa-barcode text-secondary"></i>&nbsp;<?= trans('TLT_REPORT_CALL_FOR_EQUIP'); ?></h5>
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

        if (!isset($_POST['action'])) {

        ?>
            <form method="post" action="<?= htmlspecialchars($_SERVER['PHP_SELF'], ENT_QUOTES, 'UTF-8'); ?>" id="form">
                <div class="form-group row my-4">


                    <label for="client" class="col-md-2 col-form-label col-form-label-sm text-md-right"><?= trans('CLIENT'); ?></label>
                    <div class="form-group col-md-10">
                        <select class="form-control bs-select" id="client" name="client">
                            <option value="" selected><?= trans('ALL'); ?></option>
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
                    
                    
                    
                    <label for="area" class="col-md-2 col-form-label col-form-label-sm text-md-right"><?= trans('RESPONSIBLE_AREA'); ?></label>
                    <div class="form-group col-md-10">
                        <select class="form-control bs-select" id="area" name="area">
                            <option value="-1"><?= trans('ALL'); ?></option>
                            <?php
                            $sql = "SELECT * FROM sistemas WHERE sis_atende = 1 {$filter_areas} AND sis_status NOT IN (0) ORDER BY sistema";
                            $res = $conn->prepare($sql);
                            $res->execute($limitedAreasValues);
                            foreach ($res->fetchAll() as $rowArea) {
                                print "<option value='" . $rowArea['sis_id'] . "'";
                                echo ($rowArea['sis_id'] == $sess_area ? ' selected' : '');
                                print ">" . $rowArea['sistema'] . "</option>";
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


                    <div class="row w-100"></div>
                    <div class="form-group col-md-8 d-none d-md-block">
                    </div>
                    <div class="form-group col-12 col-md-2 ">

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

            $countRecords = 0;
            $criteria = [];
            $placeholdersValues = [];
            $whereFilters = [];
            $selectItems = [];
            $fromItems = [];
            $whereItems = [];
            $groupItems = [];

            $hora_inicio = ' 00:00:00';
            $hora_fim = ' 23:59:59';

            $d_ini = treatArrayKeyValue($_POST, 'd_ini');
            $d_fim = treatArrayKeyValue($_POST, 'd_fim');

            if (empty($d_ini) || empty($d_fim)) {
                $_SESSION['flash'] = message('info', '', trans('MSG_ALERT_PERIOD'), '');
                redirect(htmlspecialchars($_SERVER['PHP_SELF'], ENT_QUOTES, 'UTF-8'));
                exit;
            }

            if (!isValidDate($d_ini) || !isValidDate($d_fim)) {
                $_SESSION['flash'] = message('info', '', trans('MSG_ALERT_PERIOD'), '');
                redirect(htmlspecialchars($_SERVER['PHP_SELF'], ENT_QUOTES, 'UTF-8'));
                exit;
            }

            $d_ini = dateDB($d_ini . $hora_inicio);
            $d_fim = dateDB($d_fim . $hora_fim);

            if ($d_ini > $d_fim) {
                $_SESSION['flash'] = message('info', '', trans('MSG_COMPARE_DATE'), '');
                redirect(htmlspecialchars($_SERVER['PHP_SELF'], ENT_QUOTES, 'UTF-8'));
                exit;
            }

            $_SESSION['s_rep_filters']['d_ini'] = $_POST['d_ini'];
            $_SESSION['s_rep_filters']['d_fim'] = $_POST['d_fim'];

            $area = treatArrayKeyValue($_POST, 'area', 'int');
            if (!empty($limitedAreasValues) && !empty($area)) {
                if (!in_array($area, $limitedAreasValues)) {
                    $_SESSION['flash'] = message('danger', '', trans('SOME_ERROR_DONT_PROCEED'), '');
                    redirect(htmlspecialchars($_SERVER['PHP_SELF'], ENT_QUOTES, 'UTF-8'));
                    exit;
                }
            }

            $client = treatArrayKeyValue($_POST, 'client', 'int');
            $_SESSION['s_rep_filters']['client'] = $client;
            $_SESSION['s_rep_filters']['area'] = $area;
            
            $whereFilters[] = "O.data_fechamento >= ? ";
            $placeholdersValues[] = $d_ini;
            $whereFilters[] = "O.data_fechamento <= ? ";
            $placeholdersValues[] = $d_fim;
            

            $noneClient = trans('FILTERED_CLIENT') . ": " . trans('NONE_FILTER') . "&nbsp;&nbsp;";
            $clientName = "";
            if (!empty($client)) {
                $whereFilters[] = " O.client = ? ";
                $placeholdersValues[] = $client;
                $clientName = getClients($conn, $client)['nickname'];

                $criteria[] = trans('FILTERED_CLIENT') . ": {$clientName}";
            }
            
            $selectItems['to_table'] = "
                SELECT 
                    count(*) AS total, 
                    I.inst_nome as instituicao, 
                    I.inst_cod as inst_cod, 
                    O.equipamento as etiqueta, 
                    S.sistema as area, 
                    L.local as local 
            ";

            $selectItems['to_chart_1'] = "
                SELECT count(*) AS total, 
                    I.inst_nome as instituicao,  
                    O.equipamento as etiqueta
            ";

            $selectItems['to_chart_2'] = "
                SELECT count(*) AS total, 
                L.local as local
            ";

            $fromItems[] = "
                FROM 
                    ocorrencias AS O, 
                    instituicao as I, 
                    sistemas as S, 
                    localizacao as L, 
                    status as ST
            ";

            $whereItems[] = "
                WHERE 
                    (
                        O.instituicao IS NOT NULL OR O.instituicao NOT IN (0)
                    ) 
                    AND 
                    (
                        equipamento IS NOT NULL OR equipamento <> '0'
                    )
                    AND O.status = ST.stat_id 
                    AND ST.stat_ignored <> 1 
                    AND O.instituicao = I.inst_cod 
                    AND S.sis_id = O.sistema 
                    AND L.loc_id = O.local
            ";

            $groupItems['to_table'] = "
                GROUP BY inst_nome, inst_cod, local, equipamento, area 
                ORDER BY inst_nome, equipamento, total DESC
            ";
            $groupItems['to_chart_1'] = "
                GROUP BY inst_nome, equipamento 
                ORDER BY inst_nome, equipamento, total DESC
            ";
            $groupItems['to_chart_2'] = "
                GROUP BY local 
                ORDER BY total DESC
            ";


            if (!empty($filter_areas)) {
                /* Nesse caso o usuário só pode filtrar por áreas que faça parte */
                if (!empty($area)) {
                    
                    $whereFilters[] = "O.sistema = ? ";
                    $placeholdersValues[] = $area;

                    $getAreaName = "SELECT sistema from sistemas where sis_id = :area ";
                    $res = $conn->prepare($getAreaName);
                    $res->bindValue(':area', $area);
                    $res->execute();
                    $areaName = $res->fetchColumn();

                    $criteria[] = trans('FILTERED_AREA') . ": {$areaName}";
                } else {

                    $whereFilters[] = "O.sistema IN ({$limitedAreasPlaceholders}) ";
                    // $placeholdersValues = array_merge($placeholdersValues, $limitedAreasValues);
                    $placeholdersValues = [...$placeholdersValues, ...$limitedAreasValues]; 

                    $criteria[] = trans('FILTERED_AREA') . ": [" . $areas_names . "]";
                }
            } elseif (!empty($area)) {

                $whereFilters[] = "O.sistema = ? ";
                $placeholdersValues[] = $area;


                $getAreaName = "SELECT sistema FROM sistemas WHERE sis_id = :area ";
                $res = $conn->prepare($getAreaName);
                $res->bindValue(':area', $area);
                $res->execute();
                $areaName = $res->fetchColumn();

                $criteria[] = trans('FILTERED_AREA') . ": " . $areaName;
            } else {
                $criteria[] = trans('FILTERED_AREA') . ": " . trans('NONE_FILTER');
            }

            $criteria[] = trans('ONLY_CLOSED_IN_THE_PERIOD');
            $criteriaText = implode(" | ", $criteria);

            $stringFilters = implode(" AND ", $whereFilters);
            $stringFilters = (!empty($stringFilters) ? " AND " . $stringFilters : "");
            
            $queryToTable = $selectItems['to_table'] . $fromItems[0] . $whereItems[0] . $stringFilters . $groupItems['to_table'];
            $queryToChart1 = $selectItems['to_chart_1'] . $fromItems[0] . $whereItems[0] . $stringFilters . $groupItems['to_chart_1'];
            $queryToChart2 = $selectItems['to_chart_2'] . $fromItems[0] . $whereItems[0] . $stringFilters . $groupItems['to_chart_2'];
            
            try {
                $resultChart1 = $conn->prepare($queryToChart1);
                $resultChart1->execute($placeholdersValues);
            } catch (PDOException $e) {
                logDatabaseError($e, __METHOD__);
                // pdoDebug(DEBUG_MODE, $e);
            }
            
            try {
                $resultChart2 = $conn->prepare($queryToChart2);
                $resultChart2->execute($placeholdersValues);
            } catch (PDOException $e) {
                logDatabaseError($e, __METHOD__);
                // pdoDebug(DEBUG_MODE, $e);
            }

            try {
                $resultTable = $conn->prepare($queryToTable);
                $resultTable->execute($placeholdersValues);
                $countRecords = $resultTable->rowCount();
            } catch (PDOException $e) {
                logDatabaseError($e, __METHOD__);
                // pdoDebug(DEBUG_MODE, $e);
            }
            
            


            if ($countRecords == 0) {
                $_SESSION['flash'] = message('info', '', trans('MSG_NO_DATA_IN_PERIOD'), '');

                /* Recarregar a página */
                redirect(htmlspecialchars($_SERVER['PHP_SELF'], ENT_QUOTES, 'UTF-8'));
                exit;
            } else {

            ?>
                <p><?= trans('TTL_PERIOD_FROM') . "&nbsp;" . dateScreen($d_ini, 1) . "&nbsp;" . trans('DATE_TO') . "&nbsp;" . dateScreen($d_fim, 1); ?></p>
                <div class="table-responsive">
                    <table class="table table-striped table-bordered">
                        <!-- table-hover -->
                        <caption><?= $criteriaText; ?><span class="px-2" style="float:right" id="new_search"><?= trans('NEW_SEARCH'); ?></span></caption>
                        <thead>
                            <tr class="header table-borderless">
                                <td class="line"><?= mb_strtoupper(trans('COL_UNIT')); ?></td>
                                <td class="line"><?= mb_strtoupper(trans('ASSET_TAG_TAG')); ?></td>
                                <td class="line"><?= mb_strtoupper(trans('FIELD_LOCALIZATION')); ?></td>
                                <td class="line"><?= mb_strtoupper(trans('COL_AMOUNT')); ?></td>
                                <td class="line"><?= mb_strtoupper(trans('AREA')); ?></td>

                            </tr>
                        </thead>
                        <tbody>
                            <?php
                            $data = [];
                            $data2 = [];
                            $data3 = [];

                            $total = 0;
                            foreach ($resultTable->fetchall() as $row) {
                            ?>
                                <tr>
                                    <td class="line"><?= $row['instituicao']; ?></td>
                                    <td class="line"><?= $row['etiqueta']; ?></td>
                                    <td class="line"><?= $row['local']; ?></td>
                                    <td class="line"><?= $row['total']; ?></td>
                                    <td class="line"><?= $row['area']; ?></td>
                                </tr>
                            <?php
                                $total += $row['total'];
                            }

                            foreach ($resultChart1->fetchall() as $rowDataChart) {
                                $data[] = $rowDataChart;
                            }
                            foreach ($resultChart2->fetchall() as $rowDataChart2) {
                                $data2[] = $rowDataChart2;
                            }

                            $json = json_encode($data);
                            $json2 = json_encode($data2);
                            ?>
                        </tbody>
                        <tfoot>
                            <tr class="header table-borderless">
                                <td colspan="3"><?= trans('TOTAL'); ?></td>
                                <td colspan="2"><?= $total; ?></td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
                <div class="chart-container">
                    <canvas id="canvasChart1"></canvas>
                </div>
                <div class="chart-container">
                    <canvas id="canvasChart2"></canvas>
                </div>

            <?php
            }
                
        }
        ?>
    </div>
    <script src="../../includes/javascript/funcoes-3.0.js"></script>
    <script src="../../includes/components/jquery/jquery.js"></script>
    <script src="../../includes/components/jquery/datetimepicker/build/jquery.datetimepicker.full.min.js"></script>
    <script src="../../includes/components/bootstrap/js/bootstrap.bundle.js"></script>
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
                title: "<?= trans('ALL', '', 1); ?>",
                liveSearch: true,
                liveSearchNormalize: true,
                liveSearchPlaceholder: "<?= trans('BT_SEARCH', '', 1); ?>",
                noneResultsText: "<?= trans('NO_RECORDS_FOUND', '', 1); ?> {0}",
                style: "",
                styleBase: "form-control ",
            });

            $('#new_search').css('cursor', 'pointer').on('click', function(){
                window.history.back();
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

            if (<?= $json ?> != 0) {
                showChart('canvasChart1');
                showChart2('canvasChart2');
                // showChart3('canvasChart3');
            }

        });


        function showChart(canvasID) {
            var ctx = $('#' + canvasID);
            var dataFromPHP = <?= $json; ?>

            var labels = []; // X Axis Label
            var total = []; // Value and Y Axis basis

            for (var i in dataFromPHP) {
                labels.push(dataFromPHP[i].instituicao + ' ' + dataFromPHP[i].etiqueta);
                total.push(dataFromPHP[i].total);
            }

            var myChart = new Chart(ctx, {
                type: 'doughnut',
                data: {
                    labels: labels,
                    datasets: [{
                        label: '<?= trans('total', '', 1); ?>',
                        data: total,
                        borderWidth: 2
                    }]
                },
                options: {
                    responsive: true,
                    title: {
                        display: true,
                        text: '<?= trans('TLT_REPORT_CALL_FOR_EQUIP', '', 1); ?>',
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
            var dataFromPHP2 = <?= $json2; ?>

            var labels = []; // X Axis Label
            var total = []; // Value and Y Axis basis

            for (var i in dataFromPHP2) {
                labels.push(dataFromPHP2[i].local);
                total.push(dataFromPHP2[i].total);
            }

            var myChart2 = new Chart(ctx2, {
                type: 'doughnut',
                data: {
                    labels: labels,
                    datasets: [{
                        label: '<?= trans('total', '', 1); ?>',
                        data: total,
                        borderWidth: 2
                    }]
                },
                options: {
                    responsive: true,
                    title: {
                        display: true,
                        text: '<?= trans('TICKETS_BY_DEPARTMENT', '', 1); ?>',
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
    </script>
</body>

</html>