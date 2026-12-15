/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;


-- Versao anterior:
-- DB_CHECKPOINT 6-20240828


-- Correcao da tabela tickets_treaters_stages
ALTER TABLE `tickets_treaters_stages`
MODIFY COLUMN `full_seconds` INT UNSIGNED GENERATED ALWAYS AS (TIMESTAMPDIFF(SECOND, date_start, date_stop)),
MODIFY COLUMN `hours` INT UNSIGNED GENERATED ALWAYS AS (full_seconds DIV 3600),
MODIFY COLUMN `minutes` INT UNSIGNED GENERATED ALWAYS AS ((full_seconds % 3600) DIV 60),
MODIFY COLUMN `seconds` INT UNSIGNED GENERATED ALWAYS AS ((full_seconds % 3600) % 60),
MODIFY COLUMN `concated_time` VARCHAR(15) GENERATED ALWAYS AS (
    CONCAT(
        hours,
        ':',
        LPAD(minutes, 2, '0'),
        ':',
        LPAD(seconds, 2, '0')
    )
);


-- Versao anterior:
-- DB_CHECKPOINT 6-20250404


ALTER TABLE `ocorrencias` ADD `is_purified` TINYINT(1) NULL DEFAULT NULL COMMENT 'Indica se o campo de descricao passou pela funcao purifier' AFTER `authorization_author`;


-- sla_solucao
alter table `sla_solucao` add column `seconds` int generated always as (
    slas_tempo * 60
);
ALTER TABLE `sla_solucao` CHANGE `slas_desc` `slas_desc` VARCHAR(15) CHARACTER SET utf8 COLLATE utf8_general_ci NULL DEFAULT NULL;

ALTER TABLE `sla_solucao` ADD UNIQUE(`slas_tempo`);
ALTER TABLE `sla_solucao` ADD `unit_for_view` ENUM('min','hour','day') NOT NULL DEFAULT 'min' AFTER `slas_tempo`, ADD INDEX (`unit_for_view`);

UPDATE `sla_solucao` SET `unit_for_view` = 'hour' WHERE `slas_tempo` >= 60 AND `slas_tempo` <= 2880; 
UPDATE `sla_solucao` SET `unit_for_view` = 'day' WHERE `slas_tempo` > 2880; 


UPDATE `environment_vars` SET `vars` = '<p><strong>N&uacute;mero do chamado:</strong> %numero%<br />\r\n<strong>Contato:</strong> %usuario%<br />\r\n<strong>Contato: </strong>%contato%<br />\r\n<strong>E-mail do Contato: </strong>%contato_email%<br />\r\n<strong>Descri&ccedil;&atilde;o do chamado:</strong> %descricao%<br />\r\n<strong>Departamento do chamado:</strong> %departamento%<br />\r\n<strong>Telefone:</strong> %telefone%<br />\r\n<strong>Site para acesso ao OcoMon:</strong> %site%<br />\r\n<strong>&Aacute;rea de atendimento:</strong> %area%<br />\r\n<strong>Operador do chamado:</strong> %operador%<br />\r\n<strong>Operador do chamado:</strong> %editor%<br />\r\n<strong>Quem abriu o chamado:</strong> %aberto_por%<br />\r\n<strong>Tipo de solicitação:</strong> %problema%<br />\r\n<strong>Sla esperado para resposta:</strong> %sla_resposta%<br />\r\n<strong>Sla esperado para solucao:</strong> %sla_solucao%<br />\r\n<strong>Vers&atilde;o do OcoMon:</strong> %versao%<br />\r\n<strong>Url global para acesso ao chamado:</strong> %url%<br />\r\n<strong>Url global para acesso ao chamado:</strong> %linkglobal%<br />\r\n<strong>Unidade: </strong>%unidade%<br />\r\n<strong>Etiqueta:</strong> %etiqueta%<br />\r\n<strong>Unidade e Etiqueta:</strong> %patrimonio%<br />\r\n<strong>Data de abertura do chamado:</strong> %data_abertura%<br />\r\n<strong>Status do chamado:</strong> %status%<br />\r\n<strong>Data de agendamento do chamado:</strong> %data_agendamento%<br />\r\n<strong>Data de encerramento do chamado:</strong> %data_fechamento%<br />\r\n<strong>Apenas o dia do agendamento:</strong> %dia_agendamento%<br />\r\n<strong>Apenas a hora do agendamento:</strong> %hora_agendamento%<br />\r\n<strong>Descri&ccedil;&atilde;o t&eacute;cnica (para chamados encerrados):</strong> %descricao_tecnica%<br />\r\n<strong>Solu&ccedil;&atilde;o t&eacute;cnica (para chamados encerrados):</strong> %solucao%<br />\r\n<strong>&Uacute;ltimo assentamento do chamado:</strong> %assentamento%</p>' WHERE `environment_vars`.`id` = 1;

