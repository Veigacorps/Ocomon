<?php
require_once "./includes/safe_session.php";

include "PATHS.php";
require_once "includes/functions/functions.php";
require_once "includes/functions/dbFunctions.php";
include_once "includes/queries/queries.php";
require_once "" . $includesPath . "config.inc.php";
include_once "" . $includesPath . "versao.php";

if ($_SESSION['s_nivel_real'] == 1) {

    $_SESSION['s_nivel'] = ($_SESSION['s_nivel'] == 1 ? 2 : 1 );
}

$message = ($_SESSION['s_nivel'] == 1 ? trans('MSG_ADMIN_LEVEL_NAVIGATION') : trans('MSG_OPERATOR_LEVEL_NAVIGATION'));

$_SESSION['flash'] = message('success', '', $message, '');

header('Content-Type: application/json; charset=utf-8');
echo json_encode([
    'success' => true,
    'message' => $message
]);
return false;
