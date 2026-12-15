<?php require_once  __DIR__ . "/" . "../../includes/safe_session.php";
/*      Copyright 2026 Flávio Ribeiro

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
/* CSRF PROTECTION */
$receivedToken = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
if (empty($receivedToken) || !hash_equals($_SESSION['csrf_token_ajax'], $receivedToken)) {
    http_response_code(403);
    
    $data = [];
    $data['success'] = false; 
    $data['message'] = message('warning', 'Ooops!', trans('FORM_ALREADY_SENT'), '');

    echo json_encode($data);
    return false;
}
require_once __DIR__ . "/" . "../../includes/classes/ConnectPDO.php";
use includes\classes\AuthNew;
$auth = new AuthNew($_SESSION['s_logado'], $_SESSION['s_nivel'], 1);
use includes\classes\ConnectPDO;

$conn = ConnectPDO::getInstance();

$post = $_POST;
$terms = "";

$cod = treatArrayKeyValue($post, 'cod', 'int');
$action = treatArrayKeyValue($post, 'action');

$areaInfo =[];
if (!empty($cod)) {
    $areaInfo = getAreaInfo($conn, $cod);
}

/* Para áreas que enviam chamados, todas são consideradas (exceto as desabilitadas) */
$sql = "SELECT sis_id, sistema, sis_atende FROM sistemas WHERE sis_status = 1  ";
$sql .= "ORDER BY sistema";

try {
    $res = $conn->prepare($sql);
    $res->execute();
}
catch (\Exception $e) {
    logDatabaseError($e, __METHOD__);
    return false;
}

/* Para manter a compatibilidade com versões antigas */
$table = "areaxarea_abrechamado";
$sqlTest = "SELECT * FROM {$table}";
try {
    $resTestTable = $conn->prepare($sqlTest);
    $resTestTable->execute();
}
catch (\Exception $e) {
    logDatabaseError($e, __METHOD__);
    $table = "areaXarea_abrechamado";
}




/* Se for área de nível somente abertura então não exibo essa seção */
// if ((isset($areaInfo['atende']) && $areaInfo['atende'] == 1) OR empty($cod)) {
    ?>
    
    <div class="h6 w-100 my-4 border-top p-4"><i class="fas fa-angle-double-left text-secondary"></i>&nbsp;<?= trans('RECEIVE_TICKETS_FROM'); ?>:</div>
    <?php
    $noChecked = "checked";
    $yesChecked = "";
    foreach ($res->fetchall() as $row) {
        ?>
        <label class="col-md-2 col-form-label col-form-label-sm text-md-right"><?= $row['sistema']; ?></label>
            <div class="form-group col-md-4">
                <div class="switch-field">
                    <?php
                        /* Recebe chamados das áreas.. */
                        $sqlAreaFrom = "SELECT * FROM {$table} WHERE area = :cod  AND area_abrechamado = :sis_id ";
                        $resAreaFrom = $conn->prepare($sqlAreaFrom);
                        $resAreaFrom->bindParam(':cod', $cod);
                        $resAreaFrom->bindParam(':sis_id', $row['sis_id']);
                        $resAreaFrom->execute();
                        if ($resAreaFrom->rowCount()) {
                            $yesChecked = "checked";
                            $noChecked = "";
                        } else {
                            $yesChecked = "";
                            $noChecked = "checked";
                        }
                    ?>
                    <input class="areaFrom_yes" type="radio" id="areaFrom[<?= $row['sis_id']; ?>]" name="areaFrom[<?= $row['sis_id']; ?>]" value="yes" <?= $yesChecked;  ?> <?= (isset($areaInfo['atende']) && $areaInfo['atende'] == 0 ? 'disabled' : ''); ?>/>
                    <label for="areaFrom[<?= $row['sis_id']; ?>]"><?= trans('YES'); ?></label>
                    <input class="areaFrom_no" type="radio" id="areaFrom_no[<?= $row['sis_id']; ?>]" name="areaFrom[<?= $row['sis_id']; ?>]" value="no" <?= $noChecked; ?> <?= (isset($areaInfo['atende']) && $areaInfo['atende'] == 0 ? 'disabled' : ''); ?>/>
                    <label for="areaFrom_no[<?= $row['sis_id']; ?>]"><?= trans('NOT'); ?></label>
                </div>
            </div>
        <?php
    }


/* Para áreas que recebem chamados, apenas áreas que prestam atendimento e estão ativas são consideradas */
$sql = "SELECT sis_id, sistema FROM sistemas WHERE sis_status = 1 AND sis_atende = 1 ";
$sql .= "ORDER BY sistema";

