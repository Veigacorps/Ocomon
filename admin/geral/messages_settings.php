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
$auth = new AuthNew($_SESSION['s_logado'], $_SESSION['s_nivel'], 1);

$_SESSION['s_page_admin'] = htmlspecialchars($_SERVER['PHP_SELF'], ENT_QUOTES, 'UTF-8');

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
	<link rel="stylesheet" type="text/css" href="../../includes/components/suneditor/node_modules/suneditor/dist/suneditor.min.css" />
    <link rel="stylesheet" type="text/css" href="../../includes/components/suneditor/node_modules/suneditor/src/assets/suneditor-contents.css" />
	<link rel="stylesheet" type="text/css" href="../../includes/css/estilos_custom.css" />


	<title><?= APP_NAME; ?>&nbsp;<?= VERSAO; ?></title>

	<style>
		
		.evento {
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


	<div class="container-fluid">
		<h4 class="my-4"><i class="fas fa-envelope-open-text text-secondary"></i>&nbsp;<?= trans('TTL_CONFIG_SEND_MAIL'); ?></h4>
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

		$allowedActions = ["edit"];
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

		$query = "SELECT * FROM msgconfig ";
		if (isset($cod)) {
			$query .= "WHERE msg_cod = :cod ";
		}
		$query .= " ORDER BY msg_event";
		$resultado = $conn->prepare($query);

		if (isset($cod)) {
			$resultado->bindValue(':cod', $cod);
		}
		$resultado->execute();
		$registros = $resultado->rowCount();

		if ((!isset($_GET['action'])) && !isset($_POST['submit'])) {

			if ($registros == 0) {
				echo message('info', '', trans('NO_RECORDS_FOUND'), '', '', true);
			} else {

		?>
				<table id="table_lists" class="stripe hover order-column row-border" border="0" cellspacing="0" width="100%">

					<thead>
						<tr class="header">
							<td class="line event"><?= trans('OPT_EVENT'); ?></td>
							<td class="line from"><?= trans('OPT_FROM'); ?></td>
							<td class="line reply_to"><?= trans('OPT_REPLY_TO'); ?></td>
							<td class="line subject"><?= trans('SUBJECT'); ?></td>
							<td class="line msg_html"><?= trans('OPT_HTML_MSG'); ?></td>
							<td class="line msg_alternate"><?= trans('OPT_ALTERNATE_MSG'); ?></td>
							<td class="line editar"><?= trans('BT_EDIT'); ?></td>
						</tr>
					</thead>
					<tbody>
						<?php

						foreach ($resultado->fetchall() as $row) {

							$texto1 = getCleanHtmlText($row['msg_body']);
						?>
							<tr>
								<td class="line evento"><?= trans($row['msg_event']); ?></td>
								<td class="line"><?= $row['msg_fromname']; ?></td>
								<td class="line"><?= $row['msg_replyto']; ?></td>
								<td class="line"><?= $row['msg_subject']; ?></td>
								<td class="line"><?= $texto1; ?></td>
								<td class="line"><?= $row['msg_altbody']; ?></td>
								<td class="line">
									<button type="button" 
											class="btn btn-secondary btn-sm btn-edit" 
											data-id="<?= $row['msg_cod']; ?>">
										<?= trans('BT_EDIT'); ?>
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

		if ((isset($_GET['action']) && $_GET['action'] == "edit") && empty($_POST['submit'])) {

			$row = $resultado->fetch();
			?>
			<form method="post" action="<?= htmlspecialchars($_SERVER['PHP_SELF'], ENT_QUOTES, 'UTF-8'); ?>" id="form">
				<?= csrf_input(); ?>
				<div class="form-group row my-4">
					<label for="msg_from" class="col-md-2 col-form-label col-form-label-sm text-md-right"><?= trans('OPT_EVENT'); ?></label>
					<div class="form-group col-md-10">
						<p class="textarea evento"><?= trans($row['msg_event']); ?></p>
					</div>

					<label for="msg_from" class="col-md-2 col-form-label col-form-label-sm text-md-right"><?= trans('OPT_FROM'); ?></label>
					<div class="form-group col-md-10">
						<input type="text" class="form-control " id="msg_from" name="msg_from" value="<?= $row['msg_fromname']; ?>" required />
					</div>

					<label for="reply_to" class="col-md-2 col-form-label col-form-label-sm text-md-right"><?= trans('OPT_REPLY_TO'); ?></label>
					<div class="form-group col-md-10">
						<input type="text" class="form-control " id="reply_to" name="reply_to" value="<?= $row['msg_replyto']; ?>" required />
					</div>

					<label for="subject" class="col-md-2 col-form-label col-form-label-sm text-md-right"><?= trans('SUBJECT'); ?></label>
					<div class="form-group col-md-10">
						<input type="text" class="form-control " id="subject" name="subject" value="<?= $row['msg_subject']; ?>" required />
					</div>

					<label for="variables" class="col-md-2 col-form-label col-form-label-sm text-md-right"></label>
					<div class="form-group col-md-10">
						<div class="accordion" id="accordionVariables">
							<div class="card">
								<div class="card-header" id="headingOne">
									<h2 class="mb-0">
										<button class="btn btn-block text-left font-weight-bold" type="button" data-toggle="collapse" data-target="#collapseOne" aria-expanded="true" aria-controls="collapseOne" onClick="blur();">
										<i class="fas fa-percentage text-secondary"></i>&nbsp;<?= trans('OPT_ENVIRON_AVAIL'); ?>&nbsp;<i class="fas fa-percentage text-secondary"></i>
										</button>
									</h2>
								</div>

								<div id="collapseOne" class="collapse " aria-labelledby="headingOne" data-parent="#accordionVariables">
									<div class="card-body bg-light">
										<?php
											$eventVars = ($row['has_specific_env_vars'] ? $row['msg_event'] : null);
											echo nl2br(getEnvVars($conn, null, $eventVars));
										?>
									</div>
								</div>
							</div>
						</div>
					</div>
					<div class="w-100"></div>


					<label for="body_content" class="col-md-2 col-form-label col-form-label-sm text-md-right"><?= trans('OPT_HTML_MSG'); ?></label>
					<div class="form-group col-md-10">
						<?php
							$msgBody = getCleanHtmlText($row['msg_body']);
						?>
						<textarea name="body_content" id="body_content" class="form-control" rows="4"><?= $msgBody; ?></textarea>

					</div>

					<label for="alternative_content" class="col-md-2 col-form-label col-form-label-sm text-md-right"><?= trans('OPT_ALTERNATE_MSG'); ?></label>
					<div class="form-group col-md-10">
						<textarea name="alternative_content" id="alternative_content" class="form-control" rows="4"><?= $row['msg_altbody']; ?></textarea>
					</div>


					<input type="hidden" name="cod" value="<?= $cod; ?>">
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
	<script src="../../includes/components/bootstrap/js/bootstrap.bundle.js"></script>
	<script type="text/javascript" charset="utf8" src="../../includes/components/datatables/datatables.js"></script>
	<script src="../../includes/components/suneditor/node_modules/suneditor/dist/suneditor.min.js"></script>
    <script src="../../includes/components/suneditor/node_modules/suneditor/src/langs/pt_br.js"></script>
	<script src="../../includes/javascript/format_bar.js"></script>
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
						targets: ['editar']
					},
					{
						width: '35%',
						targets: ['msg_html']
					}
				],
				language: <?= file_get_contents('../../includes/components/datatables/datatables.pt-br.json'); ?>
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


			if ($('#body_content').length > 0) {
				var editor = render_format_bar('body_content', 300, 'advanced');
			}

			$('#idSubmit').on('click', function(e) {
				e.preventDefault();
				var loading = $(".loading");
				$(document).ajaxStart(function() {
					loading.show();
				});
				$(document).ajaxStop(function() {
					loading.hide();
				});

				$('#body_content').val(editor.$.html.get());
				$.ajax({
					url: './configmsgs_process.php',
					method: 'POST',
					data: $('#form').serialize(),
					dataType: 'json',
				}).done(function(response) {

					if (!response.success) {
						$('#divResult').html(response.message);
						if (response.field_id != "")
							$('#' + response.field_id).focus();
					} else {
						var url = '<?= htmlspecialchars($_SERVER['PHP_SELF'], ENT_QUOTES, 'UTF-8') ?>';
						$(location).prop('href', url);
						return false;
					}
				});
				return false;
			});


			$('#bt-cancel').on('click', function() {
                var baseDir = '<?= htmlspecialchars($_SERVER['SCRIPT_NAME'], ENT_QUOTES, 'UTF-8') ?>';
                var url = new URL(baseDir, window.location.origin);
                window.location.href = url.href;
            });
		});
	</script>
</body>

</html>
