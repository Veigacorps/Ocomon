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

$areaAdmin = 0;
if (isset($_SESSION['s_area_admin']) && $_SESSION['s_area_admin'] == '1' && $_SESSION['s_nivel'] != '1') {
	$areaAdmin = 1;
}
use includes\classes\AuthNew;
$auth = new AuthNew($_SESSION['s_logado'], $_SESSION['s_nivel'], 1);

$currentUrl = htmlspecialchars($_SERVER['PHP_SELF'], ENT_QUOTES, 'UTF-8');
/* Alterar o basename para ficar compatível com o data-app para marcação no menu lateral */
$dataAppUrl = str_replace(basename($currentUrl), 'types_of_issues.php', $currentUrl);
$_SESSION['s_page_admin'] = $dataAppUrl;

$enableCostConfig = false;
$config = getConfig($conn);
if (!empty($config['tickets_cost_field'])) {
	$enableCostConfig = true;
}


$slasTimes = getTimesForSLAs($conn);
?>
<!DOCTYPE html>
<html lang="pt-BR">

<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1.0">
	<link rel="stylesheet" type="text/css" href="../../includes/css/estilos.css" />
	<link rel="stylesheet" type="text/css" href="../../includes/css/my_datatables.css" />
	<link rel="stylesheet" type="text/css" href="../../includes/css/switch_radio.css" />
	<link rel="stylesheet" type="text/css" href="../../includes/components/bootstrap/custom.css" />
	<link rel="stylesheet" type="text/css" href="../../includes/components/fontawesome/css/all.min.css" />
	<link rel="stylesheet" type="text/css" href="../../includes/components/datatables/datatables.min.css" />
	<link rel="stylesheet" type="text/css" href="../../includes/components/suneditor/node_modules/suneditor/dist/suneditor.min.css" />
	<link rel="stylesheet" type="text/css" href="../../includes/components/suneditor/node_modules/suneditor/src/assets/suneditor-contents.css" />
	<link rel="stylesheet" type="text/css" href="../../includes/components/bootstrap-select/dist/css/bootstrap-select.min.css" />
	<link rel="stylesheet" type="text/css" href="../../includes/css/my_bootstrap_select.css" />
	<link rel="stylesheet" type="text/css" href="../../includes/css/estilos_custom.css" />

	<title><?= APP_NAME; ?>&nbsp;<?= VERSAO; ?></title>

	<style>
		li.except_areas {
			line-height: 1.5em;
		}
		
		p.textarea {
			border: 1px solid #ccc;
			font-size: 14px;
			padding: 8px;
			width: 100%;
		}
		

	</style>
</head>

