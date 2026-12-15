<?php require_once  __DIR__ . "/" . "../../includes/safe_session.php";
/*  Copyright 2026 Flávio Ribeiro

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
header('Content-Type: application/json; charset=utf-8');
if (!isset($_SESSION['s_logado']) || $_SESSION['s_logado'] == 0) {
    $_SESSION['session_expired'] = 1;
    echo "<script>top.window.location = '../../index.php'</script>";
    exit;
}
/* CSRF PROTECTION */
$receivedToken = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
if (empty($receivedToken) || !hash_equals($_SESSION['csrf_token_ajax'], $receivedToken)) {
    http_response_code(403);
    
    $data = [];
    $data['success'] = false; 
    $data['message'] = message('warning', 'Ooops!', trans('FORM_ALREADY_SENT'), '');

    echo json_encode($data);
    return false;
}
require_once __DIR__ . "/" . "../../includes/classes/ConnectPDO.php";

use includes\classes\AuthNew;
use includes\classes\ConnectPDO;

use OcomonApi\Support\WorkTimeCalculator;
// use OcomonApi\Support\TicketTimeService;
use OcomonApi\Support\WorktimeUtils;


$auth = new AuthNew($_SESSION['s_logado'], $_SESSION['s_nivel'], 3, null, 'OR', 1);
$conn = ConnectPDO::getInstance();

$ticket = treatArrayKeyValue($_POST, 'numero', 'int');
if (empty($ticket)) {
    die('Ticket inválido');
}

$now = date("Y-m-d H:i:s");

$config = getConfig($conn);
$wtUtils = new WorktimeUtils($conn);
$holidays = $wtUtils->getHolidays();

$profileCod = $wtUtils->getProfileCod($_SESSION['s_wt_areas'], $ticket);
$worktimeProfile = $wtUtils->getWorktimeData($profileCod);

// Instancia a calculadora de horas úteis
$calculator = new WorkTimeCalculator($worktimeProfile, $holidays);

// Instancia o serviço de tempo
// $timeService = new TicketTimeService($conn, $calculator);



$data = [
    'stages' => [],
    'treaters' => []
];


// Resolvido o N+1 trazendo as informações da tabela `status` via LEFT JOIN
$sql = "
    SELECT 
        ts.*, 
        s.status AS status_name, 
        s.stat_time_freeze 
    FROM tickets_stages ts
    LEFT JOIN status s ON ts.status_id = s.stat_id
    WHERE ts.ticket = :ticket 
    ORDER BY ts.id ASC
";

try {
    $resultSQL = $conn->prepare($sql);
    $resultSQL->bindParam(':ticket', $ticket, \PDO::PARAM_INT);
    $resultSQL->execute();
} catch (Exception $e) {
    // pdoDebug(DEBUG_MODE, $e);
    logDatabaseError($e, __FUNCTION__);
    return false;
}

if ($resultSQL->rowCount()) {
    foreach ($resultSQL->fetchAll() as $row) {
        
        $date1 = $row['date_start'];
        $date2 = !empty($row['date_stop']) ? $row['date_stop'] : $now;
        
        // Tratamento para status igual a zero (legado antes da tabela ticket_stages)
        $isLegacyZero = ($row['status_id'] == 0);
        $statusName = $isLegacyZero ? 'Indeterminado' : $row['status_name'];
        $freeze = $isLegacyZero ? false : (bool) $row['stat_time_freeze'];

        // Se for status de pausa, envia null para os segundos filtrados
        $filteredSeconds = $freeze ? null : $calculator->calculateSeconds($date1, $date2);

        $absoluteSeconds = $wtUtils->absoluteTime($date1, $date2)['inSeconds'];

        $data['stages'][] = [
            'date_start'       => dateScreen($row['date_start']),
            'date_stop'        => dateScreen($row['date_stop'] ?? ''),
            'filtered_seconds' => $filteredSeconds,
            'absolute_seconds' => $absoluteSeconds,
            'filtered_time'    => (!$filteredSeconds ? TRANS('IS_PAUSE_STATUS') : secToTime($filteredSeconds)['verbose']),
            'absolute_time'    => $wtUtils->absoluteTime($date1, $date2)['inTime'],
            'status'           => $statusName,
            'freeze'           => $freeze // Enviando booleano limpo para o JS
        ];
    }
} else {
    // Tratamento de chamados antigos sem histórico
    $data['stages'][] = [
        'date_start'       => '',
        'date_stop'        => '',
        'filtered_seconds' => null,
        'absolute_seconds' => null,
        'filtered_time'    => null,
        'absolute_time'    => null,
        'status'           => 'Indisponível',
        'freeze'           => false
    ];
}

// Processamento dos Operadores (Treaters)
$ticketTreaters = getTicketTreaters($conn, $ticket);

if (!empty($ticketTreaters)) {
    foreach ($ticketTreaters as $treater) {
        $treaterId = $treater['user_id'];
        $data['treaters'][] = $treater;
        
        $stages = getStagesFromTicket($conn, $ticket, ['treater' => $treaterId, 'panel' => '1']);
        
        $treaterFullSeconds = 0;
        $treaterAbsSeconds = 0;
        
        foreach ($stages as $row) {
            $date1 = $row['date_start'];
            $date2 = !empty($row['date_stop']) ? $row['date_stop'] : $now;

            // Como a calculadora não guarda mais estado, apenas é somado o retorno iterativamente
            $treaterFullSeconds += $calculator->calculateSeconds($date1, $date2);
            $treaterAbsSeconds += $wtUtils->absoluteTime($date1, $date2)['inSeconds'];
        }

        // Armazenamento no array final a soma total em segundos por operador
        $data[$treaterId] = [
            'full_seconds'     => $treaterFullSeconds,
            'absolute_seconds' => $treaterAbsSeconds,
            'fulltime'    => secToTime($treaterFullSeconds)['verbose'],
            'absolutetime'    => secToTime($treaterAbsSeconds)['verbose']
        ];
    }
}
echo json_encode($data);