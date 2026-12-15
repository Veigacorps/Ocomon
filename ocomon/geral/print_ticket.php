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

$GLOBALACCESS = false;


require_once __DIR__ . "/" . "../../includes/classes/ConnectPDO.php";
require_once __DIR__ . "/" . "../../includes/functions/ticket_delegate_functions.php";

use includes\classes\AuthNew;
use includes\classes\ConnectPDO;

$conn = ConnectPDO::getInstance();

$allowTicketsDelegation = getConfigValue($conn, 'ALLOW_TICKETS_DELEGATION') ?? 0;


$numero = treatArrayKeyValue($_GET, 'numero', 'int');
if (empty($numero)) {
	exit;
}
$ticketData = getTicketData($conn, $numero);
if (empty($ticketData)) {
	exit;
}


/* Pode ser acessado para imprimir tickets globais - sem autenticação */
if (!isset($_SESSION['s_logado']) || empty($_SESSION['s_logado']) || $_SESSION['s_logado'] == 0) {

	if (!isset($numero) || !isset($_GET['id'])) {
		$_SESSION['session_expired'] = 1;
		echo "<script>top.window.location = '../../index.php'</script>";
		exit;
	} else {

		$id = $_GET['id'];
		$id = str_replace(" ", "+", $id);
		$id = noHtml($id);

		if (asEquals($id, getGlobalTicketId($conn, $numero))) {
			$GLOBALACCESS = true;
		} else {
			echo "<script>top.window.location = '../../login.php'</script>";
			exit();
		}
	}
}

if (!$GLOBALACCESS) {
	$auth = new AuthNew($_SESSION['s_logado'], $_SESSION['s_nivel'], 3, null, 'OR', 1);
}


$isAdmin = (isset($_SESSION['s_nivel']) && $_SESSION['s_nivel'] == 1) ? true : false;
$isDelegatedUser = false;
?>
<!DOCTYPE html>
<html lang="pt-BR">

<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1.0">
	<link rel="stylesheet" type="text/css" href="../../includes/css/invoice-print.css" />
	<link rel="stylesheet" type="text/css" href="../../includes/components/bootstrap/custom.css" />
	<link rel="stylesheet" type="text/css" href="../../includes/components/fontawesome/css/all.min.css" />
	<link rel="stylesheet" type="text/css" href="../../includes/components/bootstrap-select/dist/css/bootstrap-select.min.css" />
	<link rel="stylesheet" type="text/css" href="../../includes/css/my_bootstrap_select.css" />
	<link rel="stylesheet" type="text/css" href="../../includes/css/estilos_custom.css" />

	<style>
		body {
			font-size: 1.2rem !important;
		}

		.row {
			flex-wrap: nowrap !important;
		}

		.list-resources {
			/* list-style: none; */
            line-height: 1.5em;
			/* Margem */
			margin-left: 24px;			
        }
	</style>

	<title><?= APP_NAME; ?>&nbsp;<?= VERSAO; ?></title>
</head>



<?php

$main_worker = getTicketWorkers($conn, $numero, 1);
$aux_worker = getTicketWorkers($conn, $numero, 2);

$aux_workers = "";
if (!empty($aux_worker)) {
	foreach ($aux_worker as $worker) {
		if (strlen((string)$aux_workers)) $aux_workers .= ', ';
		$aux_workers .= $worker['nome'];
	}
}

$customFields = [];
$customFields = getTicketCustomFields($conn, $numero);

/* Tratando os field_ids - aplicando casting para string */
if (!empty($customFields['field_id'])) {
	foreach ($customFields as $key => $value) {
		$customFields[$key]['field_id'] = (string)$value['field_id'];
	}
}


/** @var array $QRY*/
$sql = $QRY["ocorrencias_full_ini"] . " WHERE numero = :numero ORDER BY numero";
try {
	$res = $conn->prepare($sql);
	$res->execute(array(':numero' => $numero));
} catch (\Exception $e) {
	logDatabaseError($e, __METHOD__);
	exit();
}

$row = $res->fetch();

$isRequester = $row['aberto_por_cod'] == (isset($_SESSION['s_uid']) ? $_SESSION['s_uid'] : 0);
if ($GLOBALACCESS) {
	$isRequester = true;
}

