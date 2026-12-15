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
*/ 
require_once "./includes/safe_session.php";

include("PATHS.php");

require_once "./includes/classes/ConnectPDO.php";

use includes\classes\ConnectPDO;
$conn = ConnectPDO::getInstance();


$config = getConfig($conn);
$rootPath = "./";
$ocomonPath = "./ocomon/geral/";
$invmonPath = "./invmon/geral/";
$adminPath = "./admin/geral/";
$commonPath = "./includes/common/";


$areaAdmin = false;
if (isset($_SESSION['s_area_admin']) && $_SESSION['s_area_admin'] == '1' && $_SESSION['s_nivel'] != '1')
	$areaAdmin = true;

$isWorker = ($_SESSION['s_can_get_routed'] == '1' ? true : false);


$showDeprecated = getConfigValue($conn, 'SHOW_DEPRECATED') ?? 0;


/* Páginas que serão carregadas por padrão em cada aba */
$simplesHome = (isset($_SESSION['s_page_simples']) ? $_SESSION['s_page_simples'] : $ocomonPath . "tickets_main_user.php");
$homeHome = (isset($_SESSION['s_page_home']) ? $_SESSION['s_page_home'] : $ocomonPath . "tickets_main_user.php");
$ocoHome = (isset($_SESSION['s_page_ocomon']) ? $_SESSION['s_page_ocomon'] : $ocomonPath . "tickets_main.php");
$invHome = (isset($_SESSION['s_page_invmon']) ? $_SESSION['s_page_invmon'] : $invmonPath . "assets_tree.php");
$admHome = (isset($_SESSION['s_page_admin']) ? $_SESSION['s_page_admin'] : $adminPath . "users.php");
// $admAreaHome = (isset($_SESSION['s_page_admin']) ? $_SESSION['s_page_admin'] : $adminPath . "users.php");
$admAreaHome = $adminPath . "users.php";


$menuHome = "";
$menuHomeSimples = "";
$menuOcomon = "";
$menuInvmon = "";
$menuAdmin = "";
$menuAdminArea = "";

/* SET THE CHOSEN MENU */
if (isset($_GET['menu']) && !empty($_GET['menu'])) {

	$menuHomeSimples = (($_GET['menu'] == 'hom' && $_SESSION['s_nivel'] == 3) ? "sidebar-loaded" : "");

	$menuHome = (($_GET['menu'] == 'hom' && empty($menuHomeSimples)) ? "sidebar-loaded" : "");

	$menuOcomon = ($_GET['menu'] == 'oco' ? "sidebar-loaded" : "");
	$menuInvmon = ($_GET['menu'] == 'inv' ? "sidebar-loaded" : "");
	// $menuAdmin = ($_GET['menu'] == 'adm' ? "sidebar-loaded" : "");

	// $menuAdmin = ($_GET['menu'] == 'adm' && $areaAdmin ? "" : ($menuAdmin = ($_GET['menu'] == 'adm' ? "sidebar-loaded" : "")));
	$menuAdmin = ($_GET['menu'] == 'adm' && $areaAdmin ? "" : ($_GET['menu'] == 'adm' ? "sidebar-loaded" : ""));

	$menuAdminArea = ($_GET['menu'] == 'adm' && $areaAdmin ? "sidebar-loaded" : "");
} elseif ($_SESSION['s_nivel'] == 3) {
	$menuHomeSimples = "sidebar-loaded";
} else
	$menuHome = "sidebar-loaded";

?>

