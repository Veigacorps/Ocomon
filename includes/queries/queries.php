<?php 

if (is_file('../config.inc.php'))
	require_once ('../config.inc.php'); 
elseif (is_file('./includes/config.inc.php'))
	include_once ('./includes/config.inc.php');
elseif (is_file('../../includes/config.inc.php'))
	include_once ('../../includes/config.inc.php');


$QRY = array();

$QRY["total_equip"] = "SELECT count(*) total from equipamentos";


$QRY["assets_queues"] = "SELECT 
    -- Dados do Equipamento
    c.comp_cod, 
    c.comp_inv AS etiqueta, 
    c.comp_sn AS `serial`, 
    c.comp_part_number AS part_number,
    c.comp_nome AS nome, 
    c.comp_nf AS nota, 
    c.comp_coment AS comentario, 
    c.comp_valor AS valor, 
    c.comp_data AS data_cadastro, 
    c.comp_data_compra AS data_compra, 
    c.comp_ccusto AS ccusto, 
    c.comp_situac AS situacao, 
    c.comp_local AS tipo_local,  
    c.comp_mb AS tipo_mb, 
    c.comp_proc AS tipo_proc, 
    c.comp_tipo_equip AS tipo, 
    c.comp_memo AS tipo_memo, 
    c.comp_video AS tipo_video, 
    c.comp_modelohd AS tipo_hd, 
    c.comp_modem AS tipo_modem, 
    c.comp_cdrom AS tipo_cdrom, 
    c.comp_dvd AS tipo_dvd, 
    c.comp_grav AS tipo_grav, 
    c.comp_resolucao AS tipo_resol, 
    c.comp_polegada AS tipo_pole, 
    c.comp_tipo_imp AS tipo_imp, 
    c.comp_assist AS assistencia_cod, 
    c.is_product,
    c.comp_rede AS tipo_rede, 
    c.comp_som AS tipo_som, 
    
    -- Instituição e Cliente
    inst.inst_nome AS instituicao, 
    inst.inst_cod AS cod_inst, 
    cl.nickname,
    
    -- Tipo de Equipamento e Categoria
    equip.tipo_nome AS equipamento, 
    equip.tipo_categoria AS categoria_cod, 
    cat.cat_name AS categoria, 
    cat.cat_is_product, 

    -- Marca / Modelo
    model.marc_cod AS modelo_cod, 
    model.marc_nome AS modelo,
    
    -- Localização
    loc.local, 
    loc.loc_reitoria AS reitoria_cod,

    -- Fabricante
    fab.fab_nome AS fab_nome, 
    fab.fab_cod AS fab_cod 

FROM equipamentos c 
    -- Joins Obrigatórios (antigo WHERE com vírgulas)
    INNER JOIN instituicao AS inst ON c.comp_inst = inst.inst_cod
    INNER JOIN tipo_equip AS equip ON c.comp_tipo_equip = equip.tipo_cod
    INNER JOIN fabricantes AS fab ON c.comp_fab = fab.fab_cod
    INNER JOIN marcas_comp AS model ON c.comp_marca = model.marc_cod
    INNER JOIN localizacao AS loc ON c.comp_local = loc.loc_id
    
    -- Joins Opcionais (LEFT JOINs)
    LEFT JOIN clients AS cl ON inst.inst_client = cl.id 
    LEFT JOIN assets_categories AS cat ON equip.tipo_categoria = cat.id
    LEFT JOIN users_x_assets AS uxa ON c.comp_cod = uxa.asset_id AND uxa.is_current = 1 

	WHERE 1=1
    
    -- ATENÇÃO: Veja a nota abaixo sobre situacao e users_x_assets
    /* 
    LEFT JOIN situacao AS sit ON c.comp_situac = sit.situac_cod
    LEFT JOIN users_x_assets AS uxa ON c.comp_cod = uxa.asset_id AND uxa.is_current = 1 
    */";



