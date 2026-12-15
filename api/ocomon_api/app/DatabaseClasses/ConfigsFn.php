<?php

namespace OcomonApi\DatabaseClasses;

class ConfigsFn
{
    private \PDO $conn;

    public function __construct(\PDO $conn)
    {
        $this->conn = $conn;
    }

    /**
     * Define o valor de uma chave de configuração no banco de dados.
     */
    public function setConfigValue(string $key, ?string $value = null): bool
    {
        $sql = "SELECT key_name, key_value FROM config_keys WHERE key_name = :key_name ";
        try {
            $res = $this->conn->prepare($sql);
            $res->bindParam(':key_name', $key);
            $res->execute();
            
            if ($res->rowCount()) {
                $sql = "UPDATE config_keys SET key_value = :key_value WHERE key_name = :key_name ";
                $res = $this->conn->prepare($sql);
                $res->bindParam(':key_name', $key, \PDO::PARAM_STR);
                $res->bindParam(':key_value', $value, \PDO::PARAM_STR);
                $res->execute();
                return true;
            }

            $sql = "INSERT INTO config_keys (key_name, key_value) VALUES (:key_name, :key_value) ";
            $res = $this->conn->prepare($sql);
            $res->bindParam(':key_name', $key, \PDO::PARAM_STR);
            $res->bindParam(':key_value', $value, \PDO::PARAM_STR);
            $res->execute();
            return true;

        } catch (\Exception $e) {
            error_log("Error in ConfigsFn::setConfigValue: " . $e->getMessage());
            return false;
        }
    }



    /**
     * getConfigValue
     * Retorna o valor da chave de configuração informada - Configurações estendidas
     * @param string $key
     * @return string | null
     */
    public function getConfigValue (string $key): ?string
    {
        $sql = "SELECT key_value FROM config_keys WHERE key_name = :key_name ";
        try {
            $res = $this->conn->prepare($sql);
            $res->bindParam(':key_name', $key);
            $res->execute();
            
            if ($res->rowCount()) {
                return $res->fetch()['key_value'];
            }
            return null;
        }
        catch (\Exception $e) {
            error_log("Error in ConfigsFn::getConfigValue: " . $e->getMessage());
            return null;
        }
    }


    public function configKeyExists (string $key): bool
    {
        $sql = "SELECT key_name FROM config_keys WHERE key_name = :key_name ";
        try {
            $res = $this->conn->prepare($sql);
            $res->bindParam(':key_name', $key);
            $res->execute();
            
            if ($res->rowCount()) {
                return true;
            }
            return false;
        }
        catch (\Exception $e) {
            error_log("Error in ConfigsFn::configKeyExists: " . $e->getMessage());
            return false;
        }
    }

    /**
     * getConfigValues
     * Retorna um array com todas as chaves e valores das Configurações estendidas
     * @return array
     */
    public function getConfigValues (): array
    {
        $return = [];
        $notReturn = [];
        
        /* Essas chaves não serão retornadas */
        $notReturn[] = 'API_TICKET_BY_MAIL_TOKEN';
        $notReturn[] = 'MAIL_GET_PASSWORD';

        $sql = "SELECT key_name, key_value FROM config_keys ";
        try {
            $res = $this->conn->prepare($sql);
            $res->execute();
            if ($res->rowCount()) {
                foreach ($res->fetchAll() as $row) {
                    if (!in_array($row['key_name'], $notReturn))
                        $return[$row['key_name']] = $row['key_value'];
                }
            }
            return $return;
        }
        catch (\Exception $e) {
            error_log("Error in ConfigsFn::getConfigValues: " . $e->getMessage());
            return $return;
        }
    }


    /**
     * getConfig
     * Retorna o array com as informações de configuração do sistema
     * @return array
     */
    function getConfig (): array
    {
        $sql = "SELECT * FROM config ";
        try {
            $res = $this->conn->prepare($sql);
            $res->execute();
            if ($res->rowCount())
                return $res->fetch();
            return [];
        }
        catch (\Exception $e) {
            error_log("Error in ConfigsFn::getConfig: " . $e->getMessage());
            return [];
        }
    }



}
