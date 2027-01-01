export const $ = selector => document.querySelector(selector);

// Обращается к API, только когда посетитель дошёл до раздела. Скрытая вкладка видимой не считается.
export function onFirstView(panel, open) {
    const observer = new IntersectionObserver(entries => {
        if (!entries.some(entry => entry.isIntersecting)) return;
        observer.disconnect();
        return open();
    }, {rootMargin: '200px'});
    observer.observe(panel);
}

// Сколько секунд сервер просит подождать. 0 — ограничения частоты нет.
export function limitPause(response) {
    if (response.status !== 429) return 0;
    const seconds = Number(response.headers.get('retry-after'));
    return seconds > 0 ? Math.min(Math.ceil(seconds), 30) : 1;
}

export const limitMessage = seconds => 'Слишком много запросов. Повторите через ' + seconds + ' с.';

// Элементы идут на странице сверху вниз. Проверяем, что все они видны целиком.
export function isInView(...elements) {
    return elements[0].getBoundingClientRect().top >= 0
        && elements.at(-1).getBoundingClientRect().bottom <= innerHeight;
}

export function scrollToStart(element) {
    element.scrollIntoView({
        block: 'start',
        behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth'
    });
}
