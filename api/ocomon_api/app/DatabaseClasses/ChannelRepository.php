<?php

namespace OcomonApi\DatabaseClasses;

class ChannelRepository extends BaseRepository
{
    // Definimos as propriedades da tabela específica
    protected string $tableName = 'channels';
    protected string $primaryKey = 'id';
    
    // Todos os campos que existem e podem ser manipulados na tabela
    protected array $allowedFields = [
        'name', 
        'is_default', 
        'only_set_by_system' 
    ];

    // Os campos que o banco/regra de negócio não aceita serem nulos no INSERT
    protected array $requiredFields = [
        'name'
    ];

    // Os campos que o banco/regra de negócio nao aceita serem duplicados
    protected array $uniqueFields = [
        'name'
    ];


    /**
     * MÉTODO EXCLUSIVO: Retorna qual é o canal padrão do sistema.
     */
    public function getDefaultChannel(): ?array
    {
        $sql = "SELECT * FROM {$this->tableName} WHERE is_default = 1 LIMIT 1";
        $stmt = $this->db->query($sql);
        
        $result = $stmt->fetch(\PDO::FETCH_ASSOC);
        return $result ?: null;
    }

    /**
     * MÉTODO EXCLUSIVO: Retorna apenas os canais que não são restritos ao sistema.
     */
    public function getPublicChannels(): array
    {
        $sql = "SELECT * FROM {$this->tableName} WHERE only_set_by_system = 0";
        $stmt = $this->db->query($sql);
        
        return $stmt->fetchAll(\PDO::FETCH_ASSOC) ?: [];
    }


}
