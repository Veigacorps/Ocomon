<?php

/*                        Copyright 2026 Flávio Ribeiro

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
 */require_once  __DIR__ . "/" . "../../includes/safe_session.php";
header('Content-Type: application/json; charset=utf-8');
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


$areaAdmin = 0;
if (isset($_SESSION['s_area_admin']) && $_SESSION['s_area_admin'] == '1') {
    $areaAdmin = 1;
}

if (!$areaAdmin) {
$auth = new AuthNew($_SESSION['s_logado'], $_SESSION['s_nivel'], 1);
}

use includes\classes\ConnectPDO;

$conn = ConnectPDO::getInstance();

$requestData = $_POST;
$terms = "";

$searchStatusTermOptions = [
    '1' => trans('NO_ASSETS_LINKED'),
    '2' => trans('WITH_ASSETS_LINKED'),
    '3' => trans('TERM_OUTDATED'),
    '4' => trans('TERM_SIGNED'),
    '5' => trans('SIGNING_PENDING'),
];

$termsIndexes = [
    '' => "",
    '1' => " AND (utp.user_id IS NULL OR utp.user_id = 0) ",
    '2' => " AND utp.user_id IS NOT NULL ",
    '3' => " AND is_term_updated = 0 AND utp.user_id IS NOT NULL ",
    '4' => " AND is_term_signed = 1 ",
    '5' => " AND is_term_signed = 0 AND is_term_updated = 1 AND utp.user_id IS NOT NULL "
];

$terms = $termsIndexes[$requestData['term_status']];

$columns = array(
    0 => 'nome',
    1 => 'login',
    2 => 'nickname',
    3 => 'user_admin',
    4 => 'sistema',
    5 => 'email',
    6 => 'nivel_nome',
    7 => 'last_logon',
    8 => 'user_id',
    9 => 'user_id'
);

$start  = isset($requestData['start'])  ? (int)$requestData['start']  : 0;
$length = isset($requestData['length']) ? (int)$requestData['length'] : 10;

// 3. Validação de Ordenação (Whitelist)
$orderColumnIndex = $requestData['order'][0]['column'] ?? 1;
$datatablesOrder  = $columns[$orderColumnIndex] ?? 'login'; // Default seguro
$datatablesOrderDir = (isset($requestData['order'][0]['dir']) && strtolower($requestData['order'][0]['dir']) === 'asc') ? 'ASC' : 'DESC';


$areasIN = [];
if ($areaAdmin && $_SESSION['s_nivel'] != 1) {

    $userManageableAreas = getManagedAreasByUser($conn, $_SESSION['s_uid']);
    $csvAreas = "";
    foreach ($userManageableAreas as $mArea) {
        if (strlen((string)$csvAreas) > 0) 
            $csvAreas .= ',';
        $csvAreas .= $mArea['sis_id'];
        $areasIN[] = $mArea['sis_id'];
    }
    $placeholdersAreasIN = implode(',', array_fill(0, count($areasIN), '?'));

    $terms .= " AND s.sis_id IN ({$placeholdersAreasIN}) ";
}


// getting total number records without any search
$sql = "SELECT u.*, n.*,s.*, cl.*, 
            utp.user_id as has_assets, utp.is_term_updated, utp.is_term_signed, utp.signed_at
        FROM usuarios u 
        LEFT JOIN sistemas as s on u.AREA = s.sis_id 
        LEFT JOIN nivel as n on n.nivel_cod = u.nivel
        LEFT JOIN clients as cl on cl.id = u.user_client
        LEFT JOIN users_terms_pivot as utp on utp.user_id = u.user_id

        WHERE 
            u.user_id > 0 
            {$terms};
";

$params = $areasIN;

$sqlResult = $conn->prepare($sql);
$sqlResult->execute($params);
$totalData = $sqlResult->rowCount();
$totalFiltered = $totalData;  // when there is no search parameter then total number rows = total number filtered rows.

