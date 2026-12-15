<?php /*                        Copyright 2023 Flávio Ribeiro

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

ini_set('display_errors', 1);
// ini_set('memory_limit', '2048M');

require_once __DIR__ . "/" . '../../api/ocomon_api/vendor/ezyang/htmlpurifier/library/HTMLPurifier.auto.php';

use HTMLPurifier\HTMLPurifier;
use HTMLPurifier\HTMLPurifier\Config;

use PHPMailer\PHPMailer\Exception;
use PHPMailer\PHPMailer\PHPMailer;
use PhpParser\Node\Expr\Cast\String_;

// use Html2Text\Html2Text;


function isPHPOlder(){
    if (version_compare(phpversion(), '8.1', '<' )){
        return true;
    }
    return false;
}



function isLocalhost() {
    // 1. Se a execução for via linha de comando, é obrigatoriamente local
    if (php_sapi_name() === 'cli') {
        return true;
    }
    
    // 2. Validação padrão para requisições web
    $whitelist = array('127.0.0.1', '::1', 'localhost');
    
    if (array_key_exists('REMOTE_ADDR', $_SERVER)) {
        return in_array($_SERVER['REMOTE_ADDR'], $whitelist);
    }
    
    return false;
}


/**
 * alertRequiredModule
 * Checa se o módulo informado está carregado no PHP
 * Caso não esteja, exibe uma mensagem personalizada
 * Precisa ter uma entrada no arquivo de idiomas: PHP_MODULE_{$moduleName}_TO
 * @param string $moduleName
 * @return string|null
 */
function alertRequiredModule (string $moduleName): ?string
{
    $moduleName = strtoupper($moduleName);
    $moduleTo = '<hr>' .trans('PHP_MODULE_'.$moduleName.'_TO');
    if (!extension_loaded($moduleName)) {
        return message('danger', 'Ooops!', trans('REQUIRED_PHP_MODULE_NOT_FOUND') . ': ' . $moduleName . $moduleTo, '', '', true);
    }
    return null;
}

if (!function_exists('eregi')) {
    function eregi(string $pattern, string $subject, &$matches = array())
    {
        return preg_match('/' . $pattern . '/i', $subject, $matches);
    }
}


/**
 * pass_hash
 * Retorna o hash do password informado
 * @param string $password
 * 
 * @return string
 */
function pass_hash(string $password) {
    if (!empty(password_get_info($password)['algo'])){
        return $password;
    }
    
    return password_hash($password, PASSWORD_DEFAULT, ["cost => 10"]);    
}

/**
 * olderThan
 * Retorna se uma data informada é mais antiga do que $years (quantidade de anos)
 *
 * @param string $date
 * @param int $years
 * 
 * @return bool
 */
function olderThan(string $date, int $years = 1): bool
{
    if (strtotime($date) < strtotime("-{$years} year")) {
        return true;
    }
    return false;
}



function getClientIP() {
    $ipaddress = '';
    if (isset($_SERVER['HTTP_CLIENT_IP']))
        $ipaddress = $_SERVER['HTTP_CLIENT_IP'];
    else if(isset($_SERVER['HTTP_X_FORWARDED_FOR']))
        $ipaddress = $_SERVER['HTTP_X_FORWARDED_FOR'];
    else if(isset($_SERVER['HTTP_X_FORWARDED']))
        $ipaddress = $_SERVER['HTTP_X_FORWARDED'];
    else if(isset($_SERVER['HTTP_FORWARDED_FOR']))
        $ipaddress = $_SERVER['HTTP_FORWARDED_FOR'];
    else if(isset($_SERVER['HTTP_FORWARDED']))
        $ipaddress = $_SERVER['HTTP_FORWARDED'];
    else if(isset($_SERVER['REMOTE_ADDR']))
        $ipaddress = $_SERVER['REMOTE_ADDR'];
    else
        $ipaddress = 'UNKNOWN';
    
    if (filter_var($ipaddress, FILTER_VALIDATE_IP) === false) {
        $ipaddress = 'UNKNOWN';
    }
    return $ipaddress;
}


/**
 * Retorna o valor formatado no formato de moeda Brasileiro
 * @param string $price
 * @return string
 */
function priceScreen(?string $price): string
{
    return number_format((!empty($price) ? $price : 0), 2, ",", ".");
}

/**
 * Retorna o valor formatado no formato float para gravar no banco
 * @param string $price
 * @return string
 */
function priceDB(?string $price): string
{
    $price = (!empty($price) ? str_replace('.','', $price) : '');
    $price = (!empty($price) ? str_replace(',','.', $price) : '');
    
    // return number_format((!empty($price) ? $price : 0), 2, ".", ",");
    if (empty($price)) {
        return "0.00";
    }
    return $price;
}


/**
 * Adiciona o recurso multibyte na funçao uc_first
 */
if (!function_exists('mb_ucfirst')) {
    function mb_ucfirst(string $str, ?string $encoding = null): string
    {
        if ($encoding === null) {
            $encoding = mb_internal_encoding();
        }
        return mb_strtoupper(mb_substr($str, 0, 1, $encoding), $encoding) . mb_substr($str, 1, null, $encoding);
    }
}

/* caso a extensao mbstrings nao tenha sido instalada */
if (!function_exists('mb_strtolower')) {
    function mb_strtolower(string $str): string
    {
        return strtolower($str);
    }
}

/**
 * Retorna a string com apenas a primeira letra em caixa alta.
 */
function firstLetterUp(string $str): string
{
    return mb_ucfirst(mb_strtolower($str));
}

/**
 * Retorna apenas a primeira palavra da string.
 */
function firstWord(string $str): string
{
    return explode(" ", $str)[0];
}



function NVL(string $value)
{
    if ($value == '') {
        return '&nbsp';
    }
    return $value;
}


/**
 * getWorktimeSets
 * Retorna uma tela com as informações estruturadas do perfil de jornada
 * @param array $worktime
 * @return array
 */
function getWorktimeSets (array $worktime): array
{
    
    $empty = [];
    $empty['week'] = "";
    $empty['sat'] = "";
    $empty['sun'] = "";
    $empty['off'] = "";
    
    if (empty($worktime)) {
        return $empty;
    }

    $wt = $worktime;

    if ($wt['week_ini_time_hour'] == "00" && $wt['week_ini_time_minute'] == "00" && $wt['week_end_time_hour'] == "00" && $wt['week_end_time_minute'] == "00") {
        $empty['week'] = trans('OFF_TIME');
    } else {
        $empty['week'] = trans('TIME_FROM') . " " . $wt['week_ini_time_hour'] . ":" . $wt['week_ini_time_minute'] . " " . trans('TIME_TO') . " " . $wt['week_end_time_hour'] . ":" . $wt['week_end_time_minute'];
    }

    if ($wt['sat_ini_time_hour'] == "00" && $wt['sat_ini_time_minute'] == "00" && $wt['sat_end_time_hour'] == "00" && $wt['sat_end_time_minute'] == "00") {
        $empty['sat'] = trans('OFF_TIME');
    } else {
        $empty['sat'] = trans('TIME_FROM') . " " . $wt['sat_ini_time_hour'] . ":" . $wt['sat_ini_time_minute'] . " " . trans('TIME_TO') . " " . $wt['sat_end_time_hour'] . ":" . $wt['sat_end_time_minute'];
    }

    if ($wt['sun_ini_time_hour'] == "00" && $wt['sun_ini_time_minute'] == "00" && $wt['sun_end_time_hour'] == "00" && $wt['sun_end_time_minute'] == "00") {
        $empty['sun'] = trans('OFF_TIME');
    } else {
        $empty['sun'] = trans('TIME_FROM') . " " . $wt['sun_ini_time_hour'] . ":" . $wt['sun_ini_time_minute'] . " " . trans('TIME_TO') . " " . $wt['sun_end_time_hour'] . ":" . $wt['sun_end_time_minute'];
    }

    if ($wt['off_ini_time_hour'] == "00" && $wt['off_ini_time_minute'] == "00" && $wt['off_end_time_hour'] == "00" && $wt['off_end_time_minute'] == "00") {
        $empty['off'] = trans('OFF_TIME');
    } else {
        $empty['off'] = trans('TIME_FROM') . " " . $wt['off_ini_time_hour'] . ":" . $wt['off_ini_time_minute'] . " " . trans('TIME_TO') . " " . $wt['off_end_time_hour'] . ":" . $wt['off_end_time_minute'];
    }

    return $empty;

}


/**
 * Returns the last part of a given path string.
 *
 * @param string $path The path string to extract the last part from.
 *
 * @return string The last part of the path string.
 */
function getLastPartOfPath(string $path): string
{
    $parts1 = explode('/', $path);
    $parts2 = explode('\\', end($parts1));

    return end($parts2);
}


/**
 * Realiza substituição dos valores do $index de acordo com o definido no arquivo de idioma utilizado
 *
 * @param string $index índice do array no arquivo de idioma
 * @param string $suggest valor que deverá ser criado, caso nao exista, no arquivo de idioma
 * @param int $javascript faz o escape de quando nao encontra o índice informado (necessário para quando esse retorno é passado em um alert do javascript)
 *
 * @return string
 */
function trans_old(string $index, string $suggest = '', int $javascript = 0): string
{
    static $TRANS = null;
    if ($TRANS === null) {
        if (!isset($_SESSION['s_language'])) {
            $_SESSION['s_language'] = "pt_BR.php";
        }

        $_SESSION['s_language'] = noHtml(getLastPartOfPath($_SESSION['s_language']));

        if (is_file(__DIR__ . "/" . "../languages/" . $_SESSION['s_language'])) {
            include __DIR__ . "/" . "../languages/" . $_SESSION['s_language'];
        } else {
            return "No translation file found";
        }
    }

    if (!isset($TRANS[$index])) {
        if ($javascript) {
            return '<font color=red>$TRANS[\'' . $index . '\']="</font>' . $suggest . '<font color=red>";</font>';
        }
        return '<font color=red>$TRANS[' . $index . ']="</font>' . $suggest . '<font color=red>";</font>';
    }
    return $TRANS[$index];
}

/**
 * Realiza substituição dos valores do $index de acordo com o definido no arquivo de idioma utilizado
 *
 * @param string $index índice do array no arquivo de idioma
 * @param string $suggest valor que deverá ser criado, caso nao exista, no arquivo de idioma
 * @param int $javascript faz o escape de quando nao encontra o índice informado (necessário para quando esse retorno é passado em um alert do javascript)
 * @param array|null $interpolate array com chaves e valores a serem interpolados no texto
 *
 * @return string
 */
function trans(string $index, string $suggest = '', int $javascript = 0, ?array $interpolate = null): string
{
    static $TRANS = null;
    if ($TRANS === null) {
        if (!isset($_SESSION['s_language'])) {
            $_SESSION['s_language'] = "pt_BR.php";
        }

        $_SESSION['s_language'] = noHtml(getLastPartOfPath($_SESSION['s_language']));

        if (is_file(__DIR__ . "/" . "../languages/" . $_SESSION['s_language'])) {
            include __DIR__ . "/" . "../languages/" . $_SESSION['s_language'];
        } else {
            return "No translation file found";
        }
    }

    if (!isset($TRANS[$index])) {
        if ($javascript) {
            return '<font color=red>$TRANS[\'' . $index . '\']="</font>' . $suggest . '<font color=red>";</font>';
        }
        return '<font color=red>$TRANS[' . $index . ']="</font>' . $suggest . '<font color=red>";</font>';
    }

    if ($interpolate) {
        foreach ($interpolate as $key => $value) {
            $value = noHtml($value);
            $TRANS[$index] = str_replace("{{" . $key . "}}", $value, $TRANS[$index]);
        }
    }

    return $TRANS[$index];
}


function dump(mixed $variavel, string $info = "", string $cor = 'magenta')
{
    if (trim($info) != "") {
        echo "<br><font color='" . $cor . "'>" . $info . "</font>";
    }

    if (is_array($variavel) || is_object($variavel)) {
        echo "<pre>";
        print_r($variavel);
        echo "</pre>";
        return;
    }
    
    echo "<pre>";
    echo $variavel;
    echo "</pre>";
    return; 
}

function normaliza(string $str): string
{
    return toHtml($str);
}