$QRY["full_detail_ini"] = "SELECT DISTINCT
    -- Dados principais do Equipamento
    c.comp_cod, c.comp_inv AS etiqueta, c.comp_sn AS serial, c.comp_part_number AS part_number,
    c.comp_nome AS nome, c.comp_marca, c.comp_nf AS nota, c.comp_coment AS comentario, 
    c.comp_valor AS valor, c.comp_data AS data_cadastro, c.comp_data_compra AS data_compra, 
    c.comp_ccusto AS ccusto, c.comp_situac AS situacao, c.comp_local AS tipo_local, 
    c.comp_mb AS tipo_mb, c.comp_proc AS tipo_proc, c.comp_tipo_equip AS tipo, 
    c.comp_memo AS tipo_memo, c.comp_video AS tipo_video, c.comp_modelohd AS tipo_hd, 
    c.comp_modem AS tipo_modem, c.comp_cdrom AS tipo_cdrom, c.comp_dvd AS tipo_dvd, 
    c.comp_grav AS tipo_grav, c.comp_resolucao AS tipo_resol, c.comp_polegada AS tipo_pole, 
    c.comp_tipo_imp AS tipo_imp, c.comp_assist AS assistencia_cod, c.comp_rede AS tipo_rede, 
    c.comp_som AS tipo_som, c.is_product,
    
    -- Relacionamentos Base
    inst.inst_nome AS instituicao, inst.inst_cod AS cod_inst,
    loc.local, loc.loc_reitoria AS reitoria_cod, reit.reit_nome AS reitoria, 
    equip.tipo_nome AS equipamento, equip.tipo_categoria AS categoria_cod, 
    cat.cat_name AS categoria, cat.cat_is_product, 
    t.tipo_imp_nome AS impressora, 
    cl.nickname,
    
    -- Dicionário de Componentes (modelos_itens)
    proc.mdit_fabricante AS fabricante_proc, proc.mdit_desc AS processador, proc.mdit_desc_capacidade AS clock, proc.mdit_cod AS cod_processador, proc.mdit_sufixo AS proc_sufixo, 
    hd.mdit_fabricante AS fabricante_hd, hd.mdit_desc AS hd, hd.mdit_desc_capacidade AS hd_capacidade, hd.mdit_cod AS cod_hd, hd.mdit_sufixo AS hd_sufixo, 
    vid.mdit_fabricante AS fabricante_video, vid.mdit_desc AS video, vid.mdit_cod AS cod_video, 
    red.mdit_fabricante AS rede_fabricante, red.mdit_desc AS rede, red.mdit_cod AS cod_rede, 
    md.mdit_fabricante AS fabricante_modem, md.mdit_desc AS modem, md.mdit_cod AS cod_modem, 
    cd.mdit_fabricante AS fabricante_cdrom, cd.mdit_desc AS cdrom, cd.mdit_cod AS cod_cdrom, 
    grav.mdit_fabricante AS fabricante_gravador, grav.mdit_desc AS gravador, grav.mdit_cod AS cod_gravador, 
    dvd.mdit_fabricante AS fabricante_dvd, dvd.mdit_desc AS dvd, dvd.mdit_cod AS cod_dvd, 
    mb.mdit_fabricante AS fabricante_mb, mb.mdit_desc AS mb, mb.mdit_cod AS cod_mb, 
    memo.mdit_desc_capacidade AS memoria, memo.mdit_cod AS cod_memoria, memo.mdit_sufixo AS memo_sufixo, 
    som.mdit_fabricante AS fabricante_som, som.mdit_desc AS som, som.mdit_cod AS cod_som, 
    
    -- Demais atributos
    pol.pole_cod AS polegada_cod, pol.pole_nome AS polegada_nome, 
    res.resol_cod AS resolucao_cod, res.resol_nome AS resol_nome, 
    fab.fab_nome AS fab_nome, fab.fab_cod AS fab_cod, 
    fo.forn_cod AS fornecedor_cod, fo.forn_nome AS fornecedor_nome, 
    model.marc_cod AS modelo_cod, model.marc_nome AS modelo, 
    sit.situac_cod AS situac_cod, sit.situac_nome AS situac_nome, sit.situac_destaque AS situac_destaque, 
    tmp.tempo_meses AS tempo, tmp.tempo_cod AS tempo_cod, 
    tp.tipo_garant_nome AS tipo_garantia, tp.tipo_garant_cod AS garantia_cod, 
    DATE_ADD(c.comp_data_compra, INTERVAL tmp.tempo_meses MONTH) AS vencimento, 
    assist.assist_desc AS assistencia 

FROM 
    equipamentos c 
    -- 1. INNER JOINS (Antigo WHERE)
    INNER JOIN instituicao inst ON c.comp_inst = inst.inst_cod
    INNER JOIN marcas_comp model ON c.comp_marca = model.marc_cod
    INNER JOIN tipo_equip equip ON c.comp_tipo_equip = equip.tipo_cod
    INNER JOIN fabricantes fab ON c.comp_fab = fab.fab_cod
    INNER JOIN localizacao loc ON c.comp_local = loc.loc_id

    -- 2. LEFT JOINS das tabelas principais
    LEFT JOIN clients cl ON inst.inst_client = cl.id
    LEFT JOIN assets_categories cat ON equip.tipo_categoria = cat.id
    LEFT JOIN reitorias reit ON loc.loc_reitoria = reit.reit_cod -- CORRIGIDO (estava loc_id)

    -- 3. LEFT JOINS diretos do equipamento
    LEFT JOIN users_x_assets uxa ON c.comp_cod = uxa.asset_id AND uxa.is_current = 1
    LEFT JOIN tipo_imp t ON c.comp_tipo_imp = t.tipo_imp_cod 
    LEFT JOIN polegada pol ON c.comp_polegada = pol.pole_cod 
    LEFT JOIN resolucao res ON c.comp_resolucao = res.resol_cod
    LEFT JOIN fornecedores fo ON c.comp_fornecedor = fo.forn_cod
    LEFT JOIN situacao sit ON c.comp_situac = sit.situac_cod
    LEFT JOIN tempo_garantia tmp ON c.comp_garant_meses = tmp.tempo_cod
    LEFT JOIN tipo_garantia tp ON c.comp_tipo_garant = tp.tipo_garant_cod
    LEFT JOIN assistencia assist ON c.comp_assist = assist.assist_cod
    
    -- 4. LEFT JOINS dos dicionários (modelos_itens)
    LEFT JOIN modelos_itens proc ON c.comp_proc = proc.mdit_cod 
    LEFT JOIN modelos_itens hd ON c.comp_modelohd = hd.mdit_cod 
    LEFT JOIN modelos_itens vid ON c.comp_video = vid.mdit_cod 
    LEFT JOIN modelos_itens red ON c.comp_rede = red.mdit_cod 
    LEFT JOIN modelos_itens md ON c.comp_modem = md.mdit_cod 
    LEFT JOIN modelos_itens cd ON c.comp_cdrom = cd.mdit_cod 
    LEFT JOIN modelos_itens grav ON c.comp_grav = grav.mdit_cod 
    LEFT JOIN modelos_itens dvd ON c.comp_dvd = dvd.mdit_cod 
    LEFT JOIN modelos_itens mb ON c.comp_mb = mb.mdit_cod 
    LEFT JOIN modelos_itens memo ON c.comp_memo = memo.mdit_cod 
    LEFT JOIN modelos_itens som ON c.comp_som = som.mdit_cod
	
	WHERE 1=1 

	";

