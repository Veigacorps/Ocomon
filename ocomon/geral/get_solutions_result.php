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

use includes\classes\ConnectPDO;

$conn = ConnectPDO::getInstance();

use includes\classes\AuthNew;
$auth = new AuthNew($_SESSION['s_logado'], $_SESSION['s_nivel'], 2, null, 'OR', 1);
$isAdmin = $_SESSION['s_nivel'] == 1;

$config = getConfig($conn);

$status_done = (int)$config['conf_status_done'];
$closured_status = ($status_done <> 4 ? '4,' . $status_done : 4);
$closuredStatusValues = (array_map('intval', explode(',', $closured_status)));
$closuredStatusValues = array_unique($closuredStatusValues);

$statusParams = $closuredStatusValues;
$closedStatusPlaceholders = createPlaceholders($closuredStatusValues);

$canceledStatus = 12;
$ignoredStatus = getIgnoredStatusIds($conn);
$ignoredStatus[] = $canceledStatus;
$ignoredStatusPlaceholders = createPlaceholders($ignoredStatus);



$post = $_POST;
$exception = "";
$data = [];
$raw_data = [];
$clean_data = [];
$fulltext_search = true;
$array_not_having = [];
$stringAgainst = "";
$againstParams = [];
$dateParams = [];
$sqlFilterDate = "";
$sqlStatus = "";
$sqlFilterOperator = "";
$operatorParams = [];
$includedTags = [];
$excludedTags = [];
$searchAgainst = [];
$hora_inicio = ' 00:00:00';
$hora_fim = ' 23:59:59';


$data['search_in_comments'] = (isset($post['search_in_comments']) && $post['search_in_comments'] == 'on' ? 1 : 0);
$data['search_in_progress_tickets'] = (isset($post['search_in_progress_tickets']) && $post['search_in_progress_tickets'] == 'on' ? 1 : 0);
$data['any_word'] = (isset($post['anyword']) && $post['anyword'] == 'on' ? 1 : 0);
$data['with_attachments'] = (isset($post['onlyImgs']) && $post['onlyImgs'] == 'on' ? 1 : 0);
$data['operator'] = treatArrayKeyValue($_POST, 'operador', 'int');

$d_ini = "";
$d_fim = "";
$data['startDate'] = treatArrayKeyValue($_POST, 'data_inicial');
$data['endDate'] = treatArrayKeyValue($_POST, 'data_final');

if ($data['startDate']) {

	if (!isValidDate($data['startDate'], 'd/m/Y')) {
		$data = [];
		$data['success'] = false; 
		$data['field_id'] = "data_inicial";
		$data['message'] = trans('BAD_FIELD_FORMAT');

		$data['message'] = message('warning', 'Ooops!', $data['message'], '', '');
		echo json_encode($data);
		return false;
	}
	$d_ini = $data['startDate'] . $hora_inicio;
	$d_ini = dateDB($d_ini);
    $dateParams[] = $d_ini;

	$sqlFilterDate .= " o.data_abertura >= ? AND ";
}

if ($data['endDate']) {

	if (!isValidDate($data['endDate'], 'd/m/Y')) {
		$data = [];
		$data['success'] = false; 
		$data['field_id'] = "data_final";
		$data['message'] = trans('BAD_FIELD_FORMAT');

		$data['message'] = message('warning', 'Ooops!', $data['message'], '', '');
		echo json_encode($data);
		return false;
	}
	$d_fim = $data['endDate'] . $hora_fim;
	$d_fim = dateDB($d_fim);
    $dateParams[] = $d_fim;

	$sqlFilterDate .= " o.data_abertura <= ? AND ";
}

if (!empty($d_ini) && !empty($d_fim) && $d_ini > $d_fim) {
    $data = [];
    $data['success'] = false; 
    $data['field_id'] = "data_inicial";
    $data['message'] = trans('MSG_COMPARE_DATE');

    $data['message'] = message('warning', 'Ooops!', $data['message'], '', '');
    echo json_encode($data);
    return false;
}


