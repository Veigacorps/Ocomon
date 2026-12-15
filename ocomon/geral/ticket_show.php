<?php require_once  __DIR__ . "/" . "../../includes/safe_session.php";
/*Copyright 2026 Flávio Ribeiro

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

require_once __DIR__ . "/" . "../../includes/classes/ConnectPDO.php";
require_once __DIR__ . "/" . "../../includes/functions/ticket_delegate_functions.php";


use includes\classes\ConnectPDO;

$conn = ConnectPDO::getInstance();

$GLOBALACCESS = false;
$globalRating = false;
$isAdmin = (isset($_SESSION['s_nivel']) && $_SESSION['s_nivel'] == 1 ? true : false);
$isAreaAdmin = false;
$allowTreat = false;
$onlyView = false;

$allowTicketsDelegation = getConfigValue($conn, 'ALLOW_TICKETS_DELEGATION') ?? 0;

$numero = treatArrayKeyValue($_GET, 'numero', 'int');
if (empty($numero)) {
    exit;
}

$id = (isset($_GET['id']) && !empty($_GET['id']) ? $_GET['id'] : '');

/* Checa se tem o link global da ocorrência */
$gtID = str_replace(" ", "+", $id);
$gtID = noHtml($gtID);
if ($gtID == getGlobalTicketId($conn, $numero));
$GLOBALACCESS = true;

$rating_id = "";

$formatUrlIds = function ($url) {
    return noHtml(str_replace(" ", "+", $url));
};

if (isset($_GET['rating_id']) && !empty($_GET['rating_id']) && asEquals($formatUrlIds($_GET['rating_id']), getGlobalTicketRatingId($conn, $numero))) {
    $globalRating = true;
    $rating_id = '&rating_id=' . $formatUrlIds($_GET['rating_id']);
}


if ($globalRating && $GLOBALACCESS) {
    // echo 'Redirecionando...'; exit;
    echo "<script>top.window.location = '../../ocomon/open_form/ticket_show_global.php?numero={$numero}&id={$gtID}{$rating_id}'</script>";
    exit;
}


if ((!isset($_SESSION['s_logado']) || !$_SESSION['s_logado']) && isset($numero) && isset($_GET['id'])) {
    /* Não autenticado */

    echo "<script>top.window.location = '../../ocomon/open_form/ticket_show_global.php?numero={$numero}&id={$gtID}{$rating_id}'</script>";
    exit;
} elseif (!isset($_SESSION['s_logado']) || $_SESSION['s_logado'] == 0) {
    $_SESSION['session_expired'] = 1;
    echo "<script>top.window.location = '../../index.php'</script>";
    exit;
}


use includes\classes\AuthNew;
$auth = new AuthNew($_SESSION['s_logado'], $_SESSION['s_nivel'], 3, null, 'OR', 1);

$uareas = explode(',', (string)$_SESSION['s_uareas']);
$config = getConfig($conn);
$mailConfig = getMailConfig($conn);

/* Posicionamento do campo de descrição do chamado: default | top | bottom */
$fieldDescriptionPosition = getConfigValue($conn, 'TICKET_DESCRIPTION_POS') ?? 'default';

/* Se é próprio solicitante */
$isRequester = false;
$isResponsible = false;
$isRegistrationUser = false;
$allowRequestFeedback = false;
$isDelegatedUser = false;

?>
<!DOCTYPE html>
<html lang="pt-BR">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" type="text/css" href="../../includes/css/estilos.css" />
	<link rel="stylesheet" type="text/css" href="../../includes/css/switch_radio.css" />
    <link rel="stylesheet" type="text/css" href="../../includes/components/jquery/datetimepicker/jquery.datetimepicker.css" />
    <link rel="stylesheet" type="text/css" href="../../includes/components/bootstrap/custom.css" /> <!-- custom bootstrap v4.5 -->
    <link rel="stylesheet" type="text/css" href="../../includes/components/fontawesome/css/all.min.css" />
    <link rel="stylesheet" type="text/css" href="../../includes/components/bootstrap-select/dist/css/bootstrap-select.min.css" />
	<link rel="stylesheet" type="text/css" href="../../includes/css/my_bootstrap_select.css" />
    <link rel="stylesheet" type="text/css" href="../../includes/components/datatables/datatables.min.css" />
	<link rel="stylesheet" type="text/css" href="../../includes/css/my_datatables.css" />
    <link href="../../includes/components/fullcalendar/lib/main.css" rel="stylesheet" />
	<link rel="stylesheet" type="text/css" href="../../includes/css/my_fullcalendar.css" />
    <link rel="stylesheet" type="text/css" href="../../includes/css/util.css" />
	<link rel="stylesheet" type="text/css" href="../../includes/css/estilos_custom.css" />

    <title><?= APP_NAME; ?>&nbsp;<?= VERSAO; ?></title>
    <style>
        .navbar-nav>.nav-link:hover {
            background-color: #3a4d56 !important;
        }

        .nav-pills>li>a.active {
            /* background-color: #6c757d !important; */
            background-color: #48606b !important;
        }

        .navbar-nav i {
            margin-right: 3px;
            font-size: 12px;
            width: 20px;
            height: 20px;
            line-height: 20px;
            text-align: center;
            -ms-flex-negative: 0;
            flex-shrink: 0;
            /* background-color: #3a4d56; */
            border-radius: 4px;
        }

        .aux-workers {
            line-height: 1.5em;
            list-style: none;
        }

        .invoice-highlight {
            outline: 2px solid #e9ecef;
        }

        .ticket-cost {
            font-weight: bold;
            color: green;
        }

        .modal-1000 {
            max-width: 1000px;
            margin: 30px auto;
        }

        .canvas-calendar {
            width: 90%;
            margin: 30px auto;
            /* height: 60vh; */
            height: auto;
        }

        .container-switch {
			position: relative;
		}

		.switch-next-checkbox {
			position: absolute;
			top: 0;
			left: 140px;
			z-index: 1;
		}

        .btn-project {
            cursor: pointer;
        }

        .btn-project:before {
            font-family: "Font Awesome\ 5 Free";
            content: "\f542";
            font-weight: 900;
            font-size: 16px;
            color: #3a4d56;
        }

        .bt-request-feedback:before {
            font-family: "Font Awesome\ 5 Free";
            /* content: "\f4ad"; */
            content: "\f4fd";
            font-weight: 900;
            font-size: 16px;
        }

        .ImportantPointer {
            cursor: pointer !important;
        }

        #show_reminders {
            cursor: pointer;
        }

        
    </style>

</head>

