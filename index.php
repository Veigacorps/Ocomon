<?php
header("Connection: close");
header("X-Content-Type-Options: nosniff");
header("X-Frame-Options: SAMEORIGIN");
header("X-XSS-Protection: 1; mode=block");
/*   Copyright 2026 Flávio Ribeiro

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

is_file("./includes/config.inc.php")
    or die("Você precisa configurar o arquivo config.inc.php em OCOMON/INCLUDES/para iniciar o uso do OCOMON!<br>Leia o arquivo <a href='LEIAME.md'>LEIAME.md</a> para obter as principais informações sobre a instalação do OCOMON!" .
        "<br><br>You have to configure the config.inc.php file in OCOMON/INCLUDES/ to start using Ocomon!<br>Read the file <a href='LEIAME.md'>LEIAME.md</a> to get the main informations about the Ocomon Installation!");

if (version_compare(phpversion(), '8.1', '<')) {
    require_once "./includes/safe_session.php";
    session_destroy();
    echo "A versão mínima do PHP deve ser a 8.1. Será necessário atualizar o PHP para poder utilizar o OcoMon.<hr>";
    echo "OcoMon needs at least PHP 8.1 to run properly.";
    return;
}

if (!function_exists('mb_internal_encoding')) {
    /* Não possui o módulo mbstring */
    require_once "./includes/safe_session.php";
    session_destroy();
    echo "É necessário instalar o módulo mbstring no seu PHP para que o OcoMon funcione adequadamente.<hr>";
    echo "You need to install mbstring PHP module in order to OcoMon runs properly.";
    return;
}

require_once "./includes/safe_session.php";

include "PATHS.php";
require_once "includes/functions/functions.php";
require_once "includes/functions/dbFunctions.php";
include_once "includes/queries/queries.php";
require_once "" . $includesPath . "config.inc.php";
include_once "" . $includesPath . "versao.php";

require_once __DIR__ . "/" . "includes/classes/ConnectPDO.php";

use includes\classes\ConnectPDO;

$conn = ConnectPDO::getInstance();

$baseHtmlPurifierCacheDir = __DIR__ . '/' . './api/' . '/ocomon_api/vendor/ezyang/htmlpurifier/library/HTMLPurifier/DefinitionCache/Serializer/'; 

if (!file_exists($baseHtmlPurifierCacheDir)) {
    echo "<br/><h5>".trans('REQUIREMENT_NOT_FOUND').":</h5>";
    echo "<p>".trans('PURIFIER_CACHE_DIR_DOES_NOT_EXISTS')."</p>";
    session_destroy();
    return;
}
if (!is_writable($baseHtmlPurifierCacheDir)) {
    echo "<h5>".trans('REQUIREMENT_NOT_FOUND').":</h5>";
    echo "<p>".trans('PURIFIER_CACHE_DIR_IS_NOT_WRITABLE')."</p>";
    session_destroy();
    return;
}


if (!isset($_SESSION['s_logado']) || $_SESSION['s_logado'] != 1) {
    redirect('./login.php');
    exit;
}

if (!isset($_SESSION['s_language'])) {
    $_SESSION['s_language'] = "pt_BR.php";
}

if (!isset($_SESSION['s_usuario'])) {
    $_SESSION['s_usuario'] = "";
}
if (!isset($_SESSION['s_usuario_nome'])) {
    $_SESSION['s_usuario_nome'] = "";
}

if (!isset($_SESSION['s_logado'])) {
    $_SESSION['s_logado'] = "";
}

if (!isset($_SESSION['s_nivel'])) {
    $_SESSION['s_nivel'] = "";
}

$uName = $_SESSION['s_usuario_nome'];
if (!empty($uName)) {
    $hnt = trans('HNT_LOGOFF');
}

$screen = getScreenInfo($conn, 1);
// $mailConfig = getMailConfig($conn);
// $configExt = getConfigValues($conn);

$marca = "HOME";