$isDelegatedUser = false;
if (isset($_SESSION['s_nivel']) && $_SESSION['s_nivel'] == 3) {
	$isDelegatedUser = ($_SESSION['s_nivel'] == 3 && isUserCoAuthorForTicket($conn, $_SESSION['s_uid'], $row['numero']) && $allowTicketsDelegation);
}

$isAreaAdmin = false;
if (isset($_SESSION['s_uid'])) {
	$managebleAreas = getManagedAreasByUser($conn, $_SESSION['s_uid']);
	$managebleAreas = array_column($managebleAreas, 'sis_id');
	$isAreaAdmin = in_array($row['aberto_por_area'], $managebleAreas);
}


/* Controle para evitar acesso ao chamado por usuarios operadores que não fazem parte da area do chamado */
if (!$isAdmin && !$isRequester && !$isAreaAdmin && !$isDelegatedUser) {
	$uareas = explode(',', $_SESSION['s_uareas']);
	if (!in_array($row['area_cod'], $uareas)) {
		?>
			<p class="p-3 m-4 text-center"></p>
		<?php
		echo message('danger', 'Ooops!', '<hr />'.trans('MSG_TICKET_NOT_ALLOWED_TO_BE_VIEWED'), '', '', true);
		exit;
	}
}

/* Tratamento para excluir os campos que não devem ser exibidos para o usuário final */
$hiddenCustomFields = [];
$profile_id = $row['profile_id'];
if ((isset($_SESSION['s_nivel']) && $_SESSION['s_nivel'] == 3) || $GLOBALACCESS) {
	/* Checagem se há campos que devem ser ocultos para usuários nível somente abertura */
	$hiddenCustomFields = ($profile_id ? explode(',',(string)getScreenInfo($conn, $profile_id)['cfields_user_hidden']) : []);
}

if (!empty($customFields['field_id'])) {
	foreach ($customFields as $key => $field) {
		if (!empty($hiddenCustomFields) && in_array($field['field_id'], $hiddenCustomFields)) {
			unset($customFields[$key]);
		}
	}
}



$sqlPriorityDesc = "SELECT * FROM prior_atend WHERE pr_cod = :pr_cod ";
$resPriority = $conn->prepare($sqlPriorityDesc);
$resPriority->execute(array(':pr_cod' => $row['oco_prior']));
$rowPriority = $resPriority->fetch();
$categories = "";
$issueDetails = (!empty($row['prob_cod'] && $row['prob_cod'] != '-1') ? getIssueDetailed($conn, $row['prob_cod'])[0] : []);
if ($issueDetails) {
	$catKeys = ["probt1_desc", "probt2_desc", "probt3_desc", "probt4_desc", "probt5_desc", "probt6_desc"];

	foreach ($catKeys as $catKey) {
		if (!empty($categories) && !empty($issueDetails[$catKey])) {
			$categories .= " | ";
		}
		$categories .= $issueDetails[$catKey];
	}
}


