<?php
/* Copyright 2026 Flávio Ribeiro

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
 */ require_once  __DIR__ . "/" . "../../includes/safe_session.php";

if (!isset($_SESSION['s_logado']) || $_SESSION['s_logado'] == 0) {
    $_SESSION['session_expired'] = 1;
    echo "<script>top.window.location = '../../index.php'</script>";
    exit;
}

require_once __DIR__ . "/" . "../../includes/classes/ConnectPDO.php";

use includes\classes\AuthNew;
$auth = new AuthNew($_SESSION['s_logado'], $_SESSION['s_nivel'], 2, null, 'OR', 1);

use OcomonApi\Support\WorkTimeCalculator;
use OcomonApi\Support\TicketTimeService;
use OcomonApi\Support\WorktimeUtils;
use includes\classes\ConnectPDO;

$conn = ConnectPDO::getInstance();

$wtUtils = new WorktimeUtils($conn);
$holidays = $wtUtils->getHolidays();
$now = date('Y-m-d H:i:s');



$_SESSION['s_page_ocomon'] = htmlspecialchars($_SERVER['PHP_SELF'], ENT_QUOTES, 'UTF-8');

$sess_client = (isset($_SESSION['s_rep_filters']['client']) ? $_SESSION['s_rep_filters']['client'] : '');
$sess_area = (isset($_SESSION['s_rep_filters']['area']) ? $_SESSION['s_rep_filters']['area'] : '-1');
$sess_d_ini = (isset($_SESSION['s_rep_filters']['d_ini']) ? $_SESSION['s_rep_filters']['d_ini'] : date('01/m/Y'));
$sess_d_fim = (isset($_SESSION['s_rep_filters']['d_fim']) ? $_SESSION['s_rep_filters']['d_fim'] : date('d/m/Y'));
$sess_state = (isset($_SESSION['s_rep_filters']['state']) ? $_SESSION['s_rep_filters']['state'] : 1);

$imgsPath = "../../includes/imgs/";
$config = getConfig($conn);
$percLimit = $config['conf_sla_tolerance']; 
$ledGreen = "<img width='20' src='{$imgsPath}green-circle.svg'>";
$ledYellow = "<img width='20' src='{$imgsPath}yellow-circle.svg'>";
$ledRed = "<img width='20' src='{$imgsPath}red-circle.svg'>";
$ledGray = "<img width='20' src='{$imgsPath}gray-circle.svg'>";
$slaIndicatorLabel = [];
$slaIndicatorLabel[1] = trans('SMART_NOT_IDENTIFIED');
$slaIndicatorLabel[2] = trans('SMART_IN_SLA');
$slaIndicatorLabel[3] = trans('SMART_IN_SLA_TOLERANCE');
$slaIndicatorLabel[4] = trans('SMART_OUT_SLA');


$dateParams = [];
$hora_inicio = ' 00:00:00';
$hora_fim = ' 23:59:59';
$caption = "";
$isAdmin = ($_SESSION['s_nivel'] == 1); 
$data = [];
$data['client'] = treatArrayKeyValue($_POST, 'client', 'int');
$data['area'] = treatArrayKeyValue($_POST, 'area', 'int');
$data['startDate'] = treatArrayKeyValue($_POST, 'd_ini');
$data['endDate'] = treatArrayKeyValue($_POST, 'd_fim');
$data['action'] = treatArrayKeyValue($_POST, 'action');
$data['context'] = treatArrayKeyValue($_POST, 'state', 'int') ?? 1;


/** 
* Bloco de filtro de clientes
*/
$noneClient = trans('FILTERED_CLIENT') . ": " . trans('NONE_FILTER') . "&nbsp;&nbsp;";
$clientParams = [];
$clientFilter = "";
$clientName = "";
if ($data['client']) {
    $clientParams[] = $data['client'];
    $clientFilter = " AND o.client = ? ";
    $clientName = getClients($conn, $data['client'])['nickname'];
    $caption = trans('FILTERED_CLIENT') . ": {$clientName}&nbsp;&nbsp;";
} else {
    $caption = $noneClient;
}
/** Final do bloco de filtro de clientes */

