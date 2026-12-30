<?php

declare(strict_types=1);

// How to correct or add a language: docs/languages.md
return [
    'name' => 'Chinese (traditional)',
    'native' => '中文（繁體）',
    'checked' => false,
    'digits' => 'decimal',
    'formats' => ['appendix' => 'upper-alpha', 'annex' => 'upper-alpha'],
    'unsure' => [],
    'words' => [
        'volume' => ['卷', '第{n}卷'],
        'part' => ['部分', '第{n}部分'],
        'chapter' => ['章', '第{n}章'],
        'section' => ['節', '第{n}節'],
        'appendix' => '附錄{n}',
        'annex' => '附件{n}',
        'figure' => '圖{n}',
        'table' => '表{n}',
        'page' => ['頁', '第{n}頁'],
        'note' => '註{n}',
        'contents' => '目錄',
        'foreword' => '序',
        'preface' => '前言',
        'introduction' => '引言',
        'dedication' => '獻詞',
        'acknowledgements' => '致謝',
        'conclusion' => '結論',
        'bibliography' => '參考文獻',
        'glossary' => '術語表',
        'index' => '索引',
    ],
];