// Recursos do chamado
$resources = getResourcesFromTicket($conn, $row['numero']);
$resourcesList = '';
$resources_info = [];
if (!empty($resources)) {
	foreach ($resources as $resource) {
		$modelInfo = getAssetsModels($conn, $resource['model_id'], null, null, 1, ['t.tipo_nome']);
		
		$resources_info[$resource['model_id']]['model_id'][] = $resource['model_id'];
		$resources_info[$resource['model_id']]['modelo_full'][] = $modelInfo['tipo'] . ' ' . $modelInfo['fabricante'] . ' ' . $modelInfo['modelo'];
		$resources_info[$resource['model_id']]['categoria'][] = $modelInfo['cat_name'];
		$resources_info[$resource['model_id']]['amount'][] = $resource['amount'];
		$resources_info[$resource['model_id']]['unitary_price'][] = $resource['unitary_price'];
	}

	foreach ($resources_info as $key => $value) {
		$resources_info[$key]['model_id'] = implode(', ', $resources_info[$key]['model_id']);
		$resources_info[$key]['modelo_full'] = implode(', ', $resources_info[$key]['modelo_full']);
		$resources_info[$key]['categoria'] = implode(', ', $resources_info[$key]['categoria']);
		$resources_info[$key]['amount'] = implode(', ', $resources_info[$key]['amount']);
		$resources_info[$key]['unitary_price'] = implode(', ', $resources_info[$key]['unitary_price']);
	}

	$resources_info = arraySortByColumn($resources_info, 'modelo_full');

	/* Recursos do chamado em lista */
	if (!empty($resources_info)) {
		foreach ($resources_info as $resInfo) {
			$resourcesList .= '<li class="list-resources">' . $resInfo['modelo_full'] . ' (' . $resInfo['amount'] . ')</li>';
		}
	}
}
$defaultFields = [];
$defaultFields[0]['field_id'] = '1';
$defaultFields[0]['field_label'] = trans('OPENED_BY');
$defaultFields[0]['field_value'] = $row['aberto_por'];
$defaultFields[1]['field_id'] = '2';
$defaultFields[1]['field_label'] = trans('CONTACT');
$defaultFields[1]['field_value'] = $row['contato'];
$defaultFields[2]['field_id'] = '3';
$defaultFields[2]['field_label'] = trans('COL_PHONE');
$defaultFields[2]['field_value'] = $row['telefone'];
$defaultFields[3]['field_id'] = '4';
$defaultFields[3]['field_label'] = trans('DEPARTMENT');
$defaultFields[3]['field_value'] = $row['setor'];
$defaultFields[4]['field_id'] = '5';
$defaultFields[4]['field_label'] = trans('OCO_PRIORITY');
$defaultFields[4]['field_value'] = $rowPriority['pr_desc'];
$defaultFields[5]['field_id'] = '6';
$defaultFields[5]['field_label'] = trans('OPENING_DATE');
$defaultFields[5]['field_value'] = dateScreen($row['data_abertura']);
$defaultFields[6]['field_id'] = '7';
$defaultFields[6]['field_label'] = trans('ISSUE_TYPE');
$defaultFields[6]['field_value'] = $row['problema'];
$defaultFields[7]['field_id'] = '8';
$defaultFields[7]['field_label'] = trans('COL_CAT_PROB');
$defaultFields[7]['field_value'] = $categories;
$defaultFields[8]['field_id'] = '9';
$defaultFields[8]['field_label'] = trans('COL_UNIT');
$defaultFields[8]['field_value'] = $row['unidade'];
$defaultFields[9]['field_id'] = '10';
$defaultFields[9]['field_label'] = trans('FIELD_TAG_EQUIP');
$defaultFields[9]['field_value'] = $row['etiqueta'];
$defaultFields[10]['field_id'] = '11';
$defaultFields[10]['field_label'] = trans('IDX_AGENDAMENTO');
// $defaultFields[10]['field_value'] = dateScreen($row['oco_scheduled_to']);
$defaultFields[10]['field_value'] = dateScreen(getLastScheduledDate($conn, $numero));
$defaultFields[11]['field_id'] = '12';
$defaultFields[11]['field_label'] = trans('RESOURCES');
$defaultFields[11]['field_value'] = $resourcesList;


$sqlAssentamentos = "SELECT a.*, u.* 
						FROM assentamentos a, usuarios u 
						WHERE a.responsavel = u.user_id AND a.ocorrencia = :numero 
							AND a.asset_privated = 0 ORDER BY numero";
$resAssentamentos = $conn->prepare($sqlAssentamentos);
$resAssentamentos->bindParam(':numero', $row['numero']);
$resAssentamentos->execute();
$countAssentamentos = $resAssentamentos->rowCount();

?>

