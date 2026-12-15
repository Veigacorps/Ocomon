# Sprint CH-01 da Central de Chamados do 7inova

**Proposta de 15/12/2026.** Uma pessoa do laboratório abre um chamado pelo portal que já usa, acompanha a resposta da equipe e confirma a solução. A equipe trabalha em uma fila da própria organização. O primeiro aceite exige demonstrar esse percurso com duas empresas isoladas.

**Primeira entrega.** Começar pela abertura de um chamado e sua chegada à fila correta. Essa entrega já permite verificar o login, a organização ativa, quem pode ver o pedido e o que acontece quando alguém tenta acessá-lo por um link direto. Depois, completar o atendimento no mesmo protocolo.

## Ponto de partida

O [diagrama do OcoMon 6.8.1](../ARQUITETURA_DO_SISTEMA.md) descreve a jornada nas seções 3 e 5. A proposta usa essa jornada como referência para o módulo em Rust. A comparação considera o OcoMon na revisão `26108a5` e o 7inova na revisão `af2e55b`.

| Referência do OcoMon | Aplicação no 7inova |
|---|---|
| [Abertura](../../ocomon/geral/ticket_add.php) e [Meus chamados](../../ocomon/geral/tickets_main_user.php) | Preencher solicitante e empresa pela sessão. Pedir assunto e descrição. Mostrar o protocolo e a próxima ação. |
| [Fila da área](../../ocomon/geral/get_my_area_open_tickets.php) e [painel do atendente](../../ocomon/geral/tickets_main.php) | Começar com uma fila de Suporte por empresa. A unidade e o setor indicam a origem do pedido. A fila identifica quem atende. |
| [Histórico](../../ocomon/geral/ticket_history.php) e [solução](../../ocomon/geral/ticket_close.php) | Manter a conversa, as mudanças de estado e a solução no chamado. Preservar autoria e horário de cada ação. |
| Aplicação PHP com MySQL ou MariaDB | Criar o domínio dentro de `7inova/app`, usando [Rust, Axum e SQLx com PostgreSQL](../../../7inova/app/Cargo.toml). Manter regras, tabelas e rotas próprias. |

## Onde o módulo entra

A entrada proposta é **Central de Trabalho → Central de Chamados**. O [painel atual](../../../7inova/app/src/client_view/identity_dashboard.rs) lista “Fila de atendimento” em preparação. A [Sprint 9](../../../7inova/docs/sprints/sprint-09.md) descreve uma imagem de recepção para esse cartão. Preservar a entrada existente até confirmar sua finalidade.

O módulo compartilha sessão, identidade visual, permissões e auditoria. O chamado tem ciclo próprio, separado de Não Conformidades. [Mensagens](../../../7inova/messaging/README.md) oferece um exemplo de serviço independente. Nesta etapa, manter o histórico no próprio módulo permite gravar a ação e sua auditoria na mesma transação.

## Itens e critérios de aceite

Os oito itens são necessários para aceitar a CH-01. A numeração é local ao módulo. A duração e a distribuição entre pessoas dependem da capacidade da equipe.

