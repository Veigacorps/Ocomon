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
use includes\classes\AuthNew;
$auth = new AuthNew($_SESSION['s_logado'], $_SESSION['s_nivel'], 1);
use includes\classes\ConnectPDO;

$conn = ConnectPDO::getInstance();

$post = $_POST;


$screenNotification = "";
$exception = "";
$data = [];
$data['success'] = true;
$data['message'] = "";
$data['cod'] = (isset($post['cod']) ? intval($post['cod']) : "");
$data['action'] = $post['action'];
$dataCustom = [];
$fields_ids = [];

$allowedActions = ["new", "edit", "delete"];
if (empty($data['action']) || !in_array($data['action'], $allowedActions)) {
    $data = [];
    $data['success'] = false; 
    $data['message'] = trans('SOME_ERROR_DONT_PROCEED');
    echo json_encode($data);
    return false;
}

$data['field_id'] = "";


$data['client_name'] = (isset($post['client_name']) ? noHtml($post['client_name']) : "");
$data['nickname'] = (isset($post['nickname']) ? noHtml($post['nickname']) : "");
$data['base_unit'] = treatArrayKeyValue($post, 'base_unit', 'int');
$data['domain'] = treatArrayKeyValue($post, 'domain');
$data['doc_type'] = (isset($post['doc_type']) ? noHtml($post['doc_type']) : "");
$data['document_number'] = (isset($post['document_number']) ? noHtml($post['document_number']) : "");
$data['contact_name'] = (isset($post['contact_name']) ? noHtml($post['contact_name']) : "");
$data['contact_email'] = (isset($post['contact_email']) ? noHtml($post['contact_email']) : "");
$data['contact_phone'] = (isset($post['contact_phone']) ? noHtml($post['contact_phone']) : "");
$data['contact_name_2'] = (isset($post['contact_name_2']) ? noHtml($post['contact_name_2']) : "");
$data['contact_email_2'] = (isset($post['contact_email_2']) ? noHtml($post['contact_email_2']) : "");
$data['contact_phone_2'] = (isset($post['contact_phone_2']) ? noHtml($post['contact_phone_2']) : "");
$data['client_address'] = (isset($post['client_address']) ? noHtml($post['client_address']) : "");
$data['client_type'] = (isset($post['client_type']) ? (int)$post['client_type'] : "");
$data['requester_area'] = (isset($post['requester_area']) ? (int)$post['requester_area'] : "");
$data['client_status'] = (isset($post['client_status']) ? (int)$post['client_status'] : "");
$data['client_active'] = (isset($post['client_active']) ? ($post['client_active'] == "yes" ? 1 : 0) : 0);


$systemClient = [1];
/* Cliente padrão para operações sempre deve estar ativo */
if (isset($data['cod']) && $data['cod'] == 1) {
    $data['client_active'] = 1;
}


/* Chaves Definidas na tipagem no banco de dados */
$maskTypes = array(
    'cnpj' => '[A-Za-z0-9]{2}\.[A-Za-z0-9]{3}\.[A-Za-z0-9]{3}\/[A-Za-z0-9]{4}\-\d{2}',
    'cpf' => '\d{3}\-\d{2}',
    'outro' => ''
);