/**
* Áreas de atendimento
*/
$filter_areas = "";
$areas_names = "";
$u_areas = "";
$noneArea = trans('FILTERED_AREA') . ": " . trans('NONE_FILTER') . "&nbsp;&nbsp;";

$userAreas = explode(',', $_SESSION['s_uareas']);
$areasParams = [];
$areaFilter = buildAreaFilter($data['area'], $userAreas, $isAdmin, "a");
if (!$areaFilter['authorized']) {
    echo message('danger', 'Ooops!', trans('SOME_ERROR_DONT_PROCEED'), '');
    return false;
}

if (!$isAdmin) {
    $array_areas_names = getUserAreasNames($conn, $_SESSION['s_uareas']);
    $areas_names = implode(', ', $array_areas_names);
}

$areaName = "";
if ($data['area']) {
    $areaName = getAreaInfo($conn, $data['area'])['area_name'];
    $caption .= trans('FILTERED_AREA') . ": {$areaName}&nbsp;&nbsp;";
} else {
    $caption .= (!$isAdmin ? trans('FILTERED_AREA') . ": [" . $areas_names . "] " : $noneArea);
}
/* Atribui os resultados validados para a injeção na query final via PDO */
$filter_areas = $areaFilter['sql'];
$areasParams  = $areaFilter['params'];
/** Final do bloco referente às áreas de atendimento */


/**
 * Bloco referente aos contextos sobre as datas
 */
$labelsByContexts = [
    1 => trans('STATE_OPEN_CLOSE_IN_SEARCH_RANGE'),
    2 => trans('STATE_OPEN_IN_SEARCH_RANGE'),
    3 => trans('STATE_OPEN_IN_SEARCH_RANGE_CLOSE_ANY_TIME'),
    4 => trans('STATE_OPEN_ANY_TIME_CLOSE_IN_SEARCH_RANGE'),
    5 => trans('STATE_JUST_OPEN_IN_SEARCH_RANGE')
];

$dateContextParams = [];
$sqlDateContext = [
    1 => " AND o.oco_real_open_date >= ? AND o.oco_real_open_date <= ? 
            AND o.data_fechamento IS NOT NULL 
            AND o.data_fechamento >= ? AND o.data_fechamento <= ? ",
    2 => " AND o.oco_real_open_date >= ? AND o.oco_real_open_date <= ? 
            AND (o.data_fechamento >= ? OR o.data_fechamento IS NULL) ",
    3 => " AND o.oco_real_open_date >= ? AND o.oco_real_open_date <= ? 
            AND o.data_fechamento IS NOT NULL ",
    4 => " AND o.data_fechamento >= ? AND o.data_fechamento <= ? ",
    5 => " AND o.oco_real_open_date >= ? AND o.oco_real_open_date <= ? "
];

$caption .= "[" .$labelsByContexts[$data['context']] . "]";



$json = 0;
$json2 = 0;
$json3 = 0;

?>
<!DOCTYPE html>
<html lang="pt-BR">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" type="text/css" href="../../includes/css/estilos.css" />
    <link rel="stylesheet" type="text/css" href="../../includes/components/jquery/datetimepicker/jquery.datetimepicker.css" />
    <link rel="stylesheet" type="text/css" href="../../includes/components/bootstrap/custom.css" />
    <link rel="stylesheet" type="text/css" href="../../includes/components/fontawesome/css/all.min.css" />
    <link rel="stylesheet" type="text/css" href="../../includes/components/bootstrap-select/dist/css/bootstrap-select.min.css" />
    <link rel="stylesheet" type="text/css" href="../../includes/css/my_bootstrap_select.css" />
	<link rel="stylesheet" type="text/css" href="../../includes/css/estilos_custom.css" />

    <style>
        .chart-container {
            position: relative;
            /* height: 100%; */
            max-width: 100%;
            margin-left: 10px;
            margin-right: 10px;
            margin-bottom: 30px;
        }
    </style>

    <title><?= APP_NAME; ?>&nbsp;<?= VERSAO; ?></title>
