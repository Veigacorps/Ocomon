<?php
require_once  __DIR__ . "/" . "../../includes/safe_session.php";
require_once (__DIR__ . "/" . "../../includes/classes/ConnectPDO.php");
use includes\classes\ConnectPDO;
header('Content-Type: application/json; charset=utf-8');
if ($_SESSION['s_logado'] != 1 || ($_SESSION['s_nivel'] > 2)) {
    return;
}

$conn = ConnectPDO::getInstance();

$post = $_POST;
$data = array();


$categories = getAssetsCategories($conn);

$data = $categories;


echo json_encode($data);

?>
