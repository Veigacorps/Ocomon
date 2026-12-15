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
 */ require_once  __DIR__ . "/" . "../../includes/safe_session.php";

if (!isset($_SESSION['s_logado']) || $_SESSION['s_logado'] == 0) {
	$_SESSION['session_expired'] = 1;
	echo "<script>top.window.location = '../../index.php'</script>";
	exit;
}

require_once __DIR__ . "/" . "../../includes/classes/ConnectPDO.php";

use includes\classes\ConnectPDO;
use OcomonApi\WebControllers\AccessTokens;

$conn = ConnectPDO::getInstance();

use includes\classes\AuthNew;
$auth = new AuthNew($_SESSION['s_logado'], $_SESSION['s_nivel'], 1);

$_SESSION['s_page_admin'] = htmlspecialchars($_SERVER['PHP_SELF'], ENT_QUOTES, 'UTF-8');

$idUserTicketByEmail = "";
$userTicketByEmail = getConfigValue($conn, 'API_TICKET_BY_MAIL_USER');

if ($userTicketByEmail) {
	$idUserTicketByEmail = getUserInfo($conn, 0, $userTicketByEmail)['user_id'];
}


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
	<link rel="stylesheet" type="text/css" href="../../includes/css/estilos_custom.css" />

	<style>
		.copy-to-clipboard input {
			border: none;
			background: transparent;
		}

		.copied {
			position: absolute;
			background: #1266ae;
			color: #fff;
			font-weight: bold;
			z-index: 9001;
			width: 100%;
			top: 0;
			text-align: center;
			padding: 15px;
			display: none;
			font-size: 18px;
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
		<h4 class="my-4"><i class="fas fa-key text-secondary"></i>&nbsp;<?= trans('ACCESS_TOKENS'); ?></h4>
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

		$params = [];
		$query = "SELECT * FROM access_tokens ";
		if (isset($cod)) {
			$query .= " WHERE id = :cod ";
			$params['cod'] = $cod;
		}
		$query .= " ORDER BY app";
		try {
			$resultado = $conn->prepare($query);
			$resultado->execute($params);
			
		} catch (\Exception $e) {
			echo message('danger', 'Ooops!', trans('SOME_ERROR_DONT_PROCEED'), ''); //$e->getMessage()
			return false;
		}

		$registros = $resultado->rowCount();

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


			<div class='copied'></div>
			
			<!-- Modal token -->
			<div class="modal fade" id="modalToken" tabindex="-1" role="dialog" aria-labelledby="exampleModalLabel" aria-hidden="true">
				<div class="modal-dialog">
					<div class="modal-content">
						<div class="modal-header bg-light">
							<h5 class="modal-title" id="exampleModalLabel"><i class="fas fa-key text-secondary"></i>&nbsp;<?= trans('TOKEN'); ?></h5>
							<button type="button" class="close" data-dismiss="modal" aria-label="Close">
								<span aria-hidden="true">&times;</span>
							</button>
						</div>
						<div class="modal-body">
							<textarea class="form-control copy-to-clipboard" id="textareaToken" rows="6" readonly></textarea>
						</div>
						<div class="modal-footer bg-light">
							<button type="button" class="btn btn-secondary" data-dismiss="modal"><?= trans('BT_CLOSE'); ?></button>
							<button type="button" id="copyButton" class="btn"><?= trans('SMART_BUTTON_COPY'); ?></button>
						</div>
					</div>
				</div>
			</div>

			<button class="btn btn-sm btn-primary" id="idBtIncluir" name="new"><?= trans("ACT_NEW"); ?></button><br /><br />
			<?php
			if ($registros == 0) {
				echo message('info', '', trans('NO_RECORDS_FOUND'), '', '', true);
			} else {

			?>
				<?= csrf_input(); ?>
				<table id="table_lists" class="stripe hover order-column row-border" border="0" cellspacing="0" width="100%">

					<thead>
						<tr class="header">
							<td class="line status"><?= trans("FIELD_USER"); ?></td>
							<td class="line dependencia"><?= trans("APP_NAME"); ?></td>
							<td class="line "><?= trans("TOKEN"); ?></td>
							<td class="line freeze"><?= trans("CREATED_AT"); ?></td>
							<td class="line freeze"><?= trans("ACTIVE_UNTIL"); ?></td>
							<td class="line editar"><?= trans("BT_UPDATE"); ?></td>
							<td class="line remover"><?= trans("BT_REMOVE"); ?></td>
						</tr>
					</thead>
					<tbody>
						<?php

						foreach ($resultado->fetchall() as $row) {
							$shortToken = substr($row['token'], 0, 65) . "...";
							$userInfo = getUserInfo($conn, $row['user_id']);
							$user = $userInfo['nome'];
							$login = $userInfo['login'];

							$tokenDB = (new AccessTokens())->expire_at($login, $row['app'], $row['token']);
						?>
							<tr id="<?= $row['id']; ?>">
								<td class="line"><?= $login; ?></td>
								<td class="line"><?= $row['app']; ?></td>
								<td class="line pointer token-show" data-content="<?= $row['token']; ?>"><?= $shortToken ?></td>
								<td class="line"><?= dateScreen($row['created_at']); ?></td>
								<td class="line"><?= $tokenDB; ?></td>
								
								<td class="line">
									<button type="button" 
											class="btn btn-secondary btn-sm btn-edit" 
											data-id="<?= $row['id']; ?>">
										<?= trans('BT_EDIT'); ?>
									</button>
								</td>
								<td class="line">
									<button type="button" 
											class="btn btn-danger btn-sm btn-confirm-delete" 
											data-id="<?= $row['id']; ?>">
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

			/* Apps sem tokens definidos */
			$sql = "SELECT app.app, app.controller, app.methods
			FROM apps_register app 
			LEFT JOIN access_tokens tk on app.app = tk.app
			WHERE 
				tk.app IS NULL 
			ORDER BY app.app";

			$res = $conn->prepare($sql);
			$res->execute();

			if (!$res->rowCount()) {
				echo message('info', trans('INFORMATION'), '<hr>' . trans('INFO_TEMPORARY_FOR_NEW_TOKENS'), '', '', 1);

			} else {

				?>
				<form method="post" action="<?= htmlspecialchars($_SERVER['PHP_SELF'], ENT_QUOTES, 'UTF-8'); ?>" id="form">
					<?= csrf_input(); ?>
					<?= message('info', trans('INFORMATION'), '<hr>' . trans('INFO_TEMPORARY_FOR_NEW_TOKENS'), '', '', 1); ?>
					<div class="form-group row my-4">

						<label for="app_name" class="col-sm-2 col-md-2 col-form-label text-md-right"><?= trans('APP_NAME'); ?></label>
						<div class="form-group col-md-10">
							<select class="form-control" id="app_name" name="app_name" required>
								<?php
								/* Apps sem tokens definidos */
								$sql = "SELECT app.app, app.controller, app.methods
										FROM apps_register app 
										LEFT JOIN access_tokens tk on app.app = tk.app
										WHERE 
											tk.app IS NULL 
										ORDER BY app.app";
								$res = $conn->prepare($sql);
								$res->execute();
								foreach ($res->fetchAll() as $rowApp) {
									print "<option value=" . $rowApp['app'] . ">" . $rowApp['app'] . "</option>";
								}
								?>
							</select>
						</div>

						<label for="user_id" class="col-sm-2 col-md-2 col-form-label text-md-right"><?= trans('FIELD_USER'); ?></label>
						<div class="form-group col-md-10">
							<select class="form-control" id="user_id" name="user_id" required>
								<option value="" selected><?= trans('SEL_SELECT'); ?></option>
								<?php
									$users = getUsers($conn, null, [1,2]);
									foreach ($users as $user) {
										?>
											<option value="<?= $user['user_id']?>"><?= $user['login']; ?></option>
										<?php
									}
								?>
							</select>
							<div class="invalid-feedback">
								<?= trans('MANDATORY_FIELD'); ?>
							</div>
						</div>

						<label for="lifespan" class="col-sm-2 col-md-2 col-form-label text-md-right"><?= trans('DURATION_TIME'); ?></label>
						<div class="form-group col-md-10">
							<select class="form-control" id="lifespan" name="lifespan" required>
								<?php
									$lifespan = [];
									$lifespan[1] = trans('LIFESPAN_1_DAY');
									$lifespan[10] = trans('LIFESPAN_10_DAYS');
									$lifespan[30] = trans('LIFESPAN_30_DAYS');
									$lifespan[180] = trans('LIFESPAN_180_DAYS');
									$lifespan[365] = trans('LIFESPAN_365_DAYS');
									foreach ($lifespan as $key => $value) {
										?>
											<option value="<?= $key; ?>"><?= $value; ?></option>
										<?php
									}
								?>
							</select>
							<div class="invalid-feedback">
								<?= trans('MANDATORY_FIELD'); ?>
							</div>
						</div>


						<div class="row w-100"></div>
						<div class="form-group col-md-8 d-none d-md-block">
						</div>
						<div class="form-group col-12 col-md-2 ">

							<input type="hidden" name="action" id="action" value="new">
							<button type="submit" id="idSubmit" name="submit" class="btn btn-primary btn-block"><?= trans('BT_OK'); ?></button>
						</div>
						<div class="form-group col-12 col-md-2">
							<button type="reset" class="btn btn-secondary btn-block" id="bt-cancel"><?= trans('BT_CANCEL'); ?></button>
						</div>


					</div>
				</form>
			<?php
			}
		} elseif ((isset($action) && $action == "edit") && empty($_POST['submit'])) {
			$row = $resultado->fetch();
			?>
				<form method="post" action="<?= htmlspecialchars($_SERVER['PHP_SELF'], ENT_QUOTES, 'UTF-8'); ?>" id="form">
					<?= csrf_input(); ?>
					<?= message('info', trans('INFORMATION'), '<hr>' . trans('INFO_TEMPORARY_FOR_NEW_TOKENS'), '', '', 1); ?>
					<div class="form-group row my-4">

						<label for="app_name" class="col-sm-2 col-md-2 col-form-label text-md-right"><?= trans('APP_NAME'); ?></label>
						<div class="form-group col-md-10">
							<select class="form-control" id="app_name" name="app_name" readonly>
								<option value="<?= $row['app']; ?>"><?= $row['app']; ?></option>
							</select>
						</div>

						<label for="user_id" class="col-sm-2 col-md-2 col-form-label text-md-right"><?= trans('FIELD_USER'); ?></label>
						<div class="form-group col-md-10">
							<?php
								$disable = "";
								if ($row['user_id'] == $idUserTicketByEmail) {
									$disable = "disabled";
									?>
										<input type="hidden" name="system_user" value="<?= $row['user_id']; ?>"/>
									<?php
								}
							?>
							<select class="form-control" id="user_id" name="user_id" <?= $disable; ?>>
								<option value="" selected><?= trans('SEL_SELECT'); ?></option>
								<?php
									$users = getUsers($conn, null, [1,2]);
									foreach ($users as $user) {
										?>
											<option value="<?= $user['user_id']?>"
											<?= ($user['user_id'] == $row['user_id'] ? " selected" : ""); ?>
											><?= $user['login']; ?></option>
										<?php
									}
								?>
							</select>
							<div class="invalid-feedback">
								<?= trans('MANDATORY_FIELD'); ?>
							</div>
						</div>

						<label for="lifespan" class="col-sm-2 col-md-2 col-form-label text-md-right"><?= trans('DURATION_TIME'); ?></label>
						<div class="form-group col-md-10">
							<select class="form-control" id="lifespan" name="lifespan" required>
								<?php
									$lifespan = [];
									$lifespan[1] = trans('LIFESPAN_1_DAY');
									$lifespan[10] = trans('LIFESPAN_10_DAYS');
									$lifespan[30] = trans('LIFESPAN_30_DAYS');
									$lifespan[180] = trans('LIFESPAN_180_DAYS');
									$lifespan[365] = trans('LIFESPAN_365_DAYS');
									foreach ($lifespan as $key => $value) {
										?>
										<option value="<?= $key; ?>"><?= $value; ?></option>
										<?php
									}
								?>
							</select>
							<div class="invalid-feedback">
								<?= trans('MANDATORY_FIELD'); ?>
							</div>
						</div>


						<div class="row w-100"></div>
						<div class="form-group col-md-8 d-none d-md-block">
						</div>
						<div class="form-group col-12 col-md-2 ">

							<input type="hidden" name="cod" id="cod" value="<?= $row['id']; ?>">
							<input type="hidden" name="action" id="action" value="edit">
							<button type="submit" id="idSubmit" name="submit" class="btn btn-primary btn-block"><?= trans('BT_OK'); ?></button>
						</div>
						<div class="form-group col-12 col-md-2">
							<button type="reset" class="btn btn-secondary btn-block" id="bt-cancel"><?= trans('BT_CANCEL'); ?></button>
						</div>


					</div>
				</form>
			<?php
		}
		?>
	</div>

	<script src="../../includes/javascript/funcoes-3.0.js"></script>
	<script src="../../includes/components/jquery/jquery.js"></script>
	<script src="../../includes/components/bootstrap/js/bootstrap.bundle.min.js"></script>
	<script type="text/javascript" charset="utf8" src="../../includes/components/datatables/datatables.js"></script>
	<script type="text/javascript">
		$(function() {
			$.ajaxSetup({
				headers: {
					'X-CSRF-Token': '<?= $_SESSION['csrf_token_ajax'] ?? '' ?>'
				}
			});
			var myTable = $('#table_lists').DataTable({
				paging: true,
				deferRender: true,
				// order: [0, 'DESC'],
				columnDefs: [{
					searchable: false,
					orderable: false,
					targets: ['editar', 'remover']
				}],
				language: <?= file_get_contents('../../includes/components/datatables/datatables.pt-br.json'); ?>
			});


			$('#table_lists').on('click', 'td.token-show', async function() {
				// 1. Captura o conteúdo do atributo
				const tokenContent = $(this).attr("data-content");

				// 2. Atualiza o textarea (Apenas se ele for visível/necessário dentro do modal)
				$("#textareaToken").val(tokenContent);

				try {
					// 3. Copia o conteúdo diretamente para a área de transferência
					await navigator.clipboard.writeText(tokenContent);

					// 4. Prepara e exibe o modal em caso de sucesso
					$('#copyButton').html('<a class="btn btn-primary"><?= trans('SMART_BUTTON_COPY'); ?></a>');
					$('#modalToken').modal('show'); // 'show' é a sintaxe padrão do Bootstrap

				} catch (err) {
					// 5. Tratamento de erro (caso o usuário negue permissão ou haja erro)
					console.error('Falha ao copiar o texto para a área de transferência: ', err);
					// alert('Não foi possível copiar o token. Por favor, copie manualmente.');
					renderAlert({
						type: 'warning',
						title: 'Ooops',
						text: 'Falha ao copiar o token para a área de transferência. Por favor, copie manualmente.',
						timeout: 5000
					})
				}
			});


			$(function() {
				$('[data-toggle="popover"]').popover()
			});

			$('.popover-dismiss').popover({
				trigger: 'focus'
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

				$("#idSubmit").prop("disabled", true);
				$.ajax({
					url: './tokens_process.php',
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



			$("#copyButton").on('click', function() {
				$("#textareaToken").focus();
				$("#textareaToken").select();
				document.execCommand('copy');
				$(".copied").text("<?= trans('COPIED_TO_CLIPBOARD'); ?>").show().fadeOut(1200);
			});



		});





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
				url: './tokens_process.php',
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
			// $('#deleteModal').modal('hide'); // now close modal
		}
	</script>
</body>

</html>