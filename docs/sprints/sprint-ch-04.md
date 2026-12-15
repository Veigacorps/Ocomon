# Sprint CH-04 do 7inova. Canais de atendimento

**Proposta de 15/12/2026.** Uma pessoa abre um pedido por e-mail e responde à equipe sem perder o protocolo. O formulário externo e os sistemas integrados chegam à mesma fila do portal. O atendente identifica a origem e continua trabalhando no detalhe que já conhece.

**Primeira entrega.** Em uma caixa de ensaio do Laboratório A, receber uma mensagem de texto de um solicitante verificado. Abrir um chamado na fila Suporte, enviar a confirmação e associar a resposta ao pedido original. Reprocessar as mensagens sem duplicar a conversa.

## Ponto de partida

O OcoMon oferece [leitura de e-mail](../../ocomon/open_tickets_by_email/service/getMailAndOpenTicket.php), [formulário externo](../../ocomon/open_form/ticket_form_open.php) e [rotas de integração](../../api/ocomon_api/index.php). Na versão consultada, a API registra consulta por identificador, criação e inclusão de comentário. Essas três ações orientam o escopo inicial da API do 7inova.

Usar a mesma camada de aplicação em Rust para abrir, consultar e responder. Cada canal identifica a empresa e quem está agindo antes de chamar essas operações. O número do protocolo sozinho nunca autoriza consulta ou resposta.

## Dependências e trabalho em paralelo

**Começar após o aceite** da [CH-01](sprint-ch-01.md). Pode rodar com CH-02, CH-03 e CH-05. No início, usar texto e a fila Suporte. A CH-03 pode consumir os mesmos eventos públicos usados pelo portal.

| Trabalho | Precisa de | Quando avançar |
|---|---|---|
| CH-04.1 e CH-04.2 | Permissões e operações da CH-01 | Demonstrar que cada entrada tem empresa, autor e identificador de repetição verificáveis. |
| CH-04.3 a CH-04.5 | Regras comuns de identificação e repetição | Desenvolver e-mail, formulário e API em paralelo e testar cada um na fila Suporte. |
| CH-04.6 | Catálogo e encaminhamento da [CH-02.2 e CH-02.3](sprint-ch-02.md) | Direcionar pedidos por serviço sem depender dos arquivos. |
| CH-04.7 e CH-04.8 | Envio e leitura da CH-02.5 e CH-02.6 | Validar anexos, juntar as três entradas e concluir o ensaio de recuperação. |

**Limite do piloto.** Usar endereços e integrações de teste. Associar o contato confirmado a um solicitante ativo com permissão na empresa. Se faltar esse vínculo, manter o pedido pendente de análise. O acesso a notas internas continua restrito à equipe pelo portal.

## Itens e critérios de aceite