</head>

<body>
    
    <div class="container">
        <div id="idLoad" class="loading" style="display:none"></div>
    </div>


    <div class="container">
        <h5 class="my-4"><i class="fas fa-handshake text-secondary"></i>&nbsp;<?= trans('REPORT_BY_SLA'); ?></h5>
        <div class="modal" id="modal" tabindex="-1" style="z-index:9001!important">
            <div class="modal-dialog modal-xl">
                <div class="modal-content">
                    <div id="divDetails">
                    </div>
                </div>
            </div>
        </div>

        <?php
        if (isset($_SESSION['flash']) && !empty($_SESSION['flash'])) {
            echo $_SESSION['flash'];
            $_SESSION['flash'] = '';
        }

        $allowedActions = ["search"];
        if (!empty($data['action']) && !in_array($data['action'], $allowedActions)) {
            $data = [];
            $data['success'] = false; 
            $data['message'] = trans('SOME_ERROR_DONT_PROCEED');
            $_SESSION['flash'] = message('danger', '', $data['message'], '');
            redirect(htmlspecialchars($_SERVER['SCRIPT_NAME'], ENT_QUOTES, 'UTF-8'));
            return false;
        }

        if (!empty($data['action'])) {
            if (empty($data['startDate']) || empty($data['endDate'])) {
                $data = [];
                $data['success'] = false; 
                $data['message'] = trans('MSG_ALERT_PERIOD');
                $_SESSION['flash'] = message('info', '', $data['message'], '');
                redirect(htmlspecialchars($_SERVER['SCRIPT_NAME'], ENT_QUOTES, 'UTF-8'));
                return false;
            }

            if (!isValidDate($data['startDate'], 'd/m/Y') || !isValidDate($data['endDate'], 'd/m/Y')) {

                $data = [];
                $data['success'] = false; 
                $data['message'] = trans('BAD_FIELD_FORMAT');

                $_SESSION['flash'] = message('danger', '', $data['message'], '');
                redirect(htmlspecialchars($_SERVER['SCRIPT_NAME'], ENT_QUOTES, 'UTF-8'));
                return false;
            }

            $d_ini = $data['startDate'] . $hora_inicio;
            $d_ini = dateDB($d_ini);

            $d_fim = $data['endDate'] . $hora_fim;
            $d_fim = dateDB($d_fim);

            if ($d_ini > $d_fim) {
                $data = [];
                $data['success'] = false; 
                $data['message'] = trans('MSG_COMPARE_DATE');

                $_SESSION['flash'] = message('info', '', $data['message'], '');
                redirect(htmlspecialchars($_SERVER['SCRIPT_NAME'], ENT_QUOTES, 'UTF-8'));
                return;
            }

            $dateParams[] = $d_ini;
            $dateParams[] = $d_fim;

            $dateContextParams = [
                1 => [$d_ini, $d_fim, $d_ini, $d_fim],
                2 => [$d_ini, $d_fim, $d_fim],
                3 => [$d_ini, $d_fim],
                4 => [$d_ini, $d_fim],
                5 => [$d_ini, $d_fim]
            ];

            $_SESSION['s_rep_filters']['d_ini'] = $_POST['d_ini'];
            $_SESSION['s_rep_filters']['d_fim'] = $_POST['d_fim'];
            $_SESSION['s_rep_filters']['client'] = $data['client'] ?? "";
            $_SESSION['s_rep_filters']['area'] = $data['area'] ?? "";
            $_SESSION['s_rep_filters']['state'] = $data['context'];
        }

        if (!isset($data['action'])) {

            ?>
            <form method="post" action="<?= htmlspecialchars($_SERVER['PHP_SELF'], ENT_QUOTES, 'UTF-8'); ?>" id="form">
                <div class="form-group row my-4">
                    <label for="client" class="col-md-2 col-form-label col-form-label-sm text-md-right"><?= trans('CLIENT'); ?></label>
                    <div class="form-group col-md-10">
                        <select class="form-control bs-select" id="client" name="client">
                            <option value="" selected><?= trans('ALL'); ?></option>
                            <?php
                                $clients = getClients($conn);
                                foreach ($clients as $client) {
                                    ?>
                                    <option value="<?= $client['id']; ?>"
                                    <?= ($client['id'] == $sess_client ? ' selected' : ''); ?>
                                    ><?= $client['nickname']; ?></option>
                                    <?php
                                }
                            ?>
                        </select>
                    </div>
                    
                    <label for="area" class="col-md-2 col-form-label col-form-label-sm text-md-right"><?= trans('RESPONSIBLE_AREA'); ?></label>
                    <div class="form-group col-md-10">
                        <select class="form-control bs-select" id="area" name="area">
                            <option value="-1"><?= trans('ALL'); ?></option>
                            <?php
                            $sql = "SELECT * FROM sistemas WHERE sis_atende = 1 {$filter_areas} AND  sis_status NOT IN (0) ORDER BY sistema";
                            $resultado = $conn->prepare($sql);
                            $resultado->execute($areasParams);
                            foreach ($resultado->fetchAll() as $rowArea) {
                                print "<option value='" . $rowArea['sis_id'] . "'";
                                echo ($rowArea['sis_id'] == $sess_area ? ' selected' : '');
                                print ">" . $rowArea['sistema'] . "</option>";
                            }
                            ?>
                        </select>
                    </div>

                    <label for="d_ini" class="col-md-2 col-form-label col-form-label-sm text-md-right"><?= trans('START_DATE'); ?></label>
                    <div class="form-group col-md-10">
                        <input type="text" class="form-control " id="d_ini" name="d_ini" value="<?= $sess_d_ini; ?>" autocomplete="off" required />
                    </div>

                    <label for="d_fim" class="col-md-2 col-form-label col-form-label-sm text-md-right"><?= trans('END_DATE'); ?></label>
                    <div class="form-group col-md-10">
                        <input type="text" class="form-control " id="d_fim" name="d_fim" value="<?= $sess_d_fim; ?>" autocomplete="off" required />
                    </div>

                    <label for="state" class="col-md-2 col-form-label col-form-label-sm text-md-right"><?= trans('STATE'); ?></label>
                    <div class="form-group col-md-10">
                        <select class="form-control sel2" id="state" name="state">
                            <option value="1" <?= ($sess_state == 1 ? ' selected': ''); ?>><?= trans('STATE_OPEN_CLOSE_IN_SEARCH_RANGE'); ?></option>
                            <option value="2"<?= ($sess_state == 2 ? ' selected': ''); ?>><?= trans('STATE_OPEN_IN_SEARCH_RANGE'); ?></option>
                            <option value="3"<?= ($sess_state == 3 ? ' selected': ''); ?>><?= trans('STATE_OPEN_IN_SEARCH_RANGE_CLOSE_ANY_TIME'); ?></option>
                            <option value="4"<?= ($sess_state == 4 ? ' selected': ''); ?>><?= trans('STATE_OPEN_ANY_TIME_CLOSE_IN_SEARCH_RANGE'); ?></option>
                            <option value="5"<?= ($sess_state == 5 ? ' selected': ''); ?>><?= trans('STATE_JUST_OPEN_IN_SEARCH_RANGE'); ?></option>
                        </select>
                    </div>


                    <div class="row w-100"></div>
                    <div class="form-group col-md-8 d-none d-md-block">
                    </div>
                    <div class="form-group col-12 col-md-2 ">

                        <input type="hidden" name="action" value="search">
                        <button type="submit" id="idSubmit" name="submit" class="btn btn-primary btn-block"><?= trans('BT_SEARCH'); ?></button>
                    </div>
                    <div class="form-group col-12 col-md-2">
                        <button type="reset" class="btn btn-secondary btn-block" onClick="parent.history.back();"><?= trans('BT_CANCEL'); ?></button>
                    </div>
                    

                </div>
            </form>
            <?php
        } else {

            /** @var array $QRY */
            $query = $QRY["ocorrencias_full_ini"] . " WHERE stat_ignored <> 1  ";
            $query .= $filter_areas;
            $query .= $sqlDateContext[$data['context']];
            $query .= $clientFilter;
            $query .= " ORDER BY o.numero ";

            $blockParams = array_merge($areasParams, $dateContextParams[$data['context']], $clientParams);

            try {
                $resultado = $conn->prepare($query);
                $resultado->execute($blockParams);
                $linhas = $resultado->rowCount();
            } catch (Exception $e) {
                logDatabaseError($e, __FILE__);
                $data = [];
                $data['success'] = false;
                $data['message'] = trans('SOME_ERROR_DONT_PROCEED');
                echo message('danger', 'Ooops!', $data['message'], '');
                echo json_encode($data);
                return;
            }

            if ($linhas == 0) {
                $data = [];
                $data['success'] = false; 
                $data['message'] = trans('MSG_NO_DATA_IN_PERIOD');
                echo json_encode($data);

                $_SESSION['flash'] = message('info', '', $data['message'], '');
                redirect(htmlspecialchars($_SERVER['SCRIPT_NAME'], ENT_QUOTES, 'UTF-8'));
                return false;
            }


            ?>
            <p><?= trans('TTL_PERIOD_FROM') . "&nbsp;" . $data['startDate'] . "&nbsp;" . trans('DATE_TO') . "&nbsp;" . $data['endDate']; ?></p>
            
            <?php
            $data1 = [];
            $data2 = [];
            $data3 = [];

            $respGreen = 0;
            $respYellow = 0;
            $respRed = 0;
            $respUndentified = 0;
            $respGreenPerc = 0;
            $respYellowPerc = 0;
            $respRedPerc = 0;
            $respUndentifiedPerc = 0;

            $solGreen = 0;
            $solYellow = 0;
            $solRed = 0;
            $solUndentified = 0;
            $solGreenPerc = 0;
            $solYellowPerc = 0;
            $solRedPerc = 0;
            $solUndentifiedPerc = 0;

            
            $total = 0;
            $calculatorsCache = [];
            foreach ($resultado->fetchall() as $row) {

                $referenceDate = (!empty($row['oco_real_open_date']) ? $row['oco_real_open_date'] : $row['data_abertura']);
                $dataAtendimento = $row['data_atendimento']; //data da primeira resposta ao chamado
                $dataFechamento = $row['data_fechamento'] ?? $now;
            
                /* Novos métodos para o cálculo de tempo válido de resposta e solução */
                $profileCod = $wtUtils->getProfileCod($_SESSION['s_wt_areas'], $row['numero']);
                // OTIMIZAÇÃO: Só busca do banco e instancia a calculadora se for um perfil novo
                if (!isset($calculatorsCache[$profileCod])) {
                    $worktimeProfile = $wtUtils->getWorktimeData($profileCod);
                    $calculatorsCache[$profileCod] = new WorkTimeCalculator($worktimeProfile, $holidays);
                }
                // Pega a calculadora de horas uteis correta para este ticket diretamente do cache
                $calculator = $calculatorsCache[$profileCod];

                // Instancia o serviço
                $timeService = new TicketTimeService($conn, $calculator);

                // Processa o chamado
                $ticketTimeInfo = $timeService->getTicketTimeInfo(
                    $row['numero'], 
                    $referenceDate, 
                    $dataAtendimento, 
                    $dataFechamento, 
                    $row['status_cod']
                );
            
                // $solutionTime = $ticketTimeInfo['solution']['time'];
                
                /* Checagem sobre o filtro de SLAs */
                $responseResult = $wtUtils->getSlaResult($ticketTimeInfo['response']['seconds'], $percLimit, $row['sla_resposta_tempo']);
                $solutionResult = $wtUtils->getSlaResult($ticketTimeInfo['solution']['seconds'], $percLimit, $row['sla_solucao_tempo']);
                $absoluteTime = $wtUtils->absoluteTime($referenceDate, (!empty($dataFechamento) ? $dataFechamento : $now))['inTime'];

                $respUndentified += ($responseResult == 1 ? 1 : 0);
                $respGreen += ($responseResult == 2 ? 1 : 0);
                $respYellow += ($responseResult == 3 ? 1 : 0);
                $respRed += ($responseResult == 4 ? 1 : 0);

                $solUndentified += ($solutionResult == 1 ? 1 : 0);
                $solGreen += ($solutionResult == 2 ? 1 : 0);
                $solYellow += ($solutionResult == 3 ? 1 : 0);
                $solRed += ($solutionResult == 4 ? 1 : 0);
                
            }
            $data1[0]['label'] = $slaIndicatorLabel[2];
            $data1[1]['label'] = $slaIndicatorLabel[3];
            $data1[2]['label'] = $slaIndicatorLabel[4];
            $data1[3]['label'] = $slaIndicatorLabel[1];

            $data1[0]['total'] = $respGreen;
            $data1[1]['total'] = $respYellow;
            $data1[2]['total'] = $respRed;
            $data1[3]['total'] = $respUndentified;

            $data2[0]['label'] = $slaIndicatorLabel[2];
            $data2[1]['label'] = $slaIndicatorLabel[3];
            $data2[2]['label'] = $slaIndicatorLabel[4];
            $data2[3]['label'] = $slaIndicatorLabel[1];

            $data2[0]['total'] = $solGreen;
            $data2[1]['total'] = $solYellow;
            $data2[2]['total'] = $solRed;
            $data2[3]['total'] = $solUndentified;

            $respUndentifiedPerc = ($linhas ? round($respUndentified * 100 / $linhas,2) : 0);
            $respGreenPerc = ($linhas ? round($respGreen * 100 / $linhas,2) : 0);
            $respYellowPerc = ($linhas ? round($respYellow * 100 / $linhas,2) : 0);
            $respRedPerc = ($linhas ? round($respRed * 100 / $linhas,2) : 0);
            
            $solUndentifiedPerc = ($linhas ? round($solUndentified * 100 / $linhas,2) : 0);
            $solGreenPerc = ($linhas ? round($solGreen * 100 / $linhas,2) : 0);
            $solYellowPerc = ($linhas ? round($solYellow * 100 / $linhas,2) : 0);
            $solRedPerc = ($linhas ? round($solRed * 100 / $linhas,2) : 0);

            $json = json_encode($data1);
            $json2 = json_encode($data2);
            ?>
                    
            <div class="table-responsive">
                <table class="table table-striped table-bordered">
                    <caption><?= $caption; ?><span class="px-2 new_search" style="float:right" id="new_search"><?= trans('NEW_SEARCH'); ?></span></caption>
                    <thead>
                        <tr class="header table-borderless">
                            <td class="line"></td>
                            <td class="line"><?= $ledGreen; ?>&nbsp;<?= mb_strtoupper($slaIndicatorLabel[2]); ?></td>
                            <td class="line"><?= $ledYellow; ?>&nbsp;<?= mb_strtoupper($slaIndicatorLabel[3]); ?></td>
                            <td class="line"><?= $ledRed; ?>&nbsp;<?= mb_strtoupper($slaIndicatorLabel[4]); ?></td>
                            <td class="line"><?= $ledGray; ?>&nbsp;<?= mb_strtoupper($slaIndicatorLabel[1]); ?></td>
                        </tr>
                    </thead>
                    <tbody>
                        <tr class=" table-borderless">
                            <td class="line font-weight-bold"><?= trans('RESPONSE'); ?></td>
                            <td class="line"><?= $respGreen . " (" . $respGreenPerc . "%)";?></td>
                            <td class="line"><?= $respYellow . " (" . $respYellowPerc . "%)";?></td>
                            <td class="line"><?= $respRed . " (" . $respRedPerc . "%)";?></td>
                            <td class="line"><?= $respUndentified . " (" . $respUndentifiedPerc . "%)";?></td>
                        </tr>
                        <tr class=" table-borderless">
                            <td class="line font-weight-bold"><?= trans('SOLUTION'); ?></td>
                            <td class="line"><?= $solGreen . " (" . $solGreenPerc . "%)";?></td>
                            <td class="line"><?= $solYellow . " (" . $solYellowPerc . "%)";?></td>
                            <td class="line"><?= $solRed . " (" . $solRedPerc . "%)";?></td>
                            <td class="line"><?= $solUndentified . " (" . $solUndentifiedPerc . "%)";?></td>
                        </tr>
                        </tbody>
                        <tfoot>
                            <tr class="header table-borderless">
                                <td colspan="4"><?= trans('TOTAL_OF_TICKETS_IN_PERIOD'); ?></td>
                                <td ><?= $linhas; ?></td>
                            </tr>
                        </tfoot>
                    </tbody>
                </table>
            </div>



            <div class="chart-container">
                <canvas id="canvasChart1"></canvas>
            </div>
            <div class="chart-container">
                <canvas id="canvasChart2"></canvas>
            </div>
            <?php
                
        }
        ?>
    </div>
    <script src="../../includes/javascript/funcoes-3.0.js"></script>
    <script src="../../includes/components/jquery/jquery.js"></script>
    <script src="../../includes/components/jquery/datetimepicker/build/jquery.datetimepicker.full.min.js"></script>
    <script src="../../includes/components/bootstrap/js/bootstrap.bundle.js"></script>
    <script type="text/javascript" src="../../includes/components/chartjs/dist/Chart.min.js"></script>
    <script type="text/javascript" src="../../includes/components/chartjs/chartjs-plugin-colorschemes/dist/chartjs-plugin-colorschemes.js"></script>
    <script type="text/javascript" src="../../includes/components/chartjs/chartjs-plugin-datalabels/chartjs-plugin-datalabels.min.js"></script>
    <script src="../../includes/components/bootstrap-select/dist/js/bootstrap-select.min.js"></script>

    <script type='text/javascript'>
        $(function() {
            $.ajaxSetup({
                headers: {
                    'X-CSRF-Token': '<?= $_SESSION['csrf_token_ajax'] ?? '' ?>'
                }
            });
            $.fn.selectpicker.Constructor.BootstrapVersion = '4';
            $('.bs-select').selectpicker({
                /* placeholder */
                title: "<?= trans('ALL', '', 1); ?>",
                liveSearch: true,
                liveSearchNormalize: true,
                liveSearchPlaceholder: "<?= trans('BT_SEARCH', '', 1); ?>",
                noneResultsText: "<?= trans('NO_RECORDS_FOUND', '', 1); ?> {0}",
                style: "",
                styleBase: "form-control ",
            });

            $('.new_search').css('cursor', 'pointer').on('click', function(){
                var baseDir = '<?= htmlspecialchars($_SERVER['SCRIPT_NAME'], ENT_QUOTES, 'UTF-8'); ?>';
                var url = new URL(baseDir, window.location.origin);

                window.location.href = url.href;
            });
            /* Idioma global para os calendários */
            $.datetimepicker.setLocale('pt-BR');
            
            /* Calendários de início e fim do período */
            $('#d_ini').datetimepicker({
                format: 'd/m/Y',
                onShow: function(ct) {
                    this.setOptions({
                        maxDate: $('#d_fim').datetimepicker('getValue')
                    })
                },
                timepicker: false
            });
            $('#d_fim').datetimepicker({
                format: 'd/m/Y',
                onShow: function(ct) {
                    this.setOptions({
                        minDate: $('#d_ini').datetimepicker('getValue')
                    })
                },
                timepicker: false
            });

            $('#idSubmit').on('click', function() {
                $('.loading').show();
            });

            if (<?= $json ?> != 0) {
                showChart('canvasChart1');
                showChart2('canvasChart2');
            }

        });


        function showChart(canvasID) {
            var ctx = $('#' + canvasID);
            var dataFromPHP = <?= $json; ?>

            var labels = []; // X Axis Label
            var total = []; // Value and Y Axis basis

            for (var i in dataFromPHP) {
                labels.push(dataFromPHP[i].label);
                total.push(dataFromPHP[i].total);
            }

            var myChart = new Chart(ctx, {
                type: 'doughnut',
                data: {
                    labels: labels,
                    datasets: [{
                        // label: 'SLA de Resposta',
                        data: total,
                        backgroundColor: [
                            'rgba(0, 128, 0, 0.8)',
                            'rgba(255, 255, 0, 0.8)',
                            'rgba(255, 0, 0, 0.8)',
                            'rgba(128, 128, 128, 0.8)',
                        ],
                        borderColor: [
                            'rgba(0, 128, 0, 1)',
                            'rgba(255, 255, 0, 1)',
                            'rgba(255, 0, 0, 1)',
                            'rgba(128, 128, 128, 0.1)',
                        ],
                        borderWidth: 2
                    }]
                },
                options: {
                    responsive: true,
                    title: {
                        display: true,
                        text: '<?= trans('RESPONSE_SLA','',1)?>',
                    },
                    scales: {
                        yAxes: [{
                            display: false,
                            ticks: {
                                beginAtZero: true
                            }
                        }]
                    },
                    plugins: {
                        colorschemes: {
                            scheme: 'brewer.Paired12'
                        },
                        datalabels: {
                            display: function(context) {
                                return context.dataset.data[context.dataIndex] >= 1; // or !== 0 or ...
                            },
                            color: "#FFFFFF", 
                            formatter: (value, ctx) => {
                                let sum = ctx.dataset._meta[0].total;
                                let percentage = (value * 100 / sum).toFixed(2) + "%";
                                return percentage;
                            }
                        },
                    },
                }
            });
        }

        function showChart2(canvasID) {
            var ctx2 = $('#' + canvasID);
            var dataFromPHP2 = <?= $json2; ?>

            var labels = []; // X Axis Label
            var total = []; // Value and Y Axis basis

            for (var i in dataFromPHP2) {
                labels.push(dataFromPHP2[i].label);
                total.push(dataFromPHP2[i].total);
            }

            var myChart2 = new Chart(ctx2, {
                type: 'doughnut',
                data: {
                    labels: labels,
                    datasets: [{
                        // label: 'SLA de Resposta',
                        data: total,
                        backgroundColor: [
                            'rgba(0, 128, 0, 0.8)',
                            'rgba(255, 255, 0, 0.8)',
                            'rgba(255, 0, 0, 0.8)',
                            'rgba(128, 128, 128, 0.8)',
                        ],
                        borderColor: [
                            'rgba(0, 128, 0, 1)',
                            'rgba(255, 255, 0, 1)',
                            'rgba(255, 0, 0, 1)',
                            'rgba(128, 128, 128, 0.1)',
                        ],
                        borderWidth: 2,
                        
                    }]
                },
                options: {
                    responsive: true,
                    title: {
                        display: true,
                        text: '<?= trans('SOLUTION_SLA','',1)?>',
                    },
                    scales: {
                        yAxes: [{
                            display: false,
                            ticks: {
                                beginAtZero: true
                            }
                        }]
                    },
                    plugins: {
                        colorschemes: {
                            scheme: 'brewer.Paired12'
                        },
                        datalabels: {
                            display: function(context) {
                                return context.dataset.data[context.dataIndex] >= 1; // or !== 0 or ...
                            },
                            color: "#FFFFFF", 
                            formatter: (value, ctx2) => {
                                let sum = ctx2.dataset._meta[1].total;
                                let percentage = (value * 100 / sum).toFixed(2) + "%";
                                return percentage;
                            }
                        },
                    },
                }
            });
        }


    </script>
</body>

</html>