<?php /*                        Copyright 2026 Flávio Ribeiro

         This file is part of OCOMON.

         OCOMON is free software; you can redistribute it and/or modify
         it under the terms of the GNU General Public License as published by
         the Free Software Foundation; either version 2 of the License, or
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
require_once __DIR__ . "/" . "../../includes/functions/ticket_delegate_functions.php";

use includes\classes\ConnectPDO;

$conn = ConnectPDO::getInstance();

use includes\classes\AuthNew;
$auth = new AuthNew($_SESSION['s_logado'], $_SESSION['s_nivel'], 3, null, 'OR', 1);

$isAdmin = $_SESSION['s_nivel'] == 1;
$ticket = treatArrayKeyValue($_GET, 'numero', 'int');

if (empty($ticket)) {
    echo "<script>top.window.location = '../../index.php'</script>";
    exit;
}

$allowTicketsDelegation = getConfigValue($conn, 'ALLOW_TICKETS_DELEGATION') ?? 0;

$isDelegatedUser = ($_SESSION['s_nivel'] == 3 && isUserCoAuthorForTicket($conn, $_SESSION['s_uid'], $ticket) && $allowTicketsDelegation);

?>
<!DOCTYPE html>
<html lang="pt-BR">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" type="text/css" href="../../includes/css/estilos.css" />
    <link rel="stylesheet" type="text/css" href="../../includes/components/bootstrap/custom.css" />
    <link rel="stylesheet" type="text/css" href="../../includes/components/fontawesome/css/all.min.css" />
	<link rel="stylesheet" type="text/css" href="../../includes/css/estilos_custom.css" />

    <title><?= APP_NAME; ?>&nbsp;<?= VERSAO; ?></title>
    <style>
        #spanTktNumber {
            cursor: pointer;
        }
        hr.thick {
			border: 1px solid;
			border-radius: 5px;
		}
    </style>
</head>

<body>
    <div class="container">
        <div id="idLoad" class="loading" style="display:none"></div>
    </div>
    <div class="container-fluid">
        <?php

        if (!empty($ticket)) {


            $ticketData = getTicketData($conn, $ticket);

            $isRequester = $ticketData['aberto_por'] == $_SESSION['s_uid'];
            $managebleAreas = getManagedAreasByUser($conn, $_SESSION['s_uid']);
            $managebleAreas = array_column($managebleAreas, 'sis_id');
            
            $openerInfo = getOpenerInfo($conn, $ticket);
            $isAreaAdmin = in_array($openerInfo['AREA'], $managebleAreas);

            /* Controle para evitar acesso ao chamado por usuarios operadores que não fazem parte da area do chamado */
            if (!$isAdmin && !$isRequester && !$isAreaAdmin && !$isDelegatedUser) {
                $uareas = explode(',', $_SESSION['s_uareas']);
                if (!in_array($ticketData['sistema'], $uareas)) {
                    ?>
                        <p class="p-3 m-4 text-center"></p>
                    <?php
                    echo message('danger', 'Ooops!', '<hr />'.trans('MSG_TICKET_NOT_ALLOWED_TO_BE_VIEWED'), '', '', true);
                    exit;
                }
            }


            //CHECA SE O PRIMEIRO REGISTRO DE LOG JA EXISTE - SE NAO EXISTIR GRAVA O ESTADO ATUAL
            $mappedTicketData = mapTicketDataToLogPost($ticketData);
            $firstLog = recordLog($conn, $ticket, [], $mappedTicketData, 0, $ticketData['aberto_por'], true);

            $sql_log = "SELECT * FROM ocorrencias_log WHERE log_numero = :ticket ORDER BY log_id";
            $commit_log = $conn->prepare($sql_log);
            $commit_log->bindParam(':ticket', $ticket, \PDO::PARAM_INT);
            $commit_log->execute();
            $existe_log = $commit_log->rowCount();

            $tipoAtendimento = array();

            $log = array();
            $i = 0;

            if ($existe_log) {

                foreach ($commit_log->fetchall() as $row_log) {

                    $log[$i]['IDX_DATA'] = dateScreen($row_log['log_data']);

                    $sql = "SELECT nome FROM usuarios WHERE user_id = :user_id ";
                    $commit = $conn->prepare($sql);
                    $commit->bindParam(':user_id', $row_log['log_quem'], \PDO::PARAM_INT);
                    $commit->execute();
                    $row = $commit->fetch();

                    $log[$i]['IDX_QUEM'] = $row['nome'] ?? trans('AUTOMATIC_PROCESS');
                    $log[$i]['FLAGGED'] = 0;

                    if ($row_log['log_requester'] != "") {

                        $requester = getUserInfo($conn, $row_log['log_requester']);

                        $log[$i]['IDX_REQUESTER'] = $requester['nome'];
                        $log[$i]['FLAGGED'] = 1;
                    }



                    if ($row_log['log_cliente'] != "" && $row_log['log_cliente'] != "0" && $row_log['log_cliente'] != "-1") {

                        $client = getClients($conn, $row_log['log_cliente'])['nickname'];

                        $log[$i]['IDX_CLIENTE'] = $client;
                        $log[$i]['FLAGGED'] = 1;
                    }



                    if ($row_log['log_descricao'] != "") {

                        $description = trim($row_log['log_descricao']);
                        $description = toHtml(nl2br($description));
                        $description = getCleanHtmlText($description);

                        $log[$i]['IDX_DESCRICAO'] = $description;
                        $log[$i]['FLAGGED'] = 1;
                    }

                    if ($row_log['log_prioridade'] != "" && $row_log['log_prioridade'] != "0" && $row_log['log_prioridade'] != "-1") {

                        $sql = "SELECT pr_desc FROM prior_atend WHERE pr_cod = :pr_cod ";
                        $commit = $conn->prepare($sql);
                        $commit->bindParam(':pr_cod', $row_log['log_prioridade'], \PDO::PARAM_INT);
                        $commit->execute();
                        $row = $commit->fetch();

                        $log[$i]['IDX_PRIORIDADE'] = $row['pr_desc'];
                        $log[$i]['FLAGGED'] = 1;
                    }

                    if ($row_log['log_area'] != "" && $row_log['log_area'] != "0" && $row_log['log_area'] != "-1") {

                        $sql = "SELECT sistema FROM sistemas WHERE sis_id = :log_area ";
                        $commit = $conn->prepare($sql);
                        $commit->bindParam(':log_area', $row_log['log_area'], \PDO::PARAM_INT);
                        $commit->execute();
                        $row = $commit->fetch();

                        $log[$i]['IDX_AREA'] = $row['sistema'];
                        $log[$i]['FLAGGED'] = 1;
                    }

                    if ($row_log['log_problema'] != "" && $row_log['log_problema'] != "0" && $row_log['log_problema'] != "-1") {

                        $sql = "SELECT problema FROM problemas WHERE prob_id = :log_problema ";
                        $commit = $conn->prepare($sql);
                        $commit->bindParam(':log_problema', $row_log['log_problema'], \PDO::PARAM_INT);
                        $commit->execute();
                        $row = $commit->fetch();

                        $log[$i]['IDX_PROB'] = $row['problema'];
                        $log[$i]['FLAGGED'] = 1;
                    }


                    if ($row_log['log_unidade'] != "" && $row_log['log_unidade'] != "0" && $row_log['log_unidade'] != "-1") {

                        $sql = "SELECT inst_nome FROM instituicao WHERE inst_cod = :log_unidade ";
                        $commit = $conn->prepare($sql);
                        $commit->bindParam(':log_unidade', $row_log['log_unidade'], \PDO::PARAM_INT);
                        $commit->execute();
                        $row = $commit->fetch();

                        $log[$i]['IDX_UNIDADE'] = $row['inst_nome'];
                        $log[$i]['FLAGGED'] = 1;
                    }

                    if ($row_log['log_etiqueta'] != "") {
                        $log[$i]['IDX_ETIQUETA'] = $row_log['log_etiqueta'];
                        $log[$i]['FLAGGED'] = 1;
                    }

                    if ($row_log['log_contato'] != "") {
                        $log[$i]['IDX_CONTATO'] = $row_log['log_contato'];
                        $log[$i]['FLAGGED'] = 1;
                    }

                    if ($row_log['log_contato_email'] != "") {
                        $log[$i]['IDX_CONTATO_EMAIL'] = $row_log['log_contato_email'];
                        $log[$i]['FLAGGED'] = 1;
                    }

                    if ($row_log['log_telefone'] != "") {
                        $log[$i]['IDX_TELEFONE'] = $row_log['log_telefone'];
                        $log[$i]['FLAGGED'] = 1;
                    }


                    if ($row_log['log_departamento'] != "" && $row_log['log_departamento'] != "0" && $row_log['log_departamento'] != "-1") {

                        $sql = "SELECT local FROM localizacao WHERE loc_id = :log_departamento ";
                        $commit = $conn->prepare($sql);
                        $commit->bindParam(':log_departamento', $row_log['log_departamento'], \PDO::PARAM_INT);
                        $commit->execute();
                        $row = $commit->fetch();

                        $log[$i]['IDX_DEPARTMENT'] = $row['local'];
                        $log[$i]['FLAGGED'] = 1;
                    }

                    if ($row_log['log_responsavel'] != "") {

                        // $sql = "SELECT nome FROM usuarios WHERE user_id = '" . $row_log['log_responsavel'] . "'";
                        $sql = "SELECT nome FROM usuarios WHERE user_id = :log_responsavel ";
                        $commit = $conn->prepare($sql);
                        $commit->bindParam(':log_responsavel', $row_log['log_responsavel'], \PDO::PARAM_INT);
                        $commit->execute();
                        $row = $commit->fetch();

                        $log[$i]['IDX_RESPONSAVEL'] = $row['nome'];
                        $log[$i]['FLAGGED'] = 1;
                    }

                    if ($row_log['log_data_agendamento'] != "") {
                        $log[$i]['IDX_AGENDAMENTO'] = dateScreen($row_log['log_data_agendamento']);
                        $log[$i]['FLAGGED'] = 1;
                    }


                    if ($row_log['log_status'] != "") {

                        $sql = "SELECT `status` FROM status WHERE stat_id = :log_status ";
                        $commit = $conn->prepare($sql);
                        $commit->bindParam(':log_status', $row_log['log_status'], \PDO::PARAM_INT);
                        $commit->execute();
                        $row = $commit->fetch();

                        $log[$i]['IDX_STATUS'] = $row['status'];
                        $log[$i]['FLAGGED'] = 1;
                    }

                    if ($row_log['log_authorization_status'] != "" && $row_log['log_authorization_status'] != "-1") {
                    
                        $authorizationTypes = [
                            0 => trans('WITHOUT_DEFINITION'),
                            1 => trans('STATUS_WAITING_AUTHORIZATION'),
                            2 => trans('STATUS_AUTHORIZED'),
                            3 => trans('STATUS_REFUSED')
                        ];
                    
                        $log[$i]['IDX_AUTHORIZATION_STATUS'] = $authorizationTypes[$row_log['log_authorization_status']];
                        $log[$i]['FLAGGED'] = 1;
                    }
                    
                    if ($row_log['log_tipo_edicao'] != "") {

                        $log[$i]['IDX_OPERACAO'] = getOperationType($row_log['log_tipo_edicao']);
                        $log[$i]['FLAGGED'] = 1;
                    }
                    $i++;
                }
                ?>

                <h5 class="my-4" id="spanTktNumber" data-link="<?= $ticket; ?>"><i class="fas fa-file-signature text-secondary"></i>&nbsp;<?= trans('IDX_TICKET_LOGS'); ?>&nbsp;<span class="badge badge-secondary pt-2">N.º <?= $ticket; ?></span></h5> <!-- fa-exchange-alt  -->

                <div class="table-responsive">
                    <!-- <div class="card "> -->
                    <table class="table" width="100%">
                        <?php
                        $x = 0;
                        foreach ($log as $l) {
                            $j = 0;
                            $x++;

                            foreach ($l as $k => $valor) {

                                $CONT = count($l) - 1; //MENOS A QUANTIDADE DE INDICES QUE ESTOU OMITINDO - NO CASO, O INDICE = 'FLAGGED'

                                if ($l['FLAGGED'] == 1) {

                                    if ($k != "FLAGGED") {
                                        ?>
                                        <tr>
                                            <?php

                                            if ($j == 0) /* primeira iteração do registro */
                                                // print "<td class='table-secondary' rowspan='" . $CONT . "' width='15%'><p class='font-weight-bold'>" . trans('IDX_EDIT') . "&nbsp;" . $x . "</p></td>"; 
                                                print "<td rowspan='" . $CONT . "' width='20%'><h5 class='font-weight-bold'><span class='badge badge-secondary p-2'>" . ($k == 'IDX_DATA' ? $valor : '') . "</span></h5></td>"; 

                                            if ($k != 'IDX_DATA')
                                                print "<td class='font-weight-bold' width='20%'>" . trans($k) . "</td><td>" . $valor . "</td>";

                                            ?>
                                        </tr>
                                        <?php
                                        $j++;
                                    }
                                }
                            }
                            ?>
                            <tr class='table-borderless'>
                                <td colspan="3"><hr class="thick"></td>
                            </tr>
                        <?php
                        }
                        ?>
                    </table>
                </div>
                <div class="container-fluid">
                    <div class="row justify-content-end">
                        <div class="col-2"><button type="reset" class="btn btn-secondary btn-block" onClick="parent.history.back();"><?= trans('BT_RETURN'); ?></button></div>
                    </div>
				</div>
            <?php
            }
        }
        ?>
    </div>
    <script src="../../includes/javascript/funcoes-3.0.js"></script>
    <script src="../../includes/components/jquery/jquery.js"></script>
    <script src="../../includes/components/bootstrap/js/bootstrap.min.js"></script>
    <script>
        $(function() {
			$.ajaxSetup({
				headers: {
					'X-CSRF-Token': '<?= $_SESSION['csrf_token_ajax'] ?? '' ?>'
				}
			});
            $('#spanTktNumber').on('click', function() {
                var ticket = $(this).attr('data-link');

                if (!/^\d+$/.test(ticket)) {
                    console.error("Número de ticket inválido.");
                    return;
                }
                // Resolve o caminho relativo './ticket_show.php' com base na URL da página atual
                let url = new URL('./ticket_show.php', window.location.href);
                
                // O searchParams codifica automaticamente o valor
                url.searchParams.append('numero', ticket);

                location.href = url.href;
            });

        });
    </script>
</body>

</html>