/**
* Áreas de atendimento
*/
$sqlFilterAreas = "";
$userAreas = explode(',', $_SESSION['s_uareas']);
$areasParams = [];
$areaFilter = buildAreaFilter(null, $userAreas, $isAdmin, "o", "sistema");
if (!$areaFilter['authorized']) {
    echo message('danger', 'Ooops!', trans('SOME_ERROR_DONT_PROCEED'), '');
    return false;
}
/* Atribui os resultados validados para a injeção na query final via PDO */
$sqlFilterAreas = $areaFilter['sql'];
$areasParams  = $areaFilter['params'];
/** Final do bloco referente às áreas de atendimento */


/* Status */
$sqlStatus = " AND o.status IN ({$closedStatusPlaceholders}) ";
if ($data['search_in_progress_tickets']) {
	$sqlStatus = " AND o.status NOT IN ({$ignoredStatusPlaceholders}) ";
	$statusParams = $ignoredStatus;
}

/* Operador */
if ($data['operator']) {
	$sqlFilterOperator = " AND u.user_id = ? ";
	$operatorParams[] = $data['operator'];
}

/* Termos de pesquisa */
$data['text_includes'] = treatArrayKeyValue($_POST, 'problema');
if (empty($data['text_includes'])) {
	echo message('warning','', trans('FILL_AT_LEAST_5_CHARS'), '');
	return false;
}

$data['includes'] = explode(' ', $data['text_includes']);
/* Descartar palavras com menos de 5 caracteres */
$data['includes'] = array_values(
    array_filter(
        $data['includes'],
        function ($value) {
            return strlen((string)$value) >= 5;
        }
    )
);
$data['includes'] = array_unique($data['includes']);

if (empty($data['includes'])) {
	echo message('warning','', trans('FILL_AT_LEAST_5_CHARS'), '');
	exit;
}

foreach ($data['includes'] as $include) {
	$cleanIncludes = str_replace('"', '', $include);
	$searchAgainst[] = (!$data['any_word'] ? '+"' . $cleanIncludes . '"' : $cleanIncludes);
}

$data['text_excludes'] = treatArrayKeyValue($_POST, 'not_having');

if ($data['text_excludes']) {
	$data['excludes'] = explode(' ', $data['text_excludes']);
	/* Descartar palavras com menos de 5 caracteres */
	$data['excludes'] = array_values(
		array_filter(
			$data['excludes'],
			function ($value) {
				return strlen((string)$value) >= 5;
			}
		)
	);

	$data['excludes'] = array_unique($data['excludes']);

	foreach ($data['excludes'] as $exclude) {
		$cleanExcludes = str_replace('"', '', $exclude);
		$searchAgainst[] = '-' . $cleanExcludes;
	}
}
$stringAgainst = implode(' ', $searchAgainst);
$againstParams[] = $stringAgainst;
$againstParams[] = $stringAgainst;
/* Final do bloco referente aos termos de pesquisa */

$highlight_words = implode("|", $data['includes']);

/* Pesquisa por anexos */
$selectImagens = "";
$fromImagens = "";
$whereImagens = "";
if ($data['with_attachments']) {
	$fromImagens = "imagens i, ";
	$whereImagens = " AND o.numero = i.img_oco ";
}

$sqlAgainst = "";
/** Pesquina nas tabelas ocorrencias e solucoes */
$sqlAgainst .= "MATCH (o.descricao) AGAINST (? IN BOOLEAN MODE) OR \n\t";
$sqlAgainst .= "MATCH (s.problema, s.solucao) AGAINST (? IN BOOLEAN MODE) \n\t";

/** Pesquina na tabela de assentamentos */
$selectAssentamentos = "";
$fromAssentamentos = "";
if ($data['search_in_comments']) {
	$selectAssentamentos = ", COALESCE(a.assentamento, '-') AS assentamento";
	$fromAssentamentos = "LEFT JOIN assentamentos a ON o.numero = a.ocorrencia";

	$againstParams[] = $stringAgainst;
	$sqlAgainst .= " OR MATCH (a.assentamento) AGAINST (? IN BOOLEAN MODE) \n";
}

