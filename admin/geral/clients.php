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

//[undo]require_once __DIR__ . "/" . "../../includes/include_geral_new.inc.php";
require_once __DIR__ . "/" . "../../includes/classes/ConnectPDO.php";

use includes\classes\ConnectPDO;

use includes\classes\AuthNew;
$auth = new AuthNew($_SESSION['s_logado'], $_SESSION['s_nivel'], 1);

$_SESSION['s_page_admin'] = htmlspecialchars($_SERVER['PHP_SELF'], ENT_QUOTES, 'UTF-8');

$conn = ConnectPDO::getInstance();

$config = getConfig($conn);
$configExt = getConfigValues($conn);

/* Não permitir desativação ou remoção do cliente padrão do sistema */
$systemClient = [1];

/* Chaves Definidas na tipagem no banco de dados */
$docTypes = array(
    'cnpj' => trans('CNPJ'),
    'cpf' => trans('CPF'),
    'outro' => trans('OTHER')
);

//\d{2}\.\d{3}\.\d{3}\/\d{4}\-\d{2}
//[A-Za-z0-9]{2}\.[A-Za-z0-9]{3}\.[A-Za-z0-9]{3}\/[A-Za-z0-9]{4}\-\d{2}
$maskTypes = array(
    'cnpj' => '[A-Za-z0-9]{2}\.[A-Za-z0-9]{3}\.[A-Za-z0-9]{3}\/[A-Za-z0-9]{4}\-\d{2}',
    'cpf' => '\d{3}\-\d{2}',
    'outro' => ''
);

$clientStatus = getClientsStatus($conn);

$clientTypes = getClientsTypes($conn);

$requesterAreas = getAreas($conn, 0, 1, 0);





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
    <link rel="stylesheet" type="text/css" href="../../includes/components/bootstrap-select/dist/css/bootstrap-select.min.css" />
	<link rel="stylesheet" type="text/css" href="../../includes/css/my_bootstrap_select.css" />
	<link rel="stylesheet" type="text/css" href="../../includes/css/estilos_custom.css" />

    <title><?= APP_NAME; ?>&nbsp;<?= VERSAO; ?></title>
</head>

