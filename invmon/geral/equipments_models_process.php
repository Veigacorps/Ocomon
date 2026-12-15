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

use includes\classes\ConnectPDO;

$conn = ConnectPDO::getInstance();

use includes\classes\AuthNew;
$auth = new AuthNew($_SESSION['s_logado'], $_SESSION['s_nivel'], 2, null, 'OR', 2);

$post = $_POST;

$config = getConfig($conn);

$recordFile = [];
$erro = false;
$exception = "";
$screenNotification = "";
$data = [];
$data['success'] = true;
$data['message'] = "";
$data['cod'] = (isset($post['cod']) ? intval($post['cod']) : "");
$data['numero'] = (isset($post['numero']) ? intval($post['numero']) : "");
$data['action'] = $post['action'];
$data['field_id'] = "";
$data['csrf_session_key'] = (isset($post['csrf_session_key']) ? $post['csrf_session_key'] : "");


$data['type'] = (isset($post['type']) ? noHtml($post['type']) : "");
$data['manufacturer'] = (isset($post['manufacturer']) ? noHtml($post['manufacturer']) : "");
$data['model_name'] = (isset($post['model_name']) ? noHtml($post['model_name']) : "");

$data['measure_type'] = (isset($post['measure_type']) && !empty(array_filter($post['measure_type'], function($v) { return !empty($v); })) ? array_map('noHtml', $post['measure_type']) : []);
$data['measure_unit'] = (isset($post['measure_unit']) && !empty(array_filter($post['measure_unit'], function($v) { return !empty($v); })) ? array_map('noHtml', $post['measure_unit']) : []);
$data['measure_value'] = (isset($post['measure_value']) && !empty(array_filter($post['measure_value'], function($v) { return !empty($v); })) ? array_map('noHtml', $post['measure_value']) : []);


$data['spec_id'] = (isset($post['spec_id']) ? $post['spec_id'] : []);
$data['measure_type_update'] = (isset($post['measure_type_update']) && !empty(array_filter($post['measure_type_update'], function($v) { return !empty($v); })) ? array_map('noHtml', $post['measure_type_update']) : []);
$data['measure_unit_update'] = (isset($post['measure_unit_update']) && !empty(array_filter($post['measure_unit_update'], function($v) { return !empty($v); })) ? array_map('noHtml', $post['measure_unit_update']) : []);
$data['measure_value_update'] = (isset($post['measure_value_update']) && !empty(array_filter($post['measure_value_update'], function($v) { return !empty($v); })) ? array_map('noHtml', $post['measure_value_update']) : []);
$data['deleteSpec'] = (isset($post['deleteSpec']) ? $post['deleteSpec'] : []);

$data['total_files_to_deal'] = (isset($post['cont']) ? noHtml($post['cont']) : 0);



/* Checagem de preenchimento dos campos obrigatórios*/
if ($data['action'] == "new" || $data['action'] == "edit") {

    if ($data['type'] == "") {
        $data['success'] = false; 
        $data['field_id'] = "type";
    } elseif ($data['manufacturer'] == "") {
        $data['success'] = false; 
        $data['field_id'] = "manufacturer";
    } elseif ($data['model_name'] == "") {
        $data['success'] = false; 
        $data['field_id'] = "model_name";
    } 

    if ($data['success'] == false) {
        $data['message'] = message('warning', '', trans('MSG_EMPTY_DATA'), '');
        echo json_encode($data);
        return false;
    }

    if (!empty($data['measure_type'])) {
        $i = 0;
        foreach ($data['measure_type'] as $attr) {
            if ($attr != "" && (empty($data['measure_unit'][$i]) || empty($data['measure_value'][$i]))) {
                $data['success'] = false; 
                break;
            } 
            $i++;
        }
    }


    /* action edit */
    if (!empty($data['spec_id'])) {
        $i = 0;
        foreach ($data['spec_id'] as $attr) {
            if ($attr != "" && (empty($data['measure_unit_update'][$i]) || empty($data['measure_value_update'][$i]))) {
                $data['success'] = false; 
                break;
            } 
            $i++;
        }
    }


    if ($data['success'] == false) {
        $data['field_id'] = "measure_type";
        $data['message'] = message('warning', '', trans('MSG_EMPTY_ATTRIBUTE'), '');
        echo json_encode($data);
        return false;
    }

    if (!empty($data['measure_value'])) {
        $i = 0;
        foreach ($data['measure_value'] as $attr) {
            if (!filter_var($attr, FILTER_VALIDATE_FLOAT)) {
                $data['success'] = false; 
                break;
            } 
            $i++;
        }
    }

    if (!empty($data['measure_value_update'])) {
        $i = 0;
        foreach ($data['measure_value_update'] as $attr) {
            if (!filter_var($attr, FILTER_VALIDATE_FLOAT)) {
                $data['success'] = false; 
                break;
            } 
            $i++;
        }
    }

    if ($data['success'] == false) {
        $data['field_id'] = "measure_type";
        $data['message'] = message('warning', '', trans('MSG_ERROR_WRONG_FORMATTED'), '');
        echo json_encode($data);
        return false;
    }

}


