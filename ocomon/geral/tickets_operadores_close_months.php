<?php
require_once  __DIR__ . "/" . "../../includes/safe_session.php";
require_once (__DIR__ . "/" . "../../includes/classes/ConnectPDO.php");
use includes\classes\ConnectPDO;
header('Content-Type: application/json; charset=utf-8');
if ($_SESSION['s_logado'] != 1 || ($_SESSION['s_nivel'] != 1 && $_SESSION['s_nivel'] != 2)) {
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

$isAdmin = $_SESSION['s_nivel'] == 1;
$aliasAreasFilter = ($_SESSION['requester_areas'] ? "ua.AREA" : "o.sistema");
$filtered_areas = $_SESSION['dash_filter_areas'];
$filtered_clients = $_SESSION['dash_filter_clients'];

$qry_filter_areas = "";

$placeholdersAreas = "";
$meses = [];
$areasDados = [];
$operadorDados = [];

$paramsValues = [];
$clientValues = [];
$areasValues = [];
$uareasValues = [];
$clientValues = (!empty($filtered_clients) ? explode(',' , $filtered_clients) : []);
$placeholdersClients = createPlaceholders($clientValues);

/* Controle para limitar os resultados com base nos clientes selecionados */
$qry_filter_clients = "";
if (!empty($filtered_clients)) {
    $qry_filter_clients = " AND o.client IN ({$placeholdersClients}) ";
}


/* Filtro de seleção a partir das áreas */
if (empty($filtered_areas)) {
    if ($isAdmin) {
        $qry_filter_areas = "";
    } else {
        $areasValues = (!empty($_SESSION['s_uareas']) ? explode(',' , $_SESSION['s_uareas']) : []);
        $placeholdersAreas = createPlaceholders($areasValues);
        $qry_filter_areas = " AND ({$aliasAreasFilter} IN ({$placeholdersAreas}) OR {$aliasAreasFilter} = '-1')";
    }
} else {
    $areasValues = explode(',' , $filtered_areas);
    $placeholdersAreas = createPlaceholders($areasValues);

    $qry_filter_areas = " AND (" . $aliasAreasFilter . " IN ({$placeholdersAreas}))";
}


$dates = [];
$datesBegin = [];
$datesEnd = [];
$months = [];
$operadores = [];
$data = [];

// Meses anteriores
$dates = getMonthRangesUpToNOw('P3M');
$datesBegin = $dates['ini'];
$datesEnd = $dates['end'];
$months = $dates['mLabel'];


try {
    /* PRIMEIRO BUSCO OS OPERADORES ENVOLVIDOS NA CONSULTA */
    if ($_SESSION['requester_areas']) {
        
        $sql = "SELECT user_id, nome FROM usuarios WHERE nivel < 4 AND AREA IN ({$placeholdersAreas}) ORDER BY nome";
        $blockparams = $areasValues;
        if ($isAdmin) {
            $sql = "SELECT user_id, nome FROM usuarios WHERE nivel < 4 ORDER BY nome";
            $blockparams = [];
        }
        
    } else {
        $sql = "SELECT user_id, nome FROM usuarios WHERE nivel < 3 AND AREA IN ({$placeholdersAreas}) ORDER BY nome";
        $blockparams = $areasValues;
        if ($isAdmin) {
            $sql = "SELECT user_id, nome FROM usuarios WHERE nivel < 3 ORDER BY nome";
            $blockparams = [];
        }
    }

    $result = $conn->prepare($sql);
    $result->execute($blockparams);
    foreach ($result->fetchAll() as $row) {
        $i = 0;
        foreach ($datesBegin as $dateStart) {
            /* Em cada intervalo de tempo busco os totais de cada área */

            $blockEachParams = [];
            $blockEachParams[] = $row['user_id'];
            $blockEachParams[] = $dateStart;
            $blockEachParams[] = $datesEnd[$i];
            $paramsValues = array_merge($blockEachParams, $clientValues, $areasValues);


            if ($_SESSION['requester_areas']) {
                $sqlEach = "SELECT 
                                count(*) AS total, 
                                ua.user_id,
                                ua.nome 
                            FROM 
                                ocorrencias o, usuarios u, usuarios ua, sistemas s 
                            WHERE 
                                u.user_id = o.operador AND 
                                o.aberto_por = ua.user_id AND
                                {$aliasAreasFilter}  = s.sis_id AND 
                                ua.user_id = ? AND 
                                o.data_fechamento >= ? AND 
                                o.data_fechamento <= ? AND 
                                o.data_fechamento IS NOT NULL 
                                {$qry_filter_clients}
                                {$qry_filter_areas}
                            GROUP BY ua.user_id, ua.nome 
                            ";
            } else {
                $sqlEach = "SELECT 
                                count(*) AS total, 
                                u.user_id,
                                u.nome 
                            FROM 
                                ocorrencias o, usuarios u, usuarios ua, sistemas s 
                            WHERE 
                                u.user_id = o.operador AND 
                                o.aberto_por = ua.user_id AND
                                {$aliasAreasFilter}  = s.sis_id AND 
                                u.user_id = ? AND 
                                o.data_fechamento >= ? AND 
                                o.data_fechamento <= ? AND 
                                o.data_fechamento IS NOT NULL 
                                {$qry_filter_clients}
                                {$qry_filter_areas} 
                            GROUP BY u.user_id, u.nome 
                            ";
            }



            $resultEach = $conn->prepare($sqlEach);
            $resultEach->execute($paramsValues);

            if ($resultEach->rowCount()) {
                foreach ($resultEach->fetchAll() as $rowEach) {
                    
                    if ($rowEach['total']){
                        $operadores[$rowEach['user_id']] = $rowEach['nome'];
                        $meses[] = $months[$i];
                        $operadorDados[$rowEach['user_id']][] = intval($rowEach['total']);
                    } else {
                        $operadores[$row['user_id']] = $row['nome'];
                        $operadorDados[$row['user_id']][] = 0;
                        $meses[] = $months[$i];
                    }
                }
            } else {
                $operadores[$row['user_id']] = $row['nome'];
                $operadorDados[$row['user_id']][] = 0;
                $meses[] = $months[$i];
            }
            $i++;
        }
    }

    /* Ajusto os arrays de labels para não ter repetidos */
    $meses = array_unique($meses);


    /* Trecho para remover os operadores que não tiveram registros no período */
    foreach ($operadorDados as $key => $value) {
        if (array_sum($value) == 0) {
            unset($operadores[$key]);
            unset($operadorDados[$key]);
        }
    }


    /* Separo o conteúdo para organizar o JSON */
    $data['operadores'] = $operadores;
    $data['months'] = $meses;
    $data['totais'] = $operadorDados;
    $data['chart_title'] = ($_SESSION['requester_areas'] ? trans('TICKETS_BY_REQUESTER_LAST_MONTHS', '', 1) : trans('TICKETS_BY_TECHNITIAN_LAST_MONTHS', '', 1));

    echo json_encode($data);

} catch (PDOException $e) {
    logDatabaseError($e, __METHOD__);
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    return false;
}
?>