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

use includes\classes\ConnectPDO;

$conn = ConnectPDO::getInstance();

$post = $_POST;
$terms = "";

$cod = (isset($post['cod']) ? (int)$post['cod'] : "");

$action = (isset($post['action']) && !empty($post['action']) ? noHtml($post['action']) : "");

$areaAdmin = 0;
if (isset($_SESSION['s_area_admin']) && $_SESSION['s_area_admin'] == '1' && $_SESSION['s_nivel'] != '1') {
    $areaAdmin = 1;
}

$setAdmin = (isset($post['setAdmin']) && $post['setAdmin'] == "true" ? 1 : 0);

$primary_area = (isset($post['primary_area']) ? (int)$post['primary_area'] : "");

if (empty($primary_area) ) {
    return false;
}

if (isset($post['level']) && (($post['level'] == 3) || ($post['level'] == 5))) {
    return false;
}

$terms .= (!empty($primary_area) ? " AND sis_id <> :primary_area " : "");


$sql = "SELECT sis_id, sistema FROM sistemas WHERE sis_atende = 1 AND sis_status = 1 {$terms}";
$sql .= "ORDER BY sistema";

try {
    $res = $conn->prepare($sql);
    if (!empty($primary_area)) {
        $res->bindParam('primary_area', $primary_area);
    }
    $res->execute();
}
catch (\Exception $e) {
    logDatabaseError($e, __METHOD__);
    return false;
}

$uareas = [];
?>
<div class="h6 w-100 my-4 border-top p-4"><?= trans('SECONDARY_AREAS'); ?></div>
<?php
$noChecked = "checked";
$yesChecked = "";
foreach ($res->fetchall() as $row) {
    ?>
    <label class="col-md-2 col-form-label col-form-label-sm text-md-right"><?= $row['sistema']; ?></label>
        <div class="form-group col-md-4 switch-field container-switch">
            
            <?php
            $adminChecked = "";
            if (!empty($cod)) {
                $sqlUarea = "SELECT * FROM usuarios_areas WHERE uarea_uid = :cod AND uarea_sid = :area_id ";
                $resArea = $conn->prepare($sqlUarea);
                $resArea->bindParam(':cod', $cod);
                $resArea->bindParam(':area_id', $row['sis_id']);
                $resArea->execute();
                $rowArea = $resArea->fetch();

                $yesChecked = ($rowArea && $rowArea['uarea_sid'] == $row['sis_id'] ? " checked" : "");
                $noChecked = ($yesChecked == "" ? "checked" : "");

                $sqlAdmin = "SELECT * FROM `users_x_area_admin` WHERE user_id = :cod AND area_id = :area_id ";
                $resAdmin = $conn->prepare($sqlAdmin);
                $resAdmin->bindParam(':cod', $cod);
                $resAdmin->bindParam(':area_id', $row['sis_id']);
                $resAdmin->execute();
                $rowAdmin = $resAdmin->fetch();

                $adminChecked = ($rowAdmin && $rowAdmin['area_id'] == $row['sis_id'] ? " checked" : "");
            }

            $disabled = (!empty($action) && ($action == 'profile' || $action == 'edit') && $_SESSION['s_nivel'] != 1 ? ' disabled' : '');

            $disableAdminCheck = ($setAdmin ? "" : " disabled");

            $enableCheckAdmin = (!empty($yesChecked) && empty($disableAdminCheck) ? "" : " disabled");
            $enableCheckAdmin = (!empty($disabled) ? $disabled : $enableCheckAdmin);

            $classRadio = ($cod == $row['sis_id'] ? 'class="radio-own-area"' : '');
            $classRadioNo = ($cod == $row['sis_id'] ? 'class="radio-no-own-area"' : '');
            $classCheckbox = ($cod == $row['sis_id'] ? 'class="checkbox-own-area"' : '');
            
            ?>
            <input type="radio" id="secondary_area[<?= $row['sis_id']; ?>]" name="secondary_area[<?= $row['sis_id']; ?>]" value="yes" <?= $yesChecked; ?> <?= $disabled; ?>/>
            <label for="secondary_area[<?= $row['sis_id']; ?>]"><?= trans('YES'); ?></label>
            <input type="radio" id="secondary_area_no[<?= $row['sis_id']; ?>]" name="secondary_area[<?= $row['sis_id']; ?>]" value="no" <?= $noChecked; ?> <?= $disabled; ?> />
            <label for="secondary_area_no[<?= $row['sis_id']; ?>]"><?= trans('NOT'); ?></label>
            
            <div class="switch-next-checkbox" data-toggle="popover" data-placement="top" data-trigger="hover" data-content="<?= trans('AREA_MANAGER'); ?>">
                <input type="checkbox" <?= $classCheckbox; ?> name="setAdmin[<?= $row['sis_id']; ?>]" id="setAdmin[<?= $row['sis_id']; ?>]" <?= $adminChecked; ?> <?= $enableCheckAdmin; ?> />
                <span class=" text-secondary" ><i class="fas fa-user-tie"></i></span>
            </div>
        </div>
    <?php
}




// echo json_encode($data);