$QRY["full_detail_fim"] = " ORDER BY c.comp_nome ASC ";




$QRY["configuration_models"] = "
		SELECT 
			mold.mold_cod as cod,
			mold.mold_marca AS padrao, mold.mold_inv AS etiqueta, mold.mold_sn AS serial, mold.mold_nome AS nome, 
			mold.mold_nf AS nota, mold.mold_coment AS comentario, mold.mold_valor AS valor, mold.mold_data_compra AS 
			data_compra, mold.mold_ccusto AS ccusto, 
			inst.inst_nome AS instituicao, inst.inst_cod AS cod_inst, 
			equip.tipo_nome AS equipamento, equip.tipo_cod AS equipamento_cod, 
			t.tipo_imp_nome AS impressora, t.tipo_imp_cod AS impressora_cod, 
			loc.local AS local, loc.loc_id AS local_cod, 
			proc.mdit_fabricante AS fabricante_proc, proc.mdit_desc AS processador, proc.mdit_desc_capacidade AS clock, 
			proc.mdit_cod AS cod_processador, hd.mdit_fabricante AS fabricante_hd, hd.mdit_desc AS hd, 
			hd.mdit_desc_capacidade AS hd_capacidade,hd.mdit_cod AS cod_hd, 
			vid.mdit_fabricante AS fabricante_video, vid.mdit_desc AS video, vid.mdit_cod AS cod_video, 
			red.mdit_fabricante AS rede_fabricante, red.mdit_desc AS rede, red.mdit_cod AS cod_rede, 
			md.mdit_fabricante AS fabricante_modem, md.mdit_desc AS modem, md.mdit_cod AS cod_modem, 
			cd.mdit_fabricante AS fabricante_cdrom, cd.mdit_desc AS cdrom, cd.mdit_cod AS cod_cdrom, 
			grav.mdit_fabricante AS fabricante_gravador, grav.mdit_desc AS gravador, grav.mdit_cod AS cod_gravador, 
			dvd.mdit_fabricante AS fabricante_dvd, dvd.mdit_desc AS dvd, dvd.mdit_cod AS cod_dvd, 
			mb.mdit_fabricante AS fabricante_mb, mb.mdit_desc AS mb, mb.mdit_cod AS cod_mb, 
			memo.mdit_desc AS memoria, memo.mdit_cod AS cod_memoria, 
			som.mdit_fabricante AS fabricante_som, som.mdit_desc AS som, som.mdit_cod AS cod_som, 
			fab.fab_nome AS fab_nome, fab.fab_cod AS fab_cod, 
			fo.forn_cod AS fornecedor_cod, fo.forn_nome AS fornecedor_nome, 
			model.marc_cod AS modelo_cod, model.marc_nome AS modelo, 
			pol.pole_cod AS polegada_cod, pol.pole_nome AS polegada_nome, 
			res.resol_cod AS resolucao_cod, res.resol_nome AS resol_nome 
		FROM ((((((((((((((((((moldes AS mold 
			LEFT JOIN  tipo_imp AS t ON	t.tipo_imp_cod = mold.mold_tipo_imp) 
			LEFT JOIN polegada AS pol ON mold.mold_polegada = pol.pole_cod) 
			LEFT JOIN resolucao AS res ON mold.mold_resolucao = res.resol_cod) 
			LEFT JOIN fabricantes AS fab ON fab.fab_cod = mold.mold_fab) 
			LEFT JOIN fornecedores AS fo ON fo.forn_cod = mold.mold_fornecedor) 

			LEFT JOIN modelos_itens AS proc ON proc.mdit_cod = mold.mold_proc) 
			LEFT JOIN modelos_itens AS hd ON hd.mdit_cod = mold.mold_modelohd) 
			LEFT JOIN modelos_itens AS vid ON vid.mdit_cod = mold.mold_video) 
			LEFT JOIN modelos_itens AS red ON red.mdit_cod = mold.mold_rede) 
			LEFT JOIN modelos_itens AS md ON md.mdit_cod = mold.mold_modem) 
			LEFT JOIN modelos_itens AS cd ON cd.mdit_cod = mold.mold_cdrom) 
			LEFT JOIN modelos_itens AS grav ON grav.mdit_cod = mold.mold_grav) 
			LEFT JOIN modelos_itens AS dvd ON dvd.mdit_cod = mold.mold_dvd) 
			LEFT JOIN modelos_itens AS mb ON mb.mdit_cod = mold.mold_mb) 
			LEFT JOIN modelos_itens AS memo ON memo.mdit_cod = mold.mold_memo) 
			LEFT JOIN modelos_itens AS som ON som.mdit_cod = mold.mold_som) 

			LEFT JOIN instituicao AS inst ON inst.inst_cod = mold.mold_inst) 
			LEFT JOIN localizacao AS loc ON loc.loc_id = mold.mold_local), 
			marcas_comp AS model, tipo_equip AS equip 
		WHERE 
			(mold.mold_tipo_equip = equip.tipo_cod) AND 
			(mold.mold_marca = model.marc_cod)
