<?php

declare(strict_types=1);

// How to correct or add a language: docs/languages.md
return [
    'name' => 'Hebrew',
    'native' => 'עברית',
    'checked' => false,
    'digits' => 'decimal',
    'formats' => ['volume' => 'hebrew', 'part' => 'hebrew', 'chapter' => 'hebrew', 'appendix' => 'hebrew', 'annex' => 'hebrew'],
    'unsure' => ['annex'],
    'words' => [
        'volume' => 'כרך {n}',
        'part' => 'חלק {n}',
        'chapter' => 'פרק {n}',
        'section' => 'סעיף {n}',
        'appendix' => 'נספח {n}',
        'annex' => 'צרופה {n}',
        'figure' => 'איור {n}',
        'table' => 'טבלה {n}',
        'page' => 'עמוד {n}',
        'note' => 'הערה {n}',
        'contents' => 'תוכן העניינים',
        'foreword' => 'פתח דבר',
        'preface' => 'הקדמה',
        'introduction' => 'מבוא',
        'dedication' => 'הקדשה',
        'acknowledgements' => 'תודות',
        'conclusion' => 'סיכום',
        'bibliography' => 'ביבליוגרפיה',
        'glossary' => 'מילון מונחים',
        'index' => 'מפתח',
    ],
];
