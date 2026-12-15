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

$conn = ConnectPDO::getInstance();

$areaAdmin = 0;
$cod = treatArrayKeyValue($_GET, 'cod', 'int');
$areaId = treatArrayKeyValue($_GET, 'area', 'int');

$action = treatArrayKeyValue($_GET, 'action');
$allowedActions = ['edit', 'delete'];
if (isset($_GET['action']) && in_array($_GET['action'], $allowedActions)) {
    $action = $_GET['action'];
}

if (empty($areaId)) {
    echo message('danger', 'Ooops', trans('SOME_ERROR_DONT_PROCEED'), '', '', true);
    exit;
}

$areaInfo = getAreaInfo($conn, $areaId);


use includes\classes\AuthNew;
$auth = new AuthNew($_SESSION['s_logado'], $_SESSION['s_nivel'], 1);

?>
<!DOCTYPE html>
<html lang="pt-BR">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" type="text/css" href="../../includes/css/estilos.css" />
    <link rel="stylesheet" type="text/css" href="../../includes/css/my_datatables.css" />
    <link rel="stylesheet" type="text/css" href="../../includes/components/bootstrap/custom.css" />
    <link rel="stylesheet" type="text/css" href="../../includes/components/fontawesome/css/all.min.css" />
    <link rel="stylesheet" type="text/css" href="../../includes/components/datatables/datatables.min.css" />
	<link rel="stylesheet" type="text/css" href="../../includes/css/estilos_custom.css" />

    <title><?= APP_NAME; ?>&nbsp;<?= VERSAO; ?></title>

    <style>
        .issue-shown:before {
            font-family: "Font Awesome\ 5 Free";
            /* content: "\f146"; */
            content: "\f06e";
            font-weight: 900;
            font-size: 16px;
        }

        .issue-hidden:before {
            font-family: "Font Awesome\ 5 Free";
            /* content: "\f0fe"; */
            content: "\f070";
            font-weight: 900;
            font-size: 16px;
        }

        .area-ban:before {
            font-family: "Font Awesome\ 5 Free";
            content: "\f05e";
            font-weight: 900;
            font-size: 16px;
        }

        .help-tip {
			cursor: help;
		}

		li.except_areas {
			line-height: 1.5em;
		}

        .table-danger, .table-danger > .sorting_1 {
            background-color: #F2C6C4 !important;
            /* color: white !important; */
        }

       
    </style>


</head>