try {
    $res = $conn->prepare($sql);
    $res->execute();
}
catch (\Exception $e) {
    logDatabaseError($e, __METHOD__);
    return false;
}

?>
<div class="h6 w-100 my-4 border-top p-4"><i class="fas fa-angle-double-right text-secondary"></i>&nbsp;<?= trans('OPEN_TICKETS_TO'); ?>:</div>
<?php
$noChecked = "checked";
$yesChecked = "";


if ($action == "new") {
?>
    <label class="col-md-2 col-form-label col-form-label-sm text-md-right new-label" id="new_label"><?= trans('PLACEHOLDER_AREA_NAME'); ?></label>
    <div class="form-group col-md-4">
        <div class="switch-field container-switch"> 
            <input type="radio" id="areaToOwnArea" name="areaToOwnArea" value="yes" checked/>
            <label for="areaToOwnArea"><?= trans('YES'); ?></label>
            <input type="radio" id="areaToOwnArea_no" name="areaToOwnArea" value="no"  />
            <label for="areaToOwnArea_no"><?= trans('NOT'); ?></label>
            <div class="switch-next-checkbox">
                <input type="checkbox" class="" name="default_areaOwnArea" id="default_areaOwnArea" checked disabled /> <!-- readonly -->
                <small><?= trans('COL_DEFAULT'); ?></small>
            </div>
        </div>
    </div>
<?php
} else {
    ?>
        <input type="hidden" class="new-label" name="new_label" id="new_label" />
    <?php
}

foreach ($res->fetchall() as $row) {
    ?>
    <label class="col-md-2 col-form-label col-form-label-sm text-md-right"><?= $row['sistema']; ?></label>
        <div class="form-group col-md-4">
            <div class="switch-field container-switch"> <!-- container-switch -->
                <?php
                    /* Abre chamados para as áreas.. */
                    $sqlAreaTo = "SELECT * FROM {$table} WHERE area = :sis_id  AND area_abrechamado = :cod ";
                    $resAreaTo = $conn->prepare($sqlAreaTo);
                    $resAreaTo->bindParam(':cod', $cod);
                    $resAreaTo->bindParam(':sis_id', $row['sis_id']);
                    $resAreaTo->execute();

                    
                    $defaultChecked = "";
                    $disableDefaultCheck = "";
                    if ($resAreaTo->rowCount()) {
                        $yesChecked = "checked";
                        $noChecked = "";

                        $rowAreaTo = $resAreaTo->fetch();
                        if ($rowAreaTo['default_receiver']) {
                            $defaultChecked = "checked";
                            $disableDefaultCheck = " disabled"; /* readonly */
                        }

                    } else {
                        $yesChecked = "";
                        $noChecked = "checked";
                        $disableDefaultCheck = " disabled"; /* readonly */
                    }


                    $classRadio = ($cod == $row['sis_id'] ? 'class="radio-own-area"' : '');
                    $classRadioNo = ($cod == $row['sis_id'] ? 'class="radio-no-own-area"' : '');
                    $classCheckbox = ($cod == $row['sis_id'] ? 'class="checkbox-own-area"' : '');

                ?>
                <input type="radio" <?= $classRadio; ?> id="areaTo[<?= $row['sis_id']; ?>]" name="areaTo[<?= $row['sis_id']; ?>]" value="yes" <?= $yesChecked; ?>/>
                <label for="areaTo[<?= $row['sis_id']; ?>]"><?= trans('YES'); ?></label>
                <input type="radio" <?= $classRadioNo; ?> id="areaTo_no[<?= $row['sis_id']; ?>]" name="areaTo[<?= $row['sis_id']; ?>]" value="no" <?= $noChecked; ?> />
                <label for="areaTo_no[<?= $row['sis_id']; ?>]"><?= trans('NOT'); ?></label>
                <div class="switch-next-checkbox">
                    <input type="checkbox" <?= $classCheckbox; ?> name="default_area[<?= $row['sis_id']; ?>]" id="default_area[<?= $row['sis_id']; ?>]" <?= $defaultChecked; ?> <?= $disableDefaultCheck; ?> data-toggle="popover" data-placement="top" data-trigger="hover" data-content="<?= trans('HELPER_DEFAULT_AREA_TO'); ?>" >
                    <small><?= trans('COL_DEFAULT'); ?></small>
                </div>
            </div>
        </div>
    <?php
}



// echo json_encode($data);