";







$QRY["componenteXequip_ini"] =  "SELECT 
    -- 1. Dados Principais do Item no Estoque
    e.estoq_cod, 
    e.estoq_tipo, 
    e.estoq_desc, 
    e.estoq_sn, 
    e.estoq_comentario, 
    e.estoq_tag_inv, 
    e.estoq_tag_inst, 
    e.estoq_nf, 
    e.estoq_value, 
    e.estoq_data_compra, 
    e.estoq_partnumber,  

    -- 2. Dicionários do Item (Tipo e Modelo)
    i.item_nome,  
    m.mdit_fabricante AS fabricante, 
    m.mdit_manufacturer AS manufacturer, 
    m.mdit_desc AS modelo, 
    m.mdit_desc_capacidade AS capacidade, 
    m.mdit_sufixo AS sufixo, 
    fab.fab_nome, 

    -- 3. Localização
    l.local, 
    l.loc_id, 

    -- 4. Status e Centro de Custo
    s.situac_nome, 
    s.situac_cod, 
    s.situac_destaque, 
    c.descricao AS ccusto, 
    c.codigo,  

    -- 5. Instituição Proprietária (Estoque)
    inst.inst_nome, 
    inst.inst_cod, 

    -- 6. Fornecedor, Assistência e Garantias
    f.forn_nome, 
    f.forn_cod, 
    t.tempo_meses, 
    t.tempo_cod, 
    e.estoq_warranty,
    tg.tipo_garant_nome AS tipo_garantia, 
    tg.tipo_garant_cod AS garantia_cod,
    assist.assist_desc AS assistencia, 
    assist.assist_cod AS assistencia_cod, 

    -- 7. Vínculo de Uso (Onde a peça está instalada)
    eqp.eqp_equip_inv, 
    eqp.eqp_equip_inst, 
    instEquip.inst_nome AS instEquipamento

FROM estoque AS e 

    -- A. Relacionamentos Obrigatórios (Antigo WHERE)
    INNER JOIN itens AS i ON e.estoq_tipo = i.item_cod 
    INNER JOIN modelos_itens AS m ON e.estoq_tipo = m.mdit_tipo AND e.estoq_desc = m.mdit_cod 
    INNER JOIN localizacao AS l ON e.estoq_local = l.loc_id 

    -- B. O Fabricante do Modelo da Peça
    LEFT JOIN fabricantes AS fab ON m.mdit_manufacturer = fab.fab_cod

    -- C. Relacionamentos Opcionais do Estoque
    LEFT JOIN instituicao AS inst ON e.estoq_tag_inst = inst.inst_cod 
    LEFT JOIN fornecedores AS f ON e.estoq_vendor = f.forn_cod 
    LEFT JOIN tempo_garantia AS t ON e.estoq_warranty = t.tempo_cod 
    LEFT JOIN " . TB_CCUSTO . " AS c ON e.estoq_ccusto = c.codigo 
    LEFT JOIN situacao AS s ON e.estoq_situac = s.situac_cod 
    LEFT JOIN assistencia AS assist ON e.estoq_assist = assist.assist_cod 
    LEFT JOIN tipo_garantia AS tg ON e.estoq_warranty_type = tg.tipo_garant_cod 

    -- D. Relacionamentos do Equipamento que utiliza a Peça
    LEFT JOIN equipXpieces AS eqp ON e.estoq_cod = eqp.eqp_piece_id 
    LEFT JOIN instituicao AS instEquip ON eqp.eqp_equip_inst = instEquip.inst_cod 
WHERE 1=1 ";


