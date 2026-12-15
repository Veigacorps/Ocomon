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
	<input type="hidden" name="label_close" id="label_close" value="<?= trans('BT_CLOSE'); ?>">
	<input type="hidden" name="label_return" id="label_return" value="<?= trans('TXT_RETURN'); ?>">


	<div class="container-fluid">
		<h4 class="my-4"><i class="fas fa-hashtag text-secondary"></i>&nbsp;<?= trans('SLA_TIMES'); ?></h4>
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
		
		$slaTimes = (isset($cod) ? getTimesForSLAs($conn, $cod) : getTimesForSLAs($conn));
		$registros = count($slaTimes);
		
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
			
			<?php
			if ($registros == 0) {
				echo message('info', '', trans('NO_RECORDS_FOUND'), '', '', true);
			} else {

			?>
				<?= csrf_input('sla_times'); ?>
				<table id="table_lists" class="stripe hover order-column row-border" border="0" cellspacing="0" width="100%">

					<thead>
						<tr class="header">
							<td class="line issue_type"><?= trans('TIME'); ?></td>
							<td class="line editar" width="10%"><?= trans('BT_EDIT'); ?></td>
							<td class="line remover" width="10%"><?= trans('BT_REMOVE'); ?></td>
						</tr>
					</thead>
					<tbody>
						<?php
						
						foreach ($slaTimes as $row) {
						    ?>
							<tr>
								<td data-sort="<?= $row['slas_tempo']; ?>" class="line"><?= slaTimeFormatter($row['slas_tempo']); ?></td>
								<td class="line">
									<button type="button" 
											class="btn btn-secondary btn-sm btn-edit" 
											data-id="<?= $row['slas_cod']; ?>">
										<?= trans('BT_EDIT'); ?>
									</button>
								</td>
								<td class="line">
									<button type="button" 
											class="btn btn-danger btn-sm btn-confirm-delete" 
											data-id="<?= $row['slas_cod']; ?>">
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
				<?= csrf_input('sla_times'); ?>
				<div class="form-group row my-4">
					<div class="input-group">
						<label for="time_value" class="col-md-2 col-form-label col-form-label-sm text-md-right"><?= trans('TIME'); ?></label>
						<div class="form-group col-md-8">
							<input type="number" class="form-control " id="time_value" name="time_value" required min="1"/>
							<small class=" form-text text-mute"><?= trans('EQUIVALENT_TO'); ?> <span id="time_preview" class="font-weight-bold">0 minutos</span></small>
                    	</div>
						<div class="input-group-append col-md-2">
							<select class="form-control " id="unit_for_view" name="unit_for_view" required>
								<option value="min" selected><?= trans('MINUTES_UNIT'); ?></option>
								<option value="hour"><?= trans('HOURS_UNIT'); ?></option>
								<option value="day"><?= trans('DAYS_UNIT'); ?></option>
							</select>
						</div>
					</div>


					<div class="row w-100 mt-4"></div>
					<div class="form-group col-md-8 d-none d-md-block"></div>
					<div class="form-group col-12 col-md-2 ">

						<input type="hidden" name="action" id="action" value="new">
						<button type="submit" id="idSubmit" name="submit" class="btn btn-primary btn-block"><?= trans('BT_OK'); ?></button>
					</div>
					<div class="form-group col-12 col-md-2">
						<button type="reset" id="close_details" class="btn btn-secondary btn-block" ><?= trans('BT_CANCEL'); ?></button>
					</div>


				</div>
			</form>
		<?php
		} else

		if ((isset($action) && $action == "edit") && empty($_POST['submit'])) {

			$row = $slaTimes;
		    ?>
			<h6><?= trans('BT_EDIT'); ?></h6>
			<form method="post" action="<?= htmlspecialchars($_SERVER['PHP_SELF'], ENT_QUOTES, 'UTF-8'); ?>" id="form">
				<?= csrf_input('sla_times'); ?>
				<div class="form-group row my-4">
					<div class="input-group">
						<label for="time_value" class="col-md-2 col-form-label col-form-label-sm text-md-right"><?= trans('TIME'); ?></label>
						<div class="form-group col-md-8">
							<input type="number" class="form-control " id="time_value" name="time_value" value="<?= fromMinutesToUnit($row['slas_tempo'], $row['unit_for_view']); ?>" required min="1"/>
							<small class=" form-text text-mute"><?= trans('EQUIVALENT_TO'); ?> <span id="time_preview" class="font-weight-bold">0 minutos</span></small>
                    	</div>
						<div class="input-group-append col-md-2">
							<select class="form-control " id="unit_for_view" name="unit_for_view" required>
								<option value="min" <?= ($row['unit_for_view'] == "min") ? "selected" : ""; ?>><?= trans('MINUTES_UNIT'); ?></option>
								<option value="hour" <?= ($row['unit_for_view'] == "hour") ? "selected" : ""; ?>><?= trans('HOURS_UNIT'); ?></option>
								<option value="day" <?= ($row['unit_for_view'] == "day") ? "selected" : ""; ?>><?= trans('DAYS_UNIT'); ?></option>
							</select>
						</div>
					</div>
					
					<div class="row w-100"></div>
					<div class="form-group col-md-8 d-none d-md-block">
					</div>
					<div class="form-group col-12 col-md-2 ">
                        <input type="hidden" name="cod" value="<?= $cod; ?>">
                        <input type="hidden" name="action" id="action" value="edit">
						<button type="submit" id="idSubmit" name="submit" value="edit" class="btn btn-primary btn-block"><?= trans('BT_OK'); ?></button>
					</div>
					<div class="form-group col-12 col-md-2">
						<button type="reset" id="close_details" class="btn btn-secondary btn-block" ><?= trans('BT_CANCEL'); ?></button>
					</div>
				</div>
			</form>
		<?php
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
				columnDefs: [{
					searchable: false,
					orderable: false,
					targets: ['editar', 'remover']
				}],
				"language": <?= file_get_contents('../../includes/components/datatables/datatables.pt-br.json'); ?>,
			});

			/* Identificar se a janela está sendo carregada em uma popup (iframe dentro de uma modal) */
			if (isInIframe()) {
				if (!isMainIframe()) {
					$('#close_details').text($('#label_close').val()).on("click", function() {
						window.parent.closeIframe();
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
					url: '../process/times_for_slas_process.php',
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
						
						if ((isInIframe() && !isMainIframe()) || isPopup()) {
							if ($('#time_value').length > 0 && $('#time_value').val() != '') {
								if (!isMainIframe()) {
									window.parent.loadClientsStatus();
									window.parent.closeIframe();
								} else {
									window.opener.loadClientsStatus();
									window.opener.closeIframe();
								}
							}
						}


						
						var url = '<?= htmlspecialchars($_SERVER['PHP_SELF'], ENT_QUOTES, 'UTF-8') ?>';
						$(location).prop('href', url);
						return false;
					}
				});
				return false;
			});

			
			if ($('#time_value').length > 0) {
				
				/* Exibição formatada para o tempo */
				const inputTime = document.getElementById('time_value');
				const selectUnit = document.getElementById('unit_for_view');
				const previewSpan = document.getElementById('time_preview');

				// Função auxiliar para singular/plural (igual ao PHP)
				const formatUnit = (value, singular, plural) => {
					return `${value} ${value === 1 ? singular : plural}`;
				};

				// Função principal que calcula e formata o tempo
				function updateSlaPreview() {
					const inputValue = parseInt(inputTime.value, 10);
					const unit = selectUnit.value;

					// Se o input estiver vazio, for zero ou inválido, zera a exibição
					if (isNaN(inputValue) || inputValue <= 0) {
						previewSpan.textContent = "0 minutos";
						return;
					}

					// PASSO 1: Normalizar tudo para minutos
					let totalMinutes = inputValue;
					if (unit === 'hour') {
						totalMinutes = inputValue * 60;
					} else if (unit === 'day') {
						totalMinutes = inputValue * 1440; // 24 * 60
					}

					// PASSO 2: Aplicar as regras de formatação (A mesma lógica do seu PHP)
					let parts = [];

					// Regra 1: Menor do que 1 hora (< 60 minutos)
					if (totalMinutes < 60) {
						previewSpan.textContent = formatUnit(totalMinutes, 'minuto', 'minutos');
						return;
					}

					// Regra 2: A partir de 1 hora e até 48 horas (<= 2880 minutos)
					if (totalMinutes <= 2880) {
						const hours = Math.floor(totalMinutes / 60);
						const minutes = totalMinutes % 60;

						parts.push(formatUnit(hours, 'hora', 'horas'));
						if (minutes > 0) parts.push(formatUnit(minutes, 'minuto', 'minutos'));
						
						previewSpan.textContent = parts.join(' e ');
						return;
					}

					// Regra 3: Superior a 48 horas (> 2880 minutos)
					const days = Math.floor(totalMinutes / 1440);
					const hours = Math.floor((totalMinutes % 1440) / 60);
					const minutes = totalMinutes % 60;

					parts.push(formatUnit(days, 'dia', 'dias'));
					if (hours > 0) parts.push(formatUnit(hours, 'hora', 'horas'));
					if (minutes > 0) parts.push(formatUnit(minutes, 'minuto', 'minutos'));

					previewSpan.textContent = parts.join(' e ');
				}

				// Adiciona os "escutadores" de eventos para disparar a atualização em tempo real
				inputTime.addEventListener('input', updateSlaPreview);
				selectUnit.addEventListener('change', updateSlaPreview);

				// Dispara a função uma vez no carregamento da página (útil para a tela de Edição)
				updateSlaPreview();
			}
			
			
			
			
			
			
			
			
			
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
				url: '../process/times_for_slas_process.php',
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

		function isInIframe() {
			return (window.location !== window.parent.location) ? true : false;
		}

		function isMainIframe() {
			var iframeParent = window.parent.document.getElementById('iframeMain');
			return (iframeParent) ? true : false;
		}
	
	</script>
</body>

</html>