<body>


    <div class="container">
        <div id="idLoad" class="loading" style="display:none"></div>
    </div>

    <div id="divResult"></div>


    <div class="container-fluid">
        <h4 class="my-4 help-tip" title="<?= trans('PROBLEM_TYPES_PER_AREA'); ?>" data-toggle="popover" data-placement="top" data-trigger="hover" data-content="<?= trans('TEXT_ISSUES_BY_AREA'); ?>"><i class="fas fa-exclamation-circle text-secondary"></i>&nbsp;<?= trans('PROBLEM_TYPES_PER_AREA'); ?></h4>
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

        $config = getConfig($conn);

        $query = "SELECT * FROM areas_x_issues as ai, problemas as p 
                    LEFT JOIN sla_solucao as sl on sl.slas_cod = p.prob_sla 
                    LEFT JOIN prob_tipo_1 as pt1 on pt1.probt1_cod = p.prob_tipo_1 
                    LEFT JOIN prob_tipo_2 as pt2 on pt2.probt2_cod = p.prob_tipo_2 
                    LEFT JOIN prob_tipo_3 as pt3 on pt3.probt3_cod = p.prob_tipo_3 
                    LEFT JOIN prob_tipo_4 as pt4 on pt4.probt4_cod = p.prob_tipo_4 
                    LEFT JOIN prob_tipo_5 as pt5 on pt5.probt5_cod = p.prob_tipo_5 
                    LEFT JOIN prob_tipo_6 as pt6 on pt6.probt6_cod = p.prob_tipo_6 
                WHERE 
                    (ai.area_id = :area OR ai.area_id IS NULL) AND p.prob_id = ai.prob_id
                    ";


        /* areas_x_issues: area_id | prob_id */

        if (!empty($cod)) {
            $query .= " AND p.prob_id = :cod";
        }

        $query .= " ORDER BY p.problema";
        $resultado = $conn->prepare($query);
        $resultado->bindParam("area", $areaId, PDO::PARAM_INT);
        if (!empty($cod)) {
            $resultado->bindParam("cod", $cod);
        }
        $resultado->execute();

        $registros = $resultado->rowCount();

        if ((!isset($_GET['action'])) && !isset($_POST['submit'])) {

        ?>
            <!-- Modais -->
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

            <div class="modal fade" id="addExceptionModal" tabindex="-1" role="dialog" aria-labelledby="exampleModalLabel" aria-hidden="true">
                <div class="modal-dialog">
                    <div class="modal-content">
                        <div class="modal-header bg-light">
                            <h5 class="modal-title" id="labelAddExceptionModal"><i class="fas fa-exclamation-triangle text-secondary"></i>&nbsp;<?= trans('HIDE_TYPE_OF_ISSUE'); ?></h5>
                            <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                                <span aria-hidden="true">&times;</span>
                            </button>
                        </div>
                        <div class="modal-body">
                            <?= trans('CONFIRM_HIDE_TYPE_OF_ISSUE'); ?>?
                        </div>
                        <div class="modal-footer bg-light">
                            <button type="button" class="btn btn-secondary" data-dismiss="modal"><?= trans('BT_CANCEL'); ?></button>
                            <button type="button" id="addExceptionButton" class="btn"><?= trans('BT_OK'); ?></button>
                        </div>
                    </div>
                </div>
            </div>

            <div class="modal fade" id="removeExceptionModal" tabindex="-1" role="dialog" aria-labelledby="exampleModalLabel" aria-hidden="true">
                <div class="modal-dialog">
                    <div class="modal-content">
                        <div class="modal-header bg-light">
                            <h5 class="modal-title" id="labelRemoveExceptionModal"><i class="fas fa-exclamation-triangle text-secondary"></i>&nbsp;<?= trans('SHOW_TYPE_OF_ISSUE'); ?></h5>
                            <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                                <span aria-hidden="true">&times;</span>
                            </button>
                        </div>
                        <div class="modal-body">
                            <?= trans('CONFIRM_SHOW_TYPE_OF_ISSUE'); ?>?
                        </div>
                        <div class="modal-footer bg-light">
                            <button type="button" class="btn btn-secondary" data-dismiss="modal"><?= trans('BT_CANCEL'); ?></button>
                            <button type="button" id="removeExceptionButton" class="btn "><?= trans('BT_OK'); ?></button>
                        </div>
                    </div>
                </div>
            </div>

            <?php
            // trans('TEXT_ISSUES_BY_AREA') . '<hr>' . 
            echo message('info', '', trans('SELECTED_AREA') . ': <b>' . $areaInfo['area_name'] . '</b>', '', '', true, 'fas fa-arrow-right');
            ?>
            <button class="btn btn-sm btn-primary" id="idBtIncluir" name="new"><?= trans("ACT_NEW"); ?></button><br /><br />
            <?= trans('MANAGE_RELATED_ITENS'); ?>:&nbsp;<button class="btn btn-sm btn-secondary manage" data-location="cat_prob1" name="probtp1"><?= $config['conf_prob_tipo_1']; ?></button>
            <button class="btn btn-sm btn-secondary manage" data-location="cat_prob2" name="probtp2"><?= $config['conf_prob_tipo_2']; ?></button>
            <button class="btn btn-sm btn-secondary manage" data-location="cat_prob3" name="probtp3"><?= $config['conf_prob_tipo_3']; ?></button>
            <button class="btn btn-sm btn-secondary manage" data-location="cat_prob4" name="probtp4"><?= $config['conf_prob_tipo_4']; ?></button>
            <button class="btn btn-sm btn-secondary manage" data-location="cat_prob5" name="probtp5"><?= $config['conf_prob_tipo_5']; ?></button>
            <button class="btn btn-sm btn-secondary manage" data-location="cat_prob6" name="probtp6"><?= $config['conf_prob_tipo_6']; ?></button>
            <br /><br />
            <?php
            if ($registros == 0) {
                echo message('info', '', trans('NO_RECORDS_FOUND'), '', '', true);
            } else {

            ?>
                <?= csrf_input('issues_by_area'); ?>
                <table id="table_lists" class="stripe hover order-column row-border" border="0" cellspacing="0" width="100%">

                    <thead>
                        <tr class="header">
                            <td class="line issue_type"><?= trans('ISSUE_TYPE'); ?></td>
                            <td class="line description" width="20%"><?= trans('DESCRIPTION'); ?></td>
                            <td class="line area"><?= trans('AREA'); ?></td>
                            <td class="line sla"><?= trans('COL_SLA'); ?></td>
                            <td class="line tipo_1"><?= $config['conf_prob_tipo_1']; ?></td>
                            <td class="line tipo_2"><?= $config['conf_prob_tipo_2']; ?></td>
                            <td class="line tipo_3"><?= $config['conf_prob_tipo_3']; ?></td>
                            <td class="line tipo_3"><?= $config['conf_prob_tipo_4']; ?></td>
                            <td class="line tipo_3"><?= $config['conf_prob_tipo_5']; ?></td>
                            <td class="line tipo_3"><?= $config['conf_prob_tipo_6']; ?></td>
                            <td class="line prob_active"><?= trans('ACTIVE_O'); ?></td>
                            <td class="line editar"><?= trans('VISIBILITY'); ?></td>
                            <td class="line editar"><?= trans('BT_EDIT'); ?></td>
                            <td class="line remover"><?= trans('BT_REMOVE'); ?></td>
                        </tr>
                    </thead>
                    <tbody>
                        <?php

                        foreach ($resultado->fetchall() as $row) {

                            
                            // $tr_class = '';
                            $active = ($row['prob_active'] ? '<span class="text-success"><i class="fas fa-check"></i></span>' : '');
                            $tr_class = (empty($active) ? 'table-danger': '');

                            /* Exceções para áreas de atendimento */
                            $exception_areas = [];
                            $button_class = 'text-secondary area-ban';
                            
                            $hint = '';
                            $exception_function = '';
                            $disable = ' disabled';


                            $areasByIssue = getAreasByIssue($conn, $row['prob_id'], trans('ALL_A'));
                            $linkedAreas = "";
                            foreach ($areasByIssue as $areaByIssue) {

								if ($areaByIssue['sistema'] != trans('ALL_A')) {
									$linkedAreas .= '<li class="except_areas text-secondary" data-content="' . $areaByIssue['sis_id'] . '">' . $areaByIssue['sistema'] ?? '' . '</li>';
								} else {
									$linkedAreas .= '<li class=" text-secondary" data-content="">' . $areaByIssue['sistema'] ?? '' . '</li>';

                                    /* Permite alteração de visibilidade apenas para tipos de problemas que estejam visívels para todas as áreas e ativos no sistema */
                                    if (!empty($active)) {
                                        $disable = '';
                                        $button_class = 'text-primary issue-shown';
                                        $hint = trans('DONT_SHOW_TO_THIS_AREA');
                                        $exception_function = 'confirmAddExceptionModal';

                                        if (!empty($row['prob_not_area'])) {
                                            $exception_areas = explode(',', $row['prob_not_area']);

                                            if (in_array($areaId, $exception_areas)) {
                                                $button_class = 'text-danger issue-hidden';
                                                $hint = trans('SHOW_AGAIN_TO_THIS_AREA');
                                                $exception_function = 'confirmRemoveExceptionModal';
                                                $tr_class = 'table-danger';
                                            }
                                        }
                                    }
								}
                            }

                            $td_class = (empty($listAreas) ? 'except_areas' : '');

                            $formattedTime = (!empty($row['slas_tempo']) ? slaTimeFormatter($row['slas_tempo']) : trans('NOT_DEFINED'));

                        ?>
                            <tr class='<?= $tr_class; ?>'>
                                <td class="line"><?= $row['problema']; ?></td>
                                <td class="line"><?= $row['prob_descricao']; ?></td>
                                <td class="line <?= $td_class; ?>"><?= $linkedAreas; ?></td>
                                <td class="line"><?= $formattedTime; ?></td>
                                <td class="line"><?= ($row['probt1_desc'] == '' ? '<span class="text-danger"><i class="fas fa-ban"></i></span>' : $row['probt1_desc']); ?></td>
                                <td class="line"><?= ($row['probt2_desc'] == '' ? '<span class="text-danger"><i class="fas fa-ban"></i></span>' : $row['probt2_desc']); ?></td>
                                <td class="line"><?= ($row['probt3_desc'] == '' ? '<span class="text-danger"><i class="fas fa-ban"></i></span>' : $row['probt3_desc']); ?></td>
                                <td class="line"><?= ($row['probt4_desc'] == '' ? '<span class="text-danger"><i class="fas fa-ban"></i></span>' : $row['probt4_desc']); ?></td>
                                <td class="line"><?= ($row['probt5_desc'] == '' ? '<span class="text-danger"><i class="fas fa-ban"></i></span>' : $row['probt5_desc']); ?></td>
                                <td class="line"><?= ($row['probt6_desc'] == '' ? '<span class="text-danger"><i class="fas fa-ban"></i></span>' : $row['probt6_desc']); ?></td>
                                <td class="line"><?= $active; ?></td>
                                <td class="line"><button type="button" class="btn btn-sm <?= $button_class; ?>"  data-toggle="popover" data-placement="top" data-trigger="hover" data-content="<?= $hint; ?>" onclick="<?= $exception_function; ?>('<?= $areaId; ?>', '<?= $row['prob_id']; ?>')" <?= $disable; ?>></button></td>
                                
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
											data-id="<?= $row['prob_id']; ?>" 
                                            data-area="<?= $areaId; ?>">
										<?= trans('REMOVE'); ?>
									</button>
								</td>
                            </tr>

                        <?php
                        }
                        /* 
                        <td class="line"><button type="button" class="btn btn-secondary btn-sm" onclick="redirect('types_of_issues_4.0.php?action=edit&cod=<?= $row['prob_id']; ?>')"><?= trans('BT_EDIT'); ?></button></td>
                                <td class="line"><button type="button" class="btn btn-danger btn-sm" onclick="confirmDeleteModal('<?= $row['prob_id']; ?>', <?= $areaId; ?>)"><?= trans('REMOVE'); ?></button></td>
                         */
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
    <!-- <script type="text/javascript" src="../../includes/components/jquery/jquery-ui-1.12.1/jquery-ui.js"></script> -->
    <script src="../../includes/components/bootstrap/js/bootstrap.bundle.js"></script>
    <script type="text/javascript" charset="utf8" src="../../includes/components/datatables/datatables.js"></script>
    <script type="text/javascript">
        $(function() {

            $.ajaxSetup({
                headers: {
                    'X-CSRF-Token': '<?= $_SESSION['csrf_token_ajax'] ?? '' ?>'
                }
            });

            $(function() {
                $('[data-toggle="popover"]').popover({
                    html: true
                })
            });

            $('.popover-dismiss').popover({
                trigger: 'focus'
            });

            $('#table_lists').DataTable({
                paging: true,
                deferRender: true,
                columnDefs: [{
                    searchable: false,
                    orderable: false,
                    targets: ['editar', 'remover']
                }],
                "language": {
                    "url": "../../includes/components/datatables/datatables.pt-br.json"
                }
            });

            $('.manage').on('click', function() {
                loadInModal($(this).attr('data-location'));
            });


            loadCat1();
			loadCat2();
			loadCat3();
			loadCat4();
			loadCat5();
			loadCat6();

            $('.manage_categories').on('click', function() {
                loadInPopup($(this).attr('data-location'), $(this).attr('data-params'));
            });


            $(document).on('click', '.btn-edit', function() {
				var id = $(this).data('id');
				var baseDir = 'types_of_issues_4.0.php';
				window.location.href = baseDir + '?action=edit&cod=' + id;
			});

			$(document).on('click', '.btn-confirm-delete', function() {
				var id = $(this).data('id');
                var area = $(this).data('area');
				confirmDeleteModal(id, area);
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
                var url = 'types_of_issues_4.0.php?action=new';
                $(location).prop('href', url);
            });

            $('#bt-cancel').on('click', function() {
                var url = '<?= htmlspecialchars($_SERVER['PHP_SELF'], ENT_QUOTES, 'UTF-8') ?>';
                $(location).prop('href', url);
            });
        });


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


        function confirmAddExceptionModal(areaId, issueId) {
            $('#addExceptionModal').modal();
            $('#addExceptionButton').html('<a class="btn btn-danger" onclick="addException(' + areaId + ', ' + issueId + ')"><?= trans('BT_OK'); ?></a>');
        }

        function addException(areaId, issueId) {

            var loading = $(".loading");
            $(document).ajaxStart(function() {
                loading.show();
            });
            $(document).ajaxStop(function() {
                loading.hide();
            });

            $.ajax({
                url: './issues_by_area_process.php',
                method: 'POST',
                data: {
                    area: areaId,
                    issue: issueId,
                    action: 'add_exception'
                },
                dataType: 'json',
            }).done(function(response) {
                var url = '<?= htmlspecialchars($_SERVER['PHP_SELF'], ENT_QUOTES, 'UTF-8'); ?>?area=' + areaId;
                $(location).prop('href', url);
                return false;
            });
            return false;
        }

        function confirmRemoveExceptionModal(areaId, issueId) {
            $('#removeExceptionModal').modal();
            $('#removeExceptionButton').html('<a class="btn btn-primary" onclick="removeException(' + areaId + ', ' + issueId + ')"><?= trans('BT_OK'); ?></a>');
        }

        function removeException(areaId, issueId) {

            var loading = $(".loading");
            $(document).ajaxStart(function() {
                loading.show();
            });
            $(document).ajaxStop(function() {
                loading.hide();
            });

            $.ajax({
                url: './issues_by_area_process.php',
                method: 'POST',
                data: {
                    area: areaId,
                    issue: issueId,
                    action: 'remove_exception',
                    csrf: $('#csrf').val(),
                    csrf_session_key: $('#csrf_session_key').val()
                },
                dataType: 'json',
            }).done(function(response) {
                var url = '<?= htmlspecialchars($_SERVER['PHP_SELF'], ENT_QUOTES, 'UTF-8'); ?>?area=' + areaId;
                $(location).prop('href', url);
                return false;
            });
            return false;
        }


        var idToDelete = null;
        var areaIdToDelete = null;
		function confirmDeleteModal(id, areaId) {
			idToDelete = id;
            areaIdToDelete = areaId;
			$('#deleteModal').modal('show');
		}
		$('#deleteButton').on('click', function() {
			if (idToDelete !== null) {
				deleteData(idToDelete, areaIdToDelete);
			}
		});

        function deleteData(id, areaId) {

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
                var url = '<?= htmlspecialchars($_SERVER['PHP_SELF'], ENT_QUOTES, 'UTF-8') ?>?area=' + areaId;
                $(location).prop('href', url);
                return false;
            });
            return false;
            // $('#deleteModal').modal('hide'); // now close modal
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