<!-- MENU HOME SOMENTE ABERTURA -->
<div class="sidebar-content" id="<?= $menuHomeSimples; ?>">

	<input type="hidden" name="defaultPageHome" id="defaultPageHome" value="<?= $homeHome; ?>">
	<input type="hidden" name="defaultPageOcomon" id="defaultPageOcomon" value="<?= $ocoHome; ?>">
	<input type="hidden" name="defaultPageInvmon" id="defaultPageInvmon" value="<?= $invHome; ?>">
	<input type="hidden" name="defaultPageAdmin" id="defaultPageAdmin" value="<?= $admHome; ?>">
	<input type="hidden" name="defaultPageAdminArea" id="defaultPageAdminArea" value="<?= $admAreaHome; ?>">

	<div class="sidebar-item sidebar-menu ">
		<ul>
			<li class="header-menu">
				<!-- <span>Home</span> -->
				<div class="row">
					<div class="col"><span>Home</span></div>
					<div class="col text-right"><span class="pin-sidebar" data-toggle="popover" data-content="<?= trans('MENU_SHRINK'); ?>" data-placement="top" data-trigger="hover" style="cursor:pointer;"><i class="fa fa-compress-arrows-alt small"></i></span></div>
				</div>
			</li>
			<li class='li-link'>
				<a href="#" data-app="ticket_add" data-params="" data-path="<?= $ocomonPath ?>">
					<!-- <i class="fa fa-phone-volume"></i> -->
					<i class="fa fa-plus-square"></i>
					<span class="menu-text"><?= trans('TO_OPEN_TICKET'); ?></span>
				</a>
			</li>
			<li class='li-link'>
				<a href="#" data-app="tickets_main_user" data-params="action=listall" data-path="<?= $ocomonPath ?>">
					<i class="fas fa-user-check"></i>
					<span class="menu-text"><?= trans('MNL_MEUS'); ?></span>
				</a>
			</li>
			<?php
				if ($areaAdmin) {
					?>
						<li class='li-link'>
							<a href="#" data-app="tickets_main_area_admin" data-params="" data-path="<?= $ocomonPath ?>">
								<i class="fa fa-list-ul"></i>
								<span class="menu-text"><?= trans('TICKETS_FROM_MY_MANAGED_AREAS'); ?></span>
							</a>
						</li>
					<?php
				}
			?>
			
		</ul>
	</div>
</div>

<!-- MENU HOME -->
<div class="sidebar-content" id="<?= $menuHome; ?>">

	<input type="hidden" name="defaultPageHome" id="defaultPageHome" value="<?= $homeHome; ?>">
	<input type="hidden" name="defaultPageOcomon" id="defaultPageOcomon" value="<?= $ocoHome; ?>">
	<input type="hidden" name="defaultPageInvmon" id="defaultPageInvmon" value="<?= $invHome; ?>">
	<input type="hidden" name="defaultPageAdmin" id="defaultPageAdmin" value="<?= $admHome; ?>">
	<input type="hidden" name="defaultPageAdminArea" id="defaultPageAdminArea" value="<?= $admAreaHome; ?>">

	<div class="sidebar-item sidebar-menu ">
		<ul>
			<li class="header-menu">
				<!-- <span>Home</span> -->
				<div class="row">
					<div class="col"><span>Home</span></div>
					<div class="col text-right"><span class="pin-sidebar" data-toggle="popover" data-content="<?= trans('MENU_SHRINK'); ?>" data-placement="top" data-trigger="hover" style="cursor:pointer;"><i class="fa fa-compress-arrows-alt small"></i></span></div>
				</div>
			</li>
			<li class='li-link'>
				<a href="#" data-app="tickets_main_user" data-params="" data-path="<?= $ocomonPath ?>">
					<i class="fas fa-user-check"></i>
					<span class="menu-text"><?= trans('MNL_MEUS'); ?></span>
				</a>
			</li>
			<li class='li-link'>
				<a href="#" data-app="tickets_main" data-params="" data-path="<?= $ocomonPath ?>">
					<i class="fa fa-align-justify"></i>
					<span class="menu-text"><?= trans('QUEUE_OF_TICKETS'); ?></span>
				</a>
			</li>
			<?php

				if ($areaAdmin || $_SESSION['s_nivel'] < 3) {
					
					$textMyArea = ($_SESSION['s_area_admin'] == 1 ? 'TICKETS_FROM_MY_MANAGED_AREAS' : 'MY_AREA');
					?>
						<li class='li-link'>
							<a href="#" data-app="tickets_main_area_admin" data-params="" data-path="<?= $ocomonPath ?>">
								<i class="fa fa-list-ul"></i>
								<span class="menu-text"><?= trans($textMyArea); ?></span>
							</a>
						</li>
					<?php
				}
			?>
			<li class='li-link'>
				<a href="#" data-app="home" data-params="" data-path="<?= $ocomonPath ?>">
					<i class="fas fa-stream"></i>
					<span class="menu-text"><?= trans('TICKETS_TREE'); ?></span>
				</a>
			</li>

			<li class='li-link'>
				<a href="#" data-app="notices_board" data-params="" data-path="<?= $ocomonPath ?>">
					<i class="fas fa-thumbtack"></i>
					<span class="menu-text"><?= trans('TLT_BOARD_NOTICE'); ?></span>
				</a>
			</li>

		</ul>
	</div>
