<?php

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
 */require_once  __DIR__ . "/" . "../../includes/safe_session.php";
header('Content-Type: application/json; charset=utf-8');
if ($_SESSION['s_logado'] != 1 || $_SESSION['s_nivel'] != 1) {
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

$requestData = $_POST;


$columns = array(
    0 => 'utmp_nome',
    1 => 'utmp_login',
    2 => 'utmp_email',
    3 => 'utmp_date'
);
$start  = isset($requestData['start'])  ? (int)$requestData['start']  : 0;
$length = isset($requestData['length']) ? (int)$requestData['length'] : 10;

// 3. Validação de Ordenação (Whitelist)
$orderColumnIndex = $requestData['order'][0]['column'] ?? 1;
$datatablesOrder  = $columns[$orderColumnIndex] ?? 'utmp_login'; // Default seguro
$datatablesOrderDir = (isset($requestData['order'][0]['dir']) && strtolower($requestData['order'][0]['dir']) === 'asc') ? 'ASC' : 'DESC';


// getting total number records without any search
$sql = "SELECT count(*) as total FROM utmp_usuarios";

$sqlResult = $conn->query($sql);
$totalData = $sqlResult->fetchColumn();
$totalFiltered = $totalData;  // when there is no search parameter then total number rows = total number filtered rows.

$sql = "SELECT * FROM utmp_usuarios "; //ORDER BY utmp_date DESC

$terms = "";
$params = [];
$searchTerm = null;
$placeholdersSearchValues = [];
if( !empty($requestData['search']['value']) ) {   // if there is a search parameter, $requestData['search']['value'] contains search parameter

    $searchTerm = '%' .noHtml($requestData['search']['value'] ). '%';

    $sql.=" WHERE ( utmp_nome LIKE ? ";  
	$sql.=" OR utmp_email LIKE ? )";
	
    $placeholdersSearchValues = [$searchTerm, $searchTerm];
}
if ($searchTerm) {
    $resFilter = $conn->prepare($sql);
    
    $params = array_merge($params, $placeholdersSearchValues);
    $params = array_filter($params);
    $resFilter->execute($params);
    $totalFiltered = $resFilter->rowCount();
}

// Como $datatablesOrder vem da nossa Whitelist e $start/$length são (int), é seguro concatenar
$sql .= " ORDER BY {$datatablesOrder} {$datatablesOrderDir} LIMIT {$start}, {$length}";

$sqlResult = $conn->prepare($sql);
$sqlResult->execute($params);

$data = array();
foreach ($sqlResult->fetchall() as $row) {
	$nestedData=array(); 

	$nestedData[] = $row['utmp_nome'];
    $nestedData[] = $row['utmp_login'];
    $nestedData[] = $row['utmp_email'];
    $nestedData[] = dateScreen($row['utmp_date']);
    $nestedData[] = "<button type='button' class='btn btn-success btn-sm' onclick=\"confirmUser('" . $row['utmp_cod'] . "')\">" . trans('BT_OK') . "</button>";
    $nestedData[] = "<button type='button' class='btn btn-danger btn-sm' onclick=\"confirmDeleteModalTmp('" . $row['utmp_cod'] . "')\">" . trans('BT_REMOVE') . "</button>";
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