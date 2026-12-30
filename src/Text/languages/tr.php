<?php

declare(strict_types=1);

// How to correct or add a language: docs/languages.md
return [
    'name' => 'Turkish',
    'native' => 'Türkçe',
    'checked' => false,
    'digits' => 'decimal',
    'formats' => ['appendix' => 'upper-alpha', 'annex' => 'upper-alpha'],
    'unsure' => ['annex', 'foreword'],
    'words' => [
        'volume' => ['Cilt', '{n}. Cilt'],
        'part' => ['Kısım', '{n}. Kısım'],
        'chapter' => ['Bölüm', '{n}. Bölüm'],
        'appendix' => 'Ek {n}',
        'annex' => 'Ek {n}',
        'figure' => 'Şekil {n}',
        'table' => 'Tablo {n}',
        'page' => 'Sayfa {n}',
        'note' => 'Not {n}',
        'contents' => 'İçindekiler',
        'foreword' => 'Sunuş',
        'preface' => 'Önsöz',
        'introduction' => 'Giriş',
        'dedication' => 'İthaf',
        'acknowledgements' => 'Teşekkür',
        'conclusion' => 'Sonuç',
        'bibliography' => 'Kaynakça',
        'glossary' => 'Terimler Sözlüğü',
        'index' => 'Dizin',
    ],
];