$rootPath = "./";
$ocomonPath = "./ocomon/geral/";
$invmonPath = "./invmon/geral/";
$adminPath = "./admin/geral/";

/* Páginas que serão carregadas por padrão em cada aba */
$simplesHome = (isset($_SESSION['s_page_simples']) ? $_SESSION['s_page_simples'] : $ocomonPath . "tickets_main_user.php?action=listall");
$homeHome = (isset($_SESSION['s_page_home']) ? $_SESSION['s_page_home'] : $ocomonPath . "home.php");
$ocoHome = (isset($_SESSION['s_page_ocomon']) ? $_SESSION['s_page_ocomon'] : $ocomonPath . "tickets_main.php");
$invHome = (isset($_SESSION['s_page_invmon']) ? $_SESSION['s_page_invmon'] : $invmonPath . "inventory_main.php");
$admHome = (isset($_SESSION['s_page_admin']) ? $_SESSION['s_page_admin'] : $adminPath . "users.php");
$admAreaHome = $adminPath . "users.php";

?>
<!DOCTYPE html>
<html lang="pt-BR">

<head>
    <meta charset="utf-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="<?= trans('TTL_OCOMON'); ?>">
    <title><?= APP_NAME; ?>&nbsp;<?= VERSAO; ?></title>

    <!-- using local links -->
    <link rel="stylesheet" href="./includes/components/bootstrap/custom.css">
    <link rel="stylesheet" href="./includes/components/fontawesome/css/all.min.css">
    <link rel="stylesheet" href="./includes/components/malihu-custom-scrollbar/jquery.mCustomScrollbar.min.css">
    <link rel="stylesheet" href="./includes/components/sidebar/css/main.css">
    <link rel="stylesheet" href="./includes/components/sidebar/css/sidebar-themes.css">
    <link rel="stylesheet" type="text/css" href="./includes/css/estilos.css" />
    <link rel="stylesheet" type="text/css" href="./includes/css/index_css.css" />
    <link rel="stylesheet" type="text/css" href="./includes/css/util.css" />
    <link rel="stylesheet" type="text/css" href="./includes/css/notices.css" />
    <link rel="stylesheet" type="text/css" href="./includes/css/estilos_custom.css" />
    <link id="favicon" rel="shortcut icon" href="./includes/icons/favicon.webp">



    <style>
        
        .new-notification-anime > i::before {
            display: inline-block;
            -webkit-animation: swing ease-in-out .5s 1 alternate;
            animation: swing ease-in-out .5s 1 alternate;
        }

    </style>



</head>

