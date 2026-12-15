<?php 
 /*                        Copyright 2023 Flávio Ribeiro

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
  */require_once  __DIR__ . "/" . "../../includes/safe_session.php";

if (!isset($_SESSION['s_logado']) || $_SESSION['s_logado'] == 0) {
	$_SESSION['session_expired'] = 1;
    echo "<script>top.window.location = '../../index.php'</script>";
	exit;
}

require_once __DIR__ . "/" . "../../includes/classes/ConnectPDO.php";

use includes\classes\ConnectPDO;

$conn = ConnectPDO::getInstance();

use includes\classes\AuthNew;
$auth = new AuthNew($_SESSION['s_logado'], $_SESSION['s_nivel'], 2, null, 'OR', 2);


?>
<!DOCTYPE html>
<html lang="pt-BR">

<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1.0">
	<link rel="stylesheet" type="text/css" href="../../includes/css/estilos.css" />
	<link rel="stylesheet" type="text/css" href="../../includes/css/switch_radio.css" />
	<link rel="stylesheet" type="text/css" href="../../includes/components/bootstrap/custom.css" />
	<link rel="stylesheet" type="text/css" href="../../includes/components/fontawesome/css/all.min.css" />
	<link rel="stylesheet" type="text/css" href="../../includes/components/datatables/datatables.min.css" />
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
		<h4 class="my-4"><i class="fas fa-door-closed text-secondary"></i>&nbsp;<?= trans('HNT_HISTORY_LOCAL_EQUIP'); ?></h4>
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

if (isset($_POST['from_menu'])){
    $BT_TEXT = "Voltar";
    $GETOUT = "javascript:history.back()";
} else {
    $BT_TEXT = trans('LINK_CLOSE');
    $GETOUT = "javascript:self.close()";
}


$asset_id = treatArrayKeyValue($_GET, 'asset_id', 'int');

if (empty($asset_id)) {
    echo message('danger', 'Ooops!', trans('MSG_ERR_NOT_EXECUTE'), '', '', 1);
    return;
}

/** @var array $QRY */
$sql_asset_info = $QRY["full_detail_ini"] . "AND c.comp_cod = ? "; 
$res = $conn->prepare($sql_asset_info);
$res->execute([$asset_id]);
if (!$res->rowCount()) {
    echo message('danger', 'Ooops!', trans('MSG_ERR_NOT_EXECUTE'), '', '', 1);
    return;
}
$row = $res->fetch();


$changes = getAssetDepartmentsChanges($conn, $asset_id);

$hasChanges = count($changes);

if (!$hasChanges) {
    echo message('info', 'Ooops!', trans('TXT_NOT_FOUND_EQUIP_CAD_SYSTEM'), '', '', 1);
    return;
}

?>
    <h6><?= trans('COL_TYPE'); ?>: <?= $row['equipamento']; ?></h6>
    <h6><?= trans('CLIENT'); ?>: <?= getUnits($conn, null, $row['cod_inst'])['nickname']; ?></h6>
    <h6><?= trans('COL_UNIT'); ?>: <?= $row['instituicao']; ?></h6>
    <h6><?= trans('DEPARTMENT'); ?>: <?= $row['local']; ?></h6>
    <h6><?= trans('ASSET_TAG_TAG'); ?>: <?= $row['etiqueta']; ?></h6><br/>

    <table id="table_lists" class="stripe hover order-column row-border" border="0" cellspacing="0" width="100%">

        <thead>
            <tr class="header">
                <td class="line col_sequence">#</td>
                <td class="line col_model"><?= trans('DEPARTMENT'); ?></td>
                <td class="line col_model"><?= trans('DATE'); ?></td>
				<td class="line author"><?= trans('COL_MODIF_FOR'); ?></td>

            </tr>
        </thead>
        <tbody>
<?php

    $i = 1;
    foreach ($changes as $change) {
        $currentLocation = '';
        if ($i == 1) {
            $currentLocation = '<span class="badge badge-info p-2">'. trans('CURRENT_DEPARTMENT') .'</span>';
        }
        ?>
        <tr>
            <td class="line"><?= $i; ?></td>
            <td class="line"><?= $change['local'] . " (".$change['unidade'].") " . $currentLocation ?></td>
            <td class="line" data-sort="<?= $change['hist_data']; ?>"><?= dateScreen($change['hist_data']); ?></td>
            <td class="line"><?= $change['nome']; ?></td>
        </tr>
        <?php
        $i++;
    }
    ?>
    </tbody>
    </table>

    <div class="row w-100"></div><br/>
    <div class="row">
        <div class="col-md-10 d-none d-md-block"></div>
        <div class="col-12 col-md-2">
            <button type="reset" class="btn btn-secondary btn-block close-or-return"><?= trans('BT_RETURN'); ?></button>
        </div>
    </div>
    
    </div>

	<script src="../../includes/javascript/funcoes-3.0.js"></script>
    <script src="../../includes/components/jquery/jquery.js"></script>
    <script src="../../includes/components/jquery/plentz-jquery-maskmoney/dist/jquery.maskMoney.min.js"></script>
    <script src="../../includes/components/jquery/jquery.initialize.min.js"></script>
	<script src="../../includes/components/bootstrap/js/bootstrap.min.js"></script>
	<script type="text/javascript" charset="utf8" src="../../includes/components/datatables/datatables.js"></script>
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