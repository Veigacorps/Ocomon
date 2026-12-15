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
$auth = new AuthNew($_SESSION['s_logado'], $_SESSION['s_nivel'], 2, null, 'OR', 2);
$_SESSION['s_page_invmon'] = htmlspecialchars($_SERVER['PHP_SELF'], ENT_QUOTES, 'UTF-8');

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
    <link rel="stylesheet" type="text/css" href="../../includes/components/bootstrap/custom.css" />
    <link rel="stylesheet" type="text/css" href="../../includes/components/fontawesome/css/all.min.css" />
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

        #iframeLoad {
            border: 1px solid lightgray !important;
            overflow: scroll !important;
        }
    </style>

    <title><?= APP_NAME; ?>&nbsp;<?= VERSAO; ?></title>
</head>

<body>
    
    <div class="container">
        <div id="idLoad" class="loading" style="display:none"></div>
    </div>


    <div class="container-fluid">
        <h5 class="my-4"><i class="fas fa-clone text-secondary"></i>&nbsp;<?= trans('TTL_TOPTEN_CAD_SYSTEM'); ?></h5>
        <div class="modal" id="modal" tabindex="-1" style="z-index:9001!important">
            <div class="modal-dialog modal-xl">
                <div class="modal-content">
                    <div id="divDetails">
                    </div>
                </div>
            </div>
        </div>

        <div class="modal" id="modalIframe" tabindex="-1" style="z-index:9001!important">
            <div class="modal-dialog modal-xl">
                <div class="modal-content">
                    <div id="divDetails" style="position:relative">
                        <iframe id="iframeLoad"  frameborder="0" style="position:absolute;top:0px;width:95%;height:100vh;"></iframe>
                    </div>
                </div>
            </div>
        </div>

        <?php
        if (isset($_SESSION['flash']) && !empty($_SESSION['flash'])) {
            echo $_SESSION['flash'];
            $_SESSION['flash'] = '';
        }


            /**
             * Bloco de controle da visualização dos itens de inventário com base na configuração da área de atendimento
             */
            $params = [];
            $termsTotalAllowedUnits = "";
            $termsAllowedUnits = "";
            $filteredUnitsNames = "";


            $allowedUnits = [];
            $termsTotalStockAllowedUnits = "";
            $termsStockAllowedUnits = "";
            if (($_SESSION['s_nivel'] != 1) && !empty($_SESSION['s_allowed_units'])) {
                
                $allowedUnits = explode(",", $_SESSION['s_allowed_units']);
                $placeholdersUnits = implode(',', array_fill(0, count($allowedUnits), '?'));
                $params = [...$params, ...$allowedUnits];

                $termsTotalAllowedUnits = " AND comp_inst IN ({$placeholdersUnits}) ";
                $termsAllowedUnits = " AND C.comp_inst IN ({$placeholdersUnits}) ";

                $termsTotalStockAllowedUnits = " AND estoq_tag_inst IN ({$placeholdersUnits}) ";
                $termsStockAllowedUnits = " AND e.estoq_tag_inst IN ({$placeholdersUnits}) ";

                $arrayFilteredUnitsNames = getAreaAllowedUnitsNames($conn, $_SESSION['s_area']);
                foreach ($arrayFilteredUnitsNames as $filteredUnit) {
                    if (strlen((string)$filteredUnitsNames) > 0) {
                        $filteredUnitsNames .= ", ";
                    } else {
                        $filteredUnitsNames .= trans('FILTERED_BY_FOLLOW_UNITS') . ':&nbsp;';
                    }
                    $filteredUnitsNames .= $filteredUnit['inst_nome'] . '(' . $filteredUnit['nickname']. ')';
                }
            }
            /* Final do Bloco de controle de visualização */

        /** @var array $QRY */
        $sqlTotalCount = $QRY["total_equip"] . " WHERE comp_inst NOT IN (" . INST_TERCEIRA . ") {$termsTotalAllowedUnits}";
        $resTotalCount = $conn->query($sqlTotalCount);
        
        $total = $resTotalCount->fetch()['total'];
        if ($total == 0) {
            echo message('info', 'Ooops!', trans('NO_RECORDS_FOUND'), '', '', 1);
            return;
        }

        $terms = "";
        $query = "SELECT count(*) as Quantidade, count(*)*100/? as Percentual, 
                    T.tipo_nome AS Equipamento, T.tipo_cod AS tipo, F.fab_nome AS fabricante, 
                    M.marc_nome AS modelo, M.marc_cod AS modelo_cod 
                FROM equipamentos AS C, tipo_equip AS T, marcas_comp AS M, fabricantes AS F 
                WHERE 
                    C.comp_tipo_equip = T.tipo_cod AND C.comp_inst not in (" . INST_TERCEIRA . ") AND 
                    F.fab_cod = C.comp_fab AND C.comp_marca = M.marc_cod 
                    {$termsAllowedUnits}
                GROUP BY fabricante, modelo, modelo_cod, tipo, Equipamento
                ORDER BY Quantidade desc, Equipamento
                LIMIT 0,10
                ";

        $blockParams = [];
        $blockParams[] = $total;
        $blockParams = [...$blockParams, ...$params];

        $resultado = $conn->prepare($query);
        $resultado->execute($blockParams);
        $linhas = $resultado->rowCount();

        if ($linhas == 0) {
            echo message('info', '', trans('MSG_NO_DATA_IN_PERIOD'), '');
            return;
        } 

        $data = [];

        ?>
        <p class="small"><?= $filteredUnitsNames; ?></p>
        <div class="table-responsive">
            <table class="table table-striped table-bordered">
                <caption><?= trans('TTL_GENERAL_BOARD'); ?></caption>
                <thead>
                    <tr class="header table-borderless">
                        <td class="line"><?= trans('COL_RANKING'); ?></td>
                        <td class="line"><?= trans('COL_TYPE'); ?></td>
                        <td class="line"><?= trans('COL_MODEL'); ?></td>
                        <td class="line"><?= trans('COL_AMOUNT'); ?></td>
                        <td class="line"><?= trans('PERCENTAGE'); ?></td>
                    </tr>
                </thead>
                <tbody>
        <?php


        // $total = 0;
        $i = 1;
        foreach ($resultado->fetchall() as $row) {
            
            $data[] = $row;
            ?>
            <tr class=" table-borderless">
                <td class="line"><?= $i; ?>.º</td>
                <td class="line"><span class="asset-info" data-qstring="equip_type=<?= $row['tipo']; ?>&model=<?= $row['modelo_cod']; ?>&render_custom_fields=0"><?= $row['Equipamento'];?></span></td>
                <td class="line"><span class="asset-info" data-qstring="equip_type=<?= $row['tipo']; ?>&model=<?= $row['modelo_cod']; ?>&render_custom_fields=0"><?= $row['fabricante'] . " " . $row['modelo']?></span></td>
                <td class="line"><?= $row['Quantidade'];?></td>
                <td class="line"><?= round($row['Percentual'], 2);?>%</td>
            </tr>
            <?php
            $i++;
        }
        

        $json = json_encode($data);
        ?>
                    </tbody>
                    <tfoot>
                        <tr class="header table-borderless">
                            <td colspan="2">&nbsp;</td>
                            <td><?= trans('total'); ?></td>
                            <td colspan="2"><?= $total; ?></td>
                        </tr>
                    </tfoot>
                </tbody>
            </table>
        </div>



        <div class="chart-container">
            <canvas id="canvasChart1"></canvas>
        </div>
        <?php
        
        ?>
    </div>
    <script src="../../includes/javascript/funcoes-3.0.js"></script>
    <script src="../../includes/components/jquery/jquery.js"></script>
    <script src="../../includes/components/bootstrap/js/bootstrap.min.js"></script>
    <script type="text/javascript" src="../../includes/components/chartjs/dist/Chart.min.js"></script>
    <script type="text/javascript" src="../../includes/components/chartjs/chartjs-plugin-colorschemes/dist/chartjs-plugin-colorschemes.js"></script>
    <script type="text/javascript" src="../../includes/components/chartjs/chartjs-plugin-datalabels/chartjs-plugin-datalabels.min.js"></script>
    <script type='text/javascript'>
        $(function() {
            
            $.ajaxSetup({
                headers: {
                    'X-CSRF-Token': '<?= $_SESSION['csrf_token_ajax'] ?? '' ?>'
                }
            });
            $(".asset-info").addClass("pointer").on("click", function(){

                let qstring = $(this).attr("data-qstring");
                let location = '../../invmon/geral/get_assets_filtered_list.php?' + qstring;

				$("#iframeLoad").attr('src',location)
				$('#modalIframe').modal();
            });

            if (<?= $json ?> != 0) {
                showChart('canvasChart1');
            }

        });


        function showChart(canvasID) {
            var ctx = $('#' + canvasID);
            var dataFromPHP = <?= $json; ?>

            var labels = []; // X Axis Label
            var total = []; // Value and Y Axis basis

            for (var i in dataFromPHP) {
                // labels.push(dataFromPHP[i].Equipamento);
                labels.push(dataFromPHP[i].modelo);
                total.push(dataFromPHP[i].Quantidade);
            }

            var myChart = new Chart(ctx, {
                type: 'doughnut',
                data: {
                    labels: labels,
                    datasets: [{
                        // label: 'SLA de Resposta',
                        data: total,
                        
                        borderWidth: 2
                    }]
                },
                options: {
                    responsive: true,
                    title: {
                        display: true,
                        text: '<?= trans('TTL_TOPTEN_CAD_SYSTEM','',1)?>',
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
                            color: "#FFFFFF", 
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

    </script>
</body>

</html>