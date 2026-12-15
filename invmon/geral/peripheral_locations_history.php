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

?>
<!DOCTYPE html>
<html lang="pt-BR">

<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1.0">
	<link rel="stylesheet" type="text/css" href="../../includes/css/estilos.css" />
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
		<h4 class="my-4"><i class="fas fa-photo-video text-secondary"></i>&nbsp;<?= trans('PERIPHERAL_LOCATIONS_HISTORY'); ?></h4>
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
        

        $peripheral_id = treatArrayKeyValue($_REQUEST, 'peripheral_id', 'int');
        if (empty($peripheral_id)) {
            echo message('danger', 'Ooops!', trans('SOME_ERROR_DONT_PROCEED'), '', '', 1);
            return;
        }

		$params = [];
		$params[] = $peripheral_id;
		$allowedUnits = [];
		$terms = "";
		if (!empty($_SESSION['s_allowed_units'])) {
			$allowedUnits = explode(",", $_SESSION['s_allowed_units']);
			$placeholderUnits = implode(",", array_fill(0, count($allowedUnits), "?"));
			$terms .= " AND h.hp_comp_inst IN ({$placeholderUnits}) ";

			$params = [...$params, ...$allowedUnits];
			
		}

        $query = "SELECT 
 			*, t.nome as tecnico 
		FROM 

			hist_pieces h 
			LEFT JOIN instituicao inst ON inst.inst_cod = h.hp_comp_inst 
			LEFT JOIN usuarios t ON t.user_id = h.hp_technician, 
			modelos_itens m left join fabricantes fab on mdit_manufacturer = fab.fab_cod, 
			estoque e, itens i, localizacao l, usuarios u 
		WHERE 
			h.hp_piece_id = e.estoq_cod AND 
			e.estoq_tipo = i.item_cod AND 
			m.mdit_cod = e.estoq_desc AND 
			m.mdit_tipo = i.item_cod AND 
			h.hp_piece_local = l.loc_id AND 
			h.hp_uid = u.user_id AND 
			h.hp_piece_id = ? 
			{$terms}
		ORDER BY h.hp_date DESC";
        
		$resultado = $conn->prepare($query);
		$resultado->execute($params);
		$resultado2 = $conn->prepare($query);
		$resultado2->execute($params);
		$registros = $resultado->rowCount();

		if ($registros) {
			$rowA = $resultado->fetch();
		}

		if ((!isset($_GET['action'])) && !isset($_POST['submit'])) {

		?>
			<!-- Modal delete -->
			<div class="modal fade" id="deleteModal" tabindex="-1" role="dialog" aria-labelledby="exampleModalLabel" aria-hidden="true">
				<div class="modal-dialog">
					<div class="modal-content">
						<div class="modal-header bg-light">
							<h5 class="modal-title" id="exampleModalLabel"><i class="fas fa-exclamation-triangle text-secondary"></i>&nbsp;<?= trans('REMOVE'); ?></h5>
							<button type="button" class="close" data-dismiss="modal" aria-label="Close">
								<span aria-hidden="true">&times;</span>
							</button>
						</div>
						<div class="modal-body">
							<?= trans('CONFIRM_REMOVE'); ?> <span class="j_param_id"></span>?
						</div>
						<div class="modal-footer bg-light">
							<button type="button" class="btn btn-secondary" data-dismiss="modal"><?= trans('BT_CANCEL'); ?></button>
							<button type="button" id="deleteButton" class="btn"><?= trans('BT_OK'); ?></button>
						</div>
					</div>
				</div>
            </div>
            

			<?php
			if ($registros == 0) {
				echo message('info', '', trans('NO_RECORDS_FOUND'), '', '', true);
			} else {

				$oldManufacturer = ($rowA['mdit_fabricante'] ? $rowA['mdit_fabricante'] . " " : "");
				$manufacturer = ($rowA['fab_nome'] ? $rowA['fab_nome'] . " " : "");

				?>
				
				<h6><?= trans('COL_TYPE'); ?>: <?= $rowA['item_nome'] ?></h6>
				<h6><?= trans('COL_MODEL'); ?>: <?= $manufacturer . $oldManufacturer . $rowA['mdit_desc']."&nbsp;".$rowA['mdit_desc_capacidade']."&nbsp;".$rowA['mdit_sufixo']; ?></h6>
				<h6><?= trans('SERIAL_NUMBER'); ?>: <?= $rowA['estoq_sn'] ?></h6><br/>
				<table id="table_lists" class="stripe hover order-column row-border" border="0" cellspacing="0" width="100%">

					<thead>
						<tr class="header">
							<td class="line issue_type"><?= trans('DEPARTMENT'); ?></td>
							<td class="line description"><?= trans('ASSOC_EQUIP_PIECES'); ?></td>
							<td class="line area"><?= trans('COL_MODIF_IN'); ?></td>
							<td class="line author"><?= trans('COL_MODIF_FOR'); ?></td>
						</tr>
					</thead>
					<tbody>
						<?php

						foreach ($resultado2->fetchall() as $row) {

						    ?>
							<tr>
								<td class="line"><?= $row['local']; ?></td>
								<td class="line"><?= $row['inst_nome']."&nbsp;".$row['hp_comp_inv']; ?></td>
								<td class="line" data-sort="<?= $row['hp_date']; ?>"><?= dateScreen($row['hp_date']); ?></td>
								<td class="line"><?= $row['nome']; ?></td>
							</tr>

						    <?php
						}
						?>
					</tbody>
				</table>
			<?php
			}
		}

		?>
	</div>

	<script src="../../includes/javascript/funcoes-3.0.js"></script>
    <script src="../../includes/components/jquery/jquery.js"></script>
	<script src="../../includes/components/bootstrap/js/bootstrap.min.js"></script>
	<script type="text/javascript" charset="utf8" src="../../includes/components/datatables/datatables.js"></script>
	<script type="text/javascript">
		$(function() {
			$.ajaxSetup({
				headers: {
					'X-CSRF-Token': '<?= $_SESSION['csrf_token_ajax'] ?? '' ?>'
				}
			});
			$('#table_lists').DataTable({
				paging: true,
				deferRender: true,
				order: [2, 'desc'],
				columnDefs: [{
					searchable: false,
					orderable: false,
					targets: ['editar', 'remover']
				}],
				language: <?= file_get_contents('../../includes/components/datatables/datatables.pt-br.json'); ?>
            });
            
            closeOrReturn ();



			$('#bt-cancel').on('click', function() {
                var baseDir = '<?= htmlspecialchars($_SERVER['SCRIPT_NAME'], ENT_QUOTES, 'UTF-8') ?>';
                var url = new URL(baseDir, window.location.origin);
                window.location.href = url.href;
            });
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