<?php

declare(strict_types=1);

// How to correct or add a language: docs/languages.md
return [
    'name' => 'Japanese',
    'native' => '日本語',
    'checked' => false,
    'digits' => 'decimal',
    'formats' => ['appendix' => 'upper-alpha', 'annex' => 'upper-alpha'],
    'unsure' => ['annex', 'foreword'],
    'words' => [
        'volume' => ['巻', '第{n}巻'],
        'part' => ['部', '第{n}部'],
        'chapter' => ['章', '第{n}章'],
        'section' => ['節', '第{n}節'],
        'appendix' => '付録{n}',
        'annex' => '別紙{n}',
        'figure' => '図{n}',
        'table' => '表{n}',
        'page' => ['ページ', '{n}ページ'],
        'note' => '注{n}',
        'contents' => '目次',
        'foreword' => '序文',
        'preface' => 'まえがき',
        'introduction' => 'はじめに',
        'dedication' => '献辞',
        'acknowledgements' => '謝辞',
        'conclusion' => 'おわりに',
        'bibliography' => '参考文献',
        'glossary' => '用語集',
        'index' => '索引',
    ],
];
