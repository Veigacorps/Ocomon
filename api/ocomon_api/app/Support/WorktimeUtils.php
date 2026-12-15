<?php

namespace OcomonApi\Support;


class WorktimeUtils
{

    private \PDO $conn;
    /** * @var array Armazena os IDs dos status que pausam o tempo como chaves do array 
     */
    private array $frozenStatuses = [];

    public function __construct(\PDO $conn)
    {
        $this->conn = $conn;
    }


    /**
     * List Worktime profile data to be used as parameter in Worktime class
     */
    public function getWorktimeData(?int $id): array
    {

        $defaultProfileId = (isset($id) && !empty($id)) ? $id : $this->getDefaultProfileId();

        $sql = "SELECT * FROM worktime_profiles WHERE id = :id";
        $stmt = $this->conn->prepare($sql);
        $stmt->bindParam(':id', $defaultProfileId, \PDO::PARAM_INT);
        $stmt->execute();
        $worktimeProfile = $stmt->fetch();

        $worktime = array();
        

        if ($worktimeProfile) {

            // $arrayWorktime = (array) $worktimeProfile->data();
            $arrayWorktime = (array) $worktimeProfile;
            
            $worktime['247'] = ($arrayWorktime["247"] == 1 ? (bool)true : (bool)false);

            $worktime['week']['iniTimeHour'] = $arrayWorktime['week_ini_time_hour'] ?? 0;
            $worktime['week']['iniTimeMinute'] = $arrayWorktime['week_ini_time_minute'] ?? 0;
            $worktime['week']['endTimeHour'] = $arrayWorktime['week_end_time_hour'] ?? 23;
            $worktime['week']['endTimeMinute'] = $arrayWorktime['week_end_time_minute'] ?? 59;
            $worktime['week']['dayFullWorkTime'] = (int)$arrayWorktime['week_day_full_worktime'] ?? 1440;
            $worktime['week']['dayFullWorkTimeInSecs'] = $arrayWorktime['week_day_full_worktime'] * 60;

            $worktime['sat']['iniTimeHour'] = $arrayWorktime['sat_ini_time_hour'] ?? 0;
            $worktime['sat']['iniTimeMinute'] = $arrayWorktime['sat_ini_time_minute'] ?? 0;
            $worktime['sat']['endTimeHour'] = $arrayWorktime['sat_end_time_hour'] ?? 23;
            $worktime['sat']['endTimeMinute'] = $arrayWorktime['sat_end_time_minute'] ?? 59;
            $worktime['sat']['dayFullWorkTime'] = (int)$arrayWorktime['sat_day_full_worktime'] ?? 1440;
            $worktime['sat']['dayFullWorkTimeInSecs'] = $arrayWorktime['sat_day_full_worktime'] * 60;

            $worktime['sun']['iniTimeHour'] = $arrayWorktime['sun_ini_time_hour'] ?? 0;
            $worktime['sun']['iniTimeMinute'] = $arrayWorktime['sun_ini_time_minute'] ?? 0;
            $worktime['sun']['endTimeHour'] = $arrayWorktime['sun_end_time_hour'] ?? 23;
            $worktime['sun']['endTimeMinute'] = $arrayWorktime['sun_end_time_minute'] ?? 59;
            $worktime['sun']['dayFullWorkTime'] = (int)$arrayWorktime['sun_day_full_worktime'] ?? 1440;
            $worktime['sun']['dayFullWorkTimeInSecs'] = $arrayWorktime['sun_day_full_worktime'] * 60;
            

            $worktime['off']['iniTimeHour'] = $arrayWorktime['off_ini_time_hour'] ?? 0;
            $worktime['off']['iniTimeMinute'] = $arrayWorktime['off_ini_time_minute'] ?? 0;
            $worktime['off']['endTimeHour'] = $arrayWorktime['off_end_time_hour'] ?? 23;
            $worktime['off']['endTimeMinute'] = $arrayWorktime['off_end_time_minute'] ?? 59;
            $worktime['off']['dayFullWorkTime'] = (int)$arrayWorktime['off_day_full_worktime'] ?? 1440;
            $worktime['off']['dayFullWorkTimeInSecs'] = $arrayWorktime['off_day_full_worktime'] * 60;
        }

        return (array) $worktime;
    }

    private function getDefaultProfileId(): int
    {
        $sql = "SELECT id FROM worktime_profiles WHERE is_default = 1";
        $stmt = $this->conn->query($sql);
        $row = $stmt->fetch();
        return $row['id'];
    }



