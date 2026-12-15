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
		<h4 class="my-4"><i class="fas fa-exchange-alt text-secondary"></i>&nbsp;<?= trans('ASSET_ALLOCATION_HISTORY'); ?></h4>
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



$asset_id = treatArrayKeyValue($_GET, 'asset_id', 'int');

if (empty($asset_id)) {
    echo message('danger', 'Ooops!', trans('MSG_ERR_NOT_EXECUTE'), '', '', 1);
    return;
}

/* Chegar se o usuário logado tem permissão para acessar as informações sobre esse ativo */
if (!canAccessAssetInfo($conn, $asset_id, $_SESSION['s_allowed_clients'], $_SESSION['s_allowed_units'])) {
    echo message('danger', 'Ooops!', trans('MODULE_NOT_ALLOWED_MSG'), '', '', 1);
    return;
}

/* Informações sobre o ativo */
/** @var array $QRY */
$sql_asset_info = $QRY["full_detail_ini"] . "AND c.comp_cod = ? "; 
$res = $conn->prepare($sql_asset_info);
$res->execute([$asset_id]);

if (!$res->rowCount()) {
    echo message('danger', 'Ooops!', trans('MSG_SOMETHING_GOT_WRONG'), '', '', 1);
    return;
}
$row = $res->fetch();
$changes = getUsersFromAssetChanges($conn, $asset_id);
$hasChanges = count($changes);


$concatAssetTypeInfo[] = $row['equipamento'];
$concatAssetTypeInfo[] = $row['fab_nome'];
$concatAssetTypeInfo[] = $row['modelo'];

$assetTypeInfoText = implode(' - ', array_filter($concatAssetTypeInfo));
?>
    <h6><?= trans('COL_TYPE'); ?>: <?= $assetTypeInfoText; ?></h6>
    <h6><?= trans('CLIENT'); ?>: <?= $row['nickname']; ?></h6>
    <h6><?= trans('COL_UNIT'); ?>: <?= $row['instituicao']; ?></h6>
    <h6><?= trans('DEPARTMENT'); ?>: <?= $row['local']; ?></h6>
    <h6><?= trans('ASSET_TAG_TAG'); ?>: <?= $row['etiqueta']; ?></h6><br/>

    <?php
        if (!$hasChanges) {
            echo message('info', 'Ooops!', trans('NO_USERS_LINKED_RECORDS_FOUND_FOR_THIS_ASSET'), '', '', 1);
            return;
        }
    ?>

    <table id="table_lists" class="stripe hover order-column row-border" border="0" cellspacing="0" width="100%">

        <thead>
            <tr class="header">
                <td class="line col_model"><?= trans('FIELD_USER'); ?></td>
                <td class="line col_model"><?= trans('ALLOCATED_DATE'); ?></td>
                <td class="line col_model"><?= trans('REMOVED_DATE'); ?></td>
				<td class="line author"><?= trans('RECORDED_BY'); ?></td>
            </tr>
        </thead>
        <tbody>
        <?php
            foreach ($changes as $change) {
                $currentUser = '';
                if ($change['is_current'] == 1) {
                    $currentUser = '<span class="badge badge-info p-2">'. trans('CURRENT_USER') .'</span>';
                }
                $concatUserAndClient = [];
                $concatUserAndClient[] = $change['usuario'];
                $concatUserAndClient[] = $change['cliente'];
                $userAndClientText = implode(' - ', array_filter($concatUserAndClient));
                ?>
                <tr>
                    <td class="line"><?= $userAndClientText . " " . $currentUser ?></td>
                    <td class="line" data-sort="<?= $change['created_at']; ?>"><?= dateScreen($change['created_at']); ?></td>
                    <td class="line" data-sort="<?= $change['updated_at']; ?>"><?= dateScreen($change['updated_at']); ?></td>
                    <td class="line"><?= $change['autor']; ?></td>
                </tr>
                <?php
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