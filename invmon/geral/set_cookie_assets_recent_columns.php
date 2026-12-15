<?php require_once  __DIR__ . "/" . "../../includes/safe_session.php";
/*      Copyright 2023 Flávio Ribeiro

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
if ($_SESSION['s_logado'] != 1 || ($_SESSION['s_nivel'] > 2)) {
    return;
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

$post = $_POST;
$exception = "";
$data = [];

if (isset($post['columnsClasses']) && !empty($post['columnsClasses'])) {
    
    $post['columnsClasses'] = array_map('noHtml', $post['columnsClasses']);
    $data['hiddenColumnsClasses'] = implode(',', $post['columnsClasses']);
    
    if (isset($post['app']) && $post['app'] == "smartSearch") {
        /* smart_filter_hidden_columns */
        setcookie("oc_assets_sf_hidden_columns", $data['hiddenColumnsClasses'], time() + 60 * 60 * 24 * 30, "/");
    } elseif (isset($post['app']) && $post['app'] == "cardTickets") {
        /* card_filter_hidden_columns */
        setcookie("oc_assets_cf_hidden_columns", $data['hiddenColumnsClasses'], time() + 60 * 60 * 24 * 30, "/");
    }
    
}

$data['success'] = true;

echo json_encode($data);
return true;