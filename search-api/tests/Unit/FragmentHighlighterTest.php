<?php

declare(strict_types=1);

use App\Infrastructure\Search\Meilisearch\Fragment\FragmentHighlighter;

it('marks a fragment and keeps the original letters', function (string $name, string $fragment, string $expected): void {
    expect((new FragmentHighlighter())->highlight($name, $fragment))->toBe($expected);
    expect(str_replace(['<mark>', '</mark>'], '', $expected))->toBe(str_replace(['<mark>', '</mark>'], '', $name));
})->with([
    ['Филадельфия', 'дель', 'Фила<mark>дель</mark>фия'],
    ['Перепёлка', 'пелка', 'Пере<mark>пёлка</mark>'],
    ['Чай майский', 'аиск', 'Чай м<mark>айск</mark>ий'],
    ['Crème brûlée', 'brulee', 'Crème <mark>brûlée</mark>'],
    'separate diacritics' => ["Cre\u{0300}me bru\u{0302}le\u{0301}e", 'brulee', "Cre\u{0300}me <mark>bru\u{0302}le\u{0301}e</mark>"],
    'repeated fragment' => ['дельдель', 'дель', '<mark>дель</mark><mark>дель</mark>'],
    'marked words stay intact' => ['<mark>Филадельфия</mark>', 'дель', '<mark>Филадельфия</mark>'],
    'next to a marked word' => ['<mark>Дель</mark> модель', 'дель', '<mark>Дель</mark> мо<mark>дель</mark>'],
]);