</div>


<!-- MENU OCORRÊNCIAS -->
<div class="sidebar-content" id="<?= $menuOcomon; ?>">

	<input type="hidden" name="defaultPageHome" id="defaultPageHome" value="<?= $homeHome; ?>">
	<input type="hidden" name="defaultPageOcomon" id="defaultPageOcomon" value="<?= $ocoHome; ?>">
	<input type="hidden" name="defaultPageInvmon" id="defaultPageInvmon" value="<?= $invHome; ?>">
	<input type="hidden" name="defaultPageAdmin" id="defaultPageAdmin" value="<?= $admHome; ?>">
	<input type="hidden" name="defaultPageAdminArea" id="defaultPageAdminArea" value="<?= $admAreaHome; ?>">

	<div class="sidebar-item sidebar-menu">
		<ul>
			<li class="header-menu">
				<div class="row">
					<div class="col"><span><?= trans('TICKETS'); ?></span></div>
					<div class="col text-right"><span class="pin-sidebar" data-toggle="popover" data-content="<?= trans('MENU_SHRINK'); ?>" data-placement="top" data-trigger="hover" style="cursor:pointer;"><i class="fa fa-compress-arrows-alt small"></i></span></div>
				</div>
			</li>
			<li class='li-link'>
				<a href="#" data-app="ticket_add" data-params="" data-path="<?= $ocomonPath ?>">
					<i class="fa fa-plus-square"></i>
					<span class="menu-text"><?= trans('TO_OPEN_TICKET'); ?></span>
				</a>
			</li>
			<li class='li-link'>
				<a href="#" data-app="dashboard" data-params="" data-path="<?= $ocomonPath ?>">
					<i class="fas fa-tachometer-alt"></i>
					<span class="menu-text"><?= trans('DASHBOARD'); ?></span>
				</a>
			</li>
			<?php
				/* Só exibirá a opção do painel de custos caso exista a configuração para campo de custo */
				if ($config['tickets_cost_field']) {
					?>
						<li class='li-link'>
							<a href="#" data-app="dashboard_master" data-params="" data-path="<?= $ocomonPath ?>">
								<i class="fas fa-chart-line"></i>
								<span class="menu-text"><?= trans('COST_DASHBOARD'); ?></span>
							</a>
						</li>
					<?php
				}
			?>
			
			<li class='li-link'>
				<a href="#" data-app="tickets_main" data-params="" data-path="<?= $ocomonPath ?>">
					<i class="fa fa-align-justify"></i>
					<span class="menu-text"><?= trans('QUEUE_OF_TICKETS'); ?></span>
				</a>
			</li>


			

			<?php
				if ($_SESSION['s_can_route'] == 1) {
					?>
					<li class='li-link'>
						<a href="#" data-app="calendar" data-params="" data-path="<?= $ocomonPath ?>">
							<i class="fas fa-calendar"></i>
							<span class="menu-text"><?= trans('CALENDAR'); ?></span>
						</a>
					</li>
					<?php
				}
			?>
			
			<li class='li-link'>
				<a href="#" data-app="smart_search_to_report" data-params="" data-path="<?= $ocomonPath ?>">
					<i class="fa fa-filter"></i>
					<span class="menu-text"><?= trans('TTL_SMART_SEARCH'); ?></span>
				</a>
			</li>
			<li class='li-link'>
				<a href="#" data-app="simple_search_to_report" data-params="" data-path="<?= $ocomonPath ?>">
					<i class="fa fa-search"></i>
					<span class="menu-text"><?= trans('SEARCH_FOR_TICKETS_BY_NUMBER'); ?></span>
				</a>
			</li>
			<li class='li-link'>
				<a href="#" data-app="search_for_solutions" data-params="" data-path="<?= $ocomonPath ?>">
					<i class="fas fa-database"></i>
					<span class="menu-text"><?= trans('MNL_SOLUCOES'); ?></span>
				</a>
			</li>
			<li class='li-link'>
				<a href="#" data-app="lendings" data-params="" data-path="<?= $ocomonPath ?>">
					<i class="fa fa-book"></i>
					<span class="menu-text"><?= trans('MNL_EMPRESTIMOS'); ?></span>
				</a>
			</li>
			<li class='li-link'>
				<a href="#" data-app="tickets_reports" data-params="" data-path="<?= $ocomonPath ?>">
					<i class="fa fa-chart-bar"></i>
					<span class="menu-text"><?= trans('GENERAL_REPORTS'); ?></span>
				</a>
			</li>
		</ul>
	</div>
