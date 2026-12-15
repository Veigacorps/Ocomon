<?php
require_once  __DIR__ . "/" . "../../includes/safe_session.php";
require_once (__DIR__ . "/" . "../../includes/classes/ConnectPDO.php");
use includes\classes\ConnectPDO;

if ($_SESSION['s_logado'] != 1 || ($_SESSION['s_nivel'] != 1 && $_SESSION['s_nivel'] != 2)) {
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

$post = (isset($_POST) ? $_POST : '');

if (empty($post)) {
    exit;
}

$options = [
    'client' => [
        'label' => trans('CLIENT'),
        'table' => 'clients',
        'field_id' => 'id',
        'field_name' => 'nickname',
        'table_reference' => 'instituicao',
        'table_reference_alias' => 'un',
        'field_reference' => 'inst_client',
        'sql_alias' => 'cl.id',
        'alias' => 'cl'
    ],
    'category' => [
        'label' => trans('ASSET_CATEGORY'),
        'table' => 'assets_categories',
        'field_id' => 'id',
        'field_name' => 'cat_name',
        'table_reference' => 'tipo_equip',
        'table_reference_alias' => 't',
        'field_reference' => 'tipo_categoria',
        'sql_alias' => 'cat.id',
        'alias' => 'cat'
    ],
    'asset_type' => [
        'label' => trans('ASSET_TYPE'),
        'table' => 'tipo_equip',
        'field_id' => 'tipo_cod',
        'field_name' => 'tipo_nome',
        'table_reference' => 'equipamentos',
        'table_reference_alias' => 'e',
        'field_reference' => 'comp_tipo_equip',
        'sql_alias' => 't.tipo_cod',
        'alias' => 't'
    ],
    'unit' => [
        'label' => trans('COL_UNIT'),
        'table' => 'instituicao',
        'field_id' => 'inst_cod',
        'field_name' => 'inst_nome',
        'table_reference' => 'equipamentos',
        'table_reference_alias' => 'e',
        'field_reference' => 'comp_inst',
        'sql_alias' => 'un.inst_cod',
        'alias' => 'un'
    ],
    'department' => [
        'label' => trans('DEPARTMENT'),
        'table' => 'localizacao',
        'field_id' => 'loc_id',
        'field_name' => 'local',
        'table_reference' => 'equipamentos',
        'table_reference_alias' => 'e',
        'field_reference' => 'comp_local',
        'sql_alias' => 'l.loc_id',
        'alias' => 'l'
    ],
    'model' => [
        'label' => trans('COL_MODEL'),
        'table' => 'marcas_comp',
        'field_id' => 'marc_cod',
        'field_name' => 'marc_nome',
        'table_reference' => 'equipamentos',
        'table_reference_alias' => 'e',
        'field_reference' => 'comp_marca',
        'sql_alias' => 'm.marc_cod',
        'alias' => 'm'
    ],
    'state' => [
        'label' => trans('STATE'),
        'table' => 'situacao',
        'field_id' => 'situac_cod',
        'field_name' => 'situac_nome',
        'table_reference' => 'equipamentos',
        'table_reference_alias' => 'e',
        'field_reference' => 'comp_situac',
        'sql_alias' => 's.situac_cod',
        'alias' => 's'
    ],
    'manufacturer' => [
        'label' => trans('COL_MANUFACTURER'),
        'table' => 'fabricantes',
        'field_id' => 'fab_cod',
        'field_name' => 'fab_nome',
        'table_reference' => 'equipamentos',
        'table_reference_alias' => 'e',
        'field_reference' => 'comp_fab',
        'sql_alias' => 'f.fab_cod',
        'alias' => 'f'
    ]
];


$queryForTypes = [
    1 => "",
    2 => "AND (e.is_product IS NULL OR e.is_product = 0) ",
    3 => "AND e.is_product = 1"
];

$titleForTypes = [
    1 => trans('ASSETS_AND_RESOURCES_IN_SYSTEM'),
    2 => trans('ASSETS_IN_SYSTEM'),
    3 => trans('RESOURCES_IN_SYSTEM')
];


$queryAvailability = [
    1 => "",
    2 => " AND uxa.id IS NULL ", /* disponíveis */
    3 => " AND uxa.id IS NOT NULL " /* Nao disponíveis */
];

$titleForAvailability = [
    1 => trans('ANY_AVAILABILITY'),
    2 => trans('AVAILABLE'),
    3 => trans('IN_USE')
];

/* Controle para apenas unidades visíveis pela área primária do usuário */
$terms = "";
$placeholdersUnitsValues = [];
if (!empty($_SESSION['s_allowed_units'])) {

    $placeholdersUnitsValues = explode(',', $_SESSION['s_allowed_units']);
    $placeholdersUnitsValues = array_map('intval', $placeholdersUnitsValues);
    $placeholdersUnitsValues = array_filter($placeholdersUnitsValues);
    $placeholdersUnitsValues = array_unique($placeholdersUnitsValues);

    $placeholdersUnits = implode(',', array_fill(0, count($placeholdersUnitsValues), '?'));

    $terms = " AND un.inst_cod IN ({$placeholdersUnits}) ";
}



$terms_resources = "";
$terms_resources = (isset($post['group_0']) && array_key_exists($post['group_0'], $queryForTypes) ? $queryForTypes[$post['group_0']] : "");

$terms_availability = "";
$terms_availability = (isset($post['group_00']) && array_key_exists($post['group_00'], $queryAvailability) ? $queryAvailability[$post['group_00']] : "");

$qryTotal = "SELECT 
                COUNT(*) AS total  
                FROM 
                    equipamentos e
                    LEFT JOIN users_x_assets uxa ON e.comp_cod = uxa.asset_id AND uxa.is_current = 1,
                    instituicao un,
                    tipo_equip t
                    LEFT JOIN assets_categories cat ON cat.id = t.tipo_categoria
                WHERE 
                    e.comp_inst = un.inst_cod AND
                    e.comp_tipo_equip = t.tipo_cod 
                    {$terms}
                    {$terms_resources}
                    {$terms_availability}
                ";

$fullParams = $placeholdersUnitsValues;
$res = $conn->prepare($qryTotal);
$res->execute($fullParams);
$regTotal = $res->fetch()['total'];


if (isset($_SESSION['flash']) && !empty($_SESSION['flash'])) {
    echo $_SESSION['flash'];
    $_SESSION['flash'] = '';
}

?>
    <div id="assets_group"> <!-- class="just-padding" -->
        <p><?= trans('THEREARE'); ?>&nbsp;<span class="font-weight-bold text-danger"><?= $regTotal; ?></span>&nbsp;<?= $titleForTypes[$post['group_0']]; ?>:</p>

        <div class="list-group list-group-root well">
<?php

if (isset($post['group_1']) && array_key_exists($post['group_1'], $options)) {
    /* Primeiro filtro de agrupamento */

    $g1 = $post['group_1'];
    $opt1 = $options[$g1];


    $sql_level_1 = "SELECT 
            COUNT(*) total, 
            {$opt1['alias']}.{$opt1['field_id']},
            COALESCE ({$opt1['alias']}.{$opt1['field_name']}, 'N/A') AS 
                \"{$opt1['label']}\"
        FROM 
            (((equipamentos e LEFT JOIN users_x_assets uxa ON e.comp_cod = uxa.asset_id AND uxa.is_current = 1,
            tipo_equip t,
            marcas_comp m,
            fabricantes f,
            localizacao l,
            instituicao un
            LEFT JOIN clients cl ON cl.id = un.inst_client)
            LEFT JOIN assets_categories cat ON cat.id = t.tipo_categoria)
            LEFT JOIN situacao s ON s.situac_cod = e.comp_situac)

        WHERE
            e.comp_inst = un.inst_cod AND 
            e.comp_tipo_equip = t.tipo_cod AND 
            e.comp_marca = m.marc_cod AND 
            e.comp_fab = f.fab_cod AND 
            e.comp_local = l.loc_id 
            {$terms}
            {$terms_resources}
            {$terms_availability}

        GROUP BY
            {$opt1['alias']}.{$opt1['field_id']},
            {$opt1['alias']}.{$opt1['field_name']}
        ORDER BY
            total DESC
    ";

    $fullParams = $placeholdersUnitsValues;
    try {
        $res_level_1 = $conn->prepare($sql_level_1);
        $res_level_1->execute($fullParams);
    }
    catch (\Exception $e) {
        logDatabaseError($e, __METHOD__);
        $exception .= "<hr>". $sql_level_1 . "<hr>". $e->getMessage();
        echo message('danger', 'Ooops!', trans('SOME_ERROR_DONT_PROCEED'), '', '', 1); //. $exception
        return;
    }

    foreach ($res_level_1->fetchAll() as $row_level_1) {
    ?>
        <!-- Links no primeiro nivel -->
        <a href="#<?= $g1; ?>-<?= $row_level_1[$opt1['field_id']] ?>" class="list-group-item" data-toggle="collapse">
            
            <div class="card-header bg-light" >
                <span class="glyphicon icon-expand"></span>&nbsp;
                <span class="badge badge-light p-2" data-toggle="popover" data-content="<?= $opt1['label']; ?>" data-placement="top" data-trigger="hover">
                    <?= $row_level_1[$opt1['label']]; ?>
                </span>
                <span class="badge badge-primary p-2 "><?= $row_level_1['total']; ?></span>
            </div>
        </a>
        <?php

        if (isset($post['group_2']) && array_key_exists($post['group_2'], $options)) {

            $g2 = $post['group_2'];
            $opt2 = $options[$g2];

            $val1 = $row_level_1[$opt1['field_id']];
            $params1 = [];

            /* Tratamento para os casos de comparação onde o campo não possui informações - nulo */
            if ($val1 === null || $val1 === '' || $val1 === '0' || $val1 === '-1') {
                $whereConditionOpt1 = "{$opt1['sql_alias']} IS NULL";
            } else {
                $whereConditionOpt1 = "{$opt1['sql_alias']} = ?";
                $params1[] = $val1; // O valor vai para o placeholder
            }


            $sql_level_2 = "SELECT 
                COUNT(*) total, 
                {$opt1['alias']}.{$opt1['field_id']},
                COALESCE ({$opt1['alias']}.{$opt1['field_name']}, 'N/A') AS 
                \"{$opt1['label']}\",

                {$opt2['alias']}.{$opt2['field_id']},
                COALESCE ({$opt2['alias']}.{$opt2['field_name']}, 'N/A') AS 
                    \"{$opt2['label']}\"
                
                FROM 
                    (((equipamentos e LEFT JOIN users_x_assets uxa ON e.comp_cod = uxa.asset_id AND uxa.is_current = 1,
                    tipo_equip t,
                    marcas_comp m,
                    fabricantes f,
                    localizacao l,
                    instituicao un
                    LEFT JOIN clients cl ON cl.id = un.inst_client)
                    LEFT JOIN assets_categories cat ON cat.id = t.tipo_categoria)
                    LEFT JOIN situacao s ON s.situac_cod = e.comp_situac)

                WHERE

                   {$whereConditionOpt1} AND 

                    e.comp_inst = un.inst_cod AND 
                    e.comp_tipo_equip = t.tipo_cod AND 
                    e.comp_marca = m.marc_cod AND 
                    e.comp_fab = f.fab_cod AND 
                    e.comp_local = l.loc_id 
                    {$terms}
                    {$terms_resources}
                    {$terms_availability}


                GROUP BY
                    {$opt1['alias']}.{$opt1['field_id']},
                    {$opt1['alias']}.{$opt1['field_name']},

                    {$opt2['alias']}.{$opt2['field_id']},
                    {$opt2['alias']}.{$opt2['field_name']}
                ORDER BY
                    total DESC
            ";
            
            $fullParams = array_merge($params1, $placeholdersUnitsValues);

            try {
                $res_level_2 = $conn->prepare($sql_level_2);
                $res_level_2->execute($fullParams);


            } catch (\Exception $e) {
                logDatabaseError($e, __METHOD__);
                $exception .= "<hr>" . $sql_level_2 . "<hr>" . $e->getMessage();
                echo message('danger', 'Ooops!', trans('SOME_ERROR_DONT_PROCEED'), '', '', 1); //. $exception
                return;
            }
        
            
            ?>
                <!-- Div que envolve os links do segundo nível: baseado nas informações do group_1 -->
                <div class="list-group collapse" id="<?= $g1; ?>-<?= $row_level_1[$opt1['field_id']] ?>">
            <?php

            foreach ($res_level_2->fetchAll() as $row_level_2) {
                ?>
                    <!-- Links no segundo nível -->
                    <a href="#<?= $g1; ?>-<?= $row_level_1[$opt1['field_id']] ?>--<?= $g2; ?>-<?= $row_level_2[$opt2['field_id']]; ?>" class="list-group-item" data-toggle="collapse">

                        <div class="card-header bg-light" >
                            <span class="glyphicon icon-expand"></span>&nbsp;
                            <span class="badge badge-light p-2" data-toggle="popover" data-content="<?= $opt1['label']; ?>" data-placement="top" data-trigger="hover">
                                <?= $row_level_1[$opt1['label']]; ?>
                            </span>
                            &nbsp;<i class="fas fa-angle-right"></i>&nbsp;
                            <span class="badge badge-light p-2" data-toggle="popover" data-content="<?= $opt2['label']; ?>" data-placement="top" data-trigger="hover">
                                <?= $row_level_2[$opt2['label']]; ?>
                            </span>
                            <span class="badge badge-primary p-2 "><?= $row_level_2['total']; ?></span>
                        </div>
                    </a>
                <?php

                if (isset($post['group_3']) && array_key_exists($post['group_3'], $options)) {

                    $g3 = $post['group_3'];
                    $opt3 = $options[$g3];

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
                            (((equipamentos e LEFT JOIN users_x_assets uxa ON e.comp_cod = uxa.asset_id AND uxa.is_current = 1,
                            tipo_equip t,
                            marcas_comp m,
                            fabricantes f,
                            localizacao l,
                            instituicao un
                            LEFT JOIN clients cl ON cl.id = un.inst_client)
                            LEFT JOIN assets_categories cat ON cat.id = t.tipo_categoria)
                            LEFT JOIN situacao s ON s.situac_cod = e.comp_situac)

                        WHERE
                            {$whereConditionOpt1} AND 
                            {$whereConditionOpt2} AND 

                            e.comp_inst = un.inst_cod AND 
                            e.comp_tipo_equip = t.tipo_cod AND 
                            e.comp_marca = m.marc_cod AND 
                            e.comp_fab = f.fab_cod AND 
                            e.comp_local = l.loc_id 
                            {$terms}
                            {$terms_resources}
                            {$terms_availability}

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
                    
                    $fullParams = array_merge($params1, $params2, $placeholdersUnitsValues);

                    try {
                        $res_level_3 = $conn->prepare($sql_level_3);
                        $res_level_3->execute($fullParams);

                        ?>
                        <!-- Div que envolve os links do terceiro nível: baseado nas informações do group_2 -->
                        <div class="list-group collapse" id="<?= $g1; ?>-<?= $row_level_1[$opt1['field_id']]; ?>--<?= $g2; ?>-<?= $row_level_2[$opt2['field_id']]; ?>">
                        <?php

                        foreach ($res_level_3->fetchAll() as $row_level_3) {
                        ?>
                            <!-- Links no terceiro nível -->
                            <a href="#<?= $g1; ?>-<?= $row_level_1[$opt1['field_id']]; ?>--<?= $g2; ?>-<?= $row_level_2[$opt2['field_id']] ?>--<?= $g3; ?>-<?= $row_level_3[$opt3['field_id']]; ?>" class="list-group-item" data-toggle="collapse">

                                <div class="card-header bg-light" >
                                    <span class="glyphicon icon-expand"></span>&nbsp;
                                    <span class="badge badge-light p-2" data-toggle="popover" data-content="<?= $opt1['label']; ?>" data-placement="top" data-trigger="hover">
                                        <?= $row_level_1[$opt1['label']]; ?>
                                    </span>
                                    &nbsp;<i class="fas fa-angle-right"></i>&nbsp;
                                    <span class="badge badge-light p-2" data-toggle="popover" data-content="<?= $opt2['label']; ?>" data-placement="top" data-trigger="hover">
                                        <?= $row_level_2[$opt2['label']]; ?>
                                    </span>
                                    &nbsp;<i class="fas fa-angle-right"></i>&nbsp;
                                    <span class="badge badge-light p-2" data-toggle="popover" data-content="<?= $opt3['label']; ?>" data-placement="top" data-trigger="hover">
                                        <?= $row_level_3[$opt3['label']]; ?>
                                    </span>
                                    <span class="badge badge-primary p-2 "><?= $row_level_3['total']; ?></span>
                                </div>
                            </a>
                        <?php

                            if (isset($post['group_4']) && array_key_exists($post['group_4'], $options)) {

                                $g4 = $post['group_4'];
                                $opt4 = $options[$g4];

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
                                        (((equipamentos e LEFT JOIN users_x_assets uxa ON e.comp_cod = uxa.asset_id AND uxa.is_current = 1,
                                        tipo_equip t,
                                        marcas_comp m,
                                        fabricantes f,
                                        localizacao l,
                                        instituicao un
                                        LEFT JOIN clients cl ON cl.id = un.inst_client)
                                        LEFT JOIN assets_categories cat ON cat.id = t.tipo_categoria)
                                        LEFT JOIN situacao s ON s.situac_cod = e.comp_situac)

                                    WHERE

                                        {$whereConditionOpt1} AND 
                                        {$whereConditionOpt2} AND 
                                        {$whereConditionOpt3} AND

                                        e.comp_inst = un.inst_cod AND 
                                        e.comp_tipo_equip = t.tipo_cod AND 
                                        e.comp_marca = m.marc_cod AND 
                                        e.comp_fab = f.fab_cod AND 
                                        e.comp_local = l.loc_id 
                                        {$terms}
                                        {$terms_resources}
                                        {$terms_availability}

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
                                $fullParams = array_merge($params1, $params2, $params3, $placeholdersUnitsValues);

                                try {
                                    $res_level_4 = $conn->prepare($sql_level_4);
                                    $res_level_4->execute($fullParams);
                                    ?>
                                    <!-- Div que envolve os links do quarto nível: baseado nas informações do group_3 -->
                                    <div class="list-group collapse" id="<?= $g1; ?>-<?= $row_level_1[$opt1['field_id']] ?>--<?= $g2; ?>-<?= $row_level_2[$opt2['field_id']] ?>--<?= $g3; ?>-<?= $row_level_3[$opt3['field_id']]; ?>">
                                    <?php
            
                                    foreach ($res_level_4->fetchAll() as $row_level_4) {
                                    ?>
                                        <!-- Links no quarto nível -->
                                        <a href="#<?= $g1; ?>-<?= $row_level_1[$opt1['field_id']]; ?>--<?= $g2; ?>-<?= $row_level_2[$opt2['field_id']]; ?>--<?= $g3; ?>-<?= $row_level_3[$opt3['field_id']]; ?>--<?= $g4; ?>-<?= $row_level_4[$opt4['field_id']]; ?>" class="list-group-item" data-toggle="collapse">

                                            <div class="card-header bg-light" >
                                                <span class="glyphicon icon-expand"></span>&nbsp;
                                                <span class="badge badge-light p-2" data-toggle="popover" data-content="<?= $opt1['label']; ?>" data-placement="top" data-trigger="hover">
                                                    <?= $row_level_1[$opt1['label']]; ?>
                                                </span>
                                                &nbsp;<i class="fas fa-angle-right"></i>&nbsp;
                                                <span class="badge badge-light p-2" data-toggle="popover" data-content="<?= $opt2['label']; ?>" data-placement="top" data-trigger="hover">
                                                    <?= $row_level_2[$opt2['label']]; ?>
                                                </span>
                                                &nbsp;<i class="fas fa-angle-right"></i>&nbsp;
                                                <span class="badge badge-light p-2" data-toggle="popover" data-content="<?= $opt3['label']; ?>" data-placement="top" data-trigger="hover">
                                                    <?= $row_level_3[$opt3['label']]; ?>
                                                </span>
                                                &nbsp;<i class="fas fa-angle-right"></i>&nbsp;
                                                <span class="badge badge-light p-2" data-toggle="popover" data-content="<?= $opt4['label']; ?>" data-placement="top" data-trigger="hover">
                                                    <?= $row_level_4[$opt4['label']]; ?>
                                                </span>

                                                <span class="badge badge-primary p-2 "><?= $row_level_4['total']; ?></span>
                                            </div>

                                        </a>
                                    <?php
            
                                        if (isset($post['group_5']) && array_key_exists($post['group_5'], $options)) {
                                            
                                            $g5 = $post['group_5'];
                                            $opt5 = $options[$g5];
                                            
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
                                                    (((equipamentos e LEFT JOIN users_x_assets uxa ON e.comp_cod = uxa.asset_id AND uxa.is_current = 1,
                                                    tipo_equip t,
                                                    marcas_comp m,
                                                    fabricantes f,
                                                    localizacao l,
                                                    instituicao un
                                                    LEFT JOIN clients cl ON cl.id = un.inst_client)
                                                    LEFT JOIN assets_categories cat ON cat.id = t.tipo_categoria)
                                                    LEFT JOIN situacao s ON s.situac_cod = e.comp_situac)

                                                WHERE
                                                    {$whereConditionOpt1} AND 
                                                    {$whereConditionOpt2} AND 
                                                    {$whereConditionOpt3} AND 
                                                    {$whereConditionOpt4} AND

                                                    e.comp_inst = un.inst_cod AND 
                                                    e.comp_tipo_equip = t.tipo_cod AND 
                                                    e.comp_marca = m.marc_cod AND 
                                                    e.comp_fab = f.fab_cod AND 
                                                    e.comp_local = l.loc_id 
                                                    {$terms}
                                                    {$terms_resources}
                                                    {$terms_availability}
                        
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
                                            $fullParams = array_merge($params1, $params2, $params3, $params4, $placeholdersUnitsValues);
                                            try {
                                                $res_level_5 = $conn->prepare($sql_level_5);
                                                $res_level_5->execute($fullParams);
                                                ?>
                                                <!-- Div que envolve os links do quinto nível: baseado nas informações do group_4 -->
                                                <div class="list-group collapse" id="<?= $g1; ?>-<?= $row_level_1[$opt1['field_id']] ?>--<?= $g2; ?>-<?= $row_level_2[$opt2['field_id']] ?>--<?= $g3; ?>-<?= $row_level_3[$opt3['field_id']] ?>--<?= $g4; ?>-<?= $row_level_4[$opt4['field_id']] ?>">
                                                <?php
                        
                                                foreach ($res_level_5->fetchAll() as $row_level_5) {
                                                ?>
                                                    <!-- Links no quino nível -->
                                                    <a href="#<?= $g1; ?>-<?= $row_level_1[$opt1['field_id']] ?>--<?= $g2; ?>-<?= $row_level_2[$opt2['field_id']] ?>--<?= $g3; ?>-<?= $row_level_3[$opt3['field_id']] ?>--<?= $g4; ?>-<?= $row_level_4[$opt4['field_id']] ?>--<?= $g5; ?>-<?= $row_level_5[$opt5['field_id']] ?>" class="list-group-item" data-toggle="collapse">

                                                        <div class="card-header bg-light" >
                                                            <span class="glyphicon icon-expand"></span>&nbsp;
                                                            <span class="badge badge-light p-2" data-toggle="popover" data-content="<?= $opt1['label']; ?>" data-placement="top" data-trigger="hover">
                                                                <?= $row_level_1[$opt1['label']]; ?>
                                                            </span>
                                                            &nbsp;<i class="fas fa-angle-right"></i>&nbsp;
                                                            <span class="badge badge-light p-2" data-toggle="popover" data-content="<?= $opt2['label']; ?>" data-placement="top" data-trigger="hover">
                                                                <?= $row_level_2[$opt2['label']]; ?>
                                                            </span>
                                                            &nbsp;<i class="fas fa-angle-right"></i>&nbsp;
                                                            <span class="badge badge-light p-2" data-toggle="popover" data-content="<?= $opt3['label']; ?>" data-placement="top" data-trigger="hover">
                                                                <?= $row_level_3[$opt3['label']]; ?>
                                                            </span>
                                                            &nbsp;<i class="fas fa-angle-right"></i>&nbsp;
                                                            <span class="badge badge-light p-2" data-toggle="popover" data-content="<?= $opt4['label']; ?>" data-placement="top" data-trigger="hover">
                                                                <?= $row_level_4[$opt4['label']]; ?>
                                                            </span>
                                                            &nbsp;<i class="fas fa-angle-right"></i>&nbsp;
                                                            <span class="badge badge-light p-2" data-toggle="popover" data-content="<?= $opt5['label']; ?>" data-placement="top" data-trigger="hover">
                                                                <?= $row_level_5[$opt5['label']]; ?>
                                                            </span>


                                                            <span class="badge badge-primary p-2 "><?= $row_level_5['total']; ?></span>
                                                        </div>
                                                        
                                                    </a>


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
                                                $exception .= "<hr>" . $e->getMessage();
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
                                    $exception .= "<hr>" . $e->getMessage();
                                    echo message('danger', 'Ooops!', trans('SOME_ERROR_DONT_PROCEED'), '', '', 1);
                                    return;
                                }
                            } else {
                                /**
                                 * Não tem o quarto filtro
                                 * Exibe a listagem com base apenas no terceiro filtro
                                 */
                                ?>
                                <div class="list-group-item collapse" id="<?= $g1; ?>-<?= $row_level_1[$opt1['field_id']]; ?>--<?= $g2; ?>-<?= $row_level_2[$opt2['field_id']]; ?>--<?= $g3; ?>-<?= $row_level_3[$opt3['field_id']]; ?>">
                                    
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
                        $exception .= "<hr>" . $e->getMessage();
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




