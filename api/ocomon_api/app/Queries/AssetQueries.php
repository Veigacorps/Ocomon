<?php
namespace OcomonApi\Queries;

class AssetQueries
{
    public const TOTAL_ASSETS = "SELECT count(*) total from equipamentos";
    
    
    public const ASSETS_QUEUES = "SELECT 
            c.comp_cod, c.comp_inv as etiqueta, c.comp_sn as `serial`, 
            c.comp_part_number as part_number, c.comp_nome as nome, 
            c.comp_nf as nota, c.comp_coment as comentario, c.comp_valor as valor, c.comp_data as data_cadastro, 
            c.comp_data_compra as data_compra, c.comp_ccusto as ccusto, c.comp_situac as situacao, 
            c.comp_local as tipo_local,  
            c.comp_mb as tipo_mb, c.comp_proc as tipo_proc, 
            c.comp_tipo_equip as tipo, c.comp_memo as tipo_memo, c.comp_video as tipo_video, 
            c.comp_modelohd as tipo_hd, c.comp_modem as tipo_modem, c.comp_cdrom as tipo_cdrom, 
            c.comp_dvd as tipo_dvd, c.comp_grav as tipo_grav, c.comp_resolucao as tipo_resol, 
            c.comp_polegada as tipo_pole, c.comp_tipo_imp as tipo_imp, c.comp_assist as assistencia_cod, 
            c.is_product,
            c.comp_rede as tipo_rede, c.comp_som as tipo_som, 
            
            inst.inst_nome as instituicao, inst.inst_cod as cod_inst, 

            equip.tipo_nome as equipamento, equip.tipo_categoria as categoria_cod, 

            model.marc_cod as modelo_cod, model.marc_nome as modelo,
            
            cat.cat_name as categoria, cat.cat_is_product, 

            cl.nickname,
            
            loc.local, loc.loc_reitoria as reitoria_cod,

            fab.fab_nome as fab_nome, fab.fab_cod as fab_cod 
        FROM
            equipamentos c 
                left join situacao as sit on sit.situac_cod = c.comp_situac
                LEFT JOIN users_x_assets uxa ON c.comp_cod = uxa.asset_id AND uxa.is_current = 1,
            tipo_equip as equip
                LEFT JOIN assets_categories cat ON cat.id = equip.tipo_categoria,
            fabricantes as fab,
            marcas_comp as model, 
            localizacao as loc,
            instituicao as inst
                LEFT JOIN clients cl ON cl.id = inst.inst_client 
        WHERE 
            (c.comp_inst = inst.inst_cod) and 
            (c.comp_marca = model.marc_cod) and 
            (c.comp_tipo_equip = equip.tipo_cod) AND
            (c.comp_fab = fab.fab_cod) AND
            (c.comp_local = loc.loc_id)";





}
