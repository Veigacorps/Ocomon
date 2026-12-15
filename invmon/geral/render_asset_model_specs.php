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

if ($_SESSION['s_nivel'] > 2) {
    exit('Acesso não autorizado!');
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

$html = "";
$exception = "";
$data = [];
$data['success'] = true;


$data['asset_type'] = treatArrayKeyValue($post, 'asset_type', 'int');
$data['asset_manufacturer'] = treatArrayKeyValue($post, 'asset_manufacturer', 'int');
$data['asset_model'] = treatArrayKeyValue($post, 'asset_model', 'int');

if (empty($data['asset_type']) || empty($data['asset_model']) || empty($data['asset_model'])) {
    echo "";
    return;
}

$modelSpecs = getModelSpecs($conn, $data['asset_model']);

$html_msg = '';
$html = "";

if (!empty($modelSpecs)) {
    $data['message'] = trans('MODEL_ATTRIBUTES');
    $html_msg .= '<div class="ml-5">';
    foreach ($modelSpecs as $spec) {
        $html_msg .= '<li class="list_specs">' . $spec['mt_name'] . ': ' . $spec['spec_value'] . '' . $spec['unit_abbrev'] . '</li>';
    }
    $html_msg .= '</div>';
}

if (modelHasSavedSpecs($conn, $data['asset_model'])) {
    $html .= '<div class="w-100"></div>';
    $html .= '<div class="form-group row my-2">';
    $html .= '<label class="col-md-8 col-form-label col-form-label-sm text-md-right" data-toggle="popover" data-placement="top" data-trigger="hover" data-content="' . trans('LOAD_SAVED_SPECS_TO_MODEL') . '">' . firstLetterUp(trans('LOAD_SAVED_SPECS_TO_MODEL')) . '</label>';
    $html .= '<div class="form-group col-md-4 ">';
    $html .= '<div class="switch-field">';

    $yesChecked = "checked";
	$noChecked = "";

    $html .= '<input type="radio" id="load_saved_config" name="load_saved_config" value="yes" ' . $yesChecked . ' />';
    $html .= '<label for="load_saved_config">'. trans('YES') .'</label>';
    $html .= '<input type="radio" id="load_saved_config_no" name="load_saved_config" value="no" '. $noChecked .' />';
    $html .= '<label for="load_saved_config_no">'. trans('NOT') .'</label>';
    $html .= '</div>';
    $html .= '</div>';
    
    $html .= '</div>';

}


if (strlen((string)$html_msg) > 0) {
    echo message('info', $data['message'], $html_msg, '', '', true);
}
if (strlen((string)$html)) {
    echo $html;
}