    public function getHolidays()
    {

        $data = array();
        $year = date('Y');
        $holidayYear = (int) $year;
        /* Para os casos de feriados fixos, o array adiciona as datas para os 5 anos 
        anteriores do ano atual e também para os 5 anos seguintes */
        $yearBase = $holidayYear - 5;
        $yearLimit = $holidayYear + 5;

        $sql = "SELECT 
                    date_format(data_feriado, '%Y') ano, 
                    date_format(data_feriado, '%m' ) mes, 
                    date_format(data_feriado, '%d' ) dia, 
                    fixo_feriado fixo
                FROM feriados ORDER BY data_feriado ";
        $sql = $this->conn->prepare($sql);
        $sql->execute();

        foreach ($sql->fetchAll(\PDO::FETCH_ASSOC) as $row) {

            if ($row['fixo']) {
                for ($i = $yearBase; $i <= $yearLimit; $i++) {
                    $data[] = $i . '-' . $row['mes'] . '-' . $row['dia'];
                }
            } else
                $data[] = $row['ano'] . '-' . $row['mes'] . '-' . $row['dia'];
        }
        return (array)$data;
    }



    public function daysFullWorkTime(string $startTime, string $endTime, bool $fullTime = false)
    {
        //Presets - 24/7
        if ($fullTime === true) {
            return 1440;
        }

        $startTime = new \DateTime($startTime);
        $endTime = new \DateTime($endTime);

        $diff = $startTime->diff($endTime);

        $min = $diff->i;
        $hour = $diff->h * 60;

        /** The only case when the result should return 1439 is from 00:00 to 23h59, but this represents a full day,
         * so its changed to 1440 for the best representation of a full day
         */
        return ((($min + $hour == 1439) ? 1440 : $min + $hour)); //in minutes
    }


    /**
     * Retorna o tempo absoluto entre duas datas
     * Formato do retorno: x anos x meses x dias x horas x minutos x segundos
     * $startTime: data de início do período
     * $endTime: data de fim do feríodo
    */
    public function absoluteTime(string $startTime, string $endTime)
    {

        $time1 = strtotime($startTime);
        $time2 = strtotime($endTime);
        $inSeconds = $time2 - $time1;


        $startTime = new \DateTime($startTime);
        $endTime = new \DateTime($endTime);

        $diff = $startTime->diff($endTime);

        $years = ($diff->y ? $diff->y : '');
        $months = ($diff->m ? $diff->m : '');
        $days = ($diff->d ? $diff->d : '');
        $hours = ($diff->h ? $diff->h : '');
        $minutes = ($diff->i ? $diff->i : '');
        $seconds = ($diff->s ? $diff->s : '');

        $inTime = "";

        $inTime = (!empty($years) ? $years . "a " : '');
        $inTime .= (!empty($months) ? $months . "m " : '');
        $inTime .= (!empty($days) ? $days . "d " : '');
        $inTime .= (!empty($hours) ? $hours . "h " : '');
        $inTime .= (!empty($minutes) ? $minutes . "m " : '');
        $inTime .= (!empty($seconds) ? $seconds . "s " : '');

        $output = [];
        $output['inTime'] = (!empty(trim($inTime)) ? trim($inTime) : '0s');
        $output['inSeconds'] = $inSeconds;

        return $output;
    }