$QRY["componentexequip_ini"] =  "SELECT 
    -- 1. Dados Principais do Item no Estoque
    e.estoq_cod, 
    e.estoq_tipo, 
    e.estoq_desc, 
    e.estoq_sn, 
    e.estoq_comentario, 
    e.estoq_tag_inv, 
    e.estoq_tag_inst, 
    e.estoq_nf, 
    e.estoq_value, 
    e.estoq_data_compra, 
    e.estoq_partnumber,  

    -- 2. Dicionários do Item (Tipo e Modelo)
    i.item_nome,  
    m.mdit_fabricante AS fabricante, 
    m.mdit_manufacturer AS manufacturer, 
    m.mdit_desc AS modelo, 
    m.mdit_desc_capacidade AS capacidade, 
    m.mdit_sufixo AS sufixo, 
    fab.fab_nome, 

    -- 3. Localização
    l.local, 
    l.loc_id, 

    -- 4. Status e Centro de Custo
    s.situac_nome, 
    s.situac_cod, 
    s.situac_destaque, 
    c.descricao AS ccusto, 
    c.codigo,  

    -- 5. Instituição Proprietária (Estoque)
    inst.inst_nome, 
    inst.inst_cod, 

    -- 6. Fornecedor, Assistência e Garantias
    f.forn_nome, 
    f.forn_cod, 
    t.tempo_meses, 
    t.tempo_cod, 
    e.estoq_warranty,
    tg.tipo_garant_nome AS tipo_garantia, 
    tg.tipo_garant_cod AS garantia_cod,
    assist.assist_desc AS assistencia, 
    assist.assist_cod AS assistencia_cod, 

    -- 7. Vínculo de Uso (Onde a peça está instalada)
    eqp.eqp_equip_inv, 
    eqp.eqp_equip_inst, 
    instEquip.inst_nome AS instEquipamento

FROM estoque AS e 

    -- A. Relacionamentos Obrigatórios (Antigo WHERE)
    INNER JOIN itens AS i ON e.estoq_tipo = i.item_cod 
    INNER JOIN modelos_itens AS m ON e.estoq_tipo = m.mdit_tipo AND e.estoq_desc = m.mdit_cod 
    INNER JOIN localizacao AS l ON e.estoq_local = l.loc_id 

    -- B. O Fabricante do Modelo da Peça
    LEFT JOIN fabricantes AS fab ON m.mdit_manufacturer = fab.fab_cod

    -- C. Relacionamentos Opcionais do Estoque
    LEFT JOIN instituicao AS inst ON e.estoq_tag_inst = inst.inst_cod 
    LEFT JOIN fornecedores AS f ON e.estoq_vendor = f.forn_cod 
    LEFT JOIN tempo_garantia AS t ON e.estoq_warranty = t.tempo_cod 
    LEFT JOIN " . TB_CCUSTO . " AS c ON e.estoq_ccusto = c.codigo 
    LEFT JOIN situacao AS s ON e.estoq_situac = s.situac_cod 
    LEFT JOIN assistencia AS assist ON e.estoq_assist = assist.assist_cod 
    LEFT JOIN tipo_garantia AS tg ON e.estoq_warranty_type = tg.tipo_garant_cod 

    -- D. Relacionamentos do Equipamento que utiliza a Peça
    LEFT JOIN equipxpieces AS eqp ON e.estoq_cod = eqp.eqp_piece_id 
    LEFT JOIN instituicao AS instEquip ON eqp.eqp_equip_inst = instEquip.inst_cod 


WHERE 1=1 ";


$QRY["componenteXequip_fim"] = " ORDER BY i.item_nome, e.estoq_desc";


$QRY["garantia"] = "SELECT 
    -- Identificação e Local
    c.comp_inv AS inventario, 
    i.inst_cod AS instituicao_cod,
    i.inst_nome AS instituicao,
    
    -- Dados de Compra e Garantia
    c.comp_data_compra AS aquisicao,
    ti.tipo_garant_nome AS garantia,  
    t.tempo_meses AS meses, 
    
    -- Cálculo de Vencimento
    DATE_ADD(c.comp_data_compra, INTERVAL t.tempo_meses MONTH) AS vencimento,
    DAY(DATE_ADD(c.comp_data_compra, INTERVAL t.tempo_meses MONTH)) AS dia,
    MONTH(DATE_ADD(c.comp_data_compra, INTERVAL t.tempo_meses MONTH)) AS mes,
    YEAR(DATE_ADD(c.comp_data_compra, INTERVAL t.tempo_meses MONTH)) AS ano,
    
    -- Fornecedor
    f.forn_nome AS fornecedor,
    f.forn_fone AS contato

FROM equipamentos AS c
    -- 1. Tabela que estava na vírgula convertida para INNER JOIN
    INNER JOIN instituicao AS i ON c.comp_inst = i.inst_cod
    
    -- 2. Dicionários (Garantias e Fornecedor)
    LEFT JOIN tempo_garantia AS t ON c.comp_garant_meses = t.tempo_cod
    LEFT JOIN tipo_garantia AS ti ON ti.tipo_garant_cod = c.comp_tipo_garant
    LEFT JOIN fornecedores AS f ON f.forn_cod = c.comp_fornecedor

WHERE 1=1
    -- Apenas equipamentos que possuam regra de garantia preenchida
    AND c.comp_garant_meses IS NOT NULL 
    AND c.comp_data_compra IS NOT NULL ";