-- índice para busca de assentamentos 
CREATE INDEX idx_ocorrencia_numero ON assentamentos(ocorrencia, numero);

-- índice para busca STATUS e DATA em ocorrencias_log 
CREATE INDEX idx_numero_status_data ON ocorrencias_log(log_numero, log_status, log_data);



-- Lembretes em chamados
CREATE TABLE ticket_reminders (
    id INT AUTO_INCREMENT PRIMARY KEY,
    ticket_id INT NOT NULL,
    user_id INT NOT NULL,
    reminder_date DATETIME NOT NULL,
    reminder_text TEXT NOT NULL,
    is_processed TINYINT(1) DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (ticket_id) REFERENCES ocorrencias(numero) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES usuarios(user_id) ON DELETE CASCADE,
    INDEX idx_user_ticket (user_id, ticket_id),
    INDEX idx_cron_check (is_processed, reminder_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Obrigatoriedade de preenchimento de campos nos formulários
INSERT INTO `form_fields` (`entity_name`, `field_name`, `action_name`, `not_empty`) VALUES 
('ocorrencias', 'tech_description', 'new', '0'), 
('ocorrencias', 'solve_description', 'new', '0');

INSERT INTO `form_fields` (`entity_name`, `field_name`, `action_name`, `not_empty`) VALUES 
('ocorrencias', 'tech_description', 'edit', '0'), 
('ocorrencias', 'solve_description', 'edit', '0');

INSERT INTO `form_fields` (`entity_name`, `field_name`, `action_name`, `not_empty`) VALUES 
('ocorrencias', 'tech_description', 'close', '1'), 
('ocorrencias', 'solve_description', 'close', '1');


-- Delegações de acessos
CREATE TABLE ticket_delegations (
    id INT AUTO_INCREMENT PRIMARY KEY,
    ticket_id INT NOT NULL,
    delegated_to INT NOT NULL COMMENT 'Usuário que recebe o acesso',
    delegated_by INT NOT NULL COMMENT 'Usuário que concedeu o acesso',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY unique_delegation (ticket_id, delegated_to),
    FOREIGN KEY (ticket_id) REFERENCES ocorrencias(numero) ON DELETE CASCADE,
    FOREIGN KEY (delegated_to) REFERENCES usuarios(user_id) ON DELETE CASCADE,
    FOREIGN KEY (delegated_by) REFERENCES usuarios(user_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- DB_CHECKPOINT 6-202607

UPDATE tickets_email_references 
SET references_to = REPLACE(REPLACE(references_to, '&lt;', '<'), '&gt;', '>')
WHERE references_to LIKE '&lt;%';

INSERT INTO `config_keys` (key_name, key_value) VALUES ('DB_CHECKPOINT', '6-20260721') ON DUPLICATE KEY UPDATE id = id;
UPDATE `config_keys` SET key_value = '6-20260721' WHERE key_name = 'DB_CHECKPOINT';



COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
