<?php

namespace OcomonApi\DatabaseClasses;
use OcomonApi\Exceptions\ValidationException;

abstract class BaseRepository
{
    protected \PDO $db;
    
    // Propriedades que as classes filhas deverão preencher
    protected string $tableName = '';
    protected string $primaryKey = 'id';
    protected array $allowedFields = [];
    protected array $requiredFields = [];
    protected array $uniqueFields = []; 

    public function __construct(\PDO $db)
    {
        $this->db = $db;
    }


    /**
     * Busca um registro específico pelo ID.
     */
    public function find(int $id, array $columns = ['*']): ?array
    {
        $cols = implode(', ', $columns);
        $sql = "SELECT {$cols} FROM {$this->tableName} WHERE {$this->primaryKey} = :id";
        
        $stmt = $this->db->prepare($sql);
        $stmt->bindParam(':id', $id, \PDO::PARAM_INT);
        $stmt->execute();
        
        $result = $stmt->fetch(\PDO::FETCH_ASSOC);
        return $result ?: null;
    }


    /**
     * Lista todos os registros (com paginação e filtros opcionais no futuro).
     */
    public function findAll(): array
    {
        $sql = "SELECT * FROM {$this->tableName}";
        $stmt = $this->db->query($sql);
        return $stmt->fetchAll(\PDO::FETCH_ASSOC) ?: [];
    }


    /**
     * Exclui um registro fisicamente pelo ID.
     */
    public function delete(int $id): bool
    {
        $sql = "DELETE FROM {$this->tableName} WHERE {$this->primaryKey} = :id";
        $stmt = $this->db->prepare($sql);
        $stmt->bindParam(':id', $id, \PDO::PARAM_INT);
        return $stmt->execute() && $stmt->rowCount() > 0;
    }


    /**
     * Orquestra a inserção ou atualização de registros.
     */
    public function save(?int $id, array $keyValues): ?int
    {
        try {
            // 1. Limpa o array removendo chaves que não existem na tabela (Segurança)
            $cleanData = $this->filterAllowedFields($keyValues);

            if (empty($cleanData)) {
                throw new ValidationException("Nenhum dado válido fornecido para operação no banco.");
            }

            $this->validateUniqueFields($cleanData, $id);

            // 2. Decide entre CREATE e UPDATE
            if ($id === null) {
                // No CREATE, exigimos todos os campos obrigatórios
                $this->validateRequiredFields($cleanData);
                return $this->create($cleanData);
            } else {
                // No UPDATE, atualizamos apenas o que foi enviado no array
                return $this->update($id, $cleanData);
            }

        } catch (ValidationException $e) {
            // SE FOR ERRO DE VALIDAÇÃO: Nós lançamos a exceção para cima novamente!
            // O controlador vai capturar isso e mostrar para o usuário.
            throw $e; 

        } catch (\Exception $e) {
            // Utilizando o seu padrão de tratamento de erro
            $this->logDatabaseError($e, __METHOD__);
            return null; 
        }
    }

    /**
     * Constrói e executa o INSERT dinâmico.
     */
    private function create(array $data): int
    {
        $columns = implode(', ', array_keys($data));
        $placeholders = ':' . implode(', :', array_keys($data));

        $sql = "INSERT INTO {$this->tableName} ({$columns}) VALUES ({$placeholders})";
        
        $stmt = $this->db->prepare($sql);
        $stmt->execute($data);

        // Retorna o ID gerado (dependendo do banco, pode requerer o nome da sequence no PostgreSQL)
        return (int) $this->db->lastInsertId();
    }

    /**
     * Constrói e executa o UPDATE dinâmico.
     */
    private function update(int $id, array $data): int
    {
        $setClauses = [];
        foreach (array_keys($data) as $key) {
            $setClauses[] = "{$key} = :{$key}";
        }
        $setString = implode(', ', $setClauses);

        $sql = "UPDATE {$this->tableName} SET {$setString} WHERE {$this->primaryKey} = :primary_key_value";

        $stmt = $this->db->prepare($sql);
        
        // Adiciona o ID aos parâmetros que serão "bindados"
        $data['primary_key_value'] = $id;
        $stmt->execute($data);

        return $id;
    }

    /**
     * Retorna apenas os campos presentes no array $allowedFields.
     */
    private function filterAllowedFields(array $data): array
    {
        return array_intersect_key($data, array_flip($this->allowedFields));
    }

    /**
     * Valida se todas as chaves obrigatórias estão presentes.
     */
    private function validateRequiredFields(array $data): void
    {
        $missingFields = array_diff($this->requiredFields, array_keys($data));
        if (!empty($missingFields)) {
            $fields = implode(', ', $missingFields);
            throw new ValidationException("Campos obrigatórios ausentes: {$fields}");
        }
    }


    /**
     * Verifica se os valores informados para campos únicos já existem no banco.
     */
    private function validateUniqueFields(array $data, ?int $currentId = null): void
    {
        // Se a classe filha não definiu campos únicos, apenas ignora
        if (empty($this->uniqueFields)) {
            return;
        }

        foreach ($this->uniqueFields as $field) {
            // Só verifica se o campo estiver presente no array de dados enviado
            if (array_key_exists($field, $data)) {
                $value = $data[$field];
                
                // Prepara a consulta base
                $sql = "SELECT COUNT(1) FROM {$this->tableName} WHERE {$field} = :value";
                $params = [':value' => $value];

                // Se for um UPDATE, precisamos excluir o registro atual da busca
                if ($currentId !== null) {
                    $sql .= " AND {$this->primaryKey} != :current_id";
                    $params[':current_id'] = $currentId;
                }

                $stmt = $this->db->prepare($sql);
                $stmt->execute($params);
                
                if ($stmt->fetchColumn() > 0) {
                    throw new ValidationException("O valor '{$value}' já está em uso para o campo '{$field}'.");
                }
            }
        }
    }



    /**
     * Registro no php_error_log
     */
    protected function logDatabaseError(\Exception $e, string $method): void
    {
        $errorMsg = sprintf(
            "Error in %s (File: %s, Line: %d): %s",
            $method,
            $e->getFile(),
            $e->getLine(),
            $e->getMessage()
        );
        error_log($errorMsg);
    }
}