function reIndexArray(array &$array)
{
    $tmpArray = array();

    if (is_array($array)) {
        $array = array_unique($array);
        foreach ($array as $value) {
            if (!empty($value))
                $tmpArray[] = $value;
        }
        for ($i = 0; $i <= count($array); $i++) {
            array_pop($array);
        }
    }
    $array = $tmpArray;
}


/** Boostrap and fontAwesome must be included
 * @param string $type - primary|secondary|success|danger|info|warning|light|dark
 * @param string $strong - The short message to be strong bold
 * @param string $message - The message itself
 * @param string $elementID - the id to be treated in jquery
 * @param string $returnLink - a href link to another page
 * @param bool $fixed - if the message cant be closed
 * @param string $iconFa - specific fontAwesome Class Names
 * @param string | null $spanId - to add an id to the span element
 * @param string | null $spanDataValue - to add a data-value to the span element
 * @param string | null $spanClass - to add a class to the span element
 */
function message(
    string $type, 
    string $strong, 
    string $message, 
    string $elementID, 
    string $returnLink = '', 
    bool $fixed = false, 
    string $iconFa = '',
    ?string $spanId = null,
    ?string $spanDataValue = null,
    ?string $spanClass = null
    )
{

    $fixed = (empty($fixed) ? false : $fixed);

    $icon = [];
    $icon['success'] = "fas fa-check-circle"; 
    $icon['info'] = "fas fa-info-circle"; 
    $icon['warning'] = "fas fa-exclamation-circle";
    $icon['danger'] = "fas fa-exclamation-triangle"; 

    $type = noHtml($type);
    $strong = noHtml($strong);
    $message = noHtml($message);
    // $message = nl2br(getCleanHtmlText($message));
    
    $elementID = noHtml($elementID);

    if ($spanId) {
        $spanId = noHtml($spanId);
    } else {
        $spanId = uniqid();
    }

    if ($spanDataValue) {
        $spanDataValue = noHtml($spanDataValue);
    }

    $allowedTags = [
        "<div class=\"ml-5\">",
        "<div class=\"ml-5 mt-4\">",
        "</div>",
        "<i class='far fa-hand-point-right'></i>",
        "<i class='fas fa-info-circle'></i>",
        "<i class=\"fa fa-user-cog\"></i>",
        "<i class=\"fa fa-user-edit\"></i>",
        "<i class=\"fa fa-user\"></i>",
        "<span class=\"badge badge-danger p-2\" data-link=\"../../admin/geral/users.php?action=profile\" id=\"user-profile\">",
        "<span class=\"bold\">",
        "<span id='$spanId'>",
        "<span id='$spanId' data-value='$spanDataValue'>",
        "<span id='$spanId' data-value='$spanDataValue' class='$spanClass'>",
        "<hr>",
        "<hr/>",
        "<hr />",
        "<ul>",
        "</ul>",
        "<li class=\"list-type-of-record ml-5 mt-4\">",
        "<li class=\"list-type-of-record ml-5\">",
        "<li class=\"list_specs\">",
        "<li>",
        "</li>",
        "<strong>",
        "</strong>",
        "<b>",
        "</b>",
        "<p class=\"font-weight-bold mb-2\">",
        "<p>",
        "</p>",
        "<i>",
        "</i>",
        "<br>",
        "<br/>",
        "<br />",
        "<small>",
        "</small>",
        "<span>",
        "</span>",
        "&nbsp;"
    ];

    foreach ($allowedTags as $tag) {
        $message = str_replace(htmlspecialchars($tag, ENT_QUOTES | ENT_HTML5, 'UTF-8'), $tag, $message);
    }
    $message = htmlspecialchars_decode($message, ENT_QUOTES | ENT_HTML5);

    if (!empty($iconFa)) {
        $icon[$type] = $iconFa;
    }

    if (!empty($returnLink) && isSafeUrl($returnLink)) {
        $returnLink = noHtml($returnLink);
    } else {
        $returnLink = ""; 
    }

    $goTo = "";
    if (!empty($returnLink)){
        $goTo = "<hr><a href='{$returnLink}' class='alert-link'>Voltar</a>";
    }

    

    if (!$fixed)
        return "
        <div class='d-flex justify-content-center '>
            <div class='d-flex justify-content-center  my-3' style=' max-width: 100%; position: fixed; top: 1%; z-index:1030 !important;'>
                <div class='alert alert-{$type} border-{$type} alert-dismissible fade show w-100' role='alert' id='{$elementID}'  onClick=\"this.style.display='none'\" >
                    <i class='" . ($icon[$type] ?? $icon['info']) . "'></i>
                    <strong>{$strong}</strong> {$message} {$goTo}
                    <button type='button' class='close' data-dismiss='alert' aria-label='Close'>
                        <span aria-hidden='true'>&times;</span>
                    </button>
                </div>
            </div>
            </div>
        ";
    return "
        <div class='d-flex justify-content-center' style=' z-index:2 !important;'>
            <div class='alert alert-{$type} border-{$type} fade show w-100'  role='alert' id='{$elementID}' '>
                <i class='" . ($icon[$type] ?? $icon['info']) . "'></i>
                <strong>{$strong}</strong> {$message} {$goTo}
                
            </div>
        </div>
    ";
}


function alertNotice(
    string $type, 
    string $strong, 
    array $cols,
    array $values,
    string $message, 
    string $elementID, 
    string $extraClasses = '', 
    string $iconFa = ''): string
{
    // $message = sanitizeSafeHtml($message);
    $type = noHtml($type);
    $strong = noHtml($strong);
    $elementID = noHtml($elementID);

    $extraClasses = noHtml($extraClasses);

    $icon = [];
    $size = 'fa-2x';
    $icon['success'] = "fas fa-check-circle {$size}"; 
    $icon['info'] = "fas fa-info-circle {$size}"; 
    $icon['warning'] = "fas fa-exclamation-circle {$size}";
    $icon['danger'] = "fas fa-exclamation-triangle {$size}"; 
    $icon['secondary'] = "fas fa-info-circle {$size}"; 

    if (!empty($iconFa)) {
        $icon[$type] = $iconFa;
    }

    $values = array_slice($values, 0, count($cols));
    $colSize = (intval(12/count($cols) <= 1 ? '' : '-' . 12/count($cols)));
    $colClass = 'col'. $colSize;

    $render = '
        <div class="d-flex justify-content-center" style=" z-index:2 !important;">
            <div class="alert alert-'. $type .' border-'. $type .' '. $extraClasses .' fade show w-100"  role="alert" id="'. $elementID .'" ">
                <button type="button" class="close" data-dismiss="alert" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
                <div class="row mb-4">
                    <div class="col-12" align="center"><strong>'.$strong.'</strong></div>
                </div>
                
                <div class="row">
                    <div class="col-1"><i class="' . $icon[$type] . '"></i></div>
                    <div class="col-10">
                        <div class="row">';
                        
                        foreach ($cols as $key => $col) {

                            $sufix = ':&nbsp;';
                            if (empty($col)) {
                                $sufix = '';
                            }

                            $value = (array_key_exists($key, $values) ? $values[$key] : '');
                            $render .= '<div class="'. $colClass .'"><strong>'. $col .'</strong>'. $sufix . $value.'</div>';
                        }

            $render .= '</div>
                        <hr>
                        <div class="row mt-2">
                            <div class="col-md-12">
                                '.htmlspecialchars_decode($message, ENT_QUOTES | ENT_HTML5).'
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    ';

    return $render;
}



/* utilizado no módulo de inventário - retorna a diferença em dias cheios */
function date_diff_dias(string $data1, string $data2)
{
    if (empty($data1) || empty($data2)) {
        return "";
    } 

    $seconds = strtotime($data2) - strtotime($data1);
    $days = intval($seconds / 86400);
    $seconds -= $days * 86400;
    $hours = intval($seconds / 3600);
    $seconds -= $hours * 3600;
    $minutes = intval($seconds / 60);
    $seconds -= $minutes * 60;

    $value = $days;
    return $value;
}



/**
 * Utilizar sempre para gravar no banco
 * @param string|null $date
 * @param int|null $nullable (se for 1 então o retorno será vazio caso a data esteja vazia - 
 *                  Se for 0 então o retorno será a data atual caso a data esteja vazia)
 * @return string
 */
function dateDB(?string $date, ?int $nullable = 0): string
{
    $date = (empty($date) ? '' : $date);

    if ($nullable == 0) {
        $date = (empty($date) ? "now" : $date);
    }
    
    if (empty($date)) {
        return '';
    }

    if (strpos((string)$date, '/')) {
        $date = str_replace('/', '-', $date);
    }
    return (new DateTime($date))->format("Y-m-d H:i:s");
}

/**
 * Formata de acordo com o definido no menu de administração
 * @param string|null $date
 * @param int|null $hideTime
 * @return string
 */
function dateScreen(?string $date, ?int $hideTime = 0, ?string $format = null ): string
{
 
    if (empty($date))
        return '';

    if ($format) {
        return (new DateTime($date))->format($format);
    }

    if (isset($_SESSION['s_date_format']) && !empty($_SESSION['s_date_format'])) {
        $format = $_SESSION['s_date_format'];
    } else {
        $format = 'd/m/Y H:i:s';
    }
    

    if ($hideTime != 0) {
        $dateParts = explode(' ', (new DateTime($date))->format($format));
        return $dateParts[0];
    }
    
    return (new DateTime($date))->format($format);
}

/**
 * Apenas repliquei a função dateScreen para não precisar substituir em todos os arquivos que utilizam a formatDate
 */
function formatDate(?string $date, $hideTime = 0): string
{
    $format = 'd/m/Y H:i:s';
    if (isset($_SESSION['s_date_format']) && !empty($_SESSION['s_date_format'])) {
        $format = $_SESSION['s_date_format'];
    }
    if (empty($date))
    return '';

    if ($hideTime != 0 && $hideTime != " ") {
        $dateParts = explode(' ', (new DateTime($date))->format($format));
        return $dateParts[0];
    }
    
    return (new DateTime($date))->format($format);
}


function new_utf8_encode(string $string): string
{
    return mb_convert_encoding($string, 'UTF-8', 'ISO-8859-1');
}

function new_utf8_decode(string $string): string
{
    return mb_convert_encoding($string, 'ISO-8859-1', 'UTF-8');
}


/**
 * @param string $string
 * @param string $prefix
 * @return string
 */
function str_slug(string $string, ?string $prefix = null, ?bool $addRandomSufix = false): string
{
    $randomSufix = "";
    if ($addRandomSufix) {
        $randomSufix = "_" .randomChars(5);
    }
   
    
    $string = filter_var(mb_strtolower($string), FILTER_SANITIZE_FULL_SPECIAL_CHARS);
    $formats = 'ÀÁÂÃÄÅÆÇÈÉÊËÌÍÎÏÐÑÒÓÔÕÖØÙÚÛÜüÝÞßàáâãäåæçèéêëìíîïðñòóôõöøùúûýýþÿRr"!@#$%&*()_-+={[}]/?;:.,\\\'<>°ºª';
    $replace = 'aaaaaaaceeeeiiiidnoooooouuuuuybsaaaaaaaceeeeiiiidnoooooouuuyybyRr                                 ';

    $slug = str_replace(["-----", "----", "---", "--"], "-",
        str_replace(" ", "_",
            // trim(strtr(utf8_decode($string), utf8_decode($formats), $replace))
            trim(strtr(new_utf8_decode($string), new_utf8_decode($formats), $replace))
        )
    );

    $slug = $slug . $randomSufix;

    if ($prefix) {
        return $prefix.$slug;
    }
    return $slug;
}

/**
 * Generate a slug from a given string by removing special characters and spaces, 
 * converting accented characters to their ASCII equivalents, and converting to 
 * lowercase. An optional prefix can be added to the slug, and an optional random 
 * suffix of length 5 can be added.
 *
 * @param string $string The string to generate the slug from.
 * @param string|null $prefix An optional prefix to add to the slug.
 * @param bool|null $addRandomSufix Whether to add a random suffix to the slug.
 * @return string The generated slug.
 */
