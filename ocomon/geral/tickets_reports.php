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

function ordenaPorColunas(array $array, int $col): array
{
    ksort($array);
    $arrayIndexado = array();
    $i = 0;
    foreach ($array as $nome => $link) {
        $arrayIndexado[$i][$nome] = $link;
        $i++;
    }
    $tamanho = count($array); //quantidade de elementos do array
    $partlen = floor($tamanho / $col); //quantidade de elementos por coluna (ajustar o valor do resto da divisao)
    $resto = $tamanho % $col;
    $arrayLinha = array();
    $i = 0;
    $elemento = 1;
    $collumnIndex = 0;
    $cont = 0;
    $colunaX = array();

    for ($j = 0; $j < $col; $j++) {

        $colunaX[$j] = $partlen;

        if ($resto > 0) {
            $colunaX[$j] = $partlen + 1;
            $resto--;
        }
    }

    foreach ($arrayIndexado as $array2) {
        foreach ($array2 as $nome => $link) {
            $arrayLinha[$i][$nome] = $link;
            if ($elemento < $colunaX[$cont]) {
                $elemento++;
            } else {
                $elemento = 1;
                $collumnIndex++;
                $cont++;
                $i = $collumnIndex;
            }
            if ($elemento != 1) {
                $i += $col;
            }
        }
    }
    ksort($arrayLinha);
    return $arrayLinha;
}

$colunas = 3;
$listItem = array();
$itemIcon = array();

$listItem[trans('REP_PROB_AREA')] = "relatorio_problemas_areas.php";
$listItem[trans('DEPARTMENTS_MOST_ACTIVES')] = "relatorio_setores_areas.php";
$listItem[trans('TLT_REPORT_SLAS')] = "relatorio_slas_worktime.php";
$listItem[trans('TLT_REPORT_CALL_FOR_EQUIP')] = "chamados_x_etiqueta.php";
// $listItem[trans('TREATINGS_BY_TECHNITIAN')] = "relatorio_operadores_areas.php";
// $listItem[trans('TREATINGS_BY_TECHNITIAN')] = "report_workers.php";
$listItem[trans('TOP_10_CONTACTS')] = "relatorio_usuarios_areas.php";
$listItem[trans('TTL_REP_QTD_CALL_AREA_PERIOD')] = "relatorio_chamados_area.php";
$listItem[trans('TTL_REP_CALL_OPEN_USER_FINISH')] = "relatorio_usuario_final.php";
$listItem[trans('PROBLEM_TYPES_CATEGORIES')] = "relatorio_chamados_categorias.php";
$listItem[trans('TICKETS_BY_STATUS')] = "relatorio_chamados_status.php";
$listItem[trans('TAGGING_CLOUD_REPORT')] = "tagCloud.php";
$listItem[trans('REPORT_CLIENTS')] = "report_clients.php";
// $listItem[trans('CLOSURES_BY_TECHNITIAN')] = "report_main_workers.php";
$listItem[trans('REPORT_TICKETS_BY_RATE')] = "report_tickets_rates.php";
// $listItem[trans('TICKETS_IN_PERIOD')] = "report_tickets_holistic.php";
$listItem[trans('TTL_REP_QTD_CALL_AREA_PERIOD_PLUS')] = "relatorio_chamados_area_plus.php";
$listItem[trans('REPORT_BY_RESOURCES')] = "report_by_resources.php";
$listItem[trans('REPORT_STATUS_CHANGES')] = "report_status_changes.php";
$listItem[trans('TREATING_TIMES')] = "report_treating_times.php";


$itemIcon[trans('REP_PROB_AREA')] = "<i class='fas fa-exclamation-circle text-secondary'></i>";
$itemIcon[trans('DEPARTMENTS_MOST_ACTIVES')] = "<i class='fas fa-building text-secondary'></i>";
$itemIcon[trans('TLT_REPORT_SLAS')] = "<i class='fas fa-handshake text-secondary'></i>";
$itemIcon[trans('TLT_REPORT_CALL_FOR_EQUIP')] = "<i class='fas fa-barcode text-secondary'></i>";
// $itemIcon[trans('TREATINGS_BY_TECHNITIAN')] = "<i class='fas fa-user-md text-secondary'></i>";
$itemIcon[trans('TOP_10_CONTACTS')] = "<i class='fas fa-user-plus text-secondary'></i>";
$itemIcon[trans('TTL_REP_QTD_CALL_AREA_PERIOD')] = "<i class='fas fa-headset text-secondary'></i>";
$itemIcon[trans('TTL_REP_CALL_OPEN_USER_FINISH')] = "<i class='fas fa-user text-secondary'></i>";
$itemIcon[trans('PROBLEM_TYPES_CATEGORIES')] = "<i class='fas fa-tags text-secondary'></i>";
$itemIcon[trans('TICKETS_BY_STATUS')] = "<i class='fas fa-percentage text-secondary'></i>";
$itemIcon[trans('TAGGING_CLOUD_REPORT')] = "<i class='fas fa-hashtag text-secondary'></i>";
$itemIcon[trans('REPORT_CLIENTS')] = "<i class='fas fa-user-tie text-secondary'></i>";
// $itemIcon[trans('CLOSURES_BY_TECHNITIAN')] = "<i class='fas fa-user-md text-secondary'></i>";
$itemIcon[trans('REPORT_TICKETS_BY_RATE')] = "<i class='fas fa-star-half-alt text-secondary'></i>";
// $itemIcon[trans('TICKETS_IN_PERIOD')] = "<i class='fas fa-ticket-alt text-secondary'></i>";
$itemIcon[trans('TTL_REP_QTD_CALL_AREA_PERIOD_PLUS')] = "<i class='fas fa-ticket-alt text-secondary'></i>";
$itemIcon[trans('REPORT_BY_RESOURCES')] = "<i class='fas fa-plus-square text-secondary'></i>";
$itemIcon[trans('REPORT_STATUS_CHANGES')] = "<i class='fas fa-exchange-alt text-secondary'></i>";
$itemIcon[trans('TREATING_TIMES')] = "<i class='fas fa-user-clock text-secondary'></i>";



