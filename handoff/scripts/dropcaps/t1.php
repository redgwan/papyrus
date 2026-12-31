<?php
require $argv[1].'/vendor/autoload.php';
$html = '<style>p{font-size:14px;line-height:20px}.d{float:left;font-size:58px;line-height:50px;margin-right:4px}</style>'
.'<p><span class="d">T</span>he quick brown fox jumps over the lazy dog and runs on through the meadow while the sun sets slowly behind the hills and the evening comes down upon the quiet village where nobody is awake to see it happen at all.</p>'
.'<p><span class="d">“A</span>nother” line of text that is long enough to wrap around the big letter and go below it, again and again, until it is done with all of the words here.</p>';
Papyrus\Papyrus::html($html)->render();
file_put_contents($argv[2], (string) $x ?? "");
