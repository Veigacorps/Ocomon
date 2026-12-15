<?php require_once  __DIR__ . "/" . "../../includes/safe_session.php";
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
*/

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
$auth = new AuthNew($_SESSION['s_logado'], $_SESSION['s_nivel'], 2, null, 'OR', 1);

use OcomonApi\Support\WorkTimeCalculator;
use OcomonApi\Support\TicketTimeService;
use OcomonApi\Support\WorktimeUtils;
use includes\classes\ConnectPDO;
$conn = ConnectPDO::getInstance();

$wtUtils = new WorktimeUtils($conn);
$holidays = $wtUtils->getHolidays();


$now = date('Y-m-d H:i:s');
$uareas = $_SESSION['s_uareas'];
$uareasValues = explode(',', $uareas);
$placeholdersUareas = implode(',', array_fill(0, count($uareasValues), '?'));

$termsValues = [];
$sqlTermsValues = [];

$post = (isset($_POST) ? $_POST : '');

$imgsPath = "../../includes/imgs/";
$iconFrozen = "<span class='text-oc-teal' title='" . trans('HNT_TIMER_STOPPED') . "'><i class='fas fa-pause fa-lg'></i></span>";
$iconOutOfWorktime = "<span class='text-oc-teal' title='" . trans('HNT_TIMER_OUT_OF_WORKTIME') . "'><i class='fas fa-pause fa-lg'></i></i></span>";
$iconTicketClosed = "<span class='text-oc-teal' title='" . trans('HNT_TICKET_CLOSED') . "'><i class='fas fa-check fa-lg'></i></i></span>";
$config = getConfig($conn);
$percLimit = $config['conf_sla_tolerance']; 
$exception = "";

$calc_slas = (isset($post['calc_slas']) && $post['calc_slas'] == 'on' ? true : false);
$calculatorsCache = [];

$options = [
    'area' => [
        'label' => trans('SERVICE_AREA'),
        'table' => 'sistemas',
        'field_id' => 'sis_id',
        'field_name' => 'sistema',
        'table_reference' => 'ocorrencias',
        'table_reference_alias' => 'o',
        'field_reference' => 'sistema',
        'sql_alias' => 'o.sistema',
        'alias' => 'ar',
        'value' => ''
    ],
    'status' => [
        'label' => trans('COL_STATUS'),
        'table' => 'status',
        'field_id' => 'stat_id',
        'field_name' => 'status',
        'table_reference' => 'ocorrencias',
        'table_reference_alias' => 'o',
        'field_reference' => 'status',
        'sql_alias' => 'o.status',
        'alias' => 'st',
        'value' => ''
    ],
    'client' => [
        'label' => trans('CLIENT'),
        'table' => 'clients',
        'field_id' => 'id',
        'field_name' => 'nickname',
        'table_reference' => 'ocorrencias',
        'table_reference_alias' => 'o',
        'field_reference' => 'client',
        'sql_alias' => 'cl.id',
        'alias' => 'cl',
        'value' => ''
    ],
    'requester_area' => [
        'label' => trans('REQUESTER_AREA'),
        'table' => 'sistemas',
        'field_id' => 'sis_id',
        'field_name' => 'sistema',
        'table_reference' => 'usuarios',
        'table_reference_alias' => 'ua',
        'field_reference' => 'AREA',
        'sql_alias' => 'asol.sis_id',
        'alias' => 'uar',
        'value' => ''
    ],
    'priority' => [
        'label' => trans('COL_PRIORITY'),
        'table' => 'prior_atend',
        'field_id' => 'pr_cod',
        'field_name' => 'pr_desc',
        'table_reference' => 'ocorrencias',
        'table_reference_alias' => 'o',
        'field_reference' => 'oco_prior',
        'sql_alias' => 'o.oco_prior',
        'alias' => 'pr',
        'value' => ''
    ],
    'issue_type' => [
        'label' => trans('ISSUE_TYPE'),
        'table' => 'problemas',
        'field_id' => 'prob_id',
        'field_name' => 'problema',
        'table_reference' => 'ocorrencias',
        'table_reference_alias' => 'o',
        'field_reference' => 'problema',
        'sql_alias' => 'p.prob_id',
        'alias' => 'prob',
        'value' => ''
    ],
    'department' => [
        'label' => trans('DEPARTMENT'),
        'table' => 'localizacao',
        'field_id' => 'loc_id',
        'field_name' => 'local',
        'table_reference' => 'ocorrencias',
        'table_reference_alias' => 'o',
        'field_reference' => 'local',
        'sql_alias' => 'l.loc_id',
        'alias' => 'loc',
        'value' => ''
    ],
    'unit' => [
        'label' => trans('COL_UNIT'),
        'table' => 'instituicao',
        'field_id' => 'inst_cod',
        'field_name' => 'inst_nome',
        'table_reference' => 'ocorrencias',
        'table_reference_alias' => 'o',
        'field_reference' => 'instituicao',
        'sql_alias' => 'i.inst_cod',
        'alias' => 'un',
        'value' => ''
    ],
    'opened_by' => [
        'label' => trans('OPENED_BY'),
        'table' => 'usuarios',
        'field_id' => 'user_id',
        'field_name' => 'nome',
        'table_reference' => 'ocorrencias',
        'table_reference_alias' => 'o',
        'field_reference' => 'aberto_por',
        'sql_alias' => 'o.aberto_por',
        'alias' => 'ua',
        'value' => ''
    ],
    'authorization_status' => [
        'label' => trans('AUTHORIZATION_STATUS'),
        'table' => 'authorization_status',
        'field_id' => 'id',
        'field_name' => 'name_key',
        'table_reference' => 'ocorrencias',
        'table_reference_alias' => 'o',
        'field_reference' => 'authorization_status',
        'sql_alias' => 'o.authorization_status',
        'alias' => 'aus',
        'value' => ''
    ]
];


