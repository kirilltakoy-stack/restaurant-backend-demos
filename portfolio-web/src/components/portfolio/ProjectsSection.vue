<template>
  <section class="wrap section" id="work">
    <div class="eyebrow">01 / Коммерческий опыт</div>
    <h2>Избранные проекты<span>.</span></h2>
    <div class="projects">
      <article class="project">
        <div class="picture mint">
          <b>01 / Бронирование</b>
          <svg viewBox="0 0 220 168" aria-hidden="true">
            <g transform="translate(113 82) rotate(-12)">
              <rect x="-59" y="-49" width="124" height="118" rx="14" fill="#163e35" />
              <rect x="-63" y="-55" width="124" height="116" rx="14" fill="#fffdf3" />
              <path d="M-63-19v-22q0-14 14-14h96q14 0 14 14v22Z" fill="#22c98c" />
              <path d="M-36-65v24m68-24v24" stroke-width="9" />
              <g stroke-width="9">
                <path d="M-39-1h1m24 0h1m24 0h1m24 0h1M-39 19h1m24 0h1m24 0h1M-39 39h1m24 0h1" />
              </g>
              <circle cx="47" cy="42" r="28" fill="#123d32" />
              <path d="m34 42 9 9 17-17" stroke="#7cf5c3" stroke-width="5" />
            </g>
          </svg>
        </div>
        <div class="info">
          <h3>Бронирование столов</h3>
          <p>Объединил заявки с сайта, из приложения, бота и интерфейса сотрудников в одном сервисе.</p>
          <div class="tags">PHP · Laravel · PostgreSQL</div>
          <a class="try" href="#demo">Запустить демо бронирования ↓</a>
          <details>
            <summary>Подробнее о проекте</summary>
            <p>
              <b>Задача.</b> Гость может выбрать стол в приложении, а сотрудник в это же время принимает
              звонок. Обоим каналам нужны актуальные данные о доступности.
            </p>
            <p><b>Что сделал.</b> С нуля разработал сервис бронирования.</p>
            <p>
              <b>В учебном демо.</b> Два гостя одновременно выбирают один стол, и бронь получает только один.
              Ещё можно потерять ответ сервиса и восстановить бронь по ключу.
            </p>
          </details>
        </div>
      </article>
      <article class="project">
        <div class="picture sand">
          <b>02 / Работа в зале</b>
          <svg viewBox="0 0 220 168" aria-hidden="true">
            <g transform="translate(113 83) rotate(12)">
              <path d="M-50-56H54V65l-13-8-13 8-13-8-13 8-13-8-13 8-13-8-13 8Z" fill="#202820" />
              <path d="M-55-62H49V58l-13-8-13 8-13-8-13 8-13-8-13 8-13-8-13 8Z" fill="#fffdf3" />
              <path d="M-38-44h33m-33 10h19" stroke-width="5" />
              <path d="M-39-17h71m-71 13h46m14 0h10m-70 12h32m28 0h10m-70 14h71" stroke-dasharray="3 4" />
              <path d="M-37 33h21m27 0h19" stroke-width="4" />
              <circle cx="39" cy="-40" r="24" fill="#ffb751" />
              <path d="M23-34h32M27-39a12 12 0 0 1 24 0ZM39-55v4" />
            </g>
          </svg>
        </div>
        <div class="info">
          <h3>Приложение официанта</h3>
          <p>
            Разработал backend для работы со столами, заказами и вызовами гостей. Подключил кассы R-Keeper и
            iiko.
          </p>
          <div class="tags">PHP · Slim · Doctrine</div>
          <details>
            <summary>Подробнее о проекте</summary>
            <p>
              <b>Задача.</b> Официанту важно увидеть изменения на кассе прямо во время обслуживания. Например,
              когда по столу уже открыт заказ, сотрудник должен работать с его актуальным составом.
            </p>
            <p>
              <b>Что сделал.</b> Реализовал управление заказами и синхронизацию с кассовыми системами в
              реальном времени. Сервис также передаёт вызовы от гостей.
            </p>
          </details>
        </div>
      </article>
      <article class="project">
        <div class="picture blue">
          <b>03 / Поиск по меню</b>
          <svg viewBox="0 0 220 168" aria-hidden="true">
            <g transform="translate(106 81) rotate(-9)">
              <rect x="-77" y="-45" width="152" height="91" rx="11" fill="#233548" />
              <rect x="-80" y="-51" width="152" height="91" rx="11" fill="#fffffa" />
              <path d="M-80-30H72M-65-40h1m8 0h1m8 0h1" stroke-width="3" />
              <path d="M-63-12h37m-37 16h52m-52 16h35" stroke-width="5" />
              <path d="m43 31 30 35" stroke-width="18" />
              <path d="m45 29 30 35" stroke="#8eb5ff" stroke-width="11" />
              <circle cx="23" cy="5" r="35" fill="#8eb5ff" />
              <circle cx="23" cy="5" r="25" fill="#e2efff" />
              <path d="M9 2h27M9 12h16" stroke-width="5" />
            </g>
          </svg>
        </div>
        <div class="info">
          <h3>Полнотекстовый поиск</h3>
          <p>Создал поисковый сервис на Meilisearch. Реализовал управление индексами и фильтрацию выдачи.</p>
          <div class="tags">PHP · Slim · Meilisearch</div>
          <a class="try" href="#search">Запустить демо поиска ↓</a>
          <details>
            <summary>Подробнее о проекте</summary>
            <p>
              <b>Задача.</b> Обеспечить поиск по данным с учётом выбранных фильтров и поддерживать
              актуальность поисковых индексов.
            </p>
            <p>
              <b>Что сделал.</b> Реализовал пакетную индексацию документов. Клиенты могут передать набор
              изменений сразу, без отдельного запроса на каждый документ.
            </p>
            <p>
              <b>В учебном демо.</b> Поиск прощает опечатки и находит блюдо по фрагменту из середины названия.
              Обычные совпадения идут первыми, найденные по фрагменту — после них.
            </p>
          </details>
        </div>
      </article>
      <article class="project">
        <div class="picture lilac">
          <b>04 / События заказов</b>
          <svg viewBox="0 0 220 168" aria-hidden="true">
            <g transform="translate(110 86) rotate(-11)">
              <path d="M-56-29h115v74H-56Z" fill="#1e2826" />
              <rect x="-37" y="-62" width="110" height="71" rx="7" fill="#b9a2ff" />
              <path d="m-36-56 54 38 54-38" />
              <rect x="-56" y="-40" width="112" height="69" rx="7" fill="#eae2ff" />
              <path d="M-55-34 0 3l55-37" />
              <rect x="-77" y="-19" width="117" height="75" rx="7" fill="#fffdf8" />
              <path d="m-76 50 42-38m73 38L-3 12" />
              <path d="M-76-13-24 23q6 4 12 0l51-36" fill="#fffdf8" />
              <circle cx="38" cy="43" r="25" fill="#262438" />
              <path d="M25 43h25m-10-10 10 10-10 10" stroke="#e0d3ff" stroke-width="4" />
            </g>
          </svg>
        </div>
        <div class="info">
          <h3>События с касс</h3>
          <p>Разработал сервис, который разбирает XML-сообщения R-Keeper и публикует события в RabbitMQ.</p>
          <div class="tags">PHP · XML · RabbitMQ</div>
          <a class="try" href="#events">Запустить демо событий ↓</a>
          <details>
            <summary>Подробнее о проекте</summary>
            <p>
              <b>Задача.</b> Касса сообщает об изменениях заказов в собственном формате, и каждому приложению
              пришлось бы разбирать кассовый XML.
            </p>
            <p>
              <b>Что сделал.</b> Вынес приём и разбор входящих сообщений в отдельный сервис. Остальные
              приложения получают готовые события из RabbitMQ.
            </p>
            <p>
              <b>В учебном демо.</b> Можно вызвать сбой после записи оплаты или публикации события.
              Transactional Outbox обеспечивает надёжную отправку события, а идемпотентный обработчик защищает
              от повторного начисления баллов.
            </p>
          </details>
        </div>
      </article>
    </div>
  </section>
</template>