- [ ] **CH-04.1 Configurar por empresa.** Em **Configurações → Chamados → Canais**, habilitar cada entrada separadamente. Vincular caixa, formulário publicado ou credencial de integração a uma única organização. Revalidar essa associação e o módulo ativo a cada operação, inclusive no reprocessamento.
- [ ] **CH-04.2 Evitar duplicidade.** Identificar a entrega por empresa, canal, origem e chave da mensagem ou do envio. Repetir a chave e o conteúdo retorna o resultado anterior após revalidar o acesso. A mesma chave com outro conteúdo gera conflito. Duas entregas simultâneas do mesmo pedido criam um único registro, com histórico e auditoria.
- [ ] **CH-04.3 Receber e responder por e-mail.** Confirmar o remetente por mecanismo confiável do canal ou por confirmação do endereço. Relacionar respostas à [referência da mensagem](../../api/ocomon_api/app/Models/TicketsEmailReference.php) enviada e ao participante autorizado. Ignorar respostas automáticas. Se a referência for ambígua, separar para revisão sem anexar texto a outro pedido.
- [ ] **CH-04.4 Abrir pelo formulário externo.** Mostrar a marca do [portal da empresa](../../../7inova/app/src/white_label.rs), assunto, descrição e contato. Validar os campos, limitar envios repetidos e confirmar o endereço antes de abrir. O comprovante identifica apenas o pedido enviado. A consulta posterior exige acesso autorizado.
- [ ] **CH-04.5 Integrar pela API.** Documentar criação, consulta e comentário público com exemplos fictícios de entrada, retorno e erro. Autorizar cada ação pelo escopo da integração e registrar quem ela representa. Recusar acesso revogado, vínculo de outra empresa e tentativa de publicar nota interna. Não expor credenciais nos registros de execução.
- [ ] **CH-04.6 Encaminhar pelo serviço.** Usar o catálogo vigente da organização. Sem serviço informado, direcionar a Suporte. Recusar uma referência inválida de forma explícita ou encaminhá-la à revisão quando a entrada for assíncrona. Uma resposta conserva a fila atual do pedido.
- [ ] **CH-04.7 Receber anexos.** Aplicar a validação e o armazenamento privado da CH-02. Mostrar ao remetente se um arquivo foi recusado. Uma falha temporária mantém a pendência identificada e permite nova tentativa sem repetir o texto. Nunca incluir notas ou arquivos internos em respostas externas.
- [ ] **CH-04.8 Recuperar falhas.** Separar a gravação do chamado da entrega da confirmação. Registrar se o envio está pendente, confirmado, falhou ou tem resultado incerto. Conferir o resultado incerto antes de reenviar. Demonstrar os cenários abaixo e anexar evidências por item.

## Demonstração de aceite

1. Configurar duas caixas de ensaio. Ana envia ao Laboratório A um pedido sobre a impressora. Após a verificação, o protocolo 001 aparece em Suporte com origem **E-mail**. Processar a mesma mensagem outra vez e mostrar um único protocolo.
2. A equipe escreve uma nota interna e depois faz uma pergunta pública. Ana recebe apenas a pergunta e responde. No portal, mostrar uma única resposta no pedido 001 e a retomada do atendimento. Repetir a entrega e conferir que o horário da primeira resposta não mudou.
3. Em B, criar o protocolo 001 pelo formulário externo. Com a integração de B, consultar esse pedido e adicionar um comentário. A mesma integração não consegue consultar o identificador interno do pedido de A.
4. Em A, abrir outro pedido por serviço com uma foto. Confirmar a fila escolhida, o arquivo disponível e a recuperação após falha simulada no envio do comprovante.

## Testes para concluir a sprint

| Cenário | Evidência esperada |
|---|---|
| Identidade incerta | Um endereço não verificado, uma referência de outra empresa ou só “001” no assunto não dá acesso ao histórico. O caso pendente não aparece como resposta confirmada. |
| Entrega repetida | Repetir a mesma mensagem após reinício e a mesma requisição de API em paralelo. Conferir um único registro por ação e conflito quando o conteúdo divergir. |
| Sigilo | Testar texto, arquivo e resposta automática com uma nota interna. Nenhum deles expõe seu conteúdo, nome de arquivo ou referência privada ao solicitante. |
| Falha de entrega | Interromper o processamento após salvar o pedido e antes do comprovante. Retomar a confirmação sem recriar o chamado. A desativação do canal impede novos envios. |
| Estado do pedido | Uma resposta externa a um pedido encerrado não o reabre. Orientar o participante verificado a iniciar uma nova solicitação, sem revelar dados a terceiros. |

## Coordenação com o 7inova

Usar os [comandos transacionais](../../../7inova/app/src/shared_command.rs) e o padrão de [tarefas persistidas](../../../7inova/docs/adr/ADR-006-tarefas.md). Seguir o [guia remoto](../../../7inova/docs/TESTES-REMOTOS.md) com base, portas e caixa de teste isoladas. Validar também o formulário por teclado e em tela estreita. Registrar revisão, resultados por canal e aceite da equipe.

Antes de habilitar canais reais, definir os remetentes aceitos, quem trata mensagens pendentes e quais ações cada integração pode executar.
