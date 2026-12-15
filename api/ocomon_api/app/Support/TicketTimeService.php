<?php
namespace OcomonApi\Support;

use OcomonApi\Support\WorkTimeCalculator;
// use OcomonApi\Support\WorktimeUtils;

class TicketTimeService
{
    private \PDO $conn;
    private WorkTimeCalculator $calculator;
    
    /** * @var array Armazena os IDs dos status que pausam o tempo como chaves do array 
     */
    private array $frozenStatuses = [];

    public function __construct(\PDO $conn, WorkTimeCalculator $calculator)
    {
        $this->conn = $conn;
        $this->calculator = $calculator;
        
        // Carrega os status na memória assim que o serviço for instanciado
        $this->loadFrozenStatuses();
    }

    /**
     * Busca no banco de dados todos os IDs de status que configuram pausa de relógio.
     */
    private function loadFrozenStatuses(): void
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


    private function secToTime(int $seconds): string
    {
        $time = array("seconds" => 0, "minutes" => 0, "hours" => 0, "verbose" => "");
        $time['seconds'] = $seconds % 60;
        $seconds = ($seconds - $time['seconds']) / 60;
        $time['minutes'] = $seconds % 60;
        $time['hours'] = ($seconds - $time['minutes']) / 60;
        
        $time['verbose'] = $time['hours'] . "h " . $time['minutes'] . "m " . $time['seconds'] . "s";

        return $time['verbose'];
    }


    private function getFractionalHours(int $seconds): float 
    {
        return round($seconds / 3600, 3);
    }



    /**
     * Calcula o tempo útil de resposta e solução do chamado.
     */
    public function getTicketTimeInfo(int $ticketId, string $openDate, ?string $responseDate, ?string $closureDate, ?int $ticketStatus): array
    {
        $solutionSeconds = 0;
        $responseSeconds = 0;
        
        $hasResponseDate = !empty($responseDate);
        $dateResponseTs = $hasResponseDate ? strtotime($responseDate) : 0;
        $foundResponse = false;

        $sql = "SELECT status_id, date_start, date_stop FROM tickets_stages WHERE ticket = :ticket ORDER BY date_start ASC";
        $stmt = $this->conn->prepare($sql);
        $stmt->bindParam(':ticket', $ticketId, \PDO::PARAM_INT);
        $stmt->execute();
        $stages = $stmt->fetchAll(\PDO::FETCH_ASSOC);

        $now = date("Y-m-d H:i:s");

        if (empty($stages)) {
            // Se o status atual for um status de pausa, paralisa na data de fechamento, resposta ou abertura
            $stopTime = $closureDate ?: ($this->isStatusFreeze($ticketStatus) ? ($responseDate ?: $openDate) : $now);
            $solutionSeconds = $this->calculator->calculateSeconds($openDate, $stopTime);
            
            $respStopTime = $responseDate ?: $now;
            $responseSeconds = $this->calculator->calculateSeconds($openDate, $respStopTime);
        } else {
            foreach ($stages as $stage) {
                // Utiliza a verificação otimizada em memória
                if ($this->isStatusFreeze($stage['status_id'])) {
                    continue; 
                }

                $start = $stage['date_start'];
                $stop = !empty($stage['date_stop']) ? $stage['date_stop'] : $now;

                $solutionSeconds += $this->calculator->calculateSeconds($start, $stop);

                if (!$foundResponse) {
                    $stopTs = strtotime($stop);
                    
                    if ($hasResponseDate && $stopTs >= $dateResponseTs) {
                        $responseSeconds += $this->calculator->calculateSeconds($start, $responseDate);
                        $foundResponse = true;
                    } else {
                        $responseSeconds += $this->calculator->calculateSeconds($start, $stop);
                    }
                }
            }
        }

        $isRunning = $this->calculator->isWorkingHours() && !$this->isStatusFreeze($ticketStatus);

        return [
            'running' => $isRunning ? 1 : 0, 
            'response' => [
                'seconds' => $responseSeconds,
                'time' => $this->secToTime($responseSeconds),
                'fractional_hours' => $this->getFractionalHours($responseSeconds),
            ],
            'solution' => [
                'seconds' => $solutionSeconds,
                'time' => $this->secToTime($solutionSeconds),
                'fractional_hours' => $this->getFractionalHours($solutionSeconds),
            ]
        ];
    }
}
