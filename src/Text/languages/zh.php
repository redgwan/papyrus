<?php

declare(strict_types=1);

// How to correct or add a language: docs/languages.md
return [
    'name' => 'Chinese (simplified)',
    'native' => '中文（简体）',
    'checked' => false,
    'digits' => 'decimal',
    'formats' => ['appendix' => 'upper-alpha', 'annex' => 'upper-alpha'],
    'unsure' => [],
    'words' => [
        'volume' => ['卷', '第{n}卷'],
        'part' => ['部分', '第{n}部分'],
        'chapter' => ['章', '第{n}章'],
        'section' => ['节', '第{n}节'],
        'appendix' => '附录{n}',
        'annex' => '附件{n}',
        'figure' => '图{n}',
        'table' => '表{n}',
        'page' => ['页', '第{n}页'],
        'note' => '注{n}',
        'contents' => '目录',
        'foreword' => '序',
        'preface' => '前言',
        'introduction' => '引言',
        'dedication' => '献词',
        'acknowledgements' => '致谢',
        'conclusion' => '结论',
        'bibliography' => '参考文献',
        'glossary' => '术语表',
        'index' => '索引',
    ],
];
