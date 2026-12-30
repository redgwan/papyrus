<?php

declare(strict_types=1);

// How to correct or add a language: docs/languages.md
return [
    'name' => 'Russian',
    'native' => 'Русский',
    'checked' => false,
    'digits' => 'decimal',
    'formats' => ['appendix' => 'upper-russian', 'annex' => 'upper-russian'],
    'unsure' => ['annex', 'foreword'],
    'words' => [
        'volume' => 'Том {n}',
        'part' => 'Часть {n}',
        'chapter' => 'Глава {n}',
        'section' => 'Параграф {n}',
        'appendix' => 'Приложение {n}',
        'annex' => 'Приложение {n}',
        'figure' => 'Рисунок {n}',
        'table' => 'Таблица {n}',
        'page' => 'Страница {n}',
        'note' => 'Примечание {n}',
        'contents' => 'Содержание',
        'foreword' => 'Вступительное слово',
        'preface' => 'Предисловие',
        'introduction' => 'Введение',
        'dedication' => 'Посвящение',
        'acknowledgements' => 'Благодарности',
        'conclusion' => 'Заключение',
        'bibliography' => 'Список литературы',
        'glossary' => 'Глоссарий',
        'index' => 'Предметный указатель',
    ],
];
