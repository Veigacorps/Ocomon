<?php

namespace OcomonApi\DatabaseClasses;

class TimesForSlaRepository extends BaseRepository
{
    // Definimos as propriedades da tabela específica
    protected string $tableName = 'sla_solucao';
    protected string $primaryKey = 'slas_cod';
    
    // Todos os campos que existem e podem ser manipulados na tabela
    protected array $allowedFields = [
        'slas_tempo', 
        'slas_desc'
    ];

    // Os campos que o banco/regra de negócio não aceita serem nulos no INSERT
    protected array $requiredFields = [
        'slas_tempo'
    ];

    // Os campos que o banco/regra de negócio nao aceita serem duplicados
    protected array $uniqueFields = [
        'slas_tempo'
    ];
}