</div>


<!-- MENU INVENTÁRIO -->
<div class="sidebar-content" id="<?= $menuInvmon; ?>">

	<input type="hidden" name="defaultPageHome" id="defaultPageHome" value="<?= $homeHome; ?>">
	<input type="hidden" name="defaultPageOcomon" id="defaultPageOcomon" value="<?= $ocoHome; ?>">
	<input type="hidden" name="defaultPageInvmon" id="defaultPageInvmon" value="<?= $invHome; ?>">
	<input type="hidden" name="defaultPageAdmin" id="defaultPageAdmin" value="<?= $admHome; ?>">
	<input type="hidden" name="defaultPageAdminArea" id="defaultPageAdminArea" value="<?= $admAreaHome; ?>">

	<div class="sidebar-item sidebar-menu ">
		<ul>
			<li class="header-menu">
				<div class="row">
					<div class="col"><span><?= trans('INVENTORY'); ?></span></div>
					<div class="col text-right"><span class="pin-sidebar" data-toggle="popover" data-content="<?= trans('MENU_SHRINK'); ?>" data-placement="top" data-trigger="hover" style="cursor:pointer;"><i class="fa fa-compress-arrows-alt small"></i></span></div>
				</div>
			</li>
			<li class='li-link'>
				<a href="#" data-app="inventory_main" data-params="" data-path="<?= $invmonPath ?>">
					<i class="fa fa-home"></i>
					<span class="menu-text"><?= trans('MNL_INICIO'); ?></span>
				</a>
			</li>
			<li class='li-link'>
				<a href="#" data-app="assets_calendar" data-params="" data-path="<?= $invmonPath ?>">
					<i class="fa fa-calendar"></i>
					<span class="menu-text"><?= trans('WARRANTIES_CALENDAR'); ?></span>
				</a>
			</li>

			<!-- Consultas -->
			<li class="sidebar-dropdown">
				<a href="#">
					<i class="fa fa-search"></i>
					<span class="menu-text"><?= trans('SEARCHES'); ?></span>
					<!-- <span class="badge badge-pill badge-danger">3</span> -->
				</a>
				<div class="sidebar-submenu">
					<ul>
						<li>
							<a href="#" data-app="search_by_tag_and_unit" data-params="" data-path="<?= $invmonPath ?>"><?= trans('ASSETS_SIMPLE_SEARCH'); ?></a>
						</li>
						
						<li>
							<a href="#" data-app="smart_search_inventory_to_report" data-params="" data-path="<?= $invmonPath ?>"><?= trans('TTL_SMART_SEARCH_INVENTORY_TO_REPORT'); ?></a>
						</li>
						<?php
							if ($showDeprecated) {
								?>
						<li>
							<a href="#" data-app="smart_search_peripheral_to_report" data-params="" data-path="<?= $invmonPath ?>"><?= trans('TTL_SMART_SEARCH_PERIPHERAL_TO_REPORT'); ?>&nbsp;<span class="badge badge-warning text-small"><?= trans('DEPRECATED'); ?></span></a>
						</li>
								<?php
							}
						?>
						
						<li>
							<a href="#" data-app="search_hist_by_tag_and_unit" data-params="" data-path="<?= $invmonPath ?>"><?= trans('MNL_CON_HIST_TAG'); ?></a>
						</li>
						<li>
							<a href="#" data-app="search_by_previous_location" data-params="" data-path="<?= $invmonPath ?>"><?= trans('MNL_CON_HIST_LOCAL'); ?></a>
						</li>
						<li>
							<a href="#" data-app="search_hist_users_by_asset_tag" data-params="" data-path="<?= $invmonPath ?>"><?= trans('ASSET_ALLOCATION_HISTORY'); ?></a>
						</li>
						<li>
							<a href="#" data-app="search_hist_assets_by_user" data-params="" data-path="<?= $invmonPath ?>"><?= trans('USER_ALLOCATION_HISTORY'); ?></a>
						</li>
					</ul>
				</div>
			</li>


			<!-- Hardware -->
			<li class="sidebar-dropdown">
				<a href="#">
					<i class="fa fa-qrcode"></i>
					<span class="menu-text"><?= trans('ASSETS'); ?></span>
					<!-- <span class="badge badge-pill badge-danger">3</span> -->
				</a>
				<div class="sidebar-submenu">
					<ul>
						<li>
							<a href="#" data-app="assets_tree" data-params="" data-path="<?= $invmonPath ?>"><?= trans('ASSETS_TREE'); ?></a>
						</li>
						<li>
							<a href="#" data-app="choose_asset_type_to_add" data-params="" data-path="<?= $invmonPath ?>"><?= trans('ASSET_REGISTER'); ?></a>
						</li>
						<?php
							if ($showDeprecated) {
								?>
						<li>
							<a href="#" data-app="peripherals_tagged" data-params="" data-path="<?= $invmonPath ?>"><?= trans('DETACHED_COMPONENTS'); ?>&nbsp;<span class="badge badge-warning text-small"><?= trans('DEPRECATED'); ?></span></a>
						</li>
								<?php
							}
						?>
						
						<li>
							<a href="#" data-app="type_of_equipments" data-params="" data-path="<?= $invmonPath ?>"><?= trans('ADM_EQUIP_TYPE'); ?></a>
						</li>
						<li>
							<a href="#" data-app="equipments_models" data-params="" data-path="<?= $invmonPath ?>"><?= trans('EQUIPMENTS_MODELS'); ?></a>
						</li>
						
						<?php
							if ($showDeprecated) {
								?>
								<!-- <li>
									<a href="#" data-app="configuration_models" data-params="" data-path="<?= $invmonPath ?>"><?= trans('CONFIGURATION_EQUIPMENTS_MODELS'); ?>&nbsp;<span class="badge badge-warning text-small"><?= trans('DEPRECATED'); ?></span></a>
								</li> -->
								
								<li>
									<a href="#" data-app="type_of_components" data-params="" data-path="<?= $invmonPath ?>"><?= trans('ADM_COMPONENT_TYPE'); ?>&nbsp;<span class="badge badge-warning text-small"><?= trans('DEPRECATED'); ?></span></a>
								</li>
								<li>
									<a href="#" data-app="peripherals" data-params="" data-path="<?= $invmonPath ?>"><?= trans('MNL_COMPONENTES_MODEL'); ?>&nbsp;<span class="badge badge-warning text-small"><?= trans('DEPRECATED'); ?></span></a>
								</li>
								<?php
							}
						?>
						
						
						
						
						
					</ul>
				</div>
			</li>


			<!-- Softwares -->
			<li class="sidebar-dropdown">
				<a href="#">
					<i class="fa fa-photo-video"></i>
					<span class="menu-text"><?= trans('MNL_SW'); ?></span>
					<!-- <span class="badge badge-pill badge-danger">3</span> -->
				</a>
				<div class="sidebar-submenu">
					<ul>
						<li>
							<a href="#" data-app="sw_softwares" data-params="" data-path="<?= $invmonPath ?>"><?= trans('MNL_SW'); ?></a>
						</li>
						<li>
							<a href="#" data-app="sw_default" data-params="" data-path="<?= $invmonPath ?>"><?= trans('TTL_ADMIN_SW_STAND'); ?></a>
						</li>
						<li>
							<a href="#" data-app="sw_licenses_types" data-params="" data-path="<?= $invmonPath ?>"><?= trans('SW_LICENSES_TYPES'); ?></a>
						</li>
						<li>
							<a href="#" data-app="sw_categories" data-params="" data-path="<?= $invmonPath ?>"><?= trans('SW_CATEGORIES'); ?></a>
						</li>
						
						
					</ul>
				</div>
			</li>

			<!-- Diversos -->
			<li class="sidebar-dropdown">
				<a href="#">
					<i class="fa fa-folder"></i>
					<span class="menu-text"><?= trans('MISCELLANEOUS'); ?></span>
					<!-- <span class="badge badge-pill badge-danger">3</span> -->
				</a>
				<div class="sidebar-submenu">
					<ul>
						<li>
							<a href="#" data-app="manufacturers" data-params="" data-path="<?= $invmonPath ?>"><?= trans('ADM_MANUFACTURES'); ?></a>
						</li>
						<li>
							<a href="#" data-app="suppliers" data-params="" data-path="<?= $invmonPath ?>"><?= trans('SUPLIERS'); ?></a>
						</li>
						<li>
							<a href="#" data-app="conditions" data-params="" data-path="<?= $invmonPath ?>"><?= trans('MNL_SITUACOES'); ?></a>
						</li>
						<li>
							<a href="#" data-app="warranty_times" data-params="" data-path="<?= $invmonPath ?>"><?= trans('MNL_GARANTIA'); ?></a>
						</li>
						<li>
							<a href="#" data-app="documents" data-params="" data-path="<?= $invmonPath ?>"><?= trans('TTL_ADMIN_DOC_CAD'); ?></a>
						</li>
						<li>
							<a href="#" data-app="measure_types" data-params="" data-path="<?= $invmonPath ?>"><?= trans('MEASURE_TYPES'); ?></a>
						</li>
						

						<li>
							<a href="#" data-app="assets_categories" data-params="" data-path="<?= $invmonPath ?>"><?= trans('ASSETS_CATEGORIES'); ?></a>
						</li>
						
					</ul>
				</div>
			</li>



			<!-- Estatísticas e Relatórios -->
			<li class='li-link'>
				<a href="#" data-app="inventory_reports" data-params="" data-path="<?= $invmonPath ?>">
					<i class="fa fa-chart-pie"></i>
					<span class="menu-text"><?= trans('MNL_STAT_RELAT'); ?></span>
				</a>
			</li>

		</ul>
	</div>
