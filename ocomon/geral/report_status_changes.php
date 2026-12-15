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

use includes\classes\ConnectPDO;

$conn = ConnectPDO::getInstance();

use includes\classes\AuthNew;
$auth = new AuthNew($_SESSION['s_logado'], $_SESSION['s_nivel'], 2, null, 'OR', 1);

$_SESSION['s_page_ocomon'] = htmlspecialchars($_SERVER['PHP_SELF'], ENT_QUOTES, 'UTF-8');

$sess_client = (isset($_SESSION['s_rep_filters']['client']) ? $_SESSION['s_rep_filters']['client'] : '');
$sess_area = (isset($_SESSION['s_rep_filters']['area']) ? $_SESSION['s_rep_filters']['area'] : '-1');
$sess_d_ini = (isset($_SESSION['s_rep_filters']['d_ini']) ? $_SESSION['s_rep_filters']['d_ini'] : date('01/m/Y'));
$sess_d_fim = (isset($_SESSION['s_rep_filters']['d_fim']) ? $_SESSION['s_rep_filters']['d_fim'] : date('d/m/Y'));
$sess_state = (isset($_SESSION['s_rep_filters']['state']) ? $_SESSION['s_rep_filters']['state'] : 1);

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
$areaFilter = buildAreaFilter($data['area'], $userAreas, $isAdmin, "o", "sistema");
if (!$areaFilter['authorized']) {
    echo message('danger', 'Ooops!', trans('SOME_ERROR_DONT_PROCEED'), '');
    return false;
}
/* Atribui os resultados validados para a injeção na query final via PDO */
$filter_areas = $areaFilter['sql'];
$areasParams  = $areaFilter['params'];

$areasParamsToSelect = [];
$areasFilterToSelect = buildAreaFilter($data['area'], $userAreas, $isAdmin);
$filter_areas_to_select = $areasFilterToSelect['sql'];
$areasParamsToSelect  = $areasFilterToSelect['params'];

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
	<link rel="stylesheet" type="text/css" href="../../includes/components/datatables/datatables.min.css" />
	<link rel="stylesheet" type="text/css" href="../../includes/css/my_datatables.css" />
	<link rel="stylesheet" type="text/css" href="../../includes/css/estilos_custom.css" />

    <style>
        .chart-container {
            position: relative;
            /* height: 100%; */
            max-width: 100%;
            margin-left: 10px;
            margin-right: 10px;
        }
    </style>

    <title><?= APP_NAME; ?>&nbsp;<?= VERSAO; ?></title>
</head>

