<?php
require_once  __DIR__ . "/" . "../../includes/safe_session.php";
require_once (__DIR__ . "/" . "../../includes/classes/ConnectPDO.php");


use includes\classes\ConnectPDO;
header('Content-Type: application/json; charset=utf-8');
if ($_SESSION['s_logado'] != 1 || ($_SESSION['s_nivel'] > 2)) {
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
$conn = ConnectPDO::getInstance();
$exception = "";

$post = $_POST;

$client = treatArrayKeyValue($post, 'client', 'int');

$params = [];
$terms = "";

if (!empty($client)) {
    $terms .= " AND u.inst_client = ? ";
    $params[] = $client;
}

/* Controle de visão em função das configurações da área da qual o usuário pertence */
if (!empty($_SESSION['s_allowed_units'])) {
    $allowedUnits = explode(',', $_SESSION['s_allowed_units']);
    $placeholderUnits = implode(',', array_fill(0, count($allowedUnits), '?'));
    
    $terms .= " AND u.inst_cod IN ({$placeholderUnits}) ";
    $params = [...$params, ...$allowedUnits];
}
if (!empty($_SESSION['s_allowed_clients'])) {

    $allowedClients = explode(',', $_SESSION['s_allowed_clients']);
    $placeholderClients = implode(',', array_fill(0, count($allowedClients), '?'));
    
    $terms .= " AND u.inst_client IN ({$placeholderClients}) ";
    $params = [...$params, ...$allowedClients];
}



$sql = "SELECT 
            e.comp_cod, cl.nickname AS client, u.inst_nome AS unit, e.comp_inv AS tag,
            e.comp_coment AS comment, e.comp_data_compra AS purchase_date,
            l.local AS department, e.comp_sn AS serial_number, e.comp_nf AS invoice_number, 
            t.tipo_nome AS equipment_type, f.fab_nome as manufacturer, m.marc_nome as model, 
            fo.forn_nome AS supplier,  
            date_add(date_format(e.comp_data_compra, '%Y-%m-%d'), INTERVAL warranty_time.tempo_meses MONTH) AS expiring_date  

        FROM  
            equipamentos e
                LEFT JOIN fornecedores fo on fo.forn_cod = e.comp_fornecedor,
            fabricantes f,  
            tipo_equip t, marcas_comp m, 
            instituicao u
                LEFT JOIN clients cl ON cl.id = u.inst_client,
            localizacao l, 
            tempo_garantia warranty_time  
        WHERE  
            f.fab_cod = e.comp_fab AND
            e.comp_inst = u.inst_cod AND 
            e.comp_local = l.loc_id AND 
            e.comp_garant_meses = warranty_time.tempo_cod AND 
            e.comp_tipo_equip = t.tipo_cod AND 
            e.comp_marca = m.marc_cod AND
            date_add(e.comp_data_compra, INTERVAL warranty_time.tempo_meses MONTH) >= ? AND
            date_add(e.comp_data_compra, INTERVAL warranty_time.tempo_meses MONTH) <= ? 
            {$terms}

        ORDER BY 
            expiring_date, model
    ";

    $params = [...$params, $post['start'], $post['end']];

try {
    $res = $conn->prepare($sql);
    $res->execute($params);
    
    $res->execute();
}
catch (\Exception $e) {
    logDatabaseError($e, __METHOD__);
    echo json_encode([]);
    return;
}



$data = array();

$i = 0;
foreach ($res->fetchAll() AS $row) {

    $data[$i]['id'] = $row['comp_cod'];
    $data[$i]['asset_type'] = $row['equipment_type'] . ' - ' . $row['manufacturer'] . ' - ' . $row['model'];
    // $data[$i]['title'] = $row['equipment_type'];
    $data[$i]['title'] = $data[$i]['asset_type'];
    $data[$i]['client'] = $row['client'] ?? '';
    $data[$i]['unit'] = $row['unit'];
    $data[$i]['tag'] = $row['tag'];
    $data[$i]['serial_number'] = $row['serial_number'] ?? '';
    $data[$i]['purchase_date'] = dateScreen($row['purchase_date'], 1) ?? '';
    $data[$i]['expiring_date'] = dateScreen($row['expiring_date'], 1);
    $data[$i]['comment'] = $row['comment'];
    
    
    $data[$i]['start'] = $row['expiring_date'];
    $data[$i]['departamento'] = $row['department'];
    // $data[$i]['start_date'] = $post['start'];

    $i++;
}

echo json_encode($data);

?>