- [ ] **CH-01.1 Habilitar por empresa.** Registrar a ativação com autoria, data e motivo. Na ausência de configuração, manter o acesso fechado. Ativar A deve liberar apenas A. Desativá-la bloqueia menu, leitura e gravação, inclusive por sessão aberta. Reativar preserva seus dados.
- [ ] **CH-01.2 Conceder acesso.** Incluir no catálogo central as operações de abrir, consultar os próprios pedidos, responder, atender a fila, resolver e confirmar ou recusar a solução. Testar o administrador do primeiro acesso e um já existente. O vínculo com outra empresa não transfere permissões.
- [ ] **CH-01.3 Abrir e acompanhar.** Em **Meus chamados → Novo chamado**, validar assunto e descrição. Pedir unidade ou setor só quando houver mais de uma opção autorizada. Exibir o pedido **Aberto** em Meus chamados e na fila Suporte, com prioridade normal e protocolo único na empresa. Repetir o mesmo comando devolve o mesmo protocolo.
- [ ] **CH-01.4 Assumir o atendimento.** Em **Fila da equipe**, exibir protocolo, assunto, origem, prioridade, situação, responsável e última atualização. Filtrar por **Sem responsável** e **Comigo**. Se duas pessoas clicarem em **Assumir**, apenas uma se torna responsável. A outra vê o conflito e pode atualizar a fila.
- [ ] **CH-01.5 Conversar no chamado.** O responsável pode responder ou pedir informação. O solicitante vê a pergunta e responde na mesma página. A resposta devolve o trabalho ao responsável sem criar outro chamado. Uma nota interna só aparece para quem pode atender aquela fila, inclusive no histórico retornado pelo servidor.
- [ ] **CH-01.6 Resolver e encerrar.** Exigir uma solução visível ao solicitante. Ele pode confirmar ou explicar por que o problema persiste. A recusa mantém o protocolo e a tentativa anterior. Após confirmação, o chamado continua consultável e sai da fila ativa.
- [ ] **CH-01.7 Preservar o histórico.** Exibir autor, data, hora e mudança de situação em ordem cronológica. Após reinício, recuperar a mesma sequência. Simular falha na auditoria e comprovar que a alteração inteira foi desfeita.
- [ ] **CH-01.8 Comprovar o isolamento.** Executar a demonstração e os testes de acesso deste plano. Registrar por item a revisão, o resultado esperado, o obtido e a evidência. Manter em aberto qualquer critério sem comprovação.

## Fluxo proposto para o piloto

| Situação atual | Ação disponível | Resultado |
|---|---|---|
| Aberto | Atendente assume o chamado. | Em atendimento |
| Em atendimento | Responsável pede informação. | Aguardando solicitante |
| Aguardando solicitante | Solicitante responde. | Em atendimento |
| Em atendimento | Responsável registra a solução. | Resolvido |
| Resolvido | Solicitante recusa e explica o motivo. | Em atendimento |
| Resolvido | Solicitante confirma que funcionou. | Encerrado |

Notas internas e comentários sem mudança de etapa preservam a situação. O servidor recusa transições inválidas. Se o responsável perder acesso a um chamado em atendimento ou aguardando resposta, o pedido volta a **Aberto**, sem responsável e com o histórico preservado. No piloto, o prazo não encerra o pedido automaticamente.

## Integração com o 7inova

**Organização e acesso.** Cada empresa é um tenant. Clientes atendidos, unidades e setores pertencem à empresa. Obter a organização e o vínculo ativo da [sessão persistida](../../../7inova/app/src/client_identity_persistence.rs). Em cada consulta e alteração, verificar a ativação, a [operação e o escopo](../../../7inova/app/src/authorization.rs) e a relação da pessoa com o chamado. O solicitante acompanha os próprios chamados. O atendente vê a fila no escopo concedido e altera os que assumiu.

**Ativação e administração.** O [painel](../../../7inova/app/src/client_identity_persistence/dashboard.rs) combina disponibilidade do serviço e permissões. Falta definir a habilitação de Chamados por empresa. No ensaio, usar configuração persistida em duas empresas fictícias. A ativação comercial fica pendente. Revisar o [primeiro acesso](../../../7inova/app/src/client_identity_persistence/portals.rs) e seguir o padrão da [migração 0074](../../../7inova/app/migrations/0074_company_administrator_full_access.sql) para incluir administradores anteriores sem alterar versões publicadas.

**Dados.** Usar tabelas próprias para ativação, fila, chamado, interação e histórico. Incluir `organization_id` nas chaves de relacionamento e aplicar [segurança por linha no PostgreSQL](../../../7inova/app/migrations/0010_organization_scope_catalog.sql). Conservar as referências históricas de unidade e setor. O mesmo número de protocolo pode existir em empresas diferentes.

