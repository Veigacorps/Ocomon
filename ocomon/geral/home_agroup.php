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
//Todas as áreas que o usuário percente
$uareas = $_SESSION['s_uareas'];
$placeholdersAreasValues = [];
$placeholdersAreasValues = explode(',', $uareas);
$placeholdersAreasValues = array_map('intval', $placeholdersAreasValues);
$placeholdersAreasValues = array_filter($placeholdersAreasValues);
$placeholdersAreasValues = array_unique($placeholdersAreasValues);

$placeholdersAreas = implode(',', array_fill(0, count($placeholdersAreasValues), '?'));

$post = (isset($_POST) ? $_POST : '');

$options = [
    'area' => [
        'label' => trans('SERVICE_AREA'),
        'table' => 'sistemas',
        'field_id' => 'sis_id',
        'field_name' => 'sistema',
        'table_reference' => 'ocorrencias',
        'table_reference_alias' => 'o',
        'field_reference' => 'sistema',
        'sql_alias' => 'o.sistema',
        'alias' => 'ar'
    ],
    'status' => [
        'label' => trans('COL_STATUS'),
        'table' => 'status',
        'field_id' => 'stat_id',
        'field_name' => 'status',
        'table_reference' => 'ocorrencias',
        'table_reference_alias' => 'o',
        'field_reference' => 'status',
        'sql_alias' => 'o.status',
        'alias' => 'st'
    ],
    'client' => [
        'label' => trans('CLIENT'),
        'table' => 'clients',
        'field_id' => 'id',
        'field_name' => 'nickname',
        'table_reference' => 'ocorrencias',
        'table_reference_alias' => 'o',
        'field_reference' => 'client',
        'sql_alias' => 'cl.id',
        'alias' => 'cl'
    ],
    'requester_area' => [
        'label' => trans('REQUESTER_AREA'),
        'table' => 'sistemas',
        'field_id' => 'sis_id',
        'field_name' => 'sistema',
        'table_reference' => 'usuarios',
        'table_reference_alias' => 'ua',
        'field_reference' => 'AREA',
        'sql_alias' => 'uar.sis_id',
        'alias' => 'uar'
    ],
    'priority' => [
        'label' => trans('COL_PRIORITY'),
        'table' => 'prior_atend',
        'field_id' => 'pr_cod',
        'field_name' => 'pr_desc',
        'table_reference' => 'ocorrencias',
        'table_reference_alias' => 'o',
        'field_reference' => 'oco_prior',
        'sql_alias' => 'o.oco_prior',
        'alias' => 'pr'
    ],
    'issue_type' => [
        'label' => trans('ISSUE_TYPE'),
        'table' => 'problemas',
        'field_id' => 'prob_id',
        'field_name' => 'problema',
        'table_reference' => 'ocorrencias',
        'table_reference_alias' => 'o',
        'field_reference' => 'problema',
        'sql_alias' => 'prob.prob_id',
        'alias' => 'prob'
    ],
    'department' => [
        'label' => trans('DEPARTMENT'),
        'table' => 'localizacao',
        'field_id' => 'loc_id',
        'field_name' => 'local',
        'table_reference' => 'ocorrencias',
        'table_reference_alias' => 'o',
        'field_reference' => 'local',
        'sql_alias' => 'loc.loc_id',
        'alias' => 'loc'
    ],
    'unit' => [
        'label' => trans('COL_UNIT'),
        'table' => 'instituicao',
        'field_id' => 'inst_cod',
        'field_name' => 'inst_nome',
        'table_reference' => 'ocorrencias',
        'table_reference_alias' => 'o',
        'field_reference' => 'instituicao',
        'sql_alias' => 'un.inst_cod',
        'alias' => 'un'
    ],
    'opened_by' => [
        'label' => trans('OPENED_BY'),
        'table' => 'usuarios',
        'field_id' => 'user_id',
        'field_name' => 'nome',
        'table_reference' => 'ocorrencias',
        'table_reference_alias' => 'o',
        'field_reference' => 'aberto_por',
        'sql_alias' => 'o.aberto_por',
        'alias' => 'ua'
    ],
    'authorization_status' => [
        'label' => trans('AUTHORIZATION_STATUS'),
        'table' => 'authorization_status',
        'field_id' => 'id',
        'field_name' => 'name_key',
        'table_reference' => 'ocorrencias',
        'table_reference_alias' => 'o',
        'field_reference' => 'authorization_status',
        'sql_alias' => 'o.authorization_status',
        'alias' => 'aus'
    ]
];

