<?php
// 1. Configurações essenciais para scripts longos
set_time_limit(0); // Evita que o script pare por timeout
ini_set('memory_limit', '512M'); // Aumenta o limite de memória

if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    exit('Acesso restrito. Execução permitida apenas via linha de comando.');
}

include (__DIR__ . "/" . "../../includes/config.inc.php");
require_once __DIR__ . "/" . "../../includes/classes/ConnectPDO.php";
require_once __DIR__ . "/" . '../../api/ocomon_api/vendor/ezyang/htmlpurifier/library/HTMLPurifier.auto.php';

use HTMLPurifier\HTMLPurifier;
use includes\classes\ConnectPDO;

$conn = ConnectPDO::getInstance();


function sanitizeSafeHtml(?string $html): string
{
    if (!isset($html) || trim($html) === '') {
        return '';
    }

    $config = \HTMLPurifier_Config::createDefault();
    
    // 1. Defina quais tags HTML e atributos são permitidos
    // O Suneditor gera muitas tags de formatação. Ajuste conforme sua necessidade.
    $config->set('HTML.Allowed', 'p,br,b,i,u,strong,em,strike,ul,ol,li,a[href|target],span[style],div[style],h1,h2,h3,h4,h5,h6,blockquote,table,tr,td,th,tbody,thead');
    
    // 2. Se o Suneditor usa estilos inline (cores, alinhamento), permita propriedades CSS específicas
    $config->set('CSS.AllowedProperties', 'text-align, color, background-color, font-size, font-weight, text-decoration');
    
    // 3. Segurança extra contra links maliciosos
    $config->set('URI.AllowedSchemes', ['http' => true, 'https' => true, 'mailto' => true]);

    // $config->set('AutoFormat.AutoParagraph', true);

    $purifier = new \HTMLPurifier($config);
    
    return $purifier->purify($html);
}
// ATENÇÃO: Faça um backup do banco de dados antes de rodar este script!

try {
    $tableName = "ocorrencias_purified"; 

    $tamanhoLote = 100; // Quantidade de registros por vez
    $totalProcessado = 0;

    echo "Iniciando a migração de tickets...\n<br>";

    // 3. Loop principal de processamento em lotes
    while (true) {
        // Busca apenas os registros não purificados. 
        // Como vamos atualizar o 'is_purified' para 1, os próximos loops pegarão os próximos 100.
        $sqlSelect = "SELECT numero, descricao FROM {$tableName} WHERE is_purified = 0 OR is_purified IS NULL LIMIT :limite";
        $stmtSelect = $conn->prepare($sqlSelect);
        $stmtSelect->bindValue(':limite', $tamanhoLote, PDO::PARAM_INT);
        $stmtSelect->execute();
        
        $lote = $stmtSelect->fetchAll();

        // Se não retornou nada, é porque todos já foram purificados
        if (empty($lote)) {
            break;
        }

        // 4. Inicia uma transação para o lote atual (melhora a performance e segurança no update)
        $conn->beginTransaction();
        
        $sqlUpdate = "UPDATE {$tableName} SET descricao = :descricao, is_purified = 1 WHERE numero = :numero";
        $stmtUpdate = $conn->prepare($sqlUpdate);

        foreach ($lote as $row) {
            $numero = $row['numero'];
            $descricaoAntiga = $row['descricao'] ?? '';

            // Pula e apenas marca como purificado se estiver vazio
            if (trim($descricaoAntiga) === '') {
                $descricaoLimpa = '';
            } else {
                // Aplica a lógica de reversão e purificação
                $htmlDecoded = htmlspecialchars_decode($descricaoAntiga, ENT_QUOTES | ENT_HTML5);
                $descricaoLimpa = sanitizeSafeHtml($htmlDecoded);
            }

            // Executa o update para este ticket específico
            $stmtUpdate->execute([
                ':descricao' => $descricaoLimpa,
                ':numero'    => $numero
            ]);

            $totalProcessado++;
        }

        // Comita as alterações do lote atual no banco de dados
        $conn->commit();
        
        echo "Processados: {$totalProcessado} registros...\n<br>";
        
        // Opcional: Pausa de meio segundo entre os lotes para não sobrecarregar o servidor do BD
        usleep(500000); 
    }

    echo "<strong>Migração concluída com sucesso! Total de tickets atualizados: {$totalProcessado}</strong>\n";

} catch (Exception $e) {
    // Se der erro no meio de um lote, desfaz as alterações daquele lote específico
    if (isset($conn) && $conn->inTransaction()) {
        $conn->rollBack();
    }
    echo "<strong>Erro crítico durante a migração:</strong> " . $e->getMessage();
}