// var_dump($post); exit;

/* Checagens para upload de arquivos - vale para todos os actions */
$totalFiles = ($_FILES ? count($_FILES['anexo']['name']) : 0);
$filesClean = [];
if ($totalFiles > $config['conf_qtd_max_anexos']) {

    $data['success'] = false; 
    $data['message'] = message('warning', 'Ooops!', 'Too many files','');
    echo json_encode($data);
    return false;
}

$uploadMessage = "";
$emptyFiles = 0;
/* Testa os arquivos enviados para montar os índices do recordFile*/
if ($totalFiles) {
    foreach ($_FILES as $anexo) {
        $file = array();
        for ($i = 0; $i < $totalFiles; $i++) {
            /* fazer o que precisar com cada arquivo */
            /* acessa:  $anexo['name'][$i] $anexo['type'][$i] $anexo['tmp_name'][$i] $anexo['size'][$i]*/
            if (!empty($anexo['name'][$i])) {
                $file['name'] =  $anexo['name'][$i];
                $file['type'] =  $anexo['type'][$i];
                $file['tmp_name'] =  $anexo['tmp_name'][$i];
                $file['error'] =  $anexo['error'][$i];
                $file['size'] =  $anexo['size'][$i];

                $upld = upload('anexo', $config, $config['conf_upld_file_types'], $file);
                if ($upld == "OK") {
                    $recordFile[$i] = true;
                    $filesClean[] = $file;
                } else {
                    $recordFile[$i] = false;
                    $uploadMessage .= $upld;
                }
            } else {
                $emptyFiles++;
            }
        } 
    }
    $totalFiles -= $emptyFiles;
    
    if (strlen((string)$uploadMessage) > 0) {
        $data['success'] = false; 
        $data['field_id'] = "idInputFile";
        $data['message'] = message('warning', 'Ooops!', $uploadMessage, '');
        echo json_encode($data);
        return false;                
    }
}


