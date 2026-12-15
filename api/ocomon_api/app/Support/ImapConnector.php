<?php

namespace OcomonApi\Support;

require_once __DIR__ . "/" . "../Boot/Config.php";

use Exception;
use Webklex\PHPIMAP\ClientManager;
use Webklex\PHPIMAP\Client;
use League\OAuth2\Client\Provider\Google;
use Greew\OAuth2\Client\Provider\Azure;
use League\OAuth2\Client\Provider\Exception\IdentityProviderException;
use CoffeeCode\DataLayer\Connect;
use OcomonApi\Models\ConfigKey;


class ImapConnector
{
    /**
     * Monta e conecta o cliente IMAP do Webklex dinamicamente
     */
    public function connect(?array $options = null): Client
    {
        $onlyTesting = false;

        // Se for apenas teste de conexão
        if ($options && !empty($options['CONNECTION_TEST'])) {
            $this->validateTestOptions($options);
            $onlyTesting = true;
        }

        $mailGetCert = $onlyTesting ? $options['MAIL_GET_CERT'] : MAIL_GET_CERT;
        $cert        = ($mailGetCert === '0' ? false : true);
        
        $authType    = $onlyTesting ? $options['MAIL_GET_AUTH_TYPE'] : (defined('MAIL_GET_AUTH_TYPE') ? MAIL_GET_AUTH_TYPE : 'basic');
        $password    = $onlyTesting ? $options['MAIL_GET_PASSWORD'] : MAIL_GET_PASSWORD;
        
        $imapAuthMethod = 'plain'; // Método padrão do Webklex

        // Fluxo OAuth
        if ($authType === 'oauth') {
            if (!$onlyTesting) {
                echo "Obtendo autorização OAuth...\n";
            }
            
            $provider = $onlyTesting ? $options['IMAP_PROVIDER'] : (defined('IMAP_PROVIDER') ? IMAP_PROVIDER : 'azure');
            $password = $this->getOAuthAccessToken($provider);
            $imapAuthMethod = 'oauth';
        }

        if (!$onlyTesting) {
            echo "Conectando à caixa de entrada...\n";
        }

        $cm = new ClientManager();
        $client = $cm->make([
            'host'           => ($onlyTesting ? $options['MAIL_GET_IMAP_ADDRESS'] : MAIL_GET_IMAP_ADDRESS),
            'port'           => ($onlyTesting ? $options['MAIL_GET_PORT'] : MAIL_GET_PORT),
            'encryption'     => 'ssl',
            'validate_cert'  => $cert,
            'username'       => ($onlyTesting ? $options['MAIL_GET_ADDRESS'] : MAIL_GET_ADDRESS),
            'password'       => $password,
            'protocol'       => 'imap',
            'authentication' => $imapAuthMethod
        ]);

        $client->connect();
        
        return $client;
    }

    /**
     * Obtém e renova o Token de Acesso OAuth, se necessário
     */
    private function getOAuthAccessToken(string $providerName): string
    {
        $configKey = new ConfigKey(); 

        $accessToken  = $configKey->findByKey("IMAP_OAUTH_ACCESS_TOKEN")->key_value ?? "";
        $refreshToken = $configKey->findByKey("IMAP_OAUTH_REFRESH_TOKEN")->key_value ?? IMAP_OAUTH_REFRESH_TOKEN;
        $expires      = $configKey->findByKey("IMAP_OAUTH_EXPIRES")->key_value ?? 0;

        // Retorna do cache se for válido
        if (!empty($accessToken) && time() < $expires) {
            return $accessToken;
        }

        // Instancia o provider
        if (strtolower($providerName) === 'google') {
            $provider = new Google([
                'clientId'     => IMAP_OAUTH_CLIENT_ID,
                'clientSecret' => IMAP_OAUTH_CLIENT_SECRET,
            ]);
        } else { 
            $provider = new Azure([
                'clientId'     => IMAP_OAUTH_CLIENT_ID,
                'clientSecret' => IMAP_OAUTH_CLIENT_SECRET,
                'tenantId'     => IMAP_OAUTH_TENANT_ID 
            ]);
        }

        try {
            $newTokens = $provider->getAccessToken('refresh_token', [
                'refresh_token' => $refreshToken,
            ]);
            
            $accessToken = $newTokens->getToken() ?? "";
            $newExpires  = $newTokens->getExpires() ?? time() + 3600;
            
            $this->saveKeyValueToStorage([
                "IMAP_OAUTH_ACCESS_TOKEN" => $accessToken,
                "IMAP_OAUTH_EXPIRES"      => $newExpires,
                "IMAP_OAUTH_EXPIRES_DATE" => date('Y-m-d H:i:s', $newExpires)
            ]);

            return $accessToken;

        } catch (IdentityProviderException $e) {
            throw new Exception("Erro ao renovar o token de acesso IMAP: " . $e->getMessage());
        }
    }

    /**
     * Isola a lógica de validação para manter o método principal limpo
     */
    private function validateTestOptions(array $options): void
    {
        $requiredParams = [
            'MAIL_GET_CERT',
            'MAIL_GET_AUTH_TYPE',
            'MAIL_GET_PASSWORD',
            'IMAP_PROVIDER',
            'MAIL_GET_IMAP_ADDRESS',
            'MAIL_GET_PORT',
            'MAIL_GET_ADDRESS'
        ];

        foreach ($requiredParams as $param) {
            if (!isset($options[$param])) {
                throw new Exception("O parâmetro \"{$param}\" precisa ser informado para o teste de conexão.");
            }
        }
    }

    private function saveKeyValueToStorage(array $data): bool
    {

        foreach ($data as $key => $value) {
            
            $sql = "SELECT key_name, key_value FROM config_keys WHERE key_name = :key_name ";
            
            try {
                $res = Connect::getInstance()->prepare($sql);
                $res->bindValue(":key_name", $key, \PDO::PARAM_STR);
                $res->execute();
                if ($res->rowCount()) {
                    $sql = "UPDATE config_keys SET key_value = :key_value WHERE key_name = :key_name ";
                    $res = Connect::getInstance()->prepare($sql);
                    $res->bindValue(":key_name", $key, \PDO::PARAM_STR);
                    $res->bindValue(":key_value", $value, \PDO::PARAM_STR);
                    return $res->execute();
                }
                $sql = "INSERT INTO config_keys (key_name, key_value) VALUES (:key_name, :key_value) ";
                $res = Connect::getInstance()->prepare($sql);
                $res->bindValue(":key_name", $key, \PDO::PARAM_STR);
                $res->bindValue(":key_value", $value, \PDO::PARAM_STR);
                return $res->execute();

            } catch (Exception $e) {
                error_log('Error: ' . $e->getMessage());
                return false;
            }
            
        }
        return false;
    }


}