function generate_slug(string $string, ?string $prefix = null, ?bool $addRandomSufix = false): string
{

    $randomSufix = "";
    if ($addRandomSufix) {
        $randomSufix = "_" .randomChars(5);
    }


    // Remove espaços antes e depois
    $string = trim($string);
    // Converte caracteres acentuados para suas versões sem acento
    $slug = iconv('UTF-8', 'ASCII//TRANSLIT', $string);

    // Substitui espaços por hifens
    $slug = str_replace(' ', '-', $slug);

    // Remove caracteres especiais e de pontuação
    $slug = preg_replace('/[^A-Za-z0-9\-]/', '', $slug);

    // Converte para minúsculas
    $slug = strtolower($slug);

    // Remove hifens duplicados
    $slug = preg_replace('/-+/', '-', $slug);

    $slug = $slug . $randomSufix;

    if ($prefix) {
        return $prefix.$slug;
    }
    return $slug;
}


function sanitizeSafeHtml(?string $html): string
{
    if (!isset($html) || trim($html) === '') {
        return '';
    }

    $config = \HTMLPurifier_Config::createDefault();
    
    // 1. Defina quais tags HTML e atributos são permitidos
    // O Suneditor gera muitas tags de formatação. Ajuste conforme sua necessidade.
    $config->set('HTML.Allowed', 'p,br,b,i,u,strong,em,strike,ul,ol,li,a[href|target],span[style],div[style],h1,h2,h3,h4,h5,h6,blockquote,table,tr,td,th,tbody,thead');
    
    // 2. Se o Suneditor usa estilos inline (cores, alinhamento), permita propriedades CSS específicas
    $config->set('CSS.AllowedProperties', 'text-align, color, background-color, font-size, font-weight, text-decoration');
    
    // 3. Segurança extra contra links maliciosos
    $config->set('URI.AllowedSchemes', ['http' => true, 'https' => true, 'mailto' => true]);

    // $config->set('AutoFormat.AutoParagraph', true);

    $purifier = new \HTMLPurifier($config);
    
    return $purifier->purify($html);
}


function getCleanHtmlText(?string $text, ?bool $isPurified = false): string
{
    if (!isset($text) || trim($text) === '') {
        return '';
    }

    if (!$isPurified) {
        // 1. Reverte o htmlspecialchars antigo que foi utilizado por meio da função noHtml: transforma &lt;h2&gt; de volta em <h2>
        $htmlDecoded = htmlspecialchars_decode($text, ENT_QUOTES | ENT_HTML5);
        
        // 2. Agora que temos as tags reais, passamos pelo Purifier.
        // Isso garante que se houver algum script malicioso escondido nos
        // registros antigos, ele será removido antes da exibição.
        $text = sanitizeSafeHtml($htmlDecoded);
    }
    
    return $text;
}

function noHtml(?string $string): string
{
    
    if (!isset($string)) {
        return '';
    }
    
    $newline = ["\n", "\r\n", "\r"];
    $flagsNewlines = ["linuxbreak", "windowsbreak", "macbreak"];
    $string = str_replace($newline, $flagsNewlines, (string)$string);
    
    $string = preg_replace('/[^\PCc^\PCn^\PCs]/u', '', (string)$string); /* Remoção de caracteres invisíveis */

    $string = str_replace($flagsNewlines, $newline, (string)$string);

    $string = htmlspecialchars((string)$string, ENT_QUOTES | ENT_HTML5, 'UTF-8');

    // return trim(filter_var($string, FILTER_DEFAULT));
    return trim(filter_var($string, FILTER_UNSAFE_RAW));
}




function toHtml(string $string): string
{
    $tags = array(
        htmlentities("<script>"), 
        htmlentities("</script>"),
        "<script>", 
        "</script>"
    );

    $string = str_replace($tags, "[script]", (string)$string);
    
    $transTbl = get_html_translation_table(HTML_ENTITIES);
    $transTbl = array_flip($transTbl);
    // return strtr($string, $transTbl);
    return getPlainText(strtr($string, $transTbl));
}


/**
 * hasFormatBar
 * Retorna se a barra de formatação de textos está habilitada para o $target informado
 * Targets permitidos: %oco% | %mural%
 * @param array $config
 * @param string $target
 * 
 * @return bool
 */
function hasFormatBar(array $config, string $target): bool
{
    $targets = ["%oco%", "%mural%"];
    if (!in_array($target, $targets)) {
        return false;
    }
    
    if (strpos($config['conf_formatBar'], $target)) {
        return true;
    }
    return false;
}


function isIn(int $pattern, ?string $values = null): bool
{

    if (!isset($values)) {
        return false;
    }
    
    if (strpos((string)$values, ",")) {
        $valuesArray = explode(",", $values);

        for ($i = 0; $i < count($valuesArray); $i++) {
            if ($valuesArray[$i] == (int) $pattern) {
                return true;
            }
        }
    } 
    
    if ($values == (int) $pattern) {
        return true;
    }
    return false;
}


/**
 * randomChars
 * Retorna uma string aleatória de acordo com o tamanho informado
 * @param int|null $iterations
 * 
 * @return string
 */
function randomChars (?int $iterations = 10): string
{
    $characters = '0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ';
    $charactersLength = strlen((string)$characters);
    $randomString = '';
    for ($i = 0; $i < $iterations; $i++) {
        $randomString .= $characters[rand(0, $charactersLength - 1)];
    }
    return $randomString;
}


function random(): string
{
    $rand = "";
    for ($i = 0; $i < 10; $i++) {
        $rand .= mt_rand(1, 300);
    }
    return ($rand);
}

function random64() {
    return base64_encode(random_bytes(20));
}


/**
 * asEquals
 * Compara dois valores em strings para saber se são compatíveis
 * Para manter a compatibilidade com versões anteriores, vários tipos de comparação
 * são realizados
 *
 * @param mixed $fromUrl
 * @param mixed $fromDB
 * 
 * @return bool
 */
function asEquals($fromUrl, $fromDB): bool 
{
    if ($fromUrl == $fromDB) {
        return true;
    } else if (str_replace(" ", "+", $fromUrl) == $fromDB) {
        return true;
    } else if (urlencode($fromUrl) == $fromDB) {
        return true;
    } else if (urldecode($fromUrl) == $fromDB) {
        return true;
    } else if (noHtml($fromUrl) == $fromDB) {
        return true;
    }
    return false;
}


/**
 * Generates an array of random values.
 *
 * @param int $charCount The length of each random value.
 * @param int $elementCount The number of random values to generate.
 * @param string $prefix The prefix to prepend to each random value. (Optional)
 * @param string $function The function to apply to each random value. (Optional, default: 'mb_strtoupper')
 * @return array The array of randomly generated values.
 */
function generateRandomArray(int $charCount, int $elementCount, string $prefix = '', string $function = 'mb_strtoupper'): array
{
    $randomArray = [];

    while (count($randomArray) < $elementCount) {
        // $randomValue = $function($prefix . generateRandomValue($charCount));
        $randomValue = $function($prefix . randomChars($charCount));
        
        if (!in_array($randomValue, $randomArray)) {
            $randomArray[] = $randomValue;
        }
    }

    return $randomArray;
}


function transbool(int $bool): string
{
    if ($bool == 0) {
        return trans('NOT');
    }
    if ($bool == 1) {
        return trans('YES');
    }
    return $bool;
}

function transvars(string $msg, array $arrayEnv): string
{
    foreach ($arrayEnv as $id => $var) {

        if (!is_array($var)) {
            $msg = str_replace($id, (string)$var, $msg);
        } else {
            
            foreach ($var as $k => &$v) {
                $msg = str_replace($id, (string)$v, $msg);
            }
        }
    }
    return $msg;
}


/**
 * Faz o envio dos e-mails nas opções das ocorrências - Essa função será removida em breve
 */
function mail_send(array $mailConf, string $to, ?string $cc, string $subject, string $body, string $replyto, array $envVars)
{
    if (!$mailConf['mail_send']) {
        return true;
    }    

    if (is_file("./.root_dir")) {
        if (!class_exists(PHPMailer::class)) {
            require __DIR__ . "/../../api/ocomon_api/vendor/phpmailer/phpmailer/src/Exception.php";
            require __DIR__ . "/../../api/ocomon_api/vendor/phpmailer/phpmailer/src/PHPMailer.php";
            require __DIR__ . "/../../api/ocomon_api/vendor/phpmailer/phpmailer/src/SMTP.php";
        }
    } else {
        if (!class_exists(PHPMailer::class)) {
            require __DIR__ . "/../../api/ocomon_api/vendor/phpmailer/phpmailer/src/Exception.php";
            require __DIR__ . "/../../api/ocomon_api/vendor/phpmailer/phpmailer/src/PHPMailer.php";
            require __DIR__ . "/../../api/ocomon_api/vendor/phpmailer/phpmailer/src/SMTP.php";
        }
    }
    
    $mail = new PHPMailer;
    //Tell PHPMailer to use SMTP
    //$mail->isSMTP();
    if ($mailConf['mail_issmtp']) {
        $mail->IsSMTP();
    }

    //Enable SMTP debugging
    // 0 = off (for production use)
    // 1 = client messages
    // 2 = client and server messages
    $mail->SMTPDebug = 0;
    //Set the hostname of the mail server
    $mail->Host = $mailConf['mail_host']; // specify main and backup server
    // use
    // $mail->Host = gethostbyname('smtp.gmail.com');
    // if your network does not support SMTP over IPv6
    $mail->Port = $mailConf['mail_port'];
    //Set the encryption system to use - ssl (deprecated) or tls
    $mail->SMTPSecure = $mailConf['mail_secure'];
    //Whether to use SMTP authentication
    //$mail->SMTPAuth = true;
    $mail->SMTPAuth = $mailConf['mail_isauth']; // turn on SMTP authentication

    $mail->CharSet = 'UTF-8';
    // $mail->setLanguage = 'br';
    $mail->Encoding = 'base64';

    //Username to use for SMTP authentication - use full email address for gmail
    $mail->Username = $mailConf['mail_user']; // SMTP username
    //Password to use for SMTP authentication
    $mail->Password = $mailConf['mail_pass']; // SMTP password
    //Set who the message is to be sent from
    $mail->setFrom($mailConf['mail_from'], $mailConf['mail_from_name']);
    //Set an alternative reply-to address
    //Set who the message is to be sent to

    $mail->AddReplyTo($replyto, $mailConf['mail_from_name']);

    $mail->msgHTML(nl2br(transvars($body, $envVars)));

    //Replace the plain text body with one created manually
    $mail->AltBody = nl2br(transvars($body, $envVars));

    $recipients = 1;
    $sepTo = explode(",", $to);
    if (is_array($sepTo)) {
        $recipients = count($sepTo);
    }

    for ($i = 0; $i < $recipients; $i++) {
        $mail->AddAddress(trim($sepTo[$i]));
    }

    if (isset($cc) && $cc != "") {

        $sepCC = explode(",", $cc);

        $copies = 1;
        if (is_array($sepCC)) {
            $copies = count($sepCC);
        }

        for ($i = 0; $i < $copies; $i++) {
            $mail->AddCC(trim($sepCC[$i]));
        }
    }

    $mail->Subject = transvars($subject, $envVars);

    if (!$mail->Send()) {
        
        throw new \Exception($mail->ErrorInfo);
    
        // echo "A mensagem não pôde ser enviada. <p>";
        // echo "Mailer Error: " . $mail->ErrorInfo;
        // // exit;
        // return false;
    }
    return true;
}


/**
 * Groups an array of associative arrays by a specified key and calculates the sum of a specified key in each group.
 *
 * @param array $array The array of associative arrays to group and sum.
 * @param string $key The key to group the arrays by.
 * @param string $sumKey The key to calculate the sum of in each group.
 * @return array The grouped and summed array.
 */
function array_group_sum(array $array, string $key, string $sumKey): array
{
    $result = [];
    foreach ($array as $value) {
        if (array_key_exists($value[$key], $result)) {
            $result[$value[$key]][$sumKey] += $value[$sumKey];
        } else {
            $result[$value[$key]] = $value;
            $result[$value[$key]][$sumKey] = $value[$sumKey];
        }
    }
    return array_values($result);
}


/**
 * arraySortByColumn
 * Ordena um array a partir da coluna informada
 *
 * @param array $array
 * @param string $column
 * @param int $dir
 * 
 * @return array
 */