$selectedLevels = [];
for ($i = 1; $i <= 5; $i++) {
    $key = "group_$i";
    if (isset($post[$key]) && array_key_exists($post[$key], $options)) {
        $selectedLevels[$i] = $options[$post[$key]];
    }
}

/** Traz o total de chamados, consolidado, em aberto para as áreas do usuário logado */
$qryTotal = "SELECT 
            COUNT(*) AS total  
        FROM 
            ocorrencias o, 
            sistemas a,
            `status` s 
        WHERE 
            o.sistema = a.sis_id AND 
            o.sistema IN ({$placeholdersAreas}) AND
            s.stat_id = o.status AND 
            s.stat_ignored <> 1 AND 
            s.stat_painel IN (1,2)
        ";
$res = $conn->prepare($qryTotal);
$res->execute($placeholdersAreasValues);
$regTotal = $res->fetch()['total'];

?>
    <div id="home_agroup"> <!-- class="just-padding" -->
        <p><?= trans('THEREARE'); ?>&nbsp;<span class="font-weight-bold text-danger"><?= $regTotal; ?></span>&nbsp;<?= trans('HOME_OPENED_CALLS'); ?>:</p>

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
            sistemas ar,
            sistemas uar,
            usuarios ua,
            `status` st,
            prior_atend pr,
            ocorrencias o 

            LEFT JOIN clients cl ON cl.id = o.client
            LEFT JOIN problemas prob ON prob.prob_id = o.problema
            LEFT JOIN localizacao loc ON loc.loc_id = o.local
            LEFT JOIN instituicao un ON un.inst_cod = o.instituicao 
            LEFT JOIN authorization_status aus ON aus.id = o.authorization_status

        WHERE
            o.sistema = ar.sis_id AND 
            o.aberto_por = ua.user_id AND
            uar.sis_id = ua.AREA AND
            o.status = st.stat_id AND 
            st.stat_ignored <> 1 AND 
            st.stat_painel IN (1,2) AND 
            o.oco_prior = pr.pr_cod AND
            o.sistema IN ({$placeholdersAreas})

        GROUP BY
            {$opt1['alias']}.{$opt1['field_id']},
            {$opt1['alias']}.{$opt1['field_name']}
        ORDER BY
            total DESC
    ";

    try {
        $res_level_1 = $conn->prepare($sql_level_1);
        $res_level_1->execute($placeholdersAreasValues);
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
                        /* Se o filtro for por status de autorização, 
                        o campo nome é apenas uma chave para a nomenclatura do status */
                        if ($opt1['table'] == 'authorization_status') {
                            echo trans($row_level_1[$opt1['label']]);
                        } else {
                            echo $row_level_1[$opt1['label']];
                        }
                    ?>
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
                    sistemas ar,
                    sistemas uar,
                    usuarios ua,
                    `status` st,
                    prior_atend pr,
                    ocorrencias o 

                    LEFT JOIN clients cl ON cl.id = o.client
                    LEFT JOIN problemas prob ON prob.prob_id = o.problema
                    LEFT JOIN localizacao loc ON loc.loc_id = o.local
                    LEFT JOIN instituicao un ON un.inst_cod = o.instituicao 
                    LEFT JOIN authorization_status aus ON aus.id = o.authorization_status

                WHERE

                    {$whereConditionOpt1} AND 
                    
                    o.sistema = ar.sis_id AND 
                    o.aberto_por = ua.user_id AND
                    uar.sis_id = ua.AREA AND
                    o.status = st.stat_id AND 
                    st.stat_ignored <> 1 AND 
                    st.stat_painel IN (1,2) AND 
                    o.oco_prior = pr.pr_cod AND
                    o.sistema IN ({$placeholdersAreas})

                GROUP BY
                    {$opt1['alias']}.{$opt1['field_id']},
                    {$opt1['alias']}.{$opt1['field_name']},

                    {$opt2['alias']}.{$opt2['field_id']},
                    {$opt2['alias']}.{$opt2['field_name']}
                ORDER BY
                    total DESC
            ";
            
            $fullParams = array_merge($params1, $placeholdersAreasValues);

            try {
                $res_level_2 = $conn->prepare($sql_level_2);
                $res_level_2->execute($fullParams);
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
                                    /* Se o filtro for por status de autorização, 
                                    o campo nome é apenas uma chave para a nomenclatura do status */
                                    if ($opt1['table'] == 'authorization_status') {
                                        echo trans($row_level_1[$opt1['label']]);
                                    } else {
                                        echo $row_level_1[$opt1['label']];
                                    }
                                ?>
                            </span>
                            &nbsp;<i class="fas fa-angle-right"></i>&nbsp;
                            <span class="badge badge-light p-2" data-toggle="popover" data-content="<?= $opt2['label']; ?>" data-placement="top" data-trigger="hover">
                                <?php
                                    /* Se o filtro for por status de autorização, 
                                    o campo nome é apenas uma chave para a nomenclatura do status */
                                    if ($opt2['table'] == 'authorization_status') {
                                        echo trans($row_level_2[$opt2['label']]);
                                    } else {
                                        echo $row_level_2[$opt2['label']];
                                    }
                                ?>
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
                            sistemas ar,
                            sistemas uar,
                            usuarios ua,
                            `status` st,
                            prior_atend pr,
                            ocorrencias o 

                            LEFT JOIN clients cl ON cl.id = o.client
                            LEFT JOIN problemas prob ON prob.prob_id = o.problema
                            LEFT JOIN localizacao loc ON loc.loc_id = o.local
                            LEFT JOIN instituicao un ON un.inst_cod = o.instituicao 
                            LEFT JOIN authorization_status aus ON aus.id = o.authorization_status

                        WHERE
                            {$whereConditionOpt1} AND
                            {$whereConditionOpt2} AND

                            o.sistema = ar.sis_id AND 
                            o.aberto_por = ua.user_id AND
                            uar.sis_id = ua.AREA AND
                            o.status = st.stat_id AND 
                            st.stat_ignored <> 1 AND 
                            st.stat_painel IN (1,2) AND 
                            o.oco_prior = pr.pr_cod AND
                            o.sistema IN ({$placeholdersAreas})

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
                    
                    $fullParams = array_merge($params1, $params2, $placeholdersAreasValues);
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
                                            /* Se o filtro for por status de autorização, 
                                            o campo nome é apenas uma chave para a nomenclatura do status */
                                            if ($opt1['table'] == 'authorization_status') {
                                                echo trans($row_level_1[$opt1['label']]);
                                            } else {
                                                echo $row_level_1[$opt1['label']];
                                            }
                                        ?>
                                    </span>
                                    &nbsp;<i class="fas fa-angle-right"></i>&nbsp;
                                    <span class="badge badge-light p-2" data-toggle="popover" data-content="<?= $opt2['label']; ?>" data-placement="top" data-trigger="hover">
                                        <?php
                                            /* Se o filtro for por status de autorização, 
                                            o campo nome é apenas uma chave para a nomenclatura do status */
                                            if ($opt2['table'] == 'authorization_status') {
                                                echo trans($row_level_2[$opt2['label']]);
                                            } else {
                                                echo $row_level_2[$opt2['label']];
                                            }
                                        ?>
                                    </span>
                                    &nbsp;<i class="fas fa-angle-right"></i>&nbsp;
                                    <span class="badge badge-light p-2" data-toggle="popover" data-content="<?= $opt3['label']; ?>" data-placement="top" data-trigger="hover">
                                        <?php
                                            /* Se o filtro for por status de autorização, 
                                            o campo nome é apenas uma chave para a nomenclatura do status */
                                            if ($opt3['table'] == 'authorization_status') {
                                                echo trans($row_level_3[$opt3['label']]);
                                            } else {
                                                echo $row_level_3[$opt3['label']];
                                            }
                                        ?>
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
                                        sistemas ar,
                                        sistemas uar,
                                        usuarios ua,
                                        `status` st,
                                        prior_atend pr,
                                        ocorrencias o 
            
                                        LEFT JOIN clients cl ON cl.id = o.client
                                        LEFT JOIN problemas prob ON prob.prob_id = o.problema
                                        LEFT JOIN localizacao loc ON loc.loc_id = o.local
                                        LEFT JOIN instituicao un ON un.inst_cod = o.instituicao 
                                        LEFT JOIN authorization_status aus ON aus.id = o.authorization_status
            
                                    WHERE
                                        {$whereConditionOpt1} AND
                                        {$whereConditionOpt2} AND
                                        {$whereConditionOpt3} AND
                                        
                                        o.sistema = ar.sis_id AND 
                                        o.aberto_por = ua.user_id AND
                                        uar.sis_id = ua.AREA AND
                                        o.status = st.stat_id AND 
                                        st.stat_ignored <> 1 AND 
                                        st.stat_painel IN (1,2) AND 
                                        o.oco_prior = pr.pr_cod AND
                                        o.sistema IN ({$placeholdersAreas})
            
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
                                
                                $fullParams = array_merge($params1, $params2, $params3, $placeholdersAreasValues);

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
                                                        /* Se o filtro for por status de autorização, 
                                                        o campo nome é apenas uma chave para a nomenclatura do status */
                                                        if ($opt1['table'] == 'authorization_status') {
                                                            echo trans($row_level_1[$opt1['label']]);
                                                        } else {
                                                            echo $row_level_1[$opt1['label']];
                                                        }
                                                    ?>
                                                </span>
                                                &nbsp;<i class="fas fa-angle-right"></i>&nbsp;
                                                <span class="badge badge-light p-2" data-toggle="popover" data-content="<?= $opt2['label']; ?>" data-placement="top" data-trigger="hover">
                                                    <?php
                                                        /* Se o filtro for por status de autorização, 
                                                        o campo nome é apenas uma chave para a nomenclatura do status */
                                                        if ($opt2['table'] == 'authorization_status') {
                                                            echo trans($row_level_2[$opt2['label']]);
                                                        } else {
                                                            echo $row_level_2[$opt2['label']];
                                                        }
                                                    ?>
                                                </span>
                                                &nbsp;<i class="fas fa-angle-right"></i>&nbsp;
                                                <span class="badge badge-light p-2" data-toggle="popover" data-content="<?= $opt3['label']; ?>" data-placement="top" data-trigger="hover">
                                                    <?php
                                                        /* Se o filtro for por status de autorização, 
                                                        o campo nome é apenas uma chave para a nomenclatura do status */
                                                        if ($opt3['table'] == 'authorization_status') {
                                                            echo trans($row_level_3[$opt3['label']]);
                                                        } else {
                                                            echo $row_level_3[$opt3['label']];
                                                        }
                                                    ?>
                                                </span>
                                                &nbsp;<i class="fas fa-angle-right"></i>&nbsp;
                                                <span class="badge badge-light p-2" data-toggle="popover" data-content="<?= $opt4['label']; ?>" data-placement="top" data-trigger="hover">
                                                    <?php
                                                        /* Se o filtro for por status de autorização, 
                                                        o campo nome é apenas uma chave para a nomenclatura do status */
                                                        if ($opt4['table'] == 'authorization_status') {
                                                            echo trans($row_level_4[$opt4['label']]);
                                                        } else {
                                                            echo $row_level_4[$opt4['label']];
                                                        }
                                                    ?>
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
                                                    sistemas ar,
                                                    sistemas uar,
                                                    usuarios ua,
                                                    `status` st,
                                                    prior_atend pr,
                                                    ocorrencias o 
                        
                                                    LEFT JOIN clients cl ON cl.id = o.client
                                                    LEFT JOIN problemas prob ON prob.prob_id = o.problema
                                                    LEFT JOIN localizacao loc ON loc.loc_id = o.local
                                                    LEFT JOIN instituicao un ON un.inst_cod = o.instituicao 
                                                    LEFT JOIN authorization_status aus ON aus.id = o.authorization_status
                        
                                                WHERE
                                                    {$whereConditionOpt1} AND
                                                    {$whereConditionOpt2} AND
                                                    {$whereConditionOpt3} AND
                                                    {$whereConditionOpt4} AND
                                                    
                                                    o.sistema = ar.sis_id AND 
                                                    o.aberto_por = ua.user_id AND
                                                    uar.sis_id = ua.AREA AND
                                                    o.status = st.stat_id AND 
                                                    st.stat_ignored <> 1 AND 
                                                    st.stat_painel IN (1,2) AND 
                                                    o.oco_prior = pr.pr_cod AND
                                                    o.sistema IN ({$placeholdersAreas})
                        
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
                                            
                                            $fullParams = array_merge($params1, $params2, $params3, $params4, $placeholdersAreasValues);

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
                                                                    /* Se o filtro for por status de autorização, 
                                                                    o campo nome é apenas uma chave para a nomenclatura do status */
                                                                    if ($opt1['table'] == 'authorization_status') {
                                                                        echo trans($row_level_1[$opt1['label']]);
                                                                    } else {
                                                                        echo $row_level_1[$opt1['label']];
                                                                    }
                                                                ?>
                                                            </span>
                                                            &nbsp;<i class="fas fa-angle-right"></i>&nbsp;
                                                            <span class="badge badge-light p-2" data-toggle="popover" data-content="<?= $opt2['label']; ?>" data-placement="top" data-trigger="hover">
                                                                <?php
                                                                    /* Se o filtro for por status de autorização, 
                                                                    o campo nome é apenas uma chave para a nomenclatura do status */
                                                                    if ($opt2['table'] == 'authorization_status') {
                                                                        echo trans($row_level_2[$opt2['label']]);
                                                                    } else {
                                                                        echo $row_level_2[$opt2['label']];
                                                                    }
                                                                ?>
                                                            </span>
                                                            &nbsp;<i class="fas fa-angle-right"></i>&nbsp;
                                                            <span class="badge badge-light p-2" data-toggle="popover" data-content="<?= $opt3['label']; ?>" data-placement="top" data-trigger="hover">
                                                                <?php
                                                                    /* Se o filtro for por status de autorização, 
                                                                    o campo nome é apenas uma chave para a nomenclatura do status */
                                                                    if ($opt3['table'] == 'authorization_status') {
                                                                        echo trans($row_level_3[$opt3['label']]);
                                                                    } else {
                                                                        echo $row_level_3[$opt3['label']];
                                                                    }
                                                                ?>
                                                            </span>
                                                            &nbsp;<i class="fas fa-angle-right"></i>&nbsp;
                                                            <span class="badge badge-light p-2" data-toggle="popover" data-content="<?= $opt4['label']; ?>" data-placement="top" data-trigger="hover">
                                                                <?php
                                                                    /* Se o filtro for por status de autorização, 
                                                                    o campo nome é apenas uma chave para a nomenclatura do status */
                                                                    if ($opt4['table'] == 'authorization_status') {
                                                                        echo trans($row_level_4[$opt4['label']]);
                                                                    } else {
                                                                        echo $row_level_4[$opt4['label']];
                                                                    }
                                                    ?>
                                                            </span>
                                                            &nbsp;<i class="fas fa-angle-right"></i>&nbsp;
                                                            <span class="badge badge-light p-2" data-toggle="popover" data-content="<?= $opt5['label']; ?>" data-placement="top" data-trigger="hover">
                                                                <?php
                                                                    /* Se o filtro for por status de autorização, 
                                                                    o campo nome é apenas uma chave para a nomenclatura do status */
                                                                    if ($opt5['table'] == 'authorization_status') {
                                                                        echo trans($row_level_5[$opt5['label']]);
                                                                    } else {
                                                                        echo $row_level_5[$opt5['label']];
                                                                    }
                                                                ?>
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