<body>
    
    <div class="container">
        <div id="idLoad" class="loading" style="display:none"></div>
    </div>


    <div class="container">
        <h5 class="my-4"><i class="fas fa-exchange-alt text-secondary"></i>&nbsp;<?= trans('REPORT_STATUS_CHANGES'); ?></h5>
        
        <div class="modal" id="modal" tabindex="-1" style="z-index:9001!important">
            <div class="modal-dialog modal-xl">
                <div class="modal-content">
                    <div id="divDetails" style="position:relative">
                        <iframe id="ticketInfo"  frameborder="0" style="position:absolute;top:0px;width:95%;height:100vh;"></iframe>
                    </div>
                </div>
            </div>
        </div>
        <input type="hidden" name="report-mainlogo" class="report-mainlogo" id="report-mainlogo"/>
        <input type="hidden" name="logo-base64" id="logo-base64"/>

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
                            $sql = "SELECT * FROM sistemas WHERE sis_atende = 1 {$filter_areas_to_select} AND sis_status NOT IN (0) ORDER BY sistema";
                            $resultado = $conn->prepare($sql);
                            $resultado->execute($areasParamsToSelect);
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

            $query = "SELECT 
                        DISTINCT
                            o.numero,
                            a.sistema,
                            ts.date_start,
                            st.status,
                            ass.assentamento,
                            u.nome as autor
                        FROM 
                            ocorrencias o,
                            sistemas a,
                            tickets_stages ts,
                            status st ,
                            assentamentos ass,
                            usuarios u
                        WHERE 
                            o.numero = ts.ticket AND
                            o.sistema = a.sis_id AND
                            ts.status_id = st.stat_id AND
                            st.stat_ignored <> 1 AND 
                            ass.ocorrencia = ts.ticket AND
                            (
                                ass.created_at = ts.date_start OR 
                                ass.created_at = DATE_SUB(ts.date_start, INTERVAL 1 SECOND) OR
                                ass.created_at = DATE_ADD(ts.date_start, INTERVAL 1 SECOND)  
                            ) AND
                            u.user_id = ass.responsavel  
                            {$clientFilter}
                            {$filter_areas}
                            {$sqlDateContext[$data['context']]}
                            ";
            $query .= " ORDER BY 
                        ts.ticket, ass.created_at ";

            $blockParams = array_merge($clientParams, $areasParams, $dateContextParams[$data['context']]);
                    
            try {
                $resultado = $conn->prepare($query);
                $resultado->execute($blockParams);
                $linhas = $resultado->rowCount();
            } catch (Exception $e) {
                logDatabaseError($e, __METHOD__);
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

                        <div class="table-responsive">
                            
                            <!-- <table class="table table-striped table-bordered"> -->
                            <div class="display-buttons"></div>
            				<table id="table_lists" class="stripe hover order-column row-border" border="0" cellspacing="0" width="100%">
                                <!-- table-hover -->
                                <caption id="table_caption"><?= $caption; ?><span class="px-2 new_search" style="float:right" id="new_search"><?= trans('NEW_SEARCH'); ?></span></caption>
                                <thead>
                                    <tr class="header table-borderless">
                                        <td class="line"><?= trans('NUMBER_ABBREVIATE'); ?></td>
                                        <td class="line"><?= trans('SERVICE_AREA'); ?></td>
                                        <td class="line"><?= trans('DATE'); ?></td>
                                        <td class="line"><?= trans('COL_STATUS'); ?></td>
                                        <td class="line"><?= trans('TICKET_ENTRY'); ?></td>
                                        <td class="line"><?= trans('AUTHOR'); ?></td>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php
                                    $data = [];
                                    foreach ($resultado->fetchall() as $row) {
                                        $data[] = $row;
                                        /* onClick="openTicketInfo('<?= $row['numero']; ?>')" */
                                    ?>
                                        <tr>
                                            <td class="line pointer ticket-info" data-ticket="<?= $row['numero']; ?>" ><?= $row['numero']; ?></td>
                                            <td class="line"><?= $row['sistema']; ?></td>
                                            <td class="line"><?= dateScreen($row['date_start']); ?></td>
                                            <td class="line"><?= $row['status']; ?></td>
                                            <td class="line"><?= $row['assentamento']; ?></td>
                                            <td class="line"><?= $row['autor']; ?></td>
                                        </tr>
                                    <?php
                                    }
                                    ?>
                                </tbody>
                            </table>
                            <div id="print-info" class="d-none">&nbsp;</div>
                            <div class="container-fluid">
                                <div id="divResult"></div>
                            </div>
                        </div>
                        <div class="chart-container">
                            <canvas id="canvasChart1"></canvas>
                        </div>
                        <?php
        }
        ?>
    </div>
    <script src="../../includes/javascript/funcoes-3.0.js"></script>
    <script src="../../includes/components/jquery/jquery.js"></script>
    <script src="../../includes/components/jquery/datetimepicker/build/jquery.datetimepicker.full.min.js"></script>
    <script src="../../includes/components/bootstrap/js/bootstrap.bundle.js"></script>
	<script type="text/javascript" charset="utf8" src="../../includes/components/datatables/datatables.js"></script>
    <script src="../../includes/components/bootstrap-select/dist/js/bootstrap-select.min.js"></script>
    <script type='text/javascript'>
        $(function() {
            $.ajaxSetup({
                headers: {
                    'X-CSRF-Token': '<?= $_SESSION['csrf_token_ajax'] ?? '' ?>'
                }
            });
            
            //ticket-info
            $(document).on('click', '.ticket-info', function() {
                var ticket = $(this).data('ticket');

                if (!/^\d+$/.test(ticket)) {
                    console.error("Chamado inválido.");
                    return;
                }
                openTicketInfo(ticket);
            });

            
            if ($('#table_lists').length > 0) {

                setLogoSrc();

                var table = $('#table_lists').DataTable({
                    language: <?= file_get_contents('../../includes/components/datatables/datatables.pt-br.json'); ?>,
                    paging: true,
                    deferRender: true,
                    "pageLength": 50,
                });


                new $.fn.dataTable.Buttons(table, {

                    buttons: [
                        {
                            extend: 'print',
                            text: '<?= trans('SMART_BUTTON_PRINT', '', 1) ?>',
                            title: '<?= trans('REPORT_STATUS_CHANGES', '', 1) ?>',
                            message: $('#print-info').html(),
                            autoPrint: true,

                            customize: function(win) {
                                $(win.document.body).find('table').addClass('display').css('font-size', '10px');
                                $(win.document.body).find('tr:nth-child(odd) td').each(function(index) {
                                    $(this).css('background-color', '#f9f9f9');
                                });
                                $(win.document.body).find('h1').css('text-align', 'center');
                            },
                            exportOptions: {
                                columns: ':visible'
                            },
                        },
                        {
                            extend: 'copyHtml5',
                            text: '<?= trans('SMART_BUTTON_COPY', '', 1) ?>',
                            exportOptions: {
                                columns: ':visible'
                            }
                        },
                        {
                            extend: 'excel',
                            text: "Excel",
                            exportOptions: {
                                columns: ':visible'
                            },
                            filename: '<?= trans('REPORT_STATUS_CHANGES', '', 1); ?>-<?= date('d-m-Y-H:i:s'); ?>',
                        },
                        {
                            extend: 'csvHtml5',
                            text: "CSV",
                            exportOptions: {
                                columns: ':visible'
                            },

                            filename: '<?= trans('REPORT_STATUS_CHANGES', '', 1); ?>-<?= date('d-m-Y-H:i:s'); ?>',
                        },
                        {
                            extend: 'pdfHtml5',
                            text: "PDF",

                            exportOptions: {
                                columns: ':visible',
                            },
                            title: '<?= trans('REPORT_STATUS_CHANGES', '', 1); ?>',
                            filename: '<?= trans('REPORT_STATUS_CHANGES', '', 1); ?>-<?= date('d-m-Y-H:i:s'); ?>',
                            // orientation: 'landscape',
                            orientation: 'portrait',
                            pageSize: 'A4',

                            customize: function(doc) {
                                var captions = $('#table_caption').text()
                                var rdoc = doc;
                                
                                // var rcout = doc.content[doc.content.length - 1].table.body.length - 1;
                                // doc.content.splice(0, 1);
                                
                                // console.log(doc.content)
                                var rcout = doc.content[1].table.body.length - 1;
                                doc.content.splice(0, 1);
                                var now = new Date();
                                var jsDate = now.getDate() + '/' + (now.getMonth() + 1) + '/' + now.getFullYear() + ' ' + now.getHours() + ':' + now.getMinutes() + ':' + now.getSeconds();
                                doc.pageMargins = [30, 70, 30, 30];
                                doc.defaultStyle.fontSize = 8;
                                doc.styles.tableHeader.fontSize = 9;

                                doc['header'] = (function(page, pages) {
                                    return {
                                        columns: [
                                            {
                                                margin: [20, 10, 0, 0],
                                                image: getLogoSrc(),
                                                width: getLogoWidth()
                                            } ,
                                            {
                                                table: {
                                                    widths: ['100%'],
                                                    headerRows: 0,
                                                    body: [
                                                        [{
                                                            text: '<?= trans('REPORT_STATUS_CHANGES', '', 1); ?>',
                                                            alignment: 'center',
                                                            
                                                            fontSize: 14,
                                                            bold: true,
                                                            margin: [0, 20, 0, 0]
                                                            
                                                        }],
                                                    ]
                                                },
                                                layout: 'noBorders',
                                                margin: 10,
                                            }
                                        ],
                                    }
                                });

                                doc['footer'] = (function(page, pages) {
                                    return {
                                        columns: [{
                                                alignment: 'left',
                                                text: ['Criado em: ', {
                                                    text: jsDate.toString()
                                                }]
                                            },
                                            {
                                                alignment: 'center',
                                                text: 'Total ' + rcout.toString() + ' linhas'
                                            },
                                            {
                                                alignment: 'right',
                                                text: ['página ', {
                                                    text: page.toString()
                                                }, ' de ', {
                                                    text: pages.toString()
                                                }]
                                            }
                                        ],
                                        margin: 10
                                    }
                                });

                                var objLayout = {};
                                objLayout['hLineWidth'] = function(i) {
                                    return .8;
                                };
                                objLayout['vLineWidth'] = function(i) {
                                    return .5;
                                };
                                objLayout['hLineColor'] = function(i) {
                                    return '#aaa';
                                };
                                objLayout['vLineColor'] = function(i) {
                                    return '#aaa';
                                };
                                objLayout['paddingLeft'] = function(i) {
                                    return 5;
                                };
                                objLayout['paddingRight'] = function(i) {
                                    return 35;
                                };
                                // doc.content[doc.content.length - 1].layout = objLayout;
                                doc.content[1].layout = objLayout;
                            }
                        },
                    ]
                });

                table.buttons().container()
                .appendTo($('.display-buttons:eq(0)', table.table().container()));
                
            }
            
            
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
                // setLogoSrc();
                $('.loading').show();
            });

        });

        function openTicketInfo(ticket) {
            if (!/^\d+$/.test(ticket)) {
                console.error("ID de ticket inválido.");
                return;
            }
            // Resolve o caminho relativo './ticket_show.php' com base na URL da página atual
            let url = new URL('./ticket_show.php', window.location.href);
            
            // O searchParams codifica automaticamente o valor
            url.searchParams.append('numero', ticket);

            $("#ticketInfo").attr('src', '');
            $("#ticketInfo").attr('src', url.href);
            $('#modal').modal();
        }

        function getLogoSrc() {
            return $('#logo-base64').val() ?? '';
        }

        function setLogoSrc() {

            let logoName = $('#report-mainlogo').css('background-image');

            if (logoName == 'none') {
                return;
            }
            logoName = logoName.replace(/.*\s?url\([\'\"]?/, '').replace(/[\'\"]?\).*/, '')
            logoName = logoName.split('/').pop();

            $.ajax({
                url: './get_reports_logo.php',
                method: 'POST',
                data: {
                    'logo_name': logoName
                },
                dataType: 'json',
            }).done(function(data) {

                if (!data.success) {
                    return;
                }
                $('#logo-base64').val(data.logo);
            });
        }

        function getLogoWidth() {
            let logoWidth = $('#report-mainlogo').width() ?? 150;
            return logoWidth;
        }

    </script>
</body>

</html>