function arraySortByColumn (array $array, string $column, int $dir = SORT_ASC, ?int $sortType = SORT_STRING): array
{
    $sortArray = array();
    foreach ($array as $key => $row) {
        $sortArray[$key] = strtolower($row[$column]);
    }
    array_multisort($sortArray, $dir, $sortType, $array);
    return $array;
}


/**
 * array_key_exists_recursive
 *
 * @param mixed $key
 * @param array $array
 * 
 * @return bool
 */
function array_key_exists_recursive ($key, array $array): bool
{
    if (array_key_exists($key, $array)) {
        return true;
    }
    foreach($array as $k => $value) {
        if (is_array($value) && array_key_exists_recursive($key, $value)) {
            return true;
        }
    }
    return false;      
}



/**
 * strToTags
 * Recebe uma string separada por vírgula
 * Retorna cada item como um badge
 * @param string|null $tags
 * @param int $breakLine : quebra de linha a partir da quantidade $breakLine de tags
 * @param string|null $class : classe de cor para ser aplicada nos badges: padrão 'info'
 * @param string|null $eventClass : classe referencia para eventos javascript
 * @param string|null $faIcon : classe font awesome para o final do label
 * @return string
 */
function strToTags(?string $tags = null, int $breakLine = 0, ?string $class = 'info', ?string $eventClass = 'input-tag-link', ?string $faIcon = ""): string
{
    if (!$tags) {
        return '';
    }

    $icon = "";
    if (isset($faIcon) && !empty($faIcon)) {
        $icon = '&nbsp;<i class="' . $faIcon . '"></i>';
    }
    
    $badge = "";
    $tags = filter_var($tags, FILTER_SANITIZE_FULL_SPECIAL_CHARS);
    
    $arrayTags = explode(',',(string)$tags);
    sort($arrayTags, SORT_LOCALE_STRING);

    $i = 0;
    foreach ($arrayTags as $tag) {
        $badge .= '<span class="badge badge-' . $class . ' p-2 mr-1 my-1 ' . $eventClass . '" data-tag-name="' . urlencode($tag) . '" data-tag-name-raw="' . $tag . '">' . $tag . $icon . '</span>' 
            . ($breakLine > 0 && ($i % $breakLine) == 0 ? '<br />' : '');
        $i++;
    }

    return $badge;
}


/**
 * tagsRemoved
 * Compara duas strings separadas por vírgula e retorna os itens removidos da primeira string, se for o caso
 * @param string|null $tagsBase
 * @param string|null $tagsCurrent
 * 
 * @return string
 */
function tagsRemoved (?string $tagsBase, ?string $tagsCurrent): string
{
    $arrayBase = explode(',', (string)$tagsBase);
    $arrayCurrent = explode(',', (string)$tagsCurrent);
    $removed = array_diff($arrayBase, $arrayCurrent);

    $joinRemoved = implode(',', $removed);
    return $joinRemoved;
}

/**
 * tagsAdded
 * Compara duas strings separadas por vírgula e retorna os itens adicionados com relacao a primeira string, se for o caso
 * @param string|null $tagsBase
 * @param string|null $tagsCurrent
 * 
 * @return string
 */
function tagsAdded (?string $tagsBase, ?string $tagsCurrent): string
{
    $arrayBase = explode(',', (string)$tagsBase);
    $arrayCurrent = explode(',', (string)$tagsCurrent);
    $added = array_diff($arrayCurrent, $arrayBase);

    $joinAdded = implode(',', $added);
    return $joinAdded;
}




/**
 * subtract_array
 * Faz a mesma operação do array_diff mas consegue distinguir os valores duplicados
 * Considera cada valor duplicado como independente
 *
 * @param array $array1
 * @param array $array2
 * 
 * @return array
 */
function subtract_array(array $array1, array $array2): array
{
    foreach ($array2 as $item) {
        $key = array_search($item, $array1);
        if ( $key !== false ) {
            unset($array1[$key]);
        }
    }
    return array_values($array1);
}

/**
 * valuesRemoved
 * Compara dois arrays e retorna os valores removidos do primeiro array, se for o caso
 * @param array $valuesBase
 * @param array $valuesCurrent
 * 
 * @return array
 */
function valuesRemoved (array $valuesBase, array $valuesCurrent): array
{
    // $removed = array_diff($valuesBase, $valuesCurrent);
    /* Considera os valores duplicados de forma independente */
    $removed = subtract_array($valuesBase, $valuesCurrent);
    
    return $removed;
}

/**
 * valuesAdded
 * Compara dois array e retorna os valores adicionados, se for o caso
 * @param array $valuesBase
 * @param array $valuesCurrent
 * 
 * @return array
 */
function valuesAdded (array $valuesBase, array $valuesCurrent): array
{
    // $added = array_diff($valuesCurrent, $valuesBase);
    /* Considera os valores duplicados de forma independente */
    $added = subtract_array($valuesCurrent, $valuesBase);
    
    return $added;
}





/**
 * keyPairsToHtmlAttrs
 * Recebe uma string com pareamento do tipo chave=valor
 *
 * @param string|null $keyPairs
 * 
 * @return string
 */
function keyPairsToHtmlAttrs (?string $keyPairs = null): string
{
    if (!$keyPairs) {
        return '';
    }
    $parseAttributes = "";
    $inlineAttributes = "";
    $arrayAttributes = [];

    $keyPairs = trim(noHtml($keyPairs));
    $keyPairs = str_replace(" ", "", $keyPairs);

    $parseAttributes = str_replace(",", "&", $keyPairs);

    parse_str($parseAttributes, $arrayAttributes);
							
    foreach ($arrayAttributes as $attr => $value) {
        if (strlen((string)$inlineAttributes)) $inlineAttributes .= " ";
        $inlineAttributes .= $attr . "=" . '"' . $value . '"';
    }

    return $inlineAttributes;
}


function isImage(string $type)
{
    if (eregi("^image\/(pjpeg|jpeg|png|gif|x-ms-bmp)$", $type)) {
        return true;
    }
    return false;
}

function noSpace(string $word)
{
    $newWord = trim(str_replace(" ", "_", $word));
    return $newWord;
}

/**
 * Realiza a validação dos tipos de arquivos permitidos de acordo com o mimetype e tamanho
 */
function upload(string $imgFile, array $config, string $fileTypes = "%%IMG%", $fileAttributes = "")
{

    include __DIR__ . "/" . "../languages/" . $_SESSION['s_language'];

    if (empty($fileAttributes))
        $fileAttributes = $_FILES[$imgFile];
    $arquivo = ($_FILES && isset($_FILES[$imgFile]) ? $fileAttributes : false);

    $maxFileSize = ($config["conf_upld_size"] / 1024) . "kbytes";
    $saida = "OK";

    if ($arquivo) {
        
        if ($arquivo['error'] == 2) {
            return trans('FILE_TOO_HEAVY') . ". " . trans('LIMIT') . ": " . $maxFileSize;
        }
        
        $erro = array();
        $mime = array();
        $type = explode("%", $fileTypes);
        // reIndexArray($type);
        $type = array_values(array_filter($type));

        /* A serem testados de acordo com o permitido na configuração geral */
        $mime['PDF'] = "application\/pdf";
        $mime['TXT'] = "text\/plain";
        $mime['RTF'] = "application\/rtf";
        $mime['HTML'] = "text\/html";
        $mime['WAV'] = "audio\/(x-wav|wav)";
        $mime['IMG'] = "image\/(pjpeg|jpeg|png|gif|x-ms-bmp)";
        $mime['ODF'] = "application\/vnd.oasis.opendocument.(text|spreadsheet|presentation|graphics)";
        $mime['OOO'] = "application\/vnd.sun.xml.(writer|calc|draw|impress)";
        $mime['MSO'] = "application\/(msword|vnd.ms-excel|vnd.ms-powerpoint)";
        $mime['NMSO'] = "application\/vnd.openxmlformats-officedocument.(wordprocessingml.document|spreadsheetml.sheet|presentationml.presentation|presentationml.slideshow)";

        $typeOK = false;
        $types = "";
        for ($i = 0; $i < count($type); $i++) {
            if (strlen((string)$types) > 0) {
                $types .= ", ";
            }
            if ($type[$i] == "IMG") {
                $types .= "jpeg, png, gif, bmp";
            } else
            if ($type[$i] == "PDF") {
                $types .= "pdf";
            } else
            if ($type[$i] == "TXT") {
                $types .= "txt";
            } else
            if ($type[$i] == "RTF") {
                $types .= "rtf";
            } else
            if ($type[$i] == "HTML") {
                $types .= "html";
            } else
            if ($type[$i] == "WAV") {
                $types .= "wav";
            } else
            if ($type[$i] == "ODF") {
                $types .= "odt, ods, odp, odg";
            } else
            if ($type[$i] == "OOO") {
                $types .= "sxw, sxc, sxi, sxd";
            } else
            if ($type[$i] == "MSO") {
                $types .= "doc, xls, ppt";
            } else
            if ($type[$i] == "NMSO") {
                $types .= "docx, xlsx, pptx, ppsx";
            }

            if (preg_match("/^" . $mime[$type[$i]] . "$/i", $arquivo["type"])) {
                $typeOK = true;
            }
        }

        if (!$typeOK) {
            $erro[] = trans('UPLOAD_TYPE_NOT_ALLOWED') . $types;
        } else {
            // Verifica tamanho do arquivo
            if ($arquivo["size"] >= $config["conf_upld_size"]) {
                $erro[] = trans('FILE_TOO_HEAVY') . ". " . trans('LIMIT') . ": " . $maxFileSize;
            } else
            
            if (preg_match("/^image\/(pjpeg|jpeg|png|gif|bmp)$/i", $arquivo["type"])) {
                // Se for imagem
                $tamanhos = getimagesize($arquivo["tmp_name"]);
                // Verifica largura
                if ($tamanhos[0] > $config["conf_upld_width"]) {
                    $erro[] = trans('WIDTH_TOO_LARGE') . " " . $config["conf_upld_width"] . " pixels";
                }
                // Verifica altura
                if ($tamanhos[1] > $config["conf_upld_height"]) {
                    $erro[] = trans('HEIGHT_TOO_LARGE') . " " . $config["conf_upld_height"] . " pixels";
                }
            }
        }
        if (sizeof($erro)) {
            $saida = "";
            foreach ($erro as $err) {
                $saida .= "<hr>" . $err;
            }
        }
        if ($arquivo && !sizeof($erro)) {
            $saida = "OK";
        }
    } else {
        $saida = "File error!";
    }
    return $saida;
}


//Destaca as entradas '$string' em um texto '$texto' passado
function destaca(string $string, string $texto): string
{
    $string .= "|" . noHtml($string) . "|" . toHtml($string);

    $pattern = explode("|", $string);
    $pattern = array_unique($pattern);
    $destaque = array();

    // reIndexArray($pattern);
    $pattern = array_values($pattern);

    $texto2 = toHtml(strtolower((string)$texto));

    for ($i = 0; $i < count($pattern); $i++) {
        $destaque = "<mark><span class='text-dark bg-warning p-1'>" . $pattern[$i] . "</span></mark>";
        $texto2 = str_replace(strtolower((string)$pattern[$i]), strtolower((string)$destaque), $texto2);
    }
    return $texto2;
}




/**
 * isValidDate
 * Verifica se a data é válida de acordo com o formato informado
 *
 * @param string $date
 * @param string $format
 * 
 * @return bool
 */
function isValidDate(string $date, string $format = 'd/m/Y'): bool
{
    $dateTime = DateTime::createFromFormat($format, $date);
    
    if ($dateTime === false) {
        return false;
    }
    $errors = $dateTime->getLastErrors();
    
    if (is_array($errors)) {
        return $errors['warning_count'] === 0 && $errors['error_count'] === 0;
    }
    return true;
}


/**
 * daysFromDate
 * Retorna a quantidade de dias passados a partir de uma data informada (data no passado). 
 * @param string $baseDate
 * 
 * @return int
 */
