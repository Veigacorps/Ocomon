<?php require_once  __DIR__ . "/" . "../../includes/safe_session.php";
/*  Copyright 2026 Flávio Ribeiro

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

if (!isset($_SESSION['s_logado']) || $_SESSION['s_logado'] == 0) {
    $_SESSION['session_expired'] = 1;
    echo "<script>top.window.location = '../../index.php'</script>";
    exit;
}

require_once __DIR__ . "/" . "../../includes/classes/ConnectPDO.php";
use includes\classes\ConnectPDO;
$conn = ConnectPDO::getInstance();

use includes\classes\AuthNew;
$auth = new AuthNew($_SESSION['s_logado'], $_SESSION['s_nivel'], 3, null, 'OR', 2);

$asset_id = (isset($_GET['asset_id']) ? (int)$_GET['asset_id'] : "");
if (empty($asset_id)) {
    echo message('warning', 'Ooops!', trans('MSG_ERR_NOT_EXECUTE'), '', '', 1);
    return;
}

$isAdmin = $_SESSION['s_nivel'] == 1;
$trashAction = '&nbsp;<span class="pointer text-danger" title="' . trans('DELETE_RECORD') . '" id="trashAction" data-cod="'. $asset_id .'"><i class="fas fa-trash"></i></span>';
$trashAction = ($isAdmin ? $trashAction : '');

?>
<!DOCTYPE html>
<html lang="pt-BR">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" type="text/css" href="../../includes/css/estilos.css" />
    <link rel="stylesheet" type="text/css" href="../../includes/components/bootstrap/custom.css" /> <!-- custom bootstrap v4.5 -->
	<link rel="stylesheet" type="text/css" href="../../includes/css/switch_radio.css" />
    <link rel="stylesheet" type="text/css" href="../../includes/components/fontawesome/css/all.min.css" />
    <link rel="stylesheet" type="text/css" href="../../includes/components/bootstrap-select/dist/css/bootstrap-select.min.css" />
    <link rel="stylesheet" type="text/css" href="../../includes/css/my_bootstrap_select.css" />
	<link rel="stylesheet" type="text/css" href="../../includes/css/estilos_custom.css" />

    <title><?= APP_NAME; ?>&nbsp;<?= VERSAO; ?></title>
    <style>
        .navbar-nav>.nav-link:hover {
            background-color: #3a4d56 !important;
        }

        .nav-pills>li>a.active {
            /* background-color: #6c757d !important; */
            background-color: #48606b !important;
        }

        .navbar-nav i {
            margin-right: 3px;
            font-size: 12px;
            width: 20px;
            height: 20px;
            line-height: 20px;
            text-align: center;
            -ms-flex-negative: 0;
            flex-shrink: 0;
            /* background-color: #3a4d56; */
            border-radius: 4px;
        }

        .oc-cursor {
            cursor: pointer;
        }

        .load-iframe {
            border: 3px solid #DDD;
            padding: 16px;
            background-color: white;
        }
    </style>

</head>

