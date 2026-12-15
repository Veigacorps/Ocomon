<?php
require_once  __DIR__ . "/" . "../../includes/safe_session.php";
require_once (__DIR__ . "/" . "../../includes/classes/ConnectPDO.php");
use includes\classes\ConnectPDO;

if ($_SESSION['s_logado'] != 1 || $_SESSION['s_nivel'] != 1 ) {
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
$conn = ConnectPDO::getInstance();
$exception = "";
//Todas as áreas que o usuário percente
$uareas = $_SESSION['s_uareas'];

$post = (isset($_POST) ? $_POST : '');

$config = getConfig($conn);


$havingScripts = (isset($post['having_scripts']) && $post['having_scripts'] == 'on' ? true : false);

$options = [
    'prob_tipo_1' => [
        'label' => $config['conf_prob_tipo_1'],
        'table' => 'prob_tipo_1',
        'field_id' => 'probt1_cod',
        'field_name' => 'probt1_desc',
        'table_reference' => 'problemas',
        'table_reference_alias' => 'p',
        'field_reference' => 'prob_tipo_1',
        'sql_alias' => 'p.prob_tipo_1',
        'alias' => 'pt1'
    ],
    'prob_tipo_2' => [
        'label' => $config['conf_prob_tipo_2'],
        'table' => 'prob_tipo_2',
        'field_id' => 'probt2_cod',
        'field_name' => 'probt2_desc',
        'table_reference' => 'problemas',
        'table_reference_alias' => 'p',
        'field_reference' => 'prob_tipo_2',
        'sql_alias' => 'p.prob_tipo_2',
        'alias' => 'pt2'
    ],
    'prob_tipo_3' => [
        'label' => $config['conf_prob_tipo_3'],
        'table' => 'prob_tipo_3',
        'field_id' => 'probt3_cod',
        'field_name' => 'probt3_desc',
        'table_reference' => 'problemas',
        'table_reference_alias' => 'p',
        'field_reference' => 'prob_tipo_3',
        'sql_alias' => 'p.prob_tipo_3',
        'alias' => 'pt3'
    ],
    'prob_tipo_4' => [
        'label' => $config['conf_prob_tipo_4'],
        'table' => 'prob_tipo_4',
        'field_id' => 'probt4_cod',
        'field_name' => 'probt4_desc',
        'table_reference' => 'problemas',
        'table_reference_alias' => 'p',
        'field_reference' => 'prob_tipo_4',
        'sql_alias' => 'p.prob_tipo_4',
        'alias' => 'pt4'
    ],
    'prob_tipo_5' => [
        'label' => $config['conf_prob_tipo_5'],
        'table' => 'prob_tipo_5',
        'field_id' => 'probt5_cod',
        'field_name' => 'probt5_desc',
        'table_reference' => 'problemas',
        'table_reference_alias' => 'p',
        'field_reference' => 'prob_tipo_5',
        'sql_alias' => 'p.prob_tipo_5',
        'alias' => 'pt5'
    ],
    'prob_tipo_6' => [
        'label' => $config['conf_prob_tipo_6'],
        'table' => 'prob_tipo_6',
        'field_id' => 'probt6_cod',
        'field_name' => 'probt6_desc',
        'table_reference' => 'problemas',
        'table_reference_alias' => 'p',
        'field_reference' => 'prob_tipo_6',
        'sql_alias' => 'p.prob_tipo_6',
        'alias' => 'pt6'
    ]
];

$params1 = [];
$params2 = [];
$params3 = [];
$params4 = [];
$params5 = [];
$selectedLevels = [];
for ($i = 1; $i <= 6; $i++) {
    $key = "group_$i";
    if (isset($post[$key]) && array_key_exists($post[$key], $options)) {
        $selectedLevels[$i] = $options[$post[$key]];
    }
}


$termsHavingScriptsLevelOne = "";
$termsHavingScripts = "";
$textHavingScripts = "";
if ($havingScripts) {
    $termsHavingScriptsLevelOne = " WHERE (SELECT MAX(prscpt_id) FROM prob_x_script WHERE prscpt_prob_id = p.prob_id) IS NOT NULL";
    $termsHavingScripts = " AND (SELECT MAX(prscpt_id) FROM prob_x_script WHERE prscpt_prob_id = p.prob_id) IS NOT NULL ";
    $textHavingScripts = "&nbsp;<strong>(" .trans("FILTERD_HAVING_SCRIPTS") . ")</strong>";
}


/** Traz o total de tipos de solicitações */
$qryTotal = "SELECT 
            COUNT(*) AS total  
        FROM 
            problemas p 
            {$termsHavingScriptsLevelOne}
        ";

$resTotal = $conn->prepare($qryTotal);
$resTotal->execute();
$regTotal = $resTotal->fetch()['total'];

?>
    <div id="issues_tree_agroup"> <!-- class="just-padding" -->
        <p><?= trans('THEREARE'); ?>&nbsp;<span class="font-weight-bold text-danger"><?= $regTotal; ?></span>&nbsp;<?= trans('ISSUES_TYPES_REGISTERED') . $textHavingScripts; ?>:</p>

        <div class="list-group list-group-root well">
<?php

if (isset($post['group_1']) && array_key_exists($post['group_1'], $options)) {
    
    $g1 = $post['group_1'];
    $opt1 = $options[$g1];

    /* Primeiro filtro de agrupamento */
    $sql_level_1 = "SELECT 
            COUNT(*) total, 
            {$opt1['alias']}.{$opt1['field_id']},
            COALESCE ({$opt1['alias']}.{$opt1['field_name']}, 'N/A') AS 
                \"{$opt1['label']}\"
        FROM 
            problemas p
            LEFT JOIN {$opt1['table']} {$opt1['alias']} ON {$opt1['alias']}.{$opt1['field_id']} = {$opt1['table_reference_alias']}.{$opt1['field_reference']}

            {$termsHavingScriptsLevelOne}

        GROUP BY
            {$opt1['alias']}.{$opt1['field_id']},
            {$opt1['alias']}.{$opt1['field_name']}
        ORDER BY
            total DESC, 
            {$opt1['alias']}.{$opt1['field_id']}
    ";
    try {
        $res_level_1 = $conn->prepare($sql_level_1);
        $res_level_1->execute();
    }
    catch (\Exception $e) {
        logDatabaseError($e, __METHOD__);
        echo message('danger', 'Ooops!', trans('SOME_ERROR_DONT_PROCEED'), '', '', 1);
        return;
    }

    foreach ($res_level_1->fetchAll() as $row_level_1) {
    ?>
        <!-- Links no primeiro nivel -->
        <a href="#<?= $g1; ?>-<?= $row_level_1[$opt1['field_id']] ?>" class="list-group-item" data-toggle="collapse">
            
            <div class="card-header bg-light" >
                <span class="glyphicon icon-expand"></span>&nbsp;
                <span class="badge badge-light p-2" data-toggle="popover" data-content="<?= $opt1['label']; ?>" data-placement="top" data-trigger="hover">
                    <?php
                        echo $row_level_1[$opt1['label']];
                    ?>
                </span>
                <span class="badge badge-primary p-2 "><?= $row_level_1['total']; ?></span>
            </div>
        </a>
        <?php

        

        if (isset($post['group_2']) && array_key_exists($post['group_2'], $options)) {
        
            $g2 = $post['group_2'];
            $opt2 = $selectedLevels[2];

            $val1 = $row_level_1[$opt1['field_id']];
            $params1 = [];

            // Lógica para lidar com NULL de forma segura
            if ($val1 === null || $val1 === '' || $val1 === '0' || $val1 === '-1') {
                $whereConditionOpt1 = "{$opt1['sql_alias']} IS NULL";
            } else {
                $whereConditionOpt1 = "{$opt1['sql_alias']} = ?";
                $params1[] = $val1; // O valor vai para o placeholder
            }
        
            $sql_level_2 = "SELECT 
                COUNT(*) total, 
                {$opt1['alias']}.{$opt1['field_id']},
                COALESCE({$opt1['alias']}.{$opt1['field_name']}, 'N/A') AS \"{$opt1['label']}\",
                {$opt2['alias']}.{$opt2['field_id']},
                COALESCE({$opt2['alias']}.{$opt2['field_name']}, 'N/A') AS \"{$opt2['label']}\"
            FROM 
                problemas p
                LEFT JOIN {$opt1['table']} {$opt1['alias']} ON {$opt1['alias']}.{$opt1['field_id']} = p.{$opt1['field_reference']}
                LEFT JOIN {$opt2['table']} {$opt2['alias']} ON {$opt2['alias']}.{$opt2['field_id']} = p.{$opt2['field_reference']}
            WHERE
                {$whereConditionOpt1} 
                {$termsHavingScripts}
            GROUP BY
                {$opt1['alias']}.{$opt1['field_id']}, {$opt1['alias']}.{$opt1['field_name']},
                {$opt2['alias']}.{$opt2['field_id']}, {$opt2['alias']}.{$opt2['field_name']}
            ORDER BY
                total DESC";

            try {
                $res_level_2 = $conn->prepare($sql_level_2);
                $res_level_2->execute($params1);
                $res_level_2 = $res_level_2->fetchAll();
            }
            catch (\Exception $e) {
                logDatabaseError($e, __METHOD__);
                echo message('danger', 'Ooops!', trans('SOME_ERROR_DONT_PROCEED'), '', '', 1);
                return;
            }
        
            ?>
                <!-- Div que envolve os links do segundo nível: baseado nas informações do group_1 -->
                <div class="list-group collapse" id="<?= $g1; ?>-<?= $row_level_1[$opt1['field_id']] ?>">
            <?php

            foreach ($res_level_2 as $row_level_2) {

                ?>
                    <!-- Links no segundo nível -->
                    <a href="#<?= $g1; ?>-<?= $row_level_1[$opt1['field_id']] ?>--<?= $g2; ?>-<?= $row_level_2[$opt2['field_id']]; ?>" class="list-group-item" data-toggle="collapse">

                        <div class="card-header bg-light" >
                            <span class="glyphicon icon-expand"></span>&nbsp;
                            <span class="badge badge-light p-2" data-toggle="popover" data-content="<?= $opt1['label']; ?>" data-placement="top" data-trigger="hover">
                                <?php
                                    echo $row_level_1[$opt1['label']];
                                ?>
                            </span>
                            &nbsp;<i class="fas fa-angle-right"></i>&nbsp;
                            <span class="badge badge-light p-2" data-toggle="popover" data-content="<?= $opt2['label']; ?>" data-placement="top" data-trigger="hover">
                                <?php
                                    echo $row_level_2[$opt2['label']];
                                ?>
                            </span>
                            <span class="badge badge-primary p-2 "><?= $row_level_2['total']; ?></span>
                        </div>
                    </a>
                <?php

                if (isset($post['group_3']) && array_key_exists($post['group_3'], $options)) {

                    $g3 = $post['group_3'];
                    $opt3 = $selectedLevels[3];

                    $val2 = $row_level_2[$opt2['field_id']];
                    $params2 = [];

                    // Lógica para lidar com NULL de forma segura
                    if ($val2 === null || $val2 === '' || $val2 === '0' || $val2 === '-1') {
                        $whereConditionOpt2 = "{$opt2['sql_alias']} IS NULL";
                    } else {
                        $whereConditionOpt2 = "{$opt2['sql_alias']} = ?";
                        $params2[] = $val2; // O valor vai para o placeholder
                    }

                    $sql_level_3 = "SELECT 
                        COUNT(*) total, 
                        {$opt1['alias']}.{$opt1['field_id']},
                        COALESCE ({$opt1['alias']}.{$opt1['field_name']}, 'N/A') AS 
                        \"{$opt1['label']}\",

                        {$opt2['alias']}.{$opt2['field_id']},
                        COALESCE ({$opt2['alias']}.{$opt2['field_name']}, 'N/A') AS 
                            \"{$opt2['label']}\",

                        {$opt3['alias']}.{$opt3['field_id']},
                        COALESCE ({$opt3['alias']}.{$opt3['field_name']}, 'N/A') AS 
                            \"{$opt3['label']}\"
                        FROM 
                            problemas p

                            LEFT JOIN {$opt1['table']} {$opt1['alias']} ON {$opt1['alias']}.{$opt1['field_id']} = {$opt1['table_reference_alias']}.{$opt1['field_reference']}

                            LEFT JOIN {$opt2['table']} {$opt2['alias']} ON {$opt2['alias']}.{$opt2['field_id']} = {$opt2['table_reference_alias']}.{$opt2['field_reference']}

                            LEFT JOIN {$opt3['table']} {$opt3['alias']} ON {$opt3['alias']}.{$opt3['field_id']} = {$opt3['table_reference_alias']}.{$opt3['field_reference']}

                        WHERE
                            $whereConditionOpt1 AND
                            $whereConditionOpt2

                            {$termsHavingScripts}

                        GROUP BY
                            {$opt1['alias']}.{$opt1['field_id']},
                            {$opt1['alias']}.{$opt1['field_name']},

                            {$opt2['alias']}.{$opt2['field_id']},
                            {$opt2['alias']}.{$opt2['field_name']}, 

                            {$opt3['alias']}.{$opt3['field_id']},
                            {$opt3['alias']}.{$opt3['field_name']}
                        ORDER BY
                            total DESC
                    ";

                    $fullParams = array_merge($params1, $params2);
                    
                    try {
                        $res_level_3 = $conn->prepare($sql_level_3);
                        $res_level_3->execute($fullParams);
                        $res_level_3 = $res_level_3->fetchAll();

                        ?>
                        <!-- Div que envolve os links do terceiro nível: baseado nas informações do group_2 -->
                        <div class="list-group collapse" id="<?= $g1; ?>-<?= $row_level_1[$opt1['field_id']]; ?>--<?= $g2; ?>-<?= $row_level_2[$opt2['field_id']]; ?>">
                        <?php

                        foreach ($res_level_3 as $row_level_3) {
                        ?>
                            <!-- Links no terceiro nível -->
                            <a href="#<?= $g1; ?>-<?= $row_level_1[$opt1['field_id']]; ?>--<?= $g2; ?>-<?= $row_level_2[$opt2['field_id']] ?>--<?= $g3; ?>-<?= $row_level_3[$opt3['field_id']]; ?>" class="list-group-item" data-toggle="collapse">

                                <div class="card-header bg-light" >
                                    <span class="glyphicon icon-expand"></span>&nbsp;
                                    <span class="badge badge-light p-2" data-toggle="popover" data-content="<?= $opt1['label']; ?>" data-placement="top" data-trigger="hover">
                                        <?php
                                            echo $row_level_1[$opt1['label']];
                                        ?>
                                    </span>
                                    &nbsp;<i class="fas fa-angle-right"></i>&nbsp;
                                    <span class="badge badge-light p-2" data-toggle="popover" data-content="<?= $opt2['label']; ?>" data-placement="top" data-trigger="hover">
                                        <?php
                                            echo $row_level_2[$opt2['label']];
                                        ?>
                                    </span>
                                    &nbsp;<i class="fas fa-angle-right"></i>&nbsp;
                                    <span class="badge badge-light p-2" data-toggle="popover" data-content="<?= $opt3['label']; ?>" data-placement="top" data-trigger="hover">
                                        <?php
                                            echo $row_level_3[$opt3['label']];
                                        ?>
                                    </span>
                                    <span class="badge badge-primary p-2 "><?= $row_level_3['total']; ?></span>
                                </div>
                            </a>
                        <?php

                            if (isset($post['group_4']) && array_key_exists($post['group_4'], $options)) {

                                $group_3_id_or_null = (empty($row_level_3[$opt3['field_id']]) ? " IS NULL" : " = " . $row_level_3[$opt3['field_id']]);

                                $g4 = $post['group_4'];
                                $opt4 = $selectedLevels[4];

                                $val3 = $row_level_3[$opt3['field_id']];
                                $params3 = [];

                                // Lógica para lidar com NULL de forma segura
                                if ($val3 === null || $val3 === '' || $val3 === '0' || $val3 === '-1') {
                                    $whereConditionOpt3 = "{$opt3['sql_alias']} IS NULL";
                                } else {
                                    $whereConditionOpt3 = "{$opt3['sql_alias']} = ?";
                                    $params3[] = $val3; // O valor vai para o placeholder
                                }


                                $sql_level_4 = "SELECT 
                                    COUNT(*) total, 
                                    {$opt1['alias']}.{$opt1['field_id']},
                                    COALESCE ({$opt1['alias']}.{$opt1['field_name']}, 'N/A') AS 
                                    \"{$opt1['label']}\",
            
                                    {$opt2['alias']}.{$opt2['field_id']},
                                    COALESCE ({$opt2['alias']}.{$opt2['field_name']}, 'N/A') AS 
                                        \"{$opt2['label']}\",
            
                                    {$opt3['alias']}.{$opt3['field_id']},
                                    COALESCE ({$opt3['alias']}.{$opt3['field_name']}, 'N/A') AS 
                                        \"{$opt3['label']}\",

                                    {$opt4['alias']}.{$opt4['field_id']},
                                    COALESCE ({$opt4['alias']}.{$opt4['field_name']}, 'N/A') AS 
                                        \"{$opt4['label']}\"
                                    FROM 
                                        problemas p

                                        LEFT JOIN {$opt1['table']} {$opt1['alias']} ON {$opt1['alias']}.{$opt1['field_id']} = {$opt1['table_reference_alias']}.{$opt1['field_reference']}

                                        LEFT JOIN {$opt2['table']} {$opt2['alias']} ON {$opt2['alias']}.{$opt2['field_id']} = {$opt2['table_reference_alias']}.{$opt2['field_reference']}

                                        LEFT JOIN {$opt3['table']} {$opt3['alias']} ON {$opt3['alias']}.{$opt3['field_id']} = {$opt3['table_reference_alias']}.{$opt3['field_reference']}
                                    
                                        LEFT JOIN {$opt4['table']} {$opt4['alias']} ON {$opt4['alias']}.{$opt4['field_id']} = {$opt4['table_reference_alias']}.{$opt4['field_reference']}
                                    
            
                                    WHERE
                                        {$whereConditionOpt1} AND 
                                        {$whereConditionOpt2} AND 
                                        {$whereConditionOpt3}

                                        {$termsHavingScripts}
                                        
                                    GROUP BY
                                        {$opt1['alias']}.{$opt1['field_id']},
                                        {$opt1['alias']}.{$opt1['field_name']},
            
                                        {$opt2['alias']}.{$opt2['field_id']},
                                        {$opt2['alias']}.{$opt2['field_name']}, 
            
                                        {$opt3['alias']}.{$opt3['field_id']},
                                        {$opt3['alias']}.{$opt3['field_name']},

                                        {$opt4['alias']}.{$opt4['field_id']},
                                        {$opt4['alias']}.{$opt4['field_name']}
                                    ORDER BY
                                        total DESC
                                ";
                                
                                $fullParams = array_merge($params1, $params2, $params3);

                                try {
                                    $res_level_4 = $conn->prepare($sql_level_4);
                                    $res_level_4->execute($fullParams);
                                    $res_level_4 = $res_level_4->fetchAll();

                                    ?>
                                    <!-- Div que envolve os links do quarto nível: baseado nas informações do group_3 -->
                                    <div class="list-group collapse" id="<?= $g1; ?>-<?= $row_level_1[$opt1['field_id']] ?>--<?= $g2; ?>-<?= $row_level_2[$opt2['field_id']] ?>--<?= $g3; ?>-<?= $row_level_3[$opt3['field_id']]; ?>">
                                    <?php
            
                                    foreach ($res_level_4 as $row_level_4) {
                                    ?>
                                        <!-- Links no quarto nível -->
                                        <a href="#<?= $g1; ?>-<?= $row_level_1[$opt1['field_id']]; ?>--<?= $g2; ?>-<?= $row_level_2[$opt2['field_id']]; ?>--<?= $g3; ?>-<?= $row_level_3[$opt3['field_id']]; ?>--<?= $g4; ?>-<?= $row_level_4[$opt4['field_id']]; ?>" class="list-group-item" data-toggle="collapse">

                                            <div class="card-header bg-light" >
                                                <span class="glyphicon icon-expand"></span>&nbsp;
                                                <span class="badge badge-light p-2" data-toggle="popover" data-content="<?= $opt1['label']; ?>" data-placement="top" data-trigger="hover">
                                                    <?php
                                                        echo $row_level_1[$opt1['label']];
                                                    ?>
                                                </span>
                                                &nbsp;<i class="fas fa-angle-right"></i>&nbsp;
                                                <span class="badge badge-light p-2" data-toggle="popover" data-content="<?= $opt2['label']; ?>" data-placement="top" data-trigger="hover">
                                                    <?php
                                                        echo $row_level_2[$opt2['label']];
                                                    ?>
                                                </span>
                                                &nbsp;<i class="fas fa-angle-right"></i>&nbsp;
                                                <span class="badge badge-light p-2" data-toggle="popover" data-content="<?= $opt3['label']; ?>" data-placement="top" data-trigger="hover">
                                                    <?php
                                                        echo $row_level_3[$opt3['label']];
                                                    ?>
                                                </span>
                                                &nbsp;<i class="fas fa-angle-right"></i>&nbsp;
                                                <span class="badge badge-light p-2" data-toggle="popover" data-content="<?= $opt4['label']; ?>" data-placement="top" data-trigger="hover">
                                                    <?php
                                                        echo $row_level_4[$opt4['label']];
                                                    ?>
                                                </span>

                                                <span class="badge badge-primary p-2 "><?= $row_level_4['total']; ?></span>
                                            </div>

                                        </a>
                                    <?php
            
                                        if (isset($post['group_5']) && array_key_exists($post['group_5'], $options)) {
                                            
                                            $group_4_id_or_null = (empty($row_level_4[$opt4['field_id']]) ? " IS NULL" : " = " . $row_level_4[$opt4['field_id']]);

                                            $g5 = $post['group_5'];
                                            $opt5 = $selectedLevels[5];
                                            $val4 = $row_level_4[$opt4['field_id']];
                                            $params4 = [];

                                            // Lógica para lidar com NULL de forma segura
                                            if ($val4 === null || $val4 === '' || $val4 === '0' || $val4 === '-1') {
                                                $whereConditionOpt4 = "{$opt4['sql_alias']} IS NULL";
                                            } else {
                                                $whereConditionOpt4 = "{$opt4['sql_alias']} = ?";
                                                $params4[] = $val4; // O valor vai para o placeholder
                                            }



                                            $sql_level_5 = "SELECT 
                                                COUNT(*) total, 
                                                {$opt1['alias']}.{$opt1['field_id']},
                                                COALESCE ({$opt1['alias']}.{$opt1['field_name']}, 'N/A') AS 
                                                \"{$opt1['label']}\",
                        
                                                {$opt2['alias']}.{$opt2['field_id']},
                                                COALESCE ({$opt2['alias']}.{$opt2['field_name']}, 'N/A') AS 
                                                    \"{$opt2['label']}\",
                        
                                                {$opt3['alias']}.{$opt3['field_id']},
                                                COALESCE ({$opt3['alias']}.{$opt3['field_name']}, 'N/A') AS 
                                                    \"{$opt3['label']}\",
            
                                                {$opt4['alias']}.{$opt4['field_id']},
                                                COALESCE ({$opt4['alias']}.{$opt4['field_name']}, 'N/A') AS 
                                                    \"{$opt4['label']}\",

                                                {$opt5['alias']}.{$opt5['field_id']},
                                                COALESCE ({$opt5['alias']}.{$opt5['field_name']}, 'N/A') AS 
                                                    \"{$opt5['label']}\"
                                                FROM 
                                                    problemas p

                                                    LEFT JOIN {$opt1['table']} {$opt1['alias']} ON {$opt1['alias']}.{$opt1['field_id']} = {$opt1['table_reference_alias']}.{$opt1['field_reference']}

                                                    LEFT JOIN {$opt2['table']} {$opt2['alias']} ON {$opt2['alias']}.{$opt2['field_id']} = {$opt2['table_reference_alias']}.{$opt2['field_reference']}

                                                    LEFT JOIN {$opt3['table']} {$opt3['alias']} ON {$opt3['alias']}.{$opt3['field_id']} = {$opt3['table_reference_alias']}.{$opt3['field_reference']}

                                                    LEFT JOIN {$opt4['table']} {$opt4['alias']} ON {$opt4['alias']}.{$opt4['field_id']} = {$opt4['table_reference_alias']}.{$opt4['field_reference']}

                                                    LEFT JOIN {$opt5['table']} {$opt5['alias']} ON {$opt5['alias']}.{$opt5['field_id']} = {$opt5['table_reference_alias']}.{$opt5['field_reference']}
                        
                                                WHERE
                                                    $whereConditionOpt1 AND 
                                                    $whereConditionOpt2 AND 
                                                    $whereConditionOpt3 AND 
                                                    $whereConditionOpt4


                                                    {$termsHavingScripts}
                        
                                                GROUP BY
                                                    {$opt1['alias']}.{$opt1['field_id']},
                                                    {$opt1['alias']}.{$opt1['field_name']},
                        
                                                    {$opt2['alias']}.{$opt2['field_id']},
                                                    {$opt2['alias']}.{$opt2['field_name']}, 
                        
                                                    {$opt3['alias']}.{$opt3['field_id']},
                                                    {$opt3['alias']}.{$opt3['field_name']},
            
                                                    {$opt4['alias']}.{$opt4['field_id']},
                                                    {$opt4['alias']}.{$opt4['field_name']},

                                                    {$opt5['alias']}.{$opt5['field_id']},
                                                    {$opt5['alias']}.{$opt5['field_name']}
                                                ORDER BY
                                                    total DESC
                                            ";
                                            $fullParams = array_merge($params1, $params2, $params3, $params4);
                                            try {
                                                $res_level_5 = $conn->prepare($sql_level_5);
                                                $res_level_5->execute($fullParams);
                                                $res_level_5 = $res_level_5->fetchAll();

                                                ?>
                                                <!-- Div que envolve os links do quinto nível: baseado nas informações do group_4 -->
                                                <div class="list-group collapse" id="<?= $g1; ?>-<?= $row_level_1[$opt1['field_id']] ?>--<?= $g2; ?>-<?= $row_level_2[$opt2['field_id']] ?>--<?= $g3; ?>-<?= $row_level_3[$opt3['field_id']] ?>--<?= $g4; ?>-<?= $row_level_4[$opt4['field_id']] ?>">
                                                <?php
                        
                                                foreach ($res_level_5 as $row_level_5) {
                                                ?>
                                                    <!-- Links no quino nível -->
                                                    <a href="#<?= $g1; ?>-<?= $row_level_1[$opt1['field_id']] ?>--<?= $g2; ?>-<?= $row_level_2[$opt2['field_id']] ?>--<?= $g3; ?>-<?= $row_level_3[$opt3['field_id']] ?>--<?= $g4; ?>-<?= $row_level_4[$opt4['field_id']] ?>--<?= $g5; ?>-<?= $row_level_5[$opt5['field_id']] ?>" class="list-group-item" data-toggle="collapse">

                                                        <div class="card-header bg-light" >
                                                            <span class="glyphicon icon-expand"></span>&nbsp;
                                                            <span class="badge badge-light p-2" data-toggle="popover" data-content="<?= $opt1['label']; ?>" data-placement="top" data-trigger="hover">
                                                                <?php
                                                                    echo $row_level_1[$opt1['label']];
                                                                ?>
                                                            </span>
                                                            &nbsp;<i class="fas fa-angle-right"></i>&nbsp;
                                                            <span class="badge badge-light p-2" data-toggle="popover" data-content="<?= $opt2['label']; ?>" data-placement="top" data-trigger="hover">
                                                                <?php
                                                                    echo $row_level_2[$opt2['label']];
                                                                ?>
                                                            </span>
                                                            &nbsp;<i class="fas fa-angle-right"></i>&nbsp;
                                                            <span class="badge badge-light p-2" data-toggle="popover" data-content="<?= $opt3['label']; ?>" data-placement="top" data-trigger="hover">
                                                                <?php
                                                                    echo $row_level_3[$opt3['label']];
                                                                ?>
                                                            </span>
                                                            &nbsp;<i class="fas fa-angle-right"></i>&nbsp;
                                                            <span class="badge badge-light p-2" data-toggle="popover" data-content="<?= $opt4['label']; ?>" data-placement="top" data-trigger="hover">
                                                                <?php
                                                                    echo $row_level_4[$opt4['label']];
                                                                ?>
                                                            </span>
                                                            &nbsp;<i class="fas fa-angle-right"></i>&nbsp;
                                                            <span class="badge badge-light p-2" data-toggle="popover" data-content="<?= $opt5['label']; ?>" data-placement="top" data-trigger="hover">
                                                                <?php
                                                                    echo $row_level_5[$opt5['label']];
                                                                ?>
                                                            </span>


                                                            <span class="badge badge-primary p-2 "><?= $row_level_5['total']; ?></span>
                                                        </div>
                                                        
                                                    </a>

                                            <?php
                                                if (isset($post['group_6']) && array_key_exists($post['group_6'], $options)) {
                                            
                                                    $group_5_id_or_null = (empty($row_level_5[$opt5['field_id']]) ? " IS NULL" : " = " . $row_level_5[$opt5['field_id']]);

                                                    $g6 = $post['group_6'];
                                                    $opt6 = $selectedLevels[6];
                                                    $val5 = $row_level_5[$opt5['field_id']];
                                                    $params5 = [];

                                                    // Lógica para lidar com NULL de forma segura
                                                    if ($val5 === null || $val5 === '' || $val5 === '0' || $val5 === '-1') {
                                                        $whereConditionOpt5 = "{$opt5['sql_alias']} IS NULL";
                                                    } else {
                                                        $whereConditionOpt5 = "{$opt5['sql_alias']} = ?";
                                                        $params5[] = $val5; // O valor vai para o placeholder
                                                    }


                                                    $sql_level_6 = "SELECT 
                                                        COUNT(*) total, 
                                                        {$opt1['alias']}.{$opt1['field_id']},
                                                        COALESCE ({$opt1['alias']}.{$opt1['field_name']}, 'N/A') AS 
                                                        \"{$opt1['label']}\",
                                
                                                        {$opt2['alias']}.{$opt2['field_id']},
                                                        COALESCE ({$opt2['alias']}.{$opt2['field_name']}, 'N/A') AS 
                                                            \"{$opt2['label']}\",
                                
                                                        {$opt3['alias']}.{$opt3['field_id']},
                                                        COALESCE ({$opt3['alias']}.{$opt3['field_name']}, 'N/A') AS 
                                                            \"{$opt3['label']}\",
                    
                                                        {$opt4['alias']}.{$opt4['field_id']},
                                                        COALESCE ({$opt4['alias']}.{$opt4['field_name']}, 'N/A') AS 
                                                            \"{$opt4['label']}\",

                                                        {$opt5['alias']}.{$opt5['field_id']},
                                                        COALESCE ({$opt5['alias']}.{$opt5['field_name']}, 'N/A') AS 
                                                            \"{$opt5['label']}\",

                                                        {$opt6['alias']}.{$opt6['field_id']},
                                                        COALESCE ({$opt6['alias']}.{$opt6['field_name']}, 'N/A') AS 
                                                            \"{$opt6['label']}\"
                                                        FROM 
                                                            problemas p

                                                            LEFT JOIN {$opt1['table']} {$opt1['alias']} ON {$opt1['alias']}.{$opt1['field_id']} = {$opt1['table_reference_alias']}.{$opt1['field_reference']}

                                                            LEFT JOIN {$opt2['table']} {$opt2['alias']} ON {$opt2['alias']}.{$opt2['field_id']} = {$opt2['table_reference_alias']}.{$opt2['field_reference']}

                                                            LEFT JOIN {$opt3['table']} {$opt3['alias']} ON {$opt3['alias']}.{$opt3['field_id']} = {$opt3['table_reference_alias']}.{$opt3['field_reference']}

                                                            LEFT JOIN {$opt4['table']} {$opt4['alias']} ON {$opt4['alias']}.{$opt4['field_id']} = {$opt4['table_reference_alias']}.{$opt4['field_reference']}

                                                            LEFT JOIN {$opt5['table']} {$opt5['alias']} ON {$opt5['alias']}.{$opt5['field_id']} = {$opt5['table_reference_alias']}.{$opt5['field_reference']}

                                                            LEFT JOIN {$opt6['table']} {$opt6['alias']} ON {$opt6['alias']}.{$opt6['field_id']} = {$opt6['table_reference_alias']}.{$opt6['field_reference']}
                                
                                                        WHERE
                                                            
                                                            {$whereConditionOpt1} AND 
                                                            {$whereConditionOpt2} AND 
                                                            {$whereConditionOpt3} AND 
                                                            {$whereConditionOpt4} AND
                                                            {$whereConditionOpt5}
                                
                                                            {$termsHavingScripts}
                                                        GROUP BY
                                                            {$opt1['alias']}.{$opt1['field_id']},
                                                            {$opt1['alias']}.{$opt1['field_name']},
                                
                                                            {$opt2['alias']}.{$opt2['field_id']},
                                                            {$opt2['alias']}.{$opt2['field_name']}, 
                                
                                                            {$opt3['alias']}.{$opt3['field_id']},
                                                            {$opt3['alias']}.{$opt3['field_name']},
                    
                                                            {$opt4['alias']}.{$opt4['field_id']},
                                                            {$opt4['alias']}.{$opt4['field_name']},

                                                            {$opt5['alias']}.{$opt5['field_id']},
                                                            {$opt5['alias']}.{$opt5['field_name']},

                                                            {$opt6['alias']}.{$opt6['field_id']},
                                                            {$opt6['alias']}.{$opt6['field_name']}
                                                        ORDER BY
                                                            total DESC
                                                    ";
                                                    
                                                    $fullParams = array_merge($params1, $params2, $params3, $params4, $params5);

                                                    try {
                                                        $res_level_6 = $conn->prepare($sql_level_6);
                                                        $res_level_6->execute($fullParams);
                                                        $res_level_6 = $res_level_6->fetchAll();

                                                        ?>
                                                        <!-- Div que envolve os links do sexto nível: baseado nas informações do group_5 -->
                                                        <div class="list-group collapse" id="<?= $g1; ?>-<?= $row_level_1[$opt1['field_id']] ?>--<?= $g2; ?>-<?= $row_level_2[$opt2['field_id']] ?>--<?= $g3; ?>-<?= $row_level_3[$opt3['field_id']] ?>--<?= $g4; ?>-<?= $row_level_4[$opt4['field_id']] ?>--<?= $g5; ?>-<?= $row_level_5[$opt5['field_id']] ?>">
                                                        <?php
                                
                                                        foreach ($res_level_6 as $row_level_6) {
                                                        ?>
                                                            <!-- Links no sexto nível -->
                                                            <a href="#<?= $g1; ?>-<?= $row_level_1[$opt1['field_id']] ?>--<?= $g2; ?>-<?= $row_level_2[$opt2['field_id']] ?>--<?= $g3; ?>-<?= $row_level_3[$opt3['field_id']] ?>--<?= $g4; ?>-<?= $row_level_4[$opt4['field_id']] ?>--<?= $g5; ?>-<?= $row_level_5[$opt5['field_id']] ?>--<?= $g6; ?>-<?= $row_level_6[$opt6['field_id']] ?>" class="list-group-item" data-toggle="collapse">

                                                                <div class="card-header bg-light" >
                                                                    <span class="glyphicon icon-expand"></span>&nbsp;
                                                                    <span class="badge badge-light p-2" data-toggle="popover" data-content="<?= $opt1['label']; ?>" data-placement="top" data-trigger="hover">
                                                                        <?php
                                                                            echo $row_level_1[$opt1['label']];
                                                                        ?>
                                                                    </span>
                                                                    &nbsp;<i class="fas fa-angle-right"></i>&nbsp;
                                                                    <span class="badge badge-light p-2" data-toggle="popover" data-content="<?= $opt2['label']; ?>" data-placement="top" data-trigger="hover">
                                                                        <?php
                                                                            echo $row_level_2[$opt2['label']];
                                                                        ?>
                                                                    </span>
                                                                    &nbsp;<i class="fas fa-angle-right"></i>&nbsp;
                                                                    <span class="badge badge-light p-2" data-toggle="popover" data-content="<?= $opt3['label']; ?>" data-placement="top" data-trigger="hover">
                                                                        <?php
                                                                            echo $row_level_3[$opt3['label']];
                                                                        ?>
                                                                    </span>
                                                                    &nbsp;<i class="fas fa-angle-right"></i>&nbsp;
                                                                    <span class="badge badge-light p-2" data-toggle="popover" data-content="<?= $opt4['label']; ?>" data-placement="top" data-trigger="hover">
                                                                        <?php
                                                                            echo $row_level_4[$opt4['label']];
                                                                        ?>
                                                                    </span>
                                                                    &nbsp;<i class="fas fa-angle-right"></i>&nbsp;
                                                                    <span class="badge badge-light p-2" data-toggle="popover" data-content="<?= $opt5['label']; ?>" data-placement="top" data-trigger="hover">
                                                                        <?php
                                                                            echo $row_level_5[$opt5['label']];
                                                                        ?>
                                                                    </span>
                                                                    &nbsp;<i class="fas fa-angle-right"></i>&nbsp;
                                                                    <span class="badge badge-light p-2" data-toggle="popover" data-content="<?= $opt6['label']; ?>" data-placement="top" data-trigger="hover">
                                                                        <?php
                                                                            echo $row_level_6[$opt6['label']];
                                                                        ?>
                                                                    </span>


                                                                    <span class="badge badge-primary p-2 "><?= $row_level_6['total']; ?></span>
                                                                </div>
                                                                
                                                            </a>


                                                            <!-- Listagem dos chamados no sexto nível -->
                                                            <div class="list-group-item collapse" id="<?= $g1; ?>-<?= $row_level_1[$opt1['field_id']] ?>--<?= $g2; ?>-<?= $row_level_2[$opt2['field_id']] ?>--<?= $g3; ?>-<?= $row_level_3[$opt3['field_id']] ?>--<?= $g4; ?>-<?= $row_level_4[$opt4['field_id']] ?>--<?= $g5; ?>-<?= $row_level_5[$opt5['field_id']] ?>--<?= $g6; ?>-<?= $row_level_6[$opt6['field_id']] ?>">
                                                                
                                                            </div>
                                                            
                                                        <?php
                                                        }
                                
                                                        ?>
                                                        </div><!-- Envolve os links do sexto nível -->
                                                        <?php
                                
                                
                                
                                                    }
                                                    catch (\Exception $e) {
                                                        logDatabaseError($e, __METHOD__);
                                                        echo message('danger', 'Ooops!', trans('SOME_ERROR_DONT_PROCEED'), '', '', 1);
                                                        return;
                                                    }
                    
                                                } else {
                                                    /**
                                                     * Não tem o sexto filtro
                                                     * Exibe a listagem com base apenas no quinto filtro
                                                     */
                                                    ?>
                                                    <div class="list-group-item collapse" id="<?= $g1; ?>-<?= $row_level_1[$opt1['field_id']]; ?>--<?= $g2; ?>-<?= $row_level_2[$opt2['field_id']]; ?>--<?= $g3; ?>-<?= $row_level_3[$opt3['field_id']]; ?>--<?= $g4; ?>-<?= $row_level_4[$opt4['field_id']]; ?>--<?= $g5; ?>-<?= $row_level_5[$opt5['field_id']]; ?>">
                                                        
                                                    </div>
                                                <?php
                                                }
                                                ?>



                                                     <!-- Listagem dos chamados no quinto nível -->
                                                    <div class="list-group-item collapse" id="<?= $g1; ?>-<?= $row_level_1[$opt1['field_id']] ?>--<?= $g2; ?>-<?= $row_level_2[$opt2['field_id']] ?>--<?= $g3; ?>-<?= $row_level_3[$opt3['field_id']] ?>--<?= $g4; ?>-<?= $row_level_4[$opt4['field_id']] ?>--<?= $g5; ?>-<?= $row_level_5[$opt5['field_id']] ?>">
                                                        
                                                    </div>
                                                    
                                                <?php
                                            }
                        
                                                ?>
                                                </div><!-- Envolve os links do quinto nível -->
                                                <?php
                        
                        
                        
                                            }
                                            catch (\Exception $e) {
                                                logDatabaseError($e, __METHOD__);
                                                // echo message('danger', 'Ooops!', '<hr>' . $sql_level_5 . $exception, '', '', 1);
                                                echo message('danger', 'Ooops!', trans('SOME_ERROR_DONT_PROCEED'), '', '', 1);
                                                return;
                                            }
            
                                        } else {
                                            /**
                                             * Não tem o quinto filtro
                                             * Exibe a listagem com base apenas no quarto filtro
                                             */
                                            ?>
                                            <div class="list-group-item collapse" id="<?= $g1; ?>-<?= $row_level_1[$opt1['field_id']]; ?>--<?= $g2; ?>-<?= $row_level_2[$opt2['field_id']]; ?>--<?= $g3; ?>-<?= $row_level_3[$opt3['field_id']]; ?>--<?= $g4; ?>-<?= $row_level_4[$opt4['field_id']]; ?>">
                                                
                                            </div>
                                        <?php
                                        }
                                    }
            
                                    ?>
                                    </div><!-- Envolve os links do quarto nível -->
                                    <?php
                                }
                                catch (\Exception $e) {
                                    logDatabaseError($e, __METHOD__);
                                    // echo message('danger', 'Ooops!', '<hr>' . $sql_level_4 . $exception, '', '', 1);
                                    echo message('danger', 'Ooops!', trans('SOME_ERROR_DONT_PROCEED'), '', '', 1);
                                    return;
                                }
                            } else {
                                /**
                                 * Não tem o quarto filtro
                                 * Exibe a listagem com base apenas no terceiro filtro
                                 */
                                ?>
                                <div class="list-group-item collapse" id="<?= $g1; ?>-<?= $row_level_1[$opt1['field_id']]; ?>--<?= $g2; ?>-<?= $row_level_2[$opt2['field_id']]; ?>--<?= $g3; ?>-<?= $row_level_3[$options[$post['group_3']]['field_id']]; ?>">
                                    
                                </div>
                            <?php
                            }
                        }

                        ?>
                        </div><!-- Envolve os links do terceiro nível -->
                        <?php
                    }
                    catch (\Exception $e) {
                        logDatabaseError($e, __METHOD__);
                        echo message('danger', 'Ooops!', trans('SOME_ERROR_DONT_PROCEED'), '', '', 1);
                        return;
                    }

                } else {
                    /**
                     * Não tem o terceiro filtro
                     * Exibe a listagem com base apenas no segundo filtro
                     */
                    ?>
                        <div class="list-group-item collapse" id="<?= $g1; ?>-<?= $row_level_1[$opt1['field_id']]; ?>--<?= $g2; ?>-<?= $row_level_2[$opt2['field_id']]; ?>">
                            
                        </div>
                    <?php
                }

            }
        
            ?>
                </div> <!-- Envolve os links do segundo nível -->
            <?php
        } else {
            /**
             * Não tem o segundo filtro
             * Exibe a listagem com base apenas no primeiro filtro
             */
            ?>
                <div class="list-group-item collapse" id="<?= $g1; ?>-<?= $row_level_1[$opt1['field_id']] ?>">
                    
                </div>
            <?php
        }
    }
    
} else {
    /**
     * Nenhum filtro de agrupamento
     * Exibirá todos os chamados em aberto para as áreas do usuário logado
     */
    ?>
        <div class="list-group-item " id="show_all-1">
            <?= message('info', 'Ooops!', trans('SELECT_AT_LEAST_ONE_FIELD_TO_GROUP'), '', '', 1); ?>
        </div>
    <?php
}



?>
        </div> <!-- list-group-root -->
    </div> <!-- just-padding -->
<?php