$QRY["garantia_pieces"] = "SELECT
    -- 1. Identificação da Peça/Item
    e.estoq_cod, 
    e.estoq_partnumber,
    
    -- 2. Dados de Compra e Garantia
    e.estoq_data_compra AS aquisicao,
    t.tempo_meses AS meses, 
    
    -- 3. Cálculo de Vencimento
    DATE_ADD(e.estoq_data_compra, INTERVAL t.tempo_meses MONTH) AS vencimento,
    DAY(DATE_ADD(e.estoq_data_compra, INTERVAL t.tempo_meses MONTH)) AS dia,
    MONTH(DATE_ADD(e.estoq_data_compra, INTERVAL t.tempo_meses MONTH)) AS mes,
    YEAR(DATE_ADD(e.estoq_data_compra, INTERVAL t.tempo_meses MONTH)) AS ano,
    
    -- 4. Dados do Fornecedor
    f.forn_nome AS fornecedor,
    f.forn_fone AS contato

FROM estoque AS e

    -- Dicionários de Apoio
    LEFT JOIN tempo_garantia AS t ON e.estoq_warranty = t.tempo_cod
    LEFT JOIN fornecedores AS f ON f.forn_cod = e.estoq_vendor

-- Gancho para filtros dinâmicos do seu PHP
WHERE 1=1 
    -- Regras obrigatórias desta listagem
    AND e.estoq_warranty IS NOT NULL 
    AND e.estoq_data_compra IS NOT NULL";




$QRY["vencimentos_full_ini"] = "SELECT 
    COUNT(*) AS quantidade,
    DATE_ADD(e.comp_data_compra, INTERVAL t.tempo_meses MONTH) AS vencimento,
    m.marc_nome AS modelo, 
    f.fab_nome AS fabricante, 
    te.tipo_nome AS tipo

FROM equipamentos AS e
    -- Conversão das vírgulas para INNER JOINs explícitos
    INNER JOIN tempo_garantia AS t ON e.comp_garant_meses = t.tempo_cod
    INNER JOIN marcas_comp AS m ON e.comp_marca = m.marc_cod
    INNER JOIN fabricantes AS f ON e.comp_fab = f.fab_cod
    INNER JOIN tipo_equip AS te ON e.comp_tipo_equip = te.tipo_cod

WHERE 1=1
    -- O vencimento (ano) deve ser menor ou igual a daqui a 5 anos
    AND YEAR(DATE_ADD(e.comp_data_compra, INTERVAL t.tempo_meses MONTH)) <= (YEAR(CURDATE()) + 5)
		"; /* Os agrupamentos serão feitos no PHP */



/* Consulta acrescentando a tabela tickets_extended */
$QRY["ocorrencias_full_ini"] = "SELECT
    -- 1. Dados Principais da Ocorrência
    o.numero AS numero, 
    o.descricao AS descricao, 
    o.equipamento AS etiqueta,
    o.data_abertura AS data_abertura, 
    o.data_fechamento AS data_fechamento,
    o.data_atendimento AS data_atendimento, 
    o.oco_scheduled, 
    o.oco_scheduled_to, 
    o.oco_real_open_date, 
    o.date_first_queued, 
    o.oco_channel, 
    o.oco_tag, 
    o.profile_id, 
    o.authorization_status, 
    o.authorization_author, 
    o.is_purified, 

    -- 2. Cliente e Contato
    cl.id AS client_id, 
    cl.fullname, 
    cl.nickname, 
    o.contato AS contato, 
    o.telefone AS telefone, 
    o.contato_email AS contato_email, 

    -- 3. Instituição e Localização
    o.instituicao AS unidade_cod,
    i.inst_nome AS unidade,
    o.local AS setor_cod,
    l.local AS setor, 
    l.loc_reitoria AS reitoria_cod, 
    l.loc_prior AS loc_prior_cod, 
    l.loc_dominio AS dominio_cod,
    l.loc_predio AS predio_cod,

    -- 4. Classificação: Sistema, Problema e Status
    o.sistema AS area_cod,
    a.sistema AS area, 
    a.sis_email AS area_email, 
    a.sis_atende AS sis_atende,
    
    o.problema AS prob_cod, 
    p.problema AS problema, 
    p.prob_area AS prob_area_cod, 
    p.need_authorization, 

    o.status AS status_cod,
    s.status AS chamado_status, 
    s.stat_cat AS stat_cat_cod, 
    s.stat_painel AS stat_painel_cod, 
    s.stat_time_freeze AS time_freeze, 
    s.stat_ignored, 
    s.bgcolor, 
    s.textcolor,
    stc.stc_desc AS status_cat,

    -- 5. Prioridades e SLAs
    o.oco_prior, 
    pa.pr_nivel AS pr_atendimento, 
    pa.pr_desc AS pr_descricao, 
    pa.pr_color AS cor, 
    pa.pr_font_color AS cor_fonte,
    
    pr.prior_nivel AS prioridade_nivel, 
    pr.prior_sla AS sla_resposta_cod,
    slr.slas_desc AS sla_resposta, 
    slr.slas_tempo AS sla_resposta_tempo,
    
    p.prob_sla AS sla_solucao_cod,
    sls.slas_desc AS sla_solucao, 
    sls.slas_tempo AS sla_solucao_tempo,

    -- 6. Atores: Operador e Solicitante (Aberto Por)
    o.operador AS operador_cod, 
    u.login AS login, 
    u.nome AS nome, 
    u.email AS user_email, 
    u.AREA AS user_area, 
    u.user_admin AS user_admin,
    
    o.aberto_por AS aberto_por_cod, 
    ua.nome AS aberto_por, 
    ua.nivel AS aberto_por_nivel_cod, 
    ua.email AS aberto_por_email, 
    ua.AREA AS aberto_por_area, 
    o.registration_operator AS registration_operator_cod,
    
    asol.sistema AS area_solicitante, 
    asol.sis_id AS area_solicitante_cod, 

    -- 7. Scripts
    o.oco_script_sol, 
    sol.script_desc, 

    -- 8. Extensões do Chamado (Ver nota sobre o SELECT *)
    te.ticket, te.main_worker