function daysFromDate (string $baseDate, ?string $format = "Y-m-d H:i:s"): int
{
    if (!isValidDate($baseDate, $format)) {
        echo "wrong date format! Expected: " . $format;
        return 0;
    }

    $dateA = new DateTime($baseDate);
    $now = new DateTime();

    if ($dateA > $now) {
        return 0;
    }

    return $dateA->diff($now)->days;
}




/**
 * isWeekendDay
 * Retorna se a data informada é um sábado ou um Domingo
 *
 * @param string $date
 * 
 * @return bool
 */
function isWeekendDay (string $date) : bool
{
    $day = date("l", strtotime($date));
    if ($day == "Saturday" || $day == "Sunday") {
        return true;
    }
    return false;
}


/**
 * weekendsInPeriod
 * Retorna o número de Sábados e Domingos de um dado período
 *
 * @param string $pastDate
 * @param string|null $referenceDate
 * 
 * @return int
 */
function weekendDaysInPeriod (string $pastDate, ?string $referenceDate = null): int
{
    if (!$referenceDate) {
        $referenceDate = date('Y-m-d H:i:s');
    }
    
    $countWeekendDay = 0;

    $period = new DatePeriod(
        new DateTime($pastDate),
        new DateInterval('P1D'),
        new DateTime($referenceDate)
    );
    foreach ($period as $key => $value) {
        if ($value->format('N') >= 6) {
            $countWeekendDay++;
        } 
    }

    /* Se a data final do período for fim de semana o loop acima não contabiliza. Então checo a seguir: */
    $countWeekendDay = (isWeekendDay($referenceDate) ? $countWeekendDay + 1 : $countWeekendDay);
    
    return $countWeekendDay;
}





/**
 * addDaysToDate
 * Retorna uma nova data com a soma do total de dias informados
 *
 * @param string $baseDate
 * @param int $daysToAdd
 * @param bool|null $onlyBusinesDay: nesse caso considera apenas os dias entre segunda e sexta
 * 
 * @return string
 */
function addDaysToDate(string $baseDate, int $daysToAdd, ?bool $onlyBusinesDay = null): string
{
    if (!isValidDate($baseDate, 'Y-m-d H:i:s')) {
        return 'Invalid date format';
    }

    if ($daysToAdd == 0) {
        return $baseDate;
    }

    $objBaseDate = new DateTime($baseDate);
    
    if ($onlyBusinesDay) {
        $i = 0;
        while ($i < $daysToAdd) {
            $newDate = date_add($objBaseDate, new DateInterval('P1D'));
            $testDate = date_format($newDate, "Y-m-d H:i:s");
            if (!isWeekendDay($testDate)) {
                $i++;
            }
        }
        
        $newDate = date_format($newDate, "Y-m-d H:i:s");
        return $newDate;

    } else {
        $newDate = date_add($objBaseDate, new DateInterval('P'.$daysToAdd.'D'));
        $newDate = date_format($newDate, "Y-m-d H:i:s");
    }
    
    return $newDate;
}


/**
 * subDaysFromDate
 * Retorna uma nova data reduzidos o total de dias informados
 *
 * @param string $baseDate
 * @param int $daysToSub
 * @param bool|null $onlyBusinesDay: nesse caso considera apenas os dias entre segunda e sexta
 * 
 * @return string
 */
function subDaysFromDate(string $baseDate, int $daysToSub, ?bool $onlyBusinesDay = null): string
{
    if (!isValidDate($baseDate, 'Y-m-d H:i:s')) {
        return 'Invalid date format';
    }

    if ($daysToSub == 0) {
        return $baseDate;
    }
    $objBaseDate = new DateTime($baseDate);
    $testDate = "";
    
    if ($onlyBusinesDay) {
        $i = 0;
        while ($i < $daysToSub) {
            
            $lastDay = $i == ($daysToSub - 1);
            $dayBeforeLastDay = $i == ($daysToSub - 2);
            
            $newDate = date_sub($objBaseDate, new DateInterval('P1D'));
            $testDate = date_format($newDate, "Y-m-d H:i:s");
            /** Se for final de semana a contagem é desconsiderada - a menos que seja nos dois ultimos dias do loop pois o 
             * chamado pode ter sido encerrado em fim de semana.
             * O objetivo da função é obter a data de corte para saber que chamados podem ser avaliados de forma automática
             * ou pelo solicitante
             */
            if (!isWeekendDay($testDate) || $lastDay || $dayBeforeLastDay) {
                $i++;
            }
            // if (!isWeekendDay($testDate)) {
            //     $i++;
            // }
        }
        
        $newDate = date_format($newDate, "Y-m-d H:i:s");
        return $newDate;

    } else {
        $newDate = date_sub($objBaseDate, new DateInterval('P'.$daysToSub.'D'));
        $newDate = date_format($newDate, "Y-m-d H:i:s");
    }
    
    return $newDate;
}

/**
 * Realiza a validação por expressão regular
 * @param string $campo: label/rótulo do campo - será utilizado para indicar ao usuário qual é o campo
 * @param mixed $valor: O valor a ser validado
 * @param string $tipo: O tipo para o qual o valor será verificado - ver a listagem possível
 * @param string $err: Variável que recebe a Mensagem de retorno por referência 
 * @param string $msg: Mensagem de retorno personalizada
 */
function valida(string $campo, mixed $valor, $tipo, bool $obrigatorio, &$err, $msg = '')
{

    include __DIR__ . "/" . "../languages/" . $_SESSION['s_language'];

    $LISTA = array();
    $LISTA['INTFULL'] = "/^\d*$/"; //INTEIRO QUALQUER
    $LISTA['INTEIRO'] = "/^[1-9]\d*$/"; //NAO INICIADOS POR ZERO
    $LISTA['MAIL'] = "/^[\w!#$%&'*+\/=?^`{|}~-]+(\.[\w!#$%&'*+\/=?^`{|}~-]+)*@(([\w-]+\.)+[A-Za-z]{2,6}|\[\d{1,3}(\.\d{1,3}){3}\])$/";
    $LISTA['MAILMULTI'] = "/^([\w!#$%&'*+\/=?^`{|}~-]+(\.[\w!#$%&'*+\/=?^`{|}~-]+)*@(([\w-]+\.)+[A-Za-z]{2,6}|\[\d{1,3}(\.\d{1,3}){3}\]))(\,\s?([\w!#$%&'*+\/=?^`{|}~-]+(\.[\w!#$%&'*+\/=?^`{|}~-]+)*@(([\w-]+\.)+[A-Za-z]{2,6}|\[\d{1,3}(\.\d{1,3}){3}\]))+)*$/";
    $LISTA['DATA'] = "/^((0?[1-9]|[12]\d)\/(0?[1-9]|1[0-2])|30\/(0?[13-9]|1[0-2])|31\/(0?[13578]|1[02]))\/(19|20)?\d{2}$/";
    $LISTA['DATA_'] = "/^((0?[1-9]|[12]\d)\-(0?[1-9]|1[0-2])|30\-(0?[13-9]|1[0-2])|31\-(0?[13578]|1[02]))\-(19|20)?\d{2}$/";
    $LISTA['DATAHORA'] = "/^(((0?[1-9]|[12]\d)\/(0?[1-9]|1[0-2])|30\/(0?[13-9]|1[0-2])|31\/(0?[13578]|1[02]))\/(19|20)?\d{2})[ ]([0-1]\d|2[0-3])+:[0-5]\d:[0-5]\d$/";
    $LISTA['MOEDA'] = "/^\d{1,3}(\.\d{3})*\,\d{2}$/";
    $LISTA['MOEDASIMP'] = "/^\d*\,\d{2}$/";
    $LISTA['ETIQUETA'] = "/^[1-9]\d*(\,\d+)*$/"; //expressão para validar consultas separadas por vírgula;
    $LISTA['ALFA'] = "/^[A-Z]|[a-z]([A-Z]|[a-z])*$/";
    $LISTA['ALFANUM'] = "/^([A-Z]|[a-z]|[0-9])([A-Z]|[a-z]|[0-9])*\.?([A-Z]|[a-z]|[0-9])([A-Z]|[a-z]|[0-9])*$/"; //Valores alfanuméricos aceitando separação com no máximo um ponto.
    $LISTA['ALFAFULL'] = "/^[\w!#$%&'*+\/=?^`{|}~-]+(\.[\w!#$%&'*+\/=?^`{|}~-]+)*$/";
    $LISTA['FONE'] = "/^(([+][\d]{2,2})?([-]|[\s])?[\d]*([-]|[\s])?[\d]+)+([,][\s]([+][\d]{2,2})?([-]|[\s])?[\d]*([-]|[\s])?[\d]+)*$/";
    $LISTA['COR'] = "/^([#]([A-F]|[a-f]|[\d]){6,6})|([I][M][G][_][D][E][F][A][U][L][T])$/";
    $LISTA['USUARIO'] = "/^([0-9a-zA-Z]+([_.-]?[0-9a-zA-Z]+))$/";

    $LISTA['ANO'] = "/^\d{4}$/"; //var regANO = /^\d{4}$/;

    $ERRO = array();
    $ERRO['OBRIGATORIO'] = "O campo " . $campo . " é obrigatório!";
    $ERRO['INTFULL'] = "O campo " . $campo . " deve conter apenas numeros inteiros!";
    $ERRO['INTEIRO'] = "O campo " . $campo . " deve conter apenas numeros inteiros não iniciados por ZERO!";
    $ERRO['MAIL'] = "Formato de e-mail inválido para o campo {$campo}";
    $ERRO['MAILMULTI'] = trans('INVALID_EMAIL_FORMAT');
    $ERRO['DATA'] = "Formato de data invalido! dd/mm/aaaa";
    $ERRO['DATA_'] = "Formato de data invalido! dd-mm-aaaa";
    $ERRO['DATAHORA'] = "Formato de data invalido! dd/mm/aaaa H:m:s";
    $ERRO['MOEDA'] = "Formato de moeda inválido!";
    $ERRO['MOEDASIMP'] = "Formato de moeda inválido! XXXXXX,XX";
    $ERRO['ETIQUETA'] = "o Formato do campo " . $campo . " deve ser de valores inteiros não iniciados por Zero e separados por vírgula!";
    $ERRO['ALFA'] = "Esse o campo " . $campo . " só aceita carateres do alfabeto sem espaços!";
    $ERRO['ALFANUM'] = "O campo " . $campo . " só aceita valores alfanuméricos sem espaços ou separados por um ponto(no máximo um)!";
    $ERRO['ALFAFULL'] = "O campo " . $campo . " só aceita valores alfanuméricos sem espaços!";
    $ERRO['FONE'] = "O campo " . $campo . " só aceita valores formatados para telefones (algarismos, traços e espaços) separados por vírgula.";
    $ERRO['COR'] = "O campo " . $campo . " só aceita valores formatados para cores HTML! Ex: #FFCC99";
    $ERRO['USUARIO'] = "O campo " . $campo . " não está no formato aceito.";
    $ERRO['ANO'] = "O campo " . $campo . " não está no formato aceito.";

    if ($LISTA[$tipo] == '') {
        print "ÍNDICE INVÁLIDO!";
        return false;
    }
    
    if ($obrigatorio) {
        if ($valor == '') {
            $err = ($msg == "") ? $ERRO['OBRIGATORIO'] : $msg;
            return false;
        }
        if (preg_match($LISTA[$tipo], $valor)) {
            return true;
        } 
        $err = ($msg == "") ? $ERRO[$tipo] : $msg;
        return false;
    }
    
    if ($valor != '') {
        if (preg_match($LISTA[$tipo], $valor)) {
            return true;
        }

        $err = ($msg == "") ? $ERRO[$tipo] : $msg;
        return false;
    }
    return true;
}


