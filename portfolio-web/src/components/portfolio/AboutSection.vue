<template>
  <section class="wrap section bio" id="about">
    <div>
      <div class="eyebrow">03 / Обо мне</div>
      <h2>Как я работаю<span>.</span></h2>
    </div>
    <div>
      <p>
        Больше восьми лет пишу на PHP. Проектирую сервисы для ресторанов и связываю их с кассами, платёжными
        системами и программами лояльности.
      </p>
      <p>
        Начинаю с того, что должно произойти у пользователя. Обсуждаю с командой пограничные случаи, описываю
        API в OpenAPI, проверяю изменения тестами и каждый день провожу ревью кода.
      </p>
      <p>
        При проектировании начинаю с бизнес-правил и границ ответственности сервисов. Отделяю доменную логику
        от инфраструктуры, контролирую зависимости между модулями. Для интеграций заранее продумываю повторные
        запросы, потерю ответа и временную недоступность внешних систем.
      </p>
      <dl>
        <dt>Backend</dt>
        <dd>PHP 8, Laravel, Slim, Yii2</dd>
        <dt>Данные</dt>
        <dd>PostgreSQL, MySQL, Redis, Meilisearch, Doctrine ORM и DBAL</dd>
        <dt>Интеграции</dt>
        <dd>REST API, OpenAPI, RabbitMQ, Centrifugo</dd>
        <dt>Качество</dt>
        <dd>PHPUnit, Pest, PHPStan, Rector</dd>
        <dt>Окружение</dt>
        <dd>Docker, GitLab CI/CD</dd>
      </dl>
    </div>
  </section>
</template>