<body class="bg-light">

    <?php

    $cod = treatArrayKeyValue($_GET, 'numero', 'int');
    if (!$cod) {
        $cod = treatArrayKeyValue($_POST, 'numero', 'int');
    }
    if (!$cod) {
        echo message('warning', 'Ooops!', trans('SOME_ERROR_DONT_PROCEED'), '', '', 1);
        return;
    }

    /** @var array $QRY */
    $query = $QRY["ocorrencias_full_ini"] . " where numero = :cod order by numero";
    $resultado = $conn->prepare($query);
    $resultado->execute([':cod' => $cod]);
    $row = $resultado->fetch();


    // Recursos do chamado
    $resources = getResourcesFromTicket($conn, $row['numero']);
    $resources_info = [];
    if (!empty($resources)) {
        foreach ($resources as $resource) {
            $modelInfo = getAssetsModels($conn, $resource['model_id'], null, null, 1, ['t.tipo_nome']);
            
            $resources_info[$resource['model_id']]['model_id'][] = $resource['model_id'];
            $resources_info[$resource['model_id']]['modelo_full'][] = $modelInfo['tipo'] . ' ' . $modelInfo['fabricante'] . ' ' . $modelInfo['modelo'];
            $resources_info[$resource['model_id']]['categoria'][] = $modelInfo['cat_name'];
            $resources_info[$resource['model_id']]['amount'][] = $resource['amount'];
            $resources_info[$resource['model_id']]['unitary_price'][] = $resource['unitary_price'];
        }
    
        foreach ($resources_info as $key => $value) {
            $resources_info[$key]['model_id'] = implode(', ', $resources_info[$key]['model_id']);
            $resources_info[$key]['modelo_full'] = implode(', ', $resources_info[$key]['modelo_full']);
            $resources_info[$key]['categoria'] = implode(', ', $resources_info[$key]['categoria']);
            $resources_info[$key]['amount'] = implode(', ', $resources_info[$key]['amount']);
            $resources_info[$key]['unitary_price'] = implode(', ', $resources_info[$key]['unitary_price']);
        }

        $resources_info = arraySortByColumn($resources_info, 'modelo_full');
    }
    
    /* Resetando pois está logado e não possui o rating_id */
    $GLOBALACCESS = false;

    /* Se não for o próprio usuário que abriu o chamado */
    if ($_SESSION['s_uid'] != $row['aberto_por_cod']) {
        
        $isRegistrationUser = $_SESSION['s_uid'] == $row['registration_operator_cod'];

        /* Checa se tem o link global da ocorrência */
        if (isset($_GET['id']) && !empty($_GET['id'])) {
            $gtID = str_replace(" ", "+", $_GET['id']);
            if ($gtID == getGlobalTicketId($conn, $row['numero']))
            $GLOBALACCESS = true;
        }

        /* Checa se é admin da área */
        if ($_SESSION['s_nivel'] == 3 && !$GLOBALACCESS) {

            $isDelegatedUser = isUserCoAuthorForTicket($conn, $_SESSION['s_uid'], $row['numero']) && $allowTicketsDelegation;
        
        
            if (!$isRegistrationUser && !$isDelegatedUser) {
                $managebleAreas = getManagedAreasByUser($conn, $_SESSION['s_uid']);
                $managebleAreas = array_column($managebleAreas, 'sis_id');
                $isAreaAdmin = in_array($row['aberto_por_area'], $managebleAreas);
                
                if (!$_SESSION['s_area_admin'] || !$isAreaAdmin) {
                    echo message('danger', 'Ooops!', trans('MSG_NOT_ALLOWED'), '', '', true);
                    exit;
                }
            }
            
        }
    } else {
        $isRequester = true;
    }

    $onlyView = (($isRequester && !in_array($row['area_cod'], $uareas)) || ($isRegistrationUser && !in_array($row['area_cod'], $uareas)) || ($isRequester && $_SESSION['s_nivel'] == 3) || $isDelegatedUser);

    /* Controle para evitar acesso ao chamado por usuarios operadores que não fazem parte da area do chamado */
    // if (!$isAdmin && !$isRequester && !$isAreaAdmin) {
    
    if (!$isAdmin && !$isRequester && !$isAreaAdmin && !$isRegistrationUser && !$isDelegatedUser) {
        
        if (!in_array($row['area_cod'], $uareas)) {
            ?>
                <p class="p-3 m-4 text-center"></p>
            <?php
            echo message('danger', 'Ooops!', '<hr />'.trans('MSG_TICKET_NOT_ALLOWED_TO_BE_VIEWED'), '', '', true);
            exit;
        }
    }





    /* Se é o usuário que está marcado como operador do chamado */
    // if ($row['operador_cod'] == $_SESSION['s_uid']) {
    //     $isResponsible = true;
    // }
    $isResponsible = isTicketTreater($conn, $numero, $_SESSION['s_uid']);
    /** Controle de inatividade */
    $statusToMonitor = $config['stats_to_close_by_inactivity'];
    $statusAnswered = $config['stat_out_inactivity'];

    // $isApproved = false;
    $isRated = isRated($conn, $cod);
    $showClosureOption = true;
    $isDone = false;
    $canBeRated = false;
    $isClosed = ($row['status_cod'] == 4 ? true : false);
    $isScheduled = ($row['oco_scheduled'] == 1 ? true : false);
    $showApprovalOption = false;
    $closedStatus = 4;
    $doneStatus = $closedStatus;
    $deadlineToApprove = '';
    $onlyBusinessDays = ($config['conf_only_weekdays_to_count_after_done'] ? true : false);

    $ratedInfo = getRatedInfo($conn, $cod);

    $doneStatus = $config['conf_status_done'];

    if ($row['status_cod'] == $doneStatus) {
        
        $isDone = true;
        
        /* Checar o limite de tempo para a validacao do atendimento */
        if (!empty($row['data_fechamento'])) {

            $deadlineToApprove = addDaysToDate($row['data_fechamento'], $config['conf_time_to_close_after_done'], $onlyBusinessDays);
            
            if (date('Y-m-d H:i:s') < $deadlineToApprove) {
                $showApprovalOption = ($isRequester && !$isResponsible && !$isRated ? true : false);
                $canBeRated = (!$isRated ? true : false);
            }
        }
    }

    $isRejected = isRejected($conn, $cod);

    $deadlineToApprove = ($isDone ? dateScreen($deadlineToApprove, 0, 'd/m/Y H:i') : '');






    /* Se o tipo de solicitação precisar de autorização sobre o custo do chamado */
    $tickets_cost_field = (!empty($config['tickets_cost_field']) ? $config['tickets_cost_field'] : "");
    $isAuthorizer = false;
    $has_cost = false;
    if ($row['need_authorization']) {

        if ($row['authorization_status'] != 2 && $row['authorization_status'] != 3) {
            /* Só poderá ser concluído se for autorizado ou recusado */
            $showClosureOption = false;
        }




        $cost_field_info = [];
        
        if (empty($tickets_cost_field)) {
            echo message('danger', 'Ooops!', trans('CONFIG_NEED_COST_FIELD_DEFINED'), '', '', true);
        } else {
            insertCfieldCaseNotExists($conn, $row['numero'], $tickets_cost_field);
            
            $cost_field_info = getTicketCustomFields($conn, $row['numero'], $tickets_cost_field);
            if (!empty($cost_field_info['field_value']) && priceDB($cost_field_info['field_value']) > 0) {
                $has_cost = true;
            }
        }

        $requesterArea = $row['area_solicitante_cod'];

        $possibleAuthorizers = [];
        if (!empty($cost_field_info)) {
            $possibleAuthorizers = getAreaAdmins($conn, $requesterArea, priceDB($cost_field_info['field_value']));
        }

        if (!empty($possibleAuthorizers)) {
            foreach ($possibleAuthorizers as $possibleAuthorizer) {
                if ($possibleAuthorizer['user_id'] == $_SESSION['s_uid']) {
                    $isAuthorizer = true;
                    break;
                }
            }
        }
    }
    
    $authorizationTypes = [
        0 => trans('NOT_APPLICABLE'),
        1 => trans('STATUS_WAITING_AUTHORIZATION'),
        2 => trans('STATUS_AUTHORIZED'),
        3 => trans('STATUS_REFUSED')
    ];
    $authorizationMsgTypes = [
        0 => 'primary',
        1 => 'info',
        2 => 'success',
        3 => 'danger'
    ];
    $authorizationIconTypes = [
        0 => 'check',
        1 => 'pause',
        2 => 'check',
        3 => 'exclamation-triangle'
    ];

    $authorizationMsgType = "info";
    $authorizationIcon = "check";
    $renderRequestAuthorizationBT = false;

    $btSetCost = false;

    $authorizationStatus = trans('NOT_APPLICABLE');
    if ($row['need_authorization']) {
        if (!$has_cost && !$isClosed && !$isDone) {
            
            $authorizationMsgType = "oc-orange";
            $authorizationIcon = "comment-dollar";
            $authorizationStatus = trans('WAITING_COST_SET');
            if ($_SESSION['s_nivel'] != 3) {
                $btSetCost = true;
            }
            
        } elseif ($has_cost && empty($row['authorization_status'])) {
            $authorizationStatus = trans('WAITING_REQUEST_AUTHORIZATION');
            $authorizationMsgType = "oc-orange";
            $authorizationIcon = "exclamation-circle";
            
            if ($_SESSION['s_nivel'] != 3) {
                $renderRequestAuthorizationBT = true;
                $btSetCost = true;
            }

        } elseif ($has_cost && $row['authorization_status'] == 3 && $_SESSION['s_nivel'] != 3 && empty($row['data_fechamento'])) {
            /* Recusados - Ainda podem ter o custo alterado */
            $btSetCost = true;
            $authorizationStatus = $authorizationTypes[$row['authorization_status'] ?? 0];
            $authorizationMsgType = $authorizationMsgTypes[$row['authorization_status'] ?? 0];
            $authorizationIcon = $authorizationIconTypes[$row['authorization_status'] ?? 0];
        } else {
            $authorizationStatus = $authorizationTypes[$row['authorization_status'] ?? 0];
            $authorizationMsgType = $authorizationMsgTypes[$row['authorization_status'] ?? 0];
            $authorizationIcon = $authorizationIconTypes[$row['authorization_status'] ?? 0];
        }
    }

    $badgeNotification = "<span class='badge badge-{$authorizationMsgType} ticket-interaction p-2 mb-2'><i class='fas fa-{$authorizationIcon} fs-16 text-white'></i></span>";


    if ($btSetCost) {
        /* Botão para definir ou atualizar o custo */
        $currentCostField = getTicketCustomFields($conn, $row['numero'], $tickets_cost_field);
        $currentCost = $currentCostField['field_value'];
        $textBTSetCost = ($currentCost > 0 ? trans('BT_UPDATE_COST') : trans('BT_SET_COST'));
        $renderCostBT = '<button class="btn btn-oc-orange text-white" id="btSetTicketCost"><i class="fas fa-comment-dollar">&nbsp;</i>'.$textBTSetCost.'</button>';
    }

    if ($renderRequestAuthorizationBT) {
        /* Botão para solicitar autorização */
        $textBTRequestAuthorization = trans('BT_REQUEST_AUTHORIZATION');
        $btRequestAuthorization = '<button class="btn btn-oc-orange text-white" id="requestAuthorization"><i class="fas fa-user-check">&nbsp;</i>'.$textBTRequestAuthorization.'</button>';
    }


    $closingTextClass = "text-white";
    $closingText = trans('CLOSE_TICKET');

    $closingText = ($showApprovalOption ? trans('APPROVE_AND_CLOSE') : trans('TREATING_DONE') );
    $closingTextClass = ($isRequester && $showApprovalOption ? "text-warning font-weight-bold" : $closingTextClass);
    
    
    /* Checagem para saber se o usuário logado pode tratar o chamado (edição e encerramento) */
    
    if ($_SESSION['s_nivel'] != 1) {
        if ($_SESSION['s_nivel'] > 2) {
            /* Somente-abertura não pode tratar */
            $allowTreat = false;
        } elseif (($isRequester && !$config['conf_allow_op_treat_own_ticket']) || $onlyView) {
            /* Se for operador solicitante, então depende da configuração 
            sobre se o usuário operador pode tratar chamados abertos por ele mesmo*/
            $allowTreat = false;
        } else {
            $allowTreat = true;
        }
    } else {
        /* Admin sempre pode tratar */
        $allowTreat = true;
    }


    $arrayStatusToMonitor = [];
    if (!empty($statusToMonitor)) {
        $arrayStatusToMonitor = explode(',', (string)$statusToMonitor);
        $alreadyRequestedFeedback = (in_array($row['status_cod'], $arrayStatusToMonitor) ? true : false);
        $alreadyAnswered = ($row['status_cod'] == $statusAnswered ? true : false);

        $allowRequestFeedback = (!$isClosed && !$isDone && !$isScheduled && !$isRequester && $isResponsible && !$alreadyRequestedFeedback);
    }

    

    $ticketWorkers = getTicketWorkers($conn, $cod);
    $hasWorker = (empty($ticketWorkers) ? false : true);
    $mainWorker = getTicketWorkers($conn, $cod, 1);
    $mainWorker = (!empty($mainWorker) ? $mainWorker['user_id'] : "");


    /* ASSENTAMENTOS */
    if ($allowTreat) {
        $entries = getTicketEntries($conn, $numero, true);
    } else {
        $entries = getTicketEntries($conn, $numero);
    }

    $assentamentos = count($entries);

    // var_dump($query2);


    /* CHECA SE A OCORRÊNCIA É SUB CHAMADO */
    $sqlPai = "select * from ocodeps where dep_filho = :cod ";
    $execpai = $conn->prepare($sqlPai);
    $execpai->execute([':cod' => $cod]);
    $rowPai = $execpai->fetch();
    if ($rowPai && $rowPai['dep_pai'] != "") {
        $parentTicket = $rowPai['dep_pai'];
    
        $msgPai = trans('FIELD_OCCO_SUB_CALL') . "<span id='parentTicketLink' data-value='".$rowPai['dep_pai']."'><strong>" . $rowPai['dep_pai'] . "</strong></span>";
    } else {
        $parentTicket = "";
        $msgPai = "";
    }


    $storeParent = [];
    $storeSons = [];
    $relations = [];
    $firstOfAll = getFirstFather($conn, $cod, $storeParent);
    if ($firstOfAll) {
        $relations = getTicketDownRelations($conn, $firstOfAll, $storeSons);
    }


    /* INÍCIO DAS CHECAGENS PARA A MONTAGEM DO MENU DE OPÇÕES */
    $showItemClosure = false;
    $showItemEdit = false;
    $showItemAttend = false;
    $showItemOpenSubcall = false;
    $showItemReopen = false;
    $showItemPrint = true;
    $showItemSla = true;
    $showItemDocTime = false; /* Essa função será removida - pouca utilidade e muito onerosa */
    $showItemSendMail = false;
    $showItemHistory = true;

    $showItemSchedule = false;

    $itemClosure = "";
    $itemEdit = "";
    $itemAttend = "";
    $itemOpenSubcall = "";
    $itemReopen = "";

    $itemPrint = "./print_ticket.php?numero=" . $row['numero']; /* trans('FIELD_PRINT_OCCO') */
    $itemSla = "./mostra_sla_definido.php?popup=true&numero=" . $row['numero']; /* trans('COL_SLA') */
    $itemDocTime = "./tempo_doc.php?popup=true&cod=" . $row['numero']; /* trans('FIELD_TIME_DOCUMENTATION') */
    $itemSendMail = "";
    $itemHistory = "./ticket_history.php?numero=" . $row['numero'];

    /* Só o próprio solicitante ou o gerente de área podem delegar o acesso - se a configuração global permitir */
    $showTicketDelegation = ($isRequester || $isAreaAdmin) && $_SESSION['s_nivel'] == 3 && $allowTicketsDelegation;
    
    if ($showApprovalOption) {
        $showItemClosure = false; /* Mudar pra true para exibir o menu */
        $itemClosure = " onClick=\"approvingTicket({$row['numero']})\""; 
    } else {
        if ($row['status_cod'] != 4 && $row['status_cod'] != $doneStatus && $allowTreat) {
            $showItemClosure = $showClosureOption;
            $itemClosure = "href=\"./ticket_close.php?numero={$row['numero']}\"";

            $showItemSchedule = true;
        }
    }
    

    $showAddResources = false;

    if ($allowTreat && !$isClosed && !$isDone) {
        $showAddResources = true;
        $showItemEdit = true;
        $itemEdit = "./ticket_edit.php?numero=" . $row['numero']; /* trans('BT_EDIT') */
    }

    if ($row['stat_painel_cod'] != 1 && $row['stat_painel_cod'] != 3 && ($allowTreat)) {
        $showItemAttend = true;
    }

    if (!$isClosed && !$isDone && $allowTreat) {
        $showItemOpenSubcall = true;
        $itemOpenSubcall = "./ticket_add.php?pai=" . $row['numero'];
    }


    /** 
     * Só permite reabertura para o usuário solicitante ou operador técnico (do próprio chamado) 
     * dentro do prazo limite pós encerramento e se o chamado não tiver sido aprovado e avaliado.
    */
    // if ($row['status_cod'] == 4 && $config['conf_allow_reopen'] && ($isRequester || $isResponsible) && !$isRated) {
    
    /* A partir da implementação da avaliação dos atendimento, agora somente os responsáveis pelo chamado podem reabrir */
    if (($isClosed || $isDone) && $config['conf_allow_reopen'] && $isResponsible && !$isRated) {
        

        /* Checar o limite de tempo */
        if ($config['conf_reopen_deadline']) {

            $date1 = new DateTime($row['data_fechamento']);
            $date2 = new DateTime();

            if ($date1->diff($date2)->days <= $config['conf_reopen_deadline']) {
                $showItemReopen = true;
            } else {
                $showItemReopen = false;
            }
        } else {
            // $showItemReopen = ($isRequester && !$isResponsible && $isDone ? false : true);
            $showItemReopen = true;
        }
    }


    if ($allowTreat && $mailConfig['mail_send']) {
        $showItemSendMail = true;
        $itemSendMail = "./form_send_mail.php?popup=true&numero=" . $row['numero']; /* trans('SEND_EMAIL') */
    }
    /* final das chegagens para a montagem do menu de opções */


    /* INÍCIO DAS CONSULTAS REFERENTES À OCORRÊNCIA */

    // $issueDetails = (!empty($row['prob_cod']) && $row['prob_cod'] != '-1' ? getIssueDetailed($conn, $row['prob_cod'])[0] : []);
    $issueDetails = (!empty($row['prob_cod']) && $row['prob_cod'] != '-1' ? getIssueDetailed($conn, $row['prob_cod']) : []);
    $issueDetails = (!empty($issueDetails) && $issueDetails[0] ? $issueDetails[0] : []);

    $descricao = getCleanHtmlText($row['descricao'], $row['is_purified']);
    
    $highlight = "";
    if (isset($_GET['destaca']) && !empty($_GET['destaca'])) {
        $highlight = getCleanHtmlText($_GET['destaca'], false);
        $descricao = destaca($highlight, $descricao);
    }

    $ShowlinkScript = "";
    $qryScript = "SELECT * FROM prob_x_script WHERE prscpt_prob_id = :prob_id ";
    $execQryScript = $conn->prepare($qryScript);
    $execQryScript->execute([':prob_id' => $row['prob_cod']]);
    if ($execQryScript->rowCount() > 0)
        $ShowlinkScript = "<a onClick=\"popup_alerta('../../admin/geral/scripts_documentation.php?action=endview&prob=" . $row['prob_cod'] . "')\" title='" . trans('HNT_SCRIPT_PROB') . "'><i class='far fa-lightbulb text-success'></i></a>";


    $global_link = getGlobalUri($conn, $numero);


    $dateOpen = (!empty($row['oco_real_open_date'] && $row['oco_real_open_date'] != '0000-00-00 00:00:00') ? formatDate($row['oco_real_open_date']) : formatDate($row['data_abertura']));
    $dateClose = formatDate($row['data_fechamento']);
    $dateLastSchedule = formatDate($row['oco_scheduled_to']);
    $dateScheduleTo = "";
    $timeScheduleTo = "";
    $dateRealOpen = formatDate($row['oco_real_open_date']);
    $scriptSolution = "";

    if ($isClosed || $isDone) {
        if ($row['data_abertura'] != $row['oco_real_open_date'] && $row['oco_real_open_date'] != '0000-00-00 00:00:00') {
            $dateLastSchedule = formatDate($row['data_abertura']);
            $dateClose = formatDate($row['data_fechamento']);
            $dateRealOpen = formatDate($row['oco_real_open_date']);
        } else {
            // $dateOpen = formatDate($row['data_abertura']);
            $dateOpen = (!empty($row['oco_real_open_date'] && $row['oco_real_open_date'] != '0000-00-00 00:00:00') ? formatDate($row['oco_real_open_date']) : formatDate($row['data_abertura']));
            $dateClose = formatDate($row['data_fechamento']);
        }

        $scriptSolution = $row['script_desc'];
    } else {
        if ($isScheduled) {
            // $dateOpen = formatDate($row['data_abertura']);
            $dateOpen = (!empty($row['oco_real_open_date'] && $row['oco_real_open_date'] != '0000-00-00 00:00:00') ? formatDate($row['oco_real_open_date']) : formatDate($row['data_abertura']));

            // $dateScheduleTo = formatDate($row['oco_scheduled_to']);
            $dateScheduleTo = dateScreen($row['oco_scheduled_to'], 0, 'd/m/Y H:i');

            $timeScheduleTo = explode(" ", $row['oco_scheduled_to'])[1];

        } else {
            // $dateOpen = formatDate($row['data_abertura']);
            $dateOpen = (!empty($row['oco_real_open_date'] && $row['oco_real_open_date'] != '0000-00-00 00:00:00') ? formatDate($row['oco_real_open_date']) : formatDate($row['data_abertura']));
            // $dateScheduleTo = formatDate($row['oco_scheduled_to']);
        }

        if ($row['data_abertura'] != $row['oco_real_open_date'] && $row['oco_real_open_date'] != '0000-00-00 00:00:00' && !empty($row['oco_real_open_date'])) {
            $dateLastSchedule = formatDate($row['data_abertura']);
            $dateRealOpen = formatDate($row['oco_real_open_date']);
        }
    }

    $qryMail = "SELECT * FROM mail_hist m, usuarios u WHERE m.mhist_technician = u.user_id AND
    m.mhist_oco = :cod ORDER BY m.mhist_date";
    $execMail = $conn->prepare($qryMail);
    $execMail->execute([':cod' => $cod]);
    $emails = $execMail->rowCount();


    $sqlFiles = "select * from imagens where img_oco = :cod";
    $resultFiles = $conn->prepare($sqlFiles);
    $resultFiles->execute([':cod' => $cod]);
    $hasFiles = $resultFiles->rowCount();


    /* FINAL DAS CONSULTAS REFERENTES À OCORRÊNCIA */



    $colLabel = "col-sm-3 text-md-right font-weight-bold p-2";
    $colsDefault = "small text-break border-bottom rounded p-2 bg-white"; /* border-secondary */
    $colContent = $colsDefault . " col-sm-3 col-md-3";
    $colContentLine = $colsDefault . " col-sm-9";
    $colContentLineFile = " text-break border-bottom rounded p-2 bg-white col-sm-9";

    // $descriptionContentClass = "small text-break border border-secondary rounded p-2 bg-white col-sm-9";
    $descriptionContentClass = "small text-break alert alert-secondary rounded p-4 bg-white col-sm-9";

    $ticketAuxWorkers = getTicketWorkers($conn, $cod, 2);
    $selectAuxWorkers = [];

    if (!empty($ticketAuxWorkers)) {
        foreach ($ticketAuxWorkers as $aux) {
            $selectAuxWorkers[] = $aux['user_id'];
        }
    }
    $selectAuxWorkersJs = json_encode($selectAuxWorkers);
    ?>


    <div class="container">
        <div id="idLoad" class="loading" style="display:none"></div>
    </div>

    <!-- MENU DE OPÇÕES -->
    <nav class="navbar navbar-expand-md navbar-light  p-0 rounded" style="background-color: #48606b;">
        <div class="ml-2 font-weight-bold text-white"><?= trans('NUMBER_ABBREVIATE'); ?> <?= $row['numero']; ?>&nbsp;<span id="show_reminders" data-toggle="popover" data-content="" data-placement="top" title="<?= trans('HELPER_TICKET_REMINDERS'); ?>"><i class="fas fa-bookmark"></i></span></div> <!-- navbar-brand -->
        <button class="navbar-toggler" type="button" data-toggle="collapse" data-target="#idMenuOcorrencia" aria-controls="idMenuOcorrencia" aria-expanded="false" aria-label="Toggle navigation">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse justify-content-end" id="idMenuOcorrencia">
            <div class="navbar-nav ml-2 mr-2">

                <?php
                
                if ($showAddResources) {
                ?>
                    <a class="nav-link small text-white" onclick="addResource('<?= $row['numero']; ?>')"><i class="fas fa-plus"></i><?= trans('RESOURCES'); ?></a>
                <?php
                }
                
                
                
                if ($showItemSchedule) {
                ?>
                    <a class="nav-link small text-white" onclick="scheduleTicket('<?= $row['numero']; ?>')"><i class="fas fa-calendar-alt"></i><?= trans('TO_SCHEDULE_OR_TO_ROUTE'); ?></a>
                <?php
                }
                if ($showItemAttend) {
                ?>
                    <a class="nav-link small text-white" onclick="confirmAttendModal('<?= $row['numero']; ?>')"><i class="fas fa-thumbtack"></i><?= trans('GET_THE_TICKET_TO_TREAT'); ?></a>
                <?php
                }
                if ($showItemReopen) {
                ?>
                    <a class="nav-link small text-white" onclick="confirmReopen('<?= $row['numero']; ?>')"><i class="fas fa-external-link-alt"></i><?= trans('REOPEN'); ?></a>
                <?php
                }
                if ($showItemEdit) {
                ?>
                    <a class="nav-link small text-white" href="<?= $itemEdit; ?>"><i class="fas fa-edit"></i><?= trans('BT_EDIT'); ?></a>
                <?php
                }
                if ($showItemClosure) {
                ?>
                    <a class="nav-link small <?= $closingTextClass; ?>" <?= $itemClosure; ?>><i class="fas fa-check"></i><?= $closingText; ?></a>
                <?php
                }
                if ($showItemPrint) {
                ?>
                    <a class="nav-link small text-white" href="<?= $itemPrint; ?>"><i class="fas fa-print"></i><?= trans('FIELD_PRINT_OCCO'); ?></a>
                <?php
                }


                if ($showItemSla) {
                ?>
                    <a class="nav-link small text-white" href="#" onclick="showSlaDetails('<?= $row['numero']; ?>', 'onclick')"><i class="fas fa-handshake"></i><?= trans('COL_SLA'); ?></a>
                <?php
                }
                if ($showItemOpenSubcall) {
                ?>
                    <a class="nav-link small text-white" href="<?= $itemOpenSubcall; ?>"><i class="fas fa-stream"></i><?= trans('TO_OPEN_SUBTICKET'); ?></a>
                <?php
                }
                if ($showItemSendMail) {
                ?>
                    <a class="nav-link small text-white" href="<?= $itemSendMail; ?>"><i class="fas fa-envelope"></i><?= trans('SEND_EMAIL'); ?></a>
                <?php
                }
                if ($showTicketDelegation) {
                ?>
                    <a class="nav-link small text-white" href="#" id="ticketDelegation"><i class="fas fa-users-cog"></i><?= trans('DELEGATIONS'); ?></a>
                <?php
                }
                if ($showItemHistory) {
                ?>
                    <a class="nav-link small text-white" href="<?= $itemHistory; ?>"><i class="fas fa-file-signature"></i><?= trans('MNL_CHANGES_HISTORY'); ?></a>
                <?php
                }
                ?>

            </div>
        </div>
    </nav>
    <!-- FINAL DO MENU DE OPÇÕES-->



    <div class="modal" tabindex="-1" style="z-index:9001!important" id="modalSubs">
        <div class="modal-dialog modal-xl">
            <div class="modal-content">
                <div id="divSubDetails"></div>
            </div>
        </div>
    </div>
    <div class="modal" id="modal" tabindex="-1" style="z-index:9001!important">
        <div class="modal-dialog modal-xl">
            <div class="modal-content">
                <div id="divDetails" style="position:relative">
                    <iframe id="iframeTicketInfo"  frameborder="1" style="position:absolute;top:0px;width:100%;height:100vh;"></iframe>
                </div>
            </div>
        </div>
    </div>


    <!-- Modal de confirmação de atendimento-->
    <div class="modal fade" id="modalGetTicket" tabindex="-1" style="z-index:2001!important" role="dialog" aria-labelledby="getit" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div id="divResultGetTicket"></div>
                <div class="modal-header bg-light">
                    <h5 class="modal-title" id="getit"><i class="fas fa-thumbtack"></i>&nbsp;<?= trans('GET_THE_TICKET_TO_TREAT'); ?>&nbsp;<span id="j_param_id"></span></h5>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <div class="modal-body">
                    <?= trans('CONFIRM_ATTEND'); ?>
                </div>
                <!-- Assentamento -->
                <div class="row mx-2">
                    <div class="form-group col-md-12">
                        <textarea class="form-control " name="entry" id="entry" placeholder="<?= trans('PLACEHOLDER_ASSENT'); ?>"></textarea>
                    </div>
                </div>

                <?php
                /* Só exibe as opções de envio de e-mail se o envio estiver habilitado nas configurações do sistema */
                if ($mailConfig['mail_send']) {
                ?>
                    <div class="row mx-2">
                        <div class="col"><i class="fas fa-envelope text-secondary"></i>&nbsp;<?= trans('OCO_FIELD_SEND_MAIL_TO'); ?>:</div>
                    </div>
                    <div class="row mx-2">
                        <div class="form-group col-md-12">
                            <div class="form-check form-check-inline">
                                <input class="form-check-input " type="checkbox" name="mailAreaIn" value="ok" id="mailAreaIn">
                                <legend class="col-form-label col-form-label-sm"><?= trans('RESPONSIBLE_AREA'); ?></legend>
                            </div>

                            <?php
                            if (getOpenerLevel($conn, $row['numero']) == 3 || !empty($row['contato_email'])) { /* Se foi aberto pelo usuário final ou se tem e-mail de contato */
                            ?>
                                <div class="form-check form-check-inline">
                                    <input class="form-check-input " type="checkbox" name="mailUserIn" value="ok" id="mailUserIn">
                                    <legend class="col-form-label col-form-label-sm"><?= trans('CONTACT'); ?></legend>
                                </div>
                            <?php
                            }
                            ?>

                        </div>
                    </div>
                <?php
                }
                ?>

                <div class="modal-footer bg-light">
                    <button type="button" id="getItButton" class="btn "><?= trans('BT_OK'); ?></button>
                    <button type="button" class="btn btn-secondary" data-dismiss="modal"><?= trans('BT_CANCEL'); ?></button>
                </div>
            </div>
        </div>
    </div>


    <?php

        /* Se existem chamados relacionados | subchamados */
        // if ($existeSub) {
        if ($firstOfAll) {
            ?>
            <div class="modal fade" id="modalDefineProject" tabindex="-1" style="z-index:2001!important" role="dialog" aria-labelledby="projectDefinition" aria-hidden="true">
                <div class="modal-dialog">
                    <div class="modal-content">
                        <div id="divResultDefineProject"></div>
                        <div class="modal-header bg-light">
                            <h5 class="modal-title" id="defineProjectTitle"><i class="fas fa-project-diagram"></i>&nbsp;<?= trans('PROJECT_DEFINITION'); ?></h5>
                            <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                                <span aria-hidden="true">&times;</span>
                            </button>
                        </div>
                        <div class="modal-body">
                            <?= trans('PROVIDE_PROJECT_DEFINITION'); ?>
                        </div>
                        <!-- Campos para definição do projeto -->
                        <div class="row mx-2">
                            <div class="form-group col-md-12">
                                <input type="text" name="project_name" id="project_name" class="form-control " placeholder="<?= trans('PLACEHOLDER_PROJECT_NAME'); ?>">
                            </div>
                            <div class="form-group col-md-12">
                                <textarea class="form-control " name="project_description" id="project_description" placeholder="<?= trans('PLACEHOLDER_PROJECT_DESCRIPTION'); ?>"></textarea>
                            </div>
                        </div>

                        <div class="modal-footer bg-light">
                            <button type="button" id="projectButton" class="btn "><?= trans('BT_OK'); ?></button>
                            <button type="button" class="btn btn-secondary" data-dismiss="modal"><?= trans('BT_CANCEL'); ?></button>
                        </div>
                    </div>
                </div>
            </div>
            <?php
        }



        if ($btSetCost) {
            $totalFromResources = getTotalPricesFromTicket($conn, $row['numero']);
            $totalFromResourcesFormated = priceScreen($totalFromResources);
            ?>
            <!-- Modal para definição ou atualização do custo do chamado -->
            <div class="modal fade" id="modalSetTicketCost" tabindex="-1" style="z-index:2001!important" role="dialog" aria-labelledby="setTicketCost" aria-hidden="true">
                <div class="modal-dialog">
                    <div class="modal-content">
                        <div id="divResultSetCost"></div>
                        <div class="modal-header bg-light">
                            <h5 class="modal-title" id="setTicketCostTitle"><i class="fas fa-comment-dollar"></i>&nbsp;<?= trans('TITLE_SET_TICKET_COST'); ?>&nbsp;</h5>
                            <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                                <span aria-hidden="true">&times;</span>
                            </button>
                        </div>
                        <div class="modal-body">
                            <?= trans('MSG_SET_TICKET_COST'); ?>
                        </div>
                        <!-- Valor total de recursos alocados -->
                        <div class="row mx-2">
                            <div class="form-group col-md-12">
                                <input type="text" name="total_from_resources" id="total_from_resources" class="form-control " placeholder="<?= trans('PLACEHOLDER_TICKET_COST'); ?>" value="<?= trans('RESOURCES_COST') . "&nbsp;" . trans('CURRENCY') . "&nbsp;" . $totalFromResourcesFormated; ?>" disabled>
                            </div>
                        </div>
                        <!-- Input para definição do Custo do chamado -->
                        <div class="row mx-2">
                            <div class="form-group col-md-12">
                                <!-- prepend R$-->
                                <div class="input-group">
                                    <div class="input-group-prepend">
                                        <span class="input-group-text">R$</span>
                                    </div>
                                    <input type="text" name="ticket_cost" id="ticket_cost" class="form-control " placeholder="<?= trans('PLACEHOLDER_TICKET_COST'); ?>" value="<?= $currentCost; ?>">
                                </div>
                               <input type="hidden" name="current_cost" id="current_cost" value="<?= $currentCost; ?>">
                            </div>
                        </div>
                        <!-- Assentamento -->
                        <div class="row mx-2">
                            <div class="form-group col-md-12">
                                <textarea class="form-control " name="set_cost_entry" id="set_cost_entry" placeholder="<?= trans('PLACEHOLDER_ASSENT'); ?>"></textarea>
                            </div>
                        </div>


                        <div class="modal-footer bg-light">
                            <button type="button" id="setTicketCostModalButton" class="btn "><?= trans('BT_OK'); ?></button>
                            <button type="button" class="btn btn-secondary" data-dismiss="modal"><?= trans('BT_CANCEL'); ?></button>
                        </div>
                    </div>
                </div>
            </div>
            <?php
        }




        if ($has_cost) {
            ?>
            <!-- Modal de solicitação de autorização do custo do chamado -->
            <div class="modal fade" id="modalRequestAuthorization" tabindex="-1" style="z-index:2001!important" role="dialog" aria-labelledby="requestAuthorization" aria-hidden="true">
                <div class="modal-dialog">
                    <div class="modal-content">
                        <div id="divResultRequestAuthorization"></div>
                        <div class="modal-header bg-light">
                            <h5 class="modal-title" id="requestAuthorizationTitle"><i class="fas fa-user-check"></i>&nbsp;<?= trans('BT_REQUEST_AUTHORIZATION'); ?>&nbsp;</h5>
                            <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                                <span aria-hidden="true">&times;</span>
                            </button>
                        </div>
                        <div class="modal-body">
                            <?= trans('MSG_AUTHORIZATION_REQUEST_HELPER'); ?>
                        </div>
                        <!-- Assentamento -->
                        <div class="row mx-2">
                            <div class="form-group col-md-12">
                                <textarea class="form-control " name="request_authorization_entry" id="request_authorization_entry" placeholder="<?= trans('PLACEHOLDER_ASSENT'); ?>"></textarea>
                            </div>
                        </div>

                        <div class="modal-footer bg-light">
                            <button type="button" id="requestAuthorizationButton" class="btn "><?= trans('BT_OK'); ?></button>
                            <button type="button" class="btn btn-secondary" data-dismiss="modal"><?= trans('BT_CANCEL'); ?></button>
                        </div>
                    </div>
                </div>
            </div>
            <?php
        }

        if ($allowRequestFeedback) {
            ?>
            <!-- Se for elegível - Modal para solicitar retorno do solicitante -->
            <div class="modal fade" id="modalRequestFeedback" tabindex="-1" style="z-index:2001!important" role="dialog" aria-labelledby="requestFeedback" aria-hidden="true">
                <div class="modal-dialog">
                    <div class="modal-content">
                        <div id="divResultRequestFeedback"></div>
                        <div class="modal-header bg-light">
                            <h5 class="modal-title" id="requestFeedback"><i class="fas fa-user-clock"></i>&nbsp;<?= trans('REQUEST_FEEDBACK'); ?>&nbsp;<span id="j_param_id"></span></h5>
                            <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                                <span aria-hidden="true">&times;</span>
                            </button>
                        </div>
                        <div class="modal-body">
                            <?= message('info', '', trans('MSG_REQUEST_FEEDBACK'), '', '', true); ?>
                        </div>
                        <!-- Assentamento -->
                        <div class="row mx-2 mt-0">
                            <div class="form-group col-md-12">
                                <textarea class="form-control " name="entryRequestFeedback" id="entryRequestFeedback" placeholder="<?= trans('WRITE_YOUR_MESSAGE'); ?>"></textarea>
                            </div>
                        </div>
                        <div class="row mx-2">
                            <div class="form-group col-md-12">
                                <select class="form-control" name="statusRequestFeedback" id="statusRequestFeedback">
                                    <?php
                                        $listStatus = getStatus($conn);
                                        foreach ($listStatus as $stat) {
                                            if (in_array($stat['stat_id'], $arrayStatusToMonitor)) {
                                            ?>
                                                <option value="<?= $stat['stat_id']; ?>"><?= $stat['status']; ?></option>
                                            <?php
                                            }
                                        }
                                    ?>
                                </select>
                                <small id="statusRequestFeedbackHelp" class="form-text text-muted"><?= trans('NEW_STATUS_UNTIL_FEEDBACK'); ?></small>
                            </div>
                        </div>

                        <?= csrf_input('requestFeedback'); ?>
                        <div class="modal-footer bg-light">
                            <button type="button" id="requestFeedbackButton" class="btn "><?= trans('BT_OK'); ?></button>
                            <button type="button" class="btn btn-secondary" data-dismiss="modal"><?= trans('BT_CANCEL'); ?></button>
                        </div>
                    </div>
                </div>
            </div>
            <?php
        }
    

        if ($isAuthorizer) {
            ?>
            <!-- Modal para autorização do custo do chamado -->
            <div class="modal fade" id="modalAuthorization" tabindex="-1" style="z-index:2001!important" role="dialog" aria-labelledby="authorization" aria-hidden="true" data-backdrop="static" data-keyboard="false">
                <div class="modal-dialog modal-lg" role="document">
                    <div class="modal-content">
                        <div id="divResultAuthorization"></div>
                        <div class="modal-header text-center bg-light">

                            <h4 class="modal-title w-100 font-weight-bold text-secondary"><i class="fas fa-user-check"></i>&nbsp;<?= trans('OPT_OPERATION_AUTHORIZATION'); ?></h4>
                            <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                                <span aria-hidden="true">&times;</span>
                            </button>
                        </div>

                        <div class="row mx-2 mt-4">
                            <div class="form-group col-md-12">
                                <h5><?= trans('THE_TICKET_COST_IS'); ?>:&nbsp;<span class="ticket-cost"><?= trans('CURRENCY'); ?>&nbsp;<?= $cost_field_info['field_value']; ?></span></h5><hr />
                                <h5><?= trans('DO_YOU_AUTHORIZE_THIS_SERVICE'); ?></h5>
                            </div>
                        </div>
                        
                        <!-- Autoriza o atendimento ou nao -->
                        <div class="row mx-2">
                            <div class="form-group col-md-12 switch-field container-switch">
                                <input type="radio" id="authorized" name="authorized" value="yes" checked/>
                                <label for="authorized"><?= trans('YES'); ?>&nbsp;&nbsp;<i class="fas fa-thumbs-up"></i></label>
                                <input type="radio" id="authorized_no" name="authorized" value="no" />
                                <label for="authorized_no"><?= trans('NOT'); ?>&nbsp;&nbsp;<i class="fas fa-thumbs-down"></i></label>
                            </div>
                        </div>

                        <!-- Comentário / justificativa -->
                        <div class="row mx-2">
                            <div class="form-group col-md-12 ">
                                <textarea class="form-control " name="authorization_entry" id="authorization_entry" placeholder="<?= trans('PLACEHOLDER_ASSENT'); ?>"></textarea>
                            </div>
                        </div>
                        
                        <div class="row mx-2 mt-0 d-none" id="msg-case-not-authorized">
                            <div class="form-group col-md-12">
                                <?= message('info', '', trans('MSG_CASE_NOT_AUTHORIZED'), '', '', 1); ?>
                            </div>
                        </div>
                        

                        <div class="modal-footer d-flex justify-content-end bg-light">
                            <button id="authorizationButton" class="btn "><?= trans('BT_OK') ?></button>
                            <button id="cancelAuthorization" class="btn btn-secondary" data-dismiss="modal" aria-label="Close"><?= trans('BT_CANCEL'); ?></button>
                        </div>
                    </div>
                </div>
            </div>
            <?php
        }
    ?>    


    <!-- Modal de validacao do atendimento -->
    <div class="modal fade" id="modalValidate" tabindex="-1" style="z-index:2001!important" role="dialog" aria-labelledby="myModalValidate" aria-hidden="true" data-backdrop="static" data-keyboard="false">
        <div class="modal-dialog modal-lg" role="document">
            <div class="modal-content">
                <div id="divResultValidate"></div>
                <div class="modal-header text-center bg-light">

                    <h4 class="modal-title w-100 font-weight-bold text-secondary"><i class="fas fa-check"></i>&nbsp;<?= trans('APPROVING_AND_CLOSE'); ?></h4>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>

                <div class="row mx-2 mt-4">
                    <div class="form-group col-md-12">
                        <h5><?= trans('HAS_YOUR_REQUEST_BEEN_FULFILLED'); ?></h5>
                    </div>
                </div>
                
                <!-- Valida o atendimento ou nao -->
                <div class="row mx-2">
                    <div class="form-group col-md-12 switch-field container-switch">
                        <input type="radio" id="approved" name="approved" value="yes" checked/>
                        <label for="approved"><?= trans('YES'); ?>&nbsp;&nbsp;<i class="fas fa-thumbs-up"></i></label>
                        <input type="radio" id="approved_no" name="approved" value="no" />
                        <label for="approved_no"><?= trans('NOT'); ?>&nbsp;&nbsp;<i class="fas fa-thumbs-down"></i></label>
                    </div>
                </div>

                <!-- Avaliação do atendimento -->
                <div class="row mx-2 mt-4">
                    <div class="form-group col-md-12">
                        <h5 id="rating_title"><?= trans('HOW_DO_YOU_RATE_THE_SERVICE'); ?></h5>
                    </div>
                </div>
                <div class="row mx-2" id="options-to-rate">
                    <div class="form-group col-md-12 switch-field container-switch">
                        <div class="multi-switch">
                            <input type="radio" id="rating_great" name="rating" value="rating_great" checked/>
                            <label for="rating_great" class="color-great"><?= trans('ASSESSMENT_GREAT'); ?></label>
                            <input type="radio" id="rating_good" name="rating" value="rating_good" />
                            <label for="rating_good" class="color-good"><?= trans('ASSESSMENT_GOOD'); ?></label>
                            <input type="radio" id="rating_regular" name="rating" value="rating_regular" />
                            <label for="rating_regular" class="color-regular"><?= trans('ASSESSMENT_REGULAR'); ?></label>
                            <input type="radio" id="rating_bad" name="rating" value="rating_bad" />
                            <label for="rating_bad" class="color-bad"><?= trans('ASSESSMENT_BAD'); ?></label>
                        </div>
                    </div>
                </div>

                <!-- Comentário / justificativa -->
                <div class="row mx-2">
                    <div class="form-group col-md-12 ">
                        <textarea class="form-control " name="service_done_comment" id="service_done_comment" placeholder="<?= trans('PLACEHOLDER_ASSENT'); ?>"></textarea>
                    </div>
                </div>
                
                <div class="row mx-2 mt-0 d-none" id="msg-case-not-approved">
                    <div class="form-group col-md-12">
                        <?= message('info', '', trans('MSG_CASE_NOT_APPROVED'), '', '', 1); ?>
                    </div>
                </div>
                

                <div class="modal-footer d-flex justify-content-end bg-light">
                    <button id="confirmApproved" class="btn "><?= trans('BT_OK') ?></button>
                    <button id="cancelApproved" class="btn btn-secondary" data-dismiss="modal" aria-label="Close"><?= trans('BT_CANCEL'); ?></button>
                </div>
            </div>
        </div>
    </div>


    <!-- Modal de confirmação de reabertura do chamado-->
    <div class="modal fade" id="modalReopenTicket" tabindex="-1" style="z-index:2001!important" role="dialog" aria-labelledby="reopenIt" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
            <div id="divResultReopen"></div>
                <div class="modal-header bg-light">
                    <h5 class="modal-title" id="reopenIt"><i class="fas fa-external-link-alt"></i>&nbsp;<?= trans('REOPEN_THE_TICKET'); ?>&nbsp;<span id="j_param_id"></span></h5>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <div class="modal-body">
                    <?= trans('CONFIRM_REOPEN'); ?>?
                </div>
                
                
                <!-- Assentamento -->
                <div class="row mx-2">
                    <div class="form-group col-md-12">
                        <textarea class="form-control " name="reopen_entry" id="reopen_entry" placeholder="<?= trans('COL_JUSTIFICATION'); ?>"></textarea>
                    </div>
                </div>
                
                <?php
                /* Só exibe as opções de envio de e-mail se o envio estiver habilitado nas configurações do sistema */
                if ($mailConfig['mail_send']) {
                ?>
                    <div class="row mx-2">
                        <div class="col"><i class="fas fa-envelope text-secondary"></i>&nbsp;<?= trans('OCO_FIELD_SEND_MAIL_TO'); ?>:</div>
                    </div>
                    <div class="row mx-2">
                        <div class="form-group col-md-12">
                            <div class="form-check form-check-inline">
                                <input class="form-check-input " type="checkbox" name="mailAreaReopen" value="ok" id="mailAreaReopen">
                                <legend class="col-form-label col-form-label-sm"><?= trans('RESPONSIBLE_AREA'); ?></legend>
                            </div>

                            <?php
                            if (getOpenerLevel($conn, $row['numero']) == 3 || !empty($row['contato_email'])) { /* Se foi aberto pelo usuário final ou se tem e-mail de contato */
                            ?>
                                <div class="form-check form-check-inline">
                                    <input class="form-check-input " type="checkbox" name="mailUserReopen" value="ok" id="mailUserReopen">
                                    <legend class="col-form-label col-form-label-sm"><?= trans('CONTACT'); ?></legend>
                                </div>
                            <?php
                            }
                            ?>

                        </div>
                    </div>
                <?php
                }
                ?>
                <div class="modal-footer bg-light">
                    <button type="button" id="reopenItButton" class="btn "><?= trans('BT_OK'); ?></button>
                    <button type="button" class="btn btn-secondary" data-dismiss="modal"><?= trans('BT_CANCEL'); ?></button>
                </div>
            </div>
        </div>
    </div>

    <input type="hidden" name="has_main_worker" id="has_main_worker" value="<?= $mainWorker; ?>">
    <input type="hidden" name="isScheduled" id="isScheduled" value="<?= $isScheduled; ?>" />

    <?php
        if ($_SESSION['s_can_route']) {
            $title1 = trans('SCHEDULE_OR_ROUTE_TICKET');

            if ($hasWorker) {
                $title2 = trans('TICKET_HAS_ROUTED');
            } else {
                $title2 = trans('SCHEDULE_OR_ROUTE_TICKET_HELPER');
            }
        } else {
            $title1 = trans('SCHEDULE_TICKET');
            $title2 = trans('SCHEDULE_TICKET_HELPER');
        }

        $btSchedule = trans('BT_SCHEDULE');
        if ($isScheduled) {
            $btSchedule = trans('BT_RESCHEDULE');
        }
    
        if ($allowTreat && !$isClosed && !$isDone) {
            ?>
            <!-- Modal para adicionar recursos ao chamado -->
            <form method="post" action="<?= htmlspecialchars($_SERVER['PHP_SELF'], ENT_QUOTES, 'UTF-8'); ?>" id="form_resources">
                <?= csrf_input(); ?>
            <div class="modal fade" id="modalResource" tabindex="-1" style="z-index:2001!important" role="dialog" aria-labelledby="myModalResource" aria-hidden="true" data-backdrop="static" data-keyboard="false">
                <div class="modal-dialog modal-xl" role="document">
                    <div class="modal-content">
                        <div id="divResultResource"></div>
                        <div class="modal-header text-center bg-light">

                            <h4 class="modal-title w-100 font-weight-bold text-secondary"><i class="fas fa-plus-square"></i>&nbsp;<?= trans('RESOURCES_ALLOCATION'); ?></h4>
                            <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                                <span aria-hidden="true">&times;</span>
                            </button>
                        </div>
                        

                        <?php
                            
                            $idx = 0;
                            if (!empty($resources_info)) {
                                // Recursos já alocados para o chamado
                                foreach ($resources_info as $resource) {
                                    // $modelInfo = getAssetsModels($conn, $resource['model_id'], null, null, 1, ['t.tipo_nome']);
                                    $marginTop = ($idx == 0) ? 'mt-4' : '';
                                    ?>
                                        <div class="row mx-2 <?= $marginTop; ?> old_resources_row">
                                            <div class="form-group col-md-6 <?= $resource['model_id']; ?>">
                                                <div class="field_wrapper_specs">
                                                    <div class="input-group">
                                                        <div class="input-group-prepend">
                                                            <div class="input-group-text">
                                                                <a href="javascript:void(0);" class="remove_button_resource" data-random="<?= $resource['model_id']; ?>" title="<?= trans('REMOVE'); ?>"><i class="fa fa-trash text-danger"></i></a>
                                                            </div>
                                                        </div>
                                                        <select class="form-control bs-select" name="resource[]" id="resource<?= $resource['model_id']; ?>">

                                                            <option data-subtext="<?= $resource['categoria']; ?>" data-model="<?= $resource['model_id']; ?>" value="<?= $resource['model_id']; ?>" selected><?= $resource['modelo_full']; ?></option>
                                                            <?php
                                                        ?>
                                                        </select>
                                                    </div>
                                                    <small class="form-text text-muted"><?= trans('TYPE_OF_RESOURCE'); ?></small>
                                                </div>
                                            </div>

                                            <div class="form-group col-md-2 <?= $resource['model_id']; ?>">
                                                <div class="field_wrapper_specs" >
                                                    <input type="number" class="form-control amount-control" data-random="<?= $resource['model_id']; ?>" name="amount[]" id="amount<?= $resource['model_id']; ?>" value="<?= $resource['amount']; ?>" data-oldvalue="<?= $resource['amount']; ?>" required min="1" onchange="updateRowPrice(<?= $resource['model_id']; ?>)" />
                                                    <small class="form-text text-muted"><?= trans('COL_AMOUNT'); ?></small>
                                                </div>
                                            </div>
                                            <div class="form-group col-md-2 <?= $resource['model_id']; ?>">
                                                <div class="field_wrapper_specs" >
                                                    <input type="text" class="form-control " name="unitary_price[]" id="unitary_price<?= $resource['model_id']; ?>" value="<?= $resource['unitary_price']; ?>" data-random="<?= $resource['model_id']; ?>" readonly />
                                                    <small class="form-text text-muted"><?= trans('UNITARY_PRICE'); ?></small>
                                                </div>
                                            </div>
                                            <div class="form-group col-md-2 <?= $resource['model_id']; ?>">
                                                <div class="field_wrapper_specs" >
                                                    
                                                    <?php
                                                        $rowPrice = $resource['unitary_price'] * $resource['amount'];
                                                    ?>
                                                    <input type="text" class="form-control row-price" name="row_price[]" id="row_price<?= $resource['model_id']; ?>" value="<?= $rowPrice; ?>" data-oldvalue="<?= $rowPrice; ?>" data-random="<?= $resource['model_id']; ?>" readonly />
                                                    <input type="hidden" name="row_price_hidden[]" id="row_price_hidden<?= $resource['model_id']; ?>" class="row-price-hidden" value="<?= $rowPrice; ?>" data-random="<?= $resource['model_id']; ?>" />


                                                    <small class="form-text text-muted"><?= trans('TOTAL'); ?></small>
                                                </div>
                                            </div>

                                        </div>
                                    
                                    <?php 
                                    $idx++;
                                }
                            }
                            $marginTop = ($idx == 0) ? 'mt-4' : '';
                        ?>
                        <!-- Novos recursos que podem ser alocados -->
                        <div class="row mx-2 <?= $marginTop; ?>">

                            <div class="form-group col-md-6">
                                <div class="field_wrapper_specs" id="field_wrapper_specs">
                                    <div class="input-group">
                                        <div class="input-group-prepend">
                                            <div class="input-group-text">
                                                <a href="javascript:void(0);" class="add_button_resources" title="<?= trans('ADD'); ?>"><i class="fa fa-plus"></i></a>
                                            </div>
                                        </div>
                                        <select class="form-control bs-select" id="resource" name="resource[]">
                                            <option value=""><?= trans('TYPE_OF_RESOURCE'); ?></option>
                                            <?php
                                                
                                                $types = getAssetsModels($conn, null, null, null, 1, ['t.tipo_nome'], 1);
                                                foreach ($types as $type) {
                                                    
                                                    $fullType = $type['tipo'] . ' - ' . $type['fabricante'] . ' - ' . $type['modelo'];
                                                    ?>
                                                    <option data-subtext="<?= $type['cat_name']; ?>" data-model="<?= $type['codigo']; ?>" value="<?= $type['codigo']; ?>"><?= $fullType; ?></option>
                                                    <?php
                                                }
                                            ?>
                                        </select>
                                    </div>
                                    <small class="form-text text-muted"><?= trans('TYPE_OF_RESOURCE'); ?></small>
                                </div>
                            </div>
                            <div class="form-group col-md-2">
                                <div class="field_wrapper_specs" >
                                    <input type="number" class="form-control amount-control" data-random='' id="amount" name="amount[]" value="1" required min="1"/>
                                    <small class="form-text text-muted"><?= trans('COL_AMOUNT'); ?></small>
                                </div>
                            </div>
                            <div class="form-group col-md-2">
                                <div class="field_wrapper_specs" >
                                    <input type="text" class="form-control " id="unitary_price" name="unitary_price[]" value="0" readonly />
                                    <small class="form-text text-muted"><?= trans('UNITARY_PRICE'); ?></small>
                                </div>
                            </div>
                            <div class="form-group col-md-2">
                                <div class="field_wrapper_specs" >
                                    <input type="text" class="form-control row-price" id="row_price" name="row_price[]" value="0" readonly />
                                    <small class="form-text text-muted"><?= trans('TOTAL'); ?></small>
                                </div>
                            </div>
                            
                        </div>

                        <!-- Receberá cada um dos recursos alocados no chamado -->
                        <!-- <div id="new_resources_row" class="form-group row my-4 new_resources_row">
                        </div> -->
                        <div id="new_resources_row" class="row mx-2 mt-1 new_resources_row">
                        </div>

                        <div id="summary" class="row mx-2 mt-4">
                            <div class="form-group col-md-10"></div>
                            <div class="form-group col-md-2">
                                <div>
                                    <input type="text" class="form-control " id="summary_rows_prices" name="summary_rows_prices" value="0" readonly />
                                    <small class="form-text text-muted"><?= trans('SUMMARY_TOTAL'); ?></small>
                                </div>
                            </div>
                        </div>

                        <div class="modal-footer d-flex justify-content-end bg-light">
                            <button id="confirmResource" class="btn btn-primary"><?= trans('BT_UPDATE'); ?></button>
                            <button id="cancelResource" class="btn btn-secondary" data-dismiss="modal" aria-label="Close"><?= trans('BT_CANCEL'); ?></button>
                        </div>
                    </div>
                </div>
            </div>
            <input type="hidden" name="numero" id="numero" value="<?= $numero; ?>">
            </form>

            <?php
        }
    ?>
    


    <!-- Modal de agendamento -->
    <div class="modal fade" id="modalSchedule" tabindex="-1" style="z-index:2001!important" role="dialog" aria-labelledby="myModalSchedule" aria-hidden="true" data-backdrop="static" data-keyboard="false">
        <div class="modal-dialog modal-lg" role="document">
            <div class="modal-content">
                <div id="divResultSchedule"></div>
                <div class="modal-header text-center bg-light">

                    <h4 class="modal-title w-100 font-weight-bold text-secondary"><i class="fas fa-calendar-alt"></i>&nbsp;<?= $title1; ?></h4>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                
                <div class="row p-3">
                    <?php
                        if ($_SESSION['s_can_route'] && $hasWorker) {
                            ?>
                            <div class="col-12">
                                <?= message('info', '', $title2, '', '', true); ?>
                                <button class="btn btn-primary text-nowrap" id="update"><?= trans('EDIT_ROUTE'); ?></button>&nbsp;
                            </div>
                            <?php
                        }
                    ?>
                </div>

                <?php
                    if ($_SESSION['s_can_route']) {
                        ?>
                        <div class="row mx-2">
                            <div class="form-group col-md-6">
                                <select class="form-control" name="main_worker" id="main_worker">
                                </select>
                                <small class="form-text text-muted" id="loadCalendar"><?= trans('HELPER_WORKER_LABEL'); ?> <a href="#"  class="text-primary"><?= trans('CALENDAR'); ?></a></small>
                            </div>
                            <div class="form-group col-md-6">
                                <select class="form-control sel-multi" name="aux_worker[]" id="aux_worker" multiple="multiple" disabled>
                                <?php
                                    
                                    if (!empty($row['area_cod']) && $row['area_cod'] != '-1') {
                                        $workers = getUsersByArea($conn, $row['area_cod'], true, null, true);
                                    } else {
                                        $workers = getUsers($conn, null, [1,2], null, true);
                                    }
                                
                                    $ticketAuxWorkers = getTicketWorkers($conn, $cod, 2);
                                    foreach ($workers as $worker) {

                                        $selected = "";
                                        foreach ($ticketAuxWorkers as $ticketAuxWorker) {
                                            if ($worker['user_id'] == $ticketAuxWorker['user_id']) {
                                                $selected = "selected";
                                            }
                                        }
                                        echo "<option value='".$worker['user_id']."' {$selected}>".$worker['nome']."</option>";
                                    }
                                ?>
                                </select>
                                <small class="form-text text-muted"><?= trans('HELPER_AUX_WORKER_LABEL'); ?></small>
                            </div>
                        </div>
                       
                        <?php
                    } else {
                        ?>
                            <input type="hidden" name="main_worker" id="main_worker">
                            <input type="hidden" name="aux_worker" id="aux_worker">
                        <?php
                    }
                ?>


                <div class="row mx-2">

                    <div class="form-group col-md-12">
                        <input type="text" class="form-control " id="idDate_schedule" name="date_schedule" placeholder="<?= trans('DATE_TO_SCHEDULE'); ?>" value="<?= $dateScheduleTo; ?>" autocomplete="off" />
                    </div>
                </div>

                <!-- Assentamento -->
                <div class="row mx-2">
                    <div class="form-group col-md-12">
                        <textarea class="form-control " name="entry_schedule" id="entry_schedule" placeholder="<?= trans('PLACEHOLDER_ASSENT'); ?>"></textarea>
                    </div>
                </div>

                
                <?php
                    /* Checar se o chamado já teve primeira resposta */
                    if (!$row['data_atendimento']) {
                        if ($config['set_response_at_routing'] == 'never' || $config['set_response_at_routing'] == 'always') {
                            $disabled = "disabled";
                        } else {
                            $disabled = "";
                        }

                        $yesChecked = ($config['set_response_at_routing'] == 'always' ? ' checked ' : '');
                        $noChecked = ($config['set_response_at_routing'] == 'always' ? '' : ' checked ');
                        ?>
                        <!-- Marcação de primeira resposta -->
                        <div class="row mx-2">
                            <div class="form-group col-md-12 switch-field container-switch">
                                <input type="radio" id="first_response" name="first_response" value="yes" <?= $yesChecked; ?> <?= $disabled; ?>/>
                                <label for="first_response"><?= trans('YES'); ?></label>
                                <input type="radio" id="first_response_no" name="first_response" value="no" <?= $noChecked; ?> <?= $disabled; ?>/>
                                <label for="first_response_no"><?= trans('NOT'); ?></label>
                                <div class="switch-next-checkbox">
                                    <?= trans('SET_FIRST_RESPONSE'); ?>
                                </div>
                            </div>
                            
                        </div>
                        <?php
                    } else {
                        ?>
                            <input type="hidden" name="first_response" id="first_response" value="no">
                        <?php
                    }

                    
                /* Só exibe as opções de envio de e-mail se o envio estiver habilitado nas configurações do sistema */
                if ($mailConfig['mail_send']) {
                ?>
                    <div class="row mx-2">
                        <div class="col"><i class="fas fa-envelope text-secondary"></i>&nbsp;<?= trans('OCO_FIELD_SEND_MAIL_TO'); ?>:</div>
                    </div>
                    <div class="row mx-2">
                        <div class="form-group col-md-12">
                            <div class="form-check form-check-inline">
                                <input class="form-check-input " type="checkbox" name="mailAR" value="ok" id="idMailToArea" checked>
                                <legend class="col-form-label col-form-label-sm"><?= trans('RESPONSIBLE_AREA'); ?></legend>
                            </div>

                            <?php
                            if (getOpenerLevel($conn, $row['numero']) == 3 || !empty($row['contato_email'])) { /* Se foi aberto pelo usuário final ou se tem e-mail de contato */
                            ?>
                                <div class="form-check form-check-inline">
                                    <input class="form-check-input " type="checkbox" name="mailUS" value="ok" id="idMailToUser">
                                    <legend class="col-form-label col-form-label-sm"><?= trans('CONTACT'); ?></legend>
                                </div>
                            <?php
                            }
                            ?>
                            <div class="form-check form-check-inline">
                                <input class="form-check-input " type="checkbox" name="mailWorkers" value="ok" id="mailWorkers" disabled>
                                <legend class="col-form-label col-form-label-sm"><?= trans('WORKERS'); ?></legend>
                            </div>
                        </div>
                    </div>
                <?php
                }
                ?>

                <div class="modal-footer d-flex justify-content-end bg-light">
                    <button id="confirmSchedule" class="btn "><?= $btSchedule; ?></button>
                    <button id="cancelSchedule" class="btn btn-secondary" data-dismiss="modal" aria-label="Close"><?= trans('BT_CANCEL'); ?></button>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal para exibição do calendário -->
    <div class="modal fade child-modal" id="modalCalendar" tabindex="-1" style="z-index:2001!important" role="dialog" aria-labelledby="mymodalCalendar" aria-hidden="true">
        <!-- <div class="modal-dialog modal-xl" role="document"> -->
        <div class="modal-dialog modal-1000" role="document">
            <div class="modal-content">
                <div class="modal-header text-center bg-light">
                    <h4 class="modal-title w-100 font-weight-bold text-secondary"><i class="fas fa-calendar-alt"></i>&nbsp;<?= trans('WORKER_CALENDAR_TITLE'); ?></h4>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <div class="form-group col-md-4 mt-4 mb-0">
                    <select class="form-control " id="worker-calendar" name="worker-calendar">
                    </select>
                    <small class="form-text text-muted"><?= trans('HELPER_WORKER_FILTER'); ?></small>
                </div>

                <div class="row mt-4 canvas-calendar" id="idLoadCalendar">
                    <!-- Conteúdo carregado via ajax -->
                </div>


                <div class="modal-footer d-flex justify-content-end bg-light">
                    <button id="cancelCalendar" class="btn btn-secondary" data-dismiss="modal" aria-label="Close"><?= trans('BT_CLOSE'); ?></button>
                </div>
            </div>
        </div>
    </div>
    <!-- FINAL DA MODAL DE CALENDÁRIO -->


    <!-- Modal de detalhes do evento clicado no calendário -->
    <div class="modal fade child-modal" id="modalEvent" tabindex="-1" style="z-index:9002!important" role="dialog" aria-labelledby="mymodalEvent" aria-hidden="true">
        <div class="modal-dialog modal-lg" role="document">
            <div class="modal-content">
                <div class="modal-header text-center bg-light">

                    <h4 class="modal-title w-100 font-weight-bold text-secondary"><i class="fas fa-calendar-check"></i>&nbsp;<?= trans('SCHEDULING_DETAILS'); ?></h4>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>

                <input type="hidden" name="eventTicketId" id="eventTicketId">
                <input type="hidden" name="eventTicketUrl" id="eventTicketUrl">
                
                <div class="row mx-2 mt-4">
                    <div class="form-group col-md-3 font-weight-bold text-right">
                        <?= trans('TICKET_NUMBER'); ?>:
                    </div>
                    <div class="form-group col-md-3 pointer'"><span class="badge badge-secondary p-2 pointer" id="calTicketNum" onclick="goToTicketDetails()"></span></div>

                    <div class="form-group col-md-3 font-weight-bold text-right">
                        <?= trans('COL_STATUS'); ?>:
                    </div>
                    <div class="form-group col-md-3 small" id="status"></div>
                </div>

                <div class="row mx-2">
                    <div class="form-group col-md-3 font-weight-bold text-right">
                        <?= trans('OPENING_DATE'); ?>:
                    </div>
                    <div class="form-group col-md-3 small" id="openingDate"></div>
                    
                    <div class="form-group col-md-3 font-weight-bold text-right">
                        <?= trans('FIELD_SCHEDULE_TO'); ?>:
                    </div>
                    <div class="form-group col-md-3 small" id="scheduledTo"></div>
                </div>

                <div class="row mx-2">
                    <div class="form-group col-md-3 font-weight-bold text-right">
                        <?= trans('CLIENT'); ?>:
                    </div>
                    <div class="form-group col-md-3 small" id="client"></div>
                    
                    <div class="form-group col-md-3 font-weight-bold text-right">
                        <?= trans('DONE_DATE'); ?>:
                    </div>
                    <div class="form-group col-md-3 small" id="doneDate"></div>
                </div>

                <div class="row mx-2">
                    <div class="form-group col-md-3 font-weight-bold text-right">
                        <?= trans('REQUESTER'); ?>:
                    </div>
                    <div class="form-group col-md-3 small" id="openedBy"></div>
                    
                    <div class="form-group col-md-3 font-weight-bold text-right">
                        <?= trans('DEPARTMENT'); ?>:
                    </div>
                    <div class="form-group col-md-3 small" id="department"></div>
                </div>

                <div class="row mx-2">
                    <div class="form-group col-md-3 font-weight-bold text-right">
                        <?= trans('REQUESTER_AREA'); ?>:
                    </div>
                    <div class="form-group col-md-3 small" id="requesterArea"></div>
                    
                    <div class="form-group col-md-3 font-weight-bold text-right">
                        <?= trans('RESPONSIBLE_AREA'); ?>:
                    </div>
                    <div class="form-group col-md-3 small" id="responsibleArea"></div>
                </div>

                <div class="row mx-2">
                    <div class="form-group col-md-3 font-weight-bold text-right">
                        <?= trans('ISSUE_TYPE'); ?>:
                    </div>
                    <div class="form-group col-md-3 small" id="issueType"></div>
                    
                    <div class="form-group col-md-3 font-weight-bold text-right">
                        <?= trans('OCO_RESP'); ?>:
                    </div>
                    <div class="form-group col-md-3 small" id="operator"></div>
                </div>

                <div class="row mx-2">
                    <div class="form-group col-md-3 font-weight-bold text-right">
                        <?= trans('WORKERS'); ?>:
                    </div>
                    <div class="form-group col-md-9 small" id="workers"></div>
                </div>

                <div class="row mx-2">
                    <div class="form-group col-md-3 font-weight-bold text-right">
                        <?= trans('DESCRIPTION'); ?>:
                    </div>
                    <div class="form-group col-md-9 small" id="description"></div>
                </div>

                <div class="modal-footer d-flex justify-content-end bg-light">
                    <button id="cancelEventDetails" class="btn btn-secondary" data-dismiss="modal" aria-label="Close"><?= trans('BT_CLOSE'); ?></button>
                </div>
            </div>
        </div>
    </div>
    <!-- FINAL DA MODAL DE EVENTOS DO CALENDÁRIO -->



    <!-- Modal de SLAs -->
    <div class="modal fade" id="modalSla" tabindex="-1" style="z-index:2001!important" role="dialog" aria-labelledby="mymodalSla" aria-hidden="true">
        <div class="modal-dialog modal-xl" role="document">
            <div class="modal-content">
                <div class="modal-header text-center bg-light">

                    <h4 class="modal-title w-100 font-weight-bold text-secondary"><i class="fas fa-handshake"></i>&nbsp;<?= trans('MENU_SLAS'); ?></h4>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>

                <div class="row p-3">
                    <div class="col">
                        <p class="font-weight-bold"><?= trans('SLAS_HELPER'); ?>: <span class="badge badge-secondary p-2"><?= $row['numero']; ?></span></p>
                    </div>
                </div>

                <div class="row mx-2">
                    <div class="col-7"><?= trans('RESPONSE_SLA'); ?> <span class="badge badge-secondary p-2 mb-2" id="idRespostaLocal"></span></div>
                    <div id="idResposta" class="col-5"></div>
                </div>
                <div class="row mx-2 mb-4">
                    <div class="col-7"><?= trans('SOLUTION_SLA'); ?> <span class="badge badge-secondary p-2 mb-2" id="idSolucaoProblema"></span></div>
                    <div id="idSolucao" class="col-5"></div>
                </div>

                <div class="row mx-2 mb-2">
                    <div class="col-7"><?= trans('HNT_RESPONSE_TIME'); ?> (<?= trans('FILTERED'); ?>)</div>
                    <div id="idResponseTime" class="col"></div>
                </div>
                <div class="row mx-2 mb-4">
                    <div class="col-7"><?= trans('SERVICE_TIME'); ?></div>
                    <div id="idServiceTime" class="col"></div>
                    <div class="col-7"><?= trans('TICKET_LIFESPAN'); ?> (<?= trans('FILTERED'); ?>)</div>
                    <div id="idFilterTime" class="col"></div>
                </div>

                <div class="row mx-2">
                    <div class="col-7"><?= trans('HNT_RESPONSE_TIME'); ?> <?= trans('ABSOLUTE'); ?></div>
                    <div id="idAbsResponseTime" class="col"></div>
                </div>
                <div class="row mx-2 mb-4">
                    <div class="col-7"><?= trans('ABS_SERVICE_TIME'); ?></div>
                    <div id="idAbsServiceTime" class="col"></div>
                    <div class="col-7"><?= trans('TICKET_ABSOLUTE_LIFESPAN'); ?></div>
                    <div id="idAbsSolutionTime" class="col"></div>
                </div>


                <!-- Testar se possui registro de operadores e períodos de atendimento - pode ter sido concluído e reaberto -->
                <?php
                    $treaters = [];
                    $treaters = getTreatersManualStagesByTicket($conn, $row['numero']);

                    if (count($treaters)) {
                        ?>
                        <div class="row mx-2">
                            <div class="col-8"><p class="font-weight-bold"><?= trans('PROVIDED_TIMES'); ?>:</p></div>
                        </div>
                        <div class="row border-bottom mx-2 mb-4 font-weight-bold">
                            <div class="col-3"><?= trans('WORKER'); ?></div>
                            <div class="col-2"><?= trans('TREATING_START_DATE'); ?></div>
                            <div class="col-2"><?= trans('TREATING_STOP_DATE'); ?></div>
                            <div class="col-2"><?= trans('DURATION'); ?></div>
                        </div>
                        <?php

                        foreach ($treaters as $treat) {
                            ?>
                            <div class="row border-bottom mx-2 mb-2">
                                <div class="col-3"><?= $treat['nome']; ?></div>
                                <div class="col-2"><?= dateScreen($treat['date_start']); ?></div>
                                <div class="col-2"><?= dateScreen($treat['date_stop']); ?></div>
                                <?php
                                    $period = [];
                                    $period[] = [$treat['date_start'], $treat['date_stop']];
                                ?>
                                <div class="col-2"><?= sumTimePeriods($period)[0]; ?></div>
                            </div>
                            <?php
                        }
                    }
                ?>
                <div class="row mx-2 mb-4">
                    <div class="col-7"></div>
                    <div class="col"><a href="#" onclick="showStages('<?= $row['numero']; ?>')"><i class="fab fa-stack-exchange"></i>&nbsp;<?= trans('STATUS_STACK'); ?></a></div>
                </div>


                <div class="modal-footer d-flex justify-content-end bg-light">
                    <button id="cancelSchedule" class="btn btn-secondary" data-dismiss="modal" aria-label="Close"><?= trans('BT_CLOSE'); ?></button>
                </div>
            </div>
        </div>
    </div>
    <!-- FINAL DA MODAL DE SLAS -->


    <!-- Modal de PILHA de status -->
    <div class="modal fade" id="modalStages" tabindex="-1" style="z-index:2001!important" role="dialog" aria-labelledby="mymodalStages" aria-hidden="true">
        <div class="modal-dialog modal-xl" role="document">
            <div class="modal-content">
                <div class="modal-header text-center bg-light">

                    <h4 class="modal-title w-100 font-weight-bold text-secondary"><i class="fab fa-stack-exchange"></i>&nbsp;<?= trans('STATUS_STACK'); ?></h4>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>

                <div class="row p-3">
                    <div class="col">
                        <p><?= trans('STATUS_STACK_HELPER'); ?>: <span class="badge badge-secondary p-2"><?= $row['numero']; ?></span></p>
                    </div>
                </div>
                <div class="row header px-3 bold">
                    <div class="col-3"><?= trans('COL_STATUS'); ?></div>
                    <div class="col-3"><?= trans('DATE'); ?></div>
                    <div class="col-3"><?= trans('CARDS_ABSOLUTE_TIME'); ?></div>
                    <div class="col-3"><?= trans('CARDS_FILTERED_TIME'); ?></div>
                </div>
                <div class="row p-3" id="idStages">
                    <!-- Conteúdo carregado via ajax -->
                </div>
                <div id="idTreaters"> <!-- class="row p-3"  -->
                    <!-- Conteúdo carregado via ajax -->
                </div>

                <div class="modal-footer d-flex justify-content-end bg-light">
                    <button id="cancelSchedule" class="btn btn-secondary" data-dismiss="modal" aria-label="Close"><?= trans('BT_CLOSE'); ?></button>
                </div>
            </div>
        </div>
    </div>
    <!-- FINAL DA MODAL DE PILHA DE STATUS -->



    <div class="container bg-light">

        <div id="divResult"></div>
        <?php
        /* MENSAGEM SE FOR SUBCHAMADO */
        if (!empty($msgPai)) {
            ?>
            <div class="w-100 mb-4"></div>
            <?php
            echo message('info', '', $msgPai, 'idSubTicket', '', true, '', 'parentTicketLink', $parentTicket);
        }

        /* MENSAGEM DE RETORNO PARA ABERTURA, EDIÇÃO E ENCERRAMENTO DO CHAMADO */
        if (isset($_SESSION['flash']) && !empty($_SESSION['flash'])) {
            echo $_SESSION['flash'];
            $_SESSION['flash'] = '';
        }


        /* Mensagem no topo da tela de detalhes */

        // var_dump([
        //     'isDone' => $isDone,
        //     'isRequester' => $isRequester,
        //     'isClosed' => $isClosed,
        //     'canBeRated' => $canBeRated,
        //     'isRegistrationUser' => $isRegistrationUser,
        // ]);

        if ($isRegistrationUser && !$isRequester && !$isAdmin && !$isAreaAdmin && !$isResponsible && (!in_array($row['area_cod'], $uareas))) {
            $msg_registration_user = trans('MSG_JUST_REGISTRATION_OPERATOR');
            ?>
                <div class="mt-2 mb-0">
                    <?= message('danger', '', $msg_registration_user, '', '', true); ?>
                </div>
            <?php
        }

        if ($isDone && !$isRequester && !$isClosed && $canBeRated && !$isRegistrationUser) {
            $msg_deadline_to_approve = trans('MSG_TICKET_DONE_AND_WAITING_APPROVAL'). '.<hr>' .trans('DEADLINE_TO_APPROVE'). ':&nbsp;<b>' . $deadlineToApprove .'</b>';
            ?>
                <div class="mt-2 mb-0">
                    <?= message('danger', '', $msg_deadline_to_approve, '', '', true); ?>
                </div>
            <?php
        } elseif ($isDone && $isRequester && !$isClosed && $canBeRated) {
            
            $msg_deadline_to_approve = trans('MSG_TICKET_DONE_AND_WAITING_YOUR_APPROVAL'). '.<hr>' .trans('DEADLINE_TO_APPROVE'). ':&nbsp;<b>' . $deadlineToApprove .'</b>';
            ?>
                <div class="mt-2 mb-0">
                    <?= message('danger', '', $msg_deadline_to_approve, '', '', true); ?>
                </div>
            <?php
        } elseif ($isClosed) {
            ?>
                <div class="mt-2 mb-0">
                    <?= message('info', '', trans('MSG_TICKET_CLOSED'), '', '', true); ?>
                </div>
            <?php
        } elseif (($hasWorker || $row['stat_painel_cod'] == 1) && !$isRejected ) {
            $msg_info = ($row['stat_painel_cod'] == 1 ? trans('TICKET_HAS_ROUTED') : "") ;
            
            if (in_array($_SESSION['s_uid'], array_column(getTicketWorkers($conn, $cod), 'user_id')) && $row['stat_painel_cod'] == 1) {
                $msg_info = trans('MSG_TICKET_IS_IN_YOUR_QUEUE');
            } elseif ($isScheduled && !$hasWorker) {
                $msg_info = trans('MSG_TICKET_IS_SCHEDULED');
            } elseif ($isScheduled) {
                $msg_info = trans('MSG_TICKET_IS_SCHEDULED_TO_WORKER');
            } elseif ($_SESSION['s_uid'] == $row['operador_cod'] && $row['stat_painel_cod'] == 1) {
                $msg_info = trans('MSG_TICKET_IS_IN_YOUR_QUEUE');
            }

            if (!empty($msg_info)) {
            ?>
                <div class="mt-2 mb-0">
                    <?= message('info', '', $msg_info, '', '', true); ?>
                </div>
            <?php
            }
        } elseif ($isRejected) {
            $msg_info = trans('MSG_TICKET_HAS_BEEN_REJECTED_BY_REQUESTER');
            ?>
                <div class="mt-2 mb-0">
                    <?= message('danger', '', $msg_info, '', '', true); ?>
                </div>
            <?php
        }


        if ($fieldDescriptionPosition == "top") {
            ?>
            <!-- Descrição posição top -->
            <div class="row my-2">
                <div class="<?= $colLabel; ?>"><?= trans('DESCRIPTION'); ?></div>
                <div class="<?= $descriptionContentClass; ?>"><?= $descricao; ?></div>
            </div>
            <?php
        }


        /* Checa se possui chamados relacionados */
        if ($firstOfAll && $_SESSION['s_nivel'] < 3) {
            $projectInfo = [];
            ?>
            <div class="row my-2">
            <?php
            $hasProject = getTicketProjectId($conn, $cod);
            if (!$hasProject) {
                $buttonIcon = '<i class="fas fa-project-diagram"></i>';
                ?>
                    <div class="<?= $colLabel; ?>"><?= trans('PROJECT'); ?></div>
                    <div class="<?= $colContent; ?>"><div class="btn-project btn " id="defineProjectBtn">&nbsp;<?= trans('DEFINE_PROJECT'); ?></div></div>
                <?php
            } else {
                $projectInfo = getProjectDefinition($conn, $hasProject);
                ?>
                    <div class="<?= $colLabel; ?>"><?= trans('PROJECT'); ?></div>
                    <div class="<?= $colContent; ?>"><div class="btn-project btn " id="projectFullDetails" data-project_id="<?= $hasProject; ?>">&nbsp;<?= $projectInfo['name']; ?></div></div>
                <?php
            }
            ?>
            </div>
            <?php
        }

        ?>

        <!-- Status de autorização do custo do chamado -->
        <div class="row my-2">
            <div class="<?= $colLabel; ?>"><?= trans('AUTHORIZATION_STATUS'); ?></div>
            <div class="<?= $colContent; ?>"><?= $badgeNotification . "&nbsp" . $authorizationStatus; ?></div>
            
            <?php
                if ($renderRequestAuthorizationBT) {
                    ?>
                        <div class="<?= $colLabel; ?>"><?= trans('AUTHORIZATION'); ?></div>
                        <div class="<?= $colContent; ?>"><?= $btRequestAuthorization; ?></div>
                    <?php
                } elseif ($isAuthorizer && $row['authorization_status'] == 1) {
                    ?>
                        <div class="<?= $colLabel; ?>"><?= trans('AUTHORIZATION'); ?></div>
                        <div class="<?= $colContent; ?>"><button class="btn btn-oc-orange text-white" id="doAuthorization"><i class="fas fa-user-check">&nbsp;</i><?= trans('BT_DO_AUTHORIZATION'); ?></button></div>
                    <?php
                } elseif (!empty($row['authorization_author'])) {
                    $author = getUserInfo($conn, $row['authorization_author'])['nome'];
                    ?>
                        <div class="<?= $colLabel; ?>"><?= trans('AUTHOR_FOR_AUTHORIZATION_OR_REFUSE'); ?></div>
                        <div class="<?= $colContent; ?>"><?= $author; ?></div>
                    <?php
                }
            ?>
            

        </div>
        <?php


        

        $client = getClientByTicket($conn, $row['numero']);
        $ticket_rate = getRatedInfo($conn, $row['numero']);

        $client_class = (count($ticket_rate) || $canBeRated ? $colContent : $colContentLine);
        ?>

        <div class="row my-2">
            <div class="<?= $colLabel; ?>"><?= trans('CLIENT'); ?></div>
            <div class="<?= $client_class; ?>"><?= $client['nickname'] ?></div>
            <?php
                if (count($ticket_rate) || $canBeRated) {
                    ?>
                        <div class="<?= $colLabel; ?>"><?= trans('SERVICE_RATE'); ?></div>
                        <div class="<?= $colContent; ?>"><?= renderRate($ticket_rate['rate'] ?? null, $isDone, ($isRequester || $isDelegatedUser), $isRejected, 'rate-your-ticket'); ?></div>
                    <?php
                }
            ?>
        </div>

        <div class="row my-2">
            <div class="<?= $colLabel; ?>"><?= trans('REQUESTER'); ?></div>
            <div class="<?= $colContent; ?>"><?= $row['aberto_por']; ?></div>
            <div class="<?= $colLabel; ?>"><?= trans('DEPARTMENT'); ?></div>
            <div class="<?= $colContent; ?>"><?= $row['setor']; ?></div>
        </div>


        <?php
        $renderWtSets = "";
        if (!empty($row['area_cod']) && $row['area_cod'] != '-1') {
            $areaInfo = getAreaInfo($conn, $row['area_cod']);
            $worktime = getWorktime($conn, $areaInfo['wt_profile']);
            $worktimeSets = getWorktimeSets($worktime);
    
            $renderWtSets = trans("FROM_MON_TO_FRI") . " " . $worktimeSets['week'];
            $renderWtSets .= "<br>" . trans("SATS") . " " . $worktimeSets['sat'];
            $renderWtSets .= "<br>" . trans("SUNS") . " " . $worktimeSets['sun'];
            $renderWtSets .= "<br>" . trans("MNL_FERIADOS") . " " . $worktimeSets['off'];
        }
        
        ?>
        <div class="row my-2">
            <div class="<?= $colLabel; ?>"><?= trans('REQUESTER_AREA'); ?></div>
            <div class="<?= $colContent; ?>"><?= $row['area_solicitante']; ?></div>
            <div class="<?= $colLabel; ?>"><?= trans('RESPONSIBLE_AREA'); ?></div>
            <div class="<?= $colContent; ?>" id="divArea" data-toggle="popover" data-content="" title="<?= $row['area']; ?>"><?= $row['area']; ?></div>
        </div>

        <div class="row my-2">
            <div class="<?= $colLabel; ?>"><?= trans('ISSUE_TYPE'); ?></div>
            <div class="<?= $colContent; ?>"><?= $row['problema'] . "&nbsp;" . $ShowlinkScript; ?></div>
            <div class="<?= $colLabel; ?>"><?= trans('COL_CAT_PROB'); ?></div>
            <?php
            if ($issueDetails) {
                $categories = "";
                $catKeys = ["probt1_desc", "probt2_desc", "probt3_desc", "probt4_desc", "probt5_desc", "probt6_desc"];
                $groupNames = [
                    $config['conf_prob_tipo_1'],
                    $config['conf_prob_tipo_2'],
                    $config['conf_prob_tipo_3'],
                    $config['conf_prob_tipo_4'],
                    $config['conf_prob_tipo_5'],
                    $config['conf_prob_tipo_6']
                ];

                $arrayCategories = [];
                foreach ($catKeys as $key => $catKey) {
                    if (!empty($issueDetails[$catKey]) && strlen($issueDetails[$catKey]) > 1) {
                        $arrayCategories[] = $groupNames[$key] . ": " . $issueDetails[$catKey];
                    }
                }
                $categories = implode(",", $arrayCategories);
            ?>
                <div class="<?= $colContent; ?>"><?= strToTags($categories, 0, "secondary", "issue-category"); ?></div>
            <?php
            } else {
            ?>
                <div class="<?= $colContent; ?>"></div>
            <?php
            }
            ?>

        </div>


        <?php
            /* Tempos de SLAs */
            $formattedResponseTime = (!empty($row['sla_resposta_tempo']) ? slaTimeFormatter($row['sla_resposta_tempo']) . " (" . trans('FILTERED_TIME') . ")" : trans('NOT_DEFINED'));
            $formattedSolutionTime = (!empty($row['sla_solucao_tempo']) ? slaTimeFormatter($row['sla_solucao_tempo']) . " (" . trans('FILTERED_TIME') . ")" : trans('NOT_DEFINED'));
            ?>
            <div class="row my-2">
                <div class="<?= $colLabel; ?>"><?= trans('EXPECTED_RESPONSE_TIME'); ?></div>
                <div class="<?= $colContent; ?>"><?= $formattedResponseTime; ?></div>
                <div class="<?= $colLabel; ?>"><?= trans('EXPECTED_SOLUTION_TIME'); ?></div>
                <div class="<?= $colContent; ?>"><?= $formattedSolutionTime; ?></div>
            </div>
            <?php
        
            if ($fieldDescriptionPosition == "default") {
                ?>
                <!-- Descrição posição default -->
                <div class="row my-2">
                    <div class="<?= $colLabel; ?>"><?= trans('DESCRIPTION'); ?></div>
                    <div class="<?= $descriptionContentClass; ?>"><?= $descricao; ?></div>
                </div>
                <?php
            }
        

        if (!empty($resources_info)) {
            ?>
            <div class="row my-2">
                <div class="<?= $colLabel; ?>"><?= trans('RESOURCES'); ?></div>
                <div class="<?= $colContentLine; ?>">
                    <table id="table_materials" class="table stripe hover order-column row-border" border="0" cellspacing="0" width="100%" >
                        <thead>
                            <tr>
                                <th><?= trans('COL_TYPE'); ?></th>
                                <th><?= trans('COL_AMOUNT'); ?></th>
                                <th><?= trans('UNITARY_PRICE'); ?></th>
                                <th><?= trans('TOTAL_CURRENCY'); ?></th>
                            </tr>
                        </thead>
                        <tbody>
        <?php
                    $summary = 0;
                    foreach ($resources_info as $resource) {
                        $row_price = (float)$resource['unitary_price'] * (int)$resource['amount'];
                        $summary += (float)$row_price;
                        ?>
                            <tr>
                                <td><?= $resource['modelo_full']; ?></td>
                                <td><?= $resource['amount']; ?></td>
                                <td><?= priceScreen($resource['unitary_price']); ?></td>
                                <td><?= priceScreen($row_price); ?></td>
                            </tr>
                        <?php
                    }
                ?>
                        <tfoot>
                            <tr><td colspan="3"></td><td class="font-weight-bold"><?= priceScreen($summary); ?></td></tr>
                        </tfoot>
                    </tbody>
                </table>
                </div>
            </div>
            <?php
        }

        if (!empty($ticketWorkers)) {
            /* Informações a respeito de operadores alocados para o chamado */
            ?>
            <div class="row my-2">
                <div class="<?= $colLabel; ?>"><?= trans('MAIN_WORKER'); ?></div>
                <div class="<?= $colContent; ?> font-weight-bold"><?= getTicketWorkers($conn, $cod, 1)['nome']; ?></div>
                <div class="<?= $colLabel; ?>"><?= trans('AUX_WORKERS'); ?></div>
                <?php
                    $aux_workers = "";
                    
                    if (!empty($aux_workers_array = getTicketWorkers($conn, $cod, 2))) {
                        foreach ($aux_workers_array as $aux) {
                            $aux_workers .= "<li class='aux-workers font-weight-bold'>" . $aux['nome']. "</li>";
                        }
                    }
                ?>
                <div class="<?= $colContent; ?>"><?= $aux_workers; ?></div>
            </div>

            <?php
        }
        ?>




        <!-- Tags -->
        <input type="hidden" name="userLevel" id="userLevel" value="<?= $_SESSION['s_nivel']; ?>">
        <div class="row my-2">
            <div class="<?= $colLabel; ?>"><?= trans('INPUT_TAGS'); ?></div>
            <div class="<?= $colContentLine; ?>"><?= strToTags($row['oco_tag']); ?></div>
        </div>


        <?php
            $fontColor = (!empty($row['cor_fonte']) ? $row['cor_fonte']: "#FFFFFF");
            $bgColor = (!empty($row['cor']) ? $row['cor']: "#CCCCCC");
            $priorityBadge = "<span class='btn btn-sm cursor-no-event text-wrap p-2' style='color: " . $fontColor . "; background-color: " . $bgColor . "'>" . $row['pr_descricao'] . "</span>";
        ?>
        <div class="row my-2">
            <div class="<?= $colLabel; ?>"><?= trans('OCO_PRIORITY'); ?></div>
            <div class="<?= $colContent; ?>"><?= $priorityBadge; ?></div>
            <?php
                $channel = getChannels($conn, $row['oco_channel']);
            ?>
            <div class="<?= $colLabel; ?>"><?= trans('OPENING_CHANNEL'); ?></div>
            <div class="<?= $colContent; ?>"><?= $channel['name'] ?? ''; ?></div>
        </div>
        <div class="w-100"></div>
        <div class="row my-2">

            <div class="<?= $colLabel; ?>"><?= trans('COL_UNIT'); ?></div>
            <div class="<?= $colContent; ?>"><?= $row['unidade']; ?></div>
            <div class="<?= $colLabel; ?>"><?= trans('FIELD_TAG_EQUIP'); ?></div>
            <div class="<?= $colContent; ?>"><?= $row['etiqueta']; ?></div>
        </div>
        <div class="row my-2">
            <div class="<?= $colLabel; ?>"><?= trans('CONTACT'); ?></div>
            <div class="<?= $colContent; ?>"><?= $row['contato']; ?></div>
            <div class="<?= $colLabel; ?>"><?= trans('COL_PHONE'); ?></div>
            <div class="<?= $colContent; ?>"><?= $row['telefone']; ?></div>
        </div>
        <div class="row my-2">
            <div class="<?= $colLabel; ?>"><?= trans('CONTACT_EMAIL'); ?></div>
            <div class="<?= $colContent; ?>"><?= $row['contato_email']; ?></div>
            <div class="<?= $colLabel; ?>"><?= trans('OPENING_DATE'); ?></div>
            <div class="<?= $colContent; ?>"><?= $dateOpen; ?></div>

            <?php
            if ($isScheduled) {
            ?>
                <div class="<?= $colLabel; ?>"><?= trans('FIELD_SCHEDULE_TO'); ?></div>
                <div class="<?= $colContent; ?>"><?= $dateScheduleTo; ?></div>
            <?php
            }
            ?>

        </div>
        <?php
        if ($isClosed || $isDone) {
        ?>
            <div class="row my-2">
                <div class="<?= $colLabel; ?>"><?= ($isClosed ? trans('FIELD_DATE_CLOSING') : trans('DONE_DATE')); ?></div>
                <div class="<?= $colContent; ?>"><?= $dateClose; ?></div>
                <div class="<?= $colLabel; ?>"><?= trans('COL_SCRIPT_SOLUTION'); ?></div>
                <div class="<?= $colContent; ?>"><?= $scriptSolution; ?></div>
            </div>
            <div class="row my-2">
                <div class="<?= $colLabel; ?>" data-toggle="popover" data-content="" data-placement="top" title="<?= trans('HELPER_SERVICE_TIME'); ?>" ><?= trans('SERVICE_TIME_SHORT_DESCRIPTION'); ?></div>
                <!-- <div class="<?= $colContent; ?>" id="totalFilteredTime"></div> -->
                <div class="<?= $colContent; ?>" id="totalAbsServiceTime"></div>
            </div>
            <div class="w-100"></div>
        <?php
        }


        ?>

        <div class="row my-2">
            <?php
            $statusBadge = "<span class='btn btn-sm cursor-no-event text-wrap p-2' style='color: " . $row['textcolor'] . "; background-color: " . ($row['bgcolor'] ?? '#FFFFFF') . "'>" . $row['chamado_status'] . "</span>"; /* font-size: 16px; */
            ?>
            <div class="<?= $colLabel; ?>"><?= trans('COL_STATUS'); ?></div>
            <div class="<?= $colContent; ?>"><?= $statusBadge; ?></div>
            
            <?php
                if (!empty($row['registration_operator_cod'])) {
                    $registratorInfo = getUserInfo($conn, $row['registration_operator_cod']);
                    ?>
                        <div class="<?= $colLabel; ?>"><?= trans('REGISTRATION_AUTHOR'); ?></div>
                        <div class="<?= $colContent; ?>"><?= $registratorInfo['nome']; ?></div>
                    <?php
                }
            ?>
        </div>
        <?php
            $ticketTreaterInfo = getTicketTreater($conn, $row['numero']);
            if (!empty($ticketTreaterInfo)) {
                ?>
                <div class="row my-2">
                    <div class="<?= $colLabel; ?>"><?= trans('OCO_RESP'); ?></div>
                    <div class="<?= $colContent; ?>"><?= $ticketTreaterInfo['nome']; ?></div>
                </div>
                <?php
            }
        ?>

        <div class="row my-2">
            <div class="<?= $colLabel; ?>"><?= trans('GLOBAL_LINK'); ?></div>
            <div class="<?= $colContentLine; ?>"><?= $global_link; ?></div>
        </div>

        <?php

        if ($fieldDescriptionPosition == "bottom") {
            ?>
            <!-- Descrição posição bottom -->
            <div class="row my-2">
                <div class="<?= $colLabel; ?>"><?= trans('DESCRIPTION'); ?></div>
                <div class="<?= $descriptionContentClass; ?>"><?= $descricao; ?></div>
            </div>
            <?php
        }





            /* Exibição dos Campos personalizados | customizados */
            $hiddenCustomFields = [];
            $profile_id = $row['profile_id'];
            if ($_SESSION['s_nivel'] == 3) {
                /* Checagem se há campos que devem ser ocultos para usuários nível somente abertura */
                $hiddenCustomFields = ($profile_id ? explode(',', (string)getScreenInfo($conn, $profile_id)['cfields_user_hidden']) : []);
            }
            
            // insertCfieldCaseNotExists($conn, $row['numero'], );
            $custom_fields = getTicketCustomFields($conn, $row['numero']);

            /* Removendo campos marcados como invisíveis para o usuário final */
            foreach ($custom_fields as $key => $field) {
                if (!empty($field)) {
                    if (!empty($hiddenCustomFields) && in_array($field['field_id'], $hiddenCustomFields)) {
                        unset($custom_fields[$key]);
                    }
                }
            }

            $number_of_collumns = 2;
            
            if (count($custom_fields) && !empty($custom_fields[0]['field_id'])) {
                ?>
                <div class="w-100"></div>
                <p class="h6 text-center font-weight-bold mt-4"><?= trans('EXTRA_FIELDS'); ?></p>
                <?php
                $col = 1;
                $highlightCost = false;
                foreach ($custom_fields as $field) {

                    $highlightCost = ($field['field_id'] == $tickets_cost_field);
                    
                    $isTextArea = false;
                    $value = "";
                    $field_value = $field['field_value'] ?? '';
                    
                    if ($field['field_type'] == 'date' && !empty($field['field_value'])) {
                        $field_value = dateScreen($field['field_value'],1);
                    } elseif ($field['field_type'] == 'datetime' && !empty($field['field_value'])) {
                        $field_value = dateScreen($field['field_value'], 0, 'd/m/Y H:i');
                    } elseif ($field['field_type'] == 'checkbox' && !empty($field['field_value'])) {
                        $field_value = '<span class="text-success"><i class="fas fa-check"></i></span>';
                    } elseif ($field['field_type'] == 'textarea') {
                        $isTextArea = true;
                    }


                    $field_value = (!empty($field_value) && $highlightCost ? '<span class="text-success font-weight-bold">'.trans("CURRENCY").'&nbsp;' . $field_value . '</span>' : $field_value);
                    
                    $col = ($col > $number_of_collumns ? 1 : $col);

                    if ($col == 1) {
                    ?>
                        <div class="row my-2">
                    <?php
                    } elseif ($isTextArea) {
                        ?>
                            </div>
                            <div class="w-100"></div>
                            <div class="row my-2">
                        <?php
                    }
                    ?>
                        <div class="<?= $colLabel; ?>"><?= noHtml($field['field_label']); ?></div>
                        <div class="<?= ($field['field_type'] == 'textarea' ? $colContentLine : $colContent); ?>"><?= $field_value; ?><?= ($highlightCost && $btSetCost ? '&nbsp;' . $renderCostBT : ''); ?></div>
                    <?php
                    if ($col == $number_of_collumns || $isTextArea) {
                        $col = ($isTextArea ? 2 : $col);
                    ?>
                        </div>
                        <div class="w-100"></div>
                    <?php
                    }
                    $col ++;
                }

                if ($col == $number_of_collumns) {
                ?>
                    </div>
                    <div class="w-100"></div>
                <?php
                }
                
            }
        ?>


        <?php
        /* Usuário final, usuário delegado, gerente da área origem ou Operador (Se for o responsável pela solicitação)- 
        podem inserir comentários e arquivos ao chamado (Se o chamado não estiver encerrado ou concluído)*/
        if (($isRequester || $isResponsible || $isDelegatedUser || $isAreaAdmin) && !$isClosed && !$isDone) {
        ?>
            <form name="form_comment" id="form_comment" method="post" enctype="multipart/form-data" action="./insert_comment.php">

                <input type="hidden" name="onlyOpen" id="onlyOpen" value="1" />
                <input type="hidden" name="numero" id="idNumero" value="<?= $cod; ?>" />
                <?= csrf_input('insert_comment'); ?>

                <div class="row my-2">
                    <div class="col-sm-12 d-none" id="server-response"></div>
                </div>

                <div class="row my-2">
                    <div class="<?= $colLabel; ?>">
                        <?= trans('ATTACH_FILE'); ?>
                    </div>
                    <div class="<?= $colContentLineFile; ?>">
                        <div class="field_wrapper" id="field_wrapper">
                            <div class="input-group">
                                <div class="input-group-prepend">
                                    <div class="input-group-text">
                                        <a href="javascript:void(0);" class="add_button" title="<?= trans('TO_ATTACH_ANOTHER'); ?>"><i class="fa fa-plus"></i></a>
                                    </div>
                                </div>
                                <div class="custom-file">
                                    <input type="file" class="custom-file-input" name="anexo[]" id="idInputFile" aria-describedby="inputGroupFileAddon01" lang="br">
                                    <label class="custom-file-label text-truncate" for="inputGroupFile01"><?= trans('CHOOSE_FILE'); ?></label>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="row my-2">
                    <div class="<?= $colLabel; ?>">

                        <button id="bt_new_comment" class="btn btn-secondary" type="button" value="<?= trans('INSERT_COMMENT_FILE'); ?>"><?= trans('INSERT_COMMENT_FILE'); ?>
                        </button>

                    </div>
                    <div class="<?= $colContentLine; ?>">
                        <div class="form-group col-md-12 p-0">
                            <textarea class="form-control form-control-sm" id="add_comment" name="add_comment" rows="4" placeholder="<?= trans('AT_LEAST_5_CHARS'); ?>" required></textarea>
                            <small class="form-text text-muted">
                                <?= trans('COMMENT_DESC'); ?>
                            </small>
                        </div>
                    </div>
                </div>

                <input type="hidden" name="MAX_FILE_SIZE" value="<?= $config['conf_upld_size']; ?>" />

                
            </form>


            
        <?php
        }
        /* Final do trecho para inserção de arquivos e comentários */


        if ($allowRequestFeedback) {
            /* Botão para solicitar feedback do solicitante */
            ?>
            <div class="row my-2">
                <div class="<?= $colLabel; ?>"><button id="bt_request_feedback" class="btn btn-secondary bt-request-feedback" type="button" value="<?= trans('REQUEST_FEEDBACK_BT'); ?>">&nbsp;<?= trans('REQUEST_FEEDBACK_BT'); ?></button></div>
            </div>
            <?php

        }


        ?>
            <input type="hidden" name="numero" id="numero" value="<?= $cod; ?>">
            <input type="hidden" name="isDone" id="isDone" value="<?= $isDone; ?>">
            <input type="hidden" name="canBeRated" id="canBeRated" value="<?= $canBeRated; ?>">
            <input type="hidden" name="showApprovalOption" id="showApprovalOption" value="<?= $showApprovalOption; ?>">
            <input type="hidden" name="isRequester" id="isRequester" value="<?= $isRequester || $isDelegatedUser; ?>">
        <?php


        /* ABAS */

        $classDisabledAssent = ($assentamentos > 0 ? '' : ' disabled');
        $ariaDisabledAssent = ($assentamentos > 0 ? '' : ' true');
        $classDisabledEmails = ($emails > 0 ? '' : ' disabled');
        $ariaDisabledEmails = ($emails > 0 ? '' : ' true');
        $classDisabledFiles = ($hasFiles > 0 ? '' : ' disabled');
        $ariaDisabledFiles = ($hasFiles > 0 ? '' : ' true');
        $classDisabledSubs = ($firstOfAll ? '' : ' disabled');
        $ariaDisabledSubs = ($firstOfAll ? '' : ' true');

        ?>
        <div class="row my-2">
            <div class="<?= $colLabel; ?>"></div>
            <div class="<?= $colContentLine; ?>">
                <ul class="nav nav-pills " id="pills-tab" role="tablist">
                    <li class="nav-item" role="assentamentos">
                        <a class="nav-link active <?= $classDisabledAssent; ?>" id="divAssentamentos-tab" data-toggle="pill" href="#divAssentamentos" role="tab" aria-controls="divAssentamentos" aria-selected="true" aria-disabled="<?= $ariaDisabledAssent; ?>"><i class="fas fa-comment-alt"></i>&nbsp;<?= trans('TICKET_ENTRIES'); ?>&nbsp;<span class="badge badge-light p-1"><?= $assentamentos; ?></span></a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?= $classDisabledEmails; ?>" id="divEmails-tab" data-toggle="pill" href="#divEmails" role="tab" aria-controls="divEmails" aria-selected="true" aria-disabled="<?= $ariaDisabledEmails; ?>"><i class="fas fa-envelope"></i>&nbsp;<?= trans('EMAILS'); ?>&nbsp;<span class="badge badge-light pt-1"><?= $emails; ?></span></a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?= $classDisabledFiles; ?>" id="divFiles-tab" data-toggle="pill" href="#divFiles" role="tab" aria-controls="divFiles" aria-selected="true" aria-disabled="<?= $ariaDisabledFiles; ?>"><i class="fas fa-paperclip"></i>&nbsp;<?= trans('FILES'); ?>&nbsp;<span class="badge badge-light pt-1"><?= $hasFiles; ?></span></a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?= $classDisabledSubs; ?>" id="divSubs-tab" data-toggle="pill" href="#divSubs" role="tab" aria-controls="divSubs" aria-selected="true" aria-disabled="<?= $ariaDisabledSubs; ?>"><i class="fas fa-stream"></i>&nbsp;<?= trans('TICKETS_REFERENCED'); ?>&nbsp;<span class="badge badge-light pt-1"><?= (count($relations) ? count($relations) -1 : 0); ?></span></a>
                    </li>
                </ul>
            </div>
        </div>
        <!-- FINAL DAS ABAS -->



        <!-- LISTAGEM DE ASSENTAMENTOS / COMENTÁRIOS -->

        <div class="tab-content" id="pills-tabContent">
            <?php
            if ($assentamentos) {
            ?>
                <div class="tab-pane fade show active" id="divAssentamentos" role="tabpanel" aria-labelledby="divAssentamentos-tab">
                    <div class="row my-2">
                        <div class="col-sm-12 border-bottom rounded p-0 bg-white " id="assentamentos">
                            <!-- collapse -->
                            <table class="table table-hover table-striped rounded">
                                <!-- table-responsive -->
                                <thead class="text-white" style="background-color: #48606b;">
                                    <tr>
                                        <th scope="col"><?= trans('DATE'); ?></th>
                                        <th scope="col"><?= trans('AUTHOR'); ?></th>
                                        <th scope="col"><?= trans('COL_TYPE'); ?></th>
                                        <th scope="col"><?= trans('TICKET_ENTRY'); ?></th>
                                        <th scope="col"><?= trans('COL_STATUS'); ?></th>
                                        <th scope="col"><?= trans('PRIVACY'); ?></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php
                                    $i = $assentamentos;
                                    foreach ($entries as $rowAsset) {
                                        $transAssetText = "";
                                        if ($rowAsset['asset_privated'] == 1) {
                                            $transAssetText = "<span class='badge badge-danger p-2'>" . trans('CHECK_ASSET_PRIVATED') . "</span>";
                                        } else {
                                            $transAssetText = "<span class='badge badge-success p-2'>" . trans('CHECK_ASSET_PUBLIC') . "</span>";
                                        }
                                        /* Badge da primeira resposta */
                                        $badgeFirstResponse = "";
                                        if (!empty($row['data_atendimento']) && $row['data_atendimento'] == $rowAsset['created_at']) {
                                            $badgeFirstResponse = '&nbsp;<span class="badge badge-info p-2">' . trans('FIRST_RESPONSE') . '</span>';
                                        }

                                        $author = $rowAsset['nome'] ?? trans('AUTOMATIC_PROCESS');

                                        $entryStatusData = getLastStatusByEntryId($conn, $rowAsset['numero']);
                                        $entryStatus = (!empty($entryStatusData['status']) ? $entryStatusData['status'] : trans('NOT_IDENTIFIED'));

                                        $entryText = nl2br(getPlainText($rowAsset['assentamento']));
                                        
                                        ?>
                                        <tr>
                                            <td data-sort="<?= $rowAsset['created_at']; ?>"><?= dateScreen($rowAsset['created_at']) . $badgeFirstResponse; ?></td>
                                            <td><?= $author; ?></td>
                                            <td><?= getEntryType($rowAsset['tipo_assentamento']); ?></td>
                                            <td><?= $entryText; ?></td>
                                            <td><?= $entryStatus; ?></td>
                                            <td><?= $transAssetText; ?></td>
                                        </tr>
                                        <?php
                                        // $i--;
                                    }
                                    ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            <?php
            }
            /* FINAL DA LISTAGEM DE ASSENTAMENTOS */




            /* INÍCIO DO TRECHO PARA E-MAILS ENVIADOS */
            if ($emails) {
            ?>
                <div class="tab-pane fade" id="divEmails" role="tabpanel" aria-labelledby="divEmails-tab">
                    <div class="row my-2">
                        <div class="col-12" id="divError">
                        </div>
                    </div>

                    <div class="row my-2">

                        <div class="col-sm-12 border-bottom rounded p-0 bg-white " id="emails">
                            <!-- collapse -->
                            <table class="table  table-hover table-striped rounded">
                                <!-- table-responsive -->
                                <!-- <thead class="bg-secondary text-white"> -->
                                <thead class="text-white" style="background-color: #48606b;">
                                    <tr>
                                        <th scope="col">#</th>
                                        <th scope="col"><?= trans('SUBJECT'); ?></th>
                                        <th scope="col"><?= trans('MHIST_LISTS'); ?></th>
                                        <th scope="col"><?= trans('MAIL_BODY_CONTENT'); ?></th>
                                        <th scope="col"><?= trans('DATE'); ?></th>
                                        <th scope="col"><?= trans('AUTHOR'); ?></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php
                                    $i = 1;
                                    foreach ($execMail->fetchAll() as $rowMail) {
                                        $limite = 30;
                                        $shortBody = trim($rowMail['mhist_body']);
                                        $shortBody = toHtml(nl2br($shortBody));
                                        // $shortBody = (new \Html2Text\Html2Text(safeStrip($shortBody)))->getText();
                                        $shortBody = getCleanHtmlText($shortBody);
                                        if (strlen((string)$shortBody) > $limite) {
                                            $shortBody = substr($shortBody, 0, ($limite - 4)) . "...";
                                        }
                                        
                                    ?>
                                        <tr onClick="showEmailDetails(<?= $rowMail['mhist_cod']; ?>)" style="cursor: pointer;">
                                            <th scope="row"><?= $i; ?></th>
                                            <td><?= noHtml($rowMail['mhist_subject']); ?></td>
                                            <td><?= NVL($rowMail['mhist_listname']); ?></td>
                                            <td><?= $shortBody; ?></td>
                                            <td><?= formatDate($rowMail['mhist_date']); ?></td>
                                            <td><?= noHtml($rowMail['nome']); ?></td>
                                        </tr>
                                    <?php
                                        $i++;
                                    }
                                    ?>

                                    <div class="modal" tabindex="-1" id="modalEmails">
                                        <div class="modal-dialog modal-lg">
                                            <div class="modal-content">
                                                <div class="modal-header">
                                                    <h5 class="modal-title" id="modal_title"></h5>
                                                    <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                                                        <span aria-hidden="true">&times;</span>
                                                    </button>
                                                </div>
                                                <div class="modal-body">
                                                    <div class="row">
                                                        <div class="col-12" id="para"></div>
                                                        <div class="col-12" id="copia"></div>
                                                        <div class="col-12" id="subject"></div>
                                                        <div class="col-12">
                                                            <hr>
                                                        </div>
                                                        <div class="col-12" id="mensagem"></div>
                                                    </div>
                                                </div>
                                                <div class="modal-footer">
                                                    <button type="button" class="btn btn-secondary" data-dismiss="modal"><?= trans('LINK_CLOSE'); ?></button>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            <?php
            }
            /* FINAL DO TRECHO PARA OS EMAILS ENVIADOS */



            /* TRECHO PARA EXIBIÇÃO DA LISTAGEM DE ARQUIVOS ANEXOS */
            if ($hasFiles) {
            ?>
                <div class="tab-pane fade" id="divFiles" role="tabpanel" aria-labelledby="divFiles-tab">
                    <div class="row my-2">

                        <div class="col-sm-12 border-bottom rounded p-0 bg-white " id="files">
                            <!-- collapse -->
                            <table class="table  table-hover table-striped rounded">
                                <!-- table-responsive -->
                                <!-- <thead class="bg-secondary text-white"> -->
                                <thead class=" text-white" style="background-color: #48606b;">
                                    <tr>
                                        <th scope="col">#</th>
                                        <th scope="col"><?= trans('COL_TYPE'); ?></th>
                                        <th scope="col"><?= trans('SIZE'); ?></th>
                                        <th scope="col"><?= trans('FILE'); ?></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php
                                    $i = 1;
                                    foreach ($resultFiles->fetchAll() as $rowFiles) {

                                        // $size = round($rowFiles['img_size'] / 1024, 1);
                                        $size = formatFileSize($rowFiles['img_size']);
                                        $rowFiles['img_tipo'] . "](" . $size . ")";

                                        if (isImage($rowFiles["img_tipo"])) {

                                            $viewImage = "&nbsp;<a onClick=\"javascript:popupWH('../../includes/functions/showImg.php?" .
                                                "file=" . $row['numero'] . "&cod=" . $rowFiles['img_cod'] . "'," . $rowFiles['img_largura'] . "," . $rowFiles['img_altura'] . ")\" " .
                                                "title='view'><i class='fa fa-search'></i></a>";
                                        } else {
                                            $viewImage = "";
                                        }
                                    ?>
                                        <tr>
                                            <th scope="row"><?= $i; ?></th>
                                            <td><?= $rowFiles['img_tipo']; ?></td>
                                            <td><?= $size; ?></td>
                                            <td><a onClick="redirect('../../includes/functions/download.php?file=<?= $cod; ?>&cod=<?= $rowFiles['img_cod']; ?>')" title="Download the file"><?= $rowFiles['img_nome']; ?></a><?= $viewImage; ?></i></td>
                                        </tr>
                                    <?php
                                        $i++;
                                    }
                                    ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            <?php
            }

            /* FINAL DO TRECHO DE LISTAGEM DE ARQUIVOS ANEXOS*/
            ?>


            <!-- LISTAGEM DE SUBCHAMADOS -->
            <?php
            // if ($existeSub) {
            if ($firstOfAll) {
            ?>
                <div class="tab-pane fade" id="divSubs" role="tabpanel" aria-labelledby="divSubs-tab">
                    <div class="row my-2">

                        <div class="col-sm-12 border-bottom rounded p-0 bg-white " id="subs">
                            <!-- collapse -->
                            <table class="table  table-hover table-striped rounded">
                                <!-- table-responsive -->
                                <!-- <thead class="bg-secondary text-white"> -->
                                <thead class=" text-white" style="background-color: #48606b;">
                                    <tr>
                                        <th scope="col"><?= trans('TICKET_NUMBER'); ?></th>
                                        <th scope="col"><?= trans('AREA'); ?></th>
                                        <th scope="col"><?= trans('ISSUE_TYPE'); ?></th>
                                        <th scope="col"><?= trans('CONTACT') . "<br />" . trans('COL_PHONE'); ?></th>
                                        <th scope="col"><?= trans('DEPARTMENT') . "<br />" . trans('DESCRIPTION'); ?></th>
                                        <th scope="col"><?= trans('FIELD_LAST_OPERATOR') . "<br />" . trans('COL_STATUS'); ?></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php
                                    $comDeps = false;
                                    $i = 1;
                                    $key = "";
                                    $label = "";
                                    
                                    foreach ($relations as $ticketNumber => $relation) {

                                        /* Deve exibir apenas os demais chamados relacionados não exibindo o próprio */
                                        if ($ticketNumber != $cod) {
                                            
                                            $label = "";

                                            $qryDetail = $QRY["ocorrencias_full_ini"] . " WHERE  o.numero = :ticket ";
                                            $execDetail = $conn->prepare($qryDetail);
                                            $execDetail->execute(array(":ticket" => $ticketNumber));
                                            $rowDetail = $execDetail->fetch();

                                            if ($rowDetail['data_abertura'] <= $row['data_abertura']) {
                                                $label = "<span class='badge badge-oc-teal p-2'><i class='fas fa-less-than'></i></span>";
                                            } else {
                                                $label = "<span class='badge badge-oc-wine p-2'><i class='fas fa-greater-than'></i></span>";
                                            }
    
                                            // $texto = getPlainText($rowDetail['descricao']);
                                            // if (strlen((string)$texto) > 200) {
                                            //     $texto = substr($texto, 0, 195) . " ..... ";
                                            // };
                                            
                                            $texto = getCleanHtmlText($rowDetail['descricao'], $rowDetail['is_purified']);
                                            $texto = getPlainText($texto);
                                            $texto = substr($texto, 0, 195) . " ..... ";
                                            
                                            
    
                                            ?>
                                            <tr onClick="openTicketInfo(<?= $rowDetail['numero']; ?>)" style="cursor: pointer;">
                                                <th scope="row"><?= $rowDetail['numero']; ?>&nbsp;<?= $label; ?></th>
                                                <td><?= $rowDetail['area']; ?></td>
                                                <td><?= $rowDetail['problema']; ?></td>
                                                <td><?= noHtml($rowDetail['contato']) . "<br/>" . noHtml($rowDetail['telefone']); ?></td>
                                                <td><?= $rowDetail['setor'] . "<br/>" . nl2br($texto); ?></td>
                                                <td><?= noHtml($rowDetail['nome']) . "<br/>" . $rowDetail['chamado_status']; ?></td>
    
                                            </tr>
                                            <?php
                                            $i++;
                                        }

                                    }
                                    ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            <?php
            }
            ?>
            <!-- FINAL DA LISTAGEM DE SUBCHAMADOS -->

            <input type="hidden" name="area_cod" id="area_cod" value="<?= $row['area_cod']; ?>">
            <input type="hidden" name="isClosed" id="isClosed" value="<?= ($isClosed || $isDone); ?>">
            <input type="hidden" name="ticketNumber" id="ticketNumber" value="<?= $cod; ?>">

        </div> <!-- tab-content -->
    </div>


    <script src="../../includes/javascript/funcoes-3.0.js"></script>
    <script src="../../includes/components/jquery/jquery.js"></script>
    <script src="../../includes/components/jquery/jquery.initialize.min.js"></script>
    <script src="../../includes/components/jquery/plentz-jquery-maskmoney/dist/jquery.maskMoney.min.js"></script>

    <script src="../../includes/components/jquery/datetimepicker/build/jquery.datetimepicker.full.min.js"></script>
    <script src="../../includes/components/bootstrap/js/bootstrap.bundle.js"></script>
    <script src="../../includes/components/bootstrap-select/dist/js/bootstrap-select.min.js"></script>
	<script type="text/javascript" charset="utf8" src="../../includes/components/datatables/datatables.js"></script>
    <script src="../../includes/components/fullcalendar/lib/main.js"></script>
    <script src="../../includes/components/fullcalendar/lib/locales/pt-br.js"></script>
    <script src="./tickets_calendar.js"></script>
    <script>
        $(function() {

            $.ajaxSetup({
                headers: {
                    'X-CSRF-Token': '<?= $_SESSION['csrf_token_ajax'] ?? '' ?>'
                }
            });

            updateSummary();

            /* Idioma global para os calendários */
			$.datetimepicker.setLocale('pt-BR');

            $('.table').not('#coAuthorsTable').DataTable({
				language: <?= file_get_contents('../../includes/components/datatables/datatables.pt-br.json'); ?>,
				paging: true,
				deferRender: true,
				order: [0, 'DESC'],
				// columnDefs: [{
				// 	searchable: false,
				// 	orderable: false,
				// 	targets: ['editar', 'remover']
				// }],

			});


            $.fn.selectpicker.Constructor.BootstrapVersion = '4';
            $('#main_worker').selectpicker({
				/* placeholder */
				title: "<?= trans('MAIN_WORKER', '', 1); ?>",
				liveSearch: true,
				liveSearchNormalize: true,
				liveSearchPlaceholder: "<?= trans('BT_SEARCH', '', 1); ?>",
				noneResultsText: "<?= trans('NO_RECORDS_FOUND', '', 1); ?> {0}",
				style: "",
				styleBase: "form-control ",
			});
            $('#worker-calendar').selectpicker({
				/* placeholder */
				title: "<?= trans('ALL', '', 1); ?>",
				liveSearch: true,
				liveSearchNormalize: true,
				liveSearchPlaceholder: "<?= trans('BT_SEARCH', '', 1); ?>",
				noneResultsText: "<?= trans('NO_RECORDS_FOUND', '', 1); ?> {0}",
				style: "",
				styleBase: "form-control ",
			});

            $('.sel-multi').selectpicker({
                /* placeholder */
                title: "<?= trans('AUX_WORKERS', '', 1); ?>",
                liveSearch: true,
                liveSearchNormalize: true,
                liveSearchPlaceholder: "<?= trans('BT_SEARCH', '', 1); ?>",
                noneResultsText: "<?= trans('NO_RECORDS_FOUND', '', 1); ?> {0}",
                maxOptions: 10,
                maxOptionsText: "<?= trans('TEXT_MAX_OPTIONS', '', 1); ?>",
                style: "",
                styleBase: "form-control input-select-multi",
            });

			$('.bs-select').selectpicker({
				/* placeholder */
				title: "<?= trans('SEL_SELECT', '', 1); ?>",
				liveSearch: true,
				showSubtext: true,
				// actionsBox: true,
				liveSearchNormalize: true,
				liveSearchPlaceholder: "<?= trans('BT_SEARCH', '', 1); ?>",
				noneResultsText: "<?= trans('NO_RECORDS_FOUND', '', 1); ?> {0}",
				style: "",
				styleBase: "form-control input-select-multi",
			});


            /* Trazer os parâmetros do banco a partir da opção que será criada para internacionaliação */
			$('#ticket_cost').maskMoney({
                prefix:'R$ ',
                thousands:'.', 
                decimal:',', 
                allowZero: false, 
                affixesStay: false
            });

            $('#show_reminders').on('click', function() {
                $('#reminderModal').modal('show');
            });

            $('#reminderModal').on('hidden.bs.modal', function(){
                $('#formReminder')[0].reset();
                $('#btn_save_reminder').prop('disabled', true);
            });

            $('#modalResource').on('hidden.bs.modal', function(){
                location.reload();
            });

            $('.amount-control').on('change', function(){
                updateRowPrice($(this).attr('data-random'));
            });

            $('#parentTicketLink').css("cursor", "pointer").on('click', function() {
                let ticket = $(this).attr('data-value');
                openTicketInfo(ticket);
                //openTicketInfo($(this).text());
            });

			if ($('#new_resources_row').length > 0) {
                /* Adicionei o mutation observer em função dos elementos que são adicionados após o carregamento do DOM */
                var obsResourceRow = $.initialize(".after-dom-ready", function() {
					
					$.fn.selectpicker.Constructor.BootstrapVersion = '4';
					$('.bs-select').selectpicker({
						/* placeholder */
						title: "<?= trans('SEL_SELECT', '', 1); ?>",
						liveSearch: true,
                        showSubtext: true,
						liveSearchNormalize: true,
						liveSearchPlaceholder: "<?= trans('BT_SEARCH', '', 1); ?>",
						noneResultsText: "<?= trans('NO_RECORDS_FOUND', '', 1); ?> {0}",
						style: "",
						styleBase: "form-control input-select-multi",
					});


                    $('.sel-control').on('change', function() {
                        let id = $(this).attr('id');
                        loadResourcePrice($(this).attr('id'), $('#'+id).find("option:selected").data('random'));
                        updateRowPrice($('#'+id).find("option:selected").data('random'));

                    });

                    $('.amount-control').on('change', function(){
                        updateRowPrice($(this).attr('data-random'));
                    });



                }, {
                    target: document.getElementById('new_resources_row')
                }); /* o target limita o scopo do observer */
            }	



            $('#confirmResource').on('click', function(e) {
                e.preventDefault();
                addResourceProcess();
            });

            $('#defineProjectBtn').on('click', function(e) {
                e.preventDefault();
                openDefineProjectModal($('#numero').val());
            });




            if ($('#isClosed').val() == true) {
                showSlaDetails($('#ticketNumber').val(), 'onload');
            }


            if ($('#btSetTicketCost').length > 0) {
                $('#btSetTicketCost').css('cursor', 'pointer').on('click', function(){
                    openTicketCostModal($('#ticketNumber').val());
                });
            }


            if ($('#requestAuthorization').length > 0) {
                $('#requestAuthorization').css('cursor', 'pointer').on('click', function(){
                    requestAuthorization($('#ticketNumber').val());
                });
            }
            if ($('#doAuthorization').length > 0) {
                $('#doAuthorization').css('cursor', 'pointer').on('click', function(){
                    doAuthorization($('#ticketNumber').val());
                });
            }

            if ($('#rate-your-ticket').length > 0 && $('#isRequester').val() == true && $('#canBeRated').val() == true) {
                
                $('#rate-your-ticket').addClass('ImportantPointer').on('click', function(){
                    approvingTicket($('#ticketNumber').val());
                });

            }

            $('#modal').on('hidden.bs.modal', function(){
                $("#iframeTicketInfo").attr('src','');
            });

            $('#modalRequestAuthorization').on('hidden.bs.modal', function(){
                $('#divResultRequestAuthorization').html('');
                $('#request_authorization_entry').removeClass('is-invalid');
                $('#request_authorization_entry').val('');
            });

            $('#modalSetTicketCost').on('hidden.bs.modal', function(){
                $('#divResultSetCost').html('');
                $('#ticket_cost').val($('#current_cost').val());
                $('#ticket_cost').removeClass('is-invalid');
                $('#set_cost_entry').removeClass('is-invalid');
                $('#set_cost_entry').val('');
            });

            $('#modalAuthorization').on('hidden.bs.modal', function(){
                $('#divResultAuthorization').html('');
                $('#authorization_entry').removeClass('is-invalid');
                $('#authorization_entry').val('');
            });
            
            $('#modalSchedule').on('hidden.bs.modal', function(){
                if ($('#has_main_worker').val() == "") {
                    $('#main_worker').selectpicker('val', '');
                    $('#aux_worker').selectpicker('val', '');
                    $('#entry_schedule').val('');
                }

                if ($('#isScheduled').val() == 0) {
                    $('#idDate_schedule').val('');
                    $('#entry_schedule').val('');
                }
            });

            loadWorkers();

            $('#loadCalendar').on('click', function(){
                showModalCalendar($('#main_worker').val());
            });

            $('#worker-calendar').on('change', function(){
                $('#worker-calendar').selectpicker('refresh');
                showCalendar('idLoadCalendar', {
                    worker_id: $('#worker-calendar').val(),
                    opened: false,
                    scheduled: true
                });
            });


            controlAuxWorkersSelect();
            controlEmailOptions();
            $('#main_worker').on('change', function(){
                controlEmailOptions();
                controlAuxWorkersSelect();
            });

            if ($('#userLevel').val() != 3) {
                $(".input-tag-link").on("click", function(){
                    popup_alerta_wide('./get_card_tickets.php?has_tags=' + $(this).attr("data-tag-name") + '&app_from=ticket_info');
                }).addClass("pointer");
            }
            
            
            $('#divArea').attr("data-content", "<?= $renderWtSets; ?>").css({cursor: "pointer"});

            $('[data-toggle="popover"]').popover({
                html: true,
                container: 'body',
                placement: 'right',
                trigger: 'hover'
            });


            $(".popover-dismiss").popover({
                trigger: "focus",
            });


            $('#modalValidate').on('hidden.bs.modal', function (e) {
                $('#divResultValidate').html('');
                // $('#service_done_comment').val('');
                $('#service_done_comment').removeClass('is-invalid');
            });

            $('#modalSchedule').on('hidden.bs.modal', function (e) {
                $('#divResultSchedule').html('');
                $('#idDate_schedule').removeClass('is-invalid');
                $('#entry_schedule').removeClass('is-invalid');
            });

            $('#modalGetTicket').on('hidden.bs.modal', function (e) {
                $('#divResultGetTicket').html('');
                $('#entry').removeClass('is-invalid');
            });

            $('#modalReopenTicket').on('hidden.bs.modal', function (e) {
                $('#divResultReopen').html('');
                $('#reopen_entry').removeClass('is-invalid');
            })

            $('input, select, textarea').on('blur', function () {
                if ($(this).val() != '') {
                    $(this).removeClass('is-invalid');
                }
            });


            $('#projectFullDetails').on('click', function(){
                
                let projectId = $(this).attr('data-project_id');
                
                openProjectFullDetails(projectId);
            }).css({cursor: "pointer"});

            if ($('#bt_request_feedback').length > 0) {
                $('#bt_request_feedback').on('click', function(){
                    requestFeedbackModal();
                });
            }

            //APENAS PARA USUÁRIOS DE ABERTURA
            if ($('#onlyOpen').val() == 1) {

                /* Permitir a replicação do campo de input file */
                var maxField = <?= $config['conf_qtd_max_anexos']; ?>;
                var addButton = $('.add_button'); //Add button selector
                var wrapper = $('.field_wrapper'); //Input field wrapper

                var fieldHTML = '<div class="input-group my-1 d-block"><div class="input-group-prepend"><div class="input-group-text"><a href="javascript:void(0);" class="remove_button"><i class="fa fa-minus"></i></a></div><div class="custom-file"><input type="file" class="custom-file-input" name="anexo[]"  aria-describedby="inputGroupFileAddon01" lang="br"><label class="custom-file-label text-truncate" for="inputGroupFile01"><?= trans('CHOOSE_FILE', '', 1); ?></label></div></div></div></div>';

                var x = 1; //Initial field counter is 1

                //Once add button is clicked
                $(addButton).click(function() {
                    //Check maximum number of input fields
                    if (x < maxField) {
                        x++; //Increment field counter
                        $(wrapper).append(fieldHTML); //Add field html
                    }
                });

                //Once remove button is clicked
                $(wrapper).on('click', '.remove_button', function(e) {
                    e.preventDefault();
                    $(this).parent('div').parent('div').parent('div').remove(); //Remove field html
                    x--; //Decrement field counter
                });


                $('#bt_new_comment').on('click', function() {
                    var html = '<div class="d-flex justify-content-center">';
                        html += '<div class="d-flex justify-content-center my-3" style="max-width: 100%; position: fixed; top: 1%; z-index:1030 !important;">';
                        html += '<div class="alert alert-warning alert-dismissible fade show w-100" role="alert">';
                        html += '<i class="fas fa-exclamation-circle"></i> ';
                        html += '<strong>Ooops!</strong> ';
                        html += '<?= trans('MSG_EMPTY_DATA'); ?>';
                        html += '<button type="button" class="close" data-dismiss="alert" aria-label="Close">';
                        html += '<span aria-hidden="true">&times;</span>';
                        html += '</button>';
                        html += '</div></div></div>';

                    if ($.trim($('#add_comment').val()).length < 5) {
                        $('#divResult').empty().html(html);
                        $('#add_comment').focus().addClass('is-invalid');
                    }
                    
                });

                $('#add_comment').on('keyup', function() {
                    if ($.trim($(this).val()).length > 4) {

                        $('#bt_new_comment').removeClass('btn-secondary').addClass('btn-primary').text('<?= trans('BT_OK'); ?>').prop('id', 'bt_submit');

                    } else {
                        if ($('#bt_submit').length) {
                            $('#bt_submit').removeClass('btn-primary').addClass('btn-secondary').text('<?= trans('INSERT_COMMENT_FILE'); ?>').prop('id', 'bt_new_comment');
                        }
                    }
                });
                new_submit();
            }



            $('[name="approved"]').on('change', function() {

				if ($(this).val() == "no") {
                    disableRating();
				} else 
                if ($(this).val() == "yes") {
                    enableRating();
                }
			});


            if ($('#idInputFile').length > 0) {
                /* Adicionei o mutation observer em função dos elementos que são adicionados após o carregamento do DOM */
                var obs = $.initialize(".custom-file-input", function() {
                    $('.custom-file-input').on('change', function() {
                        let fileName = $(this).val().split('\\').pop();
                        $(this).next('.custom-file-label').addClass("selected").html(fileName);
                    });

                }, {
                    target: document.getElementById('field_wrapper')
                }); /* o target limita o scopo do observer */
            }

            $('#idDate_schedule').datetimepicker({
                timepicker: true,
                format: 'd/m/Y H:i',
				step: 30,
				minDate: 0,
                lazyInit: true
            });

            $('#reminderDate').datetimepicker({
                timepicker: true,
                format: 'd/m/Y H:i',
				step: 30,
				minDate: 0,
                lazyInit: true
            });


            /* when using a modal within a modal, add this class on the child modal */
            $(document).find('.child-modal').on('hidden.bs.modal', function () {
                // console.log('hiding child modal');
                $('body').addClass('modal-open');
            });


            $('#update').on('click', function () {
                let baseUrl = "./reschedule_ticket.php";
                let area = $('#area_cod').val();
                let params = "?numero=" + $('#ticketNumber').val() + "&area=" + area;

                let url = baseUrl + params;

                $(location).prop('href', url);
				return true;
            })


            // Delegação de acesso
            $(document).ready(function() {

                $('#ticketDelegation').on('click', function() {
                    $('#delegationModal').modal('show');
                });

                // Disparado quando a modal é aberta
                $('#delegationModal').on('show.bs.modal', function () {
                    const ticketId = $('#currentTicketId').val();
                    loadDelegationData(ticketId);
                });

                // Ação do botão de delegar acesso
                $('#btnDelegateAccess').on('click', function() {
                    const ticketId = $('#currentTicketId').val();
                    const userId = $('#eligibleUsersSelect').val();

                    if(!userId) {
                        // alert('Please select a user to delegate access.');
                        // renderMessage('warning', 'Ooops!', '<?= trans('PLEASE_SELECT_AN_USER_TO_DELEGATE'); ?>', 'responseDelegate');
                        
                        renderAlert({
                            type: 'warning',
							title: 'Ooops',
							text: '<?= trans('PLEASE_SELECT_AN_USER_TO_DELEGATE'); ?>',
							// containerId: 'responseDelegate',
							timeout: 3000
                        })
                        
                        $('#eligibleUsersSelect').focus().addClass('is-invalid');
                        return;
                    }

                    $.ajax({
                        url: '../process/delegation_process.php',
                        type: 'POST',
                        dataType: 'json',
                        data: {
                            action: 'delegate',
                            ticket_id: ticketId,
                            delegated_to: userId
                        },
                        success: function(response) {
                            if(response.success) {
                                loadDelegationData(ticketId); // Recarrega as listas
                            } else {
                                // alert('Error: ' + response.message);
                                renderAlert({
                                    type: 'danger',
                                    title: 'Ooops',
                                    text: response.message,
                                    // containerId: 'responseDelegate',
                                    timeout: 5000
                                })
                            }
                        },
                        error: function() {
                            // alert('An error occurred while processing your request.');
                            renderAlert({
                                type: 'danger',
                                title: 'Ooops',
                                text: 'An error occurred while processing your request.',
                                // containerId: 'responseDelegate',
                                timeout: 5000
                            })
                        }
                    });
                });


                // Variável para armazenar temporariamente o ID do usuário que será removido
                let currentRevokeUserId = null;

                // Ação ao clicar no botão de revogar na tabela (Abre a modal de confirmação)
                $('#coAuthorsTable').on('click', '.btn-revoke', function() {
                    // Armazena o ID do usuário clicado na variável
                    currentRevokeUserId = $(this).data('user-id');
                    
                    // Exibe a modal pequena de confirmação
                    $('#revokeConfirmModal').modal('show');
                });


                // 2. Ação ao clicar em "Revoke Access" DENTRO da modal de confirmação
                $('#btnConfirmRevoke').on('click', function() {
                    const ticketId = $('#currentTicketId').val();

                    // Verificação de segurança caso a variável esteja vazia
                    if (!currentRevokeUserId) {
                        return;
                    }

                    // Opcional: Feedback visual de carregamento no botão
                    const $btn = $(this);
                    const originalBtnText = $btn.html();
                    $btn.html('<i class="fas fa-spinner fa-spin"></i> Processing...').prop('disabled', true);

                    $.ajax({
                        url: '../process/delegation_process.php',
                        type: 'POST',
                        dataType: 'json',
                        data: {
                            action: 'revoke',
                            ticket_id: ticketId,
                            delegated_to: currentRevokeUserId
                        },
                        success: function(response) {
                            if (response.success) {
                                // Esconde a modal de confirmação
                                $('#revokeConfirmModal').modal('hide');
                                
                                // Recarrega a tabela de co-autores na modal principal
                                loadDelegationData(ticketId);
                            } else {
                                // alert('Error: ' + response.message);
                                renderAlert({
                                    type: 'danger',
                                    title: 'Ooops',
                                    text: 'Error: ' + response.message,
                                    // containerId: 'responseDelegate',
                                    timeout: 5000
                                })
                            }
                        },
                        error: function() {
                            // alert('An error occurred while processing your request.');
                            renderAlert({
                                type: 'danger',
                                title: 'Ooops',
                                text: 'An error occurred while processing your request.',
                                // containerId: 'responseDelegate',
                                timeout: 5000
                            })
                        },
                        complete: function() {
                            // Restaura o estado original do botão e limpa a variável
                            $btn.html(originalBtnText).prop('disabled', false);
                            currentRevokeUserId = null;
                        }
                    });
                });


                // Função central para carregar dados da modal via Ajax
                function loadDelegationData(ticketId) {
                    $.ajax({
                        url: '../process/delegation_process.php',
                        type: 'POST',
                        dataType: 'json',
                        data: {
                            action: 'load_data',
                            ticket_id: ticketId
                        },
                        success: function(response) {
                            // Preenche o Select de usuários elegíveis
                            let selectOptions = '<option value=""><?= trans('SELECT_AN_USER'); ?></option>';
                            $.each(response.eligible_users, function(index, user) {
                                selectOptions += `<option value="${user.user_id}">${user.nome}</option>`;
                            });
                            $('#eligibleUsersSelect').html(selectOptions);

                            // Preenche a tabela de co-autores
                            let tableRows = '';
                            if(response.co_authors.length === 0) {
                                tableRows = '<tr><td colspan="2" class="text-center text-muted"><?= trans('NO_CO_AUTHORS_TO_TICKET'); ?>.</td></tr>';
                            } else {
                                $.each(response.co_authors, function(index, author) {
                                    tableRows += `
                                        <tr>
                                            <td class="align-middle">${author.nome}</td>
                                            <td class="text-right">
                                                <button class="btn btn-sm btn-danger btn-revoke" data-user-id="${author.user_id}" title="Revoke Access">
                                                    <i class="fas fa-trash-alt"></i>
                                                </button>
                                            </td>
                                        </tr>
                                    `;
                                });
                            }
                            $('#coAuthorsTable tbody').html(tableRows);
                        }
                    });
                }
            });






            //Lembretes
            $(document).ready(function() {
                const apiEndpoint = '../process/reminders_process.php';
                const currentTicketId = $('#ticketId').val();

                // Carregar lembretes ao abrir a modal
                $('#reminderModal').on('show.bs.modal', function () {
                    loadReminders();
                });

                // Habilitar ou desabilitar o #btn_save_reminder se existir valor em reminderDate e reminderText
                $('#reminderDate, #reminderText').on('input change', function() {
                    const reminderDate = $('#reminderDate').val();
                    const reminderText = $('#reminderText').val();
                    $('#btn_save_reminder').prop('disabled', !reminderDate || !reminderText);
                });

                function loadReminders() {
                    $.ajax({
                        url: apiEndpoint,
                        method: 'GET',
                        data: { action: 'list', ticket_id: currentTicketId },
                        dataType: 'json',
                        success: function(response) {
                            
                            // Instancia a tabela já inicializada pelo seu script global
                            let dataTable = $('#remindersTable').DataTable();
                            
                            // Limpa os dados do cache do DataTables e do DOM
                            dataTable.clear();

                            if(response.data.length > 0) {

                                // Itera sobre o retorno populando o DataTables
                                response.data.forEach(function(reminder) {
                                
                                    let statusBadge = reminder.is_processed == 1 
                                        ? '<span class="badge badge-secondary p-2"><?= trans('SENT'); ?></span>' 
                                        : '<span class="badge badge-success p-2"><?= trans('SCHEDULED'); ?></span>';
                                    
                                    let actionsButtons = `
                                        <button class="btn btn-sm btn-info btn-edit " data-id="${reminder.id}" data-date="${reminder.reminder_date}" data-text="${reminder.reminder_text}"><i class="fas fa-edit"></i></button>
                                        <button class="btn btn-sm btn-danger btn-delete " data-id="${reminder.id}"><i class="fas fa-trash"></i></button>`;
                                    
                                    // Adiciona a nova linha via API do DataTables enviando um array com as colunas
                                    dataTable.row.add([
                                        reminder.reminder_date,
                                        reminder.reminder_text,
                                        statusBadge,
                                        actionsButtons
                                    ]);
                                
                                });
                            }
                            // Redesenha a tabela aplicando as ordenações e paginações nativas
                            dataTable.draw();
                        }
                    });
                }

                // Salvar (Create ou Update)
                $('#formReminder').on('submit', function(e) {
                    e.preventDefault();
                    let formData = $(this).serializeArray();
                    formData.push({name: "action", value: "save"});

                    $.ajax({
                        url: apiEndpoint,
                        method: 'POST',
                        data: $.param(formData),
                        dataType: 'json',
                        success: function(response) {
                            if(response.success) {
                                $('#reminderId').val('');
                                $('#formReminder')[0].reset();
                                $('#btnCancelEdit').hide();
                                loadReminders(); // Recarrega a tabela
                                // Disparar flash message de sucesso na sessão/tela aqui
                                renderMessage('success', 'Yeahh!', response.message, 'responseReminders');
                                $('#btn_save_reminder').prop('disabled', true);
                            } else {
                                console.log(response);
                                if (response.data.field_id != "") {
                                    $('#' + response.data.field_id).focus().addClass('is-invalid');
                                }
                                renderMessage('danger', 'Ooops!', response.message, 'responseReminders');
                            }
                        }
                    });
                });

                // Editar (preencher formulário)
                $(document).on('click', '.btn-edit', function() {
                    $('#reminderId').val($(this).data('id'));
                    $('#reminderDate').val($(this).data('date'));
                    $('#reminderText').val($(this).data('text'));
                    $('#btnCancelEdit').show();
                });

                // Cancelar edição
                $('#btnCancelEdit').on('click', function() {
                    $('#reminderId').val('');
                    $('#formReminder')[0].reset();
                    $(this).hide();
                });


                // 1. Abrir a modal de confirmação ao clicar no botão da tabela (Datatables)
                $(document).on('click', '.btn-delete', function() {
                    // Captura o ID armazenado no botão da linha
                    let reminderId = $(this).data('id');
                    
                    // Repassa o ID para o botão "Yes, Delete" da nova modal
                    $('#btnConfirmDelete').data('id', reminderId);
                    
                    // Exibe a modal
                    $('#confirmDeleteReminderModal').modal('show');
                });

                // 2. Executar a exclusão ao confirmar na modal
                $('#btnConfirmDelete').on('click', function() {
                    let reminderId = $(this).data('id');
                    let $btn = $(this);
                    
                    // Desabilita o botão e adiciona um ícone de carregamento para evitar cliques duplos
                    $btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin"></i> Deleting...');

                    $.ajax({
                        url: apiEndpoint, // Utiliza a variável já definida no seu script
                        method: 'POST',
                        data: { action: 'delete', reminder_id: reminderId, ticket_id: currentTicketId },
                        dataType: 'json',
                        success: function(response) {
                            if(response.success) {
                                // Oculta a modal de confirmação
                                $('#confirmDeleteReminderModal').modal('hide');
                                
                                // Recarrega os dados do Datatables
                                loadReminders();
                                renderMessage('success', 'Yeahh!', response.message, 'responseReminders');
                                
                            } else {
                                // Tratamento caso a API retorne erro
                                // alert('Error: ' + response.message);
                                renderAlert({
                                    type: 'danger',
                                    title: 'Ooops',
                                    text: 'Error: ' + response.message,
                                    // containerId: 'responseDelegate',
                                    timeout: 5000
                                })
                            }
                        },
                        error: function() {
                            // alert('A network error occurred. Please try again.');
                            renderAlert({
                                type: 'danger',
                                title: 'Ooops',
                                text: 'A network error occurred. Please try again.',
                                // containerId: 'responseDelegate',
                                timeout: 5000
                            })
                        },
                        complete: function() {
                            // Restaura o estado original do botão (caso a modal seja reaberta depois)
                            $btn.prop('disabled', false).html('<?= trans('REMOVE'); ?>');
                        }
                    });
                });



            });





        });



        function openDefineProjectModal(id) {
            $('#modalDefineProject').modal();
            $('#projectButton').html('<a class="btn btn-primary" onclick="setProject(' + id + ')"><?= trans('BT_OK'); ?></a>');
        }


        function setProject(id) {
            $(document).ajaxStart(function() {
                $(".loading").show();
            });
            $(document).ajaxStop(function() {
                $(".loading").hide();
            });
            $.ajax({
                url: 'set_project.php',
                method: 'POST',
                dataType: 'json',
                data: {
                    'numero': id,
                    'action': 'new',
                    'name': $('#project_name').val(),
                    'description': $('#project_description').val()
                },
            }).done(function(response) {
                if (!response.success) {

                    if (response.field_id != "") {
                        $('#' + response.field_id).focus().addClass('is-invalid');
                    }
                    $('#divResultDefineProject').html(response.message);
                } else {
                    $('#divResultDefineProject').html('');
                    $('#modalDefineProject').modal('hide');
                    openProjectFullDetails(response.project_id);
                    location.reload();

                }
            });
            return false;
        }


        function confirmAttendModal(id) {
            $('#modalGetTicket').modal();
            $('#j_param_id').html(id);
            $('#getItButton').html('<a class="btn btn-primary" onclick="getTicket(' + id + ')"><?= trans('GET_THE_TICKET_TO_TREAT'); ?></a>');
        }

        function getTicket(numero) {

            if ($('#mailAreaIn').length > 0) {
                var sendEmailToArea = ($('#mailAreaIn').is(':checked') ? true : false);
            } else {
                var sendEmailToArea = false;
            }

            if ($('#mailUserIn').length > 0) {
                var sendEmailToUser = ($('#mailUserIn').is(':checked') ? true : false);
            } else {
                var sendEmailToUser = false;
            }

            // var loading = $(".loading");
            $(document).ajaxStart(function() {
                $(".loading").show();
            });
            $(document).ajaxStop(function() {
                $(".loading").hide();
            });
            $.ajax({
                url: 'get_ticket_in.php',
                method: 'POST',
                dataType: 'json',
                data: {
                    'numero': numero,
                    'sendEmailToArea': sendEmailToArea,
                    'sendEmailToUser': sendEmailToUser,
                    'entry': $('#entry').val()
                },
            }).done(function(response) {
                if (!response.success) {
                    // $('#modalGetTicket').modal('hide');

                    if (response.field_id != "") {
                        $('#' + response.field_id).focus().addClass('is-invalid');
                    }
                    $('#divResultGetTicket').html(response.message);
                } else {
                    $('#divResultGetTicket').html('');
                    $('#modalGetTicket').modal('hide');
                    location.reload();
                }
            });
            return false;
        }

        function confirmReopen(id) {
            $('#modalReopenTicket').modal();
            $('#j_param_id').html(id);
            $('#reopenItButton').html('<a class="btn btn-primary" onclick="reopenTicket(' + id + ')"><?= trans('REOPEN'); ?></a>');
        }

        function reopenTicket(numero) {
            if ($('#mailAreaReopen').length > 0) {
                var sendEmailToArea = ($('#mailAreaReopen').is(':checked') ? true : false);
            } else {
                var sendEmailToArea = false;
            }

            if ($('#mailUserReopen').length > 0) {
                var sendEmailToUser = ($('#mailUserReopen').is(':checked') ? true : false);
            } else {
                var sendEmailToUser = false;
            }

            var loading = $(".loading");
            $(document).ajaxStart(function() {
                loading.show();
            });
            $(document).ajaxStop(function() {
                loading.hide();
            });
            
            $.ajax({
                url: 'reopen_process.php',
                method: 'POST',
                dataType: 'json',
                data: {
                    'numero': numero,
                    'sendEmailToArea': sendEmailToArea,
                    'sendEmailToUser': sendEmailToUser,
                    'reopen_entry': $('#reopen_entry').val()
                },
            }).done(function(response) {
                if (!response.success) {

                    if (response.field_id != "") {
                        $('#' + response.field_id).focus().addClass('is-invalid');
                    }
                    $('#divResultReopen').html(response.message);
                } else {
                    $('#modalReopenTicket').modal('hide');
                    location.reload();
                }
            });
            return false;
        }


        function requestFeedbackModal() {
            $('#modalRequestFeedback').modal();
            $('#requestFeedbackButton').html('<a class="btn btn-primary" onclick="requestFeedback()"><?= trans('REQUEST_FEEDBACK_BT'); ?></a>');
        }

        function requestFeedback() {

            let numero = $('#ticketNumber').val();
            $(document).ajaxStart(function() {
                $(".loading").show();
            });
            $(document).ajaxStop(function() {
                $(".loading").hide();
            });
            $.ajax({
                url: 'request_feedback.php',
                method: 'POST',
                dataType: 'json',
                data: {
                    'numero': numero,
                    'entry': $('#entryRequestFeedback').val(),
                    'status': $('#statusRequestFeedback').val(),
                    'csrf': $('#csrf').val(),
                    'csrf_session_key': $('#csrf_session_key').val()
                },
            }).done(function(response) {
                if (!response.success) {
                    if (response.field_id != "") {
                        $('#' + response.field_id).focus().addClass('is-invalid');
                    }
                    $('#divResultRequestFeedback').html(response.message);
                } else {
                    $('#divResultRequestFeedback').html('');
                    $('#modalRequestFeedback').modal('hide');
                    location.reload();
                }
            });
            return false;
        }



        function doAuthorization(id) {
            $('#modalAuthorization').modal();
            $('#authorizationButton').html('<a class="btn btn-primary" onclick="sendAuthorization(' + id + ')"><?= trans('BT_OK'); ?></a>');
        }

        function sendAuthorization (numero){
            
            var authorized = ($('#authorized').is(':checked') ? true : false);

            var loading = $(".loading");
            $(document).ajaxStart(function() {
                loading.show();
            });
            $(document).ajaxStop(function() {
                loading.hide();
            });

            $.ajax({
                url: 'do_cost_authorization.php',
                method: 'POST',
                dataType: 'json',
                data: {
                    'ticket': numero,
                    'authorized': authorized,
                    'authorization_entry': $('#authorization_entry').val(),
                },
            }).done(function(response) {
                if (!response.success) {
                    if (response.field_id != "") {
                        $('#' + response.field_id).focus().addClass('is-invalid');
                    }
                    $('#divResultAuthorization').html(response.message);
                } else {
                    $('#modalAuthorization').modal('hide');
                    location.reload();
                }
            });
            return false;
        }
        
        function requestAuthorization(id) {
            $('#modalRequestAuthorization').modal();
            $('#requestAuthorizationButton').html('<a class="btn btn-primary" onclick="sendRequest(' + id + ')"><?= trans('BT_OK'); ?></a>');
        }

        function sendRequest (numero){

            var loading = $(".loading");
            $(document).ajaxStart(function() {
                loading.show();
            });
            $(document).ajaxStop(function() {
                loading.hide();
            });

            $.ajax({
                url: 'request_cost_authorization.php',
                method: 'POST',
                dataType: 'json',
                data: {
                    'ticket': numero,
                    'request_authorization_entry': $('#request_authorization_entry').val(),
                },
            }).done(function(response) {
                if (!response.success) {
                    if (response.field_id != "") {
                        $('#' + response.field_id).focus().addClass('is-invalid');
                    }
                    $('#divResultRequestAuthorization').html(response.message);
                } else {
                    $('#modalRequestAuthorization').modal('hide');
                    location.reload();
                }
            });
            return false;
        }



        function openTicketCostModal(id) {
            $('#modalSetTicketCost').modal();
            $('#setTicketCostModalButton').html('<a class="btn btn-primary" onclick="setTicketCost(' + id + ')"><?= trans('BT_OK'); ?></a>');
        }

        function setTicketCost (numero){
            
            var loading = $(".loading");
            $(document).ajaxStart(function() {
                loading.show();
            });
            $(document).ajaxStop(function() {
                loading.hide();
            });

            $.ajax({
                url: 'ticket_cost_process.php',
                method: 'POST',
                dataType: 'json',
                data: {
                    'ticket': numero,
                    'ticket_cost': $('#ticket_cost').val(),
                    'set_cost_entry': $('#set_cost_entry').val(),
                },
            }).done(function(response) {
                if (!response.success) {
                    if (response.field_id != "") {
                        $('#' + response.field_id).focus().addClass('is-invalid');
                    }
                    $('#divResultSetCost').html(response.message);
                } else {
                    $('#modalSetTicketCost').modal('hide');
                    location.reload();
                }
            });
            return false;
        }


        function approvingTicket(id) {
            $('#modalValidate').modal();
            $('#confirmApproved').html('<a class="btn btn-primary" onclick="setApproved(' + id + ')"><?= trans('BT_OK'); ?></a>');
        }

        function setApproved (numero){
            var approved = ($('#approved').is(':checked') ? true : false);
            
            var loading = $(".loading");
            $(document).ajaxStart(function() {
                loading.show();
            });
            $(document).ajaxStop(function() {
                loading.hide();
            });

            $.ajax({
                url: 'ticket_approval_process.php',
                method: 'POST',
                dataType: 'json',
                data: {
                    'numero': numero,
                    'approved': approved,
                    'rating_great': $('#rating_great').is(':checked'),
                    'rating_good': $('#rating_good').is(':checked'),
                    'rating_regular': $('#rating_regular').is(':checked'),
                    'rating_bad': $('#rating_bad').is(':checked'),
                    'service_done_comment': $('#service_done_comment').val(),
                },
            }).done(function(response) {
                if (!response.success) {
                    if (response.field_id != "") {
                        $('#' + response.field_id).focus().addClass('is-invalid');
                    }
                    $('#divResultValidate').html(response.message);
                } else {
                    $('#modalValidate').modal('hide');
                    location.reload();
                }
            });
            return false;
        }



        $('.add_button_resources').on('click', function() {
			loadNewResourceField();
		});

        // Delegate events
        $('.new_resources_row, .old_resources_row').on('click', '.remove_button_resource', function(e) {
            dataRandom = $(this).attr('data-random');
            $("."+dataRandom).remove();
            updateSummary();
        });

        $('#resource').on('change', function() {
            loadResourcePrice($(this).attr('id'));
            updateRowPrice();
        });

        $('#amount').on('change', function(){
            updateRowPrice();
        });


        function loadResourcePrice(typeId, random = '') {
			var loading = $(".loading");
			$(document).ajaxStart(function() {
				loading.show();
			});
			$(document).ajaxStop(function() {
				loading.hide();
			});

			$.ajax({
				url: '../../ocomon/geral/get_model_price.php',
				method: 'POST',
				dataType: 'json',
				data: {
					modelId: $('#'+typeId).find("option:selected").data('model'),
				},
			}).done(function(data) {

				let unitary_priceId = 'unitary_price' + random;
				$('#'+unitary_priceId).empty();
                $('#'+unitary_priceId).val(data.comp_valor ?? 0);

                let amountId =  'amount' + random;
                let totalPriceId = 'row_price' + random;

                let totalPrice = ($('#'+amountId).val() * data.comp_valor);
                $('#'+totalPriceId).val(totalPrice);

                updateRowPrice(random);

			});
		}



        function addResource(id) {
            $('#modalResource').modal();

            // $('#confirmResource').html('<a class="btn btn-primary" onclick="addResourceProcess(' + id + ')"><?= trans('BT_ADD_RESOURCE'); ?></a>');
        }     
        
        function addResourceProcess(numero) {
            var loading = $(".loading");
            $(document).ajaxStart(function() {
                loading.show();
            });
            $(document).ajaxStop(function() {
                loading.hide();
            });

            $.ajax({
                url: './add_resource_process.php',
                method: 'POST',
                dataType: 'json',
                data: $('#form_resources').serialize(),
            }).done(function(response) {
                if (!response.success) {

                    if (response.field_id != "") {
                        $('#' + response.field_id).focus().addClass('is-invalid');
                    }
                    $('#divResultResource').html(response.message);
                } else {
                    $('#modalResource').modal('hide');
                    location.reload();
                }
            });
            return false;
        }
        

        function scheduleTicket(id) {
            $('#modalSchedule').modal();
            $('#j_param_id').html(id);

            $('#confirmSchedule').html('<a class="btn btn-primary" onclick="getScheduleData(' + id + ')"><?= trans('TO_SCHEDULE'); ?></a>');
        }

        function getScheduleData(numero) {
            if ($('#idMailToArea').length > 0) {
                var sendEmailToArea = ($('#idMailToArea').is(':checked') ? true : false);
            } else {
                var sendEmailToArea = false;
            }

            if ($('#idMailToUser').length > 0) {
                var sendEmailToUser = ($('#idMailToUser').is(':checked') ? true : false);
            } else {
                var sendEmailToUser = false;
            }

            if ($('#mailWorkers').length > 0) {
                var sendEmailToWorkers = ($('#mailWorkers').is(':checked') ? true : false);
            } else {
                var sendEmailToWorkers = false;
            }

            var loading = $(".loading");
            $(document).ajaxStart(function() {
                loading.show();
            });
            $(document).ajaxStop(function() {
                loading.hide();
            });

            $.ajax({
                url: 'schedule_ticket.php',
                method: 'POST',
                dataType: 'json',
                data: {
                    'numero': numero,
                    'scheduleDate': $('#idDate_schedule').val(),
                    'entry_schedule': $('#entry_schedule').val(),
                    'first_response': $('#first_response').is(':checked'),
                    'main_worker': $('#main_worker').val(),
                    'aux_worker': $('#aux_worker').val(),
                    'sendEmailToArea': sendEmailToArea,
                    'sendEmailToUser': sendEmailToUser,
                    'sendEmailToWorkers': sendEmailToWorkers
                },
            }).done(function(response) {
                if (!response.success) {
                    if (response.field_id != "") {
                        $('#' + response.field_id).focus().addClass('is-invalid');
                    }
                    $('#divResultSchedule').html(response.message);
                } else {
                    $('#modalSchedule').modal('hide');
                    location.reload();
                }
            });
            return false;
        }

        function new_submit() {
            var obs = $.initialize("#bt_submit", function() {

                $('#bt_submit').on('click', function(e) {
                    e.preventDefault();
                    if (!$('#add_comment').val()) {
                        $('#add_comment').focus().addClass('is-invalid');
                    } else {
                        $('#idLoad').show();

                        /* Quero o form #form_comment */
                        var form = $('form[name="form_comment"]').get(0);

                        $("#bt_submit").prop("disabled", true);

                        $.ajax({
                            url: './insert_comment.php',
                            method: 'POST',
                            // data: $('#form').serialize(),
                            data: new FormData(form),
                            // dataType: 'json',

                            cache: false,
                            processData: false,
                            contentType: false,
                        }).done(function(response) {
                            // console.log(response);
                            location.reload();
                        });
                    }
                });
            }); /* , { target: document.getElementById('sidebar') } */
        }

        function showEmailDetails(cod) {
            $.ajax({
                url: 'showEmailDetails.php',
                method: 'POST',
                data: {
                    'cod': cod
                },
                dataType: 'json',

            }).done(function(data) {

                $('#modal_title').html('<b><?= trans('SENT_DATE'); ?>:</b> ' + formatDateToBR(data.mhist_date));
                $('#para').html('<b><?= trans('MAIL_FIELD_TO'); ?>:</b> ' + data.mhist_address);
                $('#copia').html('<b><?= trans('MAIL_FIELD_CC'); ?>:</b> ' + data.mhist_address_cc);
                $('#subject').html('<b><?= trans('SUBJECT'); ?>:</b> ' + data.mhist_subject);

                var bodyMessage = data.mhist_body;
                bodyMessage = bodyMessage.replace(new RegExp('\r?\n', 'g'), '<br />');

                $('#mensagem').html('<b><?= trans('MAIL_BODY_CONTENT'); ?>:</b><br/>' + bodyMessage);
                $('#modalEmails').modal();
            }).fail(function() {
                $('#divError').html('<p class="text-danger text-center"><?= trans('FETCH_ERROR'); ?></p>');
            });
            return false;
        }

        function goToTicketDetails() {
            let url = ($('#eventTicketUrl').val() ?? '');
            if (url != '') {
                url = new URL(url, window.location.href);
                window.open(url.href, '_blank','left=100,dependent=yes,width=900,height=600,scrollbars=yes,status=no,resizable=yes');
            }
        }


        function showSlaDetails(cod, event) {
            $.ajax({
                url: 'getTicketSlaInfo.php',
                method: 'POST',
                data: {
                    'numero': cod,
                    'event': event
                },
                dataType: 'json',

            }).done(function(data) {

                if (data.event == 'onclick' || data.event == '') {
                    $('#idResposta').html(data.sla_resposta + '&nbsp;<span class="badge badge-secondary p-2 mb-2">' + data.sla_resposta_in_hours + '</span>');
                    $('#idRespostaLocal').html('<i class="fas fa-door-closed fa-lg"></i>&nbsp' + data.setor);
                    $('#idSolucao').html(data.sla_solucao + '&nbsp;<span class="badge badge-secondary p-2">' + data.sla_solucao_in_hours + '</span>');
                    $('#idSolucaoProblema').html('<i class="fas fa-exclamation-circle fa-lg"></i>&nbsp' + data.problema);
                    $('#idResponseTime').html(data.response_time);
                    $('#idFilterTime').html(data.filter_time);
                    $('#idServiceTime').html('<span class="text-secondary"><i class="fas fa-clock fa-lg"></i></span>&nbsp;' + data.solution_from_response_time);
                    $('#idAbsResponseTime').html(data.abs_response_time);
                    $('#idAbsSolutionTime').html(data.abs_solution_time);
                    $('#idAbsServiceTime').html('<span class="text-secondary"><i class="fas fa-clock fa-lg"></i></span>&nbsp;' + data.abs_service_time);
                    // $('#idLeds').html(data.slas_leds);
                    $('#modalSla').modal();
                } else 
                if (data.event == 'onload') {
                    /* Na tela de detalhes */
                    if ($('#totalAbsServiceTime').length > 0) {
                        // $('#totalFilteredTime').html(data.solution_from_response_time);
                        $('#totalAbsServiceTime').html(data.abs_service_time);
                    }
                }
            }).fail(function() {
                $('#divError').html('<p class="text-danger text-center"><?= trans('FETCH_ERROR'); ?></p>');
            });
            return false;
        }

        function showStages(cod) {
            $.ajax({
                url: 'getTicketStages.php',
                method: 'POST',
                data: {
                    'numero': cod
                },
                dataType: 'json',

            }).done(function(data) {

                $('.classDynRow').remove();
                for (var i in data.stages) {

                    let fieldHTML = '<div class="col-3 classDynRow ">' + data.stages[i].status + '</div><div class="col-3 classDynRow">' + data.stages[i].date_start + '</div><div class="col-3 classDynRow">' + data.stages[i].absolute_time + '</div><div class="col-3 classDynRow">' + data.stages[i].filtered_time + '</div><div class="w-100 classDynRow"></div>';
                    
                    $(idStages).append(fieldHTML);
                }

                if (data.treaters && data.treaters.length > 0) {

                    let treatersContent = '<div class="row p-3 classDynRow"><div class="col"><p class="font-weight-bold"><?= trans('TIME_IN_DIRECT_QUEUE'); ?>:</p></div></div><div class="w-100"></div>';

                    treatersContent += '<div class="row header px-3 bold classDynRow"><div class="col-4"><?= trans('WORKER'); ?></div><div class="col-4"><?= trans('CARDS_ABSOLUTE_TIME'); ?></div><div class="col-4"><?= trans('CARDS_FILTERED_TIME'); ?></div></div>';

                    $('#idTreaters').append(treatersContent);

                    for (var i in data.treaters) {

                        $('#idTreaters').append('<div class="row p-3 classDynRow"><div class="col-4">' + data.treaters[i].nome + '</div><div class="col-4">' + data[data.treaters[i].user_id].absolutetime + '</div><div class="col-4">' + data[data.treaters[i].user_id].fulltime + '</div></div> ' );
                    }
                }
                $('#modalStages').modal();
            }).fail(function() {
                $('#divError').html('<p class="text-danger text-center"><?= trans('FETCH_ERROR'); ?></p>');
            });
            return false;
        }



        function loadWorkers() {
			/* Exibir os usuários do tipo funcionário */
			if ($('#main_worker').length > 0) {

				var loading = $(".loading");
				$(document).ajaxStart(function() {
					loading.show();
				});
				$(document).ajaxStop(function() {
					loading.hide();
				});

				$.ajax({
					url: './get_workers_list.php',
					method: 'POST',
					dataType: 'json',
					data: {
						// main_work_setted: 3,
                        area: $('#area_cod').val(),
					},
				}).done(function(response) {
					$('#main_worker').empty().append('<option value=""><?= trans('MAIN_WORKER'); ?></option>');
					for (var i in response) {
						var option = '<option value="' + response[i].user_id + '">' + response[i].nome + '</option>';
						$('#main_worker').append(option);
					}

					$('#main_worker').selectpicker('refresh');
                    
                    /* Traz selecionado o funcionário responsável */
                    if ($('#has_main_worker').val() != '') {
                        $('#main_worker').selectpicker('val', $('#has_main_worker').val());
                        $('#main_worker').prop('disabled', true).selectpicker('refresh');
                    }

                    $('#worker-calendar').selectpicker('refresh').selectpicker('val', $('#main_worker').val());
				});
			}
		}

        function loadAuxWorkers(selected) {
			/* Exibir os usuário do tipo funcionário que não são responsáveis pelo chamado */
			if ($('#aux_worker').length > 0) {

				var loading = $(".loading");
				$(document).ajaxStart(function() {
					loading.show();
				});
				$(document).ajaxStop(function() {
					loading.hide();
				});

				$.ajax({
					url: './get_workers_list.php',
					method: 'POST',
					dataType: 'json',
					data: {
						main_work_setted: $('#main_worker').val(),
                        area: $('#area_cod').val(),
                        // ticket: $('#ticket').val(),
					},
				}).done(function(response) {
					
                    $('#aux_worker').empty();
					for (var i in response) {
						var option = '<option value="' + response[i].user_id + '">' + response[i].nome + '</option>';
						$('#aux_worker').append(option);
					}
					$('#aux_worker').selectpicker('refresh');
                        
                    /* Seleciona os funcionarios */
                    if (selected != '') {
                        $('#aux_worker').selectpicker('val', selected);
                    }
				});
			}
		}

        function controlAuxWorkersSelect() {
            let main_worker = $('#main_worker').val();
            let auxWorkersSelected = JSON.parse('<?= $selectAuxWorkersJs; ?>');
            
            if (main_worker != '') {
                $('#aux_worker').prop('disabled', false);
                loadAuxWorkers(auxWorkersSelected);
            } else {
                $('#aux_worker').prop('disabled', true);
                $('#aux_worker').selectpicker('refresh').selectpicker('val', auxWorkersSelected);
            }
        }

        function loadWorkersToCalendar(selected_worker) {
			/* Exibir os usuários do tipo funcionário */

            if (selected_worker == '') {
                selected_worker = $('#main_worker').val();
            }

			if ($('#idLoadCalendar').length > 0) {

				var loading = $(".loading");
				$(document).ajaxStart(function() {
					loading.show();
				});
				$(document).ajaxStop(function() {
					loading.hide();
				});

				$.ajax({
					url: './get_workers_list.php',
					method: 'POST',
					dataType: 'json',
					data: {
						main_work_setted: 3,
                        area: $('#area_cod').val(),
					},
				}).done(function(response) {
					$('#worker-calendar').empty().append('<option value=""><?= trans('ALL'); ?></option>');
                    $('#worker-calendar').append('<option data-divider="true"></option>');
					var select = '';
                    for (var i in response) {
						
                        // var option = '<option style=" color: ' + response[i].bgcolor + ';" value="' + response[i].user_id + '">' + response[i].nome + '</option>';
                        var option = '<option data-content="<span class=\'badge px-2\' style=\'color: ' + response[i].bgcolor + '; background-color: ' + response[i].bgcolor + ' \'>0</span> ' + response[i].nome + '" value="' + response[i].user_id + '">' + response[i].user_id + '</option>';
                        
                        $('#worker-calendar').append(option);
					}

                    $('#worker-calendar').selectpicker('refresh').selectpicker('val', selected_worker);
				});
			}
		}


        function loadNewResourceField() {
            var loading = $(".loading");
            $(document).ajaxStart(function() {
                loading.show();
            });
            $(document).ajaxStop(function() {
                loading.hide();
            });

            $.ajax({
                url: './render_new_resource_fields.php',
                method: 'POST',
                data: {
                    // measure_type: $('#measure_type').val(),
                    random: Math.random().toString(16).substr(2, 8)
                },
                // dataType: 'json',
            }).done(function(data) {
                $('#new_resources_row').append(data);
            });
            return false;
		}


        function updateRowPrice (random = '') {
            let amountId = 'amount' + random;
            $('#' + amountId).on('change', function(){
                
                let row_price = $(this).val() * $('#unitary_price' + random).val();

                if (row_price != 'NaN') {
                    $('#row_price' + random).val(parseFloat(row_price).toFixed(2));
                } else {
                    $('#row_price' + random).val(0);
                }
                
                updateSummary();
            });
            updateSummary();
        }

        /* function updateSummary_old() {
            let row_price = 0;
            $('.row-price').each(function(){
                if (parseFloat($(this).val())) {
                    row_price += parseFloat($(this).val()).toFixed(2);
                }
            })
            $('#summary_rows_prices').val(row_price);
        } */

        function updateSummary(){
            
            if ($('#summary_rows_prices').length > 0) {
            
                var arr = document.querySelectorAll('.row-price');
                var total=0;
                arr.forEach(function(item){
                
                    if (parseFloat(item.value)) {
                        total += parseFloat(item.value);
                    } else {
                        item.value = 0;
                    }
                });
                // document.getElementById('summary_rows_prices').value = parseFloat(total).toFixed(2);
                document.getElementById('summary_rows_prices').value = formatMoney(total);
            }
        }


        function controlEmailOptions(){
            if ($('#has_main_worker').val() != '' || $('#main_worker').val() != '') {
                $('#mailWorkers').prop('disabled', false);
            } else {
                $('#mailWorkers').prop('checked', false).prop('disabled', true);
            }
        }

        function showModalCalendar(selected_worker) {
            loadWorkersToCalendar(selected_worker);
            $('#modalCalendar').modal();

            $('#modalCalendar').on('shown.bs.modal', function () {
                showCalendar('idLoadCalendar', {
                    worker_id: $('#main_worker').val(),
                    opened: false,
                    scheduled: true
                });
            });
        }


        function disableRating () {
            $('#options-to-rate').hide();
            $('#rating_great').prop('disabled', true).prop('checked', false);
            $('#rating_good').prop('disabled', true).prop('checked', false);
            $('#rating_regular').prop('disabled', true).prop('checked', false);
            $('#rating_bad').prop('disabled', true).prop('checked', false);
            $('#rating_title').text('<?= trans('YOU_CAN_RATE_THE_SERVICE_AFTER_DONE'); ?>');
            $('#service_done_comment').attr('placeholder', '<?= trans('DESCRIBE_HOW_YOUR_REQUEST_IS_NOT_DONE'); ?>');
            $('#msg-case-not-approved').removeClass('d-none');
        }
        function enableRating() {
            $('#options-to-rate').show();
            $('#rating_great').prop('disabled', false).prop('checked', true);
            $('#rating_good').prop('disabled', false);
            $('#rating_regular').prop('disabled', false);
            $('#rating_bad').prop('disabled', false);
            $('#rating_title').text('<?= trans('HOW_DO_YOU_RATE_THE_SERVICE'); ?>');
            $('#service_done_comment').attr('placeholder', '<?= trans('PLACEHOLDER_ASSENT'); ?>');
            $('#msg-case-not-approved').addClass('d-none');
        }

        function openTicketInfo(ticket) {
            if (!/^\d+$/.test(ticket)) {
                console.error("ID de ticket inválido.");
                return;
            }
            // Resolve o caminho relativo './ticket_show.php' com base na URL da página atual
            let url = new URL('./ticket_show.php', window.location.href);
            
            // O searchParams codifica automaticamente o valor
            url.searchParams.append('numero', ticket);

            $("#iframeTicketInfo").attr('src','');
            $("#iframeTicketInfo").attr('src', url.href);
            $('#modal').modal();
        }

        function dateToBR_old(date) {
            var date = new Date(date);

            var year = date.getFullYear().toString();
            var month = (date.getMonth() + 101).toString().substring(1);
            var day = (date.getDate() + 100).toString().substring(1);
            var hour = ('0' + date.getHours()).slice(-2);
            var minute = ('0' + date.getMinutes()).slice(-2);
            var second = ('0' + date.getSeconds()).slice(-2);
            return day + '/' + month + '/' + year + ' ' + hour + ':' + minute + ':' + second;
        }


        function formatDateToBR(date) {

            let datepart = date.split(' ')[0];
            let timepart = date.split(' ')[1];
            
            let d = datepart.split('-')[2];
            let m = datepart.split('-')[1];
            let y = datepart.split('-')[0];

            return d + '/' + m + '/' + y + ' ' + timepart;
        }

        function formatMoney(n, c, d, t) {
            c = isNaN(c = Math.abs(c)) ? 2 : c, d = d == undefined ? "," : d, t = t == undefined ? "." : t, s = n < 0 ? "-" : "", i = parseInt(n = Math.abs(+n || 0).toFixed(c)) + "", j = (j = i.length) > 3 ? j % 3 : 0;
            return s + (j ? i.substr(0, j) + t : "") + i.substr(j).replace(/(\d{3})(?=\d)/g, "$1" + t) + (c ? d + Math.abs(n - i).toFixed(c).slice(2) : "");
        }

        function openProjectFullDetails(projectID) {

            if (!/^\d+$/.test(projectID)) {
                console.error("ID de projeto inválido.");
                return;
            }
            // Resolve o caminho relativo './project_details.php' com base na URL da página atual
            let url = new URL('./project_details.php', window.location.href);
            
            // O searchParams codifica automaticamente o valor
            url.searchParams.append('project_id', projectID);

            popup_alerta_wide(url.href);
        }


        function popup_alerta(pagina) { //Exibe uma janela popUP
            x = window.open(pagina, '_blank', 'dependent=yes,width=700,height=470,scrollbars=yes,statusbar=no,resizable=yes');
            x.moveTo(window.parent.screenX + 50, window.parent.screenY + 50);
            return false
        }

        function popup_alerta_mini(pagina) { //Exibe uma janela popUP
            x = window.open(pagina, '_blank', 'dependent=yes,width=400,height=250,scrollbars=yes,statusbar=no,resizable=yes');
            x.moveTo(100, 100);
            x.moveTo(window.parent.screenX + 50, window.parent.screenY + 50);
            return false
        }

        function popup(pagina) { //Exibe uma janela popUP
            x = window.open(pagina, 'popup', 'dependent=yes,width=400,height=200,scrollbars=yes,statusbar=no,resizable=yes');
            x.moveTo(window.parent.screenX + 100, window.parent.screenY + 100);
            return false
        }
    </script>

    <!-- Lembretes vinculados ao ticket -->
    <div class="modal fade" id="reminderModal" tabindex="-1" data-backdrop="static" role="dialog" aria-labelledby="reminderModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg" role="document">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="reminderModalLabel"><i class="fas fa-bookmark"></i> <?= trans('TICKET_REMINDERS'); ?></h5>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <div class="modal-body">
                    <div id="responseReminders"></div>
                    
                    <div id="reminderFormContainer" class="mb-4">
                        <h6 class="font-weight-bold"><?= trans('ADD_EDIT_REMINDER'); ?></h6>
                        <small class="form-text text-muted mb-2"><?= trans('HELPER_TICKET_REMINDERS_NOTIFICATION'); ?></small>
                        <form id="formReminder">
                            <input type="hidden" id="reminderId" name="reminder_id" value="">
                            <input type="hidden" id="ticketId" name="ticket_id" value="<?= $cod; ?>">
                            
                            <div class="form-row">
                                <div class="form-group col-md-3">
                                    <label for="reminderDate"><?= trans('REMINDER_DATE'); ?></label>
                                    <input type="text" class="form-control" id="reminderDate" name="reminder_date" required>
                                </div>
                                <div class="form-group col-md-9">
                                    <label for="reminderText"><?= trans('REMINDER_TEXT'); ?></label>
                                    <input type="text" class="form-control" id="reminderText" name="reminder_text" required maxlength="255" autocomplete="off">
                                </div>
                            </div>
                            <button type="submit" class="btn btn-primary btn-sm" id="btn_save_reminder" disabled><i class="fas fa-save"></i> <?= trans('SAVE_REMINDER'); ?></button>
                            <button type="button" class="btn btn-secondary btn-sm" id="btnCancelEdit" style="display:none;"><?= trans('BT_CANCEL'); ?></button>
                        </form>
                    </div>

                    <hr>

                    <h6><?= trans('MY_TICKET_REMINDERS'); ?></h6>
                    <div class="table-responsive">
                        <table class="table table-sm table-hover" id="remindersTable">
                            <thead>
                                <tr>
                                    <th><?= trans('DATE'); ?></th>
                                    <th><?= trans('REMINDER_TEXT'); ?></th>
                                    <th><?= trans('COL_STATUS'); ?></th>
                                    <th><?= trans('ACTIONS'); ?></th>
                                </tr>
                            </thead>
                            <tbody>
                                </tbody>
                        </table>
                    </div>

                </div>
            </div>
        </div>
    </div>


    <div class="modal fade" id="confirmDeleteReminderModal" tabindex="-1" role="dialog" aria-labelledby="confirmDeleteReminderModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-sm" role="document"> <div class="modal-content">
            <div class="modal-header bg-secondary text-white">
                <h6 class="modal-title" id="confirmDeleteReminderModalLabel"><i class="fas fa-exclamation-triangle"></i> <?= trans('DELETE_REMINDER'); ?></h6>
                <button type="button" class="close text-white" data-dismiss="modal" aria-label="Close">
                <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body text-center">
                <p class="mb-0"><?= trans('DELETE_REMINDER_CONFIRMATION'); ?></p>
                <small class="text-muted"><?= trans('CANT_UNDONE_ACTION'); ?></small>
            </div>
            <div class="modal-footer justify-content-center">
                <button type="button" class="btn btn-secondary btn-sm" data-dismiss="modal"><?= trans('BT_CANCEL'); ?></button>
                <button type="button" class="btn btn-danger btn-sm" id="btnConfirmDelete"><?= trans('REMOVE'); ?></button>
            </div>
            </div>
        </div>
    </div>

    <!-- Delegação de acesso -->
    <div class="modal fade" id="delegationModal" tabindex="-1" role="dialog" aria-labelledby="delegationModalLabel" aria-hidden="true">
        <div class="modal-dialog" role="document">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="delegationModalLabel">
                        <i class="fas fa-users-cog"></i> <?= trans('DELEGATE_TICKET_ACCESS'); ?>
                    </h5>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <div class="modal-body">
                    <div id="responseDelegate"></div>
                    <input type="hidden" id="currentTicketId" value="<?= $cod; ?>"> <div class="form-group">
                        <label for="eligibleUsersSelect"><?= trans('SELECT_ELIGIBLE_COAUTHORS'); ?>:</label>
                        <div class="input-group">
                            <select class="form-control" id="eligibleUsersSelect">
                                <option value=""><?= trans('LOADING'); ?></option>
                            </select>
                            <div class="input-group-append">
                                <button class="btn btn-primary" type="button" id="btnDelegateAccess">
                                    <i class="fas fa-plus"></i> <?= trans('ADD'); ?>
                                </button>
                            </div>
                        </div>
                        <small class="text-muted"><?= trans('HELPER_ELIGIBLE_COAUTHORS'); ?></small>
                    </div>

                    <hr>

                    <h6><?= trans('CURRENT_COAUTHORS') ?></h6>
                    <div class="table-responsive">
                        <table class="table table-sm table-striped" id="coAuthorsTable">
                            <thead>
                                <tr>
                                    <th><?= trans('COL_NAME') ?></th>
                                    <th class="text-right"><?= trans('ACTION') ?></th>
                                </tr>
                            </thead>
                            <tbody>
                                </tbody>
                        </table>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-dismiss="modal"><?= trans('BT_CLOSE') ?></button>
                </div>
            </div>
        </div>
    </div>

    <!-- Revocação de acesso -->
    <div class="modal fade" id="revokeConfirmModal" tabindex="-1" role="dialog" aria-labelledby="revokeConfirmModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-sm modal-dialog-centered" role="document">
            <div class="modal-content">
                <div class="modal-header bg-secondary text-white "><!-- border-0 pb-0 -->
                    <h5 class="modal-title" id="revokeConfirmModalLabel">
                        <i class="fas fa-exclamation-triangle text-warning"></i> <?= trans('TTL_CONFIRM_ACCESS_REVOKE'); ?>
                    </h5>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                        <span class="text-white" aria-hidden="true">&times;</span>
                    </button>
                </div>
                <div class="modal-body text-center pt-3 pb-4">
                    <?= trans('TEXT_CONFIRM_ACCESS_REVOKE'); ?>
                </div>
                <div class="modal-footer border-0 justify-content-center">
                    <button type="button" class="btn btn-secondary btn-sm" data-dismiss="modal"><?= trans('BT_CANCEL') ?></button>
                    <button type="button" class="btn btn-danger btn-sm" id="btnConfirmRevoke"><?= trans('BT_OK') ?></button>
                </div>
            </div>
        </div>
    </div>


</body>

</html>
