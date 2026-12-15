<?php
/*   Copyright 2026 Flávio Ribeiro

This file is part of OCOMON.

OCOMON is free software; you can redistribute it and/or modify
it under the terms of the GNU General Public License as published by
the Free Software Foundation; either version 3 of the License, or
(at your option) any later version.

OCOMON is distributed in the hope that it will be useful,
but WITHOUT ANY WARRANTY; without even the implied warranty of
MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
GNU General Public License for more details.

You should have received a copy of the GNU General Public License
along with Foobar; if not, write to the Free Software
Foundation, Inc., 59 Temple Place, Suite 330, Boston, MA  02111-1307  USA
*/

namespace OcomonApi\Support;

class WorkTimeCalculator
{
    private array $workTimes;
    private array $holidays;


    public function __construct(array $workTimes, array $holidays)
    {
        $this->workTimes = $workTimes;
        // OTIMIZAÇÃO CRÍTICA: Transforma as datas em chaves do array para busca O(1)
        // Ex: ['2026-12-25' => 0, '2026-01-01' => 1]
        $this->holidays = array_flip(array_map(fn($date) => date("Y-m-d", strtotime($date)), $holidays));
    }

    /**
     * Verifica de forma otimizada se é feriado
     */
    private function isHoliday(string $date): bool
    {
        return isset($this->holidays[date("Y-m-d", strtotime($date))]);
    }

    /**
     * Calcula o tempo útil exato em segundos entre duas datas.
     * Substitui os métodos startTimer/stopTimer que guardavam estado.
     */
    public function calculateSeconds(string $startDate, string $endDate): int
    {
        $start = new \DateTime($startDate);
        $end = new \DateTime($endDate);

        // Se o evento começou e terminou após o término, inverte ou zera
        // Dependendo da sua regra, se start > end, pode retornar 0
        if ($start > $end) {
            return 0; 
        }

        // 1. Cenário Mais Simples: Início e Fim no mesmo dia
        if ($start->format('Y-m-d') === $end->format('Y-m-d')) {
            // O método treatSameDay agora deve retornar apenas os segundos (int)
            return $this->treatSameDay($start, $end);
        }

        // 2. Cenário Complexo: Dias diferentes
        // Calcula o tempo útil restante do primeiro dia (a partir do momento de abertura)
        $firstDaySeconds = $this->treatPartDay($start, "INI");
        
        // Calcula o tempo útil percorrido no último dia (até o momento de fechamento/resposta)
        $lastDaySeconds = $this->treatPartDay($end, "END");

        $fullDaysSeconds = 0;

        // Busca o sumário de dias inteiros que existem ENTRE o primeiro e o último dia
        $summary = $this->getFullDaysSummary($start, $end);

        // 3. Aplica a Matemática se existirem dias completos no meio
        if ($summary['has_full_days']) {
            
            // Coleta os parâmetros de carga horária do array de configurações
            $weekSecs = $this->workTimes['week']['dayFullWorkTimeInSecs'] ?? 0;
            $satSecs = $this->workTimes['sat']['dayFullWorkTimeInSecs'] ?? 0;
            $sunSecs = $this->workTimes['sun']['dayFullWorkTimeInSecs'] ?? 0;
            $offSecs = $this->workTimes['off']['dayFullWorkTimeInSecs'] ?? 0;

            // Dias de Semana Líquidos (Total de dias úteis da semana menos os feriados que caíram neles)
            $liquidWeekdays = $summary['weekdays'] - $summary['off_weekdays'];
            $fullDaysSeconds += ($liquidWeekdays * $weekSecs);

            // Sábados Líquidos
            $liquidSaturdays = $summary['saturdays'] - $summary['off_saturdays'];
            $fullDaysSeconds += ($liquidSaturdays * $satSecs);

            // Domingos Líquidos
            $liquidSundays = $summary['sundays'] - $summary['off_sundays'];
            $fullDaysSeconds += ($liquidSundays * $sunSecs);
            
            // Feriados (Caso o expediente preveja alguma carga horária para feriados)
            $fullDaysSeconds += ($summary['total_holidays'] * $offSecs);
        }

        // 4. Retorna a soma final absoluta
        return $firstDaySeconds + $fullDaysSeconds + $lastDaySeconds;
    }



