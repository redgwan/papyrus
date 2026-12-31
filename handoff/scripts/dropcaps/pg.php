<?php
require $argv[1].'/vendor/autoload.php';
$dir = dirname(__FILE__);
$fail = [];
$bad = 0; $total = 0;
// Every page height, from one line to a few paragraphs, with several caps.
foreach ([[58,50,0],[58,60,0],[58,20,0],[30,20,0],[58,50,10]] as [$size, $lh, $mt]) {
for ($h = 20; $h <= 200; $h += 7) {
    foreach ([0, 1, 2, 3, 4] as $before) {
        $pre = str_repeat('<div>lead</div>', $before);
        $html = "<style>@page{size:300px {$h}px;margin:0}body{margin:0}p{font-size:12px;line-height:20px;margin:0}div{font-size:12px;line-height:20px}p::first-letter{float:left;font-size:{$size}px;line-height:{$lh}px;margin-top:{$mt}px}</style>"
            .$pre."<p>Zebra alpha bravo charlie delta echo foxtrot golf hotel india juliett kilo lima mike november oscar papa quebec romeo sierra tango uniform victor whiskey xray yankee zulu one two three four five six seven eight nine ten.</p><p>Short.</p><p>Quite another paragraph follows here to see what it does after the short one has ended.</p>";
        $r = Papyrus\Papyrus::html($html)->render();
        $r->save("$dir/pg.pdf");
        $total++;
        $q = shell_exec("qpdf --qdf --object-streams=disable $dir/pg.pdf -");
        preg_match_all('/%% Contents for page (\d+)\n(.*?)endstream/s', $q, $m);
        foreach ($m[2] as $n => $body) {
            $pt = rtrim(rtrim(sprintf('%.4F', $size * 0.75), '0'), '.');
            $cap = preg_match("~ $pt Tf~", $body) === 1;
            $text = shell_exec('pdftotext -f '.($n + 1).' -l '.($n + 1)." $dir/pg.pdf - ");
            $zebra = str_contains($text, 'Zebra');
            $others = str_contains($text, 'Short') || str_contains($text, 'Quite');
            if (($zebra && ! $cap) || ($cap && ! $zebra && ! $others)) $fail[] = "h=$h before=$before size=$size lh=$lh mt=$mt page ".($n+1)." cap=".(int)$cap." line=".(int)$zebra;
            // The lines beside the cap are on its page: those before "lima" when it has room.
            if ($zebra && $n > 0 && $h >= $mt + max($lh, 60) && ! str_contains($text, 'echo')) $fail[] = "h=$h before=$before size=$size lh=$lh mt=$mt: lines beside cap parted";
        }
        $all = preg_replace('/\s+/', ' ', shell_exec("pdftotext $dir/pg.pdf - "));
        foreach (['Zebra', 'ten.', 'Short.', 'ended.'] as $w) if (substr_count($all, $w) !== 1) { $fail[] = "h=$h before=$before: $w ".substr_count($all,$w); break; }
    }
}}
echo "$total runs\n", implode("\n", array_slice($fail, 0, 30)), "\n", count($fail), " failures\n";