/* Processamento */
if ($data['action'] == "new") {

    $sql = "SELECT * FROM marcas_comp WHERE marc_manufacturer = :manufacturer AND marc_nome = :model_name ";
    $res = $conn->prepare($sql);
    $res->execute(array(':manufacturer' => $data['manufacturer'], ':model_name' => $data['model_name']));
    if ($res->rowCount()) {
        $data['success'] = false; 
        $data['field_id'] = "model_name";
        $data['message'] = message('warning', '', trans('MSG_RECORD_EXISTS'), '');
        echo json_encode($data);
        return false;
    }

    /* Verificação de CSRF */
    if (!csrf_verify($post, $data['csrf_session_key'])) {
        $data['success'] = false; 
        $data['message'] = message('warning', 'Ooops!', trans('FORM_ALREADY_SENT'),'');
        echo json_encode($data);
        return false;
    }

	$sql = "INSERT INTO marcas_comp 
        (
            marc_nome, marc_tipo, marc_manufacturer
        )
		VALUES 
        (
            :model_name, :type, :manufacturer
        )";
		
    try {
        $res = $conn->prepare($sql);
        $res->bindParam(':model_name', $data['model_name'], \PDO::PARAM_STR);
        $res->bindParam(':type', $data['type'], \PDO::PARAM_INT);
        $res->bindParam(':manufacturer', $data['manufacturer'], \PDO::PARAM_INT);
        $res->execute();
        $data['success'] = true; 
        $data['cod'] = $conn->lastInsertId();


        /* Inserções das características do modelo */
        if (!empty($data['measure_type'])) {
            $i = 0;
            foreach ($data['measure_type'] as $attr) {
                
                if (!empty($attr)) {
                    $sql = "INSERT INTO model_x_specs
                        (
                            model_id, measure_unit_id, spec_value
                        )
                        VALUES
                        (
                            :cod, :measure_unit_id, :measure_value
                        )";
                    try {
                        $res = $conn->prepare($sql);
                        $res->bindParam(':cod', $data['cod'], \PDO::PARAM_INT);
                        $res->bindParam(':measure_unit_id', $data['measure_unit'][$i], \PDO::PARAM_INT);
                        $res->bindParam(':measure_value', $data['measure_value'][$i]);
                        $res->execute();

                    }
                    catch (\Exception $e) {
                        logDatabaseError($e, __METHOD__);
                        $exception .= "<hr>" . $e->getMessage();
                    }
                }

                
                $i++;
            }
            /* Atualização do valor absoluto para cada atributo do modelo */
            setModelSpecsAbsValues($conn, $data['cod']);
        }

        $data['message'] = trans('MSG_SUCCESS_INSERT') . $uploadMessage;

    } catch (\Exception $e) {
        logDatabaseError($e, __METHOD__);
        $data['success'] = false; 
        $data['message'] = trans('MSG_ERR_SAVE_RECORD');
        $_SESSION['flash'] = message('danger', '', $data['message'], '');
        echo json_encode($data);
        return false;
    }

} elseif ($data['action'] == 'edit') {

    $sql = "SELECT * FROM marcas_comp WHERE marc_manufacturer = :manufacturer AND marc_nome = :model_name AND marc_cod <> :cod ";
    $res = $conn->prepare($sql);
    $res->bindParam(':manufacturer', $data['manufacturer'], \PDO::PARAM_INT);
    $res->bindParam(':model_name', $data['model_name'], \PDO::PARAM_STR);
    $res->bindParam(':cod', $data['cod'], \PDO::PARAM_INT);
    $res->execute();
    if ($res->rowCount()) {
        $data['success'] = false; 
        $data['field_id'] = "model_name";
        $data['message'] = message('warning', '', trans('MSG_RECORD_EXISTS'), '');
        echo json_encode($data);
        return false;
    }

    if (!csrf_verify($post, $data['csrf_session_key'])) {
        $data['success'] = false; 
        $data['message'] = message('warning', 'Ooops!', trans('FORM_ALREADY_SENT'),'');
    
        echo json_encode($data);
        return false;
    }

    $sql = "UPDATE marcas_comp SET 
                marc_nome = :model_name,
                marc_tipo = :type,
                marc_manufacturer = :manufacturer
            WHERE
                marc_cod = :cod";
    try {
        $res = $conn->prepare($sql);
        $res->bindParam(':model_name', $data['model_name'], \PDO::PARAM_STR);
        $res->bindParam(':type', $data['type'], \PDO::PARAM_INT);
        $res->bindParam(':manufacturer', $data['manufacturer'], \PDO::PARAM_INT);
        $res->bindParam(':cod', $data['cod'], \PDO::PARAM_INT);
        $res->execute();

        $data['success'] = true; 

        /* Atualização das características que já existiam */
        if (!empty($data['spec_id'])) {
            $i = 0;
            foreach ($data['spec_id'] as $attr) {
                $sql = "UPDATE model_x_specs SET 
                            measure_unit_id = :measure_unit_update, 
                            spec_value = :measure_value_update
                        WHERE 
                            id = :spec_id";
                try {
                    $res = $conn->prepare($sql);
                    $res->bindParam(':measure_unit_update', $data['measure_unit_update'][$i], \PDO::PARAM_INT);
                    $res->bindParam(':measure_value_update', $data['measure_value_update'][$i]);
                    $res->bindParam(':spec_id', $data['spec_id'][$i], \PDO::PARAM_INT);
                    $res->execute();
                }
                catch (\Exception $e) {
                    logDatabaseError($e, __METHOD__);
                    $exception .= "<hr>" . $e->getMessage();
                }
                $i++;
            }
        }


        /* Se alguma característica for removida */
        if (!empty($data['deleteSpec'])) {
            $i = 0;
            foreach ($data['deleteSpec'] as $attr) {
                $sql = "DELETE FROM model_x_specs WHERE id = :id ";
                try {
                    $res = $conn->prepare($sql);
                    $res->bindParam(':id', $data['deleteSpec'][$i], \PDO::PARAM_INT);
                    $res->execute();
                }
                catch (\Exception $e) {
                    logDatabaseError($e, __METHOD__);
                    $exception .= "<hr>" . $e->getMessage();
                }
                $i++;
            }
        }

        /* Inserções das novas características do modelo */
        if (!empty($data['measure_type'])) {
            $i = 0;
            foreach ($data['measure_type'] as $attr) {
                
                $sql = "INSERT INTO model_x_specs
                        (
                            model_id, measure_unit_id, spec_value
                        )
                        VALUES
                        (
                            :cod, :measure_unit_id, :measure_value
                        )";
                try {
                    $res = $conn->prepare($sql);
                    $res->bindParam(':cod', $data['cod'], \PDO::PARAM_INT);
                    $res->bindParam(':measure_unit_id', $data['measure_unit'][$i], \PDO::PARAM_INT);
                    $res->bindParam(':measure_value', $data['measure_value'][$i]);
                    $res->execute();
                }
                catch (\Exception $e) {
                    logDatabaseError($e, __METHOD__);
                    $exception .= "<hr>" . $e->getMessage();
                }
                $i++;
            }
        }

        /* Atualização do valor absoluto para cada atributo do modelo */
        setModelSpecsAbsValues($conn, $data['cod']);


        $data['message'] = trans('MSG_SUCCESS_EDIT');

    } catch (\Exception $e) {
        logDatabaseError($e, __METHOD__);
        $data['success'] = false; 
        $data['message'] = trans('MSG_ERR_DATA_UPDATE');
        $_SESSION['flash'] = message('danger', 'Ooops!', $data['message'], '');
        echo json_encode($data);
        return false;
    }
} elseif ($data['action'] == 'delete') {


    /* Confere se há impedimentos para excluir o registro */
    $sql = "SELECT * FROM equipamentos WHERE comp_marca = :cod ";
    $res = $conn->prepare($sql);
    $res->bindParam(':cod', $data['cod'], \PDO::PARAM_INT);
    $res->execute();

    if ($res->rowCount()) {
        $data['success'] = false; 
        $data['message'] = trans('MSG_CANT_DEL');
        $_SESSION['flash'] = message('danger', '', $data['message'], '');
        echo json_encode($data);
        return false;
    }

    /* Características cadastradas para o modelo */
    $sql = "SELECT * FROM model_x_specs WHERE model_id = :cod ";
    $res = $conn->prepare($sql);
    $res->bindParam(':cod', $data['cod'], \PDO::PARAM_INT);
    $res->execute();
    if ($res->rowCount()) {
        $data['success'] = false; 
        $data['message'] = trans('MSG_CANT_DEL');
        $_SESSION['flash'] = message('danger', '', $data['message'], '');
        echo json_encode($data);
        return false;
    }

    /* CSRF PROTECTION */
    $headers = getallheaders();
    $receivedToken = $headers['X-CSRF-Token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (empty($receivedToken) || $receivedToken !== $_SESSION['csrf_token_ajax']) {
        $data = [];
        $data['success'] = false; 
        $data['message'] = message('warning', 'Ooops!', trans('FORM_ALREADY_SENT'),'');

        echo json_encode($data);
        return false;
    }

    /* Sem restrições para excluir o registro */
    $sql = "DELETE FROM marcas_comp WHERE marc_cod = :cod";

    try {
        $res = $conn->prepare($sql);
        $res->bindParam(':cod', $data['cod'], \PDO::PARAM_INT);
        $res->execute();
        $data['success'] = true; 
        $data['message'] = trans('OK_DEL');

        /* Remove também os arquivos relacionados na tabela de imagens */
        $sql = "DELETE FROM imagens WHERE img_model = :cod";
        try {
            $res = $conn->prepare($sql);
            $res->bindParam(':cod', $data['cod'], \PDO::PARAM_INT);
            $res->execute();
        }
        catch (\Exception $e) {
            logDatabaseError($e, __METHOD__);
            $exception .= "<hr>" . $e->getMessage();
        }

        $_SESSION['flash'] = message('success', '', $data['message'], '');
        echo json_encode($data);
        return false;
    } catch (\Exception $e) {
        logDatabaseError($e, __METHOD__);
        $exception .= "<hr>" . $e->getMessage() . "<hr>";
        $data['success'] = false; 
        $data['message'] = trans('MSG_ERR_DATA_REMOVE');
        $_SESSION['flash'] = message('danger', '', $data['message'], '');
        echo json_encode($data);
        return false;
    }
}