    /**
     * Substitui a lógica complexa de checar se está rodando "+1 / -1 segundo"
     * Simplesmente verifica se o momento atual (ou data fornecida) está no expediente.
     */
    public function isWorkingHours(\DateTime $date = new \DateTime()): bool
    {
        $dateStr = $date->format("Y-m-d");
        if ($this->isHoliday($dateStr)) {
            return false;
        }

        $index = $this->dayIndex($date->format("Y-m-d H:i:s"));
        if (!isset($this->workTimes[$index])) {
            return false;
        }

        $timeHour = (int)$date->format("H");
        $timeMin = (int)$date->format("i");

        $iniHour = $this->workTimes[$index]['iniTimeHour'] ?? 0;
        $iniMin = $this->workTimes[$index]['iniTimeMinute'] ?? 0;
        $endHour = $this->workTimes[$index]['endTimeHour'] ?? 0;
        $endMin = $this->workTimes[$index]['endTimeMinute'] ?? 0;

        $currentMinutes = ($timeHour * 60) + $timeMin;
        $startMinutes = ($iniHour * 60) + $iniMin;
        $endMinutes = ($endHour * 60) + $endMin;

        return ($currentMinutes >= $startMinutes && $currentMinutes <= $endMinutes);
    }

    /**
     * Identifica e sumariza os dias completos existentes ENTRE a data inicial e final.
     * Substitui os antigos métodos hasFullDays, countWeekendDays e countInnerHolidays.
     */
    private function getFullDaysSummary(\DateTime $start, \DateTime $end): array
    {
        $summary = [
            'has_full_days' => false,
            'weekdays' => 0, 
            'saturdays' => 0, 
            'sundays' => 0,
            'off_weekdays' => 0, 
            'off_saturdays' => 0, 
            'off_sundays' => 0, 
            'total_holidays' => 0
        ];

        // 1. Clona as datas para não alterar os objetos originais passados por referência
        // 2. Avança 1 dia do início e zera o horário (início do primeiro dia cheio)
        $firstFullDay = (clone $start)->modify('+1 day')->setTime(0, 0, 0);
        
        // 3. Volta 1 dia do final e zera o horário (fim do último dia cheio)
        $lastFullDay = (clone $end)->modify('-1 day')->setTime(0, 0, 0);

        // Se a data do primeiro dia cheio for MAIOR que a do último, 
        // significa que não há dias inteiros no meio (são do mesmo dia ou consecutivos).
        if ($firstFullDay > $lastFullDay) {
            return $summary;
        }

        $summary['has_full_days'] = true;

        // Adiciona 1 dia ao lastFullDay porque a classe DatePeriod exclui o limite final da iteração
        $lastFullDay->modify('+1 day');
        $daterange = new \DatePeriod($firstFullDay, new \DateInterval('P1D'), $lastFullDay);

        foreach ($daterange as $date) {
            $dateStr = $date->format("Y-m-d");
            $dayOfWeek = (int)$date->format("w"); // Retorna de 0 (Domingo) a 6 (Sábado)
            
            // Busca ultrarrápida no array flipado em memória
            $isHoliday = $this->isHoliday($dateStr);

            if ($isHoliday) {
                $summary['total_holidays']++;
            }

            if ($dayOfWeek === 6) { // Sábado
                $summary['saturdays']++;
                if ($isHoliday) $summary['off_saturdays']++;
            } elseif ($dayOfWeek === 0) { // Domingo
                $summary['sundays']++;
                if ($isHoliday) $summary['off_sundays']++;
            } else { // Dia de semana (Segunda a Sexta)
                $summary['weekdays']++;
                if ($isHoliday) $summary['off_weekdays']++;
            }
        }

        return $summary;
    }

    
    /**
     * dayIndex - Retorna o índice que será utilizado para a leitura e normalização dos horários
     * no array de referência. O índice será 'week' para os dias da semana, 'sat' para sábados e
     * 'sun' para domingos
     * 
     * @param string $date
     * 
     * @return string
     */
    private function dayIndex(string $date): string
    {
        $dayOfWeek = (int) date("w", strtotime($date));
        
        if ($dayOfWeek === 6) {
            return "sat";
        }
        if ($dayOfWeek === 0) {
            return "sun";
        }
        
        return "week";
    }



    /**
     * secToTime
     *
     * @param integer $secs
     * 
     * @return array
     */
    private function secToTime(int $secs): array
    {
        $time = array("seconds" => 0, "minutes" => 0, "hours" => 0, "verbose" => "");
        $time['seconds'] = $secs % 60;
        $secs = ($secs - $time['seconds']) / 60;
        $time['minutes'] = $secs % 60;
        $time['hours'] = ($secs - $time['minutes']) / 60;
        
        $time['verbose'] = $time['hours'] . "h " . $time['minutes'] . "m " . $time['seconds'] . "s";

        return $time;
    }