**Gravação.** As [rotas do portal](../../../7inova/app/src/client_identity_web.rs) chamam a camada de aplicação. Validar sessão e proteção contra requisições forjadas antes de gravar. Revalidar a autorização antes de repetir um comando. Usar [o mecanismo transacional existente](../../../7inova/app/src/shared_command.rs) para registrar alteração, histórico, resultado e auditoria juntos. Uma revisão desatualizada gera conflito explícito.

## Demonstração de aceite

1. Habilitar apenas o Laboratório A. Na recepção, Ana abre “Impressora de etiquetas não imprime”. Ela recebe o protocolo 001. O Laboratório B ainda não vê o módulo e não consegue abrir o endereço direto.
2. Habilitar B e abrir ali outro chamado com o mesmo número. Em A, dois atendentes tentam assumir o pedido de Ana. Apenas um consegue. O responsável pergunta qual é a impressora e registra uma nota interna.
3. Ana vê apenas a pergunta, responde e recebe uma primeira solução. Ela informa que a falha continua. O responsável registra a nova solução. Ana confirma e encontra o histórico em **Meus chamados**. O pedido de B não sofreu alteração.

## Testes para concluir a sprint

| Cenário | Evidência esperada |
|---|---|
| Acesso entre empresas | Com ambas ativas, trocar empresa e testar lista, contagem, detalhe, histórico e resposta por ID. Nenhum dado de A aparece em B. Nenhuma alteração cruza empresas. |
| Acesso dentro da empresa | Outro solicitante e atendente fora do escopo não veem o pedido. Revogar o acesso com a tela aberta bloqueia a ação seguinte, inclusive uma repetição. |
| Administração e revogação | Com o módulo desativado, negar acesso a administradores novos e antigos. Com ele ativo, revogar o acesso do responsável e conferir que o pedido em atendimento volta à fila para outro atendente. |
| Persistência e falhas | Exercitar a política de banco com o usuário da aplicação. Negar vínculo entre empresas. Repetir envio, simular falha de auditoria e reiniciar o ambiente isolado sem duplicar nem perder registros válidos. |
| Portal e regressão | Percorrer abertura, fila e detalhe por teclado e em tela estreita. Conferir navegação, usuários, Não Conformidades e Mensagens com Chamados ativo e inativo. |

Seguir o [guia de testes remotos](../../../7inova/docs/TESTES-REMOTOS.md) do 7inova. Executar compilação, formatação, análise estática, testes Rust, PostgreSQL e Chromium no servidor indicado, com base e portas isoladas para o ensaio. Registrar separadamente os testes técnicos, a demonstração aos usuários e a decisão de aceite.

## Quais sprints podem rodar em paralelo

**Concluir a CH-01 primeiro.** Após o aceite dos oito itens com duas empresas, CH-02, CH-03, CH-04 e CH-05 podem começar ao mesmo tempo.

| Sprint | Em paralelo com | Dependências para começar e concluir |
|---|---|---|
| **CH-01** Chamados | Ativação, permissões e testes | Conferir os recursos das Sprints 9 e 19 do 7inova usados pelo módulo. |
| **CH-02** Filas e anexos | CH-03, CH-04 e CH-05 | Basta a CH-01 aceita, com chamados, permissões e interações. |
| **CH-03** Prazos e gestão | CH-02, CH-04 e CH-05 | CH-01 para medir tempos na fila Suporte. Prazos por serviço ou prioridade aguardam os cadastros da CH-02. |
| **CH-04** Canais | CH-02, CH-03 e CH-05 | CH-01 para mensagens de texto. O encaminhamento por serviço e os anexos aguardam as respectivas funções da CH-02. |
| **CH-05** Ativos e avaliação | CH-02, CH-03 e CH-04 | CH-01 para avaliar o atendimento. Vincular equipamentos exige também o cadastro de ativos da empresa. |