/* Validações */
if ($data['action'] == "new" || $data['action'] == "edit") {

    
    if (empty($data['client_name'])) {
        $data['success'] = false; 
        $data['field_id'] = "client_name";
    } elseif (empty($data['nickname'])) {
        $data['success'] = false; 
        $data['field_id'] = "nickname";
    } elseif (empty($data['contact_name'])) {
        $data['success'] = false; 
        $data['field_id'] = "contact_name";
    } elseif (empty($data['contact_email'])) {
        $data['success'] = false; 
        $data['field_id'] = "contact_email";
    } elseif (empty($data['contact_phone'])) {
        $data['success'] = false; 
        $data['field_id'] = "contact_phone";
    }
    
    if (!$data['success']) {
        $fieldId = $data['field_id'];
        $data = [];
        $data['success'] = false;
        $data['field_id'] = $fieldId; 
        $data['message'] = message('warning', 'Ooops!', trans('MSG_EMPTY_DATA'),'');
        echo json_encode($data);
        return false;
    }
    

    if (!empty($data['doc_type']) && !empty($data['document_number'])) {
        if (!preg_match('/' . $maskTypes[$data['doc_type']] . '/i', $data['document_number'])) {
            $data = [];
            $data['success'] = false; 
            $data['field_id'] = 'document_number';
            $data['message'] = message('warning', '', trans('BAD_FIELD_FORMAT'), '');
            echo json_encode($data);
            return false;
        }
    }

    if (!empty($data['domain']) && !isValidDomain($data['domain'])) {
        $data = [];
        $data['success'] = false; 
        $data['field_id'] = "domain";
        $data['message'] = message('warning', '', trans('WRONG_FORMATTED_URL'), '');
        echo json_encode($data);
        return false;
    }

    
    if (!filter_var($data['contact_email'], FILTER_VALIDATE_EMAIL)) {
        $data = [];
        $data['success'] = false; 
        $data['field_id'] = "contact_email";
        $data['message'] = message('warning', '', trans('WRONG_FORMATTED_URL'), '');
        echo json_encode($data);
        return false;
    }


    if (!empty($data['contact_email_2']) && !filter_var($data['contact_email_2'], FILTER_VALIDATE_EMAIL)) {
        $data = [];
        $data['success'] = false; 
        $data['field_id'] = "contact_email_2";
        $data['message'] = message('warning', '', trans('WRONG_FORMATTED_URL'), '');
        echo json_encode($data);
        return false;
    }




    /* Tratar e validar os campos personalizados - todos os actions */
    $dataCustom = [];
    $fields_ids = [];
        
    $cfields = getCustomFields($conn, null, 'clients', null, 1);

    foreach ($cfields as $cfield) {
        
        /* Seleção multipla vazia */
        if (($cfield['field_type'] == 'select_multi') && !isset($post[$cfield['field_name']])) {
            $post[$cfield['field_name']] = '';
        }

        $dataCustom[] = $cfield; /* Guardado para a área de inserção/atualização */
        
        $field_value = [];
        $field_value['field_id'] = "";
        if ($data['action'] != 'new') {
            $field_value = getClientCustomFields($conn, $data['cod'], $cfield['id']);
        }
        

        if (empty($post[$cfield['field_name']]) && $cfield['field_required']) {
            $data = [];
            $data['success'] = false;
            $data['field_id'] = $cfield['field_name'];
            $data['message'] = message('warning', '', trans('MSG_EMPTY_DATA'), '');
            echo json_encode($data);
            return false;
        }

        if ($cfield['field_type'] == 'number') {
            if ($post[$cfield['field_name']] != "" && !filter_var($post[$cfield['field_name']], FILTER_VALIDATE_INT)) {
                $data['success'] = false; 
                $data['field_id'] = $cfield['field_name'];
            }
        } elseif ($cfield['field_type'] == 'date') {
            if ($post[$cfield['field_name']] != "" && !isValidDate($post[$cfield['field_name']], 'd/m/Y')) {
                $data['success'] = false; 
                $data['field_id'] = $cfield['field_name'];
            }
        } elseif ($cfield['field_type'] == 'datetime') {
            if ($post[$cfield['field_name']] != "" && !isValidDate($post[$cfield['field_name']], 'd/m/Y H:i')) {
                $data['success'] = false; 
                $data['field_id'] = $cfield['field_name'];
            }
        } elseif ($cfield['field_type'] == 'time') {
            if ($post[$cfield['field_name']] != "" && !isValidDate($post[$cfield['field_name']], 'H:i')) {
                $data['success'] = false; 
                $data['field_id'] = $cfield['field_name'];
            }
        } elseif ($cfield['field_type'] == 'checkbox') {
            /* Ver se precisa desenvover */
        } elseif ($post[$cfield['field_name']] != "" && $cfield['field_type'] == 'text' && !empty($cfield['field_mask'] && $cfield['field_mask_regex'])) {
            /* Validar a expressão regular */
            if (!preg_match('/' . $cfield['field_mask'] . '/i', $post[$cfield['field_name']])) {
                $data['success'] = false; 
                $data['field_id'] = $cfield['field_name'];
            }
        }
        
        if (!$data['success']) {
            $fieldId = $data['field_id'];
            $data = [];
            $data['success'] = false; 
            $data['field_id'] = $fieldId;
            $data['message'] = message('warning', 'Ooops!', trans('BAD_FIELD_FORMAT'),'');
            echo json_encode($data);
            return false;
        }
    }

}