FROM ocorrencias AS o 
    -- Agrupamento A: Cliente e Instituição
    LEFT JOIN clients cl ON o.client = cl.id 
    LEFT JOIN instituicao i ON o.instituicao = i.inst_cod
    
    -- Agrupamento B: Localização -> Prioridade da Localização -> SLA de Resposta
    LEFT JOIN localizacao l ON o.local = l.loc_id
    LEFT JOIN prioridades pr ON l.loc_prior = pr.prior_cod
    LEFT JOIN sla_solucao slr ON pr.prior_sla = slr.slas_cod
    
    -- Agrupamento C: Sistema / Áreas
    LEFT JOIN sistemas a ON o.sistema = a.sis_id
    
    -- Agrupamento D: Problema -> SLA de Solução
    LEFT JOIN problemas p ON o.problema = p.prob_id
    LEFT JOIN sla_solucao sls ON p.prob_sla = sls.slas_cod
    
    -- Agrupamento E: Status -> Categoria de Status
    LEFT JOIN `status` s ON o.status = s.stat_id
    LEFT JOIN status_categ stc ON s.stat_cat = stc.stc_cod
    
    -- Agrupamento F: Usuários (Operador e Criador) e Área do Criador
    LEFT JOIN usuarios u ON o.operador = u.user_id
    LEFT JOIN usuarios ua ON o.aberto_por = ua.user_id
    LEFT JOIN sistemas asol ON ua.AREA = asol.sis_id
    
    -- Agrupamento G: Prioridade de Atendimento e Scripts
    LEFT JOIN prior_atend pa ON o.oco_prior = pa.pr_cod
    LEFT JOIN script_solution sol ON o.oco_script_sol = sol.script_cod
    
    -- Agrupamento H: Extensão do Ticket
    LEFT JOIN tickets_extended te ON o.numero = te.ticket
    
    -- ATENÇÃO: JOIN REMOVIDO (Veja a explicação abaixo)
    -- LEFT JOIN tickets_rated tr ON tr.ticket = o.numero
				";



$QRY["tickets_in_queues"] = "SELECT
    -- Dados Principais
    o.numero AS numero, 
    o.descricao AS descricao, 
    o.equipamento AS etiqueta,
    o.data_abertura AS data_abertura, 
    o.data_fechamento AS data_fechamento,
    o.data_atendimento AS data_atendimento,
    o.oco_scheduled, 
    o.oco_scheduled_to, 
    o.oco_real_open_date, 
    o.date_first_queued, 
    o.oco_script_sol, 
    o.oco_channel, 
    o.oco_tag, 
    o.profile_id, 
    o.authorization_status, 
    o.authorization_author, 
    o.is_purified, 

    -- Atores: Cliente, Operador e Solicitante
    cl.id AS client_id, 
    cl.fullname, 
    cl.nickname, 
    o.contato AS contato, 
    o.contato_email AS contato_email, 
    o.telefone AS telefone, 

    o.operador AS operador_cod, 
    u.login AS login, 
    u.nome AS nome, 
    u.email AS user_email, 
    u.AREA AS user_area, 
    u.user_admin AS user_admin,

    o.aberto_por AS aberto_por_cod, 
    ua.nome AS aberto_por, 
    ua.nivel AS aberto_por_nivel_cod, 
    ua.email AS aberto_por_email, 
    ua.AREA AS aberto_por_area, 
    o.registration_operator AS registration_operator_cod,

    -- Localização e Instituição
    o.instituicao AS unidade_cod,
    i.inst_nome AS unidade,

    o.local AS setor_cod,
    l.local AS setor, 
    l.loc_reitoria AS reitoria_cod, 
    l.loc_prior AS loc_prior_cod, 
    l.loc_dominio AS dominio_cod,
    l.loc_predio AS predio_cod,

    -- Classificação: Sistema, Problema e Status
    o.sistema AS area_cod, 
    a.sistema AS area, 
    a.sis_email AS area_email, 
    a.sis_atende AS sis_atende,

    asol.sistema AS area_solicitante, 
    asol.sis_id AS area_solicitante_cod, 

    o.problema AS prob_cod, 
    p.problema AS problema, 
    p.prob_area AS prob_area_cod, 
    p.need_authorization, 

    o.status AS status_cod, 
    s.status AS chamado_status, 
    s.stat_painel AS stat_painel_cod, 
    s.stat_time_freeze AS time_freeze, 
    s.stat_ignored, 
    s.bgcolor, 
    s.textcolor,

    -- Prioridades e SLAs
    o.oco_prior,
    pa.pr_nivel AS pr_atendimento, 
    pa.pr_desc AS pr_descricao, 
    pa.pr_color AS cor, 
    pa.pr_font_color AS cor_fonte,

    pr.prior_nivel AS prioridade_nivel, 
    pr.prior_sla AS sla_resposta_cod,
    slr.slas_desc AS sla_resposta, 
    slr.slas_tempo AS sla_resposta_tempo,

    p.prob_sla AS sla_solucao_cod,
    sls.slas_desc AS sla_solucao, 
    sls.slas_tempo AS sla_solucao_tempo

