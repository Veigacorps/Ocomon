# Sprint CH-05 do 7inova. Ativos e avaliação

**Proposta de 15/12/2026.** A equipe identifica qual impressora falhou e consulta os pedidos anteriores daquele equipamento. Depois do encerramento, o solicitante pode avaliar o atendimento em Meus chamados. A avaliação também funciona quando o pedido não envolve equipamento.

**Primeira entrega.** Associar a impressora ETQ-07 ao chamado 001 da recepção, localizar o pedido pela etiqueta e comprovar que outra empresa com a mesma etiqueta não aparece na consulta. Em paralelo, oferecer a avaliação de um chamado encerrado sem equipamento.

## Ponto de partida

O OcoMon mantém um [inventário de ativos](../../invmon/geral/assets_list.php) e permite [consultar chamados por unidade e etiqueta](../../ocomon/geral/get_tickets_by_unit_and_tag.php). A [tela do chamado](../../ocomon/geral/ticket_show.php) oferece quatro opções de avaliação e comentário. O [relatório de avaliações](../../ocomon/geral/report_tickets_rates.php) reúne as respostas.

No 7inova, usar o [cadastro de unidades e setores](../../../7inova/docs/sprints/sprint-19.md) como referência de localização. A análise não identificou um catálogo de equipamentos pronto para uso. Confirmar a fonte antes de criar tabelas. Na ausência de uma, o piloto pode usar um cadastro mínimo e isolado por empresa.

## Dependências e trabalho em paralelo

**Começar após o aceite** da [CH-01](sprint-ch-01.md). Pode rodar com CH-02, CH-03 e CH-04. O vínculo de ativos e a avaliação são independentes. Nenhum deles exige anexos, indicadores de prazo ou e-mail.

| Trabalho | Precisa de | Quando avançar |
|---|---|---|
| CH-05.1 e CH-05.2 | Empresa, escopos e unidades disponíveis | Identificar o catálogo e pesquisar um equipamento válido sem expor outra empresa. |
| CH-05.3 e CH-05.4 | Identificador estável do equipamento e chamado da CH-01 | Registrar o vínculo e consultar o histórico, inclusive após uma mudança de unidade. |
| CH-05.5 a CH-05.7 | Solicitante e estado Encerrado da CH-01 | Testar o convite, a resposta e a consulta gerencial mesmo que o catálogo ainda não esteja pronto. |
| CH-05.8 | As duas entregas demonstráveis | Conferir os dois fluxos juntos e separados. Se faltar a fonte de ativos, manter os critérios correspondentes em aberto. |

**Limite do piloto.** Tratar o equipamento relacionado ao pedido e sua localização. Compras, depreciação, licenças e gestão de estoque ficam fora desta entrega.

## Itens e critérios de aceite

