<?php

namespace OcomonApi\Models;

use CoffeeCode\DataLayer\DataLayer;

/**
 * OcoMon Api | Class ConfigKey Active Record Pattern
 *
 * @author Flávio Ribeiro <flaviorib@gmail.com>
 * @package OcomonApi\Models
 */
class ConfigKey extends DataLayer
{

    /**
     * ConfigKey constructor.
     */
    public function __construct()
    {
        parent::__construct("config_keys", ["key_name"], "id", false);
    }


    /**
     * @param string $key_name
     * @param string $columns
     * @return null|ConfigKey
     */
    public function findByKey(string $key_name, string $columns = "*"): ?ConfigKey
    {
        $find = $this->find("key_name = :key_name", "key_name={$key_name}", $columns);
        
        if (!$find)
            return null;
        
        return $find->fetch();
    }
}