<body>


    <div class="container">
        <div id="idLoad" class="loading" style="display:none"></div>
    </div>

    <div id="divResult"></div>

    <input type="hidden" name="empty_address" id="empty_address" value="<?= trans('HELPER_BASE_UNIT_ADDRESS'); ?>">
    <div class="container-fluid">
        <!-- fas fa house-user -->
        <h5 class="my-4"><i class="fas fa-user-tie text-secondary"></i>&nbsp;<?= trans('CLIENTS'); ?></h5>
        <div id="div_flash"></div>
        <div class="modal" id="modal" tabindex="-1" style="z-index:9001!important">
            <div class="modal-dialog modal-xl">
                <div class="modal-content">
                    <div id="divDetails" style="position:relative">
                        <iframe id="iframe-content"  frameborder="1" style="position:absolute;top:0px;width:100%;height:100vh;"></iframe>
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
        
        $clients = getClients($conn, $cod);
        
        $registros = count($clients);
        
        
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
                <?= csrf_input(); ?>
                <table id="table_clients" class="stripe hover order-column row-border" border="0" cellspacing="0" width="100%">
                    <thead>
                        <tr class="header">
                            <td class="line fullname"><?= trans('COL_NAME'); ?></td>
                            <td class="line nickname"><?= trans('ALIAS'); ?></td>
                            <td class="line client_type"><?= trans('CLIENT_TYPE'); ?></td>
                            <td class="line contact_name"><?= trans('CONTACT'); ?></td>
                            <td class="line contact_email"><?= trans('CONTACT_EMAIL'); ?></td>
                            <td class="line contact_phone"><?= trans('CONTACT_PHONE'); ?></td>
                            <td class="line client_address"><?= trans('BASE_UNIT'); ?></td>
                            <td class="line col_check" width="8%"><?= trans('ACTIVE_O'); ?></td>
                            <td class="line editar"><?= trans('BT_EDIT'); ?></td>
                            <td class="line remover"><?= trans('BT_REMOVE'); ?></td>
                        </tr>
                    </thead>
                    <?php
                    $addressKeys = ['addr_street', 'addr_number', 'addr_complement', 'addr_neighborhood', 'addr_cep', 'addr_city', 'addr_uf'];
                    foreach ($clients as $client) {

                        $isSystemClient = (in_array($client['id'], $systemClient) ? true : false);
						$is_default = ($isSystemClient ? ' <span class="badge badge-primary p-2">' . trans("CLIENT_PROVIDER") . '</span>' : '');

						$active_status = ($client['is_active'] == 1 ? '<span class="text-success"><i class="fas fa-check"></i></span>' : '<span class="text-secondary"><i class="fas fa-ban"></i></span>');


                        $removable = ($isSystemClient ? " disabled" : "");
                        ?>
                            <tr>
                                <td class="line"><?= $client['fullname']; ?><?= $is_default; ?></td>
                                <td class="line"><?= $client['nickname']; ?></td>
                                <?php
                                    $clientType = "";
                                    if (!empty($client['type'])) {
                                        $clientType = getClientsTypes($conn, $client['type'])['type_name'];
                                    }

                                    $baseunitName = "";
                                    $address = "";
                                    $unitInfo = [];
                                    if (!empty($client['base_unit'])) {
                                        $unitInfo = getUnits($conn, null, (int)$client['base_unit']);
                                        $baseunitName = '<p class="font-weight-bold">' . $unitInfo["inst_nome"] . '</p>';
                                        $locationArray = [];
                                        foreach ($addressKeys as $key) {
                                            $locationArray[] = $unitInfo[$key];
                                        }
                                        $address = implode(" - ", array_filter($locationArray));
                                    }
                                ?>
                                <td class="line"><?= $clientType; ?></td>
                                <td class="line"><?= $client['contact_name']; ?></td>
                                <td class="line"><?= $client['contact_email']; ?></td>
                                <td class="line"><?= $client['contact_phone']; ?></td>
                                <td class="line"><?= $baseunitName . $address; ?></td>
                                <td class="line"><?= $active_status; ?></td>
                                <td class="line">
									<button type="button" 
											class="btn btn-secondary btn-sm btn-edit" 
											data-id="<?= $client['id']; ?>">
										<?= trans('BT_EDIT'); ?>
									</button>
								</td>
								<td class="line">
									<button type="button" 
											class="btn btn-danger btn-sm btn-confirm-delete" 
											data-id="<?= $client['id']; ?>">
										<?= trans('REMOVE'); ?>
									</button>
								</td>
                                
                            </tr>
                        <?php
                        /* 
                        <td class="line"><button type="button" class="btn btn-secondary btn-sm" onclick="redirect('<?= htmlspecialchars($_SERVER['PHP_SELF'], ENT_QUOTES, 'UTF-8'); ?>?action=edit&cod=<?= $client['id']; ?>')"><?= trans('BT_EDIT'); ?></button></td>
                                <td class="line"><button type="button" class="btn btn-danger btn-sm" <?= $removable; ?> onclick="confirmDeleteModal('<?= $client['id']; ?>')"><?= trans('REMOVE'); ?></button></td>
                        */
                    }
                    ?>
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

                    <label for="client_name" class="col-md-2 col-form-label col-form-label-sm text-md-right"><?= trans('CLIENT_NAME'); ?></label>
                    <div class="form-group col-md-4">
                        <input type="text" class="form-control" id="client_name" name="client_name" required />
                    </div>

                    <label for="nickname" class="col-md-2 col-form-label col-form-label-sm text-md-right"><?= trans('ALIAS'); ?></label>
                    <div class="form-group col-md-4 ">
                        <input type="text" class="form-control " id="nickname" name="nickname" />
                    </div>

                    <label for="base_unit" class="col-md-2 col-form-label col-form-label-sm text-md-right"><?= trans('BASE_UNIT'); ?></label>
                    <div class="form-group col-md-4 ">
                        <div class="input-group">
                            <select class="form-control bs-select" id="base_unit" name="base_unit">
                                <option value=""><?= trans('SEL_SELECT'); ?></option>
                            </select>
                            <div class="input-group-append">
                                <div class="input-group-text manage_popups" data-location="units" data-params="action=new" title="<?= trans('NEW'); ?>" data-placeholder="<?= trans('NEW'); ?>" data-toggle="popover" data-placement="top" data-trigger="hover">
                                    <i class="fas fa-plus"></i>
                                </div>
                            </div>
                        </div>
                    </div>

                    <label for="domain" class="col-md-2 col-form-label col-form-label-sm text-md-right" data-toggle="popover" data-placement="top" data-trigger="hover" data-content="<?= trans('HELPER_CLIENT_DOMAIN'); ?>"><?= trans('CLIENT_DOMAIN'); ?></label>
                    <div class="form-group col-md-4 ">
                        <input type="text" class="form-control " id="domain" name="domain" />
                    </div>

                    <div class="w-100"></div>
                    <label for="client_address" class="col-md-2 col-form-label col-form-label-sm text-md-right"><?= trans('CLIENT_ADDRESS'); ?></label>
                    <div class="form-group col-md-10 ">
                        <textarea class="form-control " id="client_address" name="client_address" readonly></textarea>
                    </div>

                    <label for="doc_type" class="col-md-2 col-form-label col-form-label-sm text-md-right"><?= trans('DOCUMENT_TYPE'); ?></label>
                    <div class="form-group col-md-4 ">
                        <select class="form-control" id="doc_type" name="doc_type">
                            <?php
                                foreach ($docTypes as $key => $value) {
                                    ?>
                                        <option value="<?= $key; ?>"><?= $value; ?></option>
                                    <?php
                                }
                            ?>
                        </select>
                    </div>

                    <label for="document_number" class="col-md-2 col-form-label col-form-label-sm text-md-right"><?= trans('DOCUMENT_VALUE'); ?></label>
                    <div class="form-group col-md-4 ">
                        <input type="text" class="form-control " id="document_number" name="document_number" />
                    </div>

                    <label for="contact_name" class="col-md-2 col-form-label col-form-label-sm text-md-right"><?= trans('CLIENT_CONTACT_NAME_1'); ?></label>
                    <div class="form-group col-md-4 ">
                        <input type="text" class="form-control " id="contact_name" name="contact_name" />
                    </div>

                    <label for="contact_email" class="col-md-2 col-form-label col-form-label-sm text-md-right"><?= trans('CLIENT_EMAIL_1'); ?></label>
                    <div class="form-group col-md-4 ">
                        <input type="email" class="form-control " id="contact_email" name="contact_email" />
                    </div>

                    <label for="contact_phone" class="col-md-2 col-form-label col-form-label-sm text-md-right"><?= trans('CLIENT_PHONE_1'); ?></label>
                    <div class="form-group col-md-4 ">
                        <input type="tel" class="form-control " id="contact_phone" name="contact_phone" />
                    </div>

                    <label for="contact_name_2" class="col-md-2 col-form-label col-form-label-sm text-md-right"><?= trans('CLIENT_CONTACT_NAME_2'); ?></label>
                    <div class="form-group col-md-4 ">
                        <input type="text" class="form-control " id="contact_name_2" name="contact_name_2" />
                    </div>

                    <label for="contact_email_2" class="col-md-2 col-form-label col-form-label-sm text-md-right"><?= trans('CLIENT_EMAIL_2'); ?></label>
                    <div class="form-group col-md-4 ">
                        <input type="email" class="form-control " id="contact_email_2" name="contact_email_2" />
                    </div>

                    <label for="contact_phone_2" class="col-md-2 col-form-label col-form-label-sm text-md-right"><?= trans('CLIENT_PHONE_2'); ?></label>
                    <div class="form-group col-md-4 ">
                        <input type="tel" class="form-control " id="contact_phone_2" name="contact_phone_2" />
                    </div>

                    

                    <label for="client_type" class="col-md-2 col-form-label col-form-label-sm text-md-right"><?= trans('CLIENT_TYPE'); ?></label>
                    <div class="form-group col-md-4 ">
                        <div class="input-group">
                            <select class="form-control bs-select" id="client_type" name="client_type">
                                <option value=""><?= trans('SEL_SELECT'); ?></option>
                                <?php
                                    foreach ($clientTypes as $type) {
                                        ?>
                                            <option value="<?= $type['id']; ?>"><?= $type['type_name']; ?></option>
                                        <?php
                                    }
                                ?>
                            </select>
                            <div class="input-group-append">
                                <div class="input-group-text manage_popups" data-location="client_types" data-params="action=new" title="<?= trans('NEW'); ?>" data-placeholder="<?= trans('NEW'); ?>" data-toggle="popover" data-placement="top" data-trigger="hover">
                                    <i class="fas fa-plus"></i>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- <label for="requester_area" class="col-md-2 col-form-label col-form-label-sm text-md-right"><?= trans('REQUESTER_AREA'); ?></label>
                    <div class="form-group col-md-4 ">
                        <select class="form-control" id="requester_area" name="requester_area">
                            <option value=""><?= trans('SEL_SELECT'); ?></option>
                            <?php
                                foreach ($requesterAreas as $area) {
                                    ?>
                                        <option value="<?= $area['sis_id']; ?>"><?= $area['sistema']; ?></option>
                                    <?php
                                }
                            ?>
                        </select>
                    </div> -->

                    <label for="client_status" class="col-md-2 col-form-label col-form-label-sm text-md-right"><?= trans('COL_STATUS'); ?></label>
                    <div class="form-group col-md-4 ">
                        <div class="input-group">
                            <select class="form-control  bs-select" id="client_status" name="client_status">
                                <option value=""><?= trans('SEL_SELECT'); ?></option>
                                <?php
                                    foreach ($clientStatus as $status) {
                                        ?>
                                            <option value="<?= $status['id']; ?>"><?= $status['status_name']; ?></option>
                                        <?php
                                    }
                                ?>
                            </select>
                            <div class="input-group-append">
                                <div class="input-group-text manage_popups" data-location="client_status" data-params="action=new" title="<?= trans('NEW'); ?>" data-placeholder="<?= trans('NEW'); ?>" data-toggle="popover" data-placement="top" data-trigger="hover">
                                    <i class="fas fa-plus"></i>
                                </div>
                            </div>
                        </div>
                    </div>



                    <label class="col-md-2 col-form-label col-form-label-sm text-md-right" data-toggle="popover" data-placement="top" data-trigger="hover" data-content="<?= trans('HELPER_INACTIVE_CLIENT'); ?>"><?= firstLetterUp(trans('ACTIVE_O')); ?></label>
					<div class="form-group col-md-4 ">
						<div class="switch-field">
							<?php
							$yesChecked = "checked";
							$noChecked = "";
							?>
							<input type="radio" id="client_active" name="client_active" value="yes" <?= $yesChecked; ?> />
							<label for="client_active"><?= trans('YES'); ?></label>
							<input type="radio" id="client_active_no" name="client_active" value="no" <?= $noChecked; ?> />
							<label for="client_active_no"><?= trans('NOT'); ?></label>
						</div>
					</div>

                </div>


                <div class="form-group row my-4">
                    <?php

                    /* Campos personalizados - customizados */
					$fields_id = [];
                    $custom_fields = getCustomFields($conn, null, 'clients', null, 1);
					if (!empty($custom_fields)) {

						$labelColSize = 2;
						$fieldColSize = 4;
						$fieldRowSize = 10;
					    ?>
						<h6 class="w-100 mt-5 ml-5 border-top p-4"><i class="fas fa-pencil-ruler text-secondary"></i>&nbsp;<?= firstLetterUp(trans('CUSTOM_FIELDS')); ?></h6>
						<?php
						foreach ($custom_fields as $row) {


                            $inlineAttributes = keyPairsToHtmlAttrs($row['field_attributes']);
                            $maskType = ($row['field_mask_regex'] ? 'regex' : 'mask');
                            $fieldMask = "data-inputmask-" . $maskType . "=\"" . $row['field_mask'] . "\"";
                        ?>

                            <?= ($row['field_type'] == 'textarea' ? '<div class="w-100"></div>'  : ''); ?>
                            <label for="<?= $row['field_name']; ?>" class="col-sm-<?= $labelColSize; ?> col-md-<?= $labelColSize; ?> col-form-label col-form-label-sm text-md-right " title="<?= $row['field_title']; ?>" data-toggle="popover" data-placement="top" data-trigger="hover" data-content="<?= $row['field_description']; ?>"><?= $row['field_label']; ?></label>
                            <div class="form-group col-md-<?= ($row['field_type'] == 'textarea' ? $fieldRowSize  : $fieldColSize); ?>">
                                <?php
                                if ($row['field_type'] == 'select') {
                                ?>
                                    <select class="form-control custom_field_select" name="<?= $row['field_name']; ?>" id="<?= $row['field_name']; ?>" <?= $inlineAttributes; ?>>
                                        <?php

                                        $options = [];
                                        $options = getCustomFieldOptionValues($conn, $row['id']);
                                        ?>
                                        <option value=""><?= trans('SEL_SELECT'); ?></option>
                                        <?php
                                        foreach ($options as $rowValues) {
                                        ?>
                                            <option value="<?= $rowValues['id']; ?>" <?= ($row['field_default_value'] == $rowValues['option_value'] ? " selected" : ""); ?>><?= $rowValues['option_value']; ?></option>
                                        <?php
                                        }
                                        ?>
                                    </select>
                                <?php
                                } elseif ($row['field_type'] == 'select_multi') {
                                ?>
                                    <select class="form-control custom_field_select_multi" name="<?= $row['field_name']; ?>[]" id="<?= $row['field_name']; ?>" multiple="multiple" placeholder="<?= $row['field_placeholder']; ?>" <?= $inlineAttributes; ?>>
                                        <?php
                                        $defaultSelections = explode(',', $row['field_default_value']);
                                        $options = [];
                                        $options = getCustomFieldOptionValues($conn, $row['id']);
                                        ?>
                                        <?php
                                        foreach ($options as $rowValues) {
                                        ?>
                                            <option value="<?= $rowValues['id']; ?>" <?= (in_array($rowValues['option_value'], $defaultSelections) ? ' selected' : ''); ?>><?= $rowValues['option_value']; ?></option>
                                        <?php
                                        }
                                        ?>
                                    </select>
                                <?php
                                } elseif ($row['field_type'] == 'number') {
                                ?>
                                    <input class="form-control custom_field_number" type="number" name="<?= $row['field_name']; ?>" id="<?= $row['field_name']; ?>" value="<?= $row['field_default_value'] ?? ''; ?>" placeholder="<?= $row['field_placeholder']; ?>" <?= $inlineAttributes; ?>>
                                <?php
                                } elseif ($row['field_type'] == 'checkbox') {
                                    $checked_checkbox = ($row['field_default_value'] ? " checked" : "");
                                ?>
                                    <div class="form-check form-check-inline">
                                        <input class="form-check-input custom_field_checkbox" type="checkbox" name="<?= $row['field_name']; ?>" id="<?= $row['field_name']; ?>" <?= $checked_checkbox ?> <?= $inlineAttributes; ?>>
                                        <legend class="col-form-label col-form-label-sm"><?= $row['field_placeholder']; ?></legend>
                                    </div>
                                <?php
                                } elseif ($row['field_type'] == 'textarea') {
                                ?>
                                    <textarea class="form-control custom_field_textarea" name="<?= $row['field_name']; ?>" id="<?= $row['field_name']; ?>" placeholder="<?= $row['field_placeholder']; ?>" <?= $inlineAttributes; ?>><?= $row['field_default_value'] ?? ''; ?></textarea>
                                <?php
                                } elseif ($row['field_type'] == 'date') {
                                ?>
                                    <input class="form-control custom_field_date" type="text" name="<?= $row['field_name']; ?>" id="<?= $row['field_name']; ?>" value="<?= $row['field_default_value'] ?? ''; ?>" placeholder="<?= $row['field_placeholder']; ?>" <?= $inlineAttributes; ?> autocomplete="off">
                                <?php
                                } elseif ($row['field_type'] == 'time') {
                                ?>
                                    <input class="form-control custom_field_time" type="text" name="<?= $row['field_name']; ?>" id="<?= $row['field_name']; ?>" value="<?= $row['field_default_value'] ?? ''; ?>" placeholder="<?= $row['field_placeholder']; ?>" <?= $inlineAttributes; ?> autocomplete="off">
                                <?php
                                } elseif ($row['field_type'] == 'datetime') {
                                ?>
                                    <input class="form-control custom_field_datetime" type="text" name="<?= $row['field_name']; ?>" id="<?= $row['field_name']; ?>" value="<?= $row['field_default_value'] ?? ''; ?>" placeholder="<?= $row['field_placeholder']; ?>" <?= $inlineAttributes; ?> autocomplete="off">
                                <?php
                                } else {
                                ?>
                                    <input class="form-control custom_field_text" type="text" name="<?= $row['field_name']; ?>" id="<?= $row['field_name']; ?>" value="<?= $row['field_default_value'] ?? ''; ?>" placeholder="<?= $row['field_placeholder']; ?>" <?= $fieldMask; ?> <?= $inlineAttributes; ?> autocomplete="off">
                                <?php
                                }
                                ?>
                            </div>
					<?php
						} /* foreach */
					}
                    ?>

                </div>



                <div class="form-group row my-4">
                    <div class="row w-100"></div>
                    <div class="form-group col-md-8 d-none d-md-block">
                    </div>
                    <div class="form-group col-12 col-md-2 ">

                        <input type="hidden" name="client_type_selected" value="" id="client_type_selected" />
                        <input type="hidden" name="client_status_selected" value="" id="client_status_selected" />
                        <input type="hidden" name="base_unit_selected" value="" id="base_unit_selected" />
                        <input type="hidden" name="cod" value="" id="cod" />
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
        
            $hasCustomFields = hasCustomFields($conn, $clients['id'], 'clients_x_cfields');
        
        ?>
            <form method="post" action="<?= htmlspecialchars($_SERVER['PHP_SELF'], ENT_QUOTES, 'UTF-8'); ?>" id="form">
                <?= csrf_input(); ?>
                
                <?php
                    $isSystemClient = (in_array($clients['id'], $systemClient) ? true : false);
                    if ($isSystemClient) {
                        echo message('info', '', trans('MSG_CLIENT_PROVIDER'), '', '', true);
                    }
                ?>
                
                
                <div class="form-group row my-4">

                <label for="client_name" class="col-md-2 col-form-label col-form-label-sm text-md-right"><?= trans('CLIENT_NAME'); ?></label>
                    <div class="form-group col-md-4">
                        <input type="text" class="form-control" id="client_name" name="client_name" value="<?= $clients['fullname']; ?>" required />
                    </div>

                    <label for="nickname" class="col-md-2 col-form-label col-form-label-sm text-md-right"><?= trans('ALIAS'); ?></label>
                    <div class="form-group col-md-4 ">
                        <input type="text" class="form-control " id="nickname" name="nickname" value="<?= $clients['nickname']; ?>"/>
                    </div>


                    <label for="base_unit" class="col-md-2 col-form-label col-form-label-sm text-md-right"><?= trans('BASE_UNIT'); ?></label>
                    <div class="form-group col-md-4 ">
                        <div class="input-group">
                            <select class="form-control bs-select" id="base_unit" name="base_unit">
                                <option value=""><?= trans('SEL_SELECT'); ?></option>
                            </select>
                            <div class="input-group-append">
                                <div class="input-group-text manage_popups" data-location="units" data-params="action=new" title="<?= trans('NEW'); ?>" data-placeholder="<?= trans('NEW'); ?>" data-toggle="popover" data-placement="top" data-trigger="hover">
                                    <i class="fas fa-plus"></i>
                                </div>
                            </div>
                        </div>
                    </div>

                    <label for="domain" class="col-md-2 col-form-label col-form-label-sm text-md-right" data-toggle="popover" data-placement="top" data-trigger="hover" data-content="<?= trans('HELPER_CLIENT_DOMAIN'); ?>"><?= trans('CLIENT_DOMAIN'); ?></label>
                    <div class="form-group col-md-4 ">
                        <input type="text" class="form-control " id="domain" name="domain" value="<?= $clients['domain']; ?>"/>
                    </div>

                    <div class="w-100"></div>
                    <label for="client_address" class="col-md-2 col-form-label col-form-label-sm text-md-right"><?= trans('CLIENT_ADDRESS'); ?></label>
                    <div class="form-group col-md-10 ">
                        <textarea class="form-control " id="client_address" name="client_address" readonly><?= $clients['address'];?></textarea>
                    </div>

                    <label for="doc_type" class="col-md-2 col-form-label col-form-label-sm text-md-right"><?= trans('DOCUMENT_TYPE'); ?></label>
                    <div class="form-group col-md-4 ">
                        <select class="form-control" id="doc_type" name="doc_type">
                            <?php
                                foreach ($docTypes as $key => $value) {
                                    ?>
                                        <option value="<?= $key; ?>"
                                        <?= $key == $clients['document_type'] ? " selected" : ""; ?>
                                        ><?= $value; ?></option>
                                    <?php
                                }
                            ?>
                        </select>
                    </div>

                    <label for="document_number" class="col-md-2 col-form-label col-form-label-sm text-md-right"><?= trans('DOCUMENT_VALUE'); ?></label>
                    <div class="form-group col-md-4 ">
                        <input type="text" class="form-control " id="document_number" name="document_number" value="<?= $clients['document_value']; ?>"/>
                    </div>

                    <label for="contact_name" class="col-md-2 col-form-label col-form-label-sm text-md-right"><?= trans('CLIENT_CONTACT_NAME_1'); ?></label>
                    <div class="form-group col-md-4 ">
                        <input type="text" class="form-control " id="contact_name" name="contact_name" value="<?= $clients['contact_name']; ?>"/>
                    </div>

                    <label for="contact_email" class="col-md-2 col-form-label col-form-label-sm text-md-right"><?= trans('CLIENT_EMAIL_1'); ?></label>
                    <div class="form-group col-md-4 ">
                        <input type="email" class="form-control " id="contact_email" name="contact_email" value="<?= $clients['contact_email']; ?>"/>
                    </div>

                    <label for="contact_phone" class="col-md-2 col-form-label col-form-label-sm text-md-right"><?= trans('CLIENT_PHONE_1'); ?></label>
                    <div class="form-group col-md-4 ">
                        <input type="tel" class="form-control " id="contact_phone" name="contact_phone" value="<?= $clients['contact_phone']; ?>"/>
                    </div>

                    <label for="contact_name_2" class="col-md-2 col-form-label col-form-label-sm text-md-right"><?= trans('CLIENT_CONTACT_NAME_2'); ?></label>
                    <div class="form-group col-md-4 ">
                        <input type="text" class="form-control " id="contact_name_2" name="contact_name_2" value="<?= $clients['contact_name_2']; ?>"/>
                    </div>

                    <label for="contact_email_2" class="col-md-2 col-form-label col-form-label-sm text-md-right"><?= trans('CLIENT_EMAIL_2'); ?></label>
                    <div class="form-group col-md-4 ">
                        <input type="email" class="form-control " id="contact_email_2" name="contact_email_2" value="<?= $clients['contact_email_2']; ?>"/>
                    </div>

                    <label for="contact_phone_2" class="col-md-2 col-form-label col-form-label-sm text-md-right"><?= trans('CLIENT_PHONE_2'); ?></label>
                    <div class="form-group col-md-4 ">
                        <input type="tel" class="form-control " id="contact_phone_2" name="contact_phone_2" value="<?= $clients['contact_phone_2']; ?>"/>
                    </div>

                    

                    <label for="client_type" class="col-md-2 col-form-label col-form-label-sm text-md-right"><?= trans('CLIENT_TYPE'); ?></label>
                    <div class="form-group col-md-4 ">
                        <div class="input-group">
                            <select class="form-control bs-select" id="client_type" name="client_type">
                                <option value=""><?= trans('SEL_SELECT'); ?></option>
                                <?php
                                    foreach ($clientTypes as $type) {
                                        ?>
                                            <option value="<?= $type['id']; ?>"
                                            <?= ($type['id'] == $clients['type'] ? " selected" : ""); ?>
                                            ><?= $type['type_name']; ?></option>
                                        <?php
                                    }
                                ?>
                            </select>
                            <div class="input-group-append">
                                    <div class="input-group-text manage_popups" data-location="client_types" data-params="action=new" title="<?= trans('NEW'); ?>" data-placeholder="<?= trans('NEW'); ?>" data-toggle="popover" data-placement="top" data-trigger="hover">
                                        <i class="fas fa-plus"></i>
                                    </div>
                            </div>
                        </div>
                    </div>

                    <!-- <label for="requester_area" class="col-md-2 col-form-label col-form-label-sm text-md-right"><?= trans('REQUESTER_AREA'); ?></label>
                    <div class="form-group col-md-4 ">
                        <select class="form-control" id="requester_area" name="requester_area">
                            <option value=""><?= trans('SEL_SELECT'); ?></option>
                            <?php
                                foreach ($requesterAreas as $area) {
                                    ?>
                                        <option value="<?= $area['sis_id']; ?>"
                                        <?= ($area['sis_id'] == $clients['area'] ? " selected" : ""); ?>
                                        ><?= $area['sistema']; ?></option>
                                    <?php
                                }
                            ?>
                        </select>
                    </div> -->


                    <label for="client_status" class="col-md-2 col-form-label col-form-label-sm text-md-right"><?= trans('COL_STATUS'); ?></label>
                    <div class="form-group col-md-4 ">
                        <div class="input-group">
                            <select class="form-control bs-select" id="client_status" name="client_status">
                                <option value=""><?= trans('SEL_SELECT'); ?></option>
                                <?php
                                    foreach ($clientStatus as $status) {
                                        ?>
                                            <option value="<?= $status['id']; ?>"
                                            <?= ($status['id'] == $clients['status'] ? " selected" : ""); ?>
                                            ><?= $status['status_name']; ?></option>
                                        <?php
                                    }
                                ?>
                            </select>
                            <div class="input-group-append">
                                    <div class="input-group-text manage_popups" data-location="client_status" data-params="action=new" title="<?= trans('NEW'); ?>" data-placeholder="<?= trans('NEW'); ?>" data-toggle="popover" data-placement="top" data-trigger="hover">
                                        <i class="fas fa-plus"></i>
                                    </div>
                            </div>
                        </div>
                    </div>

                    <label class="col-md-2 col-form-label col-form-label-sm text-md-right" data-toggle="popover" data-placement="top" data-trigger="hover" data-content="<?= trans('HELPER_INACTIVE_CLIENT'); ?>"><?= firstLetterUp(trans('ACTIVE_O')); ?></label>
					<div class="form-group col-md-4 ">
						<div class="switch-field">
							<?php
                            $editable = (in_array($clients['id'], $systemClient) ? " disabled" : "");
							$yesChecked = ($clients['is_active'] == 1 ? "checked" : "");
							$noChecked = (!($clients['is_active'] == 1) ? "checked" : "");
							?>
							<input type="radio" id="client_active" name="client_active" value="yes" <?= $yesChecked; ?> <?= $editable; ?>/>
							<label for="client_active"><?= trans('YES'); ?></label>
							<input type="radio" id="client_active_no" name="client_active" value="no" <?= $noChecked; ?> <?= $editable; ?>/>
							<label for="client_active_no"><?= trans('NOT'); ?></label>
						</div>
					</div>

                </div>

                
                <?php

                $custom_fields = getCustomFields($conn, null, 'clients', null, 1);

                if (!empty($custom_fields)) {
                        /* Campos personalizados */
                        $labelColSize = 2;
                        $fieldColSize = 4;
                        $fieldRowSize = 10;
                        
                        ?>
                            <div class="form-group row my-4">
                        
                            <div class="w-100"></div>
                            <h6 class="w-100 mt-5 ml-5 border-top p-4"><i class="fas fa-pencil-ruler text-secondary"></i>&nbsp;<?= firstLetterUp(trans('CUSTOM_FIELDS')); ?></h6>
                            <?php

                        foreach ($custom_fields as $cfield) {
                            
                            $maskType = ($cfield['field_mask_regex'] ? 'regex' : 'mask');
                            $fieldMask = "data-inputmask-" . $maskType . "=\"" . $cfield['field_mask'] . "\"";
                            $inlineAttributes = keyPairsToHtmlAttrs($cfield['field_attributes']);
                            $field_value = getClientCustomFields($conn, $clients['id'], $cfield['id']);

                            /* Controle de acordo com a opção global conf_cfield_only_opened */
                            // if (!empty($field_value['field_id'])) {
                            ?>
                                <?= ($cfield['field_type'] == 'textarea' ? '<div class="w-100"></div>'  : ''); ?>
                                <label for="<?= $cfield['field_name']; ?>" class="col-sm-<?= $labelColSize; ?> col-md-<?= $labelColSize; ?> col-form-label col-form-label-sm text-md-right " title="<?= $cfield['field_title']; ?>" data-toggle="popover" data-placement="top" data-trigger="hover" data-content="<?= $cfield['field_description']; ?>"><?= $cfield['field_label']; ?></label>
                                <div class="form-group col-md-<?= ($cfield['field_type'] == 'textarea' ? $fieldRowSize  : $fieldColSize); ?>">
                                    <?php
                                    if ($cfield['field_type'] == 'select') {
                                    ?>
                                        <select class="form-control custom_field_select" name="<?= $cfield['field_name']; ?>" id="<?= $cfield['field_name']; ?>" <?= $inlineAttributes; ?>>
                                            <?php

                                            $options = [];
                                            $options = getCustomFieldOptionValues($conn, $cfield['id']);
                                            ?>
                                            <option value=""><?= trans('SEL_SELECT'); ?></option>
                                            <?php
                                            foreach ($options as $cfieldValues) {
                                            ?>
                                                <option value="<?= $cfieldValues['id']; ?>" <?= ($cfieldValues['id'] == $field_value['field_value_idx'] ? " selected" : ""); ?>><?= $cfieldValues['option_value']; ?></option>
                                            <?php
                                            }
                                            ?>
                                        </select>
                                    <?php
                                    } elseif ($cfield['field_type'] == 'select_multi') {
                                    ?>
                                        <select class="form-control custom_field_select_multi" name="<?= $cfield['field_name']; ?>[]" id="<?= $cfield['field_name']; ?>" multiple="multiple" <?= $inlineAttributes; ?>>
                                            <?php

                                            $options = [];
                                            $options = getCustomFieldOptionValues($conn, $cfield['id']);
                                            $defaultSelections = explode(',', $field_value['field_value_idx']);

                                            ?>
                                            <option value=""><?= trans('SEL_SELECT'); ?></option>
                                            <?php
                                            foreach ($options as $cfieldValues) {
                                            ?>
                                                <option value="<?= $cfieldValues['id']; ?>" <?= (in_array($cfieldValues['id'], $defaultSelections) ? ' selected' : ''); ?>><?= $cfieldValues['option_value']; ?></option>
                                            <?php
                                            }
                                            ?>
                                        </select>
                                    <?php
                                    } elseif ($cfield['field_type'] == 'number') {
                                    ?>
                                        <input class="form-control custom_field_number" type="number" name="<?= $cfield['field_name']; ?>" id="<?= $cfield['field_name']; ?>" value="<?= $field_value['field_value']; ?>" placeholder="<?= $cfield['field_placeholder']; ?>" <?= $inlineAttributes; ?>>
                                    <?php
                                    } elseif ($cfield['field_type'] == 'checkbox') {
                                        $checked_checkbox = ($field_value['field_value'] == "on" ? " checked" : "");
                                    ?>
                                        <div class="form-check form-check-inline">
                                            <input class="form-check-input custom_field_checkbox" type="checkbox" name="<?= $cfield['field_name']; ?>" id="<?= $cfield['field_name']; ?>" <?= $checked_checkbox; ?> placeholder="<?= $cfield['field_placeholder']; ?>" <?= $inlineAttributes; ?>>
                                            <legend class="col-form-label col-form-label-sm"><?= $cfield['field_placeholder']; ?></legend>
                                        </div>
                                    <?php
                                    } elseif ($cfield['field_type'] == 'textarea') {
                                    ?>
                                        <textarea class="form-control custom_field_textarea" name="<?= $cfield['field_name']; ?>" id="<?= $cfield['field_name']; ?>" placeholder="<?= $cfield['field_placeholder']; ?>" <?= $inlineAttributes; ?>><?= $field_value['field_value']; ?></textarea>
                                    <?php
                                    } elseif ($cfield['field_type'] == 'date') {
                                    ?>
                                        <input class="form-control custom_field_date" type="text" name="<?= $cfield['field_name']; ?>" id="<?= $cfield['field_name']; ?>" value="<?= dateScreen($field_value['field_value'], 1); ?>" placeholder="<?= $cfield['field_placeholder']; ?>" <?= $inlineAttributes; ?> autocomplete="off">
                                    <?php
                                    } elseif ($cfield['field_type'] == 'time') {
                                    ?>
                                        <input class="form-control custom_field_time" type="text" name="<?= $cfield['field_name']; ?>" id="<?= $cfield['field_name']; ?>" value="<?= $field_value['field_value']; ?>" placeholder="<?= $cfield['field_placeholder']; ?>" <?= $inlineAttributes; ?> autocomplete="off">
                                    <?php
                                    } elseif ($cfield['field_type'] == 'datetime') {
                                    ?>
                                        <input class="form-control custom_field_datetime" type="text" name="<?= $cfield['field_name']; ?>" id="<?= $cfield['field_name']; ?>" value="<?= dateScreen($field_value['field_value'], 0, 'd/m/Y H:i'); ?>" placeholder="<?= $cfield['field_placeholder']; ?>" <?= $inlineAttributes; ?> autocomplete="off">
                                    <?php
                                    } else {
                                    ?>
                                        <input class="form-control custom_field_text" type="text" name="<?= $cfield['field_name']; ?>" id="<?= $cfield['field_name']; ?>" value="<?= $field_value['field_value']; ?>" placeholder="<?= $cfield['field_placeholder']; ?>" <?= $fieldMask; ?> <?= $inlineAttributes; ?> autocomplete="off">
                                    <?php
                                    }
                                    ?>
                                </div>

                        <?php
                                /* Fim do controle de acordo com a configuração global */
                            // }
                        }
                        ?>
                        <div class="w-100"></div>

                    </div>
                        <?php
                        /* Fim dos campos personalizados */
                    }
                ?>
                
                
                
                <div class="form-group row my-4">

                    <input type="hidden" name="client_type_selected" value="<?= $clients['type']; ?>" id="client_type_selected" />
                    <input type="hidden" name="client_status_selected" value="<?= $clients['status']; ?>" id="client_status_selected" />
                    <input type="hidden" name="base_unit_selected" value="<?= $clients['base_unit']; ?>" id="base_unit_selected" />
                    <input type="hidden" name="cod" id="cod" value="<?= $cod; ?>">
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
    <script src="../../includes/components/bootstrap-select/dist/js/bootstrap-select.min.js"></script>
    <script type="text/javascript" charset="utf8" src="../../includes/components/datatables/datatables.js"></script>
    <script src="../../includes/components/Inputmask-5.x/dist/jquery.inputmask.min.js"></script>
	<script src="../../includes/components/Inputmask-5.x/dist/bindings/inputmask.binding.js"></script>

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
                });
            });

            $('.popover-dismiss').popover({
                trigger: 'focus'
            });

            loadPossibleUnits();

            
            // if ($('#base_unit').length > 0) {
            //     loadUnitAddress();
            // }
            $('#base_unit').on('change', function() {
                loadUnitAddress();
            });


            maskDynamically('doc_type');
            $('#doc_type').on('change', function() {
                maskDynamically('doc_type');
            });

            $.fn.selectpicker.Constructor.BootstrapVersion = '4';
            $('.bs-select').selectpicker({
				/* placeholder */
				title: "<?= trans('SEL_SELECT', '', 1); ?>",
				liveSearch: true,
                showSubtext: true,
				liveSearchNormalize: true,
				liveSearchPlaceholder: "<?= trans('BT_SEARCH', '', 1); ?>",
				noneResultsText: "<?= trans('NO_RECORDS_FOUND', '', 1); ?> {0}",
				style: "",
				styleBase: "form-control ",
			});


            $('#table_clients').DataTable({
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

            $('#modal').on('hidden.bs.modal', function (e) {
                $("#iframe-content").attr('src','');
            })

            $('.manage_popups').css('cursor', 'pointer').on('click', function() {
				var params = $(this).attr('data-params');
				var location = $(this).attr('data-location');
				loadInIframe(location, params);
			});

            $('input, select, textarea').on('change', function() {
                $(this).removeClass('is-invalid');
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
                    url: './clients_process.php',
                    method: 'POST',
                    data: $('#form').serialize(),
                    dataType: 'json',
                }).done(function(response) {

                    // console.log(response);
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
                var url = '<?= htmlspecialchars($_SERVER['PHP_SELF'], ENT_QUOTES, 'UTF-8') ?>?action=new';
                $(location).prop('href', url);
            });

            $('#bt-cancel').on('click', function() {
                var url = '<?= htmlspecialchars($_SERVER['PHP_SELF'], ENT_QUOTES, 'UTF-8') ?>';
                $(location).prop('href', url);
            });


        }); /* Final do Listener */



        function loadClientsTypes(selected_id = '') {
            $.ajax({
                url: './get_clients_types.php',
                method: 'POST',
                data: {
                    cat_type: 1
                },
                dataType: 'json',
            }).done(function(response) {
                $('#client_type').empty().append('<option value=""><?= trans('SEL_TYPE'); ?></option>');
                for (var i in response) {

                    var option = '<option value="' + response[i].id + '">' + response[i].type_name + '</option>';
                    $('#client_type').append(option);
                    $('#client_type').selectpicker('refresh');


                    if (selected_id !== '') {
                        $('#client_type').val(selected_id).change();
                    } else
                    if ($('#client_type_selected').val() != '') {
                        $('#client_type').val($('#client_type_selected').val()).change();
                    }
                }
            });
        }

        function loadPossibleUnits(selected_id = '') {
            
            if ($('#base_unit').length > 0) {
                $.ajax({
                    url: './get_possible_units_to_client.php',
                    method: 'POST',
                    data: {
                        unit: selected_id,
                        client: $('#cod').val() ?? ''
                    },
                    dataType: 'json',
                }).done(function(response) {
                    $('#base_unit').empty().append('<option value=""><?= trans('SEL_TYPE'); ?></option>');
                    for (var i in response) {

                        let addr = {};
                        addr['city'] = response[i].addr_city;
                        addr['uf'] = response[i].addr_uf;
                        let subtext = Object.values(addr).filter(value => value !== undefined && value !== null && value !== '').join(', ');

                        var option = '<option data-subtext="' + subtext + '" value="' + response[i].inst_cod + '">' + response[i].inst_nome + '</option>';
                        $('#base_unit').append(option);
                        $('#base_unit').selectpicker('refresh');


                        if (selected_id !== '') {
                            $('#base_unit').val(selected_id).change();
                        } else
                        if ($('#base_unit_selected').val() != '') {
                            $('#base_unit').val($('#base_unit_selected').val()).change();
                        }
                    }
                });
            }
        }

        function loadClientsStatus(selected_id = '') {
            $.ajax({
                url: './get_clients_status.php',
                method: 'POST',
                data: {
                    cat_type: 1
                },
                dataType: 'json',
            }).done(function(response) {
                $('#client_status').empty().append('<option value=""><?= trans('SEL_TYPE'); ?></option>');
                for (var i in response) {

                    var option = '<option value="' + response[i].id + '">' + response[i].status_name + '</option>';
                    $('#client_status').append(option);
                    $('#client_status').selectpicker('refresh');


                    if (selected_id !== '') {
                        $('#client_status').val(selected_id).change();
                    } else
                    if ($('#client_status_selected').val() != '') {
                        $('#client_status').val($('#client_status_selected').val()).change();
                    }
                }
            });
        }



        function maskDynamically(el) {
            var doc_type = $('#'+el).val();
            if (doc_type == 'cpf') {
                $('#document_number').inputmask({
                    mask: ['999.999.999-99'],
                    keepStatic: true
                });
            } else if (doc_type == 'cnpj') {
                $('#document_number').inputmask({
                    mask: ['**.***.***/****-99'],
                    keepStatic: true
                });
            } else {
                $('#document_number').inputmask({
                    mask: null,
                    keepStatic: true
                });
            }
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
                url: './clients_process.php',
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


        function getFlashMessage() {
            $.ajax({
                url: './get_flash_message.php',
                method: 'POST',
            }).done(function(response) {
                if (response.length > 0) {
                    $('#div_flash').html(response);
                }
            })
        }

        function loadUnitAddress() {
            $.ajax({
                url: './get_unit_address.php',
                method: 'POST',
                data: {
                    unit: $('#base_unit').val()
                }
            }).done(function(response) {
                $('#client_address').val(response);
                if (response == '') {
                    $('#client_address').val($('#empty_address').val());
                }
            })
        }

        // function loadInIframe(pageBase, params) {
        //     let url = pageBase + '.php?' + params;
        //     $("#iframe-content").attr('src',url)
        //     $('#modal').modal();
        // }

        function loadInIframe(pageBase, paramsString) {
            if (!/^[a-zA-Z0-9_-]+$/.test(pageBase)) {
                console.error("Página base inválida.");
                return;
            }

            // O URLSearchParams analisa e normaliza a string de forma segura
            let safeParams = new URLSearchParams(paramsString);
            let url = pageBase + '.php?' + safeParams.toString();

            $("#iframe-content").attr('src', url);
            // $('#modalIframe').modal();
            $('#modal').modal();
        }

        function closeIframe() {
            $('#modal').modal('hide');
            $("#iframe-content").attr('src','');
            getFlashMessage();
        }


    </script>
</body>

</html>
