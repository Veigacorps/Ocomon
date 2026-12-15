# Arquitetura do OcoMon 6.8.1

Este documento descreve a organização observada no código desta cópia do OcoMon. Os diagramas mostram módulos e fluxos conceituais; não representam uma implantação específica nem todas as tabelas do banco.

## 1. Mapa geral

```mermaid
flowchart TB
    U[Usuário final] --> WEB[Interface web PHP]
    OP[Atendente / técnico] --> WEB
    ADM[Administrador] --> ADMUI[Administração PHP]
    WEB --> AUTH[Login e sessão<br/>SYSTEM / LDAP / OIDC]
    ADMUI --> AUTH
    WEB --> TICK[Chamados<br/>abertura, consulta, atendimento, fechamento]
    ADMUI --> CFG[Cadastros e configurações]
    ADMUI --> INV[Inventário / ativos]
    TICK --> DB[(MySQL / MariaDB)]
    CFG --> DB
    INV --> DB
    TICK --> FILES[Anexos armazenados no banco]
    TICK --> MAIL[E-mail / SMTP]
    MAIL --> INBOX[Caixa IMAP]
    INBOX --> EMAILSVC[Serviço de abertura por e-mail]
    EMAILSVC --> DB
    EXT[Sistemas integrados] --> API[API REST PHP]
    API --> APIAUTH[Login + app + JWT]
    API --> DB
    API --> MAIL
    CRON[Agendador do servidor] --> JOBS[Serviços periódicos<br/>lembretes, aprovação, fechamento, notificações]
    JOBS --> DB
    JOBS --> MAIL
    DB --> REPORTS[Relatórios e painéis]
    REPORTS --> WEB
    subgraph App[Aplicação OcoMon]
      WEB
      ADMUI
      TICK
      CFG
      INV
      AUTH
      FILES
      MAIL
      EMAILSVC
      API
      APIAUTH
      JOBS
      REPORTS
    end
```

## 2. Módulos do código

```mermaid
flowchart LR
    ROOT[Raiz PHP<br/>index.php, login.php, menu-sidebar.php] --> COMMON[includes<br/>conexão, funções, sessão, componentes]
    ROOT --> ADMIN[admin<br/>cadastros, parâmetros, usuários, integrações]
    ROOT --> OC[ocomon]
    ROOT --> INV[invmon<br/>inventário]
    ROOT --> API[api/ocomon_api]
    OC --> G[geral<br/>chamados, filas, relatórios, rotinas]
    OC --> F[open_form<br/>formulário público de chamados]
    OC --> E[open_tickets_by_email<br/>leitura e processamento de e-mail]
    OC --> P[process<br/>ações de negócio]
    OC --> S[service<br/>tarefas periódicas via cron]
    API --> BOOT[Boot<br/>configuração e helpers]
    API --> CORE[Core<br/>roteamento, autenticação, resposta e limites]
    API --> CTRL[Controllers]
    API --> MODEL[Models e consultas]
    API --> SUPPORT[Support<br/>e-mail, horário de trabalho, utilitários]
    COMMON --> DB[(MySQL / MariaDB)]
    ADMIN --> DB
    G --> DB
    F --> DB
    E --> DB
    P --> DB
    S --> DB
    CTRL --> DB
    MODEL --> DB
```

| Diretório | Responsabilidade observada |
|---|---|
| `admin/` | Administração de parâmetros, usuários, áreas, clientes, formulários, integrações e cadastros auxiliares. |
| `ocomon/geral/` | Operação diária: chamados, consultas, histórico, relatórios, agenda, notificações e rotinas de atendimento. |
| `ocomon/open_form/` | Formulário externo para abertura e consulta pública conforme configuração. |
| `ocomon/open_tickets_by_email/` | Integração de caixa postal e processamento de mensagens para chamados. |
| `ocomon/service/` | Scripts acionados pelo agendador do servidor para tarefas automáticas. |
| `invmon/` | Funções de inventário e gestão de ativos. |
| `api/ocomon_api/` | API com roteador, controladores, modelos e suporte. |
| `includes/` | Código compartilhado: conexão PDO, funções, sessão e bibliotecas de interface. |
| `install/6.x/` | SQL de instalação inicial e migrações de versões anteriores. |

## 3. Ciclo de vida de um chamado