</div>


<!-- MENU ADMINISTRAÇÃO -->
<div class="sidebar-content" id="<?= $menuAdmin; ?>">

	<input type="hidden" name="defaultPageHome" id="defaultPageHome" value="<?= $homeHome; ?>">
	<input type="hidden" name="defaultPageOcomon" id="defaultPageOcomon" value="<?= $ocoHome; ?>">
	<input type="hidden" name="defaultPageInvmon" id="defaultPageInvmon" value="<?= $invHome; ?>">
	<input type="hidden" name="defaultPageAdmin" id="defaultPageAdmin" value="<?= $admHome; ?>">
	<input type="hidden" name="defaultPageAdminArea" id="defaultPageAdminArea" value="<?= $admAreaHome; ?>">

	<div class="sidebar-item sidebar-menu ">
		<ul>
			<li class="header-menu">
				<div class="row">
					<div class="col"><span><?= trans('MANAGEMENT'); ?></span></div>
					<div class="col text-right"><span class="pin-sidebar" data-toggle="popover" data-content="<?= trans('MENU_SHRINK'); ?>" data-placement="top" data-trigger="hover" style="cursor:pointer;"><i class="fa fa-compress-arrows-alt small"></i></span></div>
				</div>
			</li>

			<li class="sidebar-dropdown">
				<a href="#">
					<i class="fas fa-cogs"></i>
					<span class="menu-text"><?= trans('MNL_CONF_GERAL'); ?></span>
					<!-- <span class="badge badge-pill badge-danger">3</span> -->
				</a>
				<div class="sidebar-submenu">
					<ul>
						<li>
							<a href="#" data-app="main_settings" data-params="" data-path="<?= $adminPath ?>"><?= trans('MNL_CONF_BASIC'); ?></a>
						</li>
						<li>
							<a href="#" data-app="config_plus" data-params="" data-path="<?= $adminPath ?>"><?= trans('CONFIG_PLUS'); ?></a>
						</li>
						<li>
							<a href="#" data-app="mail_settings" data-params="" data-path="<?= $adminPath ?>"><?= trans('MNL_CONF_SMTP'); ?></a>
						</li>
						
						<li>
							<a href="#" data-app="messages_settings" data-params="" data-path="<?= $adminPath ?>"><?= trans('MNL_CONF_MSG'); ?></a>
						</li>

						<li>
							<a href="#" data-app="workdays" data-params="" data-path="<?= $adminPath ?>"><?= trans('MENU_WORKDAYS_PROFILES'); ?></a>
						</li>

						<li>
							<a href="#" data-app="areas" data-params="" data-path="<?= $adminPath ?>"><?= trans('SERVICE_AREAS'); ?></a>
						</li>


					</ul>
				</div>
			</li>

			

			<li class="sidebar-dropdown">
				<a href="#">
					<i class="fa fa-align-justify"></i>
					<span class="menu-text"><?= trans('TICKETS'); ?></span>
					<!-- <span class="badge badge-pill badge-danger">3</span> -->
				</a>
				<div class="sidebar-submenu">
					<ul>
						<li>
							<a href="#" data-app="screenprofiles" data-params="" data-path="<?= $adminPath ?>"><?= trans('MNL_SCREEN_PROFILE'); ?></a>
						</li>
						<li>
							<a href="#" data-app="tickets_required_fields" data-params="" data-path="<?= $adminPath ?>"><?= trans('TICKETS_REQUIRED_FIELDS'); ?></a>
						</li>
						

						<li>
							<a href="#" data-app="types_of_issues" data-params="" data-path="<?= $adminPath ?>"><?= trans('PROBLEM_TYPES'); ?></a>
						</li>
						<li>
							<a href="#" data-app="issues_tree" data-params="" data-path="<?= $adminPath ?>"><?= trans('ISSUES_TYPES_TREE'); ?></a>
						</li>
						<li>
							<a href="#" data-app="status" data-params="" data-path="<?= $adminPath ?>"><?= trans('ADM_STATUS'); ?></a>
						</li>
						<li>
							<a href="#" data-app="times_for_slas" data-params="" data-path="<?= $adminPath ?>"><?= trans('SLA_TIMES'); ?></a>
						</li>
						<li>
							<a href="#" data-app="response_levels" data-params="" data-path="<?= $adminPath ?>"><?= trans('RESPONSE_LEVELS'); ?></a>
						</li>
						<li>
							<a href="#" data-app="priorities" data-params="" data-path="<?= $adminPath ?>"><?= trans('MNL_PRIORIDADES_ATEND'); ?></a>
						</li>
						<li>
							<a href="#" data-app="tags" data-params="" data-path="<?= $adminPath ?>"><?= trans('INPUT_TAGS'); ?></a>
						</li>
						<li>
							<a href="#" data-app="holidays" data-params="" data-path="<?= $adminPath ?>"><?= trans('MNL_FERIADOS'); ?></a>
						</li>
						<li>
							<a href="#" data-app="default_solutions" data-params="" data-path="<?= $adminPath ?>"><?= trans('ADM_SCRIPT_SOLUTION'); ?></a>
						</li>
						<li>
							<a href="#" data-app="scripts_documentation" data-params="" data-path="<?= $adminPath ?>"><?= trans('MNL_SCRIPTS'); ?></a>
						</li>
						
						<li>
							<a href="#" data-app="mail_templates" data-params="" data-path="<?= $adminPath ?>"><?= trans('MNL_MAIL_TEMPLATES'); ?></a>
						</li>
						<li>
							<a href="#" data-app="mail_distribution_lists" data-params="" data-path="<?= $adminPath ?>"><?= trans('MNL_DIST_LISTS'); ?></a>
						</li>
						<li>
							<a href="#" data-app="opening_channels" data-params="" data-path="<?= $adminPath ?>"><?= trans('OPENING_CHANNELS'); ?></a>
						</li>
					</ul>
				</div>
			</li>

			<li class="sidebar-dropdown">
				<a href="#">
					<i class="fa fa-warehouse"></i>
					<span class="menu-text"><?= trans('INVENTORY'); ?></span>
					<!-- <span class="badge badge-pill badge-danger">3</span> -->
				</a>
				<div class="sidebar-submenu">
					<ul>
						<li>
							<a href="#" data-app="assets_fields_profiles" data-params="" data-path="<?= $adminPath ?>"><?= trans('ASSETS_FIELDS_PROFILES'); ?></a>
						</li>
					</ul>
				</div>
			</li>

			<li class="sidebar-dropdown">
				<a href="#">
					<i class="fa fa-user-tie"></i>
					<span class="menu-text"><?= trans('CLIENTS'); ?></span>
				</a>
				<div class="sidebar-submenu">
					<ul>
						<li>
							<a href="#" data-app="clients" data-params="" data-path="<?= $adminPath ?>"><?= trans('CLIENTS'); ?></a>
						</li>
						<li>
							<a href="#" data-app="client_types" data-params="" data-path="<?= $adminPath ?>"><?= trans('CLIENT_TYPES'); ?></a>
						</li>
						<li>
							<a href="#" data-app="client_status" data-params="" data-path="<?= $adminPath ?>"><?= trans('CLIENT_STATUS'); ?></a>
						</li>
						<li>
							<a href="#" data-app="units" data-params="" data-path="<?= $adminPath ?>"><?= trans('UNITS'); ?></a>
						</li>
						<li>
							<a href="#" data-app="departments" data-params="" data-path="<?= $adminPath ?>"><?= trans('DEPARTMENTS'); ?></a>
						</li>
						<li>
							<a href="#" data-app="cost_centers" data-params="" data-path="<?= $adminPath ?>"><?= trans('COST_CENTERS'); ?></a>
						</li>
						<li>
							<a href="#" data-app="commitment_models" data-params="" data-path="<?= $adminPath ?>"><?= trans('RESPONSIBILITY_STATEMENTS'); ?></a>
						</li>
						
					</ul>
				</div>
			</li>


			
			<li class='li-link'>
				<a href="#" data-app="custom_fields" data-params="" data-path="<?= $adminPath ?>">
					<i class="fa fa-pencil-ruler"></i>
					<span class="menu-text"><?= trans('CUSTOM_FIELDS'); ?></span>
				</a>
			</li>

			<li class='li-link'>
				<a href="#" data-app="users" data-params="" data-path="<?= $adminPath ?>">
					<i class="fa fa-user-friends"></i>
					<span class="menu-text"><?= trans('MNL_USUARIOS'); ?></span>
				</a>
			</li>

			<li class="sidebar-dropdown">
				<a href="#">
					<i class="fas fa-link"></i>
					<span class="menu-text"><?= trans('API'); ?></span>
				</a>
				<div class="sidebar-submenu">
					<ul>
						<li>
							<a href="#" data-app="appsRegistered" data-params="" data-path="<?= $adminPath ?>"><?= trans('APPS_THROUGH_API'); ?></a>
						</li>
						<li>
							<a href="#" data-app="tokens" data-params="" data-path="<?= $adminPath ?>"><?= trans('ACCESS_TOKENS'); ?></a>
						</li>

					</ul>
				</div>
			</li>

			<li class='li-link'>
				<a href="#" data-app="server_info" data-params="" data-path="<?= $adminPath ?>">
					<i class="fa fa-server"></i>
					<span class="menu-text"><?= trans('SERVER_INFO'); ?></span>
				</a>
			</li>

		</ul>
	</div>
