<?php 
 /*                        Copyright 2026 Flávio Ribeiro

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
  */require_once  __DIR__ . "/" . "../../includes/safe_session.php";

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


?>
<!DOCTYPE html>
<html lang="pt-BR">

<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1.0">
	<link rel="stylesheet" type="text/css" href="../../includes/css/estilos.css" />
	<link rel="stylesheet" type="text/css" href="../../includes/css/switch_radio.css" />
	<link rel="stylesheet" type="text/css" href="../../includes/components/bootstrap/custom.css" />
	<link rel="stylesheet" type="text/css" href="../../includes/components/fontawesome/css/all.min.css" />
	<link rel="stylesheet" type="text/css" href="../../includes/components/datatables/datatables.min.css" />
    <link rel="stylesheet" type="text/css" href="../../includes/css/my_datatables.css" />
	<link rel="stylesheet" type="text/css" href="../../includes/css/estilos_custom.css" />

	<title><?= APP_NAME; ?>&nbsp;<?= VERSAO; ?></title>
</head>

<body>
    
	<div class="container">
		<div id="idLoad" class="loading" style="display:none"></div>
	</div>

	<div id="divResult"></div>


	<div class="container-fluid">
		<h4 class="my-4"><i class="fas fa-door-closed text-secondary"></i>&nbsp;<?= trans('PREVIOUS_LOCATIONS'); ?></h4>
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


$terms = "";
$type = treatArrayKeyValue($_POST, 'type', 'int');
$department = treatArrayKeyValue($_POST, 'department', 'int');

if (empty($department)) {
    $data = [];
    $data['success'] = false; 
    $data['message'] = trans('SOME_ERROR_DONT_PROCEED');
    echo json_encode($data);
    return false;
}

$params = [];
if (!empty($type)) {
    $terms .= " AND t.tipo_cod = ? ";
    $params = [...$params, $type];
}


$allowedUnits = [];
if (!empty($_SESSION['s_allowed_units'])) {
    $hasLimitationByAllowedClients = true;

    $allowedUnits = explode(",", $_SESSION['s_allowed_units']);
    $placeholdersUnits = implode(',', array_fill(0, count($allowedUnits), '?'));
    $terms .= " AND c.comp_inst IN ({$placeholdersUnits}) ";

    $params = [...$params, ...$allowedUnits];
}

$query = "SELECT 
            c.comp_inv AS etiqueta, c.comp_inst AS instituicao, c.comp_local AS tipo_local, 
 			i.inst_nome AS instituicao_nome, c.comp_tipo_equip AS tipo, t.tipo_nome AS equipamento, 
			l.local AS locais, l.loc_id as local_cod, m.marc_nome as modelo, m.marc_cod as tipo_marca, 
            f.fab_nome as fabricante, f.fab_cod as tipo_fab, s.situac_cod as situac_cod, 
			h.hist_data AS DATA , 
            extract(DAY FROM hist_data ) AS DIA, 
			extract(MONTH FROM hist_data ) AS MES, 
            extract( year FROM hist_data ) AS ANO 
			
            FROM equipamentos AS c, instituicao AS i, localizacao AS l, historico AS h,
			tipo_equip AS t, marcas_comp as m, fabricantes as f, situacao as s

			WHERE
			c.comp_inv = h.hist_inv AND c.comp_inst = h.hist_inst AND c.comp_fab = f.fab_cod 
            AND h.hist_local = l.loc_id AND h.hist_inv = c.comp_inv  AND i.inst_cod = h.hist_inst 
            AND c.comp_tipo_equip = t.tipo_cod AND m.marc_cod = c.comp_marca AND c.comp_situac = s.situac_cod
            AND c.comp_local <> h.hist_local AND h.hist_local = ? 
            {$terms} 
            GROUP BY etiqueta, instituicao, tipo_local, instituicao_nome, tipo, 
            equipamento, locais, local_cod, modelo, tipo_marca, fabricante, tipo_fab, situac_cod, DATA, DIA, MES, ANO 
            ORDER BY equipamento, etiqueta
		";



$blockParams = [];
$blockParams[] = $department;
$blockParams = [...$blockParams, ...$params];

$resultado = $conn->prepare($query);
$resultado->execute($blockParams);
$resultado2 = $conn->prepare($query);
$resultado2->execute($blockParams);
$linhas = $resultado->rowCount();

