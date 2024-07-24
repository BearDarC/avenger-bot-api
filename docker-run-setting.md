# sigteam php

> Docker 啟動語法
>```bash
>docker run -d --name sigteam-php -p 10698:80 -v "/mnt/raid1/data/html:/var/www/html" chialab/php-dev:8.2-apache
>```

> /etc/apache2/sites-available/000-default.conf 需調整內容
>```apache
>Alias /AvengerBot /var/www/html/AvengerBot/public
><Directory /var/www/html/AvengerBot/public>  
>    AllowOverride All  
>    Require all granted  
></Directory>
>```