```mermaid
flowchart TD
    START{Origem do chamado} --> PORTAL[Formulário web]
    START --> AGENT[Abertura por atendente]
    START --> EMAIL[Abertura por e-mail]
    START --> INT[Integração via API<br/>POST /tickets]
    PORTAL --> VALID[Validação de campos,<br/>perfil e anexos]
    AGENT --> VALID
    EMAIL --> VALID
    INT --> VALID
    VALID --> CREATE[Gravar chamado e dados associados]
    CREATE --> DB[(Banco de dados)]
    CREATE --> ROUTE[Classificar / encaminhar<br/>por área, serviço e prioridade]
    ROUTE --> QUEUE[Fila de atendimento]
    QUEUE --> WORK[Atendimento e registros<br/>de interação / histórico]
    WORK --> DECIDE{Resolvido?}
    DECIDE -- Não --> QUEUE
    DECIDE -- Sim --> CLOSE[Fechamento e solução]
    CLOSE --> RATE[Avaliação / pesquisa<br/>quando habilitada]
    ROUTE --> NOTIFY[Notificações e e-mails]
    WORK --> NOTIFY
    CLOSE --> NOTIFY
    DB --> SLA[Cálculo de prazos, tempos<br/>e indicadores]
    SLA --> DASH[Relatórios e painéis]
```

As etapas exatas dependem das configurações, permissões, regras de aprovação, SLAs e perfis cadastrados no ambiente.

## 4. Fluxo de autenticação da API

```mermaid
sequenceDiagram
    participant C as Cliente de integração
    participant R as Roteador API
    participant A as OcomonApi / autenticação
    participant T as AccessToken
    participant D as MySQL / MariaDB
    C->>R: Requisição + headers login, app, token
    R->>A: Despacha para controller
    A->>A: Limite de requisições
    A->>T: Valida token para login e app
    T->>D: Busca usuário e token cadastrado
    T->>T: Compara token cadastrado e valida JWT
    T-->>A: Autorizado / negado
    A->>D: Controller executa operação
    D-->>A: Dados do chamado / resultado
    A-->>C: Resposta JSON
```

### Rotas registradas atualmente

No arquivo `api/ocomon_api/index.php`, as rotas ativas encontradas são:

| Método | Rota | Ação |
|---|---|---|
| `GET` | `/tickets/{id}` | Consulta um chamado pelo identificador. |
| `POST` | `/tickets/` | Cria chamado. |
| `POST` | `/tickets/entry` | Registra interação/comentário no chamado. |

Há rotas comentadas para listagem, atualização, anexos, status, configurações e tokens; não aparecem como rotas ativas nesse arquivo.

## 5. Domínios de dados

```mermaid
erDiagram
    USUARIO ||--o{ CHAMADO : abre
    USUARIO ||--o{ INTERACAO : registra
    CLIENTE ||--o{ CHAMADO : solicita
    CHAMADO ||--o{ INTERACAO : possui
    CHAMADO ||--o{ ANEXO : contem
    CHAMADO }o--|| AREA : classificado_em
    CHAMADO }o--|| DEPARTAMENTO : encaminhado_para
    CHAMADO }o--|| STATUS : possui
    CHAMADO }o--|| PRIORIDADE : recebe
    CHAMADO }o--o| SOLUCAO : resolvido_com
    AREA ||--o{ SLA : pode_definir
    CLIENTE ||--o{ ATIVO : possui
    UNIDADE ||--o{ ATIVO : localiza
    USUARIO ||--o{ TOKEN_API : utiliza
    APP_INTEGRADA ||--o{ TOKEN_API : autoriza
```

O ER acima é conceitual, construído a partir dos nomes de modelos, campos e operações; não substitui o diagrama físico do schema SQL. Entidades relevantes incluem chamados, interações, usuários, clientes, áreas, departamentos, status, prioridades, soluções, arquivos, SLAs, unidades, ativos, tokens e configurações.

## 6. Integrações e operação

```mermaid
flowchart LR
    SYSTEM[OcoMon] --> SMTP[Servidor SMTP<br/>avisos e atualizações]
    IMAP[Servidor IMAP] --> EMAIL[Leitor de e-mail]
    EMAIL --> SYSTEM
    LDAP[Diretório LDAP] --> AUTH[Autenticação]
    OIDC[Provedor OpenID Connect] --> AUTH
    AUTH --> SYSTEM
    CLIENT[ERP / portal / automação] --> REST[API REST]
    REST --> SYSTEM
    CRON[Agendador cron / tarefa do SO] --> AUTO[Scripts em ocomon/service]
    AUTO --> SYSTEM
    SYSTEM --> PDF[Relatórios / exportações]
    SYSTEM --> DB[(MySQL / MariaDB)]
```

Os scripts em `ocomon/service/` devem ser configurados no agendador do sistema operacional conforme a documentação e a necessidade de cada rotina. O repositório também descreve Apache com `mod_rewrite` para as rotas da API e integração por e-mail.

## 7. Como ler a arquitetura

1. **Interface e módulos PHP** recebem ações de usuários e integrações.
2. **Camadas de autenticação e permissões** identificam usuário, perfil e, para a API, aplicação/token.
3. **Fluxos de negócio** validam e executam operações como abertura, encaminhamento, atendimento e fechamento.
4. **MySQL/MariaDB** mantém o estado principal; anexos aparecem associados a chamados.
5. **E-mail, API e tarefas agendadas** conectam o OcoMon a outros sistemas e automatizam etapas.
6. **Relatórios e painéis** consultam os dados operacionais para acompanhamento.
