<?php 
require_once  __DIR__ . "/" . "../safe_session.php";

	require_once (__DIR__ . "/../include_basics_only.php");
	require_once __DIR__ . "/" . "../classes/ConnectPDO.php";
	use includes\classes\ConnectPDO;


	if (!isset($_SESSION['s_logado']) || $_SESSION['s_logado'] != 1) {
		exit;
	}
    $conn = ConnectPDO::getInstance();

    /**
     * Checar se o usuário logado pode acessar o arquivo
     * - Apenas o usuário com o mesmo user_id ou administrador do sistema podem acessar
     * - Ver se pode-se permitir acesso também pelo gerente da área do usuário proprietário do arquivo
     */

    $isAdmin = (isset($_SESSION['s_nivel']) && $_SESSION['s_nivel'] == 1 ? true : false);


    $data = [];
    $data['file_id'] = (isset($_GET['file_id']) && !empty($_GET['file_id']) ? (int)$_GET['file_id'] : '');
    $data['user_id'] = (isset($_GET['user_id']) && !empty($_GET['user_id']) ? (int)$_GET['user_id'] : '');


    if (empty($data['user_id']) || empty($data['file_id'])) {
        echo trans('MSG_ERR_GET_DATA');
        return;
    }

    $userInfo = getUserInfo($conn, $data['user_id']);
    if (empty($userInfo)) {
        $data['success'] = false;
        echo json_encode([]);
        return false;
    }
    
    $isAreaAdmin = false;
    if (isset($_SESSION['s_uid'])) {
        $managebleAreas = getManagedAreasByUser($conn, $_SESSION['s_uid']);
    
        if (!empty($managebleAreas)) {
            $managebleAreas = array_column($managebleAreas, 'sis_id');
            $isAreaAdmin = in_array($userInfo['area_id'], $managebleAreas);
        } else {
            $isAreaAdmin = false;
        }
    }


	$terms = ($isAdmin || $isAreaAdmin ? '' : ' AND user_id = ' . $_SESSION['s_uid']);


	if (!empty($data['file_id'])) {

		$query = "SELECT 
                    file, 
                    file_name, 
                    mime_type,
                    file_size
                FROM 
                    users_x_files 
                WHERE 
                    id = {$data['file_id']} 
                    {$terms}
                    ";
		try {
			$result = $conn->query($query);
            $row = $result->fetch();

            header("Content-length: " . $row['file_size']);
            header("Content-type: " . $row['mime_type']);
            header("Content-Disposition: attachment; filename=" . $row['file_name']);
            echo $row['file'];
		}
		catch (\Exception $e) {
			echo trans('MSG_ERR_GET_DATA');
            echo "<br>Retorno: " . $e->getMessage();
			return;
		}
        return;
	}
?>