    /**
     * Calcula os segundos úteis da ponta inicial (INI) ou final (END) de um período.
     */
    private function treatPartDay(\DateTime $date, string $point = "INI"): int
    {
        $dateStr = $date->format('Y-m-d');
        $index = $this->isHoliday($dateStr) ? 'off' : $this->dayIndex($date->format('Y-m-d H:i:s'));

        if (!isset($this->workTimes[$index])) {
            return 0;
        }

        $profile = $this->workTimes[$index];
        
        $limitStart = (clone $date)->setTime($profile['iniTimeHour'] ?? 0, $profile['iniTimeMinute'] ?? 0, 0);
        
        // Lógica corrigida para o limite final
        if (($profile['endTimeHour'] ?? 0) == 23 && ($profile['endTimeMinute'] ?? 0) == 59) {
            // Se o expediente fecha às 23:59, o limite matemático exato para obter 86400s 
            // é a meia-noite (00:00:00) do dia seguinte.
            $limitEnd = (clone $date)->modify('+1 day')->setTime(0, 0, 0);
        } else {
            // Caso contrário, usa a hora e minuto configurados normalmente
            $limitEnd = (clone $date)->setTime($profile['endTimeHour'] ?? 0, $profile['endTimeMinute'] ?? 0, 0);
        }

        if ($point === "INI") {
            // Queremos o tempo da data do evento até o FIM do expediente.
            // Trava a data para não estourar os limites.
            $effectiveStart = max($date, $limitStart);
            $effectiveStart = min($effectiveStart, $limitEnd);
            
            return $limitEnd->getTimestamp() - $effectiveStart->getTimestamp();
        } else {
            // Ponto === "END"
            // Queremos o tempo do INÍCIO do expediente até a data do evento.
            $effectiveEnd = max($date, $limitStart);
            $effectiveEnd = min($effectiveEnd, $limitEnd);
            
            return $effectiveEnd->getTimestamp() - $limitStart->getTimestamp();
        }
    }

    /**
     * Calcula os segundos úteis quando o início e o fim ocorrem no mesmo dia.
     */
    private function treatSameDay(\DateTime $start, \DateTime $end): int
    {
        $dateStr = $start->format('Y-m-d');
        
        // Define o perfil do dia (semana, sábado, domingo ou feriado)
        $index = $this->isHoliday($dateStr) ? 'off' : $this->dayIndex($start->format('Y-m-d H:i:s'));

        if (!isset($this->workTimes[$index])) {
            return 0; // Prevenção caso o perfil não exista
        }

        $profile = $this->workTimes[$index];
        
        // Cria os limites rígidos do expediente para o dia atual
        $limitStart = (clone $start)->setTime($profile['iniTimeHour'] ?? 0, $profile['iniTimeMinute'] ?? 0, 0);

        // Lógica corrigida para o limite final
        if (($profile['endTimeHour'] ?? 0) == 23 && ($profile['endTimeMinute'] ?? 0) == 59) {
            // Se o expediente fecha às 23:59, o limite matemático exato para obter 86400s 
            // é a meia-noite (00:00:00) do dia seguinte.
            $limitEnd = (clone $start)->modify('+1 day')->setTime(0, 0, 0);
        } else {
            // Caso contrário, usa a hora e minuto configurados normalmente
            $limitEnd = (clone $start)->setTime($profile['endTimeHour'] ?? 0, $profile['endTimeMinute'] ?? 0, 0);
        }

        // Trava a data inicial: não pode ser antes do início do turno, nem depois do fim
        $effectiveStart = max($start, $limitStart);
        $effectiveStart = min($effectiveStart, $limitEnd);

        // Trava a data final: não pode ser antes do início do turno, nem depois do fim
        $effectiveEnd = max($end, $limitStart);
        $effectiveEnd = min($effectiveEnd, $limitEnd);

        // Se após as travas o início for maior ou igual ao fim (ocorreu fora do expediente), tempo útil é zero
        if ($effectiveStart >= $effectiveEnd) {
            return 0;
        }

        // Retorna a diferença absoluta em segundos usando timestamps
        return $effectiveEnd->getTimestamp() - $effectiveStart->getTimestamp();
    }


    /**
    * isSunday
    *
    * @param string $date
    * 
    * @return bool
    */
    function isSunday(string $date): bool
    {
        if (date("l", strtotime($date)) == "Sunday"){
            return true;
        }
        return false;
    }

    /**
    * isSaturday
    *
    * @param string $date
    * 
    * @return bool
    */
    function isSaturday(string $date): bool
    {
        if (date("l", strtotime($date)) == "Saturday"){
            return true;
        }
        return false;
    }








}
