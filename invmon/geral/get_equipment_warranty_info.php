<?php

/*                        Copyright 2026 Flávio Ribeiro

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
require_once __DIR__ . "/" . "../../includes/classes/ConnectPDO.php";

use includes\classes\ConnectPDO;

$conn = ConnectPDO::getInstance();

use includes\classes\AuthNew;
$auth = new AuthNew($_SESSION['s_logado'], $_SESSION['s_nivel'], 2, null, 'OR', 2);
$exception = "";

$asset_tag = treatArrayKeyValue($_GET, 'asset_tag');
$asset_unit = treatArrayKeyValue($_GET, 'asset_unit', 'int');

if (empty($asset_tag) || empty($asset_unit)) {
    echo message('danger', 'Ooops!', trans('SOME_ERROR_DONT_PROCEED'), '', '', 1);
    return;
}

$linhas = 0;
/** @var array $QRY */
$query = $QRY["garantia"];
$query.= " AND c.comp_inv = :asset_tag AND c.comp_inst = :asset_unit ORDER BY aquisicao";

try {
	$resultado = $conn->prepare($query);
	$resultado->execute(array(':asset_tag' => $asset_tag, ':asset_unit' => $asset_unit));
	$linhas = $resultado->rowCount();

	if ($linhas) {
		$row = $resultado->fetch();
		$dias = date_diff_dias(date("Y-m-d"), $row['vencimento']);
		if ($dias >= 0) {
			$status = trans('UNDER_WARRANTY');
			$statusColor = 'green';
			if ($dias != 1) $s = trans('DAYS');
			else
			$s = ' dia';
			$expira = $dias . $s;
		} else {
			$status = trans('TXT_VANQUISHED_GUARANTEE');
			$statusColor = 'red';
			$expira = trans('TXT_DIED');
		}
	}
}
catch (\Exception $e) {
	logDatabaseError($e, __METHOD__);
	$exception .= "<hr>" . $e->getMessage();
	echo message('danger', 'Ooops!', trans('SOME_ERROR_DONT_PROCEED'), '', '', 1);
	return;
}

?>
<!DOCTYPE html>
<html lang="pt-BR">

<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1.0">
	<link rel="stylesheet" type="text/css" href="../../includes/css/estilos.css" />
	<link rel="stylesheet" type="text/css" href="../../includes/components/bootstrap/custom.css" />
	<link rel="stylesheet" type="text/css" href="../../includes/components/fontawesome/css/all.min.css" />
	<link rel="stylesheet" type="text/css" href="../../includes/css/my_datatables.css" />
	<link rel="stylesheet" type="text/css" href="../../includes/css/estilos_custom.css" />


	<title><?= APP_NAME; ?>&nbsp;<?= VERSAO; ?></title>
</head>

<body>
	
	<div class="container">
		<div id="idLoad" class="loading" style="display:none"></div>
	</div>

	<div id="divResult"></div>


	<div class="container-fluid">
		<h4 class="my-4"><i class="fas fa-hdd text-secondary"></i>&nbsp;<?= trans('MNL_EQUIPAMENTOS'); ?></h4>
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

		?>
		<h5 class="my-4"><?= trans('SUBTTL_CONTROL_GUARANTEE_FOR_MANUFACTURE'); ?></h5>
		<?php

		$i = 0;
		$j = 2;

		if ($linhas == 0) {

			echo message('info', 'Ooops!', trans('TXT_GUARANTEE_TEXT_1') . " <b>" . trans('TXT_NO') . "</b> " . trans('TXT_GUARANTEE_TEXT_2') . " " .
				"<hr>" . trans('TXT_GUARANTEE_TEXT_3'), '', '', 1);
		} else {
			print "<TABLE class='table' border='0' cellpadding='5' cellspacing='0' align='left' width='100%' >";

			print "<TR>";
			print "<TD><b>" . trans('ASSET_TAG') . "</b></TD>";
			print "<TD><b>" . trans('LINK_GUARANT') . "</b></TD>";
			print "<TD><b>" . trans('COL_TYPE') . "</b></TD>";
			print "<TD><b>" . trans('COL_VENDOR') . "</b></TD>";
			print "<TD><b>" . trans('CONTACT') . "</b></TD>";
			print "<TD><b>" . trans('TXT_EXPIRATION') . "</b></TD>";
			print "<TD><b>" . trans('COL_REMAIN_TIME') . "</b></TD>";
			print "<TD><b>" . trans('COL_STATUS') . "</b></TD>";
			print "</tr>";

			print "<TR>";
			print "<TD>" . $row['inventario'] . "</TD>";
			print "<TD>" . $row['meses'] . " meses</TD>";
			print "<TD>" . $row['garantia'] . "</TD>";
			print "<TD>" . $row['fornecedor'] . "</TD>";
			print "<TD>" . $row['contato'] . "</TD>";
			print "<TD>" . $row['dia'] . "/" . $row['mes'] . "/" . $row['ano'] . "</TD>";
			print "<TD><font color='" . $statusColor . "'><b>" . $expira . "</b></font></TD>";
			print "<TD><font color='" . $statusColor . "'><b>" . $status . "</b></font></TD>";
			print "</tr>";
		}
		print "</table>";

		?>
		<div class="row w-100"></div><br />
		<div class="row">
			<div class="col-md-10 d-none d-md-block"></div>
			<div class="col-12 col-md-2">
				<button type="reset" class="btn btn-secondary btn-block close-or-return"><?= trans('BT_RETURN'); ?></button>
			</div>
		</div>
		
	</div>

	<script src="../../includes/javascript/funcoes-3.0.js"></script>
    <script src="../../includes/components/jquery/jquery.js"></script>
	<script src="../../includes/components/bootstrap/js/bootstrap.min.js"></script>
	<script type="text/javascript">
    
    $(() => {
		$.ajaxSetup({
			headers: {
				'X-CSRF-Token': '<?= $_SESSION['csrf_token_ajax'] ?? '' ?>'
			}
		});        
        if ($('#table_lists').length > 0) {
            $('#table_lists').DataTable({
                paging: true,
                deferRender: true,
                
                language: <?= file_get_contents('../../includes/components/datatables/datatables.pt-br.json'); ?>
            });
        }
        
        closeOrReturn ();

    });

    function closeOrReturn (jumps = 1) {
        buttonValue ();
        $('.close-or-return').on('click', function(){
            if (isPopup()) {
                window.close();
            } else {
                window.history.back(jumps);
            }
        });
    }

    function buttonValue () {
        if (isPopup()) {
            $('.close-or-return').text('<?= trans('BT_CLOSE'); ?>');
        }
    }


    </script>

</body>

</html>