if (!$linhas) {
    $_SESSION['flash'] = message('info', 'Ooops!', trans('MSG_NOT_FOUND_REG_EQUIP'), '', '');
    redirect('search_by_previous_location.php');
    return;
}
$row = $resultado->fetch();

?>
    <h6><?= trans('FIELD_TYPE_EQUIP'); ?>: <?= (!empty($type) ? $row['equipamento'] : trans('OCO_SEL_ANY')); ?></h6>
    <h6><?= trans('DEPARTMENT'); ?>: <?= $row['locais']; ?></h6>

    <table id="table_lists" class="stripe hover order-column row-border" border="0" cellspacing="0" width="100%">

        <thead>
            <tr class="header">
                <td class="line col_model"><?= trans('ASSET_TAG'); ?></td>
                <td class="line col_model"><?= trans('COL_UNIT'); ?></td>
                <td class="line col_model"><?= trans('COL_TYPE'); ?></td>
                <td class="line col_model"><?= trans('COL_MODEL'); ?></td>
                <td class="line col_model"><?= trans('COL_CURRENT_LOCAL'); ?></td>
                <td class="line col_button"><?= trans('MNL_CON_HIST'); ?></td>
            </tr>
        </thead>
        <tbody>
<?php

    $i = 1;
    foreach ($resultado2->fetchall() as $row) {
        $currentLocation = $row['tipo_local'];
		$queryB = "SELECT l.local AS loc_atual FROM localizacao AS l WHERE l.loc_id = :currentLocation ";
		$resultadoB = $conn->prepare($queryB);
        $resultadoB->execute(['currentLocation' => $currentLocation]);
		$rowB = $resultadoB->fetch();
        ?>
        <tr>
            <td class="line"><?= $row['etiqueta']; ?></td>
            <td class="line"><?= $row['instituicao_nome']; ?></td>
            <td class="line"><?= $row['equipamento']; ?></td>
            <td class="line"><?= $row['fabricante'] ." ". $row['modelo']; ?></td>
            <td class="line"><?= $rowB['loc_atual']; ?></td>
            <td class="line"><button type="button" class="btn btn-info btn-sm" onclick="popupS('show_equipment_location_history.php?asset_unit=<?= $row['instituicao']; ?>&asset_tag=<?= $row['etiqueta']; ?>')"><?= trans('MNL_CON_HIST'); ?></button></td>
        </tr>
        <?php
        $i++;
    }
    ?>
    </tbody>
    </table>

    <div class="row w-100"></div><br/>
    <div class="row">
        <div class="col-md-10 d-none d-md-block"></div>
        <div class="col-12 col-md-2">
            <button type="reset" class="btn btn-secondary btn-block close-or-return"><?= trans('BT_RETURN'); ?></button>
        </div>
    </div>
    
    <?php




?>
    </div>

	<script src="../../includes/javascript/funcoes-3.0.js"></script>
    <script src="../../includes/components/jquery/jquery.js"></script>
    <script src="../../includes/components/jquery/plentz-jquery-maskmoney/dist/jquery.maskMoney.min.js"></script>
    <script src="../../includes/components/jquery/jquery.initialize.min.js"></script>
	<script src="../../includes/components/bootstrap/js/bootstrap.min.js"></script>
	<script type="text/javascript" charset="utf8" src="../../includes/components/datatables/datatables.js"></script>
    <script type="text/javascript">
    
    $(() => {
			$.ajaxSetup({
				headers: {
					'X-CSRF-Token': '<?= $_SESSION['csrf_token_ajax'] ?? '' ?>'
				}
			});        
        if ($('#table_lists').length > 0) {
            $('#table_lists').DataTable({
                paging: true,
                deferRender: true,
                columnDefs: [{
                        searchable: false,
                        orderable: false,
                        targets: ['col_button']
                    }],
                
                language: <?= file_get_contents('../../includes/components/datatables/datatables.pt-br.json'); ?>
            });
        }
        
        closeOrReturn ();

    });

    function closeOrReturn (jumps = 1) {
        buttonValue ();
        $('.close-or-return').on('click', function(){
            if (isPopup()) {
                window.close();
            } else {
                window.history.back(jumps);
            }
        });
    }

    function buttonValue () {
        if (isPopup()) {
            $('.close-or-return').text('<?= trans('BT_CLOSE'); ?>');
        }
    }


    </script>
</body>
</html>