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

if (!isset($_SESSION['s_logado']) || $_SESSION['s_logado'] == 0) {
    $_SESSION['session_expired'] = 1;
    // echo json_encode(['success' => false, 'message' => 'Sessão expirada']);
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
$data = ['success' => false, 'message' => ''];
$logos_dir = realpath(__DIR__ . "/../../includes/logos");

$logo_raw = $_POST['logo_name'] ?? 'MAIN_LOGO.png';
$logo_name = basename($logo_raw);

$logo_path = $logos_dir . DIRECTORY_SEPARATOR . $logo_name;
$real_logo_path = realpath($logo_path);


// Verifica se o arquivo existe E se ele realmente está dentro da pasta permitida
if (!$real_logo_path || strpos($real_logo_path, $logos_dir) !== 0 || !is_file($real_logo_path)) {
    $data['message'] = "Arquivo não encontrado ou acesso negado.";
    echo json_encode($data);
    exit;
}

$allowed_extensions = ['png', 'jpg', 'jpeg', 'svg'];
$extension = strtolower(pathinfo($real_logo_path, PATHINFO_EXTENSION));

if (!in_array($extension, $allowed_extensions)) {
    $data['message'] = "Tipo de arquivo não permitido.";
    echo json_encode($data);
    exit;
}

try {
    $logoData = file_get_contents($real_logo_path);
    $imgData = base64_encode($logoData);
    
    // Mime type dinâmico baseado na extensão real
    $mime = ($extension === 'svg') ? 'image/svg+xml' : 'image/' . $extension;
    
    $data['success'] = true;
    $data['logo'] = 'data:' . $mime . ';base64,' . $imgData;
} catch (\Exception $e) {
    $data['message'] = "Erro ao processar imagem.";
}


header('Content-Type: application/json');
echo json_encode($data);
exit;