<body>

	<div class="container-fluid" id="toPrint">
		<div class="row ">
			<div class="col-sm-12 mt-md print-mainlogo"></div>
		</div>
		<div class="w-100"></div>
		<h5 class="my-4"><i class="fas fa-print text-secondary"></i>&nbsp;<?= trans('PRINT_TO_TREATING'); ?></h5>
		<div class="modal" id="modal" tabindex="-1" style="z-index:9001!important">
			<div class="modal-dialog modal-xl">
				<div class="modal-content">
					<div id="divDetails">
					</div>
				</div>
			</div>
		</div>

		<div class="row mb-4 d-print-none">
			<div class="col-sm-6 mt-md ">
				<select class="form-control" id="selDefaultFields" name="selDefaultFields[]" multiple="multiple">
					<?php
					foreach ($defaultFields as $field) {
						echo "<option value='" . $field['field_id'] . "' selected>" . $field['field_label'] . "</option>";
					}
					?>
				</select>
				<small class="form-text text-muted"><?= trans('DEFINE_FROM_DEFAULT_FIELDS_TO_PRINT'); ?></small>
			</div>

			<div class="col-sm-6 mt-md ">
				<select class="form-control" id="selCustomFields" name="selCustomFields[]" multiple="multiple">
					<?php
					if (count($customFields) > 0) {
						if (!array_key_exists('field_id', $customFields)) {
							/* O array não está vazio */
							foreach ($customFields as $field) {
								echo "<option value='" . $field['field_id'] . "'>" . $field['field_label'] . "</option>";
							}
						}
					}
					?>
				</select>
				<small class="form-text text-muted"><?= trans('DEFINE_FROM_CUSTOM_FIELDS_TO_PRINT'); ?></small>
			</div>
		</div>


		<div class="invoice">
			<header class="clearfix">
				<div class="row">
					<div class="col-sm-6 mt-md">
						<h2 class="h2 mt-none mb-sm text-dark text-bold"><?= trans('TICKET_NUMBER'); ?></h2>
						<h4 class="h4 m-none text-dark text-bold"><?= $row['numero']; ?></h4>
						<h4 class="h6 m-none text-dark text-bold"><?= $row['nickname']; ?></h4>
					</div>
					<div class="col-sm-6 text-right mt-md mb-md">
						<!-- mt-md mb-md -->
						<address class="ib mr-xlg">
							<?= trans('RESPONSIBLE_AREA'); ?>:&nbsp;<span class="text-dark"><?= $row['area']; ?></span>
							<br />
							<?php
							if (!empty($main_worker)) {
								echo trans('MAIN_WORKER');
							?>
								:&nbsp;<span class="text-dark"><?= $main_worker['nome']; ?></span>
								<br />
								<?php
								if (!empty($aux_worker)) {
									echo trans('AUX_WORKERS');
								?>
									:&nbsp;<span class="text-dark"><?= $aux_workers; ?></span>
									<br />
								<?php
								}
							} else {
								echo trans('FIELD_LAST_OPERATOR');
								?>
								:&nbsp;<span class="text-dark"><?= $row['nome']; ?></span>
								<br />
							<?php
							}
							?>

							<?= trans('COL_STATUS'); ?>:&nbsp;<span class="text-dark"><?= $row['chamado_status']; ?></span>
							<br />
							<?= trans('PRINTING_DATE'); ?>:&nbsp;<span class="text-dark"><?= dateScreen(date("Y-m-d H:i:s")); ?></span>
						</address>
					</div>
				</div>
			</header>

			<div id="default_section">
				<!-- Conteúdo via js -->
			</div>

			<div class="bill-to ">
				<div class="row">
					<div class="col-md-12">
						<div class="bill-to">
							<!-- <p class="h5 mb-xs text-dark text-semibold">To:</p> -->
							<address>
								<?= trans('DESCRIPTION'); ?>:&nbsp;<span class="text-dark"><?= $row['descricao']; ?></span>
							</address>
						</div>
					</div>
				</div>
			</div>


			<!-- Nova seção para campos customizados -->
			<div id="custom_section">
				<!-- Conteúdo via js -->
			</div>



			<div class="table-responsive">
				<table class="table invoice-items">
					<thead>
						<tr class="h6 text-dark">
							<th id="cell-desc" class="text-semibold"><?= trans('TICKET_ENTRY'); ?></th>
							<th id="cell-type" class="text-semibold"><?= trans('COL_TYPE'); ?></th>
							<th id="cell-id" class="text-semibold"><?= trans('DATE'); ?></th>
							<th id="cell-author" class=" text-semibold"><?= trans('AUTHOR'); ?></th>
						</tr>
					</thead>
					<tbody>

						<?php
						foreach ($resAssentamentos->fetchall() as $rowEntries) {
						?>
							<tr>
								<td><?= $rowEntries['assentamento']; ?></td>
								<td><?= getEntryType($rowEntries['tipo_assentamento']); ?></td>
								<td><?= dateScreen($rowEntries['created_at']); ?></td>
								<td><?= $rowEntries['nome']; ?></td>
							</tr>
						<?php
						}
						?>
					</tbody>
				</table>
			</div>

			<div class="table-responsive mt-5">
				<table class="table invoice-items">
					<thead>
						<tr class="h6 text-dark">
							<th class="text-semibold"><?= trans('OBSERVATIONS'); ?></th>
						</tr>
					</thead>
					<tbody>
						<tr>
							<td></td>
						</tr>
						<tr>
							<td></td>
						</tr>
						<tr>
							<td></td>
						</tr>
						<tr>
							<td></td>
						</tr>
						<tr>
							<td></td>
						</tr>
						<tr>
							<td></td>
						</tr>
					</tbody>
				</table>
			</div>

			<div class="table-responsive mt-5">
				<table class="table ">
					<!-- invoice-items -->
					<thead>
						<tr class="h6 text-dark">
							<th class="text-semibold"><?= trans('REQUESTER_SIGNATURE'); ?></th>
						</tr>
					</thead>
					<tbody>
						<tr>
							<td></td>
						</tr>
					</tbody>
				</table>
			</div>
			<div class="table-responsive mt-0">
				<table class="table invoice-items">
					<thead>
						<tr class="h6 text-dark">
							<th class="text-semibold"><?= trans('TECHNICIAN_SIGNATURE'); ?></th>
						</tr>
					</thead>
					<tbody>
						<tr>
							<td></td>
						</tr>
					</tbody>
				</table>
			</div>
		</div>
		<div class="container-fluid d-print-none mb-4">
			<div class="row justify-content-end">
				<!-- <div class="col-2"><button type="button" id="toPdf" class="btn btn-danger btn-block"><?= trans('FIELD_PRINT_OCCO'); ?></button></div> -->
				<div class="col-2"><button type="reset" class="btn btn-primary btn-block" onClick="window.print();"><?= trans('FIELD_PRINT_OCCO'); ?></button></div>
				<div class="col-2"><button type="reset" class="btn btn-secondary btn-block" onClick="parent.history.back();"><?= trans('BT_RETURN'); ?></button></div>
			</div>
		</div>

	</div>

	<script src="../../includes/components/jquery/jquery.js"></script>
	<script src="../../includes/components/bootstrap/js/bootstrap.bundle.js"></script>
	<script src="../../includes/components/bootstrap-select/dist/js/bootstrap-select.min.js"></script>

	<script type="text/javascript">
		$(function() {
			$.ajaxSetup({
				headers: {
					'X-CSRF-Token': '<?= $_SESSION['csrf_token_ajax'] ?? '' ?>'
				}
			});

			$.fn.selectpicker.Constructor.BootstrapVersion = '4';
			$('#selDefaultFields').selectpicker({
				title: "<?= trans('DEFAULT_FIELDS', '', 1); ?>",
				actionsBox: true,
				deselectAllText: "<?= trans('DESELECT_ALL', '', 1); ?>",
				selectAllText: "<?= trans('SELECT_ALL', '', 1); ?>",
				liveSearch: true,
				liveSearchNormalize: true,
				liveSearchPlaceholder: "<?= trans('BT_SEARCH', '', 1); ?>",
				noneResultsText: "<?= trans('NO_RECORDS_FOUND', '', 1); ?> {0}",
				style: "",
				styleBase: "form-control input-select-multi",
			});
			$('#selCustomFields').selectpicker({
				title: "<?= trans('CUSTOM_FIELDS', '', 1); ?>",
				actionsBox: true,
				deselectAllText: "<?= trans('DESELECT_ALL', '', 1); ?>",
				selectAllText: "<?= trans('SELECT_ALL', '', 1); ?>",
				liveSearch: true,
				liveSearchNormalize: true,
				liveSearchPlaceholder: "<?= trans('BT_SEARCH', '', 1); ?>",
				noneResultsText: "<?= trans('NO_RECORDS_FOUND', '', 1); ?> {0}",
				style: "",
				styleBase: "form-control input-select-multi",
			});


			renderDefaultFields($('#selDefaultFields').val());
			// renderCustomFields([]);
			renderCustomFields($('#selCustomFields').val());

			$('#selCustomFields').on('change', function() {
				renderCustomFields($(this).val());
			});
			$('#selDefaultFields').on('change', function() {
				renderDefaultFields($(this).val());
			});

		});

		/*  Funções */
		function renderCustomFields(fieldIds) {

			var customFields = <?= json_encode($customFields); ?>;
			var hasCustomFields = false;

			if (customFields.length > 0) {

				let html = '<hr>';
				html += '<div class="bill-to ">';
				html += '<div class="row">';
				/* Coluna 1 */
				html += '<div class="col-md-6">';
				html += '<div class="bill-to">';
				html += '<address>';
				// for (var i in customFields) {
				// 	if (i % 2 == 0) {
				// 		if (fieldIds.indexOf(customFields[i]['field_id']) != -1) {
				// 			hasCustomFields = true;
				// 			html += customFields[i]['field_label'];
				// 			html += ':&nbsp;<span class="text-dark">' + (customFields[i]['field_value'] ?? "") + '</span><br />';
				// 		}
				// 	}
				// }
				for (var i in customFields) {
					if (i % 2 == 0) {

						let needle = customFields[i]['field_id'];
						needle = needle.toString();
						if (fieldIds.indexOf(needle) != -1) {
							hasCustomFields = true;
							html += customFields[i]['field_label'];
							html += ':&nbsp;<span class="text-dark">' + (customFields[i]['field_value'] ?? "") + '</span><br />';
						}
					}
				}
				html += '</address>';
				html += '</div>';
				html += '</div>';
				/* Encerramento da coluna 1 */

				/* Coluna 2 */
				html += '<div class="col-md-6">';
				html += '<div class="bill-to text-right text-muted">';
				html += '<p class="mb-none">';
				// for (var i in customFields) {
				// 	if (i % 2 != 0) {

				// 		if (fieldIds.indexOf(customFields[i]['field_id']) != -1) {
				// 			hasCustomFields = true;
				// 			html += customFields[i]['field_label'];
				// 			html += ':&nbsp;<span class="text-dark">' + (customFields[i]['field_value'] ?? "") + '</span><br />';
				// 		}
				// 	}
				// }
				for (var i in customFields) {
					if (i % 2 != 0) {

						let needle = customFields[i]['field_id'];
						needle = needle.toString();
						if (fieldIds.indexOf(needle) != -1) {
							hasCustomFields = true;
							html += customFields[i]['field_label'];
							html += ':&nbsp;<span class="text-dark">' + (customFields[i]['field_value'] ?? "") + '</span><br />';
						}
					}
				}
				html += '</p>';
				html += '</div></div>';
				/* Encerramento da coluna 2 */
				html += '</div></div>';

				if (hasCustomFields) {
					$('#custom_section').empty().append(html);
				} else {
					$('#custom_section').empty();
				}
			}
		}

		function renderDefaultFields(fieldIds) {

			var defaultFields = <?= json_encode($defaultFields); ?>;
			let hasDefaultFields = false;

			if (defaultFields.length > 0) {

				let html = '';
				html += '<div class="bill-to ">';
				html += '<div class="row">';
				/* Coluna 1 */
				html += '<div class="col-md-6">';
				html += '<div class="bill-to">';
				html += '<address>';
				for (var i in defaultFields) {
					if (i % 2 == 0) {
						if (fieldIds.indexOf(defaultFields[i]['field_id']) != -1) {
							hasDefaultFields = true;
							html += defaultFields[i]['field_label'];
							html += ':&nbsp;<span class="text-dark">' + (defaultFields[i]['field_value'] ?? "") + '</span><br />';
						}
					}
				}
				html += '</address>';
				html += '</div>';
				html += '</div>';
				/* Encerramento da coluna 1 */

				/* Coluna 2 */
				html += '<div class="col-md-6">';
				html += '<div class="bill-to text-right text-muted">';
				html += '<p class="mb-none">';
				for (var i in defaultFields) {
					if (i % 2 != 0) {

						if (fieldIds.indexOf(defaultFields[i]['field_id']) != -1) {
							hasDefaultFields = true;
							html += defaultFields[i]['field_label'];
							html += ':&nbsp;<span class="text-dark">' + (defaultFields[i]['field_value'] ?? "") + '</span><br />';
						}
					}
				}
				html += '</p>';
				html += '</div></div>';
				/* Encerramento da coluna 2 */
				html += '</div></div><hr>';

				if (hasDefaultFields) {
					$('#default_section').empty().append(html);
				} else {
					$('#default_section').empty();
				}
			}
		}

		// window.print();
	</script>
</body>

</html>