$listItem[trans('CUSTOM_FIELD_REPORT')] = "report_custom_fields.php";
$itemIcon[trans('CUSTOM_FIELD_REPORT')] = "<i class='fas fa-pencil-ruler text-secondary'></i>";

$listItem[trans('REPORT_TICKETS_TREATING_TIMES')] = "report_tickets_times.php";
$itemIcon[trans('REPORT_TICKETS_TREATING_TIMES')] = "<i class='fas fa-clock text-secondary'></i>";

$listItem[trans('REPORT_TREATINGS_AND_PARTICIPATIONS')] = "report_ultimate_treatings_by_operators.php";
$itemIcon[trans('REPORT_TREATINGS_AND_PARTICIPATIONS')] = "<i class='fas fa-user-md text-secondary'></i>";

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

    <title><?= APP_NAME; ?>&nbsp;<?= VERSAO; ?></title>
    <style>
        #loadSmartSearch {
            cursor: pointer;
        }
    </style>
</head>

<body>
    
    <div class="container">
        <div id="idLoad" class="loading" style="display:none"></div>
    </div>


    <div class="container-fluid">
        <h5 class="my-4"><i class="fas fa-chart-bar text-secondary"></i>&nbsp;<?= trans('GENERAL_REPORTS'); ?></h5>
        <h6 class="my-4"><?= trans('TLT_REPORTS_SOON'); ?>&nbsp;<span class="badge badge-secondary p-2" id="loadSmartSearch"><?= trans('TLT_HERE'); ?></span>&nbsp;<?= trans('TLT_REPORTS_SOON_2'); ?>.</h6>
        <div class="modal" id="modal" tabindex="-1" style="z-index:9001!important">
            <div class="modal-dialog modal-xl">
                <div class="modal-content">
                    <input type='hidden' id='fromModal' value='fromModal'>
                    <div id="divDetails">
                    </div>
                </div>
            </div>
        </div>

        <table class="table">
            <tr class="header">
                <td class="line" colspan="<?= $colunas; ?>"><?= trans('GENERAL_REPORTS'); ?></td>
            </tr>
            <?php
            $ctdTD = 1;
            $indCol = 0;
            ?>
            <tr>
            <?php
            $checked = "";
            $i = 0;
            $j = 0;

            $REP2 = array();
            $REP2 = ordenaPorColunas($listItem, $colunas);

            //EXIBICAO COM ORDENACAO DINAMICA
            foreach ($REP2 as $indice) {
                foreach ($indice as $key => $value) {

                    $class = (isImpar($j) ? 'lin_par' : 'lin_impar');

                    if ($ctdTD == 1) {
                        ?>
                        <tr class="<?= $class; ?>">
                        <?php
                        $j++;
                    }
                    print "<td class='line' colspan = '" . (($i + 1) == count($REP2) && ((count($REP2) - $j) != 0) ? count($REP2) - $j : '') . "'><span class='report-links' data-href='" . $value . "'>" . $itemIcon[$key] . "&nbsp;" . $key . "</span></TD>";

                    if ($ctdTD == $colunas) {
                        ?>
                        </tr>
                        <?php
                        $ctdTD = 1;
                    } else {
                        $ctdTD++;
                    }
                    $i++;
                }
            }
            ?>
            </tr>
        </table>
    </div>
    <script src="../../includes/javascript/funcoes-3.0.js"></script>
    <script src="../../includes/components/jquery/jquery.js"></script>
    <script src="../../includes/components/bootstrap/js/bootstrap.min.js"></script>
    <script type='text/javascript'>
        
        $(function() {
            $.ajaxSetup({
                headers: {
                    'X-CSRF-Token': '<?= $_SESSION['csrf_token_ajax'] ?? '' ?>'
                }
            });
            $('#loadSmartSearch').on('click', function(){
                redirect('smart_search_to_report.php');
            });

            $('.report-links').css('cursor', 'pointer').on('click', function(){
                var href = $(this).data('href');
                window.location.href = href;
            });

            

        });
        
        function redirect(url) {
            window.location.href = url;
        }

    </script>
</body>
</html>