function getDirFileNames(string $dir, string $ext = 'php'): array
{
    $files = [];
    
    // 1. Segurança: Resolve o caminho absoluto e previne Path Traversal básico (ex: '../../')
    $realPath = realpath($dir);
    
    // Valida se o diretório existe e é válido
    if ($realPath === false || !is_dir($realPath)) {
        return $files;
    }

    // 2. Prepara as extensões permitidas (suporta o formato antigo 'php|txt')
    $allowedExts = array_map('strtolower', explode('|', $ext));

    // 3. Lê o diretório de forma mais direta que opendir/readdir
    $scannedFiles = scandir($realPath);
    if ($scannedFiles === false) {
        return $files;
    }

    foreach ($scannedFiles as $file) {
        // 4. Early return: pula as pontuações, index.php e subdiretórios rapidamente
        if ($file === '.' || $file === '..' || $file === 'index.php' || is_dir($realPath . DIRECTORY_SEPARATOR . $file)) {
            continue;
        }

        // 5. Segurança: Extrai a extensão nativamente ao invés de usar Regex
        $fileExt = strtolower(pathinfo($file, PATHINFO_EXTENSION));

        // Verifica se a extensão do arquivo está entre as permitidas
        if (in_array($fileExt, $allowedExts, true)) {
            $files[] = $file;
        }
    }

    return $files;
}

function isPar(int $number): bool
{ 
    if($number % 2 == 0){ 
        return true;
    } 
    return false;
} 

function isImpar(int $number): bool
{ 
    if($number % 2 == 0){ 
        return false;
    } 
    return true;
} 


function isValidDomain(string $domain) {
    return preg_match('/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z0-9][a-z0-9-]{0,61}[a-z0-9]$/i', $domain);
}



/**
 * dbField
 *
 * @param mixed $field
 * @param mixed $type="int"|"text"|"date"|"float"
 * 
 */
function dbField(string $field, string $type="int") 
{

    $field = noHtml($field);

    if ($type == "int")
        return $field = ($field == '-1' || $field == 'null' || $field == '' ? 'null' : $field);

    if ($type == "float") {
        $field = str_replace(',','.', $field);
        return $field = ($field == '-1' || $field == 'null' || $field == '' ? 'null' : $field);
    }
        
    if ($type == "text")
        return $field = ($field == '-1' || $field == 'null' || $field == '' ? 'null' : "'$field'");

    if ($type == "date") {
        // $field = FDate($field);
        $field = dateDB($field, 1);
        return $field = ($field == '' || $field == '0000-00-00' || $field == '0000-00-00 00:00:00' ? 'null' : "'$field'");
    }
}



/**
 * csrf
 * @param string $sessionKey Indica uma chave específica para sessão
 *
 * @return void
 */
function csrf(string $sessionKey = 'csrf_token'): void
{
    $_SESSION[$sessionKey] = base64_encode(random_bytes(20));
}

/**
 * csrf_input
 * @param string $sessionKey Indica uma chave específica para sessão
 *
 * @return string
 */
function csrf_input(string $sessionKey = 'csrf_token'): string
{
    csrf($sessionKey);
    
    $inputs = "<input type='hidden' name='csrf' id='csrf' value='".($_SESSION[$sessionKey] ?? "")."'/>";
    $inputs .= "<input type='hidden' name='csrf_session_key' id='csrf_session_key' value='" . ($sessionKey ?? "") . "'/>";
    return $inputs;
}

/**
 * csrf_verify
 *
 * @param array $request
 * @param string $sessionKey Indica uma chave específica para sessão
 * 
 * @return bool
 */
function csrf_verify(array $request, string $sessionKey = 'csrf_token'): bool
{
    if (empty($_SESSION[$sessionKey]) || empty($request['csrf']) || $request['csrf'] != $_SESSION[$sessionKey]){
        return false;
    }
    csrf($sessionKey);
    return true;
}

/**
 * @param string $url
 */
function redirect(string $url): void 
{
    $url = htmlspecialchars($url, ENT_QUOTES, 'UTF-8');
    if (!headers_sent()) {
        header("HTTP/1.1 302 Redirect");
        header("Location: {$url}");
        exit();
    } else {
        // Lidar com a situação em que os headers já foram enviados
        echo '<script>window.location.href = "' . $url . '";</script>';
        exit();
    }
}

function reloadPage(): void {
    if (!headers_sent()) {
        header("HTTP/1.1 204 No Content");
        header("Refresh:0");
        exit();
    } else {
        // Lidar com a situação em que os headers já foram enviados
        echo '<script>window.location.reload();</script>';
        exit();
    }
}


/**
 * Retorna o nome do mês correspondente ao índice numérico recebido - valores de 1 a 12
 */
function getMonthLabel(int $monthIndex): string
{

    include __DIR__ . "/" . "../languages/" . $_SESSION['s_language'];

    $months = array();

    $months[1] = trans('JANUARY');
    $months[2] = trans('FEBRUARY');
    $months[3] = trans('MARCH');
    $months[4] = trans('APRIL');
    $months[5] = trans('MAY');
    $months[6] = trans('JUNE');
    $months[7] = trans('JULY');
    $months[8] = trans('AUGUST');
    $months[9] = trans('SEPTEMBER');
    $months[10] = trans('OCTOBER');
    $months[11] = trans('NOVEMBER');
    $months[12] = trans('DECEMBER');

    return $months[$monthIndex];
}


/**
 * Retorna o nome do tipo de assentamento de acordo com o indice informado 
 */
function getEntryType(int $entryIndex): string
{

    include __DIR__ . "/" . "../languages/" . $_SESSION['s_language'];

    $types = array();

    $types[0] = trans('ENTRY_TYPE_OPENING');
    $types[1] = trans('ENTRY_TYPE_EDITING');
    $types[2] = trans('ENTRY_TYPE_GET_TO_TREAT');
    $types[3] = trans('ENTRY_TYPE_JUSTIFYING');
    $types[4] = trans('ENTRY_TYPE_TECH_DESCRIPTION');
    $types[5] = trans('ENTRY_TYPE_SOLUTION_DESCRIPTION');
    $types[6] = trans('ENTRY_TYPE_OUT_OF_SCHEDULE');
    $types[7] = trans('ENTRY_TYPE_SCHEDULING');
    $types[8] = trans('ENTRY_TYPE_ADDITIONAL_INFO');
    $types[9] = trans('ENTRY_TYPE_TICKET_REOPENED');
    $types[10] = trans('ENTRY_TYPE_SUBTICKET_OPENED');
    $types[11] = trans('ENTRY_TYPE_TICKET_RELATION_REMOVED');
    $types[12] = trans('ENTRY_TYPE_TAG_EDITED');
    $types[13] = trans('ENTRY_TICKET_APPROVED');
    $types[14] = trans('ENTRY_TICKET_REJECTED');
    $types[15] = trans('ENTRY_TICKET_CLOSE');
    $types[16] = trans('ENTRY_SERVICE_DONE');
    $types[17] = trans('ROUTED_TO_OPERATOR_QUEUE');

    /* Alocação de recursos */
    $types[18] = trans('ENTRY_RESOURCE_ALLOCATED');
    /* Fluxo de autorização de atendimento */
    $types[19] = trans('ENTRY_REQUEST_AUTHORIZATION');
    $types[20] = trans('ENTRY_AUTHORIZATION_OR_REFUSE');

        /* Faixa de índices reservada em função customizações realizadas */
    $types[30] = trans('TICKET_AUTO_CLOSED_DUE_INACTIVITY');
    $types[31] = trans('ENTRY_REQUEST_FEEDBACK');
    $types[32] = trans('ENTRY_TICKET_OPEN_TO_THIRD_PARTY');
    $types[33] = trans('ENTRY_EMAIL_THREAD');
    $types[34] = trans('ENTRY_COST_SET_OR_UPDATED');
    $types[35] = trans('ENTRY_TICKET_FROM_BATCH_FILE');

    if (!array_key_exists($entryIndex, $types)) {
        return trans('ENTRY_TYPE_NOT_LABELED');
    }
    return $types[$entryIndex];
}

/**
 * Retorna o nome do tipo de operação para log, de acordo com o indice informado 
 */
function getOperationType(int $index): string
{

    include __DIR__ . "/" . "../languages/" . $_SESSION['s_language'];

    $types = array();

    $types[0] = trans('OPT_OPERATION_TYPE_OPEN');
    $types[1] = trans('OPT_OPERATION_TYPE_EDIT');
    $types[2] = trans('OPT_OPERATION_TYPE_ATTEND');
    $types[3] = trans('OPT_OPERATION_TYPE_REOPEN');
    $types[4] = trans('OPT_OPERATION_TYPE_CLOSE');
    $types[5] = trans('OPT_OPERATION_TYPE_ATTRIB');
    $types[6] = trans('OPT_OPERATION_SCHEDULE');
    $types[7] = trans('OPT_OPERATION_APPROVAL');
    $types[8] = trans('OPT_OPERATION_CLOSURE_REJECTED');
    $types[9] = trans('OPT_OPERATION_SERVICE_CLOSURE');

    /* Tipo customizado */
    $types[10] = trans('OPT_OPERATION_REQUEST_AUTHORIZATION');
    $types[11] = trans('OPT_OPERATION_AUTHORIZATION');
    $types[12] = trans('OPT_OPERATION_EDIT_CHANGE_COST');
    $types[13] = trans('OPT_OPERATION_AUTHORIZE_OR_REFUSE');

        /* Faixa de índices reservada em função customizações realizadas */
    $types[20] = trans('OPT_OPERATION_AUTO_CLOSE_DUE_INACTIVITY');
    $types[21] = trans('OPT_OPERATION_REQUESTER_IS_ALIVE');
    $types[22] = trans('OPT_OPERATION_REQUEST_FEEDBACK');
    $types[23] = trans('OPT_OPERATION_SET_OR_UPDATE_COST');

    if (!array_key_exists($index, $types)) {
        return trans('OPT_OPERATION_NOT_LABELED');
    }
    return $types[$index];
}


/**
 * Retorna um array com as datas de início e fim de cada mês 
 * no perído retroativo compatível com o parâmetro de intervalo informado: ex: P6M
 */
function getMonthRangesUpToNOw(string $maxInterval): array
{
    // $maxInterval = 'P6M';
    $regularInterval = 'P1M';

    $begin = new DateTime(date('Y-m-01 00:00:00'));
    $begin = date_sub($begin, new DateInterval($maxInterval));
    $end = new DateTime(date('Y-m-01 00:00:00'));
    $end = date_add($end, new DateInterval($regularInterval));

    $interval = new DateInterval($regularInterval);
    $daterange = new DatePeriod($begin, $interval ,$end);
    $dates = [];
    foreach($daterange as $date){
        $dates['ini'][] = date_format($date, "Y-m-d 00:00:00");
        $dates['end'][] = date_format($date, "Y-m-t 23:59:59");
        $dates['mLabel'][] = getMonthLabel((int)date_format($date, "m"));
    }

    return $dates;
}


/**
 * Generates an array of month ranges up to the current month.
 *
 * @param string $maxIntervalRange The maximum interval range. Default: 'P6M'.
 * @param string $interval The interval between each month. Default: 'P1M'.
 * @throws None
 * @return array An array of month ranges with start and end dates, labels, and period labels.
 */
function getMonthRangesUpToNow2(string $maxIntervalRange = 'P6M', string $interval = 'P1M'): array 
{
    $intervalLabels = [
        'P1M' => 'Mensal',
        'P2M' => 'Bimestral',
        'P3M' => 'Trimestral',
        'P6M' => 'Semestral',
        'P12M' => 'Anual'
    ];
    
    $dates = [];
    $dates['intervalLabel'] = ($intervalLabels[$interval] ?? '');
    
    $begin = new DateTime(date('Y-m-01 00:00:00'));
    $begin = date_sub($begin, new DateInterval($maxIntervalRange));

    $end = new DateTime(date('Y-m-01 00:00:00'));
    $end = date_add($end, new DateInterval('P1D'));
    // $end = date_add($end, new DateInterval('P1M'));

    $interval = new DateInterval($interval);
    $daterange = new DatePeriod($begin, $interval ,$end);

    $i = 0;
    foreach($daterange as $date){
        $dates['begin'][] = date_format($date, "Y-m-d 00:00:00");
        $dates['labelBegin'][] = getMonthLabel((int)date_format($date, "m"));
        $tmp = date_add($date, $interval);
        $tmp = date_sub($tmp, new DateInterval('P1D'));
        $dates['end'][] = date_format($tmp, "Y-m-d 23:59:59");
        $dates['labelEnd'][] = getMonthLabel((int)date_format($date, "m"));
        $dates['periodLabel'][] = ($dates['labelBegin'][$i] == $dates['labelEnd'][$i]) ? $dates['labelBegin'][$i] : $dates['labelBegin'][$i] . ' :: ' . $dates['labelEnd'][$i];
        $i++;
    }
    return $dates;
}