FROM ocorrencias AS o 
    -- 1. Tabelas que estavam implícitas (vírgulas) convertidas para LEFT JOIN
    LEFT JOIN sistemas AS a ON o.sistema = a.sis_id
    LEFT JOIN usuarios AS u ON o.operador = u.user_id
    LEFT JOIN usuarios AS ua ON o.aberto_por = ua.user_id
    LEFT JOIN sistemas AS asol ON ua.AREA = asol.sis_id
    LEFT JOIN `status` AS s ON o.status = s.stat_id
    LEFT JOIN prior_atend AS pa ON o.oco_prior = pa.pr_cod

    -- 2. Junções que já eram LEFT JOINs
    LEFT JOIN clients AS cl ON o.client = cl.id 
    LEFT JOIN instituicao AS i ON o.instituicao = i.inst_cod
    
    LEFT JOIN localizacao AS l ON o.local = l.loc_id
    LEFT JOIN prioridades AS pr ON l.loc_prior = pr.prior_cod
    LEFT JOIN sla_solucao AS slr ON pr.prior_sla = slr.slas_cod
    
    LEFT JOIN problemas AS p ON o.problema = p.prob_id
    LEFT JOIN sla_solucao AS sls ON p.prob_sla = sls.slas_cod 
	
	WHERE 1=1
	";
    // -- JOIN FANTASMA REMOVIDO:
    // -- LEFT JOIN tickets_rated tr on tr.ticket = o.numero";
	

$QRY["tickets_in_queues_count"] = "SELECT count(*) AS total 
		FROM ocorrencias AS o 
			-- Transformados para LEFT JOIN para bater com a listagem
			LEFT JOIN sistemas AS a ON o.sistema = a.sis_id
			LEFT JOIN usuarios AS u ON o.operador = u.user_id
			LEFT JOIN usuarios AS ua ON o.aberto_por = ua.user_id
			LEFT JOIN `status` AS s ON o.status = s.stat_id
			LEFT JOIN prior_atend AS prioridade_atendimento ON o.oco_prior = prioridade_atendimento.pr_cod

			-- Joins que já eram LEFT
			LEFT JOIN localizacao AS l ON o.local = l.loc_id
			LEFT JOIN instituicao AS i ON o.instituicao = i.inst_cod
			LEFT JOIN problemas AS p ON o.problema = p.prob_id
			LEFT JOIN sla_solucao AS sls ON p.prob_sla = sls.slas_cod
			LEFT JOIN prioridades AS pr ON l.loc_prior = pr.prior_cod
			LEFT JOIN sla_solucao AS slr ON pr.prior_sla = slr.slas_cod

			WHERE 1=1 
			";
			//-- AQUI ENTRARIAM OS FILTROS DINÂMICOS DO SEU PHP
			//-- Ex: WHERE u.nome LIKE '%Maria%' AND o.data_abertura > '2023-01-01'



$QRY["useropencall"]= "SELECT c.*, a.* 
					FROM configusercall as c, sistemas as a 
					WHERE c.conf_opentoarea = a.sis_id and c.conf_cod = 1";//codigo 1 reservado para configuracoes globais


$QRY["useropencall_custom"]= "SELECT c.*, a.* ".
					"FROM configusercall as c, sistemas as a ".
					"WHERE c.conf_opentoarea = a.sis_id ";


$QRY["locais"] = "SELECT l .  * , r.reit_nome, pr.prior_nivel AS prioridade, d.dom_desc AS dominio, 
						pred.pred_desc as predio, 
						sla.slas_desc as tempo_resposta 
		FROM localizacao AS l
		LEFT  JOIN reitorias AS r ON r.reit_cod = l.loc_reitoria
		LEFT  JOIN prioridades AS pr ON pr.prior_cod = l.loc_prior
		LEFT  JOIN dominios AS d ON d.dom_cod = l.loc_dominio
		LEFT JOIN predios as pred on pred.pred_cod = l.loc_predio 
		LEFT JOIN sla_solucao as sla on sla.slas_cod = pr.prior_sla
		";


$QRY["categorias_status"] = "select count(*) total, s.*, stc.* ".
			"from ocorrencias o left join `status` s on o.status = s.stat_id ".
			"left join status_categ stc on stc.stc_cod = s.stat_cat WHERE s.stat_painel in(1,2) group by stc.stc_desc";


?>