<body>

	<div class="container">
		<div id="idLoad" class="loading" style="display:none"></div>
	</div>

	<div id="divResult"></div>

	<input type="hidden" name="label_close" id="label_close" value="<?= trans('BT_CLOSE'); ?>">
	<input type="hidden" name="label_return" id="label_return" value="<?= trans('TXT_RETURN'); ?>">

	<div class="container-fluid">
		<h4 class="my-4"><i class="fas fa-exclamation-circle text-secondary"></i>&nbsp;<?= trans('PROBLEM_TYPES'); ?></h4>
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

		$action = treatArrayKeyValue($_GET, 'action');
		$cod = treatArrayKeyValue($_GET, 'cod', 'int');

		$allowedActions = ["new", "edit"];
		if (!empty($action) && !in_array($action, $allowedActions)) {
			echo message('danger', 'Ooops!', trans('SOME_ERROR_DONT_PROCEED'), '');
			return false;
		}

		$actionsWithId = ["edit"];
		if (in_array($action, $actionsWithId)) {
			if (empty($cod)) {
				echo message('danger', 'Ooops!', trans('SOME_ERROR_DONT_PROCEED'), '');
				return false;
			}
		}

		$qry_config = "SELECT * FROM config ";
		$exec_config = $conn->query($qry_config);
		$row_config = $exec_config->fetch();

		$params = [];

		$query = "SELECT DISTINCT 
					p.prob_id, p.problema, p.prob_sla, 
					p.prob_tipo_1, 
					p.prob_tipo_2, 
					p.prob_tipo_3, 
					p.prob_tipo_4,
					p.prob_tipo_5,
					p.prob_tipo_6,
					p.prob_descricao, p.prob_active, p.prob_profile_form, 
					p.prob_area_default,
					p.need_authorization, 
					p.card_in_costdash, 
					sl.slas_tempo, sl.slas_cod, 
					pt1.probt1_desc, 
					pt2.probt2_desc, 
					pt3.probt3_desc, 
					pt4.probt4_desc,
					pt5.probt5_desc,
					pt6.probt6_desc
				FROM areas_x_issues as ai, problemas as p 
                    LEFT JOIN sla_solucao as sl on sl.slas_cod = p.prob_sla 
                    LEFT JOIN prob_tipo_1 as pt1 on pt1.probt1_cod = p.prob_tipo_1 
                    LEFT JOIN prob_tipo_2 as pt2 on pt2.probt2_cod = p.prob_tipo_2 
                    LEFT JOIN prob_tipo_3 as pt3 on pt3.probt3_cod = p.prob_tipo_3 
					LEFT JOIN prob_tipo_4 as pt4 on pt4.probt4_cod = p.prob_tipo_4
					LEFT JOIN prob_tipo_5 as pt5 on pt5.probt5_cod = p.prob_tipo_5
					LEFT JOIN prob_tipo_6 as pt6 on pt6.probt6_cod = p.prob_tipo_6
                WHERE 
					p.prob_id = ai.prob_id
				";

		if (!empty($cod)) {
			$query .= " AND p.prob_id = :cod ";
			$params['cod'] = $cod;
		}

		$areaID = treatArrayKeyValue($_GET, 'area', 'int');
		if (!empty($areaID)) {
			$query .= " AND (ai.area_id = :areaID OR ai.area_id IS NULL) ";
			$params['areaID'] = $areaID;
		}

		$query .= " ORDER BY p.problema";
		$resultado = $conn->prepare($query);
		$resultado->execute($params);
		$registros = $resultado->rowCount();


		$receiverAreas = getAreas($conn, 0, 1, 1);
		$receiverAreasJs = json_encode($receiverAreas);

		$area_default = "";


		if ((!isset($action)) && !isset($_POST['submit'])) {

		?>
			<!-- Modal -->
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
							<?= trans('CONFIRM_REMOVE'); ?>?
						</div>
						<div class="modal-footer bg-light">
							<button type="button" class="btn btn-secondary" data-dismiss="modal"><?= trans('BT_CANCEL'); ?></button>
							<button type="button" id="deleteButton" class="btn btn-danger"><?= trans('BT_OK'); ?></button>
						</div>
					</div>
				</div>
			</div>

			<button class="btn btn-sm btn-primary" id="idBtIncluir" name="new"><?= trans("ACT_NEW"); ?></button><br /><br />
			<?= trans('MANAGE_RELATED_ITENS'); ?>:&nbsp;<button class="btn btn-sm btn-secondary manage" data-location="cat_prob1" name="probtp1"><?= $row_config['conf_prob_tipo_1']; ?></button>
			<button class="btn btn-sm btn-secondary manage" data-location="cat_prob2" name="probtp2"><?= $row_config['conf_prob_tipo_2']; ?></button>
			<button class="btn btn-sm btn-secondary manage" data-location="cat_prob3" name="probtp3"><?= $row_config['conf_prob_tipo_3']; ?></button>
			<button class="btn btn-sm btn-secondary manage" data-location="cat_prob4" name="probtp4"><?= $row_config['conf_prob_tipo_4']; ?></button>
			<button class="btn btn-sm btn-secondary manage" data-location="cat_prob5" name="probtp5"><?= $row_config['conf_prob_tipo_5']; ?></button>
			<button class="btn btn-sm btn-secondary manage" data-location="cat_prob6" name="probtp6"><?= $row_config['conf_prob_tipo_6']; ?></button>
			<br /><br />
			<?php
			if ($registros == 0) {
				echo message('info', '', trans('NO_RECORDS_FOUND'), '', '', true);
			} else {

			?>
				<?= csrf_input(); ?>
				<table id="table_lists" class="stripe hover order-column row-border" border="0" cellspacing="0" width="100%">

					<thead>
						<tr class="header">
							<td class="line issue_type"><?= trans('ISSUE_TYPE'); ?></td>
							<td class="line description" ><?= trans('DESCRIPTION'); ?></td>
							<td class="line area"><?= trans('AREA'); ?></td>
							<td class="line sla"><?= trans('COL_SLA'); ?></td>
							<td class="line tipo_1"><?= $row_config['conf_prob_tipo_1']; ?></td>
							<td class="line tipo_2"><?= $row_config['conf_prob_tipo_2']; ?></td>
							<td class="line tipo_3"><?= $row_config['conf_prob_tipo_3']; ?></td>
							<td class="line tipo_3"><?= $row_config['conf_prob_tipo_4']; ?></td>
							<td class="line tipo_3"><?= $row_config['conf_prob_tipo_5']; ?></td>
							<td class="line tipo_3"><?= $row_config['conf_prob_tipo_6']; ?></td>
							<td class="line tipo_3"><?= trans('ACTIVE_O') ?></td>
							<td class="line tipo_3"><?= trans('AUTHORIZATION') ?></td>
							<td class="line tipo_3"><?= trans('CARD_IN_DASHBOARD') ?></td>
							<td class="line editar"><?= trans('BT_EDIT'); ?></td>
							<td class="line remover"><?= trans('BT_REMOVE'); ?></td>
						</tr>
					</thead>
					<tbody>
						<?php

						foreach ($resultado->fetchall() as $row) {

							$area_default = $row['prob_area_default'];

							$active = ($row['prob_active'] ? '<span class="text-success"><i class="fas fa-check"></i></span>' : '');
							$inactive_class = (empty($active) ? 'table-danger' : '');
							$listAreas = "";

							$need_authorization_signal = ($row['need_authorization'] ? '<span class="text-success"><i class="fas fa-check"></i></span>' : '<span class="text-danger"><i class="fas fa-ban"></i></span>');
							$card_in_dashboard = ($row['card_in_costdash'] ? '<span class="text-success"><i class="fas fa-check"></i></span>' : '<span class="text-danger"><i class="fas fa-ban"></i></span>');


							if (count($hiddenInAreas = hiddenAreasByIssue($conn, $row['prob_id']))) {

								$listAreas = '<hr/><p class="text-danger font-weight-bold mt-2 mb-1">' . trans('EXCEPT') . ':</p>';
								foreach ($hiddenInAreas as $area) {
									$listAreas .= '<li class="except_areas text-danger" data-content="' . $area['area_id'] . '">' . $area['area_name'] ?? '' . '</li>';
								}
							}

							$areasByIssue = getAreasByIssue($conn, $row['prob_id'], trans('ALL_A'));
							$linkedAreas = "";
							foreach ($areasByIssue as $areaByIssue) {

								if ($areaByIssue['sistema'] != trans('ALL_A')) {
									
									$boldDefaulArea = "";
									if ($areaByIssue['sis_id'] == $area_default) {
										$boldDefaulArea = "font-weight-bold";
									}
									
									$linkedAreas .= '<li class="except_areas ' .$boldDefaulArea. ' text-secondary" data-content="' . $areaByIssue['sis_id'] . '">' . $areaByIssue['sistema'] ?? '' . '</li>';
								} else {
									$linkedAreas .= '<li class=" text-secondary" data-content="">' . $areaByIssue['sistema'] ?? '' . '</li>';
								}
							}

							$td_class = (empty($listAreas) ? 'except_areas' : '');


							$formattedTime = (!empty($row['slas_tempo']) ? slaTimeFormatter($row['slas_tempo']) . " (" . trans('FILTERED_TIME') . ")" : trans('MSG_NOT_DEFINED'));


						?>
							<tr class='<?= $inactive_class; ?>'>
								<td class="line"><?= $row['problema']; ?></td>
								<td class="line "><?= $row['prob_descricao']; ?></td> <!-- sun-editor-editable -->


								<td class="line <?= $td_class; ?>"><?= $linkedAreas . $listAreas; ?></td>
								<td data-sort="<?= $row['slas_tempo'] ?: 0; ?>" class="line"><?= $formattedTime; ?></td>
								<td class="line"><?= ($row['probt1_desc'] == '' ? '<span class="text-danger"><i class="fas fa-ban"></i></span>' : $row['probt1_desc']); ?></td>
								<td class="line"><?= ($row['probt2_desc'] == '' ? '<span class="text-danger"><i class="fas fa-ban"></i></span>' : $row['probt2_desc']); ?></td>
								<td class="line"><?= ($row['probt3_desc'] == '' ? '<span class="text-danger"><i class="fas fa-ban"></i></span>' : $row['probt3_desc']); ?></td>
								<td class="line"><?= ($row['probt4_desc'] == '' ? '<span class="text-danger"><i class="fas fa-ban"></i></span>' : $row['probt4_desc']); ?></td>
								<td class="line"><?= ($row['probt5_desc'] == '' ? '<span class="text-danger"><i class="fas fa-ban"></i></span>' : $row['probt5_desc']); ?></td>
								<td class="line"><?= ($row['probt6_desc'] == '' ? '<span class="text-danger"><i class="fas fa-ban"></i></span>' : $row['probt6_desc']); ?></td>
								<td class="line"><?= $active; ?></td>
								<td class="line"><?= $need_authorization_signal; ?></td>
								<td class="line"><?= $card_in_dashboard; ?></td>

								<td class="line">
									<button type="button" 
											class="btn btn-secondary btn-sm btn-edit" 
											data-id="<?= $row['prob_id']; ?>">
										<?= trans('BT_EDIT'); ?>
									</button>
								</td>
								<td class="line">
									<button type="button" 
											class="btn btn-danger btn-sm btn-confirm-delete" 
											data-id="<?= $row['prob_id']; ?>">
										<?= trans('REMOVE'); ?>
									</button>
								</td>
								
							</tr>

						<?php
						}
						?>
					</tbody>
				</table>
			<?php
			}
		} else
		if ((isset($action)  && ($action == "new")) && !isset($_POST['submit'])) {

			?>
			<h6><?= trans('NEW_RECORD'); ?></h6>
			<form method="post" action="<?= htmlspecialchars($_SERVER['PHP_SELF'], ENT_QUOTES, 'UTF-8'); ?>" id="form">
				<?= csrf_input(); ?>
				<div class="form-group row my-4">
					<label for="problema" class="col-md-2 col-form-label col-form-label-sm text-md-right"><?= trans('ISSUE_TYPE'); ?></label>
					<div class="form-group col-md-10">
						<input type="text" class="form-control " id="problema" name="problema" required />
					</div>


					<label for="area" class="col-md-2 col-form-label col-form-label-sm text-md-right"><?= trans('AREA'); ?></label>
					<div class="form-group col-md-10">
						<select class="form-control sel2" name="area[]" id="area" multiple="multiple">
							<?php

							$areas = getAreas($conn, 0, 1, 1);
							foreach ($areas as $rowArea) {
							?>
								<option value='<?= $rowArea['sis_id']; ?>'><?= $rowArea['sistema']; ?></option>
							<?php
							}
							?>
						</select>
					</div>

					<label for="area_default" class="col-md-2 col-form-label col-form-label-sm text-md-right" data-toggle="popover" data-placement="top" data-trigger="hover" data-content="<?= trans('HELPER_DEFAULT_START_AREA'); ?>"><?= trans('DEFAULT_START_AREA'); ?></label>
					<div class="form-group col-md-10">
						<select class="form-control sel_any" name="area_default" id="area_default">
							<option value=""><?= trans('SEL_SELECT'); ?></option>
							
						</select>
					</div>

					<label for="sla" class="col-md-2 col-form-label col-form-label-sm text-md-right"><?= trans('COL_SLA'); ?></label>
					<div class="form-group col-md-10">
						<select class="form-control bs_select" name="sla" id="sla" required>
							<option value="-1" selected><?= trans('SEL_SELECT'); ?></option>
							<?php
							foreach ($slasTimes as $row) {
								$formattedTime = (!empty($row['slas_tempo']) ? slaTimeFormatter($row['slas_tempo']) . " (" . trans('FILTERED_TIME') . ")" : '');
								?>
									<option value="<?= $row['slas_cod']; ?>"><?= $formattedTime; ?></option>
								<?php
							}
							?>
						</select>
					</div>

					<label for="tipo_1" class="col-md-2 col-form-label col-form-label-sm text-md-right"><span id="label_cat_1"><?= $row_config['conf_prob_tipo_1']; ?></span></label>
					<div class="form-group col-md-10">
						<div class="input-group">
							<select class="form-control" name="tipo_1" id="tipo_1" required>
								<option value="-1" selected><?= trans('SEL_SELECT'); ?></option>
								<?php
								$sql = "SELECT * FROM prob_tipo_1 ORDER BY probt1_desc";
								$resType1 = $conn->prepare($sql);
								$resType1->execute();
								foreach ($resType1->fetchall() as $rowType1) {
								?>
									<option value="<?= $rowType1['probt1_cod']; ?>"><?= $rowType1['probt1_desc']; ?></option>
								<?php
								}
								?>
							</select>
							<div class="input-group-append">
								<div class="input-group-text manage_categories" data-location="cat_prob1" data-params="action=new" title="<?= trans('ADD_CATEGORY'); ?>" data-placeholder="<?= trans('ADD_CATEGORY'); ?>" data-toggle="popover" data-placement="top" data-trigger="hover">
									<i class="fas fa-plus"></i>
								</div>
							</div>
						</div>
					</div>

					<label for="tipo_2" class="col-md-2 col-form-label col-form-label-sm text-md-right"><span id="label_cat_2"><?= $row_config['conf_prob_tipo_2']; ?></span></label>
					<div class="form-group col-md-10">
						<div class="input-group">
							<select class="form-control" name="tipo_2" id="tipo_2">
								<option value="-1" selected><?= trans('SEL_SELECT'); ?></option>
								<?php
								$sql = "SELECT * FROM prob_tipo_2 ORDER BY probt2_desc";
								$resType2 = $conn->prepare($sql);
								$resType2->execute();
								foreach ($resType2->fetchall() as $rowType2) {
								?>
									<option value="<?= $rowType2['probt2_cod']; ?>"><?= $rowType2['probt2_desc']; ?></option>
								<?php
								}
								?>
							</select>
							<div class="input-group-append">
								<div class="input-group-text manage_categories" data-location="cat_prob2" data-params="action=new" title="<?= trans('ADD_CATEGORY'); ?>" data-placeholder="<?= trans('ADD_CATEGORY'); ?>" data-toggle="popover" data-placement="top" data-trigger="hover">
									<i class="fas fa-plus"></i>
								</div>
							</div>
						</div>
					</div>

					<label for="tipo_3" class="col-md-2 col-form-label col-form-label-sm text-md-right"><span id="label_cat_3"><?= $row_config['conf_prob_tipo_3']; ?></span></label>
					<div class="form-group col-md-10">
						<div class="input-group">
							<select class="form-control" name="tipo_3" id="tipo_3">
								<option value="-1" selected><?= trans('SEL_SELECT'); ?></option>
								<?php
								$sql = "SELECT * FROM prob_tipo_3 ORDER BY probt3_desc";
								$resType3 = $conn->prepare($sql);
								$resType3->execute();
								foreach ($resType3->fetchall() as $rowType3) {
								?>
									<option value="<?= $rowType3['probt3_cod']; ?>"><?= $rowType3['probt3_desc']; ?></option>
								<?php
								}
								?>
							</select>
							<div class="input-group-append">
								<div class="input-group-text manage_categories" data-location="cat_prob3" data-params="action=new" title="<?= trans('ADD_CATEGORY'); ?>" data-placeholder="<?= trans('ADD_CATEGORY'); ?>" data-toggle="popover" data-placement="top" data-trigger="hover">
									<i class="fas fa-plus"></i>
								</div>
							</div>
						</div>
					</div>

					<label for="tipo_4" class="col-md-2 col-form-label col-form-label-sm text-md-right"><span id="label_cat_4"><?= $row_config['conf_prob_tipo_4']; ?></span></label>
					<div class="form-group col-md-10">
						<div class="input-group">
							<select class="form-control" name="tipo_4" id="tipo_4">
								<option value="-1" selected><?= trans('SEL_SELECT'); ?></option>
								<?php
								$sql = "SELECT * FROM prob_tipo_4 ORDER BY probt4_desc";
								$resType4 = $conn->prepare($sql);
								$resType4->execute();
								foreach ($resType4->fetchall() as $rowType4) {
								?>
									<option value="<?= $rowType4['probt4_cod']; ?>"><?= $rowType4['probt4_desc']; ?></option>
								<?php
								}
								?>
							</select>
							<div class="input-group-append">
								<div class="input-group-text manage_categories" data-location="cat_prob4" data-params="action=new" title="<?= trans('ADD_CATEGORY'); ?>" data-placeholder="<?= trans('ADD_CATEGORY'); ?>" data-toggle="popover" data-placement="top" data-trigger="hover">
									<i class="fas fa-plus"></i>
								</div>
							</div>
						</div>
					</div>

					<label for="tipo_5" class="col-md-2 col-form-label col-form-label-sm text-md-right"><span id="label_cat_5"><?= $row_config['conf_prob_tipo_5']; ?></span></label>
					<div class="form-group col-md-10">
						<div class="input-group">
							<select class="form-control" name="tipo_5" id="tipo_5">
								<option value="-1" selected><?= trans('SEL_SELECT'); ?></option>
								<?php
								$sql = "SELECT * FROM prob_tipo_5 ORDER BY probt5_desc";
								$resType5 = $conn->prepare($sql);
								$resType5->execute();
								foreach ($resType5->fetchall() as $rowType5) {
								?>
									<option value="<?= $rowType5['probt5_cod']; ?>"><?= $rowType5['probt5_desc']; ?></option>
								<?php
								}
								?>
							</select>
							<div class="input-group-append">
								<div class="input-group-text manage_categories" data-location="cat_prob5" data-params="action=new" title="<?= trans('ADD_CATEGORY'); ?>" data-placeholder="<?= trans('ADD_CATEGORY'); ?>" data-toggle="popover" data-placement="top" data-trigger="hover">
									<i class="fas fa-plus"></i>
								</div>
							</div>
						</div>
					</div>

					<label for="tipo_6" class="col-md-2 col-form-label col-form-label-sm text-md-right"><span id="label_cat_6"><?= $row_config['conf_prob_tipo_6']; ?></span></label>
					<div class="form-group col-md-10">
						<div class="input-group">
							<select class="form-control" name="tipo_6" id="tipo_6">
								<option value="-1" selected><?= trans('SEL_SELECT'); ?></option>
								<?php
								$sql = "SELECT * FROM prob_tipo_6 ORDER BY probt6_desc";
								$resType6 = $conn->prepare($sql);
								$resType6->execute();
								foreach ($resType6->fetchall() as $rowType6) {
								?>
									<option value="<?= $rowType6['probt6_cod']; ?>"><?= $rowType6['probt6_desc']; ?></option>
								<?php
								}
								?>
							</select>
							<div class="input-group-append">
								<div class="input-group-text manage_categories" data-location="cat_prob6" data-params="action=new" title="<?= trans('ADD_CATEGORY'); ?>" data-placeholder="<?= trans('ADD_CATEGORY'); ?>" data-toggle="popover" data-placement="top" data-trigger="hover">
									<i class="fas fa-plus"></i>
								</div>
							</div>
						</div>
					</div>

					<label for="profile_form" class="col-md-2 col-form-label col-form-label-sm text-md-right" data-toggle="popover" data-placement="top" data-trigger="hover" data-content="<?= trans('HELPER_DEFAULT_PROFILE_FORM'); ?>"><?= trans('SCREEN_NAME'); ?></label>
					<div class="form-group col-md-10">
						<select class="form-control sel_none" name="profile_form" id="profile_form">
							<?php
								$profiles = getScreenProfiles($conn);
								foreach ($profiles as $profile) {
									?>
									<option value="<?= $profile['conf_cod']; ?>" ><?= $profile['conf_name']; ?></option>
									<?php
								}
							?>
						</select>
					</div>

					<label for="descricao" class="col-md-2 col-form-label col-form-label-sm text-md-right"><?= trans('DESCRIPTION'); ?></label>
					<div class="form-group col-md-10">
						<textarea class="form-control" id="descricao" name="descricao" rows="4"></textarea>
						<small class="form-text text-muted">
							<?= trans('TYPE_OF_ISSUE_DESCRIPTION_HELPER'); ?>.
						</small>
					</div>


					<label class="col-md-2 col-form-label text-md-right" data-toggle="popover" data-placement="top" data-trigger="hover" data-content="<?= trans('HELPER_NEED_AUTHORIZATION'); ?>"><?= firstLetterUp(trans('NEED_AUTHORIZATION')); ?></label>
					<div class="form-group col-md-4 ">
						<div class="switch-field">
							<?php
							$enableOrDisable = ($enableCostConfig ? "" : "disabled");
							$yesChecked = "";
							$noChecked = "checked";
							?>
							<input type="radio" id="need_authorization" name="need_authorization" value="yes" <?= $yesChecked; ?> <?= $enableOrDisable; ?> />
							<label for="need_authorization"><?= trans('YES'); ?></label>
							<input type="radio" id="need_authorization_no" name="need_authorization" value="no" <?= $noChecked; ?>  <?= $enableOrDisable; ?> />
							<label for="need_authorization_no"><?= trans('NOT'); ?></label>
						</div>
					</div>

					<label class="col-md-2 col-form-label text-md-right" data-toggle="popover" data-placement="top" data-trigger="hover" data-content="<?= trans('HELPER_CARD_IN_DASHBOARD'); ?>"><?= firstLetterUp(trans('CARD_IN_DASHBOARD')); ?></label>
					<div class="form-group col-md-4 ">
						<div class="switch-field">
							<?php
							$enableOrDisable = ($enableCostConfig ? "" : "disabled");
							$yesChecked = "";
							$noChecked = "checked";
							?>
							<input type="radio" id="card_in_costdash" name="card_in_costdash" value="yes" <?= $yesChecked; ?> <?= $enableOrDisable; ?> />
							<label for="card_in_costdash"><?= trans('YES'); ?></label>
							<input type="radio" id="card_in_costdash_no" name="card_in_costdash" value="no" <?= $noChecked; ?> <?= $enableOrDisable; ?> />
							<label for="card_in_costdash_no"><?= trans('NOT'); ?></label>
						</div>
					</div>

					<div class="row w-100"></div>
					<div class="form-group col-md-8 d-none d-md-block">
					</div>
					<div class="form-group col-12 col-md-2 ">

						<input type="hidden" name="cat1_selected" value="" id="cat1_selected" />
						<input type="hidden" name="cat2_selected" value="" id="cat2_selected" />
						<input type="hidden" name="cat3_selected" value="" id="cat3_selected" />
						<input type="hidden" name="cat4_selected" value="" id="cat4_selected" />
						<input type="hidden" name="cat5_selected" value="" id="cat5_selected" />
						<input type="hidden" name="cat6_selected" value="" id="cat6_selected" />
						<input type="hidden" name="action" id="action" value="new">
						<button type="submit" id="idSubmit" name="submit" class="btn btn-primary btn-block"><?= trans('BT_OK'); ?></button>
					</div>
					<div class="form-group col-12 col-md-2">
						<button type="reset" class="btn btn-secondary btn-block" onClick="parent.history.back();"><?= trans('BT_CANCEL'); ?></button>
					</div>
				</div>
			</form>
		<?php
		} else

		if ((isset($action) && $action == "edit") && empty($_POST['submit'])) {

			$row = $resultado->fetch();

			$area_default = $row['prob_area_default'];
		?>
			<h6><?= trans('BT_EDIT'); ?></h6>
			<form method="post" action="<?= htmlspecialchars($_SERVER['PHP_SELF'], ENT_QUOTES, 'UTF-8'); ?>" id="form">
				<?= csrf_input(); ?>
				<div class="form-group row my-4">
					<label for="problema" class="col-md-2 col-form-label col-form-label-sm text-md-right"><?= trans('ISSUE_TYPE'); ?></label>
					<div class="form-group col-md-10">
						<input type="text" class="form-control " id="problema" name="problema" value="<?= $row['problema']; ?>" required />
					</div>


					<label for="area" class="col-md-2 col-form-label col-form-label-sm text-md-right"><?= trans('AREA'); ?></label>
					<div class="form-group col-md-10">
						<select class="form-control sel2" name="area[]" id="area" multiple="multiple">
							<?php
							$selectedAreas = getAreasByIssue($conn, $row['prob_id'], trans('OCO_SEL_ANY'));
							$selectedAreasIds = [];
							$defaultAreaOptions = [];
							$i = 0;
							foreach ($selectedAreas as $selectedArea) {
								$selectedAreasIds[] = $selectedArea['sis_id'];
								$defaultAreaOptions[$i]['sis_id'] = $selectedArea['sis_id'];
								$defaultAreaOptions[$i]['sistema'] = $selectedArea['sistema'];
								$i++;
							}
							$areas = getAreas($conn, 0, 1, 1);
							foreach ($areas as $rowArea) {
							?>
								<option value='<?= $rowArea['sis_id']; ?>' <?= (in_array($rowArea['sis_id'], $selectedAreasIds) ? " selected" : ""); ?>><?= $rowArea['sistema']; ?></option>
							<?php
							}
							?>
						</select>
					</div>



					<label for="area_default" class="col-md-2 col-form-label col-form-label-sm text-md-right"><?= trans('DEFAULT_START_AREA'); ?></label>
					<div class="form-group col-md-10">
						<select class="form-control sel_any" name="area_default" id="area_default">
							<option value=""><?= trans('SEL_SELECT'); ?></option>
							<?php
								foreach ($defaultAreaOptions as $option) {
									?>
										<option value="<?= $option['sis_id']; ?>"
										<?= ($option['sis_id'] == $area_default ? " selected" : ""); ?>
										><?= $option['sistema']; ?></option>
									<?php
								}
							?>
						</select>
					</div>


					<label for="sla" class="col-md-2 col-form-label col-form-label-sm text-md-right"><?= trans('COL_SLA'); ?></label>
					<div class="form-group col-md-10">
						<select class="form-control bs_select" name="sla" id="sla" required>
							<option value="-1" selected><?= trans('SEL_SELECT'); ?></option>
							<?php
							foreach ($slasTimes as $rowSla) {

								$formattedTime = (!empty($rowSla['slas_tempo']) ? slaTimeFormatter($rowSla['slas_tempo']) . " (" . trans('FILTERED_TIME') . ")" : '');
								?>
									<option value="<?= $rowSla['slas_cod']; ?>" <?= ($row['slas_cod'] == $rowSla['slas_cod'] ? ' selected ' : ''); ?>><?= $formattedTime; ?></option>
								<?php
							}
							?>
						</select>
					</div>

					<label for="tipo_1" class="col-md-2 col-form-label col-form-label-sm text-md-right"><span id="label_cat_1"><?= $row_config['conf_prob_tipo_1']; ?></span></label>
					<div class="form-group col-md-10">
						<div class="input-group">
							<select class="form-control" name="tipo_1" id="tipo_1">
								<option value="-1" selected><?= trans('SEL_SELECT'); ?></option>
								<?php
								$sql = "SELECT * FROM prob_tipo_1 ORDER BY probt1_desc";
								$resType1 = $conn->prepare($sql);
								$resType1->execute();
								foreach ($resType1->fetchall() as $rowType1) {
								?>
									<option value="<?= $rowType1['probt1_cod']; ?>" <?= ($row['prob_tipo_1'] == $rowType1['probt1_cod'] ? 'selected' : ''); ?>><?= $rowType1['probt1_desc']; ?></option>
								<?php
								}
								?>
							</select>
							<input type="hidden" name="cat1_selected" value="<?= $row['prob_tipo_1']; ?>" id="cat1_selected" />
							<div class="input-group-append">
								<div class="input-group-text manage_categories" data-location="cat_prob1" data-params="action=new" title="<?= trans('ADD_CATEGORY'); ?>" data-placeholder="<?= trans('ADD_CATEGORY'); ?>" data-toggle="popover" data-placement="top" data-trigger="hover">
									<i class="fas fa-plus"></i>
								</div>
							</div>
						</div>
					</div>

					<label for="tipo_2" class="col-md-2 col-form-label col-form-label-sm text-md-right"><span id="label_cat_2"><?= $row_config['conf_prob_tipo_2']; ?></span></label>
					<div class="form-group col-md-10">
						<div class="input-group">
							<select class="form-control" name="tipo_2" id="tipo_2">
								<option value="-1" selected><?= trans('SEL_SELECT'); ?></option>
								<?php
								$sql = "SELECT * FROM prob_tipo_2 ORDER BY probt2_desc";
								$resType2 = $conn->prepare($sql);
								$resType2->execute();
								foreach ($resType2->fetchall() as $rowType2) {
								?>
									<option value="<?= $rowType2['probt2_cod']; ?>" <?= ($row['prob_tipo_2'] == $rowType2['probt2_cod'] ? 'selected' : ''); ?>><?= $rowType2['probt2_desc']; ?></option>
								<?php
								}
								?>
							</select>
							<input type="hidden" name="cat2_selected" value="<?= $row['prob_tipo_2']; ?>" id="cat2_selected" />
							<div class="input-group-append">
								<div class="input-group-text manage_categories" data-location="cat_prob2" data-params="action=new" title="<?= trans('ADD_CATEGORY'); ?>" data-placeholder="<?= trans('ADD_CATEGORY'); ?>" data-toggle="popover" data-placement="top" data-trigger="hover">
									<i class="fas fa-plus"></i>
								</div>
							</div>
						</div>
					</div>

					<label for="tipo_3" class="col-md-2 col-form-label col-form-label-sm text-md-right"><span id="label_cat_3"><?= $row_config['conf_prob_tipo_3']; ?></span></label>
					<div class="form-group col-md-10">
						<div class="input-group">
							<select class="form-control" name="tipo_3" id="tipo_3" required>
								<option value="-1" selected><?= trans('SEL_SELECT'); ?></option>
								<?php
								$sql = "SELECT * FROM prob_tipo_3 ORDER BY probt3_desc";
								$resType3 = $conn->prepare($sql);
								$resType3->execute();
								foreach ($resType3->fetchall() as $rowType3) {
								?>
									<option value="<?= $rowType3['probt3_cod']; ?>" <?= ($row['prob_tipo_3'] == $rowType3['probt3_cod'] ? 'selected' : ''); ?>><?= $rowType3['probt3_desc']; ?></option>
								<?php
								}
								?>
							</select>
							<input type="hidden" name="cat3_selected" value="<?= $row['prob_tipo_3']; ?>" id="cat3_selected" />
							<div class="input-group-append">
								<div class="input-group-text manage_categories" data-location="cat_prob3" data-params="action=new" title="<?= trans('ADD_CATEGORY'); ?>" data-placeholder="<?= trans('ADD_CATEGORY'); ?>" data-toggle="popover" data-placement="top" data-trigger="hover">
									<i class="fas fa-plus"></i>
								</div>
							</div>
						</div>
					</div>

					<label for="tipo_4" class="col-md-2 col-form-label col-form-label-sm text-md-right"><span id="label_cat_4"><?= $row_config['conf_prob_tipo_4']; ?></span></label>
					<div class="form-group col-md-10">
						<div class="input-group">
							<select class="form-control" name="tipo_4" id="tipo_4" required>
								<option value="-1" selected><?= trans('SEL_SELECT'); ?></option>
								<?php
								$sql = "SELECT * FROM prob_tipo_4 ORDER BY probt4_desc";
								$resType4 = $conn->prepare($sql);
								$resType4->execute();
								foreach ($resType4->fetchall() as $rowType4) {
								?>
									<option value="<?= $rowType4['probt4_cod']; ?>" <?= ($row['prob_tipo_4'] == $rowType4['probt4_cod'] ? 'selected' : ''); ?>><?= $rowType4['probt4_desc']; ?></option>
								<?php
								}
								?>
							</select>
							<input type="hidden" name="cat4_selected" value="<?= $row['prob_tipo_4']; ?>" id="cat4_selected" />
							<div class="input-group-append">
								<div class="input-group-text manage_categories" data-location="cat_prob4" data-params="action=new" title="<?= trans('ADD_CATEGORY'); ?>" data-placeholder="<?= trans('ADD_CATEGORY'); ?>" data-toggle="popover" data-placement="top" data-trigger="hover">
									<i class="fas fa-plus"></i>
								</div>
							</div>
						</div>
					</div>

					<label for="tipo_5" class="col-md-2 col-form-label col-form-label-sm text-md-right"><span id="label_cat_5"><?= $row_config['conf_prob_tipo_5']; ?></span></label>
					<div class="form-group col-md-10">
						<div class="input-group">
							<select class="form-control" name="tipo_5" id="tipo_5" required>
								<option value="-1" selected><?= trans('SEL_SELECT'); ?></option>
								<?php
								$sql = "SELECT * FROM prob_tipo_5 ORDER BY probt5_desc";
								$resType5 = $conn->prepare($sql);
								$resType5->execute();
								foreach ($resType5->fetchall() as $rowType5) {
								?>
									<option value="<?= $rowType5['probt5_cod']; ?>" <?= ($row['prob_tipo_5'] == $rowType5['probt5_cod'] ? 'selected' : ''); ?>><?= $rowType5['probt5_desc']; ?></option>
								<?php
								}
								?>
							</select>
							<input type="hidden" name="cat5_selected" value="<?= $row['prob_tipo_5']; ?>" id="cat5_selected" />
							<div class="input-group-append">
								<div class="input-group-text manage_categories" data-location="cat_prob5" data-params="action=new" title="<?= trans('ADD_CATEGORY'); ?>" data-placeholder="<?= trans('ADD_CATEGORY'); ?>" data-toggle="popover" data-placement="top" data-trigger="hover">
									<i class="fas fa-plus"></i>
								</div>
							</div>
						</div>
					</div>

					<label for="tipo_6" class="col-md-2 col-form-label col-form-label-sm text-md-right"><span id="label_cat_6"><?= $row_config['conf_prob_tipo_6']; ?></span></label>
					<div class="form-group col-md-10">
						<div class="input-group">
							<select class="form-control" name="tipo_6" id="tipo_6" required>
								<option value="-1" selected><?= trans('SEL_SELECT'); ?></option>
								<?php
								$sql = "SELECT * FROM prob_tipo_6 ORDER BY probt6_desc";
								$resType6 = $conn->prepare($sql);
								$resType6->execute();
								foreach ($resType6->fetchall() as $rowType6) {
								?>
									<option value="<?= $rowType6['probt6_cod']; ?>" <?= ($row['prob_tipo_6'] == $rowType6['probt6_cod'] ? 'selected' : ''); ?>><?= $rowType6['probt6_desc']; ?></option>
								<?php
								}
								?>
							</select>
							<input type="hidden" name="cat6_selected" value="<?= $row['prob_tipo_6']; ?>" id="cat6_selected" />
							<div class="input-group-append">
								<div class="input-group-text manage_categories" data-location="cat_prob6" data-params="action=new" title="<?= trans('ADD_CATEGORY'); ?>" data-placeholder="<?= trans('ADD_CATEGORY'); ?>" data-toggle="popover" data-placement="top" data-trigger="hover">
									<i class="fas fa-plus"></i>
								</div>
							</div>
						</div>
					</div>

					<label for="profile_form" class="col-md-2 col-form-label col-form-label-sm text-md-right"><?= trans('SCREEN_NAME'); ?></label>
					<div class="form-group col-md-10">
						<select class="form-control sel_none" name="profile_form" id="profile_form">
							<?php
								$profiles = getScreenProfiles($conn);
								foreach ($profiles as $profile) {
									?>
									<option value="<?= $profile['conf_cod']; ?>" 
										<?= ($profile['conf_cod'] == $row['prob_profile_form'] ? " selected" : ""); ?>
									><?= $profile['conf_name']; ?></option>
									<?php
								}
							?>
						</select>
					</div>


					<?php
					/* Ver sobre a barra de formatação*/
					$texto1 = str_replace("\r", "\n", $row['prob_descricao']);
					$texto1 = str_replace("\n", "", $texto1);
					?>
					<label for="descricao" class="col-md-2 col-form-label col-form-label-sm text-md-right"><?= trans('DESCRIPTION'); ?></label>
					<div class="form-group col-md-10">
						<textarea class="form-control" id="descricao" name="descricao" rows="4"><?= $row['prob_descricao']; ?></textarea>
						<small class="form-text text-muted">
							<?= trans('TYPE_OF_ISSUE_DESCRIPTION_HELPER'); ?>.
						</small>
					</div>


					<label class="col-md-2 col-form-label text-md-right" data-toggle="popover" data-placement="top" data-trigger="hover" data-content="<?= trans('HELPER_NEED_AUTHORIZATION'); ?>"><?= firstLetterUp(trans('NEED_AUTHORIZATION')); ?></label>
					<div class="form-group col-md-4 ">
						<div class="switch-field">
							<?php

							$enableOrDisable = ($enableCostConfig ? "" : "disabled");
							$yesChecked = ($row['need_authorization'] == 1 ? "checked" : "");
							$noChecked = (!($row['need_authorization'] == 1) ? "checked" : "");
							?>
							<input type="radio" id="need_authorization" name="need_authorization" value="yes" <?= $yesChecked; ?> <?= $enableOrDisable; ?> />
							<label for="need_authorization"><?= trans('YES'); ?></label>
							<input type="radio" id="need_authorization_no" name="need_authorization" value="no" <?= $noChecked; ?>  <?= $enableOrDisable; ?> />
							<label for="need_authorization_no"><?= trans('NOT'); ?></label>
						</div>
					</div>


					<label class="col-md-2 col-form-label text-md-right" data-toggle="popover" data-placement="top" data-trigger="hover" data-content="<?= trans('HELPER_CARD_IN_DASHBOARD'); ?>"><?= firstLetterUp(trans('CARD_IN_DASHBOARD')); ?></label>
					<div class="form-group col-md-4 ">
						<div class="switch-field">
							<?php
							$enableOrDisable = ($enableCostConfig ? "" : "disabled");
							$yesChecked = ($row['card_in_costdash'] == 1 ? "checked" : "");
							$noChecked = (!($row['card_in_costdash'] == 1) ? "checked" : "");
							?>
							<input type="radio" id="card_in_costdash" name="card_in_costdash" value="yes" <?= $yesChecked; ?> <?= $enableOrDisable; ?> />
							<label for="card_in_costdash"><?= trans('YES'); ?></label>
							<input type="radio" id="card_in_costdash_no" name="card_in_costdash" value="no" <?= $noChecked; ?> <?= $enableOrDisable; ?> />
							<label for="card_in_costdash_no"><?= trans('NOT'); ?></label>
						</div>
					</div>
					

					<label class="col-md-2 col-form-label text-md-right"><?= firstLetterUp(trans('ACTIVE_O')); ?></label>
					<div class="form-group col-md-4 ">
						<div class="switch-field">
							<?php
							$yesChecked = ($row['prob_active'] == 1 ? "checked" : "");
							$noChecked = (!($row['prob_active'] == 1) ? "checked" : "");
							?>
							<input type="radio" id="prob_active" name="prob_active" value="yes" <?= $yesChecked; ?> />
							<label for="prob_active"><?= trans('YES'); ?></label>
							<input type="radio" id="prob_active_no" name="prob_active" value="no" <?= $noChecked; ?> />
							<label for="prob_active_no"><?= trans('NOT'); ?></label>
						</div>
					</div>


					<div class="row w-100"></div>
					<div class="form-group col-md-8 d-none d-md-block">
					</div>
					<div class="form-group col-12 col-md-2 ">
						<input type="hidden" name="cat1_selected" value="" id="cat1_selected" />
						<input type="hidden" name="cat2_selected" value="" id="cat2_selected" />
						<input type="hidden" name="cat3_selected" value="" id="cat3_selected" />
						<input type="hidden" name="cat4_selected" value="" id="cat4_selected" />
						<input type="hidden" name="cat5_selected" value="" id="cat5_selected" />
						<input type="hidden" name="cat6_selected" value="" id="cat6_selected" />
						<input type="hidden" name="cod" value="<?= $cod; ?>">
						<input type="hidden" name="action" id="action" value="edit">
						<button type="submit" id="idSubmit" name="submit" value="edit" class="btn btn-primary btn-block"><?= trans('BT_OK'); ?></button>
					</div>
					<div class="form-group col-12 col-md-2">
						<button type="reset" id="close_details" class="btn btn-secondary btn-block" "><?= trans('BT_CANCEL'); ?></button>
					</div>

				</div>
			</form>
		<?php
		}
		?>
	</div>

	<script src="../../includes/javascript/funcoes-3.0.js"></script>
	<script src="../../includes/components/jquery/jquery.js"></script>
	<script src="../../includes/components/bootstrap/js/bootstrap.bundle.js"></script>
	<script src="../../includes/components/suneditor/node_modules/suneditor/dist/suneditor.min.js"></script>
    <script src="../../includes/components/suneditor/node_modules/suneditor/src/langs/pt_br.js"></script>
	<script src="../../includes/javascript/format_bar.js"></script>
	<script type="text/javascript" charset="utf8" src="../../includes/components/datatables/datatables.js"></script>
	<script src="../../includes/components/bootstrap-select/dist/js/bootstrap-select.min.js"></script>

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
				columnDefs: [{
					searchable: false,
					orderable: false,
					targets: ['editar', 'remover']
				}],
				language: <?= file_get_contents('../../includes/components/datatables/datatables.pt-br.json'); ?>,
				"initComplete": function() {
					var editor = null;
					const editors = [];
					$('[id^="display_"]').each(function() {
						editors.push(displayContent($(this).attr('id')));
					});

					$('[id^="suneditor_display_"]').each(function() {
						$(this).addClass('se-only-display');
					});
				}
			});

			$(function() {
				$('[data-toggle="popover"]').popover({
					html: true
				});
			});

			$('.popover-dismiss').popover({
				trigger: 'focus'
			});


			$('.except_areas:not(td)').on('click', function() {
				var app = 'issues_by_area_4.0.php';

				if ($(this).attr('data-content') != '') {
					$(location).prop('href', app + '?area=' + $(this).attr('data-content'));
					return false;
				}

			}).css('cursor', 'pointer');

			$('.manage').on('click', function() {
				loadInModal($(this).attr('data-location'));
			});

			$('.sel2').selectpicker({
				/* placeholder */
				title: "<?= trans('ALL_A', '', 1); ?>",
				liveSearch: true,
				liveSearchNormalize: true,
				liveSearchPlaceholder: "<?= trans('BT_SEARCH', '', 1); ?>",
				noneResultsText: "<?= trans('NO_RECORDS_FOUND', '', 1); ?> {0}",
				style: "",
				styleBase: "form-control input-select-multi",
			});

			$('.sel_any').selectpicker({
				/* placeholder */
				title: "<?= trans('OCO_SEL_ANY', '', 1); ?>",
				liveSearch: true,
				liveSearchNormalize: true,
				liveSearchPlaceholder: "<?= trans('BT_SEARCH', '', 1); ?>",
				noneResultsText: "<?= trans('NO_RECORDS_FOUND', '', 1); ?> {0}",
				style: "",
				styleBase: "form-control input-select-multi",
			});

			$('.bs_select').selectpicker({
				/* placeholder */
				title: "<?= trans('SEL_SELECT', '', 1); ?>",
				liveSearch: true,
				liveSearchNormalize: true,
				liveSearchPlaceholder: "<?= trans('BT_SEARCH', '', 1); ?>",
				noneResultsText: "<?= trans('NO_RECORDS_FOUND', '', 1); ?> {0}",
				style: "",
				styleBase: "form-control input-select-multi",
			});

			$('.sel_none').selectpicker({
				/* placeholder */
				title: "<?= trans('SEL_NONE', '', 1); ?>",
				liveSearch: true,
				liveSearchNormalize: true,
				liveSearchPlaceholder: "<?= trans('BT_SEARCH', '', 1); ?>",
				noneResultsText: "<?= trans('NO_RECORDS_FOUND', '', 1); ?> {0}",
				style: "",
				styleBase: "form-control input-select-multi",
			});


			if ($("#descricao").length > 0) {
				var editor = render_format_bar('descricao', 100, 'operator');
			}

			/* Identificar se a janela está sendo carregada em uma popup (iframe dentro de uma modal) */
			var isInIframe = (window.location !== window.parent.location) ? true : false;
			
			if (isInIframe) {
				var iframeParent = window.parent.document.getElementById('iframeMain');
				if (!iframeParent) {
					$('#close_details').text($('#label_close').val()).on("click", function() {
						window.parent.closeScriptDetails();
					});
				} else {
					$('#close_details').text($('#label_return').val()).on("click", function() {
						window.history.back();
					});
				}
			} else {
				$('#close_details').text($('#label_return').val()).on("click", function() {
					window.history.back();
				});
			}


			loadCat1();
			loadCat2();
			loadCat3();
			loadCat4();
			loadCat5();
			loadCat6();

			$('.manage_categories').on('click', function() {
				loadInPopup($(this).attr('data-location'), $(this).attr('data-params'));
			});



			if ($('#area').length > 0) {

				$('#area').on('change', function() {

					let selected_areas = $('#area').val();
					
					let options = '';
					let areas = JSON.parse('<?= $receiverAreasJs; ?>');
					areas.forEach(function(val){
						if (selected_areas.indexOf(val.sis_id.toString()) != '-1') {
							options += '<option value="' + val.sis_id + '"';
							
							if (val.sis_id == parseInt('<?= $area_default; ?>')) {
								options += ' selected';
							}
							options +='>' + val.sistema + '</option>';
						}
					});

					$('#area_default').empty().html(options);
					$('#area_default').selectpicker('refresh');
				});
			}

			$(document).on('click', '.btn-edit', function() {
                var id = $(this).data('id');

                if (!/^\d+$/.test(id)) {
                    console.error("Tipo de ID inválido.");
                    return;
                }

                var baseDir = '<?= htmlspecialchars($_SERVER['SCRIPT_NAME'], ENT_QUOTES, 'UTF-8'); ?>';
                var url = new URL(baseDir, window.location.origin);

                url.searchParams.append('action', 'edit');
                url.searchParams.append('cod', id);
                window.location.href = url.href;
            });

			$(document).on('click', '.btn-confirm-delete', function() {
				var id = $(this).data('id');

                if (!/^\d+$/.test(id)) {
                    console.error("Tipo de ID inválido.");
                    return;
                }
				confirmDeleteModal(id);
			});

			$('#idSubmit').on('click', function(e) {
				e.preventDefault();
				var loading = $(".loading");
				$(document).ajaxStart(function() {
					loading.show();
				});
				$(document).ajaxStop(function() {
					loading.hide();
				});

				/* Testar se a variável "editor" foi inicializada */
				if (editor) {
					$('#descricao').val(editor.$.html.get());
				}

				$("#idSubmit").prop("disabled", true);
				$.ajax({
					url: './issues_types_process_4.0.php',
					method: 'POST',
					data: $('#form').serialize(),
					dataType: 'json',
				}).done(function(response) {

					if (!response.success) {
						$('#divResult').html(response.message);
						$('input, select, textarea').removeClass('is-invalid');
						if (response.field_id != "") {
							$('#' + response.field_id).focus().addClass('is-invalid');
						}
						$("#idSubmit").prop("disabled", false);
					} else {

						if (isInIframe && !iframeParent) {
							// window.parent.location.reload();
							window.parent.agroup();
							window.parent.closeScriptDetails();
						} else {
							$('#divResult').html('');
							$('input, select, textarea').removeClass('is-invalid');
							$("#idSubmit").prop("disabled", false);
							var url = '<?= htmlspecialchars($_SERVER['PHP_SELF'], ENT_QUOTES, 'UTF-8') ?>';
							$(location).prop('href', url);
						}
						return false;
					}
				});
				return false;
			});

			$('#idBtIncluir').on("click", function() {
                $('#idLoad').css('display', 'block');

                var baseDir = '<?= htmlspecialchars($_SERVER['SCRIPT_NAME'], ENT_QUOTES, 'UTF-8'); ?>';
                var url = new URL(baseDir, window.location.origin);
                url.searchParams.append('action', 'new');
                window.location.href = url.href;
            });

			$('#bt-cancel').on('click', function() {
                var baseDir = '<?= htmlspecialchars($_SERVER['SCRIPT_NAME'], ENT_QUOTES, 'UTF-8') ?>';
                var url = new URL(baseDir, window.location.origin);
                window.location.href = url.href;
            });
		});

		function bypassCsrf() {
			$('#bypassCsrf').val(1);
		}

		function loadCat1(selected_id = '') {
			$.ajax({
				url: './get_issue_categories.php',
				method: 'POST',
				data: {
					cat_type: 1
				},
				dataType: 'json',
			}).done(function(response) {
				$('#tipo_1').empty().append('<option value=""><?= trans('SEL_TYPE'); ?></option>');
				for (var i in response) {

					var option = '<option value="' + response[i].probt1_cod + '">' + response[i].probt1_desc + '</option>';
					$('#tipo_1').append(option);

					if (selected_id !== '') {
						$('#tipo_1').val(selected_id).change();
					} else
					if ($('#cat1_selected').val() != '') {
						$('#tipo_1').val($('#cat1_selected').val()).change();
					}
				}
			});
		}

		function loadCat2(selected_id = '') {
			$.ajax({
				url: './get_issue_categories.php',
				method: 'POST',
				data: {
					cat_type: 2
				},
				dataType: 'json',
			}).done(function(response) {
				$('#tipo_2').empty().append('<option value=""><?= trans('SEL_TYPE'); ?></option>');
				for (var i in response) {

					var option = '<option value="' + response[i].probt2_cod + '">' + response[i].probt2_desc + '</option>';
					$('#tipo_2').append(option);

					if (selected_id !== '') {
						$('#tipo_2').val(selected_id).change();
					} else
					if ($('#cat2_selected').val() != '') {
						$('#tipo_2').val($('#cat2_selected').val()).change();
					}
				}
			});
		}

		function loadCat3(selected_id = '') {
			$.ajax({
				url: './get_issue_categories.php',
				method: 'POST',
				data: {
					cat_type: 3
				},
				dataType: 'json',
			}).done(function(response) {
				$('#tipo_3').empty().append('<option value=""><?= trans('SEL_TYPE'); ?></option>');
				for (var i in response) {

					var option = '<option value="' + response[i].probt3_cod + '">' + response[i].probt3_desc + '</option>';
					$('#tipo_3').append(option);

					if (selected_id !== '') {
						$('#tipo_3').val(selected_id).change();
					} else
					if ($('#cat3_selected').val() != '') {
						$('#tipo_3').val($('#cat3_selected').val()).change();
					}
				}
			});
		}

		function loadCat4(selected_id = '') {
			$.ajax({
				url: './get_issue_categories.php',
				method: 'POST',
				data: {
					cat_type: 4
				},
				dataType: 'json',
			}).done(function(response) {
				$('#tipo_4').empty().append('<option value=""><?= trans('SEL_TYPE'); ?></option>');
				for (var i in response) {

					var option = '<option value="' + response[i].probt4_cod + '">' + response[i].probt4_desc + '</option>';
					$('#tipo_4').append(option);

					if (selected_id !== '') {
						$('#tipo_4').val(selected_id).change();
					} else
					if ($('#cat4_selected').val() != '') {
						$('#tipo_4').val($('#cat4_selected').val()).change();
					}
				}
			});
		}

		function loadCat5(selected_id = '') {
			$.ajax({
				url: './get_issue_categories.php',
				method: 'POST',
				data: {
					cat_type: 5
				},
				dataType: 'json',
			}).done(function(response) {
				$('#tipo_5').empty().append('<option value=""><?= trans('SEL_TYPE'); ?></option>');
				for (var i in response) {

					var option = '<option value="' + response[i].probt5_cod + '">' + response[i].probt5_desc + '</option>';
					$('#tipo_5').append(option);

					if (selected_id !== '') {
						$('#tipo_5').val(selected_id).change();
					} else
					if ($('#cat5_selected').val() != '') {
						$('#tipo_5').val($('#cat5_selected').val()).change();
					}
				}
			});
		}

		function loadCat6(selected_id = '') {
			$.ajax({
				url: './get_issue_categories.php',
				method: 'POST',
				data: {
					cat_type: 6
				},
				dataType: 'json',
			}).done(function(response) {
				$('#tipo_6').empty().append('<option value=""><?= trans('SEL_TYPE'); ?></option>');
				for (var i in response) {

					var option = '<option value="' + response[i].probt6_cod + '">' + response[i].probt6_desc + '</option>';
					$('#tipo_6').append(option);

					if (selected_id !== '') {
						$('#tipo_6').val(selected_id).change();
					} else
					if ($('#cat6_selected').val() != '') {
						$('#tipo_6').val($('#cat6_selected').val()).change();
					}
				}
			});
		}

		function loadCatLabel(table) {
			$.ajax({
				url: './get_cat_label.php',
				method: 'POST',
				data: {
					cat_table: table
				},
				dataType: 'json',
			}).done(function(response) {
				$('#' + response.field_id).text(response.current_label);
			});
		}


		var idToDelete = null;
		function confirmDeleteModal(id) {
			idToDelete = id;
			$('#deleteModal').modal('show');
		}
		$('#deleteButton').on('click', function() {
			if (idToDelete !== null) {
				deleteData(idToDelete);
			}
		});

		function deleteData(id) {

			var loading = $(".loading");
			$(document).ajaxStart(function() {
				loading.show();
			});
			$(document).ajaxStop(function() {
				loading.hide();
			});

			$.ajax({
				url: './issues_types_process_4.0.php',
				method: 'POST',
				data: {
					cod: id,
					action: 'delete',
					csrf: $('#csrf').val(),
					csrf_session_key: $('#csrf_session_key').val()
				},
				dataType: 'json',
			}).done(function(response) {
				var url = '<?= htmlspecialchars($_SERVER['PHP_SELF'], ENT_QUOTES, 'UTF-8') ?>';
				$(location).prop('href', url);
				return false;
			});
			return false;
		}

		function loadInModal(pageBase) {
			if (!/^[a-zA-Z0-9_-]+$/.test(pageBase)) {
                console.error("Página base inválida.");
                return;
            }
			let url = pageBase + '.php';
			$(location).prop('href', url);
		}

		function loadInPopup(pageBase, params) {

            if (!/^[a-zA-Z0-9_-]+$/.test(pageBase)) {
                console.error("Página base inválida.");
                return;
            }

            // O URLSearchParams analisa e normaliza a string de forma segura
            let safeParams = new URLSearchParams(params);
            let url = pageBase + '.php?' + safeParams.toString();

			x = window.open(url, '', 'dependent=yes,width=800,scrollbars=yes,statusbar=no,resizable=yes');
			x.moveTo(window.parent.screenX + 100, window.parent.screenY + 100);
		}
	</script>
</body>

</html>
