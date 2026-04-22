# Лабораторная работа номер 10 :Управление секретами в контейнерах

## Цель работы :

Научиться создавать многосервисное приложение использующее секреты 

## Ход работы :

Создали папочку lab10, куда скопировали сайт , разработанный в лабораторной работе 8.

### Настройка :

Создаем `docker-compose.yaml` в котором описываем все наши сервисы

Изначальный файл, будет далее изменен.
```yaml
services: # перечисление сервисов
  frontend:
    image: nginx:latest # базовый образ 
    ports:
      - "80:80"
    volumes: # тома, используемые в контейнере
      - ./site:/var/www/html
      - ./nginx.conf:/etc/nginx/conf.d/default.conf
    networks: #сеть, используемая для взаимодействия с другими контейнерами
      - frontend
  backend:
    build: # базовый образ мы собираем сами, а не берем готовый
      context: . # собираем из текущей директории 
      dockerfile: Dockerfile # используем данный докерфайл
    environment: # переменные окружения 
      MYSQL_HOST: database
      MYSQL_DATABASE: my_database
      MYSQL_USER: user
      MYSQL_PASSWORD_FILE: userpassword
    networks: # сети, использующиеся, для подключения к другим контейнерам
      - backend
      - frontend
  database:
    image: mariadb:latest # базовый образ
    environment:
      MYSQL_ROOT_PASSWORD: rootpassword
      MYSQL_DATABASE: my_database
      MYSQL_USER: user
      MYSQL_PASSWORD: userpassword
    networks: # сети для подключения 
      - backend
      - frontend

networks:
  frontend: {}
  backend: {}
```

Далее изменяем класс обертку над базой данных таким образом, чтобы конструктор имел прототип:

`public function __construct(string $dsn, string $username, string $password);`

И обновляем `index.php`, ибо от sqlite к mysql :
```php
<?php

require_once __DIR__ . '/modules/database.php';
require_once __DIR__ . '/modules/page.php';

require_once __DIR__ . '/config.php';

//$db = new Database($config["db"]["path"]);

$dsn = "mysql:host={$config['db']['host']};dbname={$config['db']['database']};charset=utf8";

$db = new Database($dsn, $config['db']['username'], $config['db']['password']);
$page = new Page(__DIR__ . '/templates/index.tpl');

$pageId = $_GET['page'];

$data = $db->Read("page", $pageId);

echo $page->Render($data);
```

Далее изменяем `config.php`, добавляем туда строки, которые позволяют получить переменные окружения из `docker-compose.yaml`
```php
<?php

$config["db"]["path"] = __DIR__ . "/database.db";

$config['db']['host'] = getenv('MYSQL_HOST');

$config['db']['database'] = getenv('MYSQL_DATABASE');

$config['db']['username'] = getenv('MYSQL_USER');
$config['db']['password'] = getenv('MYSQL_PASSWORD');
```

Обновляем `Dockerfile` заменив установку расширения `pdo_sqlite` на установку расширения `pdo_mysql`.


```dockerfile
FROM php:7.4-fpm

RUN apt-get update && \
    apt-get install -y libzip-dev && \
    docker-php-ext-install pdo_mysql

COPY sql /var/www/sql
COPY site /var/www/html
```
Конфигурационный файл для nginx берем из 7 лабораторной 

Проверяем работоспособность приложений,видим что все работает: 

![](img/Screenshot_2.png)

### Защита секретов 

Создаем папку `secrets` и добавляем в нее файлы:

`root_secret` - пароль суперпользователя;
`user` - имя пользователя базы данных;
`secret` - пароль пользователя базы данных.

После чего обновляем `docker-compose.yaml`
```yaml
services:
  frontend:
    image: nginx:latest
    ports:
      - "80:80"
    volumes:
      - ./site:/var/www/html
      - ./default.conf:/etc/nginx/conf.d/default.conf
    networks:
      - frontend
  backend:
    build:
      context: .
      dockerfile: Dockerfile
    environment:
      MYSQL_HOST: database
      MYSQL_DATABASE: my_database
    networks:
      - backend
      - frontend
    secrets: # подключаем к этому сервису секреты, подключенные ниже
      - user
      - secret
    
  database:
    image: mariadb:latest
    environment: # указываем где хранится файл, с значениями наших секретов 
      MYSQL_ROOT_PASSWORD_FILE: /run/secrets/root_secret
      MYSQL_DATABASE: my_database
      MYSQL_USER_FILE: /run/secrets/user 
      MYSQL_PASSWORD_FILE: /run/secrets/secret
    networks:
      - backend
      - frontend
    secrets:
      - root_secret
      - user
      - secret

secrets: # создаем секретики и указываем где они лежат 
  root_secret:
    file: ./secrets/root_secret
  user:
    file: ./secrets/user
  secret:
    file: ./secrets/secret

networks:
  frontend: {}
  backend: {}
```

Изменяем содержимое конфигурационного файла `config.php` сайта следующим образом, что заменяем получение переменных окружения из yaml, на обращение к нашим секретам:

```php
<?php

$config["db"]["path"] = __DIR__ . "/database.db";

$config['db']['host'] = getenv('MYSQL_HOST');

$config['db']['database'] = getenv('MYSQL_DATABASE');
/*
$config['db']['username'] = getenv('MYSQL_USER');
$config['db']['password'] = getenv('MYSQL_PASSWORD');*/

$config['db']['username'] = file_get_contents('/run/secrets/user');
$config['db']['password'] = file_get_contents('/run/secrets/secret');

```
### Запуск и тестирование 

Создаем образ командой `docker compose build` посел чего проверяем его на безопасность `docker scout quickview containers10-backend`

![](img/Screenshot_1.png)

## Выводы 

Использование секретов является хорошей практикой, для обеспечения безопасности данных пользователей. Это позволяет передавать необходимые пароли/ логины и т.д. защищенным путем. 

## Ответы на вопросы: 
- Почему плохо передавать секреты в образ при сборке?
    - Это плохо, ведь они могут быть извлечены из образа злоумышленниками, что приведет к утечке данных
- Как можно безопасно управлять секретами в контейнерах?
    - Можно использовать систему Docker Secrets , которая хранит секреты зашифрованными и передает их только тем сервисам, которые их запрашивают. Либо же полноценных хранилищ секретов, таких как  HashiCorp Vault, AWS Secrets Manager и др.
- Как использовать Docker Secrets для управления конфиденциальной информацией?
    - Docker Secrets позволяет хранить конфиденциальные данные в отдельных файлах и подключать их к контейнерам через секцию secrets. Внутри контейнера они доступны по пути /run/secrets/.... Мы можем обращаться к ним через file_get_contents()

## Библиография 

- [moodle](https://elearning.usm.md/mod/lesson/view.php?id=285899&pageid=3115)
- [habr](https://habr.com/ru/articles/872128/)