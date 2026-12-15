# Sprint CH-02 do 7inova. Filas e anexos

**Proposta de 15/12/2026.** A recepção escolhe “Impressão de etiquetas” e o pedido chega à equipe certa. Se o problema for de rede, o atendente transfere o chamado sem pedir à recepção que repita o relato ou envie a foto de novo.

**Primeira entrega.** Configurar uma segunda fila no Laboratório A. Abrir um pedido com serviço definido e outro sem classificação. O primeiro segue para a fila configurada e o segundo continua em Suporte. O Laboratório B mantém seus próprios serviços.

## Ponto de partida

O OcoMon separa [áreas de atendimento](../../admin/geral/areas.php), [tipos de problema por área](../../admin/geral/issues_by_area.php) e [prioridades](../../admin/geral/priorities.php). No 7inova, a área reúne a equipe, a fila organiza os pedidos e o serviço indica o destino inicial. A unidade e o setor continuam identificando a origem do pedido.

O [modelo de arquivos do OcoMon](../../api/ocomon_api/app/Models/File.php) relaciona anexos ao chamado. No 7inova, vincular cada arquivo à abertura ou à interação que o recebeu. Isso permite proteger uma foto enviada em nota interna com as mesmas regras da nota.

## Dependências e trabalho em paralelo

**Começar após o aceite** da [CH-01](sprint-ch-01.md). Pode rodar com CH-03, CH-04 e CH-05. A equipe de arquivos pode trabalhar desde o início com a fila Suporte da CH-01.

| Trabalho | Precisa de | O que libera |
|---|---|---|
| CH-02.1 e CH-02.2 | Empresa, permissões e fila Suporte da CH-01 | Serviços e prioridades para a CH-03. Destinos válidos para a CH-04. |
| CH-02.3 e CH-02.4 | Equipes da CH-02.1 e catálogo da CH-02.2 | Abertura por serviço e transferência entre filas. |
| CH-02.5 e CH-02.6 | Interações da CH-01 e armazenamento privado | A CH-04 pode receber arquivos quando envio e leitura estiverem validados. |
| CH-02.7 e CH-02.8 | Transferência e anexos integrados | Conferir a troca de equipe com arquivos do solicitante e da equipe. |

**Decisão proposta para o piloto.** Manter uma fila por área e preservar Suporte como destino padrão. Um serviço explicitamente inválido exige correção. O destino padrão só se aplica quando o serviço foi omitido.

## Itens e critérios de aceite

- [ ] **CH-02.1 Configurar a equipe.** Em **Configurações → Chamados → Filas**, criar e desativar áreas e indicar atendentes com vínculo ativo. Combinar a participação na equipe com as [permissões e os escopos do portal](../../../7inova/app/src/authorization.rs). Gerir o cadastro por si só não libera a leitura dos chamados.
- [ ] **CH-02.2 Publicar o catálogo.** Vincular cada serviço a uma fila ativa e a uma prioridade inicial da mesma empresa. Mostrar apenas opções vigentes. Preservar a versão usada na abertura e registrar autor e motivo das alterações. Impedir a desativação de uma fila com pedidos ativos ou serviços sem novo destino.
- [ ] **CH-02.3 Encaminhar na abertura.** Oferecer a opção **Não sei qual serviço escolher**. Nesse caso, enviar para Suporte com prioridade normal. Se um serviço perder a validade durante o preenchimento, preservar o texto e pedir nova escolha. Confirmar o protocolo e a fila após salvar.
- [ ] **CH-02.4 Transferir sem duplicar.** O responsável autorizado escolhe destino e serviço compatíveis e informa o motivo. Mostrar a mudança antes de confirmar. Um chamado em atendimento volta a **Aberto** na nova fila, sem responsável. Manter protocolo, abertura, origem, prioridade e conversa. Duas transferências da mesma revisão produzem um sucesso e um conflito.
- [ ] **CH-02.5 Receber o arquivo.** Validar conteúdo, formato e tamanho segundo a política do ensaio. Usar o [armazenamento privado do 7inova](../../../7inova/docs/adr/ADR-011-objetos.md). Só apresentar o anexo como disponível após confirmar versão, tamanho, integridade e referência no banco. Em falha, preservar o texto e permitir nova tentativa sem duplicar a interação.
- [ ] **CH-02.6 Autorizar cada leitura.** Revalidar a empresa, o vínculo, o acesso ao chamado e a visibilidade da interação em cada download. Uma nota interna não revela nome, miniatura, quantidade nem endereço de arquivos ao solicitante. Testar também o link copiado antes da revogação.
- [ ] **CH-02.7 Conferir a troca de equipe.** Recalcular quem pode consultar o chamado após a transferência. A nova equipe autorizada recebe o histórico interno. O atendente que perdeu acesso à fila de destino deixa de ver o pedido e seus arquivos. O solicitante conserva a conversa pública.
- [ ] **CH-02.8 Demonstrar e registrar.** Validar os cenários abaixo na mesma revisão. Registrar por item revisão, resultado e evidência. Separar a aprovação técnica da demonstração à equipe de atendimento.

## Demonstração de aceite

1. Criar as filas Impressão e Redes em A. Cadastrar “Impressão de etiquetas” em A e B. Abrir o pedido 001 em B. Em A, Ana abre o 001 com uma foto do visor da impressora.
2. O atendente de Impressão assume, responde a Ana e acrescenta o diagnóstico em uma nota interna com arquivo. Ele transfere o pedido para Redes e informa o motivo.
3. Uma pessoa de Redes assume o protocolo 001 e consulta o diagnóstico. Ana continua vendo só a conversa pública e sua foto. O antigo atendente, sem acesso a Redes, tenta usar o link anterior. O servidor nega a leitura.
4. Resolver o pedido e confirmar a solução. Conferir que a transferência aparece uma vez no histórico e que o protocolo 001 de B permanece inalterado.

## Testes para concluir a sprint

| Cenário | Evidência esperada |
|---|---|
| Catálogo e escopo | Um serviço ou arquivo de B é recusado em A, inclusive por identificador direto. Um atendente fora da unidade permitida não vê o pedido. |
| Mudança simultânea | Uma transferência concorrente ou uma fila desativada provoca conflito explícito. Nenhum chamado fica sem fila e nenhuma alteração parcial aparece no histórico. |
| Falha entre arquivo e banco | Interromper a gravação após o envio do objeto. O arquivo temporário não pode ser baixado. A equipe consegue identificar a pendência e reconciliá-la sem apagar arquivos válidos. |
| Persistência | Após reiniciar aplicação e banco isolados, obter os mesmos bytes da versão original pelo [adaptador de objetos](../../../7inova/app/proofs/object-storage/src/lib.rs). Conferir que a revogação continua valendo. |
| Uso diário | Em tela estreita e por teclado, abrir, anexar, transferir e resolver. Uma pessoa sem permissão para transferir continua podendo executar as ações que lhe cabem. |

## Coordenação com o 7inova

Usar Rust na aplicação existente, relações por organização e segurança por linha no PostgreSQL. Gravar cada mudança de fila com histórico e auditoria na [mesma transação](../../../7inova/app/src/shared_command.rs). Tratar a confirmação do arquivo separadamente, pois o armazenamento não participa da transação do banco.

Seguir o [guia remoto](../../../7inova/docs/TESTES-REMOTOS.md), com base, portas e objetos de teste isolados. Antes do uso real, definir formatos, limites e retenção com a equipe responsável. O piloto usa apenas arquivos fictícios.