/**
 * intersectionPeriod
 * Retorna o número de segundos de intersecção entre dois periodos informados
 * @param string $date1Start
 * @param string $date1End
 * @param string $date2Start
 * @param string $date2End
 * 
 * @return int
 */
function intersectionPeriod(string $date1Start, string $date1End, string $date2Start, string $date2End): int 
{
    // Cria objetos DateTime para as datas e horas iniciais e finais
    $datetimeStart1 = new DateTime($date1Start);
    $datetimeEnd1 = new DateTime($date1End);
    $datetimeStart2 = new DateTime($date2Start);
    $datetimeEnd2 = new DateTime($date2End);

    // Verifica se há intersecção entre os períodos
    if ($datetimeStart1 < $datetimeEnd2 && $datetimeStart2 < $datetimeEnd1) {
        // Calcula a intersecção em segundos
        $intersectionStart = max($datetimeStart1, $datetimeStart2);
        $intersectionEnd = min($datetimeEnd1, $datetimeEnd2);
        $interval = $intersectionStart->diff($intersectionEnd);

        // var_dump($interval);

        return $interval->s + $interval->i * 60 + $interval->h * 3600;
    } else {
        // Não há intersecção
        return 0;
    }
}


/**
 * hasIntersectionTime
 * Recebe um array de periodos e verifica se há alguma intersecção entre os períodos
 * Cada período é representado por um array contendo o horário inicial e o horário final.
 * 
 * 
 * @param array $periods
 * 
 * @return bool
 */
function hasIntersectionTime(array $periods): bool
{
    /* 
    $periodos_exemplo = [
        ["2024-06-10 08:00", "2024-06-10 10:30"],
        ["2024-06-10 10:31", "2024-06-10 11:00"],
        ["2024-06-10 11:00", "2024-06-10 14:00"]
    ];
    */
    
    // Ordena os períodos pela data/hora inicial
    usort($periods, function($a, $b) {
        return strtotime($a[0]) - strtotime($b[0]);
    });

    // Verifica se há intersecção entre os períodos adjacentes
    for ($i = 0; $i < count($periods) - 1; $i++) {
        if (strtotime($periods[$i][1]) >= strtotime($periods[$i + 1][0])) {
            return true; // Há intersecção
        }
    }

    return false; // Não há intersecção
}



/**
 * sumTimePeriods
 * Retorna um array com as somas de tempo de todos os periodos informados
 * Pode retornar em segundos ou formatado em tempo
 * @param array $periods - Formato: [[start, end], [start, end], ...]
 * @param string|null $output  seconds | times
 * 
 * @return array
 */
function sumTimePeriods(array $periods, ?string $output = 'times'): array
{
    $total = array(); // Array para armazenar as somas de tempo

    foreach ($periods as $period) {
        $start = new DateTime($period['0']);
        $end = new DateTime($period['1']);

        // Calcula a diferença entre as datas
        $interval = $start->diff($end);

        $fullDate = [];
        $fullDate['years'] = ($interval->y > 0) ? $interval->y . 'a ' : '';
        $fullDate['months'] = ($interval->m > 0) ? $interval->m . 'm ' : '';
        $fullDate['days'] = ($interval->d > 0) ? $interval->d . 'd ' : '';
        $fullDate['hours'] = ($interval->h > 0) ? $interval->h . 'h ' : '';
        $fullDate['minutes'] = ($interval->i > 0) ? $interval->i . 'm ' : '';
        $fullDate['seconds'] = ($interval->s > 0) ? $interval->s . 's ' : '';

        /* Se a diferença de tempo for superior a um mês mas inferior a um ano, 
        então exibo a contagem de dias em vez de meses */
        if ($interval->m > 0 && $interval->y < 1) {
            $fullDate['months'] = '';
            $fullDate['days']= $interval->days . 'd ';
        }
        $fullDate = array_filter($fullDate);

        $dateString = "";
        foreach ($fullDate as $key => $value) {
            $dateString.= "{$value}";
        }

        $fullSeconds = $interval->s + $interval->i * 60 + $interval->h * 3600 + $interval->d * 86400 + $interval->m * 2592000 + $interval->y * 31104000;

        if ($output == 'seconds') {
            $total[] = $fullSeconds;
        } else {
            $total[] = $dateString;
        }
    }
    return $total;
}



function secToTime(int $secs): array
{
    $time = array("seconds" => 0, "minutes" => 0, "hours" => 0, "verbose" => "");
    $time['seconds'] = $secs % 60;
    $secs = ($secs - $time['seconds']) / 60;
    $time['minutes'] = $secs % 60;
    $time['hours'] = ($secs - $time['minutes']) / 60;
    
    $time['verbose'] = $time['hours'] . "h " . $time['minutes'] . "m " . $time['seconds'] . "s";

    return $time;
}

/**
 * Trunca (formata) a exibição do tempo de acordo com o número de elementos definidos em $nSets
 * @param string $time
 * @param integer $nSets
 * 
 * @return string
 */
function truncateTime ($time, $nSets): string
{
    $newTime = trim($time);
    $nSets = ($nSets == 0 ? 1 : $nSets);
    $sets = explode(" ", $time);
    if ($nSets < count($sets)) {
        $newTime = "";
        for ($i = 0; $i < $nSets; $i++) {
            $newTime .= $sets[$i] ." ";
        }
        $newTime = trim($newTime) . "..";
    }
    return $newTime;
}

function detectUTF8(string $string): bool
{
        return preg_match('%(?:
        [\xC2-\xDF][\x80-\xBF]        # non-overlong 2-byte
        |\xE0[\xA0-\xBF][\x80-\xBF]               # excluding overlongs
        |[\xE1-\xEC\xEE\xEF][\x80-\xBF]{2}      # straight 3-byte
        |\xED[\x80-\x9F][\x80-\xBF]               # excluding surrogates
        |\xF0[\x90-\xBF][\x80-\xBF]{2}    # planes 1-3
        |[\xF1-\xF3][\x80-\xBF]{3}                  # planes 4-15
        |\xF4[\x80-\x8F][\x80-\xBF]{2}    # plane 16
        )+%xs', $string);
}

/**
 * DETECTS IF THE GIVEN STRING IS IN UTF8 AND CONVERTS TO ISO-88591
 * @author Flavio Ribeiro
 * char
 *
 * @param string $string
 * 
 * @return null|string
 */
function char(?string $string): ?string
{
    if (isset($string)){
        if (detectUTF8($string))
            return new_utf8_decode($string);
        return $string;
    } 
    return null;
}


/**
 * Converts a UTF-8 string to ISO-88591
 *
 * @param string|null $string
 * 
 * @return string|null
 */
function convertToISO(?string $string): ?string
{
    if (!$string) {
        return null;
    }

    return mb_convert_encoding($string, 'ISO-8859-1', 'UTF-8');
}


/**
 * Updates the specified key-value pair in a JSON string.
 *
 * @param string $json The JSON string to update.
 * @param string $key The key to update in the JSON string.
 * @param string $value The new value for the specified key.
 * @return string The updated JSON string.
 */
function updateJson(string $json, string $key, string $value) {
    $json = json_decode($json, true);
    
    if (empty($value)) {
        unset($json[$key]);
    } else {
        $json[$key] = $value;
    }
    return json_encode($json);
}



use Webklex\PHPIMAP\Header;
/**
 * Verifica se o e-mail é uma resposta automática
 * 
 * @param Header|array $headers
 * @param string $subject
 * @return bool
 */
function isAutoResponse($headers, string $subject = ''): bool {
    
    // Função anônima para padronizar a extração do valor do cabeçalho, 
    // independente de vir da Webklex ou de um array legado.
    $getHeaderValue = function($key) use ($headers) {
        if ($headers instanceof Header) {
            // O método get() da Webklex é case-insensitive
            $val = $headers->get($key);
            return $val ? (string)$val : null;
        } 
        
        if (is_array($headers)) {
            // Normaliza o array legado para minúsculas
            $normalizedHeaders = array_change_key_case($headers, CASE_LOWER);
            $keyStr = strtolower($key);
            
            if (isset($normalizedHeaders[$keyStr])) {
                $val = $normalizedHeaders[$keyStr];
                return is_array($val) ? implode(', ', $val) : (string)$val;
            }
        }
        return null;
    };

    // 1. Padrão RFC 3834 (O mais seguro)
    // Valores comuns: 'auto-replied', 'auto-generated'. 'no' significa que é e-mail humano.
    $autoSubmitted = $getHeaderValue('auto-submitted');
    if ($autoSubmitted && strtolower(trim($autoSubmitted)) !== 'no') {
        return true;
    }

    // 2. Padrão Microsoft Exchange / Outlook / Office 365
    // OOF = Out Of Facility/Office. 
    $xAutoResponse = $getHeaderValue('x-auto-response-suppress');
    if ($xAutoResponse && preg_match('/(OOF|All|DR|NDR)/i', $xAutoResponse)) {
        return true;
    }

    // 3. Precedência de listas de distribuição e respostas em massa
    $precedence = $getHeaderValue('precedence');
    if ($precedence && preg_match('/(bulk|list|auto_reply)/i', $precedence)) {
        return true;
    }

    // 4. Bounces de erro de entrega (Return-Path vazio)
    $returnPath = $getHeaderValue('return-path');
    if ($returnPath === '<>') {
        return true;
    }

    // 5. Outros cabeçalhos proprietários comuns de sistemas de ticket/marketing
    if ($getHeaderValue('x-autoreply') || $getHeaderValue('x-autogenerated') || $getHeaderValue('x-fc-machinegenerated')) {
        return true;
    }

    // 6. Fallback final: Palavras-chave no Assunto (Opcional, mas recomendado)
    if (!empty($subject)) {
        $lowerSubject = strtolower($subject);
        $autoKeywords = [
            'out of office', 
            'resposta automática', 
            'ausência temporária', 
            'auto-reply', 
            'undeliverable', 
            'delivery failure',
            'não foi possível entregar'
        ];
        
        foreach ($autoKeywords as $keyword) {
            if (strpos($lowerSubject, $keyword) !== false) {
                return true;
            }
        }
    }

    return false;
}


