<?php
/* Copyright 2023 Flávio Ribeiro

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
require_once __DIR__ . "/" . "../../includes/safe_session.php";

if (!isset($_SESSION['s_logado']) || $_SESSION['s_logado'] == 0) {
	$_SESSION['session_expired'] = 1;
    echo "<script>top.window.location = '../../index.php'</script>";
	exit;
}

//[undo]require_once __DIR__ . "/" . "../../includes/include_geral_new.inc.php";
require_once __DIR__ . "/" . "../../includes/classes/ConnectPDO.php";

use includes\classes\ConnectPDO;

$conn = ConnectPDO::getInstance();

use includes\classes\AuthNew;
$auth = new AuthNew($_SESSION['s_logado'], $_SESSION['s_nivel'], 1);

$_SESSION['s_page_admin'] = htmlspecialchars($_SERVER['PHP_SELF'], ENT_QUOTES, 'UTF-8');

$suggestions = '[{}]';

$config = getConfig($conn);
$version4 = $config['conf_updated_issues'];
$issues_app = ($version4 ? 'issues_by_area_4.0.php' : 'issues_by_area.php');

$categoriesLabels = [
	1 => $config['conf_prob_tipo_1'],
	2 => $config['conf_prob_tipo_2'],
	3 => $config['conf_prob_tipo_3'],
	4 => $config['conf_prob_tipo_4'],
	5 => $config['conf_prob_tipo_5'],
	6 => $config['conf_prob_tipo_6']
];


$categories[] = ["tag" => $config['conf_prob_tipo_1'], "value" => 1];
$categories[] = ["tag" => $config['conf_prob_tipo_2'], "value" => 2];
$categories[] = ["tag" => $config['conf_prob_tipo_3'], "value" => 3];
$categories[] = ["tag" => $config['conf_prob_tipo_4'], "value" => 4];
$categories[] = ["tag" => $config['conf_prob_tipo_5'], "value" => 5];
$categories[] = ["tag" => $config['conf_prob_tipo_6'], "value" => 6];
$categories = json_encode($categories);	

$categories_setted = $config['conf_cat_chain_at_opening'];
$textCategoriesSetted = trans('NO_PRE_FILTERS_DEFINED');
if (!empty($categories_setted)) {
	$textCategoriesSetted = "<ol class='categories_setted'>";
	$array_categories_setted = explode(',', $categories_setted);
	foreach ($array_categories_setted as $cat) {
		$textCategoriesSetted .= "<li>" . $categoriesLabels[$cat] . "</li>";
	}
	$textCategoriesSetted .= "</ol>";
}

?>
<!DOCTYPE html>
<html lang="pt-BR">

<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1.0">
	<link rel="stylesheet" type="text/css" href="../../includes/css/estilos.css" />
	<link rel="stylesheet" type="text/css" href="../../includes/components/datatables/datatables.min.css" />
	<link rel="stylesheet" type="text/css" href="../../includes/css/my_datatables.css" />
	<link rel="stylesheet" type="text/css" href="../../includes/css/switch_radio.css" />
	<link rel="stylesheet" type="text/css" href="../../includes/components/bootstrap/custom.css" />
	<link rel="stylesheet" type="text/css" href="../../includes/components/fontawesome/css/all.min.css" />
	<link rel="stylesheet" type="text/css" href="../../includes/components/jquery/jquery.amsify.suggestags-master/css/amsify.suggestags.css" />
	<link rel="stylesheet" type="text/css" href="../../includes/components/bootstrap-select/dist/css/bootstrap-select.min.css" />
    <link rel="stylesheet" type="text/css" href="../../includes/css/my_bootstrap_select.css" />
	<link rel="stylesheet" type="text/css" href="../../includes/css/estilos_custom.css" />


	<style>
		li.area_admins {
			line-height: 1.5em;
		}

		td.admins {
			min-width: 15%;
		}
		td.col_check {
			max-width: 5%;
		}

		.area-ban:before {
            font-family: "Font Awesome\ 5 Free";
            content: "\f05e";
            font-weight: 900;
            font-size: 16px;
        }
		.area-info:before {
            font-family: "Font Awesome\ 5 Free";
            content: "\f05a";
            font-weight: 900;
            font-size: 16px;
        }

		.container-switch {
			position: relative;
		}

		.switch-next-checkbox {
			position: absolute;
			top: 0;
			left: 140px;
			z-index: 1;
		}
		
	</style>

	<title><?= APP_NAME; ?>&nbsp;<?= VERSAO; ?></title>
</head>

<body>
	
	<div class="container">
		<div id="idLoad" class="loading" style="display:none"></div>
	</div>

	<div id="divResult"></div>


	<div class="container-fluid">
		<h4 class="my-4"><i class="fas fa-headset text-secondary"></i>&nbsp;<?= trans('SERVICE_AREAS'); ?></h4>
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


		$query = "SELECT s.*, c.*, w.* FROM sistemas AS s 
					LEFT JOIN configusercall as c on s.sis_screen = c.conf_cod 
					LEFT JOIN worktime_profiles as w on w.id = s.sis_wt_profile ";

		$adminsText = "";
		if (!empty($cod)){
			$query .= " WHERE sis_id = :cod ";

			/* Area admins */
			$area_admins = [];
			$area_admins = getAreaAdmins($conn, $cod);
			foreach ($area_admins as $admin) {
				if (strlen((string)$adminsText)) $adminsText .=",";
				$adminsText .= $admin['user_id'];
			}

			$arrayUsers = [];

			$areaInfo = getAreaInfo($conn, $cod);
			$onlyOpenArea = (!empty($areaInfo) && $areaInfo['atende'] == 0 ? true: false);
			
			/**
			 * Se a área de de nível somente abertura, as sugestões podem ser qualquer usuário de nível somente abertura
			 */
			if ($onlyOpenArea) {
				$possibleUsers = getOnlyOpenUsers($conn);
			} else {
				$possibleUsers = getUsersByArea($conn, $cod, false, null, null);
			}

			if (count($possibleUsers)) {
				foreach ($possibleUsers as $user) {
					$arrayUsers[] = ["tag" => $user['nome'], "value" => $user['user_id']];
				}
			}

			/* Sugestões para a seleção de usuários administradores */
			$suggestions = json_encode($arrayUsers);	
		}


		$query .= " ORDER  BY sistema";
		try {
			$resultado = $conn->prepare($query);
			if (!empty($cod)) {
				$resultado->bindParam(':cod', $cod, \PDO::PARAM_INT);
			}
			$resultado->execute();
			
		} catch (\Exception $e) {
			echo message('danger', 'Ooops!', trans('SOME_ERROR_DONT_PROCEED'), '');
			return false;
		}

		$registros = $resultado->rowCount();

		if (empty($action) && !isset($_POST['submit'])) {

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
			<?= csrf_input(); ?>
			<?php
			if ($registros == 0) {
				echo message('info', '', trans('NO_RECORDS_FOUND'), '', '', true);
			} else {

			?>
				<table id="table_lists" class="stripe hover order-column row-border" border="0" cellspacing="0" width="100%">

					<thead>
						<tr class="header">
							<td class="line area"><?= trans('AREA'); ?></td>
							<td class="line col_check" width="8%"><?= trans('PROCESS_TICKETS'); ?></td>
							<td class="line dynamic_mode"><?= trans('OPENING_MODE_DYNAMIC'); ?></td>
							<td class="line subject"><?= trans('ACCESS_MODULES'); ?></td>
							<td class="line admins" width="15%"><?= trans('MANAGERS'); ?></td>
							<td class="line screen_profile"><?= trans('COL_SCREEN_PROFILE'); ?></td>
							<td class="line wc_profile"><?= trans('WORKTIME_PROFILE'); ?></td>
							<td class="line col_check" width="8%"><?= trans('ACTIVE_O'); ?></td>
							<td class="line editar"><?= trans('PROBLEM_TYPES'); ?></td>
							<td class="line editar"><?= trans('BT_EDIT'); ?></td>
							<td class="line remover"><?= trans('BT_REMOVE'); ?></td>
						</tr>
					</thead>
					<tbody>
						<?php
						
						foreach ($resultado->fetchall() as $row) {
							$process_tickets = ($row['sis_atende'] ? '<span class="text-success"><i class="fas fa-check"></i></span>' : '');

							$dynamic_mode = ($row['sis_opening_mode'] == 2 ? '<span class="text-success"><i class="fas fa-check"></i></span>' : '');

							$disableViewIssues = (!$row['sis_atende'] ? ' disabled': '');


							$rowClass = (!empty($disableViewIssues) ? 'text-secondary area-ban' : 'text-info area-info');
							$popoverIssues = (empty($disableViewIssues) ? 'data-toggle="popover" data-placement="top" data-trigger="hover" data-content="' . trans("SEE_THE_TYPES_OF_ISSUES_FOR_THIS_AREA") . '"': '');

							$lstatus = ($row['sis_status'] == 1 ? '<span class="text-success"><i class="fas fa-check"></i></span>' : '');

							$textScreen = ($row['conf_name'] == "" ? trans('ALL_FIELDS_SCREEN') : $row['conf_name']);
							$modulesText = "";
							$modules = [];
							$modules[] = (getModuleAccess($conn, 1, $row['sis_id']) ? trans('MOD_TICKETS') : "");
							$modules[] = (getModuleAccess($conn, 2, $row['sis_id']) ? trans('MOD_INVENTORY') : "");
							foreach ($modules as $mod) {
								if (!empty($mod))
									$modulesText .= '<li class="area_admins">' . $mod ?? '' . '</li>';
							}
							/* Administradores da área */
							$admins = [];
							$admins = getAreaAdmins($conn, $row['sis_id']);
							$adminsNames = "";
							if (count($admins)) {
								?>
								<ol>
								<?php
								foreach ($admins as $admin) {
									$adminsNames .= '<li class="area_admins">' . $admin['nome'] ?? '' . '</li>';
								}
								?>
								</ol>
								<?php
							}
							?>
							<tr>
								<td class="line"><?= $row['sistema']; ?></td>
								<td class="line"><?= $process_tickets; ?></td>
								<td class="line"><?= $dynamic_mode; ?></td>
								<td class="line"><?= $modulesText; ?></td>
								<td class="line admins"><?= $adminsNames; ?></td>
								<td class="line"><?= NVL($textScreen); ?></td>
								<td class="line"><?= $row['name']; ?></td>
								<td class="line"><?= $lstatus; ?></td>

								<td class="line">
									<button type="button" 
											class="btn btn-sm btn-issues <?= $rowClass; ?>" 
											<?= $popoverIssues; ?> <?= $disableViewIssues; ?>
											data-id="<?= $row['sis_id']; ?>">
									</button>
								</td>
								<td class="line">
									<button type="button" 
											class="btn btn-secondary btn-sm btn-edit" 
											data-id="<?= $row['sis_id']; ?>">
										<?= trans('BT_EDIT'); ?>
									</button>
								</td>
								<td class="line">
									<button type="button" 
											class="btn btn-danger btn-sm btn-confirm-delete" 
											data-id="<?= $row['sis_id']; ?>">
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
		if (!empty($action) && $action == "new" && !isset($_POST['submit'])) {

			?>
			<h6><?= trans('NEW_RECORD'); ?></h6>
			<form method="post" action="<?= htmlspecialchars($_SERVER['PHP_SELF'], ENT_QUOTES, 'UTF-8'); ?>" id="form">
				<?= csrf_input(); ?>
				<div class="form-group row my-4">


					<label for="area" class="col-sm-2 col-md-2 col-form-label text-md-right"><?= trans('AREA'); ?></label>
					<div class="form-group col-md-4">
						<input type="text" class="form-control" id="area" name="area" required placeholder="<?= trans('PLACEHOLDER_AREA_NAME'); ?>" />
						<div class="invalid-feedback">
							<?= trans('MANDATORY_FIELD'); ?>
						</div>
					</div>

					<label class="col-md-2 col-form-label text-md-right" data-toggle="popover" data-placement="top" data-trigger="hover" data-content="<?= trans('UNCHECK_IF_ENDUSER_AREA'); ?>"><?= firstLetterUp(trans('PROCESS_TICKETS')); ?></label>
					<div class="form-group col-md-4 ">
						<div class="switch-field">
							<?php
							$yesChecked = "checked";
							$noChecked = "";
							?>
							<input type="radio" id="process_tickets" name="process_tickets" value="yes" <?= $yesChecked; ?> />
							<label for="process_tickets"><?= trans('YES'); ?></label>
							<input type="radio" id="process_tickets_no" name="process_tickets" value="no" <?= $noChecked; ?> />
							<label for="process_tickets_no"><?= trans('NOT'); ?></label>
						</div>
					</div>


					<label for="email" class="col-sm-2 col-md-2 col-form-label text-md-right"><?= trans('COL_EMAIL'); ?></label>
					<div class="form-group col-md-4">
						<input type="email" class="form-control" id="email" name="email" required placeholder="<?= trans('PLACEHOLDER_AREA_EMAIL'); ?>" />
						<div class="invalid-feedback">
							<?= trans('MANDATORY_FIELD'); ?>
						</div>
					</div>

					<label for="screen_profile" class="col-md-2 col-form-label text-md-right"><?= trans('SCREEN_NAME'); ?></label>
					<div class="form-group col-md-4">
						<select class="form-control " id="screen_profile" name="screen_profile" >
							<option value=""><?= trans('SEL_SCREEN'); ?></option>
							<?php
							$sql = "select * from configusercall order by conf_name";
							$commit = $conn->query($sql);
							foreach ($commit->fetchAll() as $row) {
								print "<option value=" . $row['conf_cod'] . ">" . $row["conf_name"] . "</option>";
							}
							?>
						</select>
					</div>


					

					<label for="wt_profile" class="col-md-2 col-form-label text-md-right"><?= trans('WORKTIME_PROFILE'); ?></label>
					<div class="form-group col-md-4">
						<select class="form-control " id="wt_profile" name="wt_profile" required>
							<?php
							$sql = "SELECT id, name, is_default FROM worktime_profiles ORDER BY name ";
							$result = $conn->query($sql);
							foreach ($result->fetchAll() as $rowWT) {
								print "<option value = '" . $rowWT['id'] . "' ";
								if ($rowWT['is_default'] == 1) print " selected";
								print ">" . $rowWT['name'] . "</option>";
							}
							?>
						</select>
					</div>

					<label for="months" class="col-sm-2 col-md-2 col-form-label text-md-right" data-toggle="popover" data-placement="top" data-trigger="hover" data-content="<?= trans('HELPER_AREA_MONTHS_DONE'); ?>"><?= trans('AREA_MONTHS_DONE'); ?></label>
					<div class="form-group col-md-4">
						<input type="number" min="1" class="form-control" id="months" name="months" value="12" required placeholder="<?= trans('FIELD_TIME_MONTH'); ?>" />
					</div>


					<label class="col-md-2 col-form-label text-md-right" data-toggle="popover" data-placement="top" data-trigger="hover" data-content="<?= trans('HELPER_OPENING_MODE_DYNAMIC'); ?>"><?= firstLetterUp(trans('OPENING_MODE_DYNAMIC')); ?></label>
					<div class="form-group col-md-4 ">
						<div class="switch-field">
							<?php
							$yesChecked = "checked";
							$noChecked = "";
							?>
							<input type="radio" id="dynamic_mode" name="dynamic_mode" value="yes" <?= $yesChecked; ?> />
							<label for="dynamic_mode"><?= trans('YES'); ?></label>
							<input type="radio" id="dynamic_mode_no" name="dynamic_mode" value="no" <?= $noChecked; ?> />
							<label for="dynamic_mode_no"><?= trans('NOT'); ?></label>
						</div>
					</div>

					<label class="col-md-2 col-form-label text-md-right"><?= firstLetterUp(trans('ACTIVE_O')); ?></label>
					<div class="form-group col-md-4 ">
						<div class="switch-field">
							<?php
							$yesChecked = "checked";
							$noChecked = "";
							?>
							<input type="radio" id="area_active" name="area_active" value="yes" <?= $yesChecked; ?> />
							<label for="area_active"><?= trans('YES'); ?></label>
							<input type="radio" id="area_active_no" name="area_active" value="no" <?= $noChecked; ?> />
							<label for="area_active_no"><?= trans('NOT'); ?></label>
						</div>
					</div>



					<label class="col-md-2 col-form-label text-md-right" data-toggle="popover" data-placement="top" data-trigger="hover" data-content="<?= trans('USE_OWN_CATEGORIES_FILTERS_CONFIG'); ?>"><?= firstLetterUp(trans('USE_OWN_CATEGORIES_FILTERS_CONFIG')); ?></label>
					<div class="form-group col-md-10 ">
						<div class="switch-field">
							<?php
							$yesChecked = "";
							$noChecked = "checked";
							?>
							<input type="radio" id="pre_filters_own_config" name="pre_filters_own_config" value="yes" <?= $yesChecked; ?> />
							<label for="pre_filters_own_config"><?= trans('YES'); ?></label>
							<input type="radio" id="pre_filters_own_config_no" name="pre_filters_own_config" value="no" <?= $noChecked; ?> />
							<label for="pre_filters_own_config_no"><?= trans('NOT'); ?></label>
						</div>
					</div>


					<label class="col-md-2 col-form-label text-md-right" data-toggle="popover" data-placement="top" data-trigger="hover" data-content="<?= trans('HELPER_OPENING_PRE_FILTERS_TO_ISSUES'); ?>"><?= trans('OPENING_PRE_FILTERS_TO_ISSUES'); ?></label>
					<div class="form-group col-md-10">
						<input type="text" class="form-control " id="pre_filters" name="pre_filters" value="" placeholder="<?= trans('ADD_OR_REMOVE'); ?>" />
						<small class="form-text text-muted"><?= trans('LEAVE_BLANK_TO_IGNORE_PRE_FILTERS'); ?></small>
					</div>

					<h6 class="w-100 mt-5 mb-4 ml-5 border-top p-4"><i class="fas fa-project-diagram text-secondary"></i>&nbsp;<?= firstLetterUp(trans('ACCESS_MODULES')); ?></h6>
					<label class="col-md-2 col-form-label text-md-right" data-toggle="popover" data-placement="top" data-trigger="hover" data-content="<?= trans('MOD_TICKETS'); ?>"><?= trans('MOD_TICKETS'); ?></label>
					<div class="form-group col-md-4 ">
						<div class="switch-field">
							<?php
							$yesChecked = "checked";
							$noChecked = "";
							?>
							<input type="radio" id="mod_tickets" name="mod_tickets" value="yes" <?= $yesChecked; ?> />
							<label for="mod_tickets"><?= trans('YES'); ?></label>
							<input type="radio" id="mod_tickets_no" name="mod_tickets" value="no" <?= $noChecked; ?> />
							<label for="mod_tickets_no"><?= trans('NOT'); ?></label>
						</div>
					</div>

					<label class="col-md-2 col-form-label text-md-right" data-toggle="popover" data-placement="top" data-trigger="hover" data-content="<?= trans('MOD_INVENTORY'); ?>"><?= trans('MOD_INVENTORY'); ?></label>
					<div class="form-group col-md-4 ">
						<div class="switch-field">
							<?php
							$yesChecked = "checked";
							$noChecked = "";
							?>
							<input type="radio" id="mod_inventory" name="mod_inventory" value="yes" <?= $yesChecked; ?> />
							<label for="mod_inventory"><?= trans('YES'); ?></label>
							<input type="radio" id="mod_inventory_no" name="mod_inventory" value="no" <?= $noChecked; ?> />
							<label for="mod_inventory_no"><?= trans('NOT'); ?></label>
						</div>
					</div>


					<!-- Link para adicionar filtro de clientes e unidades -->
					<label class="col-sm-6 col-md-6 col-form-label col-form-label-sm text-md-right toggle_show "><?= trans('ASSETS_CLIENT_LIMIT_ACCESS'); ?></label>
					<div class="form-group col-md-6 toggle_show">
						<a href="javascript:void(0);" class="add_button_new_client" title="<?= trans('ADD'); ?>"><i class="fa fa-plus"></i></a>
					</div>


				</div>

					<!-- Receberá as linhas de clientes e unidades -->
				<div id="new_clients" class="form-group row my-4 new_clients"></div>


				<div class="form-group row my-4 " id="div_send_receive_areas"></div>
				<div class="form-group row my-4 ">


					<div class="row w-100"></div>
					<div class="form-group col-md-8 d-none d-md-block">
					</div>
					<div class="form-group col-12 col-md-2 ">

						<input type="hidden" name="action" id="action" value="new">
						<input type="hidden" name="pre_filters_hidden" id="pre_filters_hidden" value="">
						<input type="hidden" name="prefilter_global" id="prefilter_global" value="<?= trans('PLACEHOLDER_GLOBAL_PRE_FILTER_CONFIG'); ?>">
						<input type="hidden" name="prefilter_placeholder" id="prefilter_placeholder" value="<?= trans('ADD_OR_REMOVE'); ?>">
						<button type="submit" id="idSubmit" name="submit" class="btn btn-primary btn-block"><?= trans('BT_OK'); ?></button>
					</div>
					<div class="form-group col-12 col-md-2">
						<button type="reset" class="btn btn-secondary btn-block" onClick="parent.history.back();"><?= trans('BT_CANCEL'); ?></button>
					</div>


				</div>
			</form>
		<?php
		} else

		if (!empty($action) && $action == "edit" && empty($_POST['submit'])) {

			$row = $resultado->fetch();
		?>
			<h6><?= trans('BT_EDIT'); ?></h6>
			<form method="post" action="<?= htmlspecialchars($_SERVER['PHP_SELF'], ENT_QUOTES, 'UTF-8'); ?>" id="form">
				<?= csrf_input(); ?>

				<div class="form-group row my-4">


					<label for="area" class="col-sm-2 col-md-2 col-form-label text-md-right"><?= trans('AREA'); ?></label>
					<div class="form-group col-md-4">
						<input type="text" class="form-control" id="area" name="area" value="<?= $row['sistema']; ?>" placeholder="<?= trans('PLACEHOLDER_AREA_NAME'); ?>" />
						<div class="invalid-feedback">
							<?= trans('MANDATORY_FIELD'); ?>
						</div>
					</div>


					<label class="col-md-2 col-form-label text-md-right" data-toggle="popover" data-placement="top" data-trigger="hover" data-content="<?= trans('UNCHECK_IF_ENDUSER_AREA'); ?>"><?= firstLetterUp(trans('PROCESS_TICKETS')); ?></label>
					<div class="form-group col-md-4 ">
						<div class="switch-field">
							<?php
							$yesChecked = ($row['sis_atende'] == 1 ? "checked" : "");
							$noChecked = (!($row['sis_atende'] == 1) ? "checked" : "");
							?>
							<input type="radio" id="process_tickets" name="process_tickets" value="yes" <?= $yesChecked; ?> />
							<label for="process_tickets"><?= trans('YES'); ?></label>
							<input type="radio" id="process_tickets_no" name="process_tickets" value="no" <?= $noChecked; ?> />
							<label for="process_tickets_no"><?= trans('NOT'); ?></label>
						</div>
					</div>


					<label for="email" class="col-sm-2 col-md-2 col-form-label text-md-right"><?= trans('COL_EMAIL'); ?></label>
					<div class="form-group col-md-4">
						<input type="email" class="form-control" id="email" name="email" value="<?= $row['sis_email']; ?>" placeholder="<?= trans('COL_EMAIL'); ?>" />
						<div class="invalid-feedback">
							<?= trans('MANDATORY_FIELD'); ?>
						</div>
					</div>

					<label for="screen_profile" class="col-md-2 col-form-label text-md-right"><?= trans('SCREEN_NAME'); ?></label>
					<div class="form-group col-md-4">
						<select class="form-control " id="screen_profile" name="screen_profile" >
							<?php

							print "<option value=''>" . trans('SEL_SCREEN') . "</option>";
							$sql2 = "select * from configusercall order by conf_name";
							$commit2 = $conn->query($sql2);
							foreach ($commit2->fetchall() as $rowB) {
								print "<option value=" . $rowB["conf_cod"] . "";

								/* Para não passar valor nulo para o getScreenInfo */
								if (isset($row['sis_screen'])) {
									if ($rowB['conf_cod'] == getScreenInfo($conn, $row['sis_screen'])['conf_cod']) {
										print " selected";
									}
								}
								print ">" . $rowB["conf_name"] . "</option>";
							} 
							?>
						</select>

					</div>


					<label for="wt_profile" class="col-md-2 col-form-label text-md-right"><?= trans('WORKTIME_PROFILE'); ?></label>
					<div class="form-group col-md-4">
						<select class="form-control " id="wt_profile" name="wt_profile" required>
							<?php
							$sql = "SELECT id, name, is_default FROM worktime_profiles ORDER BY name ";
							$result = $conn->query($sql);
							foreach ($result->fetchall() as $rowWT) {
								?>
								<option value="<?= $rowWT['id']; ?>" <?= ($rowWT['id'] == $row['sis_wt_profile'] ? 'selected' : ''); ?>><?= $rowWT['name']; ?></option>
								<?php
							}
							?>
						</select>
					</div>


					<label for="months" class="col-sm-2 col-md-2 col-form-label text-md-right" data-toggle="popover" data-placement="top" data-trigger="hover" data-content="<?= trans('HELPER_AREA_MONTHS_DONE'); ?>"><?= trans('AREA_MONTHS_DONE'); ?></label>
					<div class="form-group col-md-4">
						<input type="number" min="1" class="form-control" id="months" name="months" value="<?= $row['sis_months_done']; ?>" placeholder="<?= trans('FIELD_TIME_MONTH'); ?>" />
					</div>

					<label class="col-md-2 col-form-label text-md-right" data-toggle="popover" data-placement="top" data-trigger="hover" data-content="<?= trans('HELPER_OPENING_MODE_DYNAMIC'); ?>"><?= firstLetterUp(trans('OPENING_MODE_DYNAMIC')); ?></label>
					<div class="form-group col-md-4 ">
						<div class="switch-field">
							<?php
							$yesChecked = ($row['sis_opening_mode'] == 2 ? "checked" : "");
							$noChecked = (!($row['sis_opening_mode'] == 2) ? "checked" : "");
							?>
							<input type="radio" id="dynamic_mode" name="dynamic_mode" value="yes" <?= $yesChecked; ?> />
							<label for="dynamic_mode"><?= trans('YES'); ?></label>
							<input type="radio" id="dynamic_mode_no" name="dynamic_mode" value="no" <?= $noChecked; ?> />
							<label for="dynamic_mode_no"><?= trans('NOT'); ?></label>
						</div>
					</div>

					<label class="col-md-2 col-form-label text-md-right"><?= firstLetterUp(trans('ACTIVE_O')); ?></label>
					<div class="form-group col-md-4 ">
						<div class="switch-field">
							<?php
							$yesChecked = ($row['sis_status'] == 1 ? "checked" : "");
							$noChecked = (!($row['sis_status'] == 1) ? "checked" : "");
							?>
							<input type="radio" id="area_active" name="area_active" value="yes" <?= $yesChecked; ?> />
							<label for="area_active"><?= trans('YES'); ?></label>
							<input type="radio" id="area_active_no" name="area_active" value="no" <?= $noChecked; ?> />
							<label for="area_active_no"><?= trans('NOT'); ?></label>
						</div>
					</div>

					<label class="col-md-2 col-form-label text-md-right" data-toggle="popover" data-placement="top" data-trigger="hover" data-content="<?= trans('USE_OWN_CATEGORIES_FILTERS_CONFIG'); ?>"><?= firstLetterUp(trans('USE_OWN_CATEGORIES_FILTERS_CONFIG')); ?></label>
					<div class="form-group col-md-10 ">
						<div class="switch-field">
							<?php
							$yesChecked = ($row['use_own_config_cat_chain'] == 1 ? "checked" : "");
							$noChecked = (!($row['use_own_config_cat_chain'] == 1) ? "checked" : "");
							?>
							<input type="radio" id="pre_filters_own_config" name="pre_filters_own_config" value="yes" <?= $yesChecked; ?> />
							<label for="pre_filters_own_config"><?= trans('YES'); ?></label>
							<input type="radio" id="pre_filters_own_config_no" name="pre_filters_own_config" value="no" <?= $noChecked; ?> />
							<label for="pre_filters_own_config_no"><?= trans('NOT'); ?></label>
						</div>
					</div>

					<label class="col-md-2 col-form-label text-md-right" data-toggle="popover" data-placement="top" data-trigger="hover" data-content="<?= trans('HELPER_OPENING_PRE_FILTERS_TO_ISSUES'); ?>"><?= trans('OPENING_PRE_FILTERS_TO_ISSUES'); ?></label>
					<div class="form-group col-md-10">
						<input type="text" class="form-control " id="pre_filters" name="pre_filters" value="<?= $areaInfo['sis_cat_chain_at_opening']; ?>" placeholder="<?= trans('ADD_OR_REMOVE'); ?>" />
						<small class="form-text text-muted"><?= trans('LEAVE_BLANK_TO_IGNORE_PRE_FILTERS'); ?></small>
					</div>


					<div class="h6 w-100 my-4 border-top p-4"><i class="fa fa-project-diagram text-secondary"></i>&nbsp;<?= firstLetterUp(trans('ACCESS_MODULES')); ?>:</div>
					<label class="col-md-2 col-form-label text-md-right" data-toggle="popover" data-placement="top" data-trigger="hover" data-content="<?= trans('MOD_TICKETS'); ?>"><?= trans('MOD_TICKETS'); ?></label>
					<div class="form-group col-md-4 ">
						<div class="switch-field">
							<?php
							$yesChecked = (getModuleAccess($conn, 1, $cod) ? "checked" : "");
							$noChecked = (!(getModuleAccess($conn, 1, $cod)) ? "checked" : "");
							?>
							<input type="radio" id="mod_tickets" name="mod_tickets" value="yes" <?= $yesChecked; ?> />
							<label for="mod_tickets"><?= trans('YES'); ?></label>
							<input type="radio" id="mod_tickets_no" name="mod_tickets" value="no" <?= $noChecked; ?> />
							<label for="mod_tickets_no"><?= trans('NOT'); ?></label>
						</div>
					</div>

					<label class="col-md-2 col-form-label text-md-right" data-toggle="popover" data-placement="top" data-trigger="hover" data-content="<?= trans('MOD_INVENTORY'); ?>"><?= trans('MOD_INVENTORY'); ?></label>
					<div class="form-group col-md-4 ">
						<div class="switch-field">
							<?php
							$yesChecked = (getModuleAccess($conn, 2, $cod) ? "checked" : "");
							$noChecked = (!(getModuleAccess($conn, 2, $cod)) ? "checked" : "");
							?>
							<input type="radio" id="mod_inventory" name="mod_inventory" value="yes" <?= $yesChecked; ?> />
							<label for="mod_inventory"><?= trans('YES'); ?></label>
							<input type="radio" id="mod_inventory_no" name="mod_inventory" value="no" <?= $noChecked; ?> />
							<label for="mod_inventory_no"><?= trans('NOT'); ?></label>
						</div>
					</div>

					<!-- Link para adicionar filtro de clientes e unidades -->
					<label class="col-sm-6 col-md-6 col-form-label col-form-label-sm text-md-right toggle_show"><?= trans('ASSETS_CLIENT_LIMIT_ACCESS'); ?></label>
					<div class="form-group col-md-6 toggle_show">
						<a href="javascript:void(0);" class="add_button_new_client" title="<?= trans('ADD'); ?>"><i class="fa fa-plus"></i></a>
					</div>


					<?php
						$clients = getAreaAllowedClients($conn, $cod);
						if (count($clients)) {
							
							$i = 0;
							?>
								<label class="col-sm-2 col-md-2 col-form-label col-form-label-sm text-md-right toggle_show"></label>
							<?php
							foreach ($clients as $client) {
								$allowedUnits = array_column(getAreaAllowedUnits($conn, $cod, $client['inst_client']), 'unit_id');	
								if ($i != 0) {
									?>
										<label class="col-sm-2 col-md-2 col-form-label col-form-label-sm text-md-right toggle_show"></label>
									<?php
								}
								?>
									<div class="form-group col-md-4 toggle_show">
										<div class="field_wrapper_specs" id="field_wrapper_specs">
												
											<select class="form-control bs-select sel-control disableControl" name="asset_client[]" id="asset_client<?= $i; ?>">
												<option value="<?= $client['inst_client']; ?>" selected ><?= $client['nickname']; ?></option>
											
											</select>
											<small class="form-text text-muted"><?= trans('CLIENT'); ?></small>
										</div>
									</div>

									<div class="form-group col-md-5 toggle_show">
										<select class="form-control bs-select disableControl" name="asset_unit[]" id="asset_unit<?= $i; ?>_asset_unit<?= $i; ?>" multiple="multiple">

											<?php
												$units = getUnits($conn, null, null, $client['inst_client']);
												foreach ($units as $unit) {
													?>
													<option value="<?= $unit['inst_cod']; ?>"
													<?= (in_array($unit['inst_cod'], $allowedUnits) ? " selected" : ""); ?>
													><?= $unit['inst_nome']; ?></option>
													<?php
												}
											?>
										</select>
										<small class="form-text text-muted"><?= trans('UNITS'); ?></small>
									</div>

									<div class="form-group col-md-1 toggle_show"> <!-- container-form-line -->
										<!-- <div class="switch-next-checkbox"> -->
											<input type="checkbox" name="deleteClientLimitation[]" value="<?= $client['inst_client']; ?>">&nbsp;<span class="align-top"><i class="fas fa-trash-alt text-danger" title="<?= trans('REMOVE'); ?>"></i></span>
										<!-- </div> -->
									</div>
									<div class="w-100"></div>
								<?php
								$i++;
							}
						}
					?>



				</div>

				<!-- Receberá as linhas de clientes e unidades -->
				<div id="new_clients" class="form-group row my-4 new_clients toggle_show"></div>


				<div class="form-group row my-4">

					<!-- Managers | Gerentes -->
					<div class="h6 w-100 my-4 border-top p-4 help-tip" title="<?= trans('MANAGERS'); ?>" data-toggle="popover" data-placement="top" data-trigger="hover" data-content="<?= trans('HELPER_AREA_ADMINS_AREAS'); ?>"><i class="fas fa-user-tie text-secondary"></i>&nbsp;<?= trans('MANAGERS'); ?>:</div>
					
					<label class="col-md-2 col-form-label col-form-label-sm text-md-right" ><?= trans('MNL_USUARIOS'); ?></label>
					<div class="form-group col-md-10">
						<input type="text" class="form-control " id="area_admins" name="area_admins" value="<?= $adminsText; ?>" placeholder="<?= trans('ADD_OR_REMOVE'); ?>" />
						<div class="invalid-feedback">
							<?= trans('ERROR_MIN_SIZE_OF_TAGNAME'); ?>
						</div>
					</div>
				
				</div>
				<div class="form-group row my-4 " id="div_send_receive_areas"></div>
				
				
				<div class="form-group row my-4 ">


					<input type="hidden" name="cod" id="cod" value="<?= $cod; ?>">
					<input type="hidden" name="prefilter_global" id="prefilter_global" value="<?= trans('PLACEHOLDER_GLOBAL_PRE_FILTER_CONFIG'); ?>">
					<input type="hidden" name="prefilter_placeholder" id="prefilter_placeholder" value="<?= trans('ADD_OR_REMOVE'); ?>">

					<input type="hidden" name="pre_filters_hidden" id="pre_filters_hidden" value="">
					<input type="hidden" name="action" id="action" value="edit">

					<div class="row w-100"></div>
					<div class="form-group col-md-8 d-none d-md-block">
					</div>
					<div class="form-group col-12 col-md-2 ">
						<button type="submit" id="idSubmit" name="submit" value="edit" class="btn btn-primary btn-block"><?= trans('BT_OK'); ?></button>
					</div>
					<div class="form-group col-12 col-md-2">
						<button type="reset" class="btn btn-secondary btn-block" onClick="parent.history.back();"><?= trans('BT_CANCEL'); ?></button>
					</div>

				</div>
			</form>
		<?php
		}
		?>
	</div>

	<script src="../../includes/javascript/funcoes-3.0.js"></script>
	<script src="../../includes/components/jquery/jquery.js"></script>
	<script src="../../includes/components/jquery/jquery.initialize.min.js"></script>
	<script src="../../includes/components/bootstrap/js/bootstrap.bundle.min.js"></script>
    <script src="../../includes/components/bootstrap-select/dist/js/bootstrap-select.min.js"></script>

	<script type="text/javascript" charset="utf8" src="../../includes/components/datatables/datatables.js"></script>
	<script src="../../includes/components/jquery/jquery.amsify.suggestags-master/js/jquery.amsify.suggestags.js"></script>

	<script type="text/javascript">
		$(function() {

			$.ajaxSetup({
				headers: {
					'X-CSRF-Token': '<?= $_SESSION['csrf_token_ajax'] ?? '' ?>'
				}
			});

			$('#table_lists').DataTable({
				language: <?= file_get_contents('../../includes/components/datatables/datatables.pt-br.json'); ?>,
				paging: true,
				deferRender: true,
				// order: [0, 'DESC'],
				columnDefs: [{
					searchable: false,
					orderable: false,
					targets: ['editar', 'remover']
				}],
				
			});

			$.fn.selectpicker.Constructor.BootstrapVersion = '4';
			$('.bs-select').selectpicker({
				/* placeholder */
				title: "<?= trans('SEL_SELECT', '', 1); ?>",
				liveSearch: true,
				actionsBox: true,
				deselectAllText: "<?= trans('DESELECT_ALL', '', 1); ?>",
				selectAllText: "<?= trans('SELECT_ALL', '', 1); ?>",
				liveSearchNormalize: true,
				liveSearchPlaceholder: "<?= trans('BT_SEARCH', '', 1); ?>",
				noneResultsText: "<?= trans('NO_RECORDS_FOUND', '', 1); ?> {0}",
				style: "",
				styleBase: "form-control ",
			});

			if ($('#area_admins').length > 0) {
				$('input[name="area_admins"]').amsifySuggestags({
					type : 'bootstrap',
					defaultTagClass: 'badge bg-secondary text-white p-2 m-1',
					tagLimit: 20,
					printValues: false,
					showPlusAfter: 10,
					
					suggestions: <?= $suggestions; ?>,
					whiteList: true
					
				});
			}

			setPreFiltersControl(preFiltersOwnConfigValue());
			setPreFiltersOwnConfigControl();

			$('input[name="dynamic_mode"]').on('change', function() {
				setPreFiltersOwnConfigControl();
				setPreFiltersControl(preFiltersOwnConfigValue());
			});

			$('input[name="pre_filters_own_config"]').on('change', function() {
				setPreFiltersControl($(this).val());
				// setPreFiltersOwnConfigControl();
			});

			$(function() {
				$('[data-toggle="popover"]').popover({
					html: true
				});
			});

			$('.popover-dismiss').popover({
				trigger: 'focus'
			});


			if (!$('#process_tickets').is(':checked')) {
				$('#mod_inventory').prop('disabled', true).prop('checked', false);
				$('#mod_inventory_no').prop('disabled', true).prop('checked', true);
			}

			$('[name="process_tickets"]').on('change', function() {
				if ($(this).val() == "no") {
					$('#mod_inventory').prop('checked', false).prop('disabled', true);
					$('#mod_inventory_no').prop('checked', true).prop('disabled', true);

					$('.toggle_show').hide();
					$.each($('.disableControl'), function(index, el) {
						$(this).prop('disabled', true);
						if ($(this).hasClass('bs-select')) {
							$(this).selectpicker('refresh');
						}
					});

					$('.areaFrom_yes').prop('checked', false).prop('disabled', true);
					$('.areaFrom_no').prop('checked', true).prop('disabled', true);
				} else {
					$('#mod_inventory').prop('disabled', false);
					$('#mod_inventory_no').prop('disabled', false);

					$('.areaFrom_yes').prop('disabled', false);
					$('.areaFrom_no').prop('disabled', false);
				}
			});

			if ($('#mod_inventory').is(':checked')) {
				$('.toggle_show').show();
			} else {
				$('.toggle_show').hide();
			}

			$('.add_button_new_client').on('click', function() {
				if ($('#mod_inventory').is(':checked')) {
					renderNewClients();
					availablesClientsControl();
				}
			});

			$('[name="mod_inventory"]').on('change', function() {
				if ($(this).val() == "no") {

					$('.toggle_show').hide();
					
					$.each($('.disableControl'), function(index, el) {
						$(this).prop('disabled', true);
						if ($(this).hasClass('bs-select')) {
							$(this).selectpicker('refresh');
						}
					});
					
				} else {

					$('.toggle_show').show();
					$.each($('.disableControl'), function(index, el) {
						$(this).prop('disabled', false);
						if ($(this).hasClass('bs-select')) {
							$(this).selectpicker('refresh');
						}
					});
				}
			});

			$('.new_clients').on('click', '.remove_button_client', function(e) {
                e.preventDefault();
				dataRandom = $(this).attr('data-random');
				$("."+dataRandom).remove();
				availablesClientsControl();
            });


			$.ajax({
                url: 'get_send_receive_areas.php',
                type: 'POST',
                data: {
					'cod': (typeof $('#cod') !== 'undefined' ? $('#cod').val() : ""),
					'action': $('#action').val()
                },
                success: function(data) {
                    $('#div_send_receive_areas').html(data);
                }
            });


			if ($('#div_send_receive_areas').length > 0) {
				/* Adicionei o mutation observer em função dos elementos que são adicionados após o carregamento do DOM */
				var obs = $.initialize(".switch-next-checkbox, .container-switch", function() {

					$(function() {
						$('[data-toggle="popover"]').popover({
							html: true
						});
					});

					$('.popover-dismiss').popover({
						trigger: 'focus'
					});
					
					
					controlSetDefaultArea();

					$('.container-switch').on('click', 'input', function() {

						var group_parent = $(this).parents(); //object
						var last_checkbox_id = group_parent.find('input:last').attr('id');
						var last_checkbox_name = group_parent.find('input:last').attr('name');

						if ($(this).val() == "no") {
							// $('#' + last_checkbox_id).prop('checked', false).prop('disabled', true);
							$('input[name="'+last_checkbox_name +'"]').prop('checked', false).prop('disabled', true);
							
						} else {
							// $('#' + last_checkbox_id).prop('disabled', false);
							$('input[name="'+last_checkbox_name +'"]').prop('disabled', false);
						}
					});

					$('input[name^="default_area"]').on('change', function() {
						controlInputDefaulArea($(this));
					})

				}, {
					target: document.getElementById('div_send_receive_areas')
				}); /* o target limita o scopo do observer */



				var obs2 = $.initialize(".new-label", function() {

					
					if ($('#action').val() == "new") {

						$('#area').on('blur', function() {
							$('#new_label').empty().html($('#area').val());
						});

						$('[name="process_tickets"]').on('change', function() {
							if ($(this).val() == "no") {

								$('#areaToOwnArea').prop('checked', false).prop('disabled', true);
								$('#areaToOwnArea_no').prop('checked', true).prop('disabled', true);
								$('#default_areaOwnArea').prop('checked', false).prop('disabled', true);
								// $('#default_areaOwnArea').prop('checked', false).attr("readonly");
							} else {
								$('#areaToOwnArea').prop('disabled', false);
								$('#areaToOwnArea_no').prop('disabled', false);
							}
						});
						
					} else if ($('#action').val() == "edit") {
						$('[name="process_tickets"]').on('change', function() {
							if ($(this).val() == "no") {

								$('.radio-own-area').prop('checked', false).prop('disabled', true);
								$('.radio-no-own-area').prop('checked', true).prop('disabled', true);
								$('.checkbox-own-area').prop('checked', false).prop('disabled', true);
								
							} else {
								$('.radio-own-area').prop('disabled', false);
								$('.radio-no-own-area').prop('disabled', false);
								// $('.checkbox-own-area').prop('disabled', false);
							}
						});
					}

				}, {
					target: document.getElementById('div_send_receive_areas')
				}); /* o target limita o scopo do observer */
			}

			


			if ($('#new_clients').length > 0) {
                /* Adicionei o mutation observer em função dos elementos que são adicionados após o carregamento do DOM */
                var obsClient = $.initialize(".after-dom-ready", function() {
					
					$.fn.selectpicker.Constructor.BootstrapVersion = '4';
					$('.bs-select').selectpicker({
						/* placeholder */
						title: "<?= trans('SEL_SELECT', '', 1); ?>",
						liveSearch: true,
						actionsBox: true,
                    	deselectAllText: "<?= trans('DESELECT_ALL', '', 1); ?>",
                    	selectAllText: "<?= trans('SELECT_ALL', '', 1); ?>",
						liveSearchNormalize: true,
						liveSearchPlaceholder: "<?= trans('BT_SEARCH', '', 1); ?>",
						noneResultsText: "<?= trans('NO_RECORDS_FOUND', '', 1); ?> {0}",
						style: "",
						styleBase: "form-control input-select-multi",
					});

					availablesClientsControl();

					
					
					$('[name="mod_inventory"]').on('change', function() {
						if ($(this).val() == "no") {
							
							$.each($('.disableControl'), function(index, el) {
								$(this).prop('disabled', true);
								if ($(this).hasClass('bs-select')) {
									$(this).selectpicker('refresh');
								}
							});
							
						} else {
							$.each($('.disableControl'), function(index, el) {
								$(this).prop('disabled', false);
								if ($(this).hasClass('bs-select')) {
									$(this).selectpicker('refresh');
								}
							});
						}
					});


                    // $('.after-dom-ready').on('change', function() {
                    $('.sel-control').on('change', function() {

						availablesClientsControl();

						var myId = $(this).attr('id');
						loadUnits(myId);
					});

                }, {
                    target: document.getElementById('new_clients')
                }); /* o target limita o scopo do observer */

            }			


			$(document).on('click', '.btn-issues', function() {
				var id = $(this).data('id');

				if (!/^\d+$/.test(id)) {
                    console.error("Tipo de ID inválido.");
                    return;
                }
				
				var baseDir = '<?= htmlspecialchars($issues_app, ENT_QUOTES, 'UTF-8'); ?>';
				var url = new URL(baseDir, window.location.href);
				// window.location.href = baseDir + '?area=' + id;
				url.searchParams.append('area', id);
				window.location.href = url.href;
			});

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




			$('input, select, textarea').on('change', function() {
				$(this).removeClass('is-invalid');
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

				// $("input[name^='default_area']").attr("disabled",false); /* também funciona */
				// $("input[name^='default_area']").prop('disabled',false); /* também funciona? */
				$('input[type="checkbox"]:disabled').each(function(e) {
					$(this).removeAttr('disabled');
				});

				$("#idSubmit").prop("disabled", true);
				$.ajax({
					url: './areas_process.php',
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
						$('#divResult').html('');
						$('input, select, textarea').removeClass('is-invalid');
						$("#idSubmit").prop("disabled", false);
						var url = '<?= htmlspecialchars($_SERVER['PHP_SELF'], ENT_QUOTES, 'UTF-8') ?>';
						$(location).prop('href', url);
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


		function dynamicModeValue () {
			if ($('#dynamic_mode').is(':checked')) {
				return "yes";
			} else {
				return "no";
			}
		}

		function preFiltersOwnConfigValue () {
			if ($('#pre_filters_own_config').is(':checked')) {
				return "yes";
			} else {
				return "no";
			}
		}


		function setPreFiltersOwnConfigControl () {
			
			if ($('#dynamic_mode').is(':checked')) {
				$('#pre_filters_own_config').prop('disabled', false);
				$('#pre_filters_own_config_no').prop('disabled', false);
			} else {
				$('#pre_filters_own_config').prop('disabled', true).prop('checked', false);
				$('#pre_filters_own_config_no').prop('disabled', true).prop('checked', true);
			}
		}

		function setPreFiltersControl (value) {

			if (value == "yes") {
				$('#pre_filters_hidden').val($('#pre_filters').val());
				$('#pre_filters').attr('placeholder', $('#prefilter_placeholder').val());
				$('input[name="pre_filters"]').amsifySuggestags({
					type : 'bootstrap',
					defaultTagClass: 'badge bg-secondary text-white p-2 m-1',
					tagLimit: 6,
					printValues: false,
					showPlusAfter: 6,
					showAllSuggestions: true,
					keepLastOnHoverTag: false,
					
					suggestions: <?= $categories; ?>,
					whiteList: true,
					// afterAdd : function(value) {
					// 	console.info(value); // Parameter will be value
					// },
				}).on('suggestags.change', function(e){
					// Do something while add/remove tag
					// console.log('change: ' + $('#pre_filters').val());
					$('#pre_filters_hidden').val($('#pre_filters').val());
				});

				
			} else {
				$('input[name="pre_filters"]').amsifySuggestags({}, 'destroy');
				$('#pre_filters').val('').attr('placeholder', $('#prefilter_global').val()).prop('disabled', true);
			}
		}


		function renderNewClients() {
            var loading = $(".loading");
            $(document).ajaxStart(function() {
                loading.show();
            });
            $(document).ajaxStop(function() {
                loading.hide();
            });

            $.ajax({
                url: './render_clients_x_units.php',
                method: 'POST',
                data: {
                    // asset_client: $('#asset_client').val(),
                    random: Math.random().toString(16).substr(2, 8)
                },
                // dataType: 'json',
            }).done(function(data) {
                $('#new_clients').append(data);
            });
            return false;
		}


		function loadUnits(elementID) {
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
					client: $('#'+elementID).val(),
				},
			}).done(function(data) {
				// let unitDb = $('#unitDb').val();

				let target_id = elementID + '_' + elementID;

				$('#'+target_id).empty();
				if (Object.keys(data).length > 1) {
					$('#'+target_id).append('<option value=""><?= trans("SEL_SELECT"); ?></option>');
				}
				$.each(data, function(key, data) {
					$('#'+target_id).append('<option value="' + data.inst_cod + '">' + data.inst_nome + '</option>');
				});

				$('#'+target_id).selectpicker('refresh');
				// $('#'+target_id).selectpicker('val', unitDb);
				
			});
		}



		/* Faz o controle das opções de tipos de características disponíveis para seleção */
		function availablesClientsControl() {
			let keys = [];
			let values = [];

			/* Primeiro habilito todos os options */
			$('.sel-control').each(function(){
				$(this).find('option').each(function(){
					$(this).prop('disabled', false);
					
					if ($(this).hasClass('bs-select')) {
						$(this).selectpicker('refresh');
					}
				});
			});

			/* Pegando todos os IDs dos Selects e seus respectivos valores */
			$('select[name^="asset_client"]').each(function() {
				
				let id = $(this).attr('id');
				let value = $(this).val();
				
				keys.push(id);
				values.push(value);
			});

			for (var i = 0; i < keys.length; i++) {
				/* Para cada option confiro em todos os Selects */
				$('.sel-control').each(function(){

					/* Controle de seleção - Desabilita todos os options que tiverem o valor já selecionado para o ID checado*/
					if ($(this).attr('id') != keys[i]) {
						
						if (values[i] != '') {
							$(this).find('[value="'+values[i]+'"]').prop('disabled', true);
							if ($(this).hasClass('bs-select')) {
								$(this).selectpicker('refresh');
							}
						}
					} else {
						$(this).find('[value="'+values[i]+'"]').prop('disabled', false);
						if ($(this).hasClass('bs-select')) {
							$(this).selectpicker('refresh');
						}
					}
				});
			} 
		}





		function controlInputDefaulArea(el) {
			if (el.is(':checked')) {
				$.each($('.switch-next-checkbox'), function(index, el) {
					$('input[name^="default_area"]').prop('checked', false);
				});
				$(el).prop('checked', true).prop('disabled', true);
			}
		}


		function controlSetDefaultArea () {
			$.each($('.switch-next-checkbox'), function(index, el) {
				var group_parent = $(this).parent(); 

				/* Radio: ID da opção SIM */
				var first_checkbox_id = group_parent.find('input:first').attr('id');

				/* Se a opção está marcada como SIM */
				var enabled = group_parent.find('input:first').is(':checked');
				
				/* checkbox "padrao" */
				var last_checkbox_id = $(this).find('input:last').attr('id');
				var last_checkbox_name = $(this).find('input:last').attr('name');
				

				if (!enabled) {
					// $('#' + last_checkbox_id).prop('checked', false).prop('disabled', true);
					$('#' + last_checkbox_name).prop('checked', false).prop('disabled', true);
					// $('#' + last_checkbox_name).prop('checked', false).attr("readonly")
				} else {
					// $('#' + last_checkbox_id).prop('disabled', false);
					$('#' + last_checkbox_name).prop('disabled', false);
					// $('#' + last_checkbox_name).removeAttr("readonly");
				}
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
				url: './areas_process.php',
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
	</script>
</body>

</html>