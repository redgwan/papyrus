<?php
require getenv('R').'/vendor/autoload.php';
use Papyrus\Tests\Wpt\{Source,Pages,TestList};
$P = getenv('P');
$n=0;
foreach (array_slice($argv,1) as $path) {
    $s = new Source(TestList::ROOT, $path);
    $files=[$path, $s->references()[0][1]];
    foreach ($files as $i=>$f) {
        $pdf = Papyrus\Papyrus::html(file_get_contents(TestList::ROOT.'/'.$f), dirname(TestList::ROOT.'/'.$f))->render();
        file_put_contents("$P/w/$n-$i.pdf", $pdf->bytes());
        shell_exec("pdftoppm -r 50 -png -f 1 -l 1 -singlefile $P/w/$n-$i.pdf $P/w/$n-$i");
    }
    shell_exec("montage $P/w/$n-0.png $P/w/$n-1.png -tile 2x -geometry +6+0 -border 1 $P/w/$n.png");
    $n++;
}
