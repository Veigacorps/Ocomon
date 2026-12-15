# Central de Chamados do 7inova

**Planejamento de 15/12/2026.** Começar pela CH-01 e demonstrar o atendimento completo em duas empresas isoladas. Depois do aceite dos oito itens, CH-02, CH-03, CH-04 e CH-05 podem começar em paralelo. Cada documento inclui as dependências internas, os critérios de aceite e uma demonstração com dados fictícios.

| Sprint | Plano | O que demonstrar |
|---|---|---|
| CH-01. Chamados | [Markdown](sprint-ch-01.md) ou [Word](sprint-ch-01.docx) | Abrir, assumir, responder, resolver e encerrar o mesmo protocolo sem misturar empresas. |
| CH-02. Filas e anexos | [Markdown](sprint-ch-02.md) ou [Word](sprint-ch-02.docx) | Transferir um pedido entre equipes e preservar o acesso correto à conversa e aos arquivos. |
| CH-03. Prazos e gestão | [Markdown](sprint-ch-03.md) ou [Word](sprint-ch-03.docx) | Reproduzir o tempo útil de atendimento e conferir a mesma conta na fila e no relatório. |
| CH-04. Canais | [Markdown](sprint-ch-04.md) ou [Word](sprint-ch-04.docx) | Receber e-mail, formulário e API sem associar uma resposta ao protocolo errado ou duplicar uma mensagem. |
| CH-05. Ativos e avaliação | [Markdown](sprint-ch-05.md) ou [Word](sprint-ch-05.docx) | Localizar o histórico de um equipamento e avaliar um pedido encerrado, inclusive sem equipamento. |

## Como dividir o trabalho após a CH-01

| Equipe | Pode começar imediatamente | O que ainda precisa receber |
|---|---|---|
| CH-02 | Configurar as equipes e, em paralelo, receber arquivos na fila Suporte. | Para validar a transferência com anexos, juntar a troca de fila da CH-02.4 e o controle de leitura da CH-02.6. |
| CH-03 | Configurar o calendário e medir os tempos na fila Suporte. | O catálogo da CH-02.2 permite aplicar metas por serviço e prioridade. A CH-02.4 permite testar a transferência sem reiniciar o prazo. |
| CH-04 | Identificar a empresa e o solicitante, controlar repetições e receber texto na fila Suporte. | CH-02.2 e CH-02.3 para encaminhar por serviço. CH-02.5 e CH-02.6 para receber e consultar arquivos. |
| CH-05 | Oferecer a avaliação e identificar a fonte de equipamentos em paralelo. | O vínculo com um ativo requer a fonte validada na CH-05.1. A avaliação independe dela. |

## Ensaio conjunto

No Laboratório A, receber por e-mail um chamado sobre a impressora ETQ-07. Vincular o ativo, transferir o pedido com uma foto e uma nota interna, conferir os prazos, confirmar a solução e avaliar. Reprocessar o e-mail e conferir que o protocolo, o histórico, os tempos e a avaliação permanecem únicos. No Laboratório B, usar o mesmo número e a mesma etiqueta. Conferir que a consulta não revela dados de A.

Antes de integrar, coordenar as migrações, as rotas e o catálogo de permissões. Usar bases e portas de teste separadas no servidor do 7inova. Em cada sprint, registrar a revisão testada, a evidência por item e as pendências. Os documentos descrevem trabalho proposto e não comprovam implementação.

O [diagrama do OcoMon](../ARQUITETURA_DO_SISTEMA.md) orienta os fluxos. As referências locais ao código do 7inova pressupõem que os dois repositórios estejam lado a lado na mesma pasta.
