# Scripts que precisam estar no agendador de tarefas (Ajuste o usuário e os caminhos de acordo com o seu ambiente):

## Modelos
```bash
* * * * * {php-path} /{your-web-root-path}/{your-ocomon-folder-path}/api/ocomon_api/service/sendEmail.php
* * * * * {php-path} /{your-web-root-path}/{your-ocomon-folder-path}/ocomon/service/update_auto_approval.php
* * * * * {php-path} /{your-web-root-path}/{your-ocomon-folder-path}/ocomon/service/update_auto_close_due_inactivity.php
* * * * * {php-path} /{your-web-root-path}/{your-ocomon-folder-path}/ocomon/service/check_reminders.php
* * * * * {php-path} /{your-web-root-path}/{your-ocomon-folder-path}/ocomon/open_tickets_by_email/service/getMailAndOpenTicket.php
```

## Exemplos

Caminho para o executável do PHP: `/usr/bin/php`;
Caminho para a raiz do diretório web: `/var/www/`;
Diretório do Ocomon em relação à raiz do diretório web: `ocomon`;

```bash
* * * * * /usr/bin/php /var/www/ocomon/api/ocomon_api/service/sendEmail.php
* * * * * /usr/bin/php /var/www/ocomon/ocomon/service/update_auto_approval.php
* * * * * /usr/bin/php /var/www/ocomon/ocomon/service/update_auto_close_due_inactivity.php
* * * * * /usr/bin/php /var/www/ocomon/ocomon/service/check_reminders.php
* * * * * /usr/bin/php /var/www/ocomon/ocomon/open_tickets_by_email/service/getMailAndOpenTicket.php
```





