<?php

declare(strict_types=1);

// How to correct or add a language: docs/languages.md
return [
    'name' => 'Korean',
    'native' => '한국어',
    'checked' => false,
    'digits' => 'decimal',
    'formats' => ['appendix' => 'upper-alpha', 'annex' => 'upper-alpha'],
    'unsure' => ['annex', 'foreword'],
    'words' => [
        'volume' => ['권', '제{n}권'],
        'part' => ['부', '제{n}부'],
        'chapter' => ['장', '제{n}장'],
        'section' => ['절', '제{n}절'],
        'appendix' => '부록 {n}',
        'annex' => '별첨 {n}',
        'figure' => '그림 {n}',
        'table' => '표 {n}',
        'page' => ['쪽', '{n}쪽'],
        'note' => '주 {n}',
        'contents' => '차례',
        'foreword' => '추천사',
        'preface' => '머리말',
        'introduction' => '서론',
        'dedication' => '헌사',
        'acknowledgements' => '감사의 글',
        'conclusion' => '결론',
        'bibliography' => '참고 문헌',
        'glossary' => '용어 해설',
        'index' => '찾아보기',
    ],
];