/* Upload de arquivos - Todos os actions */
foreach ($filesClean as $attach) {
    $fileinput = $attach['tmp_name'];
    $tamanho = getimagesize($fileinput);
    $tamanho2 = filesize($fileinput);

    if (!$tamanho) {
        /* Nâo é imagem */
        unset ($tamanho);
        $tamanho = [];
        $tamanho[0] = null;
        $tamanho[1] = null;
    }

    if (chop($fileinput) != "") {
        
        // Lê o conteúdo binário do arquivo temporário
        // $fileContent = file_get_contents($fileinput);
        // OU: Abre o arquivo como stream de leitura binária
        $fileStream = fopen($fileinput, 'rb');

        $attach['name'] = noSpace($attach['name']);
        $tamanho0 = $tamanho[0];
        $tamanho1 = $tamanho[1];

        $sqlFile = "INSERT INTO imagens (img_nome, img_model, img_tipo, img_bin, img_largura, img_altura, img_size) values 
            ( 
                :attach_name, 
                :cod, 
                :attach_type, 
                :attach_bin, 
                :attach_width, 
                :attach_height, 
                :attach_size 
            )";

        try {
            $res = $conn->prepare($sqlFile);
            $res->bindParam(':attach_name', $attach['name'], \PDO::PARAM_STR);
            $res->bindParam(':cod', $data['cod'], \PDO::PARAM_INT);
            $res->bindParam(':attach_type', $attach['type'], \PDO::PARAM_STR);
            
            //$res->bindParam(':attach_bin', $fileContent, \PDO::PARAM_LOB);
            // OU: O PDO vai ler o stream gradativamente enquanto envia para o banco
            $res->bindParam(':attach_bin', $fileStream, \PDO::PARAM_LOB);

            $res->bindParam(':attach_width', $tamanho0, \PDO::PARAM_INT);
            $res->bindParam(':attach_height', $tamanho1, \PDO::PARAM_INT);
            $res->bindParam(':attach_size', $tamanho2, \PDO::PARAM_INT);
            $res->execute();

            // Limpa a variável da memória (boa prática para arquivos grandes)
            // unset($fileContent); 
            // OU: Fecha o stream após a execução
            fclose($fileStream);
            unlink($fileinput);
        }
        catch (\Exception $e) {
            logDatabaseError($e, __METHOD__);
            $data['message'] = $data['message'] . "<hr>" . trans('MSG_ERR_NOT_ATTACH_FILE');
            $exception .= "<hr>" . $e->getMessage();
        }
    }
    
}
/* Final do upload de arquivos */


//Exclui os anexos marcados - Action edit || close
if ( $data['total_files_to_deal'] > 0 ) {
    for ($j = 1; $j <= $data['total_files_to_deal']; $j++) {
        if (isset($post['delImg'][$j])) {
            $qryDel = "DELETE FROM imagens WHERE img_cod = :delImg ";

            try {
                $res = $conn->prepare($qryDel);
                $res->bindParam(':delImg', $post['delImg'][$j], \PDO::PARAM_INT);
                $res->execute();
            } catch (\Exception $e) {
                logDatabaseError($e, __METHOD__);
                $exception .= "<hr>" . $e->getMessage();
            }
        }
    }
}

$_SESSION['flash'] = message('success', '', $data['message'], '');
echo json_encode($data);
return false;