<body>

    <?php

    $interpolate = [
        'min_php_version' => '8.1'
    ];
    if (isPHPOlder()) {
        echo message('danger', 'Ooops!', TRANS('ERROR_PHP_VERSION', '', 0, $interpolate), '', '', 1);
        session_destroy();
        return;
    }
    

    $missingModule = alertRequiredModule('pdo');
    if (strlen((string)$missingModule)) {
        echo $missingModule;
        session_destroy();
        return;
    }
    
    $missingModule = alertRequiredModule('pdo_mysql');
    if (strlen((string)$missingModule)) {
        echo $missingModule;
        session_destroy();
        return;
    }

    $missingModule = alertRequiredModule('mbstring');
    if (strlen((string)$missingModule)) {
        echo $missingModule;
        session_destroy();
        return;
    }

    ?>
    <input type="hidden" name="s_logado" id="s_logado" value="<?= $_SESSION['s_logado']; ?>">
    <?php
    if ($_SESSION['s_logado']) {

        $userProfileIcon = ($_SESSION['s_nivel'] == 1 ? "fa fa-user-cog" : ($_SESSION['s_nivel'] == 2 ? "fa fa-user-edit" : "fa fa-user"));

        $textProfile = "";
        $profile = '&nbsp;&nbsp;<span id="profile" title="'.trans('MY_PROFILE') . $textProfile . '" data-toggle="popover" data-content="" data-placement="left" data-trigger="hover"><i class="' . $userProfileIcon . ' fs-13"></i></span>';

        $spanHasNotices = '<span class="fa-stack fa-1x has-badge" data-count="0"><i class="fas fa-bell fa-stack-1x"></i></span>';

        $spanNoNotices = '&nbsp;&nbsp;<span><i class="fas fa-bell"></i></span>';
        
        $messageIcon = '<div id="notices-badge" title="'.trans('MY_MESSAGES') . '" data-toggle="popover" data-content="" data-placement="left" data-trigger="hover">'.$spanNoNotices.'</div>&nbsp;&nbsp;';
        
        $messageIconSm = '<div id="notices-badge-sm" title="'.trans('MY_MESSAGES') . '" data-toggle="popover" data-content="" data-placement="left" data-trigger="hover">'.$spanNoNotices.'</div>&nbsp;&nbsp;';

        
        


        $userName = '<span>' . $_SESSION["s_usuario_nome"] . '</span>';
        ?>
        <header>
            <div class="topo topo-color fixed-top " style="z-index:4;">

                <div id="header_logo">
                    <!-- <span class="logo"><img src="MAIN_LOGO.svg" width="240" class=""></span> -->
                    <span class="logo header-mainlogo"></span>
                </div>
                <div id="header_elements" class=" fs-14">
                    <span class=" d-none d-sm-block align-items-center"> <?=  $userName . $profile . "". $messageIcon ."|&nbsp;&nbsp;"; ?>
                        <a class="text-danger" href="<?= $commonPath; ?>logout.php" title="<?= $hnt ?>" data-toggle="popover" data-content="" data-placement="left" data-trigger="hover"><i class="fas fa-sign-out-alt fs-18"></i></a>
                    </span>

                    <span class="d-block d-sm-none text-right"> <?= $messageIconSm ."&nbsp;"; ?>
                        <a class="text-danger" href="<?= $commonPath; ?>logout.php" title="<?= $hnt ?>" data-toggle="popover" data-content="" data-placement="left" data-trigger="hover"><i class="fas fa-sign-out-alt fs-18"></i></a>
                    </span>
                </div>

                <div class="barra">
                    <input type="hidden" name="s_nivel" id="s_nivel" value="<?= $_SESSION['s_nivel']; ?>">
                    <?php

                    if (empty($_SESSION['s_permissoes']) && $_SESSION['s_nivel'] != 1) {
                        print "&nbsp;";
                        print "&nbsp;";
                        print "&nbsp;";
                        print "&nbsp;";
                        print "&nbsp;";
                    } else {

                        print "<a class='barra td-barra' id='HOME' onclick=\"loadPage('menu-sidebar.php?menu=hom #sidebar-loaded',loadMenu()); loadPageContent('hom');\" >&nbsp;" . trans('MNS_HOME') . "&nbsp;</a>";

                        if ($_SESSION['s_nivel'] < 3) {

                            if (($_SESSION['s_ocomon'] == 1) && !isIn($_SESSION['s_area'], $screen['conf_ownarea_2'])) {
                                print "<a class='barra td-barra' id='OCOMON' onclick=\"loadPage('menu-sidebar.php?menu=oco #sidebar-loaded',loadMenu()); loadPageContent('oco'); \">&nbsp;" . trans('TICKETS') . "&nbsp;</a>";
                            } elseif (($_SESSION['s_ocomon'] == 1) && isIn($_SESSION['s_area'], $screen['conf_ownarea_2'])) {
                                print "<a class='barra td-barra' id='OCOMON' onclick=\"loadPage('menu-sidebar.php?menu=oco #sidebar-loaded',loadMenu()); loadPageContent('hom'); \">&nbsp;" . trans('TICKETS') . "&nbsp;</a>";
                            } else {
                                print "&nbsp;" . trans('TICKETS') . "&nbsp;";
                            }
                        }

                        if ($_SESSION['s_invmon'] == 1) {
                            print "<a class='barra td-barra' id='INVMON' onclick=\"loadPage('menu-sidebar.php?menu=inv #sidebar-loaded',loadMenu()); loadPageContent('inv'); \">&nbsp;" . trans('INVENTORY') . "&nbsp;</a>";
                        } else {
                            print "&nbsp;";
                        }

                        if ($_SESSION['s_nivel'] == 1 || (isset($_SESSION['s_area_admin']) && $_SESSION['s_area_admin'] == '1')) {
                            print "<a class='barra td-barra' id='ADMIN' onclick=\"loadPage('menu-sidebar.php?menu=adm #sidebar-loaded',loadMenu()); loadPageContent('admin'); \">&nbsp;" . trans('ADMIN') . "&nbsp;</a>";
                        } else {
                            print "&nbsp;";
                        }

                    ?>
                        <span data-toggle="popover" data-content="<?= trans('MENU_SHOW_HIDE'); ?>" data-trigger="hover" data-placement="right">
                            <a href="#" class="td-barra toggle-sidebar"><i class="fas fa-bars"></i></a>
                        </span>

                        <span class=" d-none d-sm-block td-barra-right" id="current_date"><?= trans(date("l")) . ",&nbsp;" . (dateScreen(date("Y/m/d H:i:s"), 0, 'd/m/Y H:i')); ?></span>


                    <?php
                    }
                    ?>
                </div> <!-- barra -->
            </div> <!-- topo -->
        </header>

        <!-- <div class="page-wrapper default-theme sidebar-bg bg1 toggled"> -->
        <div class="page-wrapper theme ocomon-theme toggled border-radius-on">
            <!-- default-theme legacy-theme chiller-theme ice-theme cool-theme light-theme -->
            <nav id="sidebar" class="sidebar-wrapper">
                <!-- the menu will be loaded dynamicaly -->
                <input type="hidden" name="defaultPageHome" id="defaultPageHome" value="<?= $homeHome; ?>">
                <input type="hidden" name="defaultPageOcomon" id="defaultPageOcomon" value="<?= $ocoHome; ?>">
                <input type="hidden" name="defaultPageInvmon" id="defaultPageInvmon" value="<?= $invHome; ?>">
                <input type="hidden" name="defaultPageAdmin" id="defaultPageAdmin" value="<?= $admHome; ?>">
                <input type="hidden" name="defaultPageAdminArea" id="defaultPageAdminArea" value="<?= $admAreaHome; ?>">
            </nav>

            <main class="page-content  pt-2">
                <div id="overlay" class="overlay"></div>
                <iframe id="iframeMain" class="iframeMain" frameborder="0"></iframe><!-- scrolling="no" -->
            </main>
            <!-- page-content" -->
        </div>


        <!-- FOOTER -->
        <div class="fixed-bottom toggle-footer cursor_to_down" id="footer_fixed">
            <!-- style="margin-top:50px;" -->
            <div class=" fixed-bottom border-top bg-light text-center footer-content p-2" style="z-index:4; ">
                <!-- w3-card  -->
                <div class="footer-text">
                    <span>
                        <a href="<?= APP_URL; ?>" target="_blank">
                            <strong><?= APP_NAME; ?></strong>
                        </a>
                        &nbsp;-&nbsp;
                        <?= trans('OCOMON_ABSTRACT'); ?><br />
                        <?= trans('COL_VERSION') . ": <strong>" . VERSAO . "</strong> - " . trans('MNS_MSG_LIC') . " GPL"; ?>
                    </span>
                </div>
            </div>
        </div>
    <?php
    }
    ?>
    <!-- page-wrapper -->
    <script src="./includes/components/jquery/jquery.js"></script>
    <script src="./includes/components/jquery/jquery.initialize.min.js"></script>
    <!-- <script src="./includes/components/jquery/MHS/jquery.md5.min.js"></script> -->
    <script src="./includes/components/bootstrap/js/bootstrap.bundle.js"></script>
    <script src="./includes/components/malihu-custom-scrollbar/jquery.mCustomScrollbar.concat.min.js"></script>
    <script src="./includes/javascript/funcoes-3.0.js"></script>
    <script src="./includes/components/sidebar/js/main.js"></script>

    <script>
        $(function() {

			$.ajaxSetup({
				headers: {
					'X-CSRF-Token': '<?= $_SESSION['csrf_token_ajax'] ?? '' ?>'
				}
			});
            $('#forgot_pass').on('click', function() {
                requireAccessRecovery();
            }).css({
                cursor: "pointer"
            });

            if ($('#registerToOpen').length > 0) {
                $('#registerToOpen').on('click', function() {
                    autosubscribeform();
                }).css({
                    cursor: "pointer"
                });
            }

            if ($('#openBlindTicket').length > 0) {
                $('#openBlindTicket').on('click', function() {
                    var url = './ocomon/open_form/ticket_form_open.php';
                    $(location).prop('href', url);
                    // return false;
                }).css({
                    cursor: "pointer"
                });
            }

            getCountUserNotifications();

            $('#profile').on('click', function() {
                $("#iframeMain").attr("src", "./admin/geral/users.php?action=profile");
            }).css({ cursor: "pointer"});
            
            $('#notices-badge, #notices-badge-sm').on('click', function() {
                $("#iframeMain").attr("src", "./ocomon/geral/user_notifications.php");
            }).css({ cursor: "pointer"});


            setInterval(function() {
                showCurrentDate();
            }, 50000);

            setInterval(function() {
                getCountUserNotifications();
            }, 10000);
        });

        function autosubscribeform() {
            let location = 'newUser.php';
            $("#divDetails").load(location);
            $('#modal').modal();
        }

        function requireAccessRecovery() {
            let location = './includes/common/require_access_recovery.php';
            $("#divDetails").load(location);
            $('#modal').modal();
        }

        function showCurrentDate() {
            $.ajax({
                url: 'currentDate.php',
                method: 'POST',
                dataType: 'json',

            }).done(function(data) {
                $("#current_date").empty();
                $("#current_date").html(data);
            });
            return false;
        }

        function getCountUserNotifications() {
            $.ajax({
                url: './ocomon/geral/get_count_user_notifications.php',
                method: 'POST',
                dataType: 'json',

            }).done(function(data) {
                faviconNotifications(data.notices_count);
                showBadgeNotifications(data.notices_count);
            });
            return false;   
        }


        function showBadgeNotifications (hasNewNotices) {
            
            

            let currentNotiticationCount = parseInt($('#notices-count').attr('data-count'));
            hasNewNotices = parseInt(hasNewNotices);

            if (currentNotiticationCount == hasNewNotices) {
                return;
            }

            let htmlHasNotices = '';
            if (currentNotiticationCount < hasNewNotices) {
                htmlHasNotices = '<span id="notices-count" class="fa-stack fa-1x has-badge new-notification-anime" data-count="' + hasNewNotices + '"><i class="fas fa-bell fa-stack-1x"></i></span>';
            } else {
                htmlHasNotices = '<span id="notices-count" class="fa-stack fa-1x has-badge" data-count="' + hasNewNotices + '"><i class="fas fa-bell fa-stack-1x"></i></span>';
            }
            
            let htmlNoNotices = '&nbsp;&nbsp;<span id="notices-count"><i class="fas fa-bell"></i></span>';
            let html = '';
            
            if (hasNewNotices) {
                html = htmlHasNotices;
            } else {
                html = htmlNoNotices;
            }
            $('#notices-badge').html(html);
            $('#notices-badge-sm').html(html);
        }


        function faviconNotifications(count) {
            const favicon = $("link[rel='shortcut icon']");
            favicon.attr("href", "./includes/icons/favicon.webp");
            if (count > 0) {
                favicon.attr("href", "./includes/icons/favicon-notification.webp");
            }
        }

    </script>

</body>

</html>
