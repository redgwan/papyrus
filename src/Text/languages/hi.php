<?php

declare(strict_types=1);

// How to correct or add a language: docs/languages.md
return [
    'name' => 'Hindi',
    'native' => 'हिन्दी',
    'checked' => false,
    'digits' => 'devanagari',
    'formats' => ['appendix' => 'devanagari-consonants', 'annex' => 'devanagari-consonants'],
    'unsure' => [],
    'notes' => ['many Hindi books print 1, 2, 3 rather than Devanagari digits'],
    'words' => [
        'volume' => 'खंड {n}',
        'part' => 'भाग {n}',
        'chapter' => 'अध्याय {n}',
        'section' => 'अनुभाग {n}',
        'appendix' => 'परिशिष्ट {n}',
        'annex' => 'अनुलग्नक {n}',
        'figure' => 'चित्र {n}',
        'table' => 'तालिका {n}',
        'page' => 'पृष्ठ {n}',
        'note' => 'टिप्पणी {n}',
        'contents' => 'विषय-सूची',
        'foreword' => 'प्राक्कथन',
        'preface' => 'प्रस्तावना',
        'introduction' => 'भूमिका',
        'dedication' => 'समर्पण',
        'acknowledgements' => 'आभार',
        'conclusion' => 'उपसंहार',
        'bibliography' => 'संदर्भ ग्रंथ सूची',
        'glossary' => 'शब्दावली',
        'index' => 'अनुक्रमणिका',
    ],
];
