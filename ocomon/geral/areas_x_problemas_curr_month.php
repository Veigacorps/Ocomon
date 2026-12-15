<?php
require_once  __DIR__ . "/" . "../../includes/safe_session.php";
require_once (__DIR__ . "/" . "../../includes/classes/ConnectPDO.php");
use includes\classes\ConnectPDO;

exit('Desativado');
if ($_SESSION['s_logado'] != 1 || $_SESSION['s_nivel'] != 1) {
    exit;
}

$conn = ConnectPDO::getInstance();


/* 
select count(*) qtd, sistemas.sistema, problemas.problema from ocorrencias, sistemas, problemas 
where ocorrencias.sistema = sistemas.sis_id AND ocorrencias.problema = problemas.prob_id AND ocorrencias.status = 4 
GROUP BY sistemas.sistema, problemas.problema ORDER BY sistemas.sistema, qtd desc, problemas.problema 
*/


$d_ini_completa = date("Y-m-01 00:00:00");
$d_fim_completa = date("Y-m-d H:i:s");
$totalAbertos = 0;
$totalFechados = 0;
$totalCancelados = 0;
$i = 0;
$j = 0;


$data = array();

$query_areas = "SELECT sis_id, sistema FROM sistemas WHERE sis_status not IN (0) AND sis_atende = 1 ORDER by sistema";
$query_areas = $conn->prepare($query_areas);
$query_areas->execute();

foreach ($query_areas->fetchAll(PDO::FETCH_ASSOC) as $row) {
    

    $query_all_problems = "SELECT * FROM problemas ORDER BY problema";
    $query_all_problems = $conn->prepare($query_all_problems);
    $query_all_problems->execute();

    foreach ($query_all_problems->fetchAll(PDO::FETCH_ASSOC) as $row_prob) {

        $query_area_prob = "SELECT s.sistema AS area, p.problema AS problema, count(*) AS quantidade 
                    FROM ocorrencias as o, sistemas as s, problemas as p 
                    WHERE o.sistema = s.sis_id AND o.problema = p.prob_id 
                            AND s.sis_id = :sis_id  
                            AND p.prob_id = :row_prob_prob_id
                    GROUP BY area, problema ORDER BY area, problema";
        $query_area_prob = $conn->prepare($query_area_prob);
        $query_area_prob->bindValue(':sis_id', $row['sis_id']);
        $query_area_prob->bindValue(':row_prob_prob_id', $row_prob['prob_id']);
        $query_area_prob->execute();

        if ($query_area_prob->rowCount()){
            $rowQTD = $query_area_prob->fetch(PDO::FETCH_ASSOC);

            if (!in_array($row['sistema'], $data)) {

                $data[$j]['area'] = $rowQTD['area'];
                $data[$j][$rowQTD['problema']] = (int)$rowQTD['quantidade'];
            } else {

                $data[$j][$rowQTD['problema']] = (int)$rowQTD['quantidade'];
            }
            
        } else {

            $data[$j]['area'] = $row['sistema'];
            $data[$j][$row_prob['problema']] = 0;
            
        }

        

        $j++;
    }



    

    $i++;
}
echo json_encode($data);

?>