    /** 
     * Retorna o código do perfil de jornada de trabalho
     * int $baseMode = 2: int valor da chave conf_wt_areas na tabela config - sessão-> $_SESSION['s_wt_areas']
     * $ticket: número do chamado
     * $specific: ignora os demais parâmetros e retorna diretamente o codigo de perfil passado
     *para os casos de determinar o perfil de jornada diretamente no chamado
     */
    public function getProfileCod(int $baseMode, int $ticket, ?int $specific = null): ?int
    {
        if ($specific) {
            return $specific;
        }
        $defaultProfile = $this->getDefaultProfileId();

        /* Pega a área destino e o usuário solicitante do chamado */
        $sql = "SELECT sistema, aberto_por FROM ocorrencias WHERE numero = :ticket ";

        try {
            $result = $this->conn->prepare($sql);
            $result->execute(array(':ticket' => $ticket));

            $row = $result->fetch();
        } catch (\Exception $e) {
            $errorMsg = sprintf(
                "Error in %s (File: %s, Line: %d): %s",
                __METHOD__,
                $e->getFile(),
                $e->getLine(),
                $e->getMessage()
            );
            error_log($errorMsg);
            return false;
        }
        
        if ($baseMode == 1) { //Área de origem do chamado - nesse caso, baseado no usuário que abriu o chamado
            $sql = "SELECT u.AREA, s.sis_id, w.id  FROM usuarios u, sistemas s, worktime_profiles w 
                WHERE user_id = :aberto_por AND u.AREA = s.sis_id AND s.sis_wt_profile = w.id ";
            try {
                $result = $this->conn->prepare($sql);
                $result->execute(array(':aberto_por' => $row['aberto_por']));
            
                $rowConf1 = $result->fetch();
                return $rowConf1['id'];
            
            } catch (\Exception $e) {
                    $errorMsg = sprintf(
                    "Error in %s (File: %s, Line: %d): %s",
                    __METHOD__,
                    $e->getFile(),
                    $e->getLine(),
                    $e->getMessage()
                );
                error_log($errorMsg);
                return false;
            }
        } 
        
        if ($baseMode == 2) { //Área de atendimento do chamado

            if (empty($row['sistema'])) {
                /* Se o chamado não possuir área, então retorno o perfil definido como padrão */
                return $defaultProfile;
            }

            $sql = "SELECT sis_wt_profile FROM sistemas WHERE sis_id = :sistema ";
            try {
                $result = $this->conn->prepare($sql);
                $result->execute(array(':sistema' => $row['sistema']));
                $rowConf2 = $result->fetch();
                return $rowConf2['sis_wt_profile'] ?? null;
                
            } catch (\Exception $e) {
                $errorMsg = sprintf(
                    "Error in %s (File: %s, Line: %d): %s",
                    __METHOD__,
                    $e->getFile(),
                    $e->getLine(),
                    $e->getMessage()
                );
                error_log($errorMsg);
                return false;
            }
        }
        return $defaultProfile;
    }


    /**
     * Busca no banco de dados todos os IDs de status que configuram pausa de relógio.
     */
    public function loadFrozenStatuses(): void
    {
        try {
            // Buscando da tabela onde os status ficam cadastrados
            $sql = "SELECT stat_id FROM status WHERE stat_time_freeze = 1";
            $stmt = $this->conn->query($sql);
            
            if ($stmt) {
                // Retorna um array simples com os IDs: ex: [3, 5, 8]
                $ids = $stmt->fetchAll(\PDO::FETCH_COLUMN);
                
                // Transforma os valores em chaves para busca ultra-rápida O(1)
                // O array vira: [3 => 0, 5 => 1, 8 => 2]
                $this->frozenStatuses = array_flip($ids);
            }
        } catch (\PDOException $e) {
            error_log("Erro ao carregar status congelados: " . $e->getMessage());
            // Dependendo da sua regra de negócio, você pode lançar uma exception ou manter vazio
        }
    }

    /**
     * Verifica de forma otimizada na memória se o status pausa o relógio.
     */
    public function isStatusFreeze(?int $statusId): bool
    {
        if ($statusId === null) {
            return false;
        }
        
        // A verificação via isset é instantânea e não onera o processamento
        return isset($this->frozenStatuses[$statusId]);
    }


    /**
     * Retorna codigos de identificacao sobre o resultado de SLA para o chamado
     * 1: sem definicao | 2: Dentro do SLA | 3: Dentro da tolerância excendente | 4: Excedeu
     * $definedSLA: sla definido para o chamado (em minutos)
     * $ticketLifetime: tempo de vida do chamado em segundos (retornado pela classe Worktime)
     * $tolerance: percentual de tolerância sobre os tempos definidos para o SLA
     */
    public function getSlaResult(int $ticketLifetime, int $tolerance, ?int $definedSLA)
    {

        if (empty($definedSLA)) {
            return 1; /* Não identificado */
        }

        if ($ticketLifetime <= (($definedSLA * 60))) {
            return 2; /* Dentro do SLA */
        }

        if ($ticketLifetime <= (($definedSLA * 60) + (($definedSLA * 60) * $tolerance / 100))) {
            return 3; /* Dentro da tolerância excendente */
        }

        return 4; /* Excedeu o SLA */
    }


    /**
     * Retorna os indicadores visuais de SLA
     * $definedSLA: sla definido para o chamado (em minutos)
     * $ticketLifetime: tempo de vida do chamado em segundos (retornado pela classe Worktime)
     * $tolerance: percentual de tolerância sobre os tempos definidos para o SLA
     */
    public function showLedSLA(int $ticketLifetime, int $tolerance, ?int $definedSLA)
    {

        if (empty($definedSLA)) {
            return 'gray-circle.svg';
        }

        if ($ticketLifetime <= (($definedSLA * 60))) {
            return 'green-circle.svg';
        }

        if ($ticketLifetime <= (($definedSLA * 60) + (($definedSLA * 60) * $tolerance / 100))) {
            return 'yellow-circle.svg';
        }

        return 'red-circle.svg';
    }


}
