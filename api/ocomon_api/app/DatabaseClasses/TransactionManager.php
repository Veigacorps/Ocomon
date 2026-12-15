<?php

namespace OcomonApi\DatabaseClasses;

class TransactionManager
{
    private \PDO $db;

    public function __construct(\PDO $db)
    {
        $this->db = $db;
    }

    /**
     * Executa um bloco de código dentro de uma transação PDO.
     * Se tudo der certo, faz o commit. Se ocorrer uma Exception, faz o rollback.
     *
     * @param callable $action A função anônima com as operações do banco.
     * @return mixed O retorno da função anônima.
     * @throws \Exception Relança a exceção após o rollback.
     */
    public function execute(callable $action)
    {
        try {
            $this->db->beginTransaction();
            
            // Executa tudo o que foi passado para a função anônima
            $result = $action();
            
            $this->db->commit();
            return $result;

        } catch (\Exception $e) {
            // Verifica se há uma transação ativa antes de fazer o rollback
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            
            error_log("Rollback executado devido a erro: " . $e->getMessage());
            
            // Lança a exceção novamente para que o controlador/script saiba que falhou
            throw $e; 
        }
    }
}