<body class="bg-light">

    <?php

    $queryParams = [];
    $allowedUnitsValues = [];

    /** @var array $QRY */
    $query = $QRY["full_detail_ini"];
    $query .= " AND ( c.comp_cod = ? )";
    $queryParams[] = $asset_id;
    /* Controle sobre as unidades que podem ser visualizadas pela área primária do operador */
    if (!empty($_SESSION['s_allowed_units'])) {

        $allowedUnitsValues = explode(",", $_SESSION['s_allowed_units']);
        $placeholdersAllowedUnits = implode(",", array_fill(0, count($allowedUnitsValues), "?"));

        $query .= " AND inst.inst_cod IN ({$placeholdersAllowedUnits}) ";
    }

    $queryParams = [...$queryParams, ...$allowedUnitsValues];


    try {
        $resultado = $conn->prepare($query);
        $resultado->execute($queryParams);
        $row = $resultado->fetch();
    }
    catch (\Exception $e) {
        logDatabaseError($e, __METHOD__);
        $exception .= "<hr>" . $e->getMessage();
        echo message('danger', 'Ooops!', trans('SOME_ERROR_DONT_PROCEED'), '', '', 1);
        return;
    }

    if (!$row) {
        echo message ('warning','Ooops!', trans('NO_RECORDS_FOUND'), '', '', 1);
        return;
    }

    $asset_tag = $row['etiqueta'];
    $asset_unit = $row['cod_inst'];
    $client_info = getClientByUnitId($conn, $asset_unit);
    $client_name = (!empty($client_info) ? $client_info['nickname'] : "");
    $client_id = (!empty($client_info) ? $client_info['id'] : "");


    /* Informações sobre alocação do ativo para algum usuário */
    $user_name = "";
    $userInfo = getUserFromAssetId ($conn, $row['comp_cod']);
    $isAlocated = (!empty($userInfo) ? true : false);


    $department_info = getDepartments($conn, null, $row['tipo_local']);
    $department_unit = (!empty($department_info['unidade']) ? "&nbsp;(" . $department_info['unidade'] . ")" : "");
    $inconsistent_department = (!$isAlocated && $asset_unit != $department_info['loc_unit'] && !empty($department_info['loc_unit']));

    
    $model_id = $row['modelo_cod'];
    $modelDetails = getModelSpecs($conn,  $model_id);
    $subtext = '';
    foreach ($modelDetails as $detail) {
        $subtext .= '<span class="badge badge-info p-2 ml-2 mb-2">' . $detail['mt_name'] . ': ' . $detail['spec_value'] . '' . $detail['unit_abbrev'] . '</span>';
    }
    
    
    $specs = getAssetSpecs($conn, $asset_id, null, false);
    $specsDigital = getAssetSpecs($conn, $asset_id, null, true);

    $hasSpecsFields = (count($specs) || count($specsDigital) ? true : false);
    $hasCustomFields = hasCustomFields($conn, $asset_id, 'assets_x_cfields');
    $parentInfo = getAssetParentId($conn, $asset_id);
    $hasParent = (!empty($parentInfo) ? true : false);

    $alertText = "<hr />" .trans('ASSET_UNIT') . ":&nbsp;" . $row['instituicao'] . "<br />";
    $alertText .= trans('DEPARTMENT_UNIT') . ":&nbsp;" . $department_info['unidade'];

    $inconsistent_alert = ($inconsistent_department ? message('danger', 'Ooops!', trans('INCONSISTENT_UNIT_X_DEPARTMENT') . $alertText, '', '', true) : "");


    /* Para manter a compatibilidade com versões antigas */
    $qryPieces = $QRY["componentexequip_ini"];
    $table = "equipxpieces";
    $sqlTest = "SELECT * FROM {$table}";
    try {
        $res = $conn->prepare($sqlTest);
        $res->execute();
    }
    catch (\Exception $e) {
        logDatabaseError($e, __METHOD__);
        $table = "equipXpieces";
        $qryPieces = $QRY["componenteXequip_ini"];
    }


    /* Componentes avulsos */
    // $qryPieces .= " and eqp.eqp_equip_inv in ('" . $asset_tag . "') and eqp.eqp_equip_inst=" . $asset_unit . "";
    $qryPieces .= " and eqp.eqp_equip_inv in ( :asset_tag ) and eqp.eqp_equip_inst = :asset_unit ";
    $qryPieces .= $QRY["componenteXequip_fim"];
    $resultPieces = $conn->prepare($qryPieces);
    $resultPieces->execute(array(':asset_tag' => $asset_tag, ':asset_unit' => $asset_unit));
    $pieces = $resultPieces->rowCount();


    /* Arquivos associados ao modelo*/
    // $sqlFilesModel = "SELECT  i.* FROM imagens i  WHERE i.img_model ='" . $row['modelo_cod'] . "'  order by i.img_inv ";
    $sqlFilesModel = "SELECT  i.* FROM imagens i  WHERE i.img_model = :modelo_cod order by i.img_inv ";
    $resFilesModel = $conn->prepare($sqlFilesModel);
    $resFilesModel->execute(array(':modelo_cod' => $row['modelo_cod']));
    $hasFilesFromModel = $resFilesModel->rowCount();


    /* Arquivos associados diretamente ao equipamento */
    // $sqlFilesEquipment = "SELECT  i.* FROM imagens i  WHERE i.img_inst ='".$row['cod_inst']."' AND i.img_inv ='".$row['etiqueta']."'  ORDER BY i.img_inv ";
    $sqlFilesEquipment = "SELECT  i.* FROM imagens i  WHERE i.img_inst = :cod_inst AND i.img_inv = :etiqueta ORDER BY i.img_inv ";
    $resFilesEquipment = $conn->prepare($sqlFilesEquipment);
    $resFilesEquipment->execute(array(':cod_inst' => $row['cod_inst'], ':etiqueta' => $row['etiqueta']));
    $hasFilesFromEquipment = $resFilesEquipment->rowCount();


    /* Arquivos nos chamados relacionados */
    $sqlFiles = "SELECT o.*, i.* FROM ocorrencias o , imagens i
				WHERE (i.img_oco = o.numero) AND (o.equipamento = :asset_tag AND o.instituicao = :asset_unit) ORDER BY o.numero ";
    $resultFiles = $conn->prepare($sqlFiles);
    $resultFiles->execute(array(':asset_tag' => $asset_tag, ':asset_unit' => $asset_unit));
    $hasFilesFromTickets = $resultFiles->rowCount();

    /* Definições do grid */
    $colLabel = "col-sm-3 text-md-right font-weight-bold p-2";
    $colsDefault = "small text-break border-bottom rounded p-2 bg-white"; /* border-secondary */
    $colContent = $colsDefault . " col-sm-3 col-md-3";
    $colContentLine = $colsDefault . " col-sm-9";
    
    $txt_is_product = ($row['is_product'] ? '<span class="badge badge-warning p-2">' . trans('ALLOCABLE_RESOURCE') . '</span>' . "&nbsp;&nbsp;" : "");
    
    ?>

    <div class="container">
        <div id="idLoad" class="loading" style="display:none"></div>
    </div>

    <div id="divResult"></div>

    <!-- MENU DE OPÇÕES -->
    <nav class="navbar navbar-expand-md navbar-light  p-0 rounded" style="background-color: #48606b;">
        <!-- bg-secondary -->
        <!-- style="background-color: #dbdbdb; -->
        <div class="ml-2 font-weight-bold text-white"><?= $txt_is_product . $row['instituicao']; ?>:&nbsp;<i class="fas fa-tag"></i>&nbsp;<?= $row['etiqueta']; ?></div> <!-- navbar-brand --> 
        <button class="navbar-toggler" type="button" data-toggle="collapse" data-target="#idMenuOcorrencia" aria-controls="idMenuOcorrencia" aria-expanded="false" aria-label="Toggle navigation">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse justify-content-end" id="idMenuOcorrencia">
            <div class="navbar-nav ml-2 mr-2">

                <?php
                    if ($_SESSION['s_invmon']) {
                        ?>

                        <?= csrf_input('csrf_asset_delete'); ?>

                        <a class="nav-link small text-white" href="../../invmon/geral/asset_edit.php?asset_id=<?= $asset_id ?>"><i class="fas fa-edit"></i><?= trans('BT_EDIT'); ?></a>


                        <?php
                            if (!$row['is_product']) {
                                ?>
                                    <a class="nav-link small text-white" onclick="getTickets('<?= $asset_unit;?>','<?= $asset_tag;?>')"><i class="fas fa-bars"></i><?= trans('TICKETS'); ?></a>

                                    <a class="nav-link small text-white" onclick="popup_alerta('../../invmon/geral/equipment_softwares.php?popup=true&asset_tag=<?= $asset_tag;?>&asset_unit=<?= $asset_unit;?>')"><i class="fas fa-photo-video"></i><?= trans('MNL_SW'); ?></a>

                                    <a class="nav-link small text-white" onclick="popup_alerta('../../invmon/geral/asset_specs_changes.php?asset_id=<?= $asset_id;?>')"><i class="fas fa-exchange-alt"></i><?= trans('HARDWARE_CHANGES'); ?></a>


                                    <a class="nav-link small text-white" onclick="popup_alerta('../../invmon/geral/show_asset_location_history.php?popup=true&asset_id=<?= $asset_id;?>')"><i class="fas fa-door-closed"></i><?= trans('DEPARTMENTS'); ?></a>

                                    <a class="nav-link small text-white" onclick="popup_alerta('../../invmon/geral/get_equipment_warranty_info.php?popup=true&asset_tag=<?= $asset_tag;?>&asset_unit=<?= $asset_unit;?>')"><i class="fas fa-business-time"></i><?= trans('LINK_GUARANT'); ?></a>

                                    <a class="nav-link small text-white" onclick="popup_alerta('../../invmon/geral/documents.php?popup=true&model_id=<?= $row['comp_marca'];?>')"><i class="fas fa-book"></i><?= trans('LINK_DOCUMENTS'); ?></a>

                                    <a class="nav-link small text-white" onclick="popup_wide('../../invmon/geral/traffic_terms.php?popup=true&asset_id=<?= $row['comp_cod'];?>')"><i class="fas fa-dolly-flatbed"></i><?= trans('TRANSIT_DOCUMENT_ABREV'); ?></a>
                                <?php
                            }
                            
                            if ($isAdmin) {
                                ?>
                                    <a class="nav-link small text-white" href="#"><?= $trashAction; ?></a>
                                <?php
                            }
                        ?>
                        <?php
                    }
                ?>
                

            </div>
        </div>
    </nav>
    <!-- FINAL DO MENU DE OPÇÕES-->
    <?php
        if ($row['is_product']) {
            echo "<br />";
            echo message('info', '', trans('HELPER_ALLOCABLE_RESOURCE'), '', '', 1);
        }
    ?>


    <div class="modal" tabindex="-1" style="z-index:9001!important" id="modalEquipment">
        <div class="modal-dialog modal-xl">
            <div class="modal-content">
                <!-- <div id="divModalEquipment" class="p-3"></div> -->
                <div id="divModalEquipment" style="position:relative">
                    <iframe id="ticketsInfo" class="load-iframe"  frameborder="1" style="position:absolute;top:0px;width:100%;height:100vh;"></iframe>
                </div>
            </div>
            
        </div>
    </div>
    <div class="modal" tabindex="-1" id="modalDefault">
        <div class="modal-dialog modal-xl">
            <div class="modal-content">
                <div id="divModalDetails" class="p-3"></div>
            </div>
        </div>
    </div>


    <?php
    /* Se o ativo não estiver vinculado a uma unidade que esteja vinculada a um cliente então não é possível
    vincular a um usuário */
    if (!empty($client_id)) {
    ?>
    <?= csrf_input('csrf_asset_to_user'); ?>
    <input type="hidden" name="asset_id" id="asset_id" value="<?= $asset_id; ?>">
    <input type="hidden" name="asset_tag" id="asset_tag" value="<?= $asset_tag; ?>">
    <div class="modal fade" id="modalChooseUser" data-backdrop="static" data-keyboard="false" tabindex="-1" style="z-index:2001!important" role="dialog" aria-labelledby="myModalChoose" aria-hidden="true">
        <div class="modal-dialog modal-lg" role="document">
            <div class="modal-content">
                <div id="divResultChooseUser"></div>
                <div class="modal-header text-center bg-light">

                    <h4 class="modal-title w-100 font-weight-bold text-secondary"><i class="fas fa-link"></i>&nbsp;<?= trans('ASSETS_TO_USER_ASSOCIATION'); ?></h4>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
            
                <div class="row mx-2 mt-4">

                    <div class="form-group col-sm-12 col-md-12">
                        <select class="form-control bs-select" name="user_to_link" id="user_to_link">
                            <?php

                            $allowOnlyOpsGetAssetsBtwClients = false;
                            $allowUserGetAssetsBtwClients = false;
                            $allowUserGetAssetsBtwClients = getConfigValue($conn, 'ALLOW_USER_GET_ASSETS_BTW_CLIENTS') ?? 0;

                            if ($allowUserGetAssetsBtwClients) {
                                $allowOnlyOpsGetAssetsBtwClients = getConfigValue($conn, 'ALLOW_ONLY_OPS_GET_ASSETS_BTW_CLIENTS') ?? 0;
                            }


                            if ($allowOnlyOpsGetAssetsBtwClients) {
                                $users_ops = getUsers($conn, null, [1,2], null, null, null, -1, -1);
                                $users_clients = getUsers($conn, null, [3], null, null, null, -1, $client_id);

                                $users = array_merge($users_ops, $users_clients);
                            } else if ($allowUserGetAssetsBtwClients) {
                                $users = getUsers($conn, null, [1,2,3], null, null, null, -1, -1);

                            } else {
                                $users = getUsers($conn, null, [1,2,3], null, null, null, -1, $client_id);
                            }

                            foreach ($users as $user) {

                                $subtext = $user['login'];
                                ?>
                                <option data-subtext="<?= $subtext; ?>" value="<?= $user['user_id']; ?>"
                                <?= ($_SESSION['s_uid'] == $user['user_id'] ? " selected" : ""); ?>
                                ><?= $user['nome']; ?></option>
                                <?php
                            }
                            ?>
                        </select>
                        <small class="form-text text-muted"><?= trans('HELPER_CHOOSE_USER'); ?></small>
                    </div>

                    <div class="form-group col-sm-12 col-md-12" id="user_info">
                        <!-- <div class="row mx-2" id="user_info"></div> -->
                    </div>
                </div>

                <div class="modal-footer d-flex justify-content-end bg-light mt-0">
                    <button class="btn btn-primary nowrap" id="assign" name="assign"><?= trans('ALOCATE_TO_USER'); ?></button>
                    <button id="cancelAssign" class="btn btn-secondary" data-dismiss="modal" aria-label="Close"><?= trans('BT_CANCEL'); ?></button>
                </div>
            </div>
        </div>
    </div>
    <?php
        }
    ?>

    <!-- Modal de exclusão de registro -->
    <div class="modal fade" id="deleteModal" tabindex="-1" role="dialog" aria-labelledby="deleteModalLabel" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header bg-danger">
                    <h5 class="modal-title text-white" id="deleteModalLabel"><i class="fas fa-exclamation-triangle text-white"></i>&nbsp;<?= trans('REMOVE'); ?></h5>
                    <button type="button" class="close text-white" data-dismiss="modal" aria-label="Close">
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


    <!-- Modal para a vinculação de ativos filhos -->
    <div class="modal fade" id="modalLinkAsset" tabindex="-1" style="z-index:2001!important" role="dialog" aria-labelledby="myModalLinkAsset" aria-hidden="true">
        <div class="modal-dialog modal-lg" role="document">
            <div class="modal-content">
                <div id="divResultLinkAsset"></div>
                <div class="modal-header text-center bg-light">

                    <h4 class="modal-title w-100 font-weight-bold text-secondary"><i class="fas fa-link"></i>&nbsp;<?= trans('LINK_CHILD_ASSET_TO_THIS_ASSET'); ?></h4>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>

                <div class="row mx-2 mt-5">
                    <div id="child_info" class="form-group col-md-4 text-right"></div>
                    <div id="child_input" class="form-group col-md-8"></div>
                </div>

                <div id="buttons" class="modal-footer d-flex justify-content-end bg-light">
                    
                </div>
            </div>
        </div>
    </div>


    <!-- Modal para a desvinculação de ativos filhos -->
    <div class="modal fade" id="modalUnlinkAsset" tabindex="-1" style="z-index:2001!important" role="dialog" aria-labelledby="myModalUnlinkAsset" aria-hidden="true">
        <div class="modal-dialog modal-lg" role="document">
            <div class="modal-content">
                <div id="divResultUnlinkAsset"></div>
                <div class="modal-header text-center bg-light">

                    <h4 class="modal-title w-100 font-weight-bold text-secondary"><i class="fas fa-unlink"></i>&nbsp;<?= trans('UNLINK_CHILD_ASSET_FROM_THIS_ASSET'); ?></h4>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                
                <div class="row mx-2 mt-5">
                    <div id="info_child_to_unlink" class="form-group col-md-4 text-right"></div>
                    <div class="form-group col-md-8">
                        <?php
                            $departments = getDepartments($conn, null, null, $row['cod_inst']);
                        ?>
                        <select class="form-control bs-select" id="child_new_department" name="child_new_department">
                            <?php
                                foreach ($departments as $child_department) {
                                    ?>
                                        <option value="<?= $child_department['loc_id']; ?>"
                                        <?= ($child_department['loc_id'] == $row['tipo_local'] ? " selected" : ""); ?>
                                        ><?= $child_department['local']; ?></option>
                                    <?php
                                }
                            ?>
                        </select>
                        <small class="form-text text-muted"><?= trans('HELPER_SELECT_CHILD_NEW_DEPARTMENT'); ?></small>
                    </div>
                </div>
                <div class="row mx-2 mt-5">
                <label class="col-md-4 col-form-label text-md-right" data-toggle="popover" data-placement="top" data-trigger="hover" data-content="<?= trans('REMOVE_SPEC_ALSO'); ?>"><?= firstLetterUp(trans('REMOVE_SPEC_ALSO')); ?></label>
                    <div class="form-group col-md-8 ">
                        <div class="switch-field">
                            <?php
                            $yesChecked = "";
                            $noChecked = "checked";
                            ?>
                            <input type="radio" id="remove_specification" name="remove_specification" value="yes" <?= $yesChecked; ?> />
                            <label for="remove_specification"><?= trans('YES'); ?></label>
                            <input type="radio" id="remove_specification_no" name="remove_specification" value="no" <?= $noChecked; ?> />
                            <label for="remove_specification_no"><?= trans('NOT'); ?></label>
                        </div>
                    </div>
                </div>

                <div id="buttons_unlink" class="modal-footer d-flex justify-content-end bg-light">
                    <button id="confirm_unlink" class="btn btn-primary"><?= trans('BT_OK'); ?></button>
                    <button id="cancel_unlink" class="btn btn-secondary" data-dismiss="modal" aria-label="Close"><?= trans('BT_CANCEL'); ?></button>
                </div>
            </div>
        </div>
    </div>


    <?php
        if ($isAlocated) {
        ?>
        <!-- Modal para a desvinculação de usuário - caso o ativo esteja alocado -->
        <div class="modal fade" id="modalUnlinkUser" tabindex="-1" style="z-index:2001!important" role="dialog" aria-labelledby="myModalUnlinkUser" aria-hidden="true">
            <div class="modal-dialog modal-lg" role="document">
                <div class="modal-content">
                    <div id="divResultUnlinkUser"></div>
                    <div class="modal-header text-center bg-light">

                        <h4 class="modal-title w-100 font-weight-bold text-secondary"><i class="fas fa-unlink"></i>&nbsp;<?= trans('UNLINK_USER_FROM_THIS_ASSET'); ?></h4>
                        <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                            <span aria-hidden="true">&times;</span>
                        </button>
                    </div>
                    
                    <div class="row mx-4 mt-0">
                        <?= message('danger', '', trans('HELPER_UNLINK_USER_FROM_THIS_ASSET'), '', '', true); ?>
                    </div>
                    <div class="row mx-2 mt-2">

                        <div class="form-group col-md-4 text-right"><?= trans('CURRENT_USER'); ?></div>
                        <div id="info_user_to_unlink" class="form-group col-md-8"></div>
                        <div class="form-group col-md-4 text-right"><?= trans('HELPER_UPDATE_ASSET_DEPARTMENT'); ?></div>
                        <div class="form-group col-md-8">
                            <?php
                                // $departments = getDepartments($conn, null, null, $row['cod_inst']);
                                $departments = getDepartments($conn, null, null);
                            ?>
                            <select class="form-control bs-select" id="asset_new_department" name="asset_new_department">
                                <?php
                                    foreach ($departments as $asset_department) {
                                        ?>
                                            <option data-subtext="<?= $asset_department['unidade']; ?>" value="<?= $asset_department['loc_id']; ?>"
                                            <?= ($asset_department['loc_id'] == $row['tipo_local'] ? " selected" : ""); ?>
                                            ><?= $asset_department['local']; ?></option>
                                        <?php
                                    }
                                ?>
                            </select>
                            <small class="form-text text-muted"><?= trans('HELPER_UPDATE_ASSET_DEPARTMENT'); ?></small>
                        </div>
                    </div>
                   
                    <div id="buttons_unlink_user" class="modal-footer d-flex justify-content-end bg-light">
                        <button id="confirm_unlink_user" class="btn btn-primary"><?= trans('BT_OK'); ?></button>
                        <button id="cancel_unlink_user" class="btn btn-secondary" data-dismiss="modal" aria-label="Close"><?= trans('BT_CANCEL'); ?></button>
                    </div>
                </div>
            </div>
        </div>
        <?php
        }        
    ?>


    <div class="container-fluid bg-light">

        <?php

        /* MENSAGEM DE RETORNO PARA ABERTURA, EDIÇÃO E ENCERRAMENTO DO CHAMADO */
        if (isset($_SESSION['flash']) && !empty($_SESSION['flash'])) {
            echo $_SESSION['flash'];
            $_SESSION['flash'] = '';
        }

        ?>
        <div class="mt-4"><?= $inconsistent_alert; ?></div>

        <div class="accordion"  id="accordionBasicInfo">

            <div class="card">
                <div class="card-header" id="cardBasicInfo">
                    <h2 class="mb-0">
                        <button class="btn btn-block text-left" type="button" data-toggle="collapse" data-target="#basicInfo" aria-expanded="true" aria-controls="basicInfo" onclick="this.blur();">
                            <h6 class="font-weight-bold"><i class="fas fa-info-circle text-secondary"></i>&nbsp;<?= firstLetterUp(trans('BASIC_INFORMATIONS')); ?></h6>
                        </button>
                    </h2>
                </div>
                
                <div id="basicInfo" class="collapse show" aria-labelledby="cardBasicInfo" data-parent="#accordionBasicInfo">
                    <div class="card-body">
                        <?php
                            if ($isAlocated) {
                                $userInfos = getUserInfo($conn, $userInfo['user_id']);
                                $user_name = $userInfos['nome'];
                                $badge_remove_user_link = '&nbsp;<span class="unlink-user text-danger" data-tag="'.$asset_id.'"  title="'.trans('REMOVE_LINK').'"><i class="fas fa-unlink"></i></span>';
                            } else {
                                
                                $badge_remove_user_link = "";
                                $btDisabled = (empty($client_id) ? " disabled" : "");
                                $hint = (empty($client_id) ? 'data-toggle="popover" data-placement="top" data-trigger="hover" data-content="'.trans("MSG_ASSET_NEED_TO_IN_CLIENT").'"' : "");
                                
                                $btAlocateToUser = '<button id="btn_alocate_to_user" ' . $btDisabled . ' class="btn btn-sm btn-primary" ' . $hint . ' ><i class="fas fa-user-plus"></i>&nbsp;'.trans('ALOCATE_TO_USER').'</button>';
                                $user_name = $btAlocateToUser;
                            }
                        ?>
                    
                        <div class="row my-2">
                            <div class="<?= $colLabel; ?>"><?= trans('CLIENT'); ?></div>
                            <div class="<?= $colContent; ?>"><?= $client_name; ?></div>
                            <?php
                                if (!$row['is_product'] && !$hasParent) {
                                    ?>
                                        <div class="<?= $colLabel; ?>"><?= trans('ALLOCATED_TO'); ?></div>
                                        <div class="<?= $colContent; ?>"><?= $user_name . $badge_remove_user_link ?></div>
                                    <?php
                                }
                            ?>
                            
                        </div>
                        <div class="w-100"></div>
                        <div class="row my-2">
                            <?php
                                $categorieInfo = getAssetCategoryInfo($conn, $row['comp_cod']);

                                $bgcolor = (!empty($categorieInfo['cat_bgcolor']) ? $categorieInfo['cat_bgcolor'] : 'red');
                                $textcolor = (!empty($categorieInfo['cat_textcolor']) ? $categorieInfo['cat_textcolor'] : 'white');
                                $categorieName = (!empty($categorieInfo['cat_name']) ? $categorieInfo['cat_name'] : trans('HAS_NOT_CATEGORY'));

                                $categorieBadge = '&nbsp;<span class="badge p-2" style="background-color:'.$bgcolor.'; color:'.$textcolor.'">' . $categorieName . '</span>';

                            ?>
                            <div class="<?= $colLabel; ?>"><?= trans('ASSET_TYPE'); ?></div>
                            <div class="<?= $colContent; ?>"><?= $row['equipamento'] . $categorieBadge ?></div>
                            <div class="<?= $colLabel; ?>"><?= trans('COL_MANUFACTURER'); ?></div>
                            <div class="<?= $colContent; ?>"><?= $row['fab_nome']; ?></div>
                        </div>

                        <div class="row my-2">
                            <div class="<?= $colLabel; ?>"><?= trans('COL_MODEL'); ?></div>
                            <div class="<?= $colContent; ?>"><?= $row['modelo'] ?></div>
                            <div class="<?= $colLabel; ?>"><?= trans('SERIAL_NUMBER'); ?></div>
                            <div class="<?= $colContent; ?>"><?= $row['serial']; ?></div>
                        </div>

                        <div class="row my-2">
                            <div class="<?= $colLabel; ?>"><?= trans('DEPARTMENT'); ?></div>
                            <div class="<?= $colContent; ?>"><?= $row['local'] . $department_unit; ?></div>
                            <div class="<?= $colLabel; ?>"><?= trans('STATE'); ?></div>
                            <div class="<?= $colContent; ?>"><?= $row['situac_nome']; ?></div>
                        </div>

                        <div class="row my-2">
                        <?php
                            if ($row['nome'] != '') {
                                ?>
                                <div class="<?= $colLabel; ?>"><?= trans('NET_NAME'); ?></div>
                                <div class="<?= $colContent; ?>"><?= $row['nome']; ?></div>
                                <?php
                            }

                            /* Disponibilidade */
                            $availability = trans('AVAILABILITY_ATTACHED');
                            $availability = ($row['is_product'] ? trans('NOT_APPLICABLE') : $availability);
                            if (!$hasParent && !$row['is_product']) {
                                $availabilityArray = getUserFromAssetId($conn, $row['comp_cod']);
                                $availability = (!empty($availabilityArray) ? trans('IN_USE') : trans('AVAILABLE'));
                            }
                            
                            ?>
                            <div class="<?= $colLabel; ?>"><?= trans('AVAILABILITY'); ?></div>
                            <div class="<?= $colContent; ?>"><?= $availability; ?></div>


                            <?php
                        
                            if ($hasParent) {

                                $badge_tag = '<span class="badge badge-info p-2 asset-tag" data-tag="'.$parentInfo['asset_id'].'" title="'.trans('ASSET_TAG').'">'.$parentInfo['comp_inv'].'</span>&nbsp<span class="unlink-child-tag text-danger" data-tag="'.$asset_id.'" title="'.trans('REMOVE_LINK').'"><i class="fas fa-unlink"></i></span>';
                                ?>
                                    <!-- <div class="row my-2"> -->
                                        <div class="<?= $colLabel; ?>"><?= trans('LINKED_TO_PARENT_ASSET'); ?></div>
                                        <div class="<?= $colContent; ?>"><?= $badge_tag; ?></div>
                                    <!-- </div> -->
                                <?php
                            }
                            ?>
                        </div>

                        <div class="row my-2">
                            <div class="<?= $colLabel; ?>"><?= trans('ENTRY_TYPE_ADDITIONAL_INFO'); ?></div>
                            <div class="<?= $colContentLine; ?>"><?= $row['comentario']; ?></div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
            

        <div class="accordion"  id="accordionInventoryDetails">
        <?php
            if ($hasSpecsFields) {
                ?>
                    <div class="card">
                        <div class="card-header" id="cardSpecs">
                            <h2 class="mb-0">
                                <button class="btn btn-block text-left" type="button" data-toggle="collapse" data-target="#specification" aria-expanded="true" aria-controls="specification" onclick="this.blur();">
                                    <h6 class="font-weight-bold"><i class="fas fa-puzzle-piece text-secondary"></i>&nbsp;<?= firstLetterUp(trans('SUBTTL_DATA_COMPLE_CONFIG')); ?>&nbsp;<span class="badge badge-success"><?= trans('NEW'); ?></span></h6>
                                </button>
                            </h2>
                        </div>

                        <div id="specification" class="collapse " aria-labelledby="cardSpecs" data-parent="#accordionInventoryDetails">
                            <div class="card-body">
                        
                            <?php
                                if (!empty($specs)) {
                                    $i = 1;
                                    foreach ($specs as $spec) {
                                        if (isImpar($i)) {
                                            ?>
                                                <div class="row my-2">
                                            <?php
                                        }

                                        /* Exibirá a etiqueta caso o componente seja um ativo cadastrado */
                                        $tagged = ($spec['asset_spec_tagged_id'] ? '&nbsp;<span class="badge badge-info p-2 asset-tag" data-tag="'.$spec['asset_spec_tagged_id'].'" title="'.trans('ASSET_TAG').'"><i class="fas fa-tag"></i>&nbsp;'.$spec['comp_inv'].'</span>&nbsp;<span class="unlink-child-tag text-danger" data-tag="'.$spec['asset_spec_tagged_id'].'" title="'.trans('REMOVE_LINK').'"><i class="fas fa-unlink"></i></span>' : '');

                                        $spec_options = '';
                                        if (empty($tagged)) {
                                            $spec_options = '&nbsp;<span data-model="'.$spec['asset_spec_id'].'" class="fill-tag text-secondary" title="'.trans('FILL_TAG').'"><i class="fas fa-link"></i></span>';
                                        }

                                        $modelSpecs = getModelSpecs($conn, $spec['marc_cod']);
                                        $subtext = "";
                                        $specText = "";
                                        foreach ($modelSpecs as $mspec) {
                                            if (strlen((string)$subtext))
                                                $subtext .= " | ";
                                            $specText = $mspec['mt_name'] . ': ' . $mspec['spec_value'] . '' . $mspec['unit_abbrev'];
                                            $subtext .= '<span class="small">'.$specText.'</span>';
                                        }
                                        $subtext = (!empty($subtext) ? '&nbsp;(' . $subtext . ') ' : '');
                                        ?>
                                            <div class="<?= $colLabel; ?>"><?= $spec['tipo_nome'] ?></div>
                                            <div class="<?= $colContent; ?>"><?= $spec['fab_nome'] . '&nbsp;' . $spec['marc_nome'] . '&nbsp;' . $subtext . $tagged . $spec_options; ?></div>
                                        <?php
                                        if (isPar($i)) {
                                            ?>
                                                </div>
                                            <?php
                                        }
                                        $i++;
                                    }

                                    /* Fechamento final da div caso ainda não tenha sido fechada */
                                    if (!isImpar($i)) {
                                        ?>
                                            </div>
                                        <?php
                                    }
                                    ?>
                                        <div class="w-100"></div>
                                        <div class="row my-2 justify-content-end">
                                            <div class="form-group col-md-10 d-none d-md-block"></div>
                                            <div class="form-group col-12 col-md-2 justify-content-end" data-toggle="popover" data-placement="top" data-trigger="hover" data-content="<?= trans('HELPER_SAVE_SPECS_TO_MODEL'); ?>">
                                                <button id="save_model_specs" class="btn btn-primary btn-sm text-nowrap"><?= trans('SAVE_SPECS_TO_MODEL'); ?></button>
                                            </div>
                                        </div>
                                    <?php
                                }

                            ?>
                        </div> <!-- Final da div de especificação -->
                    </div> <!-- Final do Card -->
                <?php
            }
        ?>

        </div> <!-- Final do accordion -->   



        <div class="accordion"  id="accordionInventoryDetailsDigital">
        <?php
            if ($hasSpecsFields) {
                ?>
                    <div class="card">
                        <div class="card-header" id="cardSpecsDigital">
                            <h2 class="mb-0">
                                <button class="btn btn-block text-left" type="button" data-toggle="collapse" data-target="#specificationDigital" aria-expanded="true" aria-controls="specificationDigital" onclick="this.blur();">
                                    <h6 class="font-weight-bold"><i class="fas fa-photo-video text-secondary"></i>&nbsp;<?= firstLetterUp(trans('SUBTTL_DATA_COMPLE_CONFIG_DIGITAL')); ?>&nbsp;<span class="badge badge-success"><?= trans('NEW'); ?></span></h6>
                                </button>
                            </h2>
                        </div>

                        <div id="specificationDigital" class="collapse " aria-labelledby="cardSpecsDigital" data-parent="#accordionInventoryDetailsDigital">
                            <div class="card-body">
                        
                            <?php
                                if (!empty($specsDigital)) {
                                    $i = 1;
                                    foreach ($specsDigital as $spec) {
                                        if (isImpar($i)) {
                                            ?>
                                                <div class="row my-2">
                                            <?php
                                        }


                                        /* Exibirá a etiqueta caso o componente seja um ativo cadastrado */
                                        $tagged = ($spec['asset_spec_tagged_id'] ? '&nbsp;<span class="badge badge-info p-2 asset-tag" data-tag="'.$spec['asset_spec_tagged_id'].'" title="'.trans('ASSET_TAG').'"><i class="fas fa-tag"></i>&nbsp;'.$spec['comp_inv'].'</span>&nbsp;<span class="unlink-child-tag text-danger" data-tag="'.$spec['asset_spec_tagged_id'].'" title="'.trans('REMOVE_LINK').'"><i class="fas fa-unlink"></i></span>' : '');

                                        $spec_options = '';
                                        if (empty($tagged)) {
                                            $spec_options = '&nbsp;<span data-model="'.$spec['asset_spec_id'].'" class="fill-tag text-secondary" title="'.trans('FILL_TAG').'"><i class="fas fa-link"></i></span>';
                                        }

                                        $modelSpecs = getModelSpecs($conn, $spec['marc_cod']);
                                        $subtext = "";
                                        $specText = "";
                                        foreach ($modelSpecs as $mspec) {
                                            if (strlen((string)$subtext))
                                                $subtext .= " | ";
                                            $specText = $mspec['mt_name'] . ': ' . $mspec['spec_value'] . '' . $mspec['unit_abbrev'];
                                            $subtext .= '<span class="small">'.$specText.'</span>';
                                        }
                                        $subtext = (!empty($subtext) ? '&nbsp;(' . $subtext . ') ' : '');
                                        ?>
                                            <div class="<?= $colLabel; ?>"><?= $spec['tipo_nome'] ?></div>
                                            <div class="<?= $colContent; ?>"><?= $spec['fab_nome'] . '&nbsp;' . $spec['marc_nome'] . $subtext . $tagged . $spec_options; ?></div>
                                        <?php
                                        if (isPar($i)) {
                                            ?>
                                                </div>
                                            <?php
                                        }
                                        $i++;
                                    }

                                    /* Fechamento final da div caso ainda não tenha sido fechada */
                                    if (!isImpar($i)) {
                                        ?>
                                            </div>
                                        <?php
                                    }
                                    ?>
                                        <div class="w-100"></div>
                                        <div class="row my-2 justify-content-end">
                                            <div class="form-group col-md-10 d-none d-md-block"></div>
                                            <div class="form-group col-12 col-md-2 justify-content-end" data-toggle="popover" data-placement="top" data-trigger="hover" data-content="<?= trans('HELPER_SAVE_ALL_SPECS_TO_MODEL'); ?>">
                                                <button id="save_model_specs_digital" class="btn btn-primary btn-sm text-nowrap"><?= trans('SAVE_ALL_SPECS_TO_MODEL'); ?></button>
                                            </div>
                                        </div>
                                    <?php
                                }

                            ?>
                        </div> <!-- Final da div de especificação -->
                    </div> <!-- Final do Card -->
                <?php
            }
        ?>
        


        <div class="accordion"  id="accordionCustomFields">
            <?php
                if ($hasCustomFields) {
                    ?>
                        <div class="card">
                            <div class="card-header" id="cardCustomFields">
                                <h2 class="mb-0">
                                    <button class="btn btn-block text-left" type="button" data-toggle="collapse" data-target="#customFields" aria-expanded="true" aria-controls="customFields" onclick="this.blur();">
                                        <h6 class="font-weight-bold"><i class="fas fa-pencil-ruler text-secondary"></i>&nbsp;<?= firstLetterUp(trans('CUSTOM_FIELDS')); ?>&nbsp;<span class="badge badge-success"><?= trans('NEW'); ?></span></h6>
                                    </button>
                                </h2>
                            </div>

                            <div id="customFields" class="collapse " aria-labelledby="cardCustomFields" data-parent="#accordionCustomFields">
                                
                                <div class="card-body">
                                <?php
                                /* Exibição dos Campos personalizados */
                                    $custom_fields = getAssetCustomFields($conn, $asset_id);
                                    $number_of_collumns = 2;
                                    
                                    if (count($custom_fields) && !empty($custom_fields[0]['field_id'])) {
                                        ?>
                                        <div class="w-100"></div>
                                        <?php
                                        $col = 1;
                                        foreach ($custom_fields as $field) {
                                            $isTextArea = false;
                                            $value = "";
                                            $field_value = $field['field_value'] ?? '';
                                            
                                            if ($field['field_type'] == 'date' && !empty($field['field_value'])) {
                                                $field_value = dateScreen($field['field_value'],1);
                                            } elseif ($field['field_type'] == 'datetime' && !empty($field['field_value'])) {
                                                $field_value = dateScreen($field['field_value'], 0, 'd/m/Y H:i');
                                            } elseif ($field['field_type'] == 'checkbox' && !empty($field['field_value'])) {
                                                $field_value = '<span class="text-success"><i class="fas fa-check"></i></span>';
                                            } elseif ($field['field_type'] == 'textarea') {
                                                $isTextArea = true;
                                            }
                                            
                                            $col = ($col > $number_of_collumns ? 1 : $col);

                                            if ($col == 1) {
                                            ?>
                                                <div class="row my-2">
                                            <?php
                                            } elseif ($isTextArea) {
                                                ?>
                                                    </div>
                                                    <div class="w-100"></div>
                                                    <div class="row my-2">
                                                <?php
                                            }
                                            ?>
                                                <div class="<?= $colLabel; ?>"><?= $field['field_label']; ?></div>
                                                <div class="<?= ($field['field_type'] == 'textarea' ? $colContentLine : $colContent); ?>"><?= $field_value; ?></div>
                                            <?php
                                            if ($col == $number_of_collumns || $isTextArea) {
                                                $col = ($isTextArea ? 2 : $col);
                                            ?>
                                                </div>
                                                <div class="w-100"></div>
                                            <?php
                                            }
                                            $col ++;
                                        }

                                        if ($col == $number_of_collumns) {
                                        ?>
                                            </div>
                                            <div class="w-100"></div>
                                        <?php
                                        }
                                    }

                                ?>
                            </div> <!-- Final da div de especificação -->
                        </div> <!-- Final do Card -->
                    </div> <!-- Final do accordion -->
                    
                    <?php
                }


                /* Para checagem se o ativo possui configurações estáticas das versões anteriores' */
                $hasDeprecatedConfigs = false;
                $hasDeprecatedPrinterConfigs = false;
                
                $deprecatedConfigs = [
                    $row['fabricante_mb'],
                    $row['processador'],
                    $row['memoria'],
                    $row['fabricante_video'],
                    $row['fabricante_som'],
                    $row['rede_fabricante'],
                    $row['fabricante_modem'],
                    $row['fabricante_hd'],
                    $row['fabricante_cdrom'],
                    $row['fabricante_gravador'],
                    $row['fabricante_dvd']
                ];

                $deprecatedPrinterConfigs = [
                    $row['impressora'],
                    $row['polegada_nome'],
                    $row['resol_nome']
                ];

                
                foreach ($deprecatedConfigs as $key => $value) {
                    if ($value) {
                        $hasDeprecatedConfigs = true;
                        break;
                    }
                }

                foreach ($deprecatedPrinterConfigs as $key => $value) {
                    if ($value) {
                        $hasDeprecatedPrinterConfigs = true;
                        break;
                    }
                }
                
                
                if ($hasDeprecatedConfigs || $hasDeprecatedPrinterConfigs) {
                    ?>
                        <div class="accordion"  id="accordionDeprecated">
                    <?php
                }
                
                if ($hasDeprecatedConfigs) {
                ?>
                    <div class="card">
                    <div class="card-header" id="cardConfigurations">
                        <h2 class="mb-0">
                            <button class="btn btn-block text-left" type="button" data-toggle="collapse" data-target="#configuration" aria-expanded="true" aria-controls="configuration" onclick="this.blur();">
                                <h6 class="font-weight-bold"><i class="fas fa-hdd text-secondary"></i>&nbsp;<?= firstLetterUp(trans('SUBTTL_DATA_COMPLE_CONFIG')); ?>&nbsp;<span class="badge badge-warning"><?= trans('DEPRECATED'); ?></span></h6>
                            </button>
                        </h2>
                    </div>

                    <div id="configuration" class="collapse " aria-labelledby="cardConfigurations" data-parent="#accordionDeprecated">
                    <!-- <div class="card-body"> -->
                        <div class="row my-2">
                            <div class="<?= $colLabel; ?>"><?= trans('MOTHERBOARD'); ?></div>
                            <div class="<?= $colContent; ?>"><?= $row['fabricante_mb'] . " " . $row['mb']; ?></div>
                            <div class="<?= $colLabel; ?>"><?= trans('PROCESSOR'); ?></div>
                            <div class="<?= $colContent; ?>"><?= $row['processador'] . " " . $row['clock'] . " " . $row['proc_sufixo']; ?></div>
                        </div>

                        <div class="row my-2">
                            <div class="<?= $colLabel; ?>"><?= trans('CARD_MEMORY'); ?></div>
                            <div class="<?= $colContent; ?>"><?= $row['memoria'] . " " . $row['memo_sufixo']; ?></div>
                            <div class="<?= $colLabel; ?>"><?= trans('CARD_VIDEO'); ?></div>
                            <div class="<?= $colContent; ?>"><?= $row['fabricante_video'] . " " . $row['video']; ?></div>
                        </div>

                        <div class="row my-2">
                            <div class="<?= $colLabel; ?>"><?= trans('CARD_SOUND'); ?></div>
                            <div class="<?= $colContent; ?>"><?= $row['fabricante_som'] . " " . $row['som']; ?></div>
                            <div class="<?= $colLabel; ?>"><?= trans('CARD_NETWORK'); ?></div>
                            <div class="<?= $colContent; ?>"><?= $row['rede_fabricante'] . " " . $row['rede']; ?></div>
                        </div>

                        <div class="row my-2">
                            <div class="<?= $colLabel; ?>"><?= trans('CARD_MODEN'); ?></div>
                            <div class="<?= $colContent; ?>"><?= $row['fabricante_modem'] . " " . $row['modem']; ?></div>
                            <div class="<?= $colLabel; ?>"><?= trans('MNL_HD'); ?></div>
                            <div class="<?= $colContent; ?>"><?= $row['fabricante_hd'] . " " . $row['hd'] . " " . $row['hd_capacidade'] . " " . $row['hd_sufixo']; ?></div>
                        </div>

                        <div class="row my-2">
                            <div class="<?= $colLabel; ?>"><?= trans('FIELD_CDROM'); ?></div>
                            <div class="<?= $colContent; ?>"><?= $row['fabricante_cdrom'] . " " . $row['cdrom']; ?></div>
                            <div class="<?= $colLabel; ?>"><?= trans('FIELD_RECORD_CD'); ?></div>
                            <div class="<?= $colContent; ?>"><?= $row['fabricante_gravador'] . " " . $row['gravador']; ?></div>
                        </div>

                        <div class="row my-2">
                            <div class="<?= $colLabel; ?>"><?= trans('DVD'); ?></div>
                            <div class="<?= $colContent; ?>"><?= $row['fabricante_dvd'] . " " . $row['dvd']; ?></div>
                        </div>
                    </div>
                    <!-- </div> -->
                </div>
            
            <?php
            }
            
            if ($hasDeprecatedPrinterConfigs) {
                ?>
                    <div class="card">
                        <div class="card-header" id="cardConfigurationOthers">
                            <h2 class="mb-0">
                                <button class="btn btn-block text-left collapsed" type="button" data-toggle="collapse" data-target="#configurationOthers" aria-expanded="false" aria-controls="configurationOthers" onclick="this.blur();">
                                    <h6 class="font-weight-bold"><i class="fas fa-print text-secondary"></i>&nbsp;<?= firstLetterUp(trans('SUBTTL_DATA_COMP_OTHERS')); ?>&nbsp;<span class="badge badge-warning"><?= trans('DEPRECATED'); ?></span></h6>
                                </button>
                            </h2>
                        </div>
                        <div id="configurationOthers" class="collapse" aria-labelledby="cardConfigurationOthers" data-parent="#accordionDeprecated">
                            <div class="card-body">

                                <div class="row my-2">
                                    <div class="<?= $colLabel; ?>"><?= trans('FIELD_TYPE_PRINTER'); ?></div>
                                    <div class="<?= $colContent; ?>"><?= $row['impressora']; ?></div>
                                    <div class="<?= $colLabel; ?>"><?= trans('FIELD_MONITOR'); ?></div>
                                    <div class="<?= $colContent; ?>"><?= $row['polegada_nome']; ?></div>
                                </div>
                                <div class="row my-2">
                                    <div class="<?= $colLabel; ?>"><?= trans('FIELD_SCANNER'); ?></div>
                                    <div class="<?= $colContent; ?>"><?= $row['resol_nome']; ?></div>
                                </div>
                            </div>
                        </div>
                    </div>
                <?php
            }

            if ($hasDeprecatedConfigs || $hasDeprecatedPrinterConfigs) {
                ?>
                    </div> <!-- Final do accordion -->
                <?php
            }
            
            ?>


            <div class="accordion"  id="accordionExtraInfo">
            <div class="card">
                <div class="card-header" id="cardInvoice">
                    <h2 class="mb-0">
                        <button class="btn btn-block text-left collapsed" type="button" data-toggle="collapse" data-target="#configurationInvoice" aria-expanded="false" aria-controls="configurationInvoice" onclick="this.blur();">
                            <h6 class="font-weight-bold"><i class="fas fa-file-invoice-dollar text-secondary"></i>&nbsp;<?= firstLetterUp(trans('TXT_OBS_DATA_COMPLEM_2')); ?></h6>
                        </button>
                    </h2>
                </div>
                <div id="configurationInvoice" class="collapse" aria-labelledby="cardInvoice" data-parent="#accordionExtraInfo">
                    <div class="card-body">

                        <div class="row my-2">
                            <div class="<?= $colLabel; ?>"><?= trans('INVOICE_NUMBER'); ?></div>
                            <div class="<?= $colContent; ?>"><?= $row['nota']; ?></div>
                            <div class="<?= $colLabel; ?>"><?= trans('COST_CENTER'); ?></div>

                            <?php
                                $costcenter = (!empty($row['ccusto']) ? getCostCenters($conn, (int)$row['ccusto']) : '');
                                $showCostcenter = (!empty($costcenter) ? $costcenter['ccusto_name'] . "&nbsp" . $costcenter['ccusto_cod'] : '');

                            ?>
                            
                            <div class="<?= $colContent; ?>"><?= $showCostcenter; ?></div>
                        </div>

                        <div class="row my-2">
                            <div class="<?= $colLabel; ?>"><?= trans('FIELD_PRICE'); ?></div>
                            <div class="<?= $colContent; ?>"><?= priceScreen($row['valor']); ?></div>
                            <div class="<?= $colLabel; ?>"><?= trans('PURCHASE_DATE'); ?></div>
                            <div class="<?= $colContent; ?>"><?= dateScreen($row['data_compra'], 1); ?></div>
                        </div>

                        <div class="row my-2">
                            <div class="<?= $colLabel; ?>"><?= trans('COL_RECTORY'); ?></div>
                            <div class="<?= $colContent; ?>"><?= $row['reitoria']; ?></div>
                            <div class="<?= $colLabel; ?>"><?= trans('COL_SUBSCRIBE_DATE'); ?></div>
                            <div class="<?= $colContent; ?>"><?= dateScreen($row['data_cadastro'], 1); ?></div>
                        </div>
                        <div class="row my-2">
                            <div class="<?= $colLabel; ?>"><?= trans('COL_VENDOR'); ?></div>
                            <div class="<?= $colContent; ?>"><?= $row['fornecedor_nome']; ?></div>
                            <div class="<?= $colLabel; ?>"><?= trans('TECHNICAL_ASSISTANCE'); ?></div>
                            <div class="<?= $colContent; ?>"><?= $row['assistencia']; ?></div>
                        </div>

                    </div>
                </div>
            </div>
            </div><!-- Final do accordion -->
        </div>



        <?php
        /* ABAS */
        $classDisabledPieces = ($pieces > 0 ? '' : ' disabled');
        $ariaDisabledPieces = ($pieces > 0 ? '' : ' true');
        $classDisabledFilesFromEquipment = ($hasFilesFromEquipment > 0 ? '' : ' disabled');
        $ariaDisabledFilesFromEquipment = ($hasFilesFromEquipment > 0 ? '' : ' true');
        $classDisabledFilesFromModel = ($hasFilesFromModel > 0 ? '' : ' disabled');
        $ariaDisabledFilesFromModel = ($hasFilesFromModel > 0 ? '' : ' true');
        $classDisabledFilesFromTickets = ($hasFilesFromTickets > 0 ? '' : ' disabled');
        $ariaDisabledFilesFromTickets = ($hasFilesFromTickets > 0 ? '' : ' true');


        ?>
        <div class="row my-2">
            <div class="<?= $colLabel; ?>"></div>
            <div class="<?= $colContentLine; ?>">
                <ul class="nav nav-pills " id="pills-tab-inventory" role="tablist">
                    <li class="nav-item" role="pieces">
                        <a class="nav-link active <?= $classDisabledPieces; ?>" id="divPieces-tab" data-toggle="pill" href="#divPieces" role="tab" aria-controls="divPieces" aria-selected="true" aria-disabled="<?= $ariaDisabledPieces; ?>"><i class="fas fa-comment-alt"></i>&nbsp;<?= trans('DETACHED_COMPONENTS'); ?>&nbsp;<span class="badge badge-light p-1"><?= $pieces; ?></span></a>
                    </li>

                    <li class="nav-item">
                        <a class="nav-link <?= $classDisabledFilesFromEquipment; ?>" id="divFilesFromEquipment-tab" data-toggle="pill" href="#divFilesFromEquipment" role="tab" aria-controls="divFilesFromEquipment" aria-selected="true" aria-disabled="<?= $ariaDisabledFilesFromEquipment; ?>"><i class="fas fa-paperclip"></i>&nbsp;<?= trans('FILES_FROM_EQUIPMENT'); ?>&nbsp;<span class="badge badge-light pt-1"><?= $hasFilesFromEquipment; ?></span></a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?= $classDisabledFilesFromModel; ?>" id="divFilesFromModel-tab" data-toggle="pill" href="#divFilesFromModel" role="tab" aria-controls="divFilesFromModel" aria-selected="true" aria-disabled="<?= $ariaDisabledFilesFromModel; ?>"><i class="fas fa-paperclip"></i>&nbsp;<?= trans('FILES_FROM_MODEL'); ?>&nbsp;<span class="badge badge-light pt-1"><?= $hasFilesFromModel; ?></span></a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?= $classDisabledFilesFromTickets; ?>" id="divFilesFromTickets-tab" data-toggle="pill" href="#divFilesFromTickets" role="tab" aria-controls="divFilesFromTickets" aria-selected="true" aria-disabled="<?= $ariaDisabledFilesFromTickets; ?>"><i class="fas fa-paperclip"></i>&nbsp;<?= trans('FILES_FROM_RELATED_TICKETS'); ?>&nbsp;<span class="badge badge-light pt-1"><?= $hasFilesFromTickets; ?></span></a>
                    </li>

                </ul>
            </div>
        </div>
        <!-- FINAL DAS ABAS -->



        <!-- LISTAGEM DE COMPONENTES AVULSOS -->

        <div class="container tab-content" id="pills-tabInventoryContent">
            <?php
            if ($pieces) {
            ?>

                <div class="tab-pane fade show active" id="divPieces" role="tabpanel" aria-labelledby="divPieces-tab">

                    <div class="row my-2">

                        <div class="col-sm-12 border-bottom rounded p-0 bg-white " id="pieces">
                            <!-- collapse -->
                            <table class="table  table-hover table-striped rounded">
                                <!-- table-responsive -->
                                <thead class="text-white" style="background-color: #48606b;">
                                    <tr>
                                        <th scope="col">#</th>
                                        <th scope="col"><?= trans('SUBTTL_DATA_COMPLE_PIECES'); ?></th>
                                        <th scope="col"><?= trans('COMPONENT'); ?></th>
                                        <th scope="col"><?= trans('SERIAL_NUMBER'); ?></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php
                                    $i = 1;
                                    foreach ($resultPieces->fetchAll() as $rowPiece) {

                                        $oldManufacturer = ($rowPiece['fabricante'] ? $rowPiece['fabricante'] . " " : "");
                                        $manufacturer = ($rowPiece['fab_nome'] ? $rowPiece['fab_nome'] . " " : "");
                                    ?>
                                        <tr>
                                            <td class="line"><a onclick="popupS('peripheral_show.php?&cod=<?= $rowPiece['estoq_cod']; ?>')"><?= $i; ?></a></td>
                                            <td><?= $rowPiece['item_nome']; ?></td>
                                            <td><?= $manufacturer . $oldManufacturer . $rowPiece['modelo'] . " " . $rowPiece['capacidade'] . " " . $rowPiece['sufixo']; ?></td>
                                            <td><?= $rowPiece['estoq_sn']; ?></td>
                                        </tr>
                                    <?php
                                        $i++;
                                    }
                                    ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            <?php
            }
            /* FINAL DA LISTAGEM DE COMPONENTES AVULSOS */


            /* TRECHO PARA EXIBIÇÃO DA LISTAGEM DE ARQUIVOS ANEXOS DO EQUIPAMENTO */
            if ($hasFilesFromEquipment) {
                ?>
                    <div class="tab-pane fade" id="divFilesFromEquipment" role="tabpanel" aria-labelledby="divFilesFromEquipment-tab">
                        <div class="row my-2">

                            <div class="col-sm-12 border-bottom rounded p-0 bg-white " id="files">
                                <!-- collapse -->
                                <table class="table  table-hover table-striped rounded">
                                    <!-- table-responsive -->
                                    <!-- <thead class="bg-secondary text-white"> -->
                                    <thead class=" text-white" style="background-color: #48606b;">
                                        <tr>
                                            <th scope="col">#</th>
                                            <th scope="col"><?= trans('COL_TYPE'); ?></th>
                                            <th scope="col"><?= trans('SIZE'); ?></th>
                                            <th scope="col"><?= trans('FILE'); ?></th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php
                                        $i = 1;
                                        foreach ($resFilesEquipment->fetchAll() as $rowFiles) {

                                            $size = round($rowFiles['img_size'] / 1024, 1);
                                            $rowFiles['img_tipo'] . "](" . $size . "k)";

                                            if (isImage($rowFiles["img_tipo"])) {
                                                $viewImage = "&nbsp;<a onClick=\"javascript:popupWH('../../includes/functions/showImg.php?context=assets&asset_id=".$asset_id."&".
                                                "cod=" . $rowFiles['img_cod'] . "'," . $rowFiles['img_largura'] . "," . $rowFiles['img_altura'] . ")\" " .
                                                "title='" . trans('VIEW') . "'><i class='fa fa-search'></i></a>";
                                            } else {
                                                $viewImage = "";
                                            }
                                        ?>
                                            <tr>
                                                <th scope="row"><?= $i; ?></th>
                                                <td><?= $rowFiles['img_tipo']; ?></td>
                                                <td><?= $size; ?>k</td>
                                                <td><a onClick="redirect('../../includes/functions/download.php?context=assets&asset_id=<?= $asset_id; ?>&cod=<?= $rowFiles['img_cod']; ?>')" title="Download the file"><?= $rowFiles['img_nome']; ?></a><?= $viewImage; ?></i></td>
                                            </tr>
                                        <?php
                                            $i++;
                                        }
                                        ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                <?php
            }
            /* FINAL DO TRECHO DE LISTAGEM DE ARQUIVOS ANEXOS DO EQUIPAMENTO*/


             /* TRECHO PARA EXIBIÇÃO DA LISTAGEM DE ARQUIVOS DO MODELO */
             if ($hasFilesFromModel) {
                ?>
                    <div class="tab-pane fade" id="divFilesFromModel" role="tabpanel" aria-labelledby="divFilesFromModel-tab">
                        <div class="row my-2">

                            <div class="col-sm-12 border-bottom rounded p-0 bg-white " id="files">
                                <!-- collapse -->
                                <table class="table  table-hover table-striped rounded">
                                    <!-- table-responsive -->
                                    <!-- <thead class="bg-secondary text-white"> -->
                                    <thead class=" text-white" style="background-color: #48606b;">
                                        <tr>
                                            <th scope="col">#</th>
                                            <th scope="col"><?= trans('COL_TYPE'); ?></th>
                                            <th scope="col"><?= trans('SIZE'); ?></th>
                                            <th scope="col"><?= trans('FILE'); ?></th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php
                                        $i = 1;
                                        foreach ($resFilesModel->fetchAll() as $rowFiles) {

                                            $size = round($rowFiles['img_size'] / 1024, 1);
                                            $rowFiles['img_tipo'] . "](" . $size . "k)";

                                            if (isImage($rowFiles["img_tipo"])) {
                                                $viewImage = "&nbsp;<a onClick=\"javascript:popupWH('../../includes/functions/showImg.php?context=assets_models&model=".$row['modelo_cod']."&".
                                                "cod=" . $rowFiles['img_cod'] . "'," . $rowFiles['img_largura'] . "," . $rowFiles['img_altura'] . ")\" " .
                                                "title='" . trans('VIEW') . "'><i class='fa fa-search'></i></a>";
                                            } else {
                                                $viewImage = "";
                                            }
                                        ?>
                                            <tr>
                                                <th scope="row"><?= $i; ?></th>
                                                <td><?= $rowFiles['img_tipo']; ?></td>
                                                <td><?= $size; ?>k</td>
                                                <td><a onClick="redirect('../../includes/functions/download.php?context=assets_models&model=<?= $row['modelo_cod']; ?>&cod=<?= $rowFiles['img_cod']; ?>')" title="Download the file"><?= $rowFiles['img_nome']; ?></a><?= $viewImage; ?></i></td>
                                            </tr>
                                        <?php
                                            $i++;
                                        }
                                        ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                <?php
            }
            /* FINAL DO TRECHO DE LISTAGEM DE ARQUIVOS ANEXOS DO EQUIPAMENTO*/


            /* TRECHO PARA EXIBIÇÃO DA LISTAGEM DE ARQUIVOS ANEXOS */
            if ($hasFilesFromTickets) {
            ?>
                <div class="tab-pane fade" id="divFilesFromTickets" role="tabpanel" aria-labelledby="divFilesFromTickets-tab">
                    <div class="row my-2">

                        <div class="col-sm-12 border-bottom rounded p-0 bg-white " id="files">
                            <!-- collapse -->
                            <table class="table  table-hover table-striped rounded">
                                <!-- table-responsive -->
                                <!-- <thead class="bg-secondary text-white"> -->
                                <thead class=" text-white" style="background-color: #48606b;">
                                    <tr>
                                        <th scope="col">#</th>
                                        <th scope="col"><?= trans('COL_TYPE'); ?></th>
                                        <th scope="col"><?= trans('SIZE'); ?></th>
                                        <th scope="col"><?= trans('FILE'); ?></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php
                                    $i = 1;
                                    foreach ($resultFiles->fetchAll() as $rowFiles) {

                                        // $size = round($rowFiles['img_size'] / 1024, 1);
                                        $size = formatFileSize($rowFiles['img_size']);
                                        $rowFiles['img_tipo'] . "](" . $size . ")";

                                        if (isImage($rowFiles["img_tipo"])) {
                                            $viewImage = "&nbsp;<a onClick=\"javascript:popupWH('../../includes/functions/showImg.php?context=tickets&file=".$rowFiles['img_oco']."&".
                                                "cod=" . $rowFiles['img_cod'] . "'," . $rowFiles['img_largura'] . "," . $rowFiles['img_altura'] . ")\" " .
                                                "title='" . trans('VIEW') . "'><i class='fa fa-search'></i></a>";
                                        } else {
                                            $viewImage = "";
                                        }
                                    ?>
                                        <tr>
                                            <th scope="row"><?= $i; ?></th>
                                            <td><?= $rowFiles['img_tipo']; ?></td>
                                            <td><?= $size; ?></td>
                                            <td><a onClick="redirect('../../includes/functions/download.php?context=tickets&file=<?= $rowFiles['img_oco']; ?>&cod=<?= $rowFiles['img_cod']; ?>')" title="Download the file"><?= $rowFiles['img_nome']; ?></a><?= $viewImage; ?></i></td>
                                        </tr>
                                    <?php
                                        $i++;
                                    }
                                    ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            <?php
            }
            /* FINAL DO TRECHO DE LISTAGEM DE ARQUIVOS ANEXOS*/
            ?>

        </div> <!-- tab-content -->
        <input type="hidden" name="model_id" id="model_id" value="<?= $model_id; ?>">
        <input type="hidden" name="parent_id" id="parent_id" value="<?= $asset_id; ?>">
        <input type="hidden" name="child_model" id="child_model" value="">
        <input type="hidden" name="child_type_id" id="child_type_id" value="">
        <input type="hidden" name="child_manufacturer_id" id="child_manufacturer_id" value="">
        <input type="hidden" name="child_id" id="child_id" value="">
        <input type="hidden" name="user_id" id="user_id" value="">
    </div>




    <script src="../../includes/javascript/funcoes-3.0.js"></script>
    <script src="../../includes/components/jquery/jquery.js"></script>
    <script src="../../includes/components/jquery/jquery.initialize.min.js"></script>
    <script src="../../includes/components/bootstrap/js/bootstrap.bundle.js"></script>
    <script src="../../includes/components/bootstrap-select/dist/js/bootstrap-select.min.js"></script>
    <script>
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

            $('.bs-select').selectpicker({
				/* placeholder */
				title: "<?= trans('SEL_SELECT', '', 1); ?>",
                showSubtext: true,
				liveSearch: true,
				liveSearchNormalize: true,
				liveSearchPlaceholder: "<?= trans('BT_SEARCH', '', 1); ?>",
				noneResultsText: "<?= trans('NO_RECORDS_FOUND', '', 1); ?> {0}",
				
				style: "",
				styleBase: "form-control input-select-multi",
			});
            
            $('.asset-tag').css('cursor', 'pointer').on('click', function() {
                let asset_id = $(this).attr('data-tag');
                let url = './asset_show';
                let params = 'asset_id=' + asset_id;
                loadInPopup(url, params);
            });


            $('#assign').on('click', function() {
                var loading = $(".loading");
                $(document).ajaxStart(function() {
                    loading.show();
                });
                $(document).ajaxStop(function() {
                    loading.hide();
                });
                $.ajax({
                    url: '../../admin/geral/add_user_assets_process.php',
                    method: 'POST',
                    data: {
                        csrf_session_key: $('#csrf_session_key').val(),
                        csrf: $('#csrf').val(),
                        asset_id: $('#asset_id').val(),
                        asset_tag: $('#asset_tag').val(),
                        user_id: $('#user_to_link').val(),
                        action: 'assign_from_asset_details',
                    },
                    dataType: 'json',

                }).done(function(response) {

                    if (!response.success) {
                        $('#divResultChooseUser').html(response.message);
                    } else {
                        $('#modalChooseUser').modal('hide');
                        location.reload();
                    }
                })
                return false;
            });

            $('.unlink-child-tag').css('cursor', 'pointer').on('click', function() {
                let asset_id = $(this).attr('data-tag');
                /* Primeiro abrir modal de confirmação solicitando o departamento (se for outro) para qual o ativo filho deve ir  */
                define_new_department(asset_id);
            });

            $('#confirm_unlink').on('click', function(e) {
                e.preventDefault();
                unlink_asset_child();
            });

            $('.unlink-user').css('cursor', 'pointer').on('click', function() {
                let asset_id = $(this).attr('data-tag');
                /* Primeiro abrir modal de confirmação solicitando o departamento (se for outro)
                 para qual o ativo deve estar cadastrado  */
                getLocatorInfo(asset_id);
            });

            $('#confirm_unlink_user').on('click', function(e) {
                e.preventDefault();
                unlink_asset_user();
            });


            $('.fill-tag').css('cursor', 'pointer').on('click', function() {
                let child_asset_model = $(this).attr('data-model');
                checkLinkChildAsset(child_asset_model);
            });


            if ($('#trashAction').length > 0) {
                $('#trashAction').on('click', function(){
                    confirmDeleteModal($(this).attr('data-cod'));
                })
            }
            

            if ($('#btn_alocate_to_user').length > 0) {
                $('#btn_alocate_to_user').on('click', function(){
                    $('#modalChooseUser').modal('show'); 
                });
            }


            $('#user_to_link').on('change', function() {
                loadUserInfo ($(this).val());
            });


            /* Adicionei o mutation observer em função dos elementos que são adicionados após o carregamento do DOM */
            var afterDom1 = $.initialize("#bt_confirm", function() {
                
                $('#bt_confirm').on('click', function(e) {
                    e.preventDefault();
                    linkChildAsset();
                });
            }, {
                target: document.getElementById('buttons')
            }); /* o target limita o scopo do observer */


            /* Adicionei o mutation observer em função dos elementos que são adicionados após o carregamento do DOM */
            var afterDom2 = $.initialize("#bt_register", function() {

                $('#bt_register').on('click', function(e) {
                    e.preventDefault();
                    
                    /**
                     * rodar funcao que recupera as informações necessárias para o cadastro:
                     * asset_type, asset_model, profile_id e um parametro extra que será 
                     * referente ao vínculo com o ativo pai: parent_id
                     */
                    register_asset();
                    return true;
                });
            }, {
                target: document.getElementById('buttons')
            }); /* o target limita o scopo do observer */



            $('#save_model_specs').on('click', function(e) {
                e.preventDefault();
                save_model_specs(0);
            });

            $('#save_model_specs_digital').on('click', function(e) {
                e.preventDefault();
                save_model_specs();
            });



        });


        function checkLinkChildAsset(modelId) {
            $.ajax({
                url: 'check_link_child_asset.php',
                method: 'POST',
                data: {
                    'child_model': modelId,
                    'parent_id': $('#parent_id').val()
                },
                dataType: 'json',

            }).done(function(data) {

                $('#child_info').html(data.asset_type + '&nbsp;' + data.manufacturer + '&nbsp;' + data.model);
                $('#child_type_id').val(data.cod_asset_type);
                $('#child_manufacturer_id').val(data.cod_manufacturer);
                // $('#child_model').val(data.child_model);

                let bt_register_success = '<button id="bt_register" class="btn btn-success"><?= trans('REGISTER_NEW'); ?></button>';
                let bt_register_primary = '<button id="bt_register" class="btn btn-primary"><?= trans('REGISTER_NEW'); ?></button>';
                let bt_confirm = '<button id="bt_confirm" class="btn btn-primary"><?= trans('LINK_TAG'); ?></button>';
                let bt_cancel = '<button id="cancelLink" class="btn btn-secondary" data-dismiss="modal" aria-label="Close"><?= trans('BT_CANCEL'); ?></button>';


                if (!data.free_to_link) {
                    $('#child_input').empty().html('<?= trans('MSG_ASSET_NOT_AVAILABLE_TO_LINK'); ?>').css('color','red');
                    
                    $('#buttons').empty().append(bt_register_primary);
                    $('#buttons').append(bt_cancel);
                    
                } else {
                    $('#child_input').empty().append('<input type="text" class="form-control " id="child_tag" name="child_tag" placeholder="<?= trans('HELPER_LINK_CHILD_ASSET_TO_THIS_ASSET'); ?>" value="" autocomplete="off" />');
                    
                    $('#buttons').empty().append(bt_confirm);
                    $('#buttons').append(bt_register_success);
                    $('#buttons').append(bt_cancel);
                }

                $('#child_model').val(modelId);
                $('#modalLinkAsset').modal();
            }).fail(function() {
                $('#divError').html('<p class="text-danger text-center"><?= trans('FETCH_ERROR'); ?></p>');
            });
            return false;
        }


        function linkChildAsset() {
            
            var loading = $(".loading");
            $(document).ajaxStart(function() {
                loading.show();
            });
            $(document).ajaxStop(function() {
                loading.hide();
            });
            $.ajax({
                url: 'link_child_asset_process.php',
                method: 'POST',
                data: {
                    'child_model': $('#child_model').val(),
                    'child_tag': $('#child_tag').val(),
                    'parent_id': $('#parent_id').val()
                },
                dataType: 'json',

            }).done(function(data) {

                if (!data.success) {
                    $('#divResultLinkAsset').html(data.message);

                    if (data.field_id != "") {
                        $('#' + data.field_id).focus().addClass('is-invalid');
                    }
                } else {

                    var url = '<?= htmlspecialchars($_SERVER['PHP_SELF'], ENT_QUOTES, 'UTF-8') ?>?<?= $_SERVER['QUERY_STRING'] ?>';
                    $(location).prop('href', url);
                    return false;
                }

            }).fail(function() {
                $('#divError').html('<p class="text-danger text-center"><?= trans('FETCH_ERROR'); ?></p>');
            });
            return false;
        }



        function save_model_specs(config_scope) {
            
            var loading = $(".loading");
            $(document).ajaxStart(function() {
                loading.show();
            });
            $(document).ajaxStop(function() {
                loading.hide();
            });
            $.ajax({
                url: 'save_model_specs_process.php',
                method: 'POST',
                data: {
                    'asset_id': $('#parent_id').val(),
                    'config_scope': config_scope
                },
                dataType: 'json',

            }).done(function(data) {

                $('#divResult').html(data.message);

            }).fail(function() {
                $('#divError').html('<p class="text-danger text-center"><?= trans('FETCH_ERROR'); ?></p>');
            });
            return false;
        }

        function register_asset() {
            
            var loading = $(".loading");
            $(document).ajaxStart(function() {
                loading.show();
            });
            $(document).ajaxStop(function() {
                loading.hide();
            });
            $.ajax({
                url: 'choose_asset_type_to_add_process.php',
                method: 'POST',
                data: {
                    'asset_type': $('#child_type_id').val(),
                    'asset_model': $('#child_model').val(),
                    'asset_manufacturer': $('#child_manufacturer_id').val(),
                    'parent_id': $('#parent_id').val()
                },
                dataType: 'json',

            }).done(function(data) {

                let params = 'asset_type=' + data.asset_type + '&asset_manufacturer=' + data.asset_manufacturer + '&asset_model=' + data.asset_model + '&profile_id=' + data.profile_id + '&parent_id=' + data.parent_id;
				let url = "./asset_add.php?" + params;
						
				$(location).prop('href', url);

            }).fail(function() {
                $('#divError').html('<p class="text-danger text-center"><?= trans('FETCH_ERROR'); ?></p>');
            });
            return false;
        }


        function unlink_asset_child() {
            
            var loading = $(".loading");
            $(document).ajaxStart(function() {
                loading.show();
            });
            $(document).ajaxStop(function() {
                loading.hide();
            });
            $.ajax({
                url: 'unlink_asset_child_process.php',
                method: 'POST',
                data: {
                    'parent_id': $('#parent_id').val(),
                    'child_id': $('#child_id').val(),
                    'child_new_department': $('#child_new_department').val(),
                    'remove_specification': ($('#remove_specification').is(':checked'))
                },
                dataType: 'json',

            }).done(function(data) {

                if (!data.success) {
                    $('#divResultUnlinkAsset').html(data.message);

                    if (data.field_id != "") {
                        $('#' + data.field_id).focus().addClass('is-invalid');
                    }
                } else {

                    var url = '<?= htmlspecialchars($_SERVER['PHP_SELF'], ENT_QUOTES, 'UTF-8') ?>?<?= $_SERVER['QUERY_STRING'] ?>';
                    $(location).prop('href', url);
                    return false;
                }

            }).fail(function() {
                $('#divError').html('<p class="text-danger text-center"><?= trans('FETCH_ERROR'); ?></p>');
            });
            return false;
        }


        function unlink_asset_user() {
            
            var loading = $(".loading");
            $(document).ajaxStart(function() {
                loading.show();
            });
            $(document).ajaxStop(function() {
                loading.hide();
            });
            $.ajax({
                url: '../../admin/geral/unlink_asset_user_process.php',
                method: 'POST',
                data: {
                    'asset_id': $('#asset_id').val(),
                    'asset_new_department': $('#asset_new_department').val(),
                    'action': 'unlink_user'
                },
                dataType: 'json',

            }).done(function(data) {

                if (!data.success) {
                    $('#divResultUnlinkUser').html(data.message);

                    if (data.field_id != "") {
                        $('#' + data.field_id).focus().addClass('is-invalid');
                    }
                } else {

                    var url = '<?= htmlspecialchars($_SERVER['PHP_SELF'], ENT_QUOTES, 'UTF-8') ?>?<?= $_SERVER['QUERY_STRING'] ?>';
                    $(location).prop('href', url);
                    return false;
                }

            }).fail(function() {
                $('#divError').html('<p class="text-danger text-center"><?= trans('FETCH_ERROR'); ?></p>');
            });
            return false;
        }


        /* Chama o modal para informar o novo departamento do ativo filho */
        function define_new_department(assetId) {
            $.ajax({
                url: 'child_new_department.php',
                method: 'POST',
                data: {
                    'child_id': assetId,
                },
                dataType: 'json',

            }).done(function(data) {

                $('#info_child_to_unlink').html(data.asset_type + '&nbsp;' + data.manufacturer + '&nbsp;' + data.model + '&nbsp;<span class="badge badge-info"><i class="fas fa-tag"></i>' + data.tag + '</span>');
                $('#child_id').val(assetId);
                $('#modalUnlinkAsset').modal();
            }).fail(function() {
                $('#divError').html('<p class="text-danger text-center"><?= trans('FETCH_ERROR'); ?></p>');
            });
            return false;
        }


        /* Chama o modal para informar o novo departamento do ativo filho */
        function getLocatorInfo(assetId) {
            $.ajax({
                url: './get_locator_info.php',
                method: 'POST',
                data: {
                    'asset_id': assetId,
                },
                dataType: 'json',

            }).done(function(data) {

                $('#info_user_to_unlink').html(data.user_name + '&nbsp;-&nbsp;' + data.user_client + '&nbsp;-&nbsp;' + data.user_department);
                $('#user_id').val(data.user_id);
                $('#modalUnlinkUser').modal();
            }).fail(function() {
                $('#divError').html('<p class="text-danger text-center"><?= trans('FETCH_ERROR'); ?></p>');
            });
            return false;
        }


        function confirmDeleteModal(id) {
			$('#deleteModal').modal();
			$('#deleteButton').html('<a class="btn btn-danger" onclick="deleteData(' + id + ')"><?= trans('REMOVE'); ?></a>');
		}

		function deleteData(id) {

			var loading = $(".loading");
			$(document).ajaxStart(function() {
				loading.show();
			});
			$(document).ajaxStop(function() {
				loading.hide();
			});

			$.ajax({
				url: './assets_process.php',
				method: 'POST',
				data: {
					cod: id,
					action: 'delete',
                    csrf: $('#csrf').val(),
                    csrf_session_key: $('#csrf_session_key').val()
				},
				dataType: 'json',
			}).done(function(response) {
				
                if (!response.success) {
                    $('#deleteModal').modal('hide');
                    $('#divResult').html(response.message);
                } else {

                    /* Pegando as informações do iframe - caso seja */
                    let iframe = window.parent.document.getElementsByTagName("iframe")[0];

                    if (window.location !== window.parent.location && iframe.id != 'iframeMain') {
                        /* Iframe que não é o principal: a partir da janela parent, fechar o iframe e a modal e recarregar o parent location */
                        
                        if (typeof window.parent.closeIframeModal === 'function') {
                            window.parent.closeIframeModal();
                        }

                        if (typeof window.parent.agroup === 'function') {
                            window.parent.agroup();
                        }

                        return;
                    } else if (isPopup()) {

                        if (typeof window.opener.submitSearch === 'function') {
                            window.opener.submitSearch();
                        } else {
                            window.opener.location.reload();
                        }

                        window.close();
                        return;
                    } else {

                        /* Janela padrão dentro do iframe principal: iframeMain */
                        /* Volta para a tela anterior */
                        window.history.back();
                    }
                    redirect('./assets_tree.php')

                    return;
                }
                
				return false;
			});
			return false;
			// $('#deleteModal').modal('hide'); // now close modal
		}


        function loadUserInfo (userId = ''){
			
            if (userId == ''){
                userId = $('#requester').val();
            }
            
            var loading = $(".loading");
			$(document).ajaxStart(function() {
				loading.show();
			});
			$(document).ajaxStop(function() {
				loading.hide();
			});

			$.ajax({
				url: '../../ocomon/geral/get_userinfo.php',
				method: 'POST',
                dataType: 'json',
				data: {
					user: userId,
				},
			}).done(function(response) {

                let html = response.html;
				$('#user_info').empty().html(html);
				return true;
			});
		}


        function loadPageInModal(page) {
            $("#divModalEquipment").load(page);
            $('#modalEquipment').modal();
        }

        function getTickets(unit, tag) {
            if (!unit || !tag) {
                console.error("Unidade e Tag são obrigatórios.");
                return false;
            }
            // Resolve o caminho '../../ocomon/geral/...' de forma segura
            let url = new URL('../../ocomon/geral/get_tickets_by_unit_and_tag.php', window.location.href);
            
            // Adiciona os parâmetros de forma limpa e sanitizada
            url.searchParams.append('unit', unit);
            url.searchParams.append('tag', tag);
                
            $("#ticketsInfo").attr('src', url.href);
            $('#modalEquipment').modal();
            
            return false;
        }

        function popup_alerta(pagina) { //Exibe uma janela popUP
            x = window.open(pagina, '_blank', 'dependent=yes,width=700,height=470,scrollbars=yes,statusbar=no,resizable=yes');
            x.moveTo(window.parent.screenX + 50, window.parent.screenY + 50);
            return false
        }

        function popup_wide(pagina) { //Exibe uma janela popUP
            x = window.open(pagina, '_blank', 'dependent=yes,width=1024,height=768,scrollbars=yes,statusbar=no,resizable=yes');
            x.moveTo(window.parent.screenX + 50, window.parent.screenY + 50);
            return false
        }

        function loadInPopup(pageBase, params) {

            // if (!/^[a-zA-Z0-9_-]+$/.test(pageBase)) {
            //     console.error("Página base inválida. " + pageBase);
            //     return;
            // }

            // O URLSearchParams analisa e normaliza a string de forma segura
            let safeParams = new URLSearchParams(params);
            let url = pageBase + '.php?' + safeParams.toString();

			x = window.open(url, '', 'dependent=yes,width=800,scrollbars=yes,statusbar=no,resizable=yes');
			x.moveTo(window.parent.screenX + 100, window.parent.screenY + 100);
		}
    </script>
</body>

</html>