function safeStrip(string $text) {
    // Converte caracteres especiais para entidades HTML
    $safeText = htmlspecialchars($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    
    // Mantém quebras de linha e espaços múltiplos
    $safeText = nl2br($safeText);

    // $safeText = (new \Html2Text\Html2Text($safeText))->getText();
    // $safeText = (new Html2Text($safeText))->getText();

    
    // retorna o texto seguro
    return $safeText;
}


/**
 * Merge two arrays, overwriting values in the first array if they exist in the second array.
 *
 * This function will iterate over both arrays and merge them into a new array. If a key exists in both arrays,
 * the values from the second array will overwrite the values from the first array.
 *
 * @param array $array1 The first array to merge.
 * @param array $array2 The second array to merge.
 * @return array The merged array.
 */
function mergeArrays($array1, $array2) {
    $result = [];
    
    // Itera sobre o primeiro array
    foreach ($array1 as $key => $value) {
        if (!isset($result[$key])) {
            $result[$key] = $value;
        } else {
            $result[$key] = array_merge($result[$key], $value);
        }
    }
    
    // Itera sobre o segundo array
    foreach ($array2 as $key => $value) {
        if (!isset($result[$key])) {
            $result[$key] = $value;
        } else {
            $result[$key] = array_merge($result[$key], $value);
        }
    }
    
    return $result;
}


function isSafeUrl(string $url): bool {
    // 1. Decodifica entidades HTML para evitar ofuscação (ex: &#58; para :)
    $url = html_entity_decode($url);

    // 2. Remove caracteres de controle e espaços que navegadores antigos podiam ignorar
    // Isso evita bypass do tipo "j a v a s c r i p t :"
    $url = preg_replace('/[\x00-\x1F\x7F\s]/', '', $url);

    if (empty($url)) {
        return false;
    }

    // 3. Regra de Ouro: Verificação por Lista Branca
    
    // CASO A: Links absolutos permitidos (http, https, mailto)
    // Verifica se começa com http://, https:// ou mailto:
    if (preg_match('/^(https?|mailto):/i', $url)) {
        return true;
    }

    // CASO B: Caminhos relativos e âncoras
    // Verifica se começa com /, ./, ../, ?, #
    if (preg_match('/^(\/|\.\/|\.\.\/|\?|#)/', $url)) {
        return true;
    }

    // CASO C: Arquivos locais simples (ex: "index.php", "logout.php")
    // Se NÃO tiver dois pontos (:), não é um protocolo, logo é um arquivo relativo seguro.
    if (strpos($url, ':') === false) {
        return true;
    }

    // Se chegou aqui, tem um protocolo desconhecido (ex: javascript:, file:, data:)
    return false;
}



/**
 * Extrai, valida e sanitiza um valor de um array (ex: $_POST).
 *
 * @param array $source O array de dados (ex: $_POST).
 * @param string $key A chave que você deseja buscar.
 * @param string|callable|null $casting Tipo de cast ('int', 'float') ou função customizada.
 * @param mixed|array $invalidValues Valor ou array de valores que devem ser rejeitados (padrão: [0, -1]).
 * @param mixed $defaultOnInvalid O valor a retornar se falhar ou estiver vazio (padrão: null).
 * @return mixed
 */
function treatArrayKeyValue(array $source, string $key, $casting = 'noHtml', $invalidValues = [0, -1], $defaultOnInvalid = null) {
    if (!isset($source[$key])) {
        return $defaultOnInvalid;
    }

    $value = $source[$key];

    if (is_string($value)) {
        $value = trim($value);
    }

    if ($value === '') {
        return $defaultOnInvalid;
    }

    if ($casting !== null) {
        if (is_callable($casting)) {
            $value = call_user_func($casting, $value);
        } else {
            switch (strtolower($casting)) {
                case 'int':
                case 'integer':
                    $value = (int)$value;
                    break;
                case 'float':
                    $value = (float)$value;
                    break;
                case 'bool':
                case 'boolean':
                    $value = filter_var($value, FILTER_VALIDATE_BOOLEAN);
                    break;
                case 'string':
                    $value = (string)$value;
                    break;
            }
        }
    }

    $invalidArray = (array) $invalidValues;
    
    if (in_array($value, $invalidArray)) {
        return $defaultOnInvalid;
    }

    return $value;
}


/**
 * Cria uma string com placeholders para uso em queries.
 *
 * Exemplo: createPlaceholders(['id', 'nome']) retorna '?,?'
 *
 * @param array $array O array com os nomes das colunas ou valores.
 * @param string $simbol O caractere a ser usado como placeholder (padrao: ?).
 * @return string A string com os placeholders.
 */
function createPlaceholdersOLD(array $array, string $simbol = '?'): string 
{
    return implode(',', array_fill(0, count($array), $simbol));
}


/**
 * createPlaceholders
 * Cria uma string com placeholders para uso em queries. 
 * O padrão é um retorno de array com os parâmetros posicionais.
 * Se for passado um prefixo diferente do padrão `?`, cria um array de parâmetros com o prefixo informado e 
 * POPULA (por referência) os array de parâmetros com os respectivos valores.
 * @param array $values
 * @param string $prefixOrSymbol
 * @param array $params
 * 
 * @return string
 */
function createPlaceholders(array $values, string $prefixOrSymbol = '?', array &$params = []): string 
{
    // Mantém o comportamento original posicional por padrão
    if ($prefixOrSymbol === '?') {
        // Opcional: já popula os parâmetros posicionais se o array for fornecido
        foreach ($values as $value) {
            $params[] = $value;
        }
        return implode(',', array_fill(0, count($values), '?'));
    }

    // Variável estática para manter o contador de índices vivo durante a execução do script
    static $counters = [];
    
    // Remove os dois-pontos caso o desenvolvedor os passe acidentalmente (ex: ':req')
    $prefix = ltrim($prefixOrSymbol, ':');

    // Inicializa o contador para este prefixo específico, se não existir
    if (!isset($counters[$prefix])) {
        $counters[$prefix] = 0;
    }

    $placeholders = [];
    foreach ($values as $value) {
        // Gera o nome do placeholder com o índice atual e o incrementa
        $placeholderName = ":{$prefix}_" . $counters[$prefix]++;
        
        $placeholders[] = $placeholderName;
        
        // Associa o valor ao novo placeholder nomeado no array de referência
        $params[$placeholderName] = $value;
    }

    return implode(',', $placeholders);
}


/**
 * Valida a permissão e constrói o filtro SQL para a seleção de áreas.
 *
 * @param int|null $selectedArea ID da área selecionada no formulário.
 * @param array    $userAreas    Array com os IDs das áreas permitidas para o usuário.
 * @param bool     $isAdmin      Define se o usuário possui privilégios irrestritos de administração.
 * @return array   Retorna um array contendo status de autorização, sql e parâmetros.
 */
function buildAreaFilter(?int $selectedArea, array $userAreas, bool $isAdmin, ?string $alias = null, ?string $column = null): array 
{
    // Retorno padrão (sem filtro extra - aplicável ao Admin que deseja ver tudo)
    $result = [
        'authorized' => true,
        'sql'        => '',
        'params'     => []
    ];

    $alias = ($alias === null ? '' : noHtml($alias) . '.');
    $column = ($column === null ? 'sis_id' : noHtml($column));

    // Cenário 1: O usuário selecionou uma área específica no formulário
    if (!empty($selectedArea)) {
        // Validação de segurança: Se não for admin, a área solicitada DEVE estar entre as permitidas
        if (!$isAdmin && !in_array($selectedArea, $userAreas)) {
            $result['authorized'] = false;
            return $result;
        }

        $result['sql']    = " AND {$alias}{$column} = ? ";
        $result['params'] = [$selectedArea];
        return $result;
    }

    // Cenário 2: Nenhuma área específica foi selecionada, mas o usuário tem restrições (Não é Admin)
    if (!$isAdmin) {
        // Failsafe de segurança: se o usuário não é admin e não tem áreas vinculadas, ele não deve ver nada.
        if (empty($userAreas) || (count($userAreas) === 1 && empty($userAreas[0]))) {
            $result['sql'] = " AND 1 = 0 "; // Condição impossível para proteger a query
            return $result;
        }

        $placeholdersAreas = createPlaceholders($userAreas); 
        $result['sql']     = " AND {$alias}{$column} IN ({$placeholdersAreas}) ";
        $result['params']  = $userAreas;
        return $result;
    }

    // Cenário 3: Admin que não selecionou área (Retorna o padrão vazio do início, sem aplicar restrições)
    return $result;
}


/**
 * Exibe informações de depuração de erros PDO em modo de debug
 * 
 * @param bool $debugMode Modo de depuração (true/false) - definido na constante DEBUG_MODE
 * @param \PDOException $e Exceção PDO
 * @param string|null $sql Query SQL que gerou o erro (opcional)
 * @param array|null $params Parâmetros da query SQL (opcional)
 */
function pdoDebug(bool $debugMode, \PDOException $e, ?string $sql = null, ?array $params = null): void
{
    if (!$debugMode) {
        return;
    }
    dump([
        'Message' => $e->getMessage(),
        'getTrace' => $e->getTrace(), 
        'query' => $sql,
        'params' => $params
    ]);
}


/**
 * Limpa o texto de tags HTML, entidades, quebras de linha, espaços em branco e aspas.
 *
 * 1. Converte tags de quebra de linha HTML para quebras de linha reais (\n)
 * 2. Decodifica entidades HTML (como &quot; e &nbsp;)
 * 3. Remove todas as tags HTML restantes
 * 4. Remove aspas simples e duplas
 * 5. Remove espaços em branco redundantes na mesma linha
 * 6. Colapsa múltiplas quebras de linha e remove os espaços ao redor delas
 * 7. Remove espaços ou quebras de linha no início e no final do texto
 *
 * @param string|null $texto Texto a ser limpo
 * @return string Texto limpo
 */
function getPlainText(?string $texto): string
{

    if (!isset($texto) || empty($texto)) {
        return '';
    }
    
    // 1. Converte tags de quebra de linha HTML para quebras de linha reais (\n)
    $texto = preg_replace('/<br\s*\/?>/i', "\n", $texto);
    
    // Converte o fechamento de blocos para quebras de linha reais
    $texto = preg_replace('/<\/p>|<\/div>|<\/h1>|<\/h2>|<\/h3>|<\/h4>|<\/h5>|<\/h6>/i', "\n", $texto);

    // 2. Decodifica entidades HTML (como &quot; e &nbsp;)
    $texto = html_entity_decode($texto, ENT_QUOTES | ENT_HTML5, 'UTF-8');

    // 3. Remove todas as tags HTML restantes
    $texto = strip_tags($texto);

    // 4. Remove aspas simples, duplas e invertidas (backticks)
    $texto = str_replace(['"', "'", '`'], '', $texto);

    // 5. Remove espaços em branco redundantes na mesma linha
    $texto = preg_replace('/[ \t]+/', ' ', $texto);

    // 6. Colapsa múltiplas quebras de linha E remove os espaços ao redor delas
    // O \s* pega qualquer espaço/tab antes e depois das quebras de linha [\r\n]+
    $texto = preg_replace('/\s*[\r\n]+\s*/', "\n", $texto);

    // 7. Remove espaços ou quebras de linha no início e no final do texto
    $texto = trim($texto);

    return $texto;
}


/**
 * Formata minutos totais em uma string de SLA legível.
 *
 * @param int $totalMinutes O tempo total em minutos.
 * @return string O tempo formatado.
 */
function slaTimeFormatter(int $totalMinutes): string {
    // Retorno rápido para zero ou valores negativos
    if ($totalMinutes <= 0) {
        return "0 minutos";
    }

    // Função anônima auxiliar para lidar com singular/plural
    $formatUnit = function(int $value, string $singular, string $plural): string {
        return $value . ' ' . ($value === 1 ? $singular : $plural);
    };

    // Regra 1: Menor do que 1 hora (< 60 minutos)
    if ($totalMinutes < 60) {
        return $formatUnit($totalMinutes, 'minuto', 'minutos');
    }

    // Regra 2: A partir de 1 hora e até 48 horas (<= 2880 minutos)
    if ($totalMinutes <= 2880) {
        $hours = floor($totalMinutes / 60);
        $minutes = $totalMinutes % 60;

        $parts = [];
        $parts[] = $formatUnit($hours, 'hora', 'horas');
        if ($minutes > 0) {
            $parts[] = $formatUnit($minutes, 'minuto', 'minutos');
        }

        return implode(' e ', $parts);
    }

    // Regra 3: Superior a 48 horas (> 2880 minutos)
    $days = floor($totalMinutes / 1440); // 1440 minutos = 1 dia
    $hours = floor(($totalMinutes % 1440) / 60);
    $minutes = $totalMinutes % 60;

    $parts = [];
    $parts[] = $formatUnit($days, 'dia', 'dias');
    
    if ($hours > 0) {
        $parts[] = $formatUnit($hours, 'hora', 'horas');
    }
    if ($minutes > 0) {
        $parts[] = $formatUnit($minutes, 'minuto', 'minutos');
    }

    return implode(' e ', $parts);
}


function fromMinutesToUnit (int $minutes, ?string $type = null) {
	if ($type == 'hour') {
		return round($minutes / 60);
	} elseif ($type == 'day') {
		return round($minutes / 1440);
	}
	return $minutes;
}


/**
 * getFractionalHours
 * Calcula o tempo em horas com 3 casas decimais
 *
 * @param int $seconds
 * 
 * @return float
 */
function getFractionalHours(int $seconds): float 
{
    return round($seconds / 3600, 3);
}



/**
 * Format a given number of bytes to a human-readable file size.
 *
 * @param int $bytes The size in bytes.
 * @return string The human-readable file size.
 */
function formatFileSize(int $bytes): string {
    if ($bytes < 0) {
        return '0 B';
    }

    $units = ['B', 'KB', 'MB', 'GB', 'TB', 'PB'];
    $bytes = max($bytes, 0);
    $pow = floor(($bytes ? log($bytes) : 0) / log(1024));
    $pow = min($pow, count($units) - 1);
    
    $bytes /= pow(1024, $pow);
    
    return round($bytes, 2) . ' ' . $units[$pow];
}