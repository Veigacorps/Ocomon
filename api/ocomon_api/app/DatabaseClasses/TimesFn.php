<?php

namespace OcomonApi\DatabaseClasses;

class TimesFn
{
    /* 
        CREATE TABLE `sla_solucao` (
        `slas_cod` int(4) NOT NULL,
        `slas_tempo` int(6) NOT NULL DEFAULT 0,
        `slas_desc` varchar(15) NOT NULL DEFAULT '',
        `seconds` int(11) GENERATED ALWAYS AS (`slas_tempo` * 60) VIRTUAL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_general_ci COMMENT='Tabela de SLAs de tempo de solução';

        ALTER TABLE `sla_solucao`
        ADD PRIMARY KEY (`slas_cod`),
        ADD KEY `slas_tempo` (`slas_tempo`),
        ADD KEY `slas_tempo_2` (`slas_tempo`);
        
        ALTER TABLE `sla_solucao`
        MODIFY `slas_cod` int(4) NOT NULL AUTO_INCREMENT;
    */
    
    
    private \PDO $conn;

    public function __construct(\PDO $conn)
    {
        $this->conn = $conn;
    }

    /**
     * getTimesForSLAs
     * Retorna a lista de tempos cadastrados ou um registro específico
     *
     * @param int|null $id
     * 
     * @return array
     */
    public function getTimesForSLAs (?int $id = null): array
    {
        $params = [];
        $terms = "";
        if ($id) {
            $terms = "WHERE slas_cod = :id";
            $params = [':id' => $id];
        }

        try {
            $sql = "SELECT * FROM sla_solucao {$terms}";
            $stmt = $this->conn->prepare($sql);
            $stmt->execute($params);

            if ($id) {
                return $stmt->fetch();
            }

            return $stmt->fetchAll();
        } catch(\Exception $e) {
            logDatabaseError($e, __METHOD__);
            return [];
        }
    }


    public function updateTimeForSLA (int $id, array $keyValues): bool
    {
        $mandatoryKeys = ['slas_tempo', 'slas_desc'];

        foreach ($mandatoryKeys as $key) {
            if (!isset($keyValues[$key])) {
                return false;
            }
        }

        $validKeys = ['slas_tempo', 'slas_desc'];


        try {
            $sql = "UPDATE sla_solucao SET slas_tempo = :slas_tempo, slas_desc = :slas_desc WHERE slas_cod = :slas_cod";
            $stmt = $this->conn->prepare($sql);
            $stmt->bindParam(':slas_tempo', $keyValues['slas_tempo'], \PDO::PARAM_INT);
            $stmt->bindParam(':slas_desc', $keyValues['slas_desc'], \PDO::PARAM_STR);
            $stmt->bindParam(':slas_cod', $id, \PDO::PARAM_INT);
            $stmt->execute();
            return true;
        } catch(\Exception $e) {
            logDatabaseError($e, __METHOD__);
            return false;
        }
    }


}
