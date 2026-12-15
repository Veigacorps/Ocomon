<?php
require_once  __DIR__ . "/" . "../../includes/safe_session.php";

require_once __DIR__ . "/" . "../../includes/components/Captcha-master/src/Gregwar/Captcha/CaptchaBuilderInterface.php";
require_once __DIR__ . "/" . "../../includes/components/Captcha-master/src/Gregwar/Captcha/PhraseBuilderInterface.php";
require_once __DIR__ . "/" . "../../includes/components/Captcha-master/src/Gregwar/Captcha/PhraseBuilder.php";
require_once __DIR__ . "/" . "../../includes/components/Captcha-master/src/Gregwar/Captcha/CaptchaBuilder.php";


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

use Gregwar\Captcha\CaptchaBuilder;
header('Content-Type: application/json; charset=utf-8');
$data = [];
$builder = new CaptchaBuilder;
$builder->build();


$data['captcha'] = $builder->inline();
$_SESSION['captcha'] = $builder->getPhrase();
echo json_encode($data);

?>
