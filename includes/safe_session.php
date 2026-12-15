<?php
require_once __DIR__ . "/" . "./default_includes.php";
header("Connection: close");
header("X-Content-Type-Options: nosniff");
header("X-Frame-Options: SAMEORIGIN");

$isDev = (defined('APP_ENV') && APP_ENV === 'development');

// Define a exceção para localhost
$localHostException = $isDev ? ' http://localhost' : '';
// Monta e aplica o CSP
$cspHeader = sprintf(
    "Content-Security-Policy: " .
    "default-src 'self'%1\$s; " .
    "connect-src 'self' https://www.google.com%1\$s; " .
    "script-src 'self' 'unsafe-inline' blob:%1\$s; " .
    "style-src 'self' 'unsafe-inline' blob:%1\$s; " .
    "img-src 'self' data:%1\$s; " .
    "frame-src 'self' blob:%1\$s; " .
    "worker-src 'self' blob:%1\$s;", // Adicionado para garantir o funcionamento do PDFMake
    $localHostException
);
header($cspHeader);


// Evita reconfigurar se a sessão já estiver ativa
if (session_status() === PHP_SESSION_NONE) {

    // 1. Definição de HTTPS (seu código original)
    $isSecure = false;
    if (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') {
        $isSecure = true;
    } elseif (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https' || !empty($_SERVER['HTTP_X_FORWARDED_SSL']) && $_SERVER['HTTP_X_FORWARDED_SSL'] === 'on') {
        $isSecure = true;
    }

    // 2. Configura Parâmetros
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'domain'   => '', // Dica: Se tiver subdomínios, talvez precise ajustar aqui futuramente
        'secure'   => $isSecure,
        'httponly' => true,
        'samesite' => 'Lax'
    ]);

    // 3. Inicia a sessão
    session_start();
}
// Cria um token ESTÁTICO para a sessão inteira, exclusivo para AJAX
if (empty($_SESSION['csrf_token_ajax'])) {
    $_SESSION['csrf_token_ajax'] = base64_encode(random_bytes(20));
}