if (!empty($post)) {

    /* Níveis possíveis de agrupamento */
    $groups = [
        'group_1' => '',
        'group_2' => '',
        'group_3' => '',
        'group_4' => '',
        'group_5' => '',
    ];

    foreach ($groups as $key => $group) {
        if (!empty($post[$key])) {
            $groups[$key] = $post[$key];
        } else {
            unset($groups[$key]);
        }
    }

    $table_id = $post['params'];
    $params = [];
    if (isset($post['params']) && !empty($post['params'])) {

        /* Tratamento quando o último parâmetro for de valor nulo */
        if (substr($post['params'], -1) == '-') {
            $post['params'] .= '0';
        }
        $params = explode('--', str_replace('---','-0--', $post['params']));
    }


    $tmp = [];
    /** Adicionando o valor para pesquisa no array principal $options */
    foreach ($params as $param) {
        $tmp = explode('-' , $param);

        if (!array_key_exists($tmp[0], $options)) {
            continue;
        }

        $options[$tmp[0]]['value'] = (array_key_exists(1, $tmp) ? (int)$tmp[1] : 0);
    }


    /* Monta os termos de pesquisa para a consulta SQL que exibirá a tabela de chamados */
    $sql_terms = "";
    foreach ($options as $key => $value) {
        if ($value['value'] !== '') {
            $sql_terms .= ($value['value'] == 0 ? "AND {$value['sql_alias']} IS NULL " : "AND {$value['sql_alias']}=? ");

            if ($value['value'] != 0) {
                $sqlTermsValues[] = $value['value'];
            }
        }
    }

    /* Chamado mais antigo em aberto */
    $ticketStart = getOlderTicketInProgress($conn);
    $ticketInfo = getTicketData($conn, $ticketStart, ['data_abertura']);
    $terms = (!empty($ticketInfo['data_abertura']) ? " o.data_abertura >= ? AND " : "");
    if (!empty($ticketInfo['data_abertura'])) {
        $termsValues[] = $ticketInfo['data_abertura'];
    }

    /** @var array $QRY */
    $sql = $QRY["tickets_in_queues"] . " AND 
            o.sistema IN ($placeholdersUareas) AND
            {$terms}
            s.not_done = 1 
            {$sql_terms}
    ";

    /* Só enviará dados se for o último nível do agrupamento selecionado */
    if (count($params) == count($groups)) {

        $fullParams = array_merge($uareasValues, $termsValues, $sqlTermsValues);

        try {
            $res = $conn->prepare($sql);
            $res->execute($fullParams);
        ?>
        <div id="tables">
            <!-- Listagem dos chamados -->
            <table id="table<?= $table_id; ?>" class="lista_agrupamento stripe hover order-column row-border" border="0" cellspacing="0" width="100%">
                <thead>
                    <tr class="header">
                        <th class="line"><?= trans('NUMBER_ABBREVIATE'); ?> / <?= trans('AREA'); ?></th>
                        <th class="line"><?= trans('ISSUE_TYPE'); ?></th>
                        <th class="line"><?= trans('CLIENT'); ?><br /><?= trans('CONTACT'); ?><br /><?= trans('DEPARTMENT'); ?></th>
                        <th class="line"><?= trans('REQUESTER_AREA'); ?><br /><?= trans('DESCRIPTION'); ?></th>
                        <th class="line"><?= trans('OPENING_DATE'); ?></th>
                        <th class="line abs_time"><?= trans('ABSOLUTE_TIME'); ?></th>
                        <th class="line"><?= trans('COL_STATUS'); ?></th>
                        <th class="line"><?= trans('COL_PRIORITY'); ?></th>
                        
                        <?php
                            if ($calc_slas) {
                                ?>
                                    <th class="line slas"><?= trans('COL_SLAS'); ?></th>
                                <?php
                            }
                        ?>
                    </tr>
                </thead>
                <tbody>
                    <?php

                    foreach ($res->fetchall() as $rowDetail) { /* registros */
                    ?>
                        <tr>
                    <?php

                        $qryImg = "SELECT * FROM imagens WHERE img_oco = :ticket";
                        $execImg = $conn->prepare($qryImg);
                        $execImg->execute(array(':ticket' => $rowDetail['numero']));
                        $rowTela = $execImg->fetch();
                        $regImg = $execImg->rowCount();
                        if ($regImg != 0) {
                            $linkImg = "<a onClick=\"javascript:popup_wide('./listFiles.php?COD=" . (int)$rowDetail['numero'] . "')\"><img src='../../includes/icons/attach2.png'></a>";
                        } else $linkImg = "";

                        $sqlSubCall = "SELECT * FROM ocodeps WHERE dep_pai = :ticket OR dep_filho = :ticket ";
                        $execSubCall = $conn->prepare($sqlSubCall);
                        $execSubCall->execute(array(':ticket' => $rowDetail['numero']));
                        $regSub = $execSubCall->rowCount();
                        if ($regSub > 0) {
                            #É CHAMADO PAI?
                            $_sqlSubCall = "SELECT * FROM ocodeps WHERE dep_pai = :ticket ";
                            $_execSubCall = $conn->prepare($_sqlSubCall);
                            $_execSubCall->execute(array(':ticket' => $rowDetail['numero']));
                            $_regSub = $_execSubCall->rowCount();
                            $comDeps = false;
                            foreach ($_execSubCall->fetchall() as $rowSubPai) {
                                $_sqlStatus = "SELECT 
                                                    o.*, s.* 
                                                FROM 
                                                    ocorrencias o, 
                                                    `status` s  
                                                WHERE 
                                                    o.numero = :numero AND 
                                                    o.`status` = s.stat_id AND 
                                                    s.stat_painel NOT IN (3) AND 
                                                    s.stat_ignored <> 1
                                                ";
                                $_execStatus = $conn->prepare($_sqlStatus);
                                $_execStatus->execute(array(':numero' => $rowSubPai['dep_filho']));
                                $_regStatus = $_execStatus->rowCount();
                                if ($_regStatus > 0) {
                                    $comDeps = true;
                                }
                            }
                            if ($comDeps) {
                                $imgSub = "<img src='" . $imgsPath . "sub-ticket-red.svg' class='mb-1' height='10' title='" . trans('TICKET_WITH_RESTRICTIVE_RELATIONS') . "'>";
                            } else
                                $imgSub = "<img src='" . $imgsPath . "sub-ticket-green.svg' class='mb-1' height='10' title='" . trans('TICKET_WITH_OPEN_RELATIONS') . "'>";
                        } else
                            $imgSub = "";

                        

                        $lastEntryNotification = '';
                        $lastEntry = getLastEntry($conn, $rowDetail['numero']);
                        if (!empty($lastEntry['numero'])) {
                            $responsible = getUserInfo($conn, $lastEntry['responsavel']);
                            $dateLastEntry = dateScreen($lastEntry['data']);
                            $title = ($responsible['nome'] ?? '');
                            $content =  $lastEntry['assentamento'] . '<hr>' . $dateLastEntry;
                            if ($lastEntry['responsavel'] == $rowDetail['aberto_por_cod']) {
                                /* Assentamento realizado pelo solicitante */
                                $lastEntryNotification = "<span class='badge badge-warning ticket-interaction p-2 mb-2' data-content='{$content}' title='{$title}'><i class='fas fa-user-edit fs-16 text-secondary'></i></span><br/>";
                            } else {
                                /* Se o assentamento tiver sido feito por um operador */
                                $lastEntryNotification = "<span class='badge badge-info ticket-interaction p-2 mb-2' data-content='{$content}' title='{$title}'><i class='fas fa-check fs-16 text-white'></i></span><br/>";
                            }
                        } else {
                            /* Sem nenhum assentamento */
                            $lastEntryNotification = '<span class="badge badge-danger ticket-interaction p-2 mb-2" title="'.trans('NO_INTERACTION_YET').'"><i class="fas fa-clock fs-16 text-white"></i></span><br/>';
                        }
                        
                        $clientName = (!empty($rowDetail['nickname']) ? "<b>" . $rowDetail['nickname'] . "</b><br /><br />" : "");
                        $departmentName = (!empty($rowDetail['setor']) ? "<b>" . noHtml($rowDetail['setor']) . "</b><br /><br />" : "");

                        $texto = $rowDetail['descricao'];
                        $texto = getCleanHtmlText($texto);
                        if (strlen((string)$texto) > 200) {
                            // $texto = substr($texto, 0, 195) . " ..... ";
                        };

                        if (!isset($rowDetail['cor'])) {
                            $COR = '#CCCCCC';
                        } else {
                            $COR = $rowDetail['cor'];
                        }
                
                        $cor_font = "#000000";
                        if (isset($rowDetail['cor_fonte']) && !empty($rowDetail['cor_fonte'])) {
                            $cor_font = $rowDetail['cor_fonte'];
                        }

                        $renderTicketStatus = "<span class='btn btn-sm cursor-no-event text-wrap' style='color: " . $rowDetail['textcolor'] . "; background-color: " . ($rowDetail['bgcolor'] ?? '#FFFFFF') . "'>" . $rowDetail['chamado_status'] . "</span>";

                        $absoluteTime = $wtUtils->absoluteTime($rowDetail['data_abertura'], date('Y-m-d H:i:s'));


                        if ($calc_slas) {
                            /** Trecho sobre o tempo filtrado e SLAs */
                            $referenceDate = (!empty($rowDetail['oco_real_open_date']) ? $rowDetail['oco_real_open_date'] : $rowDetail['data_abertura']);
                            $dataAtendimento = $rowDetail['data_atendimento']; //data da primeira resposta ao chamado
                            $dataFechamento = $rowDetail['data_fechamento'] ?? $now;
                        
                            /* Novos métodos para o cálculo de tempo válido de resposta e solução */
                            $profileCod = $wtUtils->getProfileCod($_SESSION['s_wt_areas'], $rowDetail['numero']);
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
                                $rowDetail['numero'], 
                                $referenceDate, 
                                $dataAtendimento, 
                                $dataFechamento, 
                                $rowDetail['status_cod']
                            );
                        
                            /* Retorna os leds indicativos (bolinhas) para os tempos de resposta e solução */
                            $ledSlaResposta = $wtUtils->showLedSLA($ticketTimeInfo['response']['seconds'], $percLimit, $rowDetail['sla_resposta_tempo']);
                            $ledSlaSolucao = $wtUtils->showLedSLA($ticketTimeInfo['solution']['seconds'], $percLimit, $rowDetail['sla_solucao_tempo']);
                            
                            /* Final do trecho sobre o tempo filtrado e SLAs */
                        }

                        
                    
                        ?>
                            <td class="line" data-sort="<?= $rowDetail['numero']; ?>"><?= $lastEntryNotification; ?><b><a onClick=openTicketInfo(<?= $rowDetail['numero']; ?>)><?= $rowDetail['numero']; ?></a></b><?= $imgSub; ?><br /><?= $rowDetail['area']; ?></td>
                            <td class="line"><?= $linkImg; ?>&nbsp;<?= $rowDetail['problema']; ?></td>
                            <td class="line"><b><?= $clientName; ?></b><?= $rowDetail['contato']; ?><br /><b><?= $departmentName; ?></b></td>
                            <td class="line"><b><?= $rowDetail['area_solicitante']; ?></b><br /><?= $texto; ?></td>
                            <td class="line" data-sort="<?= $rowDetail['data_abertura']; ?>"><?= dateScreen($rowDetail['data_abertura']); ?></td>
                            <td class="line" data-sort="<?= $absoluteTime['inSeconds']; ?>"><?= $absoluteTime['inTime']; ?></td>
                            <td class="line"><?= $renderTicketStatus; ?></td>
                            <td class="line" data-sort="<?= $rowDetail['pr_atendimento']; ?>"><?= "<span class='btn btn-sm cursor-no-event text-wrap' style='color: " . $cor_font . "; background-color: " . $COR . "'>" . $rowDetail['pr_descricao'] . "</span>"; ?></td>
                            <?php
                                if ($calc_slas) {
                                    ?>
                                        <td class="line"><?= "<img height='20' src='" . $imgsPath . "" . $ledSlaResposta . "' title='" . trans('HNT_RESPONSE_LED') . "'>&nbsp;<img height='20' src='" . $imgsPath . "" . $ledSlaSolucao . "' title='" . trans('HNT_SOLUTION_LED') . "'>"; ?></td>
                                    <?php
                                }
                            ?>
                        </tr>
                        <?php
                    }
                    ?>
                </tbody>
            </table>
        </div>
        <?php


        }
        catch (\Exception $e) {
            // pdoDebug(DEBUG_MODE, $e, $sql);
            logDatabaseError($e, __FILE__);
            echo message('danger', 'Ooops!', trans('SOME_ERROR_DONT_PROCEED'), '', '', 1);
        }
    }
}