- [ ] **CH-05.1 Identificar o ativo.** Reutilizar a fonte de equipamentos da empresa quando existir. Se necessário, permitir à gestão autorizada registrar no piloto apenas identificador estável, etiqueta, descrição, unidade, setor opcional e situação. Impedir duas etiquetas ativas iguais na mesma unidade da empresa.
- [ ] **CH-05.2 Localizar o equipamento.** Na abertura ou no detalhe, oferecer **Vincular equipamento**. Pesquisar por etiqueta ou descrição no escopo permitido. Mostrar unidade e setor para distinguir itens parecidos. Permitir seguir sem selecionar equipamento. Itens inativos só aparecem no histórico autorizado.
- [ ] **CH-05.3 Vincular e corrigir.** Permitir ao solicitante indicar um equipamento ao abrir e ao responsável corrigir a associação durante o atendimento. Aceitar um equipamento por pedido no piloto. Validar empresa e escopo no servidor. Para trocar ou remover, exigir motivo e registrar autoria, revisão e vínculo anterior.
- [ ] **CH-05.4 Consultar o histórico.** No equipamento, listar apenas protocolos autorizados com data, assunto e situação. Preservar a localização registrada no momento do vínculo. Mover ou inativar o ativo não reescreve o passado. A permissão para ver o equipamento não concede leitura automática dos chamados.
- [ ] **CH-05.5 Oferecer a avaliação.** Com a opção habilitada pela empresa, mostrar **Avaliar atendimento** ao solicitante após a confirmação da solução. Em **Resolvido**, oferecer confirmação ou recusa, sem coletar nota. Ignorar a avaliação mantém o pedido encerrado.
- [ ] **CH-05.6 Registrar uma resposta.** No piloto, oferecer **Ótimo**, **Bom**, **Regular** e **Ruim**, sem escolha prévia, com comentário opcional. Salvar uma única resposta por chamado. Repetir o mesmo envio retorna a confirmação. Um envio concorrente diferente não substitui a avaliação já gravada.
- [ ] **CH-05.7 Consultar resultados.** A gestão autorizada filtra por período de encerramento e unidade. Mostrar quantos pedidos eram elegíveis, quantos receberam resposta e a distribuição por opção. Destacar os sem resposta. Restringir a leitura dos comentários por permissão própria. Não atribuir nota zero a quem não respondeu.
- [ ] **CH-05.8 Demonstrar o isolamento.** Validar os cenários abaixo com etiquetas e protocolos iguais em duas empresas. Registrar revisão, resultado e evidência de cada item, com aceite da operação e da gestão em separado.

## Demonstração de aceite

1. Criar a etiqueta ETQ-07 nos laboratórios A e B. Em B, encerrar o pedido 001 com esse ativo. Em A, Ana abre o 001 e indica por engano a impressora ETQ-08. A busca não apresenta os equipamentos de B.
2. O atendente corrige o vínculo para ETQ-07, registra o motivo e confere o histórico permitido. Encerrar o pedido, mover a impressora para outra unidade e verificar que o chamado conserva a localização anterior.
3. Ana escolhe **Bom** e envia a avaliação duas vezes. Em A, encerrar mais dois pedidos elegíveis, ambos sem equipamento. Um recebe **Ótimo** e o outro fica sem resposta.
4. Na gestão de A, conferir três elegíveis, duas respostas, uma avaliação **Bom**, uma **Ótimo** e um pedido sem resposta. Uma avaliação **Ruim** registrada no Laboratório B não altera esses números.

## Testes para concluir a sprint

| Cenário | Evidência esperada |
|---|---|
| Etiquetas iguais | Buscar a mesma etiqueta em duas unidades permitidas distingue os itens. Tentar vincular o identificador de outra organização é recusado sem alterar o pedido. |
| Mudança de acesso | Após perder o escopo, a pessoa não consegue abrir o equipamento, consultar o histórico ou obter totais pelo endereço direto. |
| Avaliação indevida | Outro solicitante, o atendente e uma sessão revogada não conseguem avaliar em nome de Ana. A recusa da solução mantém a avaliação indisponível. |
| Avaliação desativada | Desabilitar a opção na empresa preserva as respostas anteriores e impede novo envio, inclusive com a página aberta. O fluxo de encerramento continua disponível. |
| Concorrência e reinício | Dois envios simultâneos produzem uma resposta. Reiniciar aplicação e banco isolados preserva a associação, a localização histórica, a resposta e os totais. |

## Coordenação com o 7inova

Reutilizar [autorização por operação e escopo](../../../7inova/app/src/authorization.rs), segurança por linha no PostgreSQL e [auditoria transacional](../../../7inova/app/src/shared_command.rs). Seguir o [guia remoto](../../../7inova/docs/TESTES-REMOTOS.md) com dados fictícios e base própria. Conferir por teclado e em tela estreita a seleção do ativo e a avaliação.

Antes do uso real, definir quem mantém o cadastro, se a etiqueta é única por unidade ou empresa e quem pode ler comentários. Os critérios acima descrevem a proposta para o piloto.