$sql = "SELECT u.*, n.*,s.*, cl.*, 
            utp.user_id as has_assets, utp.is_term_updated, utp.is_term_signed, utp.signed_at
		FROM usuarios u 
		LEFT JOIN sistemas as s on u.AREA = s.sis_id 
		LEFT JOIN nivel as n on n.nivel_cod = u.nivel 
        LEFT JOIN clients as cl on cl.id = u.user_client
        LEFT JOIN users_terms_pivot as utp on utp.user_id = u.user_id
";

$sql.=" WHERE u.user_id > 0 {$terms} ";

$searchTerm = null;
$placeholdersSearchValues = [];
if (!empty($requestData['search']['value']) ) {   // if there is a search parameter, $requestData['search']['value'] contains search parameter

    $searchTerm = '%' .noHtml($requestData['search']['value'] ). '%';

    $sql.=" AND ( nome LIKE ? ";  
	$sql.=" OR nickname LIKE ? ";
	$sql.=" OR nickname LIKE ? ";
	$sql.=" OR login LIKE ? ";
	$sql.=" OR sistema LIKE ? ";
	$sql.=" OR nivel_nome LIKE ? ";
	$sql.=" OR email LIKE ? )";

    $placeholdersSearchValues = [$searchTerm, $searchTerm, $searchTerm, $searchTerm, $searchTerm, $searchTerm, $searchTerm];
}

if ($searchTerm) {
    $resFilter = $conn->prepare($sql);
    
    $params = array_merge($params, $placeholdersSearchValues);
    $params = array_filter($params);
    $resFilter->execute($params);
    $totalFiltered = $resFilter->rowCount();
}

// 4. Adição Segura de Order e Limit
// Como $datatablesOrder vem da nossa Whitelist e $start/$length são (int), é seguro concatenar
$sql .= " ORDER BY {$datatablesOrder} {$datatablesOrderDir} LIMIT {$start}, {$length}";

$sqlResult = $conn->prepare($sql);
$sqlResult->execute($params);

$data = array();
foreach ($sqlResult->fetchall() as $row) {

    $area_admin = ($row['user_admin'] ? '<span class="text-success"><i class="fas fa-check"></i></span>' : '');

    $areasManaged = getManagedAreasByUser($conn, $row['user_id']);
    $areasManagedNames = '';

    if (!empty($areasManaged)) {
        foreach ($areasManaged as $areaM) {
            $areasManagedNames .= '<li class="area_admins">' . $areaM['sistema'] ?? '' . '</li>';
        }
    } else {
        $areasManagedNames = '<span class="text-danger"><i class="fas fa-ban"></i></span>';
    }
    
    
	$nestedData=array(); 

	$nestedData[] = $row['nome'];
    $nestedData[] = $row['login'];
    $nestedData[] = $row['nickname'];
    $nestedData[] = $areasManagedNames;
    $nestedData[] = $row['sistema'];
    $nestedData[] = $row['email'];
    $nestedData[] = $row['nivel_nome'];
    $nestedData[] = dateScreen($row['last_logon']);

    $nestedData[] = "<td class='line'>
                        <button type='button' 
                                class='btn btn-secondary btn-sm btn-edit' 
                                data-id=". $row['user_id'] .">
                            ". trans('BT_EDIT') ."
                        </button>
                    </td>";
    
    $nestedData[] = "<td class='line'>
                        <button type='button' 
                                class='btn btn-danger btn-sm btn-confirm-delete' 
                                data-id=". $row['user_id'] .">
                            " .trans('REMOVE') ."
                        </button>
                    </td>";
	$data[] = $nestedData;
}


$json_data = array(
    "draw"            => intval( $requestData['draw'] ),   // for every request/draw by clientside , they send a number as a parameter, when they recieve a response/data they first check the draw number, so we are sending same number in draw. 
    "recordsTotal"    => intval( $totalData ),  // total number of records
    "recordsFiltered" => intval( $totalFiltered ), // total number of records after searching, if there is no searching then totalFiltered = totalData
    "data"            => $data   // total data array
    );

echo json_encode($json_data);  // send data as json format

?>