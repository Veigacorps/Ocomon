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

$isAdmin = $_SESSION['s_nivel'] == 1;

$showDeprecated = getConfigValue($conn, 'SHOW_DEPRECATED') ?? 0;

$_SESSION['s_page_invmon'] = htmlspecialchars($_SERVER['PHP_SELF'], ENT_QUOTES, 'UTF-8');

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
    // $coluna_size = 0;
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

    // foreach ($arrayIndexado as $indice => $array2) {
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
$itenBadge = array();

/* Links */
$listItem[trans('TOP_TEN_MODELS_RECORD')] = "show_top_ten_equipments_models.php";
$listItem[trans('TTL_QTD_EQUIP_CAD_FOR_LOCAL')] = "report_assets_by_department.php";

$listItem[trans('TTL_EQUIP_X_SITUAC')] = "report_assets_by_state.php";
$listItem[trans('TTL_ESTAT_CAD_EQUIP')] = "report_assets_general.php";
$listItem[trans('TTL_EQUIP_X_RECTORY')] = "report_assets_by_rectory.php";
$listItem[trans('TTL_EQUIP_X_DOMAIN')] = "report_assets_by_net_domain.php";
$listItem[trans('TTL_EXPIRAT_GUARANTEE')] = "show_expiring_warranties.php";
$listItem[trans('ASSETS_BY_ATTRIBUTE')] = "report_assets_by_attribute.php";
// $listItem[trans('ASSETS_BY_AGGREGATE')] = "report_assets_by_aggregate.php";


/* Icons */
$itemIcon[trans('TOP_TEN_MODELS_RECORD')] = "<i class='fas fa-clone text-secondary'></i>";
$itemIcon[trans('TTL_QTD_EQUIP_CAD_FOR_LOCAL')] = "<i class='fas fa-door-closed text-secondary'></i>";

if ($showDeprecated) {
    $listItem[trans('TTL_COMP_X_MEMORY')] = "show_equipments_by_memory.php";
    $listItem[trans('TTL_COMP_X_PROCESSOR')] = "show_equipments_by_processor.php";
    $listItem[trans('TTL_COMP_X_HD')] = "show_equipments_by_hdd.php";
    
    $itemIcon[trans('TTL_COMP_X_MEMORY')] = "<i class='fas fa-memory text-secondary'></i>";
    $itemIcon[trans('TTL_COMP_X_PROCESSOR')] = "<i class='fas fa-microchip text-secondary'></i>";
    $itemIcon[trans('TTL_COMP_X_HD')] = "<i class='fas fa-hdd text-secondary'></i>";

    $itemBadge[trans('TTL_COMP_X_MEMORY')] = '&nbsp;<span class="badge badge-warning text-small">' . trans('DEPRECATED') . '</span>';
    $itemBadge[trans('TTL_COMP_X_PROCESSOR')] = '&nbsp;<span class="badge badge-warning text-small">' . trans('DEPRECATED') . '</span>';
    $itemBadge[trans('TTL_COMP_X_HD')] = '&nbsp;<span class="badge badge-warning text-small">' . trans('DEPRECATED') . '</span>';
}

$itemIcon[trans('TTL_EQUIP_X_SITUAC')] = "<i class='fas fa-hashtag text-secondary'></i>";
$itemIcon[trans('TTL_ESTAT_CAD_EQUIP')] = "<i class='fas fa-qrcode text-secondary'></i>";
$itemIcon[trans('TTL_EQUIP_X_RECTORY')] = "<i class='fas fa-university text-secondary'></i>";
$itemIcon[trans('TTL_EQUIP_X_DOMAIN')] = "<i class='fas fa-network-wired text-secondary'></i>";
$itemIcon[trans('TTL_EXPIRAT_GUARANTEE')] = "<i class='fas fa-business-time text-secondary'></i>";
$itemIcon[trans('ASSETS_BY_ATTRIBUTE')] = "<i class='fas fa-ruler-combined text-secondary'></i>";
$itemIcon[trans('ASSETS_BY_AGGREGATE')] = "<i class='fas fa-puzzle-piece text-secondary'></i>";

/* Badges */
$itemBadge[trans('TOP_TEN_MODELS_RECORD')] = '';
$itemBadge[trans('TTL_QTD_EQUIP_CAD_FOR_LOCAL')] = '';

$itemBadge[trans('TTL_EQUIP_X_SITUAC')] = '';
$itemBadge[trans('TTL_ESTAT_CAD_EQUIP')] = '';
$itemBadge[trans('TTL_EQUIP_X_RECTORY')] = '';
$itemBadge[trans('TTL_EQUIP_X_DOMAIN')] = '';
$itemBadge[trans('TTL_EXPIRAT_GUARANTEE')] = '';
$itemBadge[trans('ASSETS_BY_ATTRIBUTE')] = '';
$itemBadge[trans('ASSETS_BY_AGGREGATE')] = '';


if ($isAdmin) {
    $listItem[trans('ASSETS_COST_BY_USER')] = "report_assets_cost_by_user.php";
    $itemIcon[trans('ASSETS_COST_BY_USER')] = "<i class='fas fa-hand-holding-usd text-secondary'></i>";
    $itemBadge[trans('ASSETS_COST_BY_USER')] = '';
}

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
                    print "<td class='line' colspan = '" . (($i + 1) == count($REP2) && ((count($REP2) - $j) != 0) ? count($REP2) - $j : '') . "'><a href='" . $value . "'>" . $itemIcon[$key] . "&nbsp;" . $key . "". $itemBadge[$key] ."</a></TD>";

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
                redirect('smart_search_inventory_to_report.php');
            });

        });
        
        function redirect(url) {
            window.location.href = url;
        }

        function checa_permissao(URL) {
            var admin = '<?php print $_SESSION['s_nivel']; ?>';
            var area_admin = '<?php print $_SESSION['s_area_admin'] ?>';
            if ((admin != 1) && (area_admin != 1)) {
                window.alert('Acesso Restrito!');
            } else
                redirect(URL);

            return false;
        }
    </script>
</body>
</html>