**Exemplo.** Assim que a CH-02 entregar as filas e os serviços, a CH-04 pode testar o encaminhamento de e-mails. Só o teste de arquivos precisa esperar pelos anexos.

## Próximas entregas propostas

| Etapa | Resultado a demonstrar |
|---|---|
| CH-02. Filas e anexos | Cada empresa configura áreas, serviços e prioridades. A equipe transfere um chamado entre filas sem perder o histórico. Os anexos seguem a visibilidade da interação e usam o armazenamento do 7inova. |
| CH-03. Prazos e gestão | Medir primeira resposta e solução segundo calendário, feriados e pausas definidos pela empresa. Conferir os tempos em um caso conhecido antes de publicar alertas e relatórios. |
| CH-04. Canais | Receber pedidos por e-mail, formulário externo e API. Vincular respostas ao protocolo correto e impedir duplicação na repetição de uma mensagem. |
| CH-05. Ativos e avaliação | Vincular o equipamento da empresa ao chamado e oferecer avaliação após o encerramento. |

A importação de dados antigos do OcoMon depende de um levantamento próprio. A CH-01 usa dados fictícios e dispensa a migração do sistema de origem.

## Ordem de execução dentro da CH-01

**Na primeira etapa**, uma pessoa pode cuidar da ativação por empresa e outra das permissões. Em paralelo, preparar o histórico e os testes de isolamento. Combinar antes como identificar a empresa, o chamado, o responsável e cada mudança de situação.

| Etapa | O que pode rodar junto | Quando avançar |
|---|---|---|
| 1. Acesso | **CH-01.1 e CH-01.2** em paralelo. Iniciar o registro de eventos da **CH-01.7** e preparar as duas empresas da **CH-01.8**. | A ativação e as permissões funcionam juntas. Uma empresa desativada recusa o acesso direto. A primeira gravação já pode ser auditada. |
| 2. Abertura | **CH-01.3** após a etapa 1. Testar o histórico e o isolamento da abertura enquanto se prepara a tela da fila. | O mesmo protocolo aparece em Meus chamados e na fila de A. Repetir o envio não duplica o pedido. B não consegue consultá-lo. |
| 3. Atribuição | **CH-01.4** após CH-01.3. Usar o pedido gravado para testar dois atendentes ao mesmo tempo. | Só um atendente assume. O outro vê o conflito. A fila e o histórico indicam o mesmo responsável. |
| 4. Atendimento | **CH-01.5 e CH-01.6** em paralelo após CH-01.4. Uma frente cuida da conversa e a outra da solução, recusa e confirmação. | Reunir as duas partes no mesmo chamado. A nota interna fica restrita à equipe e a recusa preserva a conversa e a solução anterior. |
| 5. Aceite | **CH-01.7 e CH-01.8** acompanham todas as etapas. Concluir as provas finais após integrar CH-01.1 a CH-01.6. | Demonstrar o percurso completo e as provas de concorrência, reinício, revogação e isolamento na mesma revisão. Registrar o aceite dos oito itens. |

## Coordenação com o 7inova

Conferir o catálogo de operações, as funções e a navegação da [Sprint 9](../../../7inova/docs/sprints/sprint-09.md) e as unidades e setores da [Sprint 19](../../../7inova/docs/sprints/sprint-19.md). Para iniciar a CH-01, basta verificar os recursos que ela usa dessas sprints, mesmo que outros itens continuem abertos.

Para o trabalho simultâneo, reservar uma base de teste e portas próprias no servidor para cada equipe. Combinar a numeração das migrações, as rotas e as permissões compartilhadas antes de integrar as alterações.

**Antes do piloto com empresas reais**, definir quem pode ativar o módulo, se a fila inicial será sempre Suporte e quem poderá encerrar quando o solicitante não responder. Até lá, aplicar as regras propostas somente no ensaio.