$sqlBase = "SELECT 
		o.numero AS numero,
		o.descricao AS descricao,
		COALESCE(s.problema, '-') AS problema,
		COALESCE(s.solucao, '-') AS solucao,
		s.data AS data_fechamento,
		u.nome AS responsavel,
		ar.sistema AS area
		{$selectAssentamentos}
	FROM
		{$fromImagens}
		ocorrencias o 
		INNER JOIN sistemas ar ON o.sistema = ar.sis_id
		INNER JOIN usuarios u ON o.operador = u.user_id
		LEFT JOIN solucoes s ON o.numero = s.numero
		{$fromAssentamentos}
	WHERE
		{$sqlFilterDate}
		o.sistema = ar.sis_id 
		{$sqlFilterAreas} AND 
		u.user_id = o.operador
		{$sqlFilterOperator}
		{$whereImagens} AND
		(
			{$sqlAgainst}
		)
		{$sqlStatus}
	ORDER BY
		o.numero
	LIMIT 1000
";

$params = array_merge($areasParams, $operatorParams, $againstParams, $dateParams, $statusParams);

try {
	$res = $conn->prepare($sqlBase);
	$res->execute($params);
	
	foreach ($res->fetchAll() as $row) {
		$raw_data[] = $row;
	}
}
catch (\Exception $e) {
	// pdoDebug(DEBUG_MODE, $e, $sqlBase);
	logDatabaseError($e, __METHOD__);
	$data = [];
	$data['success'] = false;
	$data['message'] = trans('SOME_ERROR_DONT_PROCEED');
	echo message('danger', 'Ooops!', $data['message'], '');
	echo json_encode($data);
	return;
}

$clean_data = unique_multidim_array($raw_data, 'numero');
$total_result = count($clean_data);

if ($total_result > 0) {
	$message = trans('WERE_FOUND') . '&nbsp;<span class="bold">' . $total_result . '</span>&nbsp;' . trans('POSSIBLE_RECORDS_ACORDING_TO_CRITERIA');
	?>
	<div class="row">
		<div class="col-12">
			<?= message('success', '', $message, '', '', 1); ?>
		</div>
	</div>
	<table id="table_solutions" class="stripe hover order-column row-border" border="0" cellspacing="0" width="100%">
		<thead>
			<tr class="header">
				<th class='line'><?= trans('NUMBER_ABBREVIATE'); ?></th>
				<th class='line'><?= trans('AREA'); ?></th>
				<th class='line descricao'><?= trans('DESCRIPTION'); ?></th>
				<th class='line descricao_tech'><?= trans('TXT_DESC_TEC_PROB'); ?></th>
				<th class='line solucao'><?= trans('SOLUTION'); ?></th>
				<th class='line'><?= trans('OCO_RESP'); ?></th>
				<th class='line'><?= trans('DONE_DATE'); ?></th>
			</tr>
		</thead>
	<?php

	foreach ($clean_data as $row) {
		?>
			<tr>
				<td class="line"><span class="pointer" onClick="openTicketInfo('<?= $row['numero']; ?>')"><?= "<b>" . $row['numero'] . "</b>"; ?></span></td>
				<td class="line"><?= $row['area']; ?></td>
				<td class="line"><?= destaca($highlight_words, $row['descricao']); ?></td>
				<td class="line"><?= destaca($highlight_words, $row['problema']); ?></td>
				<td class="line"><?= destaca($highlight_words, $row['solucao']); ?></td>
				<td class="line"><?= $row['responsavel']; ?></td>
				<td class="line" data-sort="<?= $row['data_fechamento']; ?>"><?= dateScreen($row['data_fechamento']); ?></td>
			</tr>
		<?php
	}
	?>
		</table>
<?php
} else {
	?>
		<div class="row"> 
			<div class="col-12">
				<?= message('warning', 'Ooops!', trans('MSG_THIS_CONS_NOT_RESULT'), '', '', 1); ?>
			</div>
		</div>
	<?php
}
