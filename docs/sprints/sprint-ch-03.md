# Sprint CH-03 do 7inova. Prazos e gestão

**Proposta de 15/12/2026.** Ao abrir a fila, o atendente identifica o que vence primeiro. A gestão consegue explicar por que um chamado levou 75 minutos úteis para ser resolvido, mesmo tendo atravessado um fim de semana e um feriado.

**Primeira entrega.** Medir separadamente o tempo até a primeira resposta e o tempo até a solução em um chamado da fila Suporte. Mostrar no detalhe os períodos contados, as pausas e a regra aplicada. Usar o mesmo cálculo na fila e no relatório.

## Ponto de partida

O [cálculo de expediente](../../api/ocomon_api/app/Support/WorkTimeCalculator.php) do OcoMon considera horários e feriados. O [serviço de tempo do chamado](../../api/ocomon_api/app/Support/TicketTimeService.php) identifica situações que interrompem a contagem. A proposta para o 7inova usa o [fuso da organização](../../../7inova/docs/sprints/sprint-18.md) e os eventos da CH-01 para reconstruir os dois tempos.

Um acordo de nível de serviço (SLA) define os prazos esperados. Cada organização escolhe seu calendário e suas metas. As durações do exemplo são dados do ensaio e não representam compromissos com clientes.

## Dependências e trabalho em paralelo

**Começar após o aceite** da [CH-01](sprint-ch-01.md). Pode rodar com CH-02, CH-04 e CH-05. A fila Suporte permite comprovar o cálculo antes de existir um catálogo completo de serviços.

| Trabalho | Precisa de | Quando avançar |
|---|---|---|
| CH-03.1 e CH-03.2 | Horários, empresa e histórico da CH-01 | Definir o calendário e identificar os eventos que iniciam, pausam e encerram a contagem. |
| CH-03.3 e CH-03.4 | Calendário e eventos identificados | Calcular resposta e solução em paralelo. Conferir os totais do exemplo antes de exibi-los. |
| CH-03.5 | Catálogo da [CH-02.2](sprint-ch-02.md) | Aplicar metas por serviço e prioridade. Para testar uma troca real de fila, aguardar a CH-02.4. |
| CH-03.6 a CH-03.8 | Cálculo conferido | Desenvolver fila, avisos e relatório em paralelo. Concluir o aceite com as regras específicas integradas. |

**Com a CH-04.** Usar a hora em que o servidor aceitou o pedido. Uma nova entrega da mesma mensagem não reinicia o prazo. Os avisos desta sprint aparecem no portal e independem do envio de e-mails.

## Itens e critérios de aceite

- [ ] **CH-03.1 Configurar o calendário.** Em **Configurações → Chamados → Prazos**, manter expediente por dia, intervalos, [feriados](../../admin/geral/holidays.php) e vigência. Recusar horários sobrepostos e fuso inválido. Permitir revisar antes de salvar. Preservar as versões anteriores.
- [ ] **CH-03.2 Definir as metas.** Registrar os limites de primeira resposta e de solução e indicar as situações que pausam a solução. Fixar a versão do calendário e da regra no chamado. Sem regra aplicável, mostrar **Sem SLA definido** e separar o caso dos indicadores de cumprimento.
- [ ] **CH-03.3 Medir a primeira resposta.** Contar os intervalos úteis desde a abertura até a primeira mensagem pública de um atendente. Uma pergunta ou solução pública conta. Atribuição, nota interna, confirmação automática e resposta do solicitante não contam. Apresentar o tempo decorrido enquanto não houver resposta.
- [ ] **CH-03.4 Medir a solução.** Contar o tempo útil desde a abertura até **Resolvido**, descontando as pausas configuradas uma única vez. Durante a confirmação, suspender a contagem. A recusa retoma o saldo anterior. A confirmação encerra a medição sem acrescentar o tempo de espera.
- [ ] **CH-03.5 Aplicar o catálogo.** Propor para o piloto uma regra específica por serviço e prioridade, seguida da regra geral da empresa quando não houver combinação. Impedir duas regras vigentes para a mesma combinação. Transferir ou reclassificar preserva a meta fixada na abertura e o tempo já consumido.
- [ ] **CH-03.6 Orientar o atendente.** Exibir na fila e no detalhe qual prazo está em curso, seu vencimento ou motivo de pausa e o saldo. Mostrar texto além da cor. Ordenar por vencimento e emitir um único aviso por chamado, meta e vencimento. Uma tarefa repetida revalida o acesso e não duplica o aviso.
- [ ] **CH-03.7 Conferir os indicadores.** Filtrar por período de abertura, fila e serviço. Para cada meta, separar casos no prazo, vencidos, em andamento e sem regra. Permitir abrir os chamados autorizados que compõem cada total. Uma transferência não conta como nova abertura.
- [ ] **CH-03.8 Validar a conta.** Demonstrar os tempos do exemplo e a consistência entre fila, detalhe e relatório. Registrar por item revisão, valores esperados, obtidos e evidências. Colher o aceite da gestão separadamente.

## Demonstração de aceite

No Laboratório A, configurar expediente de segunda a sexta das 8h às 17h, sem intervalo, no fuso da Bahia. Marcar a segunda como feriado fictício. Pausar a solução enquanto se aguarda o solicitante. Usar metas de 15 minutos para resposta e 70 para solução.

| Evento no horário local | Efeito esperado |
|---|---|
| Sexta, 16h40 | Abertura do chamado 001. Os dois prazos começam a contar. |
| Sexta, 16h45 | O atendente assume e registra uma nota interna. Ainda não há resposta pública. |
| Sexta, 16h50 | O atendente pede uma informação. Primeira resposta em 10 minutos. Solução pausada com 10 minutos consumidos. |
| Terça, 8h20 | O solicitante responde. Retomar a contagem sem somar a espera, o fim de semana ou o feriado. |
| Terça, 9h10 | Primeira solução após mais 50 minutos úteis. Total de 60 minutos. |
| Terça, 9h20 | O solicitante recusa. Restam 10 minutos e o novo vencimento é às 9h30. |
| Terça, 9h35 | Nova solução após mais 15 minutos. Total de 75 minutos úteis, com atraso de 5 minutos. A confirmação posterior mantém esse resultado. |

## Testes para concluir a sprint

**Calendário.** Repetir em B com o mesmo protocolo, sem feriado e sem pausa por solicitante. A segunda-feira soma 540 minutos úteis em B e nenhum em A. O tempo de solução em B é de 645 minutos. Testar também abertura fora do expediente, pausa de almoço e solução no limite, que conta como dentro do prazo.

**Acesso e consistência.** Alterar o calendário e abrir um segundo pedido. Somente o novo usa a nova versão. Revogar o acesso à fila e conferir detalhes, totais e avisos. Após reiniciar aplicação e banco isolados, reproduzir o cálculo pelos eventos e demonstrar que um aviso vencido não se repete.

**Execução.** Seguir o [guia remoto do 7inova](../../../7inova/docs/TESTES-REMOTOS.md) com dados sintéticos e portas próprias. Validar Rust, persistência e navegação por teclado em tela estreita. Usar o padrão de [tarefas persistidas](../../../7inova/docs/adr/ADR-006-tarefas.md) e a autorização central antes de apresentar avisos.

Antes do piloto real, acordar quais situações pausam a contagem e como tratar mudanças de prioridade em chamados já abertos.