if ($data['action'] == 'new') {

    $sql = "SELECT id FROM clients WHERE fullname = :client_name ";
    $res = $conn->prepare($sql);
    $res->bindParam(':client_name', $data['client_name'], \PDO::PARAM_STR);
    $res->execute();
    if ($res->rowCount()) {
        $data = [];
        $data['success'] = false; 
        $data['field_id'] = "client_name";
        $data['message'] = message('warning', '', trans('MSG_RECORD_EXISTS'), '');
        echo json_encode($data);
        return false;
    }

    if (!empty($data['domain'])) {
        $sql = "SELECT id FROM clients WHERE domain = :domain ";
        $res = $conn->prepare($sql);
        $res->bindParam(':domain', $data['domain'], \PDO::PARAM_STR);
        $res->execute();
        if ($res->rowCount()) {
            $data = [];
            $data['success'] = false; 
            $data['field_id'] = "domain";
            $data['message'] = message('warning', '', trans('MSG_DOMAIN_CLIENT_EXISTS'), '');
            echo json_encode($data);
            return false;
        }
    }


    if (!csrf_verify($post)) {
        $data = [];
        $data['success'] = false; 
        $data['message'] = message('warning', 'Ooops!', trans('FORM_ALREADY_SENT'),'');
    
        echo json_encode($data);
        return false;
    }

    $sql = "INSERT INTO 
                clients 
                (
                    `type`,
                    fullname, 
                    nickname, 
                    base_unit,
                    domain,
                    document_type, 
                    document_value, 
                    contact_name, 
                    contact_email, 
                    contact_phone,
                    contact_name_2,
                    contact_email_2,
                    contact_phone_2,
                    area,
                    `status`,
                    is_active
                ) 
                VALUES 
                (
                    :client_type,
                    :client_name, 
                    :nickname, 
                    :base_unit,
                    :domain,
                    :doc_type, 
                    :document_number, 
                    :contact_name, 
                    :contact_email, 
                    :contact_phone,
                    :contact_name_2,
                    :contact_email_2,
                    :contact_phone_2,
                    null,
                    :client_status,
                    :client_active
                )";

    try {
        $res = $conn->prepare($sql);
        $res->bindParam(':client_type', $data['client_type'], \PDO::PARAM_INT);
        $res->bindParam(':client_name', $data['client_name'], \PDO::PARAM_STR);
        $res->bindParam(':nickname', $data['nickname'], \PDO::PARAM_STR);
        $res->bindParam(':base_unit', $data['base_unit'], \PDO::PARAM_INT);
        $res->bindParam(':domain', $data['domain'], \PDO::PARAM_STR);
        $res->bindParam(':doc_type', $data['doc_type'], \PDO::PARAM_STR);
        $res->bindParam(':document_number', $data['document_number'], \PDO::PARAM_STR);
        $res->bindParam(':contact_name', $data['contact_name'], \PDO::PARAM_STR);
        $res->bindParam(':contact_email', $data['contact_email'], \PDO::PARAM_STR);
        $res->bindParam(':contact_phone', $data['contact_phone'], \PDO::PARAM_STR);
        $res->bindParam(':contact_name_2', $data['contact_name_2'], \PDO::PARAM_STR);
        $res->bindParam(':contact_email_2', $data['contact_email_2'], \PDO::PARAM_STR);
        $res->bindParam(':contact_phone_2', $data['contact_phone_2'], \PDO::PARAM_STR);
        $res->bindParam(':client_status', $data['client_status'], \PDO::PARAM_INT);
        $res->bindParam(':client_active', $data['client_active'], \PDO::PARAM_INT);
        $res->execute();
        $data['cod'] = $conn->lastInsertId();


        /* Atualiza o cliente na unidade selecionada */
        if (!empty($data['base_unit'])) {
            $sql = "UPDATE 
                        instituicao 
                    SET 
                        inst_client = :client_id
                    WHERE 
                        inst_cod = :data_base_unit AND
                        inst_client IS NULL
                    ";
            $res = $conn->prepare($sql);
            $res->bindParam(':client_id', $data['cod'], \PDO::PARAM_INT);
            $res->bindParam(':data_base_unit', $data['base_unit'], \PDO::PARAM_INT);
            $res->execute();
        }


        $data['success'] = true; 
        $data['message'] = trans('MSG_SUCCESS_INSERT');


        /* Inserção dos campos personalizados */
        if (count($dataCustom)) {
            foreach ($dataCustom as $cfield) {
                
                if ($cfield['field_type'] == 'checkbox' && !isset($post[$cfield['field_name']])) {
                    $data[$cfield['field_name']] = '';
                } else {
                    $data[$cfield['field_name']] = (is_array($post[$cfield['field_name']]) ? noHtml(implode(',', $post[$cfield['field_name']])) :  noHtml($post[$cfield['field_name']]) );
                }
                
                $isFieldKey = ($cfield['field_type'] == 'select' || $cfield['field_type'] == 'select_multi' ? 1 : null) ;

                /* Tratar data */
                if ($cfield['field_type'] == 'date' && !empty($data[$cfield['field_name']])) {
                    $data[$cfield['field_name']] = dateDB($data[$cfield['field_name']]);
                } elseif ($cfield['field_type'] == 'datetime' && !empty($data[$cfield['field_name']])) {
                    $data[$cfield['field_name']] = dateDB($data[$cfield['field_name']]);
                }
                
                $sqlIns = "INSERT INTO 
                            clients_x_cfields (client_id, cfield_id, cfield_value, cfield_is_key) 
                            VALUES 
                            (
                                :client_id, :cfield_id, :cfield_value, :cfield_is_key
                            )
                            ";
                try {
                    $resIns = $conn->prepare($sqlIns);
                    $resIns->bindParam(':client_id', $data['cod'], \PDO::PARAM_INT);
                    $resIns->bindParam(':cfield_id', $cfield['id'], \PDO::PARAM_INT);
                    $resIns->bindParam(':cfield_value', $data[$cfield['field_name']], \PDO::PARAM_STR);
                    $resIns->bindParam(':cfield_is_key', $isFieldKey, \PDO::PARAM_INT);
                    $resIns->execute();
                    
                }
                catch (\Exception $e) {
                    logDatabaseError($e, __METHOD__);
                }
            }
        }

        $_SESSION['flash'] = message('success', '', $data['message'] . $exception, '');
        echo json_encode($data);
        return false;
    } catch (\Exception $e) {
        logDatabaseError($e, __METHOD__);
        $data = [];
        $data['success'] = false; 
        $data['message'] = trans('MSG_ERR_SAVE_RECORD');
        $_SESSION['flash'] = message('danger', '', $data['message'] . $exception, '');
        echo json_encode($data);
        return false;
    }

} elseif ($data['action'] == 'edit') {


    $sql = "SELECT id FROM clients WHERE fullname = :client_name AND id <> :client_id ";
    $res = $conn->prepare($sql);
    $res->bindParam(':client_name', $data['client_name'], \PDO::PARAM_STR);
    $res->bindParam(':client_id', $data['cod'], \PDO::PARAM_INT);
    $res->execute();
    if ($res->rowCount()) {
        $data = [];
        $data['success'] = false; 
        $data['field_id'] = "client_name";
        $data['message'] = message('warning', '', trans('MSG_RECORD_EXISTS'), '');
        echo json_encode($data);
        return false;
    }

    if (!empty($data['domain'])) {
        $sql = "SELECT id FROM clients WHERE domain = :domain AND id <> :client_id ";
        $res = $conn->prepare($sql);
        $res->bindParam(':domain', $data['domain'], \PDO::PARAM_STR);
        $res->bindParam(':client_id', $data['cod'], \PDO::PARAM_INT);
        $res->execute();
        if ($res->rowCount()) {
            $data = [];
            $data['success'] = false; 
            $data['field_id'] = "domain";
            $data['message'] = message('warning', '', trans('MSG_DOMAIN_CLIENT_EXISTS'), '');
            echo json_encode($data);
            return false;
        }
    }


    /* Caso o cliente esteja sendo inativado, checar se existem ao menos outros clientes ativos */
    if ($data['client_active'] == '0') {
        // $sql = "SELECT id FROM clients WHERE is_active = '1' AND id NOT IN ('" . $data['cod'] . "', '1') ";
        $sql = "SELECT id FROM clients WHERE is_active = '1' AND id <> 1 AND id <> :client_id ";
        $res = $conn->prepare($sql);
        $res->bindParam(':client_id', $data['cod'], \PDO::PARAM_INT);
        $res->execute();
        if (!$res->rowCount()) {
            $data = [];
            $data['success'] = false; 
            $data['field_id'] = "client_active";
            $data['message'] = message('warning', '', trans('MSG_NO_ACTIVE_CLIENTS'), '');
            echo json_encode($data);
            return false;
        }
    }



    if (!csrf_verify($post)) {
        $data = [];
        $data['success'] = false; 
        $data['message'] = message('warning', 'Ooops!', trans('FORM_ALREADY_SENT'),'');
    
        echo json_encode($data);
        return false;
    }

    $sql = "UPDATE clients SET 
                fullname = :client_name, 
                nickname = :nickname, 
                base_unit = :base_unit, 
                domain = :domain, 
                document_type = :doc_type, 
                document_value = :document_number, 
                contact_name = :contact_name, 
                contact_email = :contact_email, 
                contact_phone = :contact_phone, 
                contact_name_2 = :contact_name_2, 
                contact_email_2 = :contact_email_2, 
                contact_phone_2 = :contact_phone_2, 
                `area` = null,
                `status` = :client_status,
                is_active = :client_active
            WHERE id = :client_id";

    try {
        $res = $conn->prepare($sql);
        $res->bindParam(':client_name', $data['client_name'], \PDO::PARAM_STR);
        $res->bindParam(':nickname', $data['nickname'], \PDO::PARAM_STR);
        $res->bindParam(':base_unit', $data['base_unit'], \PDO::PARAM_INT);
        $res->bindParam(':domain', $data['domain'], \PDO::PARAM_STR);
        $res->bindParam(':doc_type', $data['doc_type'], \PDO::PARAM_STR);
        $res->bindParam(':document_number', $data['document_number'], \PDO::PARAM_STR);
        $res->bindParam(':contact_name', $data['contact_name'], \PDO::PARAM_STR);
        $res->bindParam(':contact_email', $data['contact_email'], \PDO::PARAM_STR);
        $res->bindParam(':contact_phone', $data['contact_phone'], \PDO::PARAM_STR);
        $res->bindParam(':contact_name_2', $data['contact_name_2'], \PDO::PARAM_STR);
        $res->bindParam(':contact_email_2', $data['contact_email_2'], \PDO::PARAM_STR);
        $res->bindParam(':contact_phone_2', $data['contact_phone_2'], \PDO::PARAM_STR);
        $res->bindParam(':client_status', $data['client_status'], \PDO::PARAM_INT);
        $res->bindParam(':client_active', $data['client_active'], \PDO::PARAM_STR);
        $res->bindParam(':client_id', $data['cod'], \PDO::PARAM_INT);
        $res->execute();
        /* Atualiza o cliente na unidade selecionada */
        if (!empty($data['base_unit'])) {
            $sql = "UPDATE 
                        instituicao 
                    SET 
                        inst_client = :client_id
                    WHERE 
                        inst_cod = :data_base_unit AND
                        inst_client IS NULL
                    ";
            $res = $conn->prepare($sql);
            $res->bindParam(':client_id', $data['cod'], \PDO::PARAM_INT);
            $res->bindParam(':data_base_unit', $data['base_unit'], \PDO::PARAM_INT);
            $res->execute();
        }

        $data['success'] = true; 
        $data['message'] = trans('MSG_SUCCESS_EDIT');


        /* Atualização ou inserção dos campos personalizados */
        if (count($dataCustom)) {
            foreach ($dataCustom as $cfield) {
                
                /* Para possibilitar o Controle de acordo com a opção global conf_cfield_only_opened */
                $field_value = [];
                $field_value = getClientCustomFields($conn, $data['cod'], $cfield['id']);
                
                /* Controle de acordo com a opção global conf_cfield_only_opened */

                if ($cfield['field_type'] == 'checkbox' && !isset($post[$cfield['field_name']])) {
                    $data[$cfield['field_name']] = '';
                } else {
                    $data[$cfield['field_name']] = (is_array($post[$cfield['field_name']]) ? noHtml(implode(',', $post[$cfield['field_name']])) :  noHtml($post[$cfield['field_name']]) );
                }

                $isFieldKey = ($cfield['field_type'] == 'select' || $cfield['field_type'] == 'select_multi' ? 1 : null) ;

                /* Tratar data */
                if ($cfield['field_type'] == 'date' && !empty($data[$cfield['field_name']])) {
                    $data[$cfield['field_name']] = dateDB($data[$cfield['field_name']]);
                } elseif ($cfield['field_type'] == 'datetime' && !empty($data[$cfield['field_name']])) {
                    $data[$cfield['field_name']] = dateDB($data[$cfield['field_name']]);
                }
                

                /* Preciso identificar se o campo já existe para o ativo - caso contrário, é inserção */
                $sql = "SELECT id FROM clients_x_cfields 
                        WHERE client_id = :client_id AND cfield_id = :cfield_id";
                try {

                    $res = $conn->prepare($sql);
                    $res->bindParam(':client_id', $data['cod'], \PDO::PARAM_INT);
                    $res->bindParam(':cfield_id', $cfield['id'], \PDO::PARAM_INT);
                    $res->execute();
                    if (!$res->rowCount()) {
                        
                        /* Nesse caso preciso inserir */
                        $sqlIns = "INSERT INTO 
                            clients_x_cfields (client_id, cfield_id, cfield_value, cfield_is_key) 
                            VALUES 
                            (
                                :client_id, :cfield_id, :cfield_value, :cfield_is_key
                            )
                            ";
                            
                        try {
                            $resIns = $conn->prepare($sqlIns);
                            $resIns->bindParam(':client_id', $data['cod'], \PDO::PARAM_INT);
                            $resIns->bindParam(':cfield_id', $cfield['id'], \PDO::PARAM_INT);
                            $resIns->bindParam(':cfield_value', $data[$cfield['field_name']], \PDO::PARAM_STR);
                            $resIns->bindParam(':cfield_is_key', $isFieldKey, \PDO::PARAM_INT);
                        }
                        catch (\Exception $e) {
                            logDatabaseError($e, __METHOD__);
                        }

                    } else {
                        
                        /* Nesse caso preciso Atualizar */
                        $sqlUpd = "UPDATE
                                        clients_x_cfields 
                                    SET
                                        cfield_value = :cfield_value
                                    WHERE
                                        client_id = :client_id AND 
                                        cfield_id = :cfield_id
                                    ";
                        try {
                            $resIns = $conn->prepare($sqlUpd);
                            $resIns->bindParam(':cfield_value', $data[$cfield['field_name']], \PDO::PARAM_STR);
                            $resIns->bindParam(':client_id', $data['cod'], \PDO::PARAM_INT);
                            $resIns->bindParam(':cfield_id', $cfield['id'], \PDO::PARAM_INT);
                            $resIns->execute();
                        } catch (\Exception $e) {
                            logDatabaseError($e, __METHOD__);
                        }
                    }
                }
                catch (\Exception $e) {
                    logDatabaseError($e, __METHOD__);
                }
            }
        }


        $_SESSION['flash'] = message('success', '', $data['message'], ''); //. $exception
        echo json_encode($data);
        return false;
    } catch (\Exception $e) {
        logDatabaseError($e, __METHOD__);
        $data = [];
        $data['success'] = false; 
        $data['message'] = trans('MSG_ERR_DATA_UPDATE');
        $_SESSION['flash'] = message('danger', '', $data['message'], ''); // . $exception
        echo json_encode($data);
        return false;
    }

} elseif ($data['action'] == 'delete') {

    /* Cliente de operações - não deve ser excluído */
    if ($data['cod'] == 1) {
        $data = [];
        $data['success'] = false; 
        $data['message'] = trans('MSG_CANT_DEL');
        $_SESSION['flash'] = message('danger', '', $data['message'], '');
        echo json_encode($data);
        return false;
    }

    /* Confere se há usuários vinculados */
    $sql = "SELECT user_id FROM usuarios WHERE user_client = :client_id";
    $res = $conn->prepare($sql);
    $res->bindParam(':client_id', $data['cod'], \PDO::PARAM_INT);
    $res->execute();

    if ($res->rowCount()) {
        $data = [];
        $data['success'] = false; 
        $data['message'] = trans('MSG_CANT_DEL');
        $_SESSION['flash'] = message('danger', '', $data['message'], '');
        echo json_encode($data);
        return false;
    }


    /* Verifica se há pelo menos mais um cliente básico no sistema */
    $sql = "SELECT id FROM clients WHERE id NOT IN (?, ?) ";
    $res = $conn->prepare($sql);
    $res->execute([1, $data['cod']]);
    if (!$res->rowCount()) {
        $data = [];
        $data['success'] = false; 
        $data['message'] = trans('MSG_CANT_DEL_LAST_CLIENT');
        $_SESSION['flash'] = message('danger', '', $data['message'], '');
        echo json_encode($data);
        return false;
    }

    if (!csrf_verify($post)) {
        $data = [];
        $data['success'] = false; 
        $data['message'] = message('warning', 'Ooops!', trans('FORM_ALREADY_SENT'),'');

        $_SESSION['flash'] = $data['message'];
        echo json_encode($data);
        return false;
    }


    /* Sem restrições para excluir o cliente */
    $sql = "DELETE FROM clients WHERE id = :client_id";

    try {
        $res = $conn->prepare($sql);
        $res->bindParam(':client_id', $data['cod'], \PDO::PARAM_INT);
        $res->execute();
        $data['success'] = true; 
        $data['message'] = trans('OK_DEL');


        $sql = "DELETE FROM clients_x_cfields WHERE client_id = :client_id";
        try {
            $res = $conn->prepare($sql);
            $res->bindParam(':client_id', $data['cod'], \PDO::PARAM_INT);
            $res->execute();
        }
        catch (\Exception $e) {
            logDatabaseError($e, __METHOD__);
        }

        $_SESSION['flash'] = message('success', '', $data['message'], '');
        echo json_encode($data);
        return true;
    } catch (\Exception $e) {
        logDatabaseError($e, __METHOD__);
        $data = [];
        $data['success'] = false; 
        $data['message'] = trans('MSG_ERR_DATA_REMOVE');
        $_SESSION['flash'] = message('danger', '', $data['message'], '');
        echo json_encode($data);
        return false;
    }
    
}

echo json_encode($data);
