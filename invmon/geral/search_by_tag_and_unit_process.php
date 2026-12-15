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
// Configura o cabeçalho para retorno JSON
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . "/" . "../../includes/classes/ConnectPDO.php";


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



use includes\classes\ConnectPDO;

$conn = ConnectPDO::getInstance();

use includes\classes\AuthNew;
$auth = new AuthNew($_SESSION['s_logado'], $_SESSION['s_nivel'], 2, null, 'OR', 2);

$post = $_POST;


$config = getConfig($conn);

$exception = "";
$screenNotification = "";
$data = [];
$data['success'] = true;
$data['message'] = "";
$data['field_id'] = "";
$data['url'] = "";


$data['asset_unit'] = treatArrayKeyValue($post, 'asset_unit', 'int');
$data['asset_tag'] = treatArrayKeyValue($post, 'asset_tag');

/* Checagem de preenchimento dos campos obrigatórios*/

if (empty($data['asset_unit'])) {
    $data['success'] = false; 
    $data['field_id'] = "asset_unit";
} elseif (empty($data['asset_tag'])) {
    $data['success'] = false; 
    $data['field_id'] = "asset_tag";
}

if ($data['success'] == false) {
    $fieldId = $data['field_id'];
    $data = [];
    $data['success'] = false; 
    $data['field_id'] = $fieldId;

    $data['message'] = message('warning', '', trans('MSG_EMPTY_DATA'), '');
    echo json_encode($data);
    return false;
}

$sql = "SELECT comp_cod FROM equipamentos 
        WHERE 
            comp_inv = :asset_tag AND 
            comp_inst = :asset_unit ";

$result = $conn->prepare($sql);
$result->bindParam(':asset_tag', $data['asset_tag'], \PDO::PARAM_STR);
$result->bindParam(':asset_unit', $data['asset_unit'], \PDO::PARAM_INT);
$result->execute();

if (!$result->rowCount()) {

    $sql = "SELECT estoq_cod FROM estoque 
            WHERE
                estoq_tag_inv = :asset_tag AND 
                estoq_tag_inst = :asset_unit ";
    
    $result = $conn->prepare($sql);
    $result->bindParam(':asset_tag', $data['asset_tag'], \PDO::PARAM_STR);
    $result->bindParam(':asset_unit', $data['asset_unit'], \PDO::PARAM_INT);
    $result->execute();


    if (!$result->rowCount()) {
        $data = [];
        $data['success'] = false; 
        $data['message'] = message('warning', '', 'Nenhum registro encontrado', '');
        echo json_encode($data);
        return false;
    }

    /* Etiqueta corresponde a componente */
    $data['url'] = 'peripheral_show.php?tag=' . $data['asset_tag'] . '&unit=' . $data['asset_unit'];
    echo json_encode($data);
    return true;
}

$asset_cod = $result->fetch()['comp_cod'];

/* Etiqueta corresponde a equipamento */
// $data['url'] = 'equipment_show.php?tag=' . $data['asset_tag'] . '&unit=' . $data['asset_unit'];
$data['url'] = 'asset_show.php?asset_id=' . $asset_cod;

echo json_encode($data);
return true;

