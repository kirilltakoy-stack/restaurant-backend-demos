import {$, limitMessage, limitPause, onFirstView} from './page.js';

const query = $('#query');
const category = $('#category');
const price = $('#price');
const hits = $('#hits');
let menu = [];
let version = 0;
let searchTimer;

// Весь текст из индекса, включая HTML в названии блюда, остаётся текстом.
function highlight(text) {
    const fragment = document.createDocumentFragment();
    const parts = text.split(/<mark>(.*?)<\/mark>/gu);
    parts.forEach((part, index) => {
        if (index % 2 === 0) {
            fragment.append(part);
            return;
        }
        const mark = document.createElement('mark');
        mark.textContent = part;
        fragment.append(mark);
    });
    return fragment;
}

const art = {
    'Роллы': '<ellipse cx="22" cy="27" rx="18" ry="13" fill="#366e55"/><path d="M4 19v8m36-8v8" /><ellipse cx="22" cy="19" rx="18" ry="13" fill="#fff5df"/><ellipse cx="22" cy="19" rx="10" ry="7" fill="#ff9970"/><path d="m18 24 6-10" stroke="#fff5df"/>',
    'Супы': '<path d="M4 18q3 21 18 21t18-21" fill="#ffac64"/><ellipse cx="22" cy="18" rx="18" ry="7" fill="#ffda91"/><path d="M13 18h7m4-3h5m-6 5h4" stroke="#257151"/><path d="M14 9q-3-3 0-6m8 6q-3-3 0-6" stroke="#dcfff2"/>',
    'Поке': '<path d="M3 19q4 21 19 21t19-21" fill="#a3c4ff"/><ellipse cx="22" cy="18" rx="19" ry="9" fill="#fff6e3"/><circle cx="14" cy="16" r="7" fill="#8adb82"/><rect x="21" y="8" width="12" height="12" rx="3" fill="#ff9168"/><path d="m21 19 9-10" stroke="#fff6e3"/>'
};
function row(item) {
    const li = document.createElement('li');
    li.innerHTML = '<svg aria-hidden="true" viewBox="0 0 44 44">' + (Object.hasOwn(art, item.group) ? art[item.group] : '') +
        '</svg><div><strong></strong><small></small></div><b></b>';
    li.querySelector('strong').append(highlight(item.markedName));
    li.querySelector('small').append(highlight(item.markedItems));
    li.querySelector('b').textContent = item.price + ' ₽';
    return li;
}

// Второй счётчик стоит у поля ввода: на узком экране результаты находятся ниже.
function showFound(text, short) {
    $('#found').textContent = text;
    $('#found-near').textContent = short;
}
function showOutage() {
    showFound('Поиск сейчас недоступен.', 'Недоступен');
    $('#search-retry').hidden = false;
}

function search() {
    // Ответ старого запроса не должен подменить результаты после следующего ввода.
    const current = ++version;
    clearTimeout(searchTimer);
    const params = new URLSearchParams({query: query.value.trim(), price: price.value});
    if (category.value) params.set('category', category.value);
    const path = '/v1/search?' + params;
    $('#amount').textContent = price.value + ' ₽';
    // Показываем параметры до кодирования: кириллица в адресе превратилась бы в %D0%….
    $('#payload').textContent = ['GET /v1/search', ...[...params].map(([name, value]) => '  ' + name + ' = ' + value)].join('\n');
    $('#answer').textContent = 'Ждём ответ…';
    $('#search-retry').hidden = true;
    showFound('Идёт поиск…', 'Ищем…');
    hits.replaceChildren();
    const send = async retried => {
        try {
            const response = await fetch(path, {signal: AbortSignal.timeout(6000)});
            const data = await response.json().catch(error => {
                // Шлюз может ответить страницей HTML. Обрыв и таймаут обрабатываем ниже.
                if (error instanceof SyntaxError) return null;
                throw error;
            });
            if (current !== version) return;
            $('#answer').textContent = 'HTTP ' + response.status + '\n' +
                (data ? JSON.stringify(data, null, 2) : 'Тело ответа не в формате JSON.');
            const pause = limitPause(response);
            if (pause && !retried) {
                showFound('Слишком много запросов. Повторим через ' + pause + ' с…', 'Ждём…');
                searchTimer = setTimeout(() => send(true), pause * 1000 + Math.random() * 500);
                return;
            }
            if (pause) {
                showFound(limitMessage(pause), 'Подождите');
                $('#search-retry').hidden = false;
                return;
            }
            if (!response.ok || !data) {
                showOutage();
                return;
            }
            const {hits: items} = data;
            hits.replaceChildren(...items.map(row));
            hits.scrollTop = 0;
            if (items.length) showFound('Найдено ' + items.length + ' из ' + menu.length, 'Найдено: ' + items.length);
            else showFound('Ничего не найдено. Измените запрос или сбросьте фильтры.', 'Не найдено');
        } catch (error) {
            if (current !== version) return;
            $('#answer').textContent = error.name === 'TimeoutError' ? 'Время ожидания ответа истекло.' : 'Ответ не получен.';
            showOutage();
        }
    };
    searchTimer = setTimeout(() => send(false), 180);
}

function initSearch() {
    const prices = menu.map(item => item.price);
    price.min = Math.min(...prices);
    price.max = Math.max(...prices);
    price.value = price.max;
    $('#size').textContent = menu.length + ' блюд';
    for (const group of new Set(menu.map(item => item.group))) category.add(new Option(group, group));
    for (const field of [query, price, category]) field.addEventListener('input', search);
    document.querySelectorAll('.samples button').forEach(button => button.addEventListener('click', () => {
        query.value = button.textContent;
        search();
    }));
    $('#clear').addEventListener('click', () => {
        query.value = category.value = '';
        price.value = price.max;
        search();
        query.focus();
    });
    search();
}

async function openMenu() {
    $('#search-retry').hidden = true;
    $('#found').textContent = 'Загружаем меню…';
    try {
        const response = await fetch('menu.json', {signal: AbortSignal.timeout(6000)});
        if (!response.ok) throw new Error('Menu unavailable');
        menu = await response.json();
        initSearch();
    } catch {
        $('#found').textContent = 'Не удалось открыть меню.';
        $('#search-retry').hidden = false;
    }
}

export function startSearch() {
    $('#search-mode').textContent = 'Search API · Meilisearch';
    $('#search-note').textContent = 'Meilisearch ищет слова по началу, поэтому «дель» внутри «Филадельфии» сам не найдёт. Эту возможность добавляет Search API. Сначала идут совпадения по названию и ингредиентам с учётом опечаток. Затем сервис по очереди ищет каждое слово от трёх символов внутри слов названия. Для этого при индексации в Meilisearch сохраняются окончания слов.';
    $('#search-retry').addEventListener('click', () => menu.length ? search() : openMenu());
    onFirstView($('#search-panel'), openMenu);
}