</div>


<!-- MENU ADMINISTRADOR DA ÁREA -->
<div class="sidebar-content" id="<?= $menuAdminArea; ?>">

	<input type="hidden" name="defaultPageHome" id="defaultPageHome" value="<?= $homeHome; ?>">
	<input type="hidden" name="defaultPageOcomon" id="defaultPageOcomon" value="<?= $ocoHome; ?>">
	<input type="hidden" name="defaultPageInvmon" id="defaultPageInvmon" value="<?= $invHome; ?>">
	<input type="hidden" name="defaultPageAdmin" id="defaultPageAdmin" value="<?= $admAreaHome; ?>">
	<input type="hidden" name="defaultPageAdminArea" id="defaultPageAdminArea" value="<?= $admAreaHome; ?>">

	<div class="sidebar-item sidebar-menu ">
		<ul>
			<li class="header-menu">
				<div class="row">
					<div class="col"><span><?= trans('MANAGEMENT'); ?></span></div>
					<div class="col text-right"><span class="pin-sidebar" data-toggle="popover" data-content="<?= trans('MENU_SHRINK'); ?>" data-placement="top" data-trigger="hover" style="cursor:pointer;"><i class="fa fa-compress-arrows-alt small"></i></span></div>
				</div>
			</li>

			<li class='li-link'>
				<a href="#" data-app="users" data-params="" data-path="<?= $adminPath ?>">
					<i class="fa fa-user-friends"></i>
					<span class="menu-text"><?= trans('MNL_USUARIOS'); ?></span>
				</a>
			</li>


		</ul>
	</div>
</div>