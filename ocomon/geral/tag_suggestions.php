<?php
require_once  __DIR__ . "/" . "../../includes/safe_session.php";
require_once (__DIR__ . "/" . "../../includes/classes/ConnectPDO.php");
use includes\classes\ConnectPDO;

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

$sql = "SELECT tag_name FROM input_tags ORDER BY tag_name";
$sql = $conn->prepare($sql);
$sql->execute();

$data = array();
$result = "";
$suggestions = [];

foreach ($sql->fetchAll() as $row) {
	$suggestions[] = $row['tag_name'];
}
$data = [];

if($_SERVER['REQUEST_METHOD'] == 'POST')
{
	foreach($suggestions as $suggestion)
	{
		if(strpos(strtolower($suggestion), strtolower($_POST['term'])) !== false)
		{
			$data[] = $suggestion;	
		}
	}
}
else
{
	foreach($suggestions as $suggestion)
	{
		if(strpos(strtolower($suggestion), strtolower($_GET['term'])) !== false)
		{
			$data[] = $suggestion;	
		}
	}	
}

header('Content-Type: application/json');
echo json_encode(